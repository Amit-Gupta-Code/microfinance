<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Exceptions\FinancialException;
use App\Models\Borrower;
use App\Models\CashAccount;
use App\Models\CollectionAssignment;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanDisbursement;
use App\Models\LoanInstallment;
use App\Models\LoanRestructure;
use App\Models\LoanWriteOff;
use App\Support\Sequence;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Loan lifecycle:
 *   draft → pending_review → approved → agreement_pending → agreement_acknowledged
 *   → (manual disbursement entry) active → partially_paid / overdue → completed
 *   side states: restructured, written_off, cancelled.
 *
 * ONLY a confirmed disbursement entry changes balances:
 *   Dr Loan Principal Receivable   Cr Cash        (principal)
 *   Dr Cash                        Cr Fee income  (processing fee, if any, received separately)
 * Drafts, approvals and agreements never touch the ledger.
 */
class LoanService
{
    public function __construct(
        private AccountingService $ledger,
        private InterestCalculatorService $calculator,
        private AuditLogger $audit,
    ) {}

    public function create(Borrower $borrower, array $data, bool $submit = false): Loan
    {
        $calc = $this->calculator->calculate($data);
        $this->assertCompliant($calc, $data);

        return DB::transaction(function () use ($borrower, $data, $calc, $submit) {
            $loan = Loan::create($this->attributes($data, $calc) + [
                'loan_number' => Sequence::next('LN', 5),
                'borrower_id' => $borrower->id,
                'status' => $submit ? 'pending_review' : 'draft',
                'created_by' => auth()->id(),
                'is_demo' => $data['is_demo'] ?? false,
            ]);
            $this->writeSchedule($loan, $calc['schedule'], 1);
            if ($loan->assigned_staff_id) {
                $this->assignStaff($loan, $loan->assigned_staff_id);
            }
            $this->audit->log('loan.created', $loan, [], ['principal' => $loan->principal, 'total_interest' => $loan->total_interest, 'status' => $loan->status], null, 'activity', ['loan_id' => $loan->id, 'reference' => $loan->loan_number]);

            return $loan;
        });
    }

    /** Edit terms before disbursement. A signed agreement is superseded and needs fresh consent. */
    public function update(Loan $loan, array $data): Loan
    {
        if (! $loan->isPreDisbursement()) {
            throw new FinancialException(__('Loan terms cannot be edited after disbursement. Use restructuring instead.'));
        }
        $calc = $this->calculator->calculate($data);
        $this->assertCompliant($calc, $data);

        return DB::transaction(function () use ($loan, $data, $calc) {
            $old = $loan->only(['principal', 'total_interest', 'installments_count', 'first_due_date', 'status']);
            $loan->installments()->delete(); // pre-disbursement schedule has no payments
            $newStatus = in_array($loan->status, ['agreement_pending', 'agreement_acknowledged'], true) ? 'approved' : $loan->status;
            $loan->update($this->attributes($data, $calc) + ['status' => $newStatus]);
            $this->writeSchedule($loan, $calc['schedule'], 1);

            if ($loan->agreement && in_array($old['status'], ['agreement_pending', 'agreement_acknowledged'], true)) {
                app(AgreementService::class)->supersedeForTermsChange($loan->agreement);
            }
            if ($loan->assigned_staff_id) {
                $this->assignStaff($loan, $loan->assigned_staff_id);
            }
            $this->audit->log('loan.updated', $loan, $old, $loan->only(array_keys($old)), $data['change_reason'] ?? null, 'activity', ['loan_id' => $loan->id, 'reference' => $loan->loan_number]);

            return $loan->fresh();
        });
    }

    public function submit(Loan $loan): Loan
    {
        $this->transition($loan, ['draft'], 'pending_review');

        return $loan;
    }

    public function approve(Loan $loan): Loan
    {
        if (! in_array($loan->status, ['draft', 'pending_review'], true)) {
            throw new FinancialException(__('Only draft or pending loans can be approved.'));
        }
        $calc = $this->calculator->compliance((int) $loan->principal, (string) $loan->annualized_rate);
        if (! $calc['ok']) {
            throw new FinancialException(implode(' ', $calc['issues']));
        }
        $loan->update(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()]);
        $this->audit->log('loan.approved', $loan, [], ['status' => 'approved'], null, 'activity', ['loan_id' => $loan->id, 'reference' => $loan->loan_number]);

