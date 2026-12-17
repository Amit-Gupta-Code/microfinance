<?php

namespace App\Services;

use App\Exceptions\FinancialException;
use App\Models\CashAccount;
use App\Models\CashReconciliation;
use App\Models\CashTransfer;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanDisbursement;
use App\Models\LoanInstallment;
use App\Models\LoanWriteOff;
use App\Models\Partner;
use App\Models\PartnerContribution;
use App\Models\PartnerWithdrawal;
use App\Models\ProfitDistribution;
use App\Models\Repayment;
use Illuminate\Support\Facades\DB;

/**
 * Financial records are never deleted. An incorrect entry is corrected by an authorized
 * REVERSAL that references the original, requires a reason, and restores every dependent
 * figure (installments, loan status, partner balances) consistently.
 */
class TransactionReversalService
{
    public function __construct(
        private AccountingService $ledger,
        private LoanService $loans,
        private AuditLogger $audit,
    ) {}

    /** Reverse whatever business record produced this journal entry. */
    public function reverseEntry(JournalEntry $entry, string $reason): JournalEntry
    {
        $source = $entry->source;

        return match (true) {
            $source instanceof Repayment => $this->reverseRepayment($source, $reason),
            $source instanceof LoanDisbursement => $this->reverseDisbursement($source, $reason),
            $source instanceof Expense => $this->reverseExpense($source, $reason),
            $source instanceof PartnerContribution => $this->reverseContribution($source, $reason),
            $source instanceof PartnerWithdrawal => $this->reverseWithdrawal($source, $reason),
            $source instanceof CashTransfer => $this->reverseTransfer($source, $reason),
            $source instanceof ProfitDistribution => $this->reverseDistribution($source, $reason),
            $source instanceof LoanAdjustment => $this->reverseAdjustment($source, $reason),
            $source instanceof LoanWriteOff => $this->reverseWriteOff($source, $reason),
            $source instanceof CashReconciliation => $this->reverseCashAdjustment($source, $reason),
            default => throw new FinancialException(__('This entry type cannot be reversed from here.')),
        };
    }

    public function reverseRepayment(Repayment $rep, string $reason): JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($rep, $reason) {
            $loan = Loan::whereKey($rep->loan_id)->lockForUpdate()->firstOrFail();
            $rep = Repayment::whereKey($rep->id)->lockForUpdate()->firstOrFail();
            if ($rep->status !== 'posted') {
                throw new FinancialException(__('This receipt has already been reversed.'));
            }
            if ($loan->status === 'written_off') {
                throw new FinancialException(__('Reverse the write-off first.'));
            }
            $allocs = $rep->allocations()->with('installment')->get();
            if ($allocs->contains(fn ($a) => ! $a->installment->is_current)) {
                throw new FinancialException(__('This receipt was applied to a schedule that has since been restructured and cannot be reversed automatically.'));
            }
            $this->assertCashAvailable($rep->cash_account_id, (int) $rep->amount);

            foreach ($allocs as $a) {
                $inst = LoanInstallment::whereKey($a->loan_installment_id)->lockForUpdate()->first();
                $inst->principal_paid -= $a->principal_amount;
                $inst->interest_paid -= $a->interest_amount;
                $inst->paid_on = null;
                $inst->recomputeStatus();
                $inst->save();
            }
            $rev = $this->ledger->reverse($rep->journalEntry, $reason);
            $rep->update(['status' => 'reversed', 'reversal_reason' => $reason, 'reversed_at' => now()]);

            if ($loan->status === 'completed') {
                $loan->update(['status' => 'active', 'closed_on' => null]);
            }
            $this->loans->refreshStatus($loan->fresh());
            $this->log('repayment.reversed', $rep, $reason, $rev, ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $rep->receipt_number]);

