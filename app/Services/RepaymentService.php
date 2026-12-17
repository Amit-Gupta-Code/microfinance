<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Exceptions\DuplicateTransactionException;
use App\Exceptions\FinancialException;
use App\Models\CashAccount;
use App\Models\Loan;
use App\Models\Repayment;
use App\Support\Sequence;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Records repayments that have ALREADY been received outside the application.
 * Nothing here collects money.
 *
 *   Dr Cash account                  (amount)
 *   Cr Loan Principal Receivable     (principal part)  — never profit
 *   Cr Interest Income               (interest part)   — realized income (cash basis)
 *
 * Concurrency: the loan row is locked (SELECT … FOR UPDATE) and the allocation is computed
 * inside the lock. Every submission carries an idempotency key (unique in DB) so double
 * clicks / resubmissions can never post twice.
 */
class RepaymentService
{
    public function __construct(
        private AccountingService $ledger,
        private PaymentAllocationService $allocator,
        private LoanService $loans,
        private AuditLogger $audit,
    ) {}

    /** Preview only — nothing is saved. */
    public function preview(Loan $loan, int $amount, string $mode = 'auto', ?int $p = null, ?int $i = null): array
    {
        $alloc = $this->allocator->allocate($loan, $amount, $mode, $p, $i);
        $summary = $loan->summary();

        return [
            'amount' => $amount,
            'principal' => $alloc['principal'],
            'interest' => $alloc['interest'],
            'lines' => array_map(fn ($l) => [
                'no' => $l['installment']->installment_no,
                'due_date' => $l['installment']->due_date->toDateString(),
                'principal' => $l['principal'], 'interest' => $l['interest'],
            ], $alloc['lines']),
            'remaining_principal_after' => $summary['remaining_principal'] - $alloc['principal'],
            'remaining_interest_after' => $summary['remaining_interest'] - $alloc['interest'],
            'outstanding_after' => $summary['outstanding'] - $amount,
            'closes_loan' => $summary['outstanding'] - $amount === 0,
        ];
    }