        return $loan;
    }

    public function cancel(Loan $loan, string $reason): Loan
    {
        if (! $loan->isPreDisbursement()) {
            throw new FinancialException(__('A disbursed loan cannot be cancelled. Reverse the disbursement first (if no repayments) or write it off.'));
        }
        $loan->update(['status' => 'cancelled', 'cancelled_reason' => $reason]);
        $this->audit->log('loan.cancelled', $loan, [], ['status' => 'cancelled'], $reason, 'activity', ['loan_id' => $loan->id, 'reference' => $loan->loan_number]);

        return $loan;
    }

    public function disburse(Loan $loan, array $data): LoanDisbursement
    {
        return DB::transaction(function () use ($loan, $data) {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            $requireAgreement = Settings::bool('loans.require_signed_agreement');
            $allowed = $requireAgreement ? ['agreement_acknowledged'] : ['approved', 'agreement_pending', 'agreement_acknowledged'];
            if (! in_array($loan->status, $allowed, true)) {
                throw new FinancialException($requireAgreement
                    ? __('The loan agreement must be signed (acknowledged) before disbursement.')
                    : __('Only approved loans can be disbursed.'));
            }
            if (LoanDisbursement::where('loan_id', $loan->id)->where('status', 'posted')->exists()) {
                throw new FinancialException(__('This loan has already been disbursed.'));
            }
            $cash = CashAccount::findOrFail($data['cash_account_id'] ?? $loan->funding_cash_account_id);
            $date = $data['disbursed_on'] ?? now()->toDateString();
            $this->ledger->assertSufficientCash($cash, (int) $loan->principal);
            $fee = (int) ($data['processing_fee_collected'] ?? $loan->processing_fee);

            $d = LoanDisbursement::create([
                'disbursement_number' => Sequence::next('DSB', 5, (int) substr($date, 0, 4)),
                'loan_id' => $loan->id, 'disbursed_on' => $date, 'amount' => $loan->principal,
                'processing_fee_collected' => $fee, 'cash_account_id' => $cash->id,
                'payment_method' => $data['payment_method'] ?? 'cash',
                'external_reference' => $data['external_reference'] ?? null,
                'notes' => $data['notes'] ?? null, 'status' => 'posted', 'created_by' => auth()->id(),
            ]);
            $lines = [
                ['account' => Accounts::LOAN_RECEIVABLE, 'debit' => (int) $loan->principal, 'memo' => $loan->loan_number],
                ['account' => $cash->account_id, 'credit' => (int) $loan->principal, 'memo' => $cash->name],
            ];
            if ($fee > 0) {
                $lines[] = ['account' => $cash->account_id, 'debit' => $fee, 'memo' => 'Processing fee received'];
                $lines[] = ['account' => Accounts::FEE_INCOME, 'credit' => $fee, 'memo' => $loan->loan_number];
            }
            $je = $this->ledger->post('loan_disbursement', $date, "Loan disbursed {$loan->loan_number} — {$loan->borrower->full_name}", $lines, [
                'source' => $d, 'loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);
            $d->update(['journal_entry_id' => $je->id]);
            $loan->update(['status' => 'active', 'disbursed_on' => $date]);
            $this->refreshStatus($loan);
            $this->audit->financial('loan.disbursed', $d, ['amount' => $loan->principal, 'fee' => $fee, 'cash_account' => $cash->name],
                ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $d->disbursement_number, 'effective_date' => $date]);

            return $d;
        });
    }

    /** Recompute the operational status from the current schedule. Never adds penalties. */
    public function refreshStatus(Loan $loan, ?string $today = null): Loan
    {
        if (in_array($loan->status, array_merge(Loan::PRE_DISBURSEMENT, ['cancelled', 'written_off']), true)) {
            return $loan;
        }
        $today ??= now()->toDateString();
        $inst = $loan->installments()->get();
        $remaining = $inst->sum(fn ($i) => $i->remaining());
        if ($remaining <= 0) {
            $lastPaid = $loan->postedRepayments()->max('received_on') ?? $today;
            $status = 'completed';
            $closed = $lastPaid;
        } else {
            $closed = null;
            $overdue = $inst->contains(fn ($i) => $i->due_date->toDateString() < $today && $i->remaining() > 0);
            $anyPaid = $loan->postedRepayments()->exists();
            $status = match (true) {
                $overdue => 'overdue',
                $loan->is_restructured => 'restructured',
                $anyPaid => 'partially_paid',
                default => 'active',
            };
        }
        if ($loan->status !== $status || $loan->closed_on?->toDateString() !== $closed) {
            $loan->update(['status' => $status, 'closed_on' => $closed]);
        }

        return $loan;
    }

    public function refreshAllStatuses(): int
    {
        $n = 0;
        Loan::whereIn('status', array_merge(Loan::RUNNING, ['completed']))->chunkById(200, function ($loans) use (&$n) {
            foreach ($loans as $loan) {
                $before = $loan->status;
                $this->refreshStatus($loan);
                $n += $before !== $loan->status ? 1 : 0;
            }
        });

        return $n;
    }

    public function assignStaff(Loan $loan, ?int $staffId, ?string $notes = null): void
    {
        CollectionAssignment::where('loan_id', $loan->id)->where('is_active', true)
            ->where('staff_id', '!=', $staffId ?? 0)->update(['is_active' => false, 'assigned_until' => now()->toDateString()]);
        if ($staffId && ! CollectionAssignment::where('loan_id', $loan->id)->where('staff_id', $staffId)->where('is_active', true)->exists()) {
            CollectionAssignment::create([
                'loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'staff_id' => $staffId,
                'assigned_from' => now()->toDateString(), 'is_active' => true, 'assigned_by' => auth()->id(), 'notes' => $notes,
            ]);
        }
        if ($loan->assigned_staff_id !== $staffId) {
            $loan->update(['assigned_staff_id' => $staffId]);
        }
    }

    // ------------------------------------------------------------------ waivers / write-off / restructure

    /** Approved interest waiver. Cash-basis: expected interest is reduced; no ledger entry. */
    public function waiveInterest(Loan $loan, int $amount, string $reason, string $date, string $context = 'waiver'): LoanAdjustment
    {
        return DB::transaction(function () use ($loan, $amount, $reason, $date, $context) {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            $this->assertRunning($loan);
            $inst = $loan->installments()->lockForUpdate()->get();
            $remI = $inst->sum(fn ($i) => $i->remainingInterest());
            if ($amount <= 0 || $amount > $remI) {
                throw new FinancialException(__('Interest waiver must be between ₹0.01 and the remaining interest :i.', ['i' => inr($remI)]));
            }
            $left = $amount;
            $details = [];
            foreach ($inst as $i) {
                $w = min($left, $i->remainingInterest());
                if ($w > 0) {
                    $i->interest_waived += $w;
                    $i->recomputeStatus($date);
                    $i->save();
                    $details[] = ['installment_id' => $i->id, 'interest' => $w];
                    $left -= $w;
                }
                if ($left === 0) {
                    break;
                }
            }
            $adj = LoanAdjustment::create([
                'adjustment_number' => Sequence::next('ADJ', 5, (int) substr($date, 0, 4)),
                'loan_id' => $loan->id, 'type' => 'interest_waiver', 'amount' => $amount, 'adjustment_date' => $date,
                'reason' => $reason, 'details' => ['allocations' => $details, 'context' => $context],
                'status' => 'posted', 'approved_by' => auth()->id(), 'created_by' => auth()->id(),
            ]);
            $this->refreshStatus($loan);
            $this->audit->financial('loan.interest_waived', $adj, ['amount' => $amount, 'context' => $context], ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $adj->adjustment_number, 'effective_date' => $date], $reason);

            return $adj;
        });
    }

    /** Approved principal reduction: Dr Credit Losses, Cr Loan Principal Receivable. */
    public function waivePrincipal(Loan $loan, int $amount, string $reason, string $date): LoanAdjustment
    {
        return DB::transaction(function () use ($loan, $amount, $reason, $date) {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            $this->assertRunning($loan);
            $inst = $loan->installments()->lockForUpdate()->get();
            $remP = $inst->sum(fn ($i) => $i->remainingPrincipal());
            if ($amount <= 0 || $amount > $remP) {
                throw new FinancialException(__('Principal waiver must be between ₹0.01 and the remaining principal :p.', ['p' => inr($remP)]));
            }
            $left = $amount;
            $details = [];
            foreach ($inst->reverse() as $i) { // reduce latest installments first
                $w = min($left, $i->remainingPrincipal());
                if ($w > 0) {
                    $i->principal_waived += $w;
                    $i->recomputeStatus($date);
                    $i->save();
                    $details[] = ['installment_id' => $i->id, 'principal' => $w];
                    $left -= $w;
                }
                if ($left === 0) {
                    break;
                }
            }
            $adj = LoanAdjustment::create([
                'adjustment_number' => Sequence::next('ADJ', 5, (int) substr($date, 0, 4)),
                'loan_id' => $loan->id, 'type' => 'principal_waiver', 'amount' => $amount, 'adjustment_date' => $date,
                'reason' => $reason, 'details' => ['allocations' => $details], 'status' => 'posted',
                'approved_by' => auth()->id(), 'created_by' => auth()->id(),
            ]);
            $je = $this->ledger->post('principal_waiver', $date, "Approved principal reduction {$loan->loan_number}: {$reason}", [
                ['account' => Accounts::CREDIT_LOSS, 'debit' => $amount],
                ['account' => Accounts::LOAN_RECEIVABLE, 'credit' => $amount, 'memo' => $loan->loan_number],
            ], ['source' => $adj, 'loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id]);
            $adj->update(['journal_entry_id' => $je->id]);
            $this->refreshStatus($loan);
            $this->audit->financial('loan.principal_waived', $adj, ['amount' => $amount], ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $adj->adjustment_number, 'effective_date' => $date], $reason);

            return $adj;
        });
    }

    public function writeOff(Loan $loan, string $reason, string $date): LoanWriteOff
    {
        return DB::transaction(function () use ($loan, $reason, $date) {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            $this->assertRunning($loan);
            $inst = $loan->installments()->lockForUpdate()->get();
            $p = 0;
            $i = 0;
            $details = [];
            foreach ($inst as $row) {
                $rp = $row->remainingPrincipal();
                $ri = $row->remainingInterest();
                if ($rp + $ri === 0) {
                    continue;
                }
                $details[] = ['installment_id' => $row->id, 'principal' => $rp, 'interest' => $ri, 'prev_status' => $row->status];
                $row->principal_waived += $rp;
                $row->interest_waived += $ri;
                $row->status = 'written_off';
                $row->save();
                $p += $rp;
                $i += $ri;
            }
            if ($p + $i === 0) {
                throw new FinancialException(__('Nothing is outstanding on this loan.'));
            }
            $wo = LoanWriteOff::create([
                'write_off_number' => Sequence::next('WOF', 5, (int) substr($date, 0, 4)),
                'loan_id' => $loan->id, 'write_off_date' => $date, 'principal_amount' => $p, 'interest_amount' => $i,
                'reason' => $reason, 'details' => ['allocations' => $details, 'prev_status' => $loan->status],
                'status' => 'posted', 'approved_by' => auth()->id(), 'created_by' => auth()->id(),
            ]);
            if ($p > 0) {
                $je = $this->ledger->post('write_off', $date, "Loan written off {$loan->loan_number}: {$reason}", [
                    ['account' => Accounts::CREDIT_LOSS, 'debit' => $p, 'memo' => 'Principal written off'],
                    ['account' => Accounts::LOAN_RECEIVABLE, 'credit' => $p, 'memo' => $loan->loan_number],
                ], ['source' => $wo, 'loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id]);
                $wo->update(['journal_entry_id' => $je->id]);
            }
            $loan->update(['status' => 'written_off', 'closed_on' => $date]);
            $this->audit->financial('loan.written_off', $wo, ['principal' => $p, 'interest_memo' => $i], ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $wo->write_off_number, 'effective_date' => $date], $reason);

            return $wo;
        });
    }

    /**
     * Restructure: the original schedule is preserved (marked superseded) and a new schedule
     * version is created for the outstanding principal + the agreed remaining interest.
     * No penalty is added and unpaid interest is not compounded.
     */
    public function restructure(Loan $loan, array $data): LoanRestructure
    {
        return DB::transaction(function () use ($loan, $data) {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            $this->assertRunning($loan);
            $inst = $loan->installments()->lockForUpdate()->get();
            $remP = $inst->sum(fn ($i) => $i->remainingPrincipal());
            $remI = $inst->sum(fn ($i) => $i->remainingInterest());
            if ($remP + $remI === 0) {
                throw new FinancialException(__('Nothing is outstanding on this loan.'));
            }
            $newInterest = array_key_exists('new_interest', $data) && $data['new_interest'] !== null ? (int) $data['new_interest'] : $remI;
            if ($newInterest > $remI) {
                throw new FinancialException(__('Restructured interest cannot exceed the remaining agreed interest (:i). Unpaid interest is never compounded.', ['i' => inr($remI)]));
            }
            if ($remP === 0 && $newInterest === 0) {
                throw new FinancialException(__('Nothing left to reschedule.'));
            }

            $calcInput = [
                'principal' => $remP,
                'interest_method' => 'fixed_amount', 'fixed_interest_amount' => $newInterest,
                'duration_value' => (int) $data['duration_value'], 'duration_unit' => $data['duration_unit'],
                'frequency' => $data['frequency'], 'installments_count' => $data['installments_count'] ?? null,
                'start_date' => $data['restructure_date'], 'first_due_date' => $data['first_due_date'],
            ];
            $dates = app(RepaymentScheduleService::class);
            $calc = $remP > 0 ? $this->calculator->calculate($calcInput) : null;
            $rows = $calc ? $calc['schedule'] : $dates->equalRows(0, $newInterest, [CarbonImmutable::parse($data['first_due_date'])]);

            $oldVersion = $loan->schedule_version;
            $newVersion = $oldVersion + 1;
            foreach ($inst as $row) {
                $row->update(['is_current' => false, 'status' => 'superseded']);
            }
            $this->writeSchedule($loan, $rows, $newVersion);

            $collectedInterest = (int) $loan->total_interest - $remI; // paid + waived so far
            $newTotalInterest = $collectedInterest + $newInterest;
            $rs = LoanRestructure::create([
                'restructure_number' => Sequence::next('RST', 5),
                'loan_id' => $loan->id, 'restructure_date' => $data['restructure_date'],
                'old_schedule_version' => $oldVersion, 'new_schedule_version' => $newVersion,
                'outstanding_principal' => $remP, 'old_remaining_interest' => $remI, 'new_interest' => $newInterest,
                'new_installments_count' => count($rows), 'new_frequency' => $data['frequency'],
                'new_first_due_date' => $data['first_due_date'], 'reason' => $data['reason'],
                'old_terms' => $loan->only(['frequency', 'installments_count', 'maturity_date', 'total_interest', 'installment_amount']),
                'new_terms' => ['frequency' => $data['frequency'], 'installments' => count($rows), 'interest' => $newInterest],
                'approved_by' => auth()->id(), 'created_by' => auth()->id(),
            ]);
            if ($remI > $newInterest) {
                // record the forgone interest as a memo waiver adjustment for full audit history
                LoanAdjustment::create([
                    'adjustment_number' => Sequence::next('ADJ', 5), 'loan_id' => $loan->id, 'type' => 'interest_waiver',
                    'amount' => $remI - $newInterest, 'adjustment_date' => $data['restructure_date'],
                    'reason' => 'Restructure '.$rs->restructure_number.': '.$data['reason'],
                    'details' => ['context' => 'restructure', 'restructure_id' => $rs->id], 'status' => 'posted',
                    'approved_by' => auth()->id(), 'created_by' => auth()->id(),
                ]);
            }
            $loan->update([
                'schedule_version' => $newVersion, 'is_restructured' => true, 'frequency' => $data['frequency'],
                'installments_count' => count($rows), 'maturity_date' => end($rows)['due_date'],
                'installment_amount' => $rows[0]['total'], 'total_interest' => $newTotalInterest,
                'total_payable' => (int) $loan->principal + $newTotalInterest, 'status' => 'restructured',
            ]);
            $this->refreshStatus($loan);
            $this->audit->financial('loan.restructured', $rs, ['outstanding_principal' => $remP, 'old_interest' => $remI, 'new_interest' => $newInterest, 'installments' => count($rows)],
                ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $rs->restructure_number, 'effective_date' => $data['restructure_date']], $data['reason']);

            return $rs;
        });
    }

    // ------------------------------------------------------------------ helpers

    public function assertCompliant(array $calc, array $data = []): void
    {
        if (! $calc['compliance']['ok']) {
            throw new FinancialException(implode(' ', $calc['compliance']['issues']).' '.__('Adjust the terms or review compliance settings.'));
        }
        $fee = (int) ($data['processing_fee'] ?? 0);
        $maxFeePct = Settings::get('compliance.max_processing_fee_percent');
        if ($fee > 0 && $maxFeePct !== null && $maxFeePct !== '' && bccomp(bcdiv(bcmul((string) $fee, '100', 6), (string) $calc['principal'], 6), (string) $maxFeePct, 6) > 0) {
            throw new FinancialException(__('Processing fee exceeds the configured maximum of :p% of principal.', ['p' => $maxFeePct]));
        }
    }

    private function assertRunning(Loan $loan): void
    {
        if (! $loan->isRunning()) {
            throw new FinancialException(__('This action is only possible on a disbursed, running loan.'));
        }
    }

    private function attributes(array $data, array $calc): array
    {
        return [
            'loan_product_id' => $data['loan_product_id'] ?? null,
            'guarantor_id' => $data['guarantor_id'] ?? null,
            'principal' => $calc['principal'],
            'interest_method' => $data['interest_method'],
            'interest_rate' => $data['interest_method'] === 'fixed_amount' ? null : ($data['interest_rate'] ?? null),
            'rate_period' => $data['interest_method'] === 'fixed_amount' ? 'term' : ($data['interest_method'] === 'simple_annual' ? 'annual' : ($data['rate_period'] ?? null)),
            'fixed_interest_amount' => $data['interest_method'] === 'fixed_amount' ? (int) $data['fixed_interest_amount'] : null,
            'duration_value' => (int) $data['duration_value'],
            'duration_unit' => $data['duration_unit'],
            'term_days' => $calc['term_days'],
            'frequency' => $data['frequency'],
            'installments_count' => $calc['installments_count'],
            'start_date' => $data['start_date'],
            'first_due_date' => $calc['first_due_date'],
            'maturity_date' => $calc['maturity_date'],
            'total_interest' => $calc['total_interest'],
            'total_payable' => $calc['total_payable'],
            'installment_amount' => $calc['installment_amount'],
            'annualized_rate' => $calc['annualized_rate'],
            'processing_fee' => (int) ($data['processing_fee'] ?? 0),
            'purpose' => $data['purpose'] ?? null,
            'funding_cash_account_id' => $data['funding_cash_account_id'],
            'responsible_partner_id' => $data['responsible_partner_id'] ?? null,
            'assigned_staff_id' => $data['assigned_staff_id'] ?? null,
            'notes' => $data['notes'] ?? null,
            'calculation_notes' => $calc['notes'],
            'terms_snapshot' => ['calculated_at' => now()->toIso8601String(), 'input' => collect($data)->except(['change_reason', 'idempotency_key'])->all(), 'result' => collect($calc)->except('schedule')->all()],
        ];
    }

    private function writeSchedule(Loan $loan, array $rows, int $version): void
    {
        foreach ($rows as $r) {
            LoanInstallment::create([
                'loan_id' => $loan->id, 'schedule_version' => $version, 'installment_no' => $r['no'],
                'due_date' => $r['due_date'], 'principal_due' => $r['principal'], 'interest_due' => $r['interest'],
                'total_due' => $r['total'], 'status' => 'pending', 'is_current' => true,
            ]);
        }
    }

    private function transition(Loan $loan, array $from, string $to): void
    {
        if (! in_array($loan->status, $from, true)) {
            throw new FinancialException(__('Invalid status change from :a to :b.', ['a' => $loan->statusLabel(), 'b' => __(Loan::STATUSES[$to])]));
        }
        $old = $loan->status;
        $loan->update(['status' => $to]);
        $this->audit->log('loan.status', $loan, ['status' => $old], ['status' => $to], null, 'activity', ['loan_id' => $loan->id, 'reference' => $loan->loan_number]);
    }
}