            return $rev;
        });
    }

    public function reverseDisbursement(LoanDisbursement $d, string $reason): JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($d, $reason) {
            $loan = Loan::whereKey($d->loan_id)->lockForUpdate()->firstOrFail();
            $d = LoanDisbursement::whereKey($d->id)->lockForUpdate()->firstOrFail();
            if ($d->status !== 'posted') {
                throw new FinancialException(__('This disbursement has already been reversed.'));
            }
            if ($loan->postedRepayments()->exists() || $loan->adjustments()->where('status', 'posted')->exists() || $loan->writeOffs()->where('status', 'posted')->exists() || $loan->is_restructured) {
                throw new FinancialException(__('Reverse all repayments, waivers and write-offs of this loan before reversing its disbursement.'));
            }
            if ($d->processing_fee_collected > 0) {
                $this->assertCashAvailable($d->cash_account_id, (int) $d->processing_fee_collected - (int) $d->amount);
            }
            $rev = $this->ledger->reverse($d->journalEntry, $reason);
            $d->update(['status' => 'reversed']);
            $signed = $loan->agreement?->status === 'signed';
            $loan->update(['status' => $signed ? 'agreement_acknowledged' : 'approved', 'disbursed_on' => null, 'closed_on' => null]);
            $this->log('disbursement.reversed', $d, $reason, $rev, ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $d->disbursement_number]);

            return $rev;
        });
    }

    public function reverseExpense(Expense $e, string $reason): JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($e, $reason) {
            $e = Expense::whereKey($e->id)->lockForUpdate()->firstOrFail();
            if ($e->status !== 'posted') {
                throw new FinancialException(__('Only posted expenses can be reversed.'));
            }
            $rev = $this->ledger->reverse($e->journalEntry, $reason);
            $e->update(['status' => 'reversed']);
            $this->log('expense.reversed', $e, $reason, $rev, ['reference' => $e->expense_number]);

            return $rev;
        });
    }

    public function reverseContribution(PartnerContribution $c, string $reason): JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($c, $reason) {
            $c = PartnerContribution::whereKey($c->id)->lockForUpdate()->firstOrFail();
            $this->assertPosted($c->status);
            $partner = Partner::findOrFail($c->partner_id);
            if ($this->ledger->balance($partner->capital_account_id) < $c->amount) {
                throw new FinancialException(__('Partner capital balance is lower than this contribution; reverse later withdrawals first.'));
            }
            if ($c->cash_account_id) {
                $this->assertCashAvailable($c->cash_account_id, (int) $c->amount);
            }
            $rev = $this->ledger->reverse($c->journalEntry, $reason);
            $c->update(['status' => 'reversed']);
            $this->log('capital.reversed', $c, $reason, $rev, ['reference' => $c->contribution_number]);

            return $rev;
        });
    }

    public function reverseWithdrawal(PartnerWithdrawal $w, string $reason): JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($w, $reason) {
            $w = PartnerWithdrawal::whereKey($w->id)->lockForUpdate()->firstOrFail();
            $this->assertPosted($w->status);
            $rev = $this->ledger->reverse($w->journalEntry, $reason);
            $w->update(['status' => 'reversed']);
            $this->log('withdrawal.reversed', $w, $reason, $rev, ['reference' => $w->withdrawal_number]);

            return $rev;
        });
    }

    public function reverseTransfer(CashTransfer $t, string $reason): JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($t, $reason) {
            $t = CashTransfer::whereKey($t->id)->lockForUpdate()->firstOrFail();
            $this->assertPosted($t->status);
            $this->assertCashAvailable($t->to_cash_account_id, (int) $t->amount);
            $rev = $this->ledger->reverse($t->journalEntry, $reason);
            $t->update(['status' => 'reversed']);
            $this->log('cash.transfer_reversed', $t, $reason, $rev, ['reference' => $t->transfer_number]);

            return $rev;
        });
    }

    public function reverseDistribution(ProfitDistribution $d, string $reason): JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($d, $reason) {
            $d = ProfitDistribution::whereKey($d->id)->lockForUpdate()->firstOrFail();
            $this->assertPosted($d->status);
            foreach ($d->shares as $s) {
                if ($this->ledger->balance($s->partner->profit_account_id) < $s->amount) {
                    throw new FinancialException(__(':name has already withdrawn or reinvested part of this profit. Reverse that first.', ['name' => $s->partner->name]));
                }
            }
            $rev = $this->ledger->reverse($d->journalEntry, $reason);
            $d->update(['status' => 'reversed']);
            $this->log('profit.distribution_reversed', $d, $reason, $rev, ['reference' => $d->distribution_number]);

            return $rev;
        });
    }

    /** Interest waivers have no ledger entry (cash basis); principal waivers do. */
    public function reverseAdjustment(LoanAdjustment $adj, string $reason): ?JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($adj, $reason) {
            $loan = Loan::whereKey($adj->loan_id)->lockForUpdate()->firstOrFail();
            $adj = LoanAdjustment::whereKey($adj->id)->lockForUpdate()->firstOrFail();
            $this->assertPosted($adj->status);
            if (($adj->details['context'] ?? null) === 'restructure') {
                throw new FinancialException(__('Interest forgone in a restructure cannot be reversed separately.'));
            }
            foreach ($adj->details['allocations'] ?? [] as $a) {
                $inst = LoanInstallment::whereKey($a['installment_id'])->lockForUpdate()->first();
                if (! $inst->is_current) {
                    throw new FinancialException(__('The loan was restructured after this adjustment; it cannot be reversed automatically.'));
                }
                $inst->interest_waived -= $a['interest'] ?? 0;
                $inst->principal_waived -= $a['principal'] ?? 0;
                $inst->paid_on = null;
                $inst->recomputeStatus();
                $inst->save();
            }
            $rev = $adj->journalEntry ? $this->ledger->reverse($adj->journalEntry, $reason) : null;
            $adj->update(['status' => 'reversed']);
            if ($loan->status === 'completed') {
                $loan->update(['status' => 'active', 'closed_on' => null]);
            }
            $this->loans->refreshStatus($loan->fresh());
            $this->log('loan.adjustment_reversed', $adj, $reason, $rev, ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $adj->adjustment_number]);

            return $rev;
        });
    }

    public function reverseWriteOff(LoanWriteOff $wo, string $reason): ?JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($wo, $reason) {
            $loan = Loan::whereKey($wo->loan_id)->lockForUpdate()->firstOrFail();
            $wo = LoanWriteOff::whereKey($wo->id)->lockForUpdate()->firstOrFail();
            $this->assertPosted($wo->status);
            foreach ($wo->details['allocations'] ?? [] as $a) {
                $inst = LoanInstallment::whereKey($a['installment_id'])->lockForUpdate()->first();
                $inst->principal_waived -= $a['principal'];
                $inst->interest_waived -= $a['interest'];
                $inst->status = 'pending';
                $inst->recomputeStatus();
                $inst->save();
            }
            $rev = $wo->journalEntry ? $this->ledger->reverse($wo->journalEntry, $reason) : null;
            $wo->update(['status' => 'reversed']);
            $loan->update(['status' => 'active', 'closed_on' => null]);
            $this->loans->refreshStatus($loan->fresh());
            $this->log('loan.write_off_reversed', $wo, $reason, $rev, ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $wo->write_off_number]);

            return $rev;
        });
    }

    public function reverseCashAdjustment(CashReconciliation $rec, string $reason): JournalEntry
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($rec, $reason) {
            if (! $rec->adjustment_journal_entry_id || $rec->status !== 'adjusted') {
                throw new FinancialException(__('No posted adjustment to reverse.'));
            }
            if ($rec->difference > 0) {
                $this->assertCashAvailable($rec->cash_account_id, (int) $rec->difference);
            }
            $rev = $this->ledger->reverse($rec->adjustmentEntry, $reason);
            $rec->update(['status' => 'difference_noted']);
            $this->log('cash.adjustment_reversed', $rec, $reason, $rev, []);

            return $rev;
        });
    }

    // ------------------------------------------------------------------

    private function requireReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new FinancialException(__('Please give a clear reason (at least 5 characters) for the reversal.'));
        }
    }

    private function assertPosted(string $status): void
    {
        if ($status !== 'posted') {
            throw new FinancialException(__('This record has already been reversed.'));
        }
    }

    /** Reversals that take money OUT of a cash account must not make it negative. */
    private function assertCashAvailable(int $cashAccountId, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }
        $cash = CashAccount::findOrFail($cashAccountId);
        try {
            $this->ledger->assertSufficientCash($cash, $amount);
        } catch (FinancialException $e) {
            throw new FinancialException($e->getMessage().' '.__('Reverse later transactions from this account first, or transfer cash into it.'));
        }
    }

    private function log(string $action, $model, string $reason, ?JournalEntry $rev, array $context): void
    {
        $this->audit->financial($action, $model, ['reversal_entry' => $rev?->entry_number], $context + ['effective_date' => now()->toDateString()], $reason);
    }
}