    /**
     * @param  array{amount:int, received_on:string, cash_account_id:int, payment_method?:string, external_reference?:?string,
     *               collected_by?:?int, notes?:?string, proof_path?:?string, mode?:string, principal_part?:?int,
     *               interest_part?:?int, payment_type?:string, idempotency_key:string}  $data
     */
    public function record(Loan $loan, array $data): Repayment
    {
        $key = $data['idempotency_key'] ?? null;
        if (! $key) {
            throw new FinancialException('Missing idempotency key.');
        }
        if ($existing = Repayment::where('idempotency_key', $key)->first()) {
            throw new DuplicateTransactionException(existingId: $existing->id);
        }

        try {
            return DB::transaction(function () use ($loan, $data, $key) {
                $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
                if (! $loan->isRunning()) {
                    throw new FinancialException(__('Payments can only be recorded on a disbursed, running loan (current status: :s).', ['s' => $loan->statusLabel()]));
                }
                $amount = (int) $data['amount'];
                $date = $data['received_on'];
                if ($loan->disbursed_on && $date < $loan->disbursed_on->toDateString()) {
                    throw new FinancialException(__('Receipt date cannot be before the disbursement date.'));
                }
                if ($date > now()->toDateString()) {
                    throw new FinancialException(__('Receipt date cannot be in the future.'));
                }
                $cash = CashAccount::where('is_active', true)->findOrFail($data['cash_account_id']);

                $installments = $loan->installments()->lockForUpdate()->get();
                $mode = $data['mode'] ?? 'auto';
                $alloc = $this->allocator->allocate($loan, $amount, $mode, $data['principal_part'] ?? null, $data['interest_part'] ?? null, $installments);

                $outstandingBefore = $installments->sum(fn ($i) => $i->remaining());
                $type = $data['payment_type'] ?? $this->inferType($mode, $amount, $outstandingBefore, $installments, $date);

                $rep = Repayment::create([
                    'receipt_number' => Sequence::next('RCT', 6, (int) substr($date, 0, 4)),
                    'loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id,
                    'amount' => $amount, 'principal_amount' => $alloc['principal'], 'interest_amount' => $alloc['interest'],
                    'received_on' => $date, 'cash_account_id' => $cash->id,
                    'payment_method' => $data['payment_method'] ?? 'cash',
                    'external_reference' => $data['external_reference'] ?? null,
                    'payment_type' => $type,
                    'collected_by' => $data['collected_by'] ?? auth()->id(),
                    'notes' => $data['notes'] ?? null, 'proof_path' => $data['proof_path'] ?? null,
                    'idempotency_key' => $key, 'status' => 'posted', 'created_by' => auth()->id(),
                ]);

                foreach ($alloc['lines'] as $line) {
                    $inst = $line['installment'];
                    $rep->allocations()->create(['loan_installment_id' => $inst->id, 'principal_amount' => $line['principal'], 'interest_amount' => $line['interest']]);
                    $inst->principal_paid += $line['principal'];
                    $inst->interest_paid += $line['interest'];
                    $inst->recomputeStatus($date);
                    $inst->save();
                }

                $lines = [['account' => $cash->account_id, 'debit' => $amount, 'memo' => $rep->receipt_number]];
                if ($alloc['principal'] > 0) {
                    $lines[] = ['account' => Accounts::LOAN_RECEIVABLE, 'credit' => $alloc['principal'], 'memo' => 'Principal '.$loan->loan_number];
                }
                if ($alloc['interest'] > 0) {
                    $lines[] = ['account' => Accounts::INTEREST_INCOME, 'credit' => $alloc['interest'], 'memo' => 'Interest '.$loan->loan_number];
                }
                $je = $this->ledger->post('repayment', $date, "Repayment {$rep->receipt_number} — {$loan->loan_number} ({$loan->borrower->full_name})", $lines, [
                    'source' => $rep, 'loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'idempotency_key' => 'rep:'.$key,
                ]);
                $rep->update(['journal_entry_id' => $je->id]);

                $this->loans->refreshStatus($loan);
                $this->audit->financial('repayment.recorded', $rep, [
                    'amount' => $amount, 'principal' => $alloc['principal'], 'interest' => $alloc['interest'], 'mode' => $mode, 'type' => $type,
                ], ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $rep->receipt_number, 'effective_date' => $date]);

                return $rep->fresh(['loan', 'borrower', 'allocations']);
            });
        } catch (UniqueConstraintViolationException $e) {
            if (str_contains($e->getMessage(), 'idempotency_key')) {
                throw new DuplicateTransactionException;
            }
            throw $e;
        }
    }

    /**
     * Early settlement: pay all remaining principal + (remaining interest − approved waiver).
     * The waived part is recorded as cancelled future interest (memo, no ledger effect).
     */
    public function settle(Loan $loan, array $data, int $interestWaiver = 0, ?string $waiverReason = null): Repayment
    {
        return DB::transaction(function () use ($loan, $data, $interestWaiver, $waiverReason) {
            $s = $loan->summary();
            if ($interestWaiver < 0 || $interestWaiver > $s['remaining_interest']) {
                throw new FinancialException(__('Waiver cannot exceed the remaining interest :i.', ['i' => inr($s['remaining_interest'])]));
            }
            if ($interestWaiver > 0 && ! trim((string) $waiverReason)) {
                throw new FinancialException(__('A reason is required for an interest waiver.'));
            }
            $payable = $s['remaining_principal'] + $s['remaining_interest'] - $interestWaiver;
            if ((int) $data['amount'] !== $payable) {
                throw new FinancialException(__('Settlement amount must be exactly :a.', ['a' => inr($payable)]));
            }
            $rep = $this->record($loan, $data + [
                'mode' => 'manual', 'principal_part' => $s['remaining_principal'],
                'interest_part' => $s['remaining_interest'] - $interestWaiver, 'payment_type' => 'settlement',
            ]);
            if ($interestWaiver > 0) {
                $this->loans->waiveInterest($loan->fresh(), $interestWaiver, $waiverReason, $data['received_on'], 'settlement');
            }

            return $rep;
        });
    }

    private function inferType(string $mode, int $amount, int $outstanding, $installments, string $date): string
    {
        if ($mode === 'principal_only' || $mode === 'interest_only' || $mode === 'manual') {
            return $mode;
        }
        if ($amount === $outstanding) {
            return 'full';
        }
        $dueNow = $installments->filter(fn ($i) => $i->due_date->toDateString() <= $date)->sum(fn ($i) => $i->remaining());
        $next = $installments->first(fn ($i) => $i->remaining() > 0);
        if ($amount > max($dueNow, $next?->remaining() ?? 0)) {
            return 'advance';
        }
        if ($next && $amount === $next->remaining()) {
            return 'installment';
        }

        return 'partial';
    }
}
