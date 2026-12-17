<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Exceptions\FinancialException;
use App\Models\CashAccount;
use App\Models\CashTransfer;
use App\Support\Sequence;
use Illuminate\Support\Facades\DB;

/**
 * Cash accounts represent WHERE recorded business money is held.
 * Internal transfers move it between holders; total business cash is unchanged
 * and a transfer is never income or expense.
 *
 *   Dr Receiving cash account   Cr Sending cash account
 */
class CashService
{
    public function __construct(private AccountingService $ledger, private AuditLogger $audit) {}

    public function createAccount(array $data): CashAccount
    {
        return DB::transaction(function () use ($data) {
            $acc = $this->ledger->createSubAccount(Accounts::CASH_GROUP, $data['name'], $data['name_hi'] ?? null, 'cash');
            $cash = CashAccount::create([
                'name' => $data['name'], 'name_hi' => $data['name_hi'] ?? null, 'type' => $data['type'],
                'account_id' => $acc->id, 'partner_id' => $data['partner_id'] ?? null, 'user_id' => $data['user_id'] ?? null,
                'bank_details' => $data['bank_details'] ?? null, 'notes' => $data['notes'] ?? null,
            ]);
            $this->audit->log('cash_account.created', $cash, [], $cash->only(['name', 'type']));

            return $cash;
        });
    }

    public function transfer(CashAccount $from, CashAccount $to, int $amount, string $date, ?string $notes = null, ?string $idempotencyKey = null): CashTransfer
    {
        if ($from->id === $to->id) {
            throw new FinancialException(__('Choose two different cash accounts.'));
        }
        if ($amount <= 0) {
            throw new FinancialException(__('Amount must be greater than zero.'));
        }

        return DB::transaction(function () use ($from, $to, $amount, $date, $notes, $idempotencyKey) {
            $this->ledger->assertSufficientCash($from, $amount);
            $t = CashTransfer::create([
                'transfer_number' => Sequence::next('TRF', 5, (int) substr($date, 0, 4)),
                'transfer_date' => $date, 'from_cash_account_id' => $from->id, 'to_cash_account_id' => $to->id,
                'amount' => $amount, 'notes' => $notes, 'status' => 'posted', 'created_by' => auth()->id(),
            ]);
            $je = $this->ledger->post('cash_transfer', $date, "Internal transfer {$from->name} → {$to->name}", [
                ['account' => $to->account_id, 'debit' => $amount, 'memo' => 'Received from '.$from->name],
                ['account' => $from->account_id, 'credit' => $amount, 'memo' => 'Given to '.$to->name],
            ], ['source' => $t, 'idempotency_key' => $idempotencyKey]);
            $t->update(['journal_entry_id' => $je->id]);
            $this->audit->financial('cash.transfer', $t, ['amount' => $amount, 'from' => $from->name, 'to' => $to->name],
                ['reference' => $t->transfer_number, 'effective_date' => $date]);

            return $t;
        });
    }

    /** Opening / receipts / payments / closing for every cash account on one day. */
    public function dailyCashReport(string $date): array
    {
        $prev = date('Y-m-d', strtotime($date.' -1 day'));
        $rows = [];
        foreach (CashAccount::with('account')->orderBy('id')->get() as $c) {
            $opening = $this->ledger->balance($c->account_id, $prev);
            $mv = $this->ledger->movement($c->account_id, $date, $date);
            $rows[] = [
                'account' => $c,
                'opening' => $opening,
                'receipts' => $mv['debit'],
                'payments' => $mv['credit'],
                'closing' => $opening + $mv['debit'] - $mv['credit'],
            ];
        }

        return $rows;
    }

    /** Who holds the money: partner hands, staff hands, office, bank. */
    public function holdings(?string $asOf = null): array
    {
        $out = ['office' => 0, 'owner' => 0, 'partner' => 0, 'staff' => 0, 'bank' => 0];
        $accounts = [];
        foreach (CashAccount::orderBy('id')->get() as $c) {
            $bal = $this->ledger->balance($c->account_id, $asOf);
            $out[$c->type] = ($out[$c->type] ?? 0) + $bal;
            $accounts[] = ['account' => $c, 'balance' => $bal];
        }

        return ['by_type' => $out, 'accounts' => $accounts, 'total' => array_sum($out)];
    }
}
