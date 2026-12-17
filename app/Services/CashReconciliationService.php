<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Models\CashAccount;
use App\Models\CashReconciliation;
use Illuminate\Support\Facades\DB;

/**
 * Physical cash count vs recorded (ledger) balance.
 * Optional authorized adjustment:
 *   Shortage: Dr Cash Shortage (expense)  Cr Cash
 *   Excess:   Dr Cash                      Cr Other Income
 */
class CashReconciliationService
{
    public const DENOMINATIONS = [500, 200, 100, 50, 20, 10, 5, 2, 1];

    public function __construct(private AccountingService $ledger, private AuditLogger $audit) {}

    public function reconcile(CashAccount $cash, string $date, int $physical, array $denominations = [], ?string $notes = null, bool $postAdjustment = false): CashReconciliation
    {
        return DB::transaction(function () use ($cash, $date, $physical, $denominations, $notes, $postAdjustment) {
            $recorded = $this->ledger->balance($cash->account_id, $date);
            $diff = $physical - $recorded;
            $rec = CashReconciliation::create([
                'cash_account_id' => $cash->id, 'reconciliation_date' => $date,
                'recorded_balance' => $recorded, 'physical_balance' => $physical, 'difference' => $diff,
                'denominations' => $denominations ?: null, 'notes' => $notes,
                'status' => $diff === 0 ? 'matched' : 'difference_noted', 'reconciled_by' => auth()->id(),
            ]);

            if ($diff !== 0 && $postAdjustment) {
                $lines = $diff < 0
                    ? [['account' => Accounts::CASH_SHORTAGE, 'debit' => -$diff, 'memo' => 'Cash shortage'], ['account' => $cash->account_id, 'credit' => -$diff]]
                    : [['account' => $cash->account_id, 'debit' => $diff], ['account' => Accounts::OTHER_INCOME, 'credit' => $diff, 'memo' => 'Cash excess']];
                $je = $this->ledger->post('cash_adjustment', $date, "Cash reconciliation adjustment — {$cash->name}", $lines, ['source' => $rec]);
                $rec->update(['adjustment_journal_entry_id' => $je->id, 'status' => 'adjusted']);
            }
            $this->audit->financial('cash.reconciled', $rec, ['recorded' => $recorded, 'physical' => $physical, 'difference' => $diff, 'adjusted' => $postAdjustment],
                ['effective_date' => $date]);

            return $rec;
        });
    }
}
