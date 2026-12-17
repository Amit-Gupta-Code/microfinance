<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Exceptions\FinancialException;
use App\Models\CashAccount;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Support\Sequence;
use Illuminate\Support\Facades\DB;

/**
 * Business expenses. Pending expenses have NO ledger effect; on approval they post:
 *   Dr Expense category account   Cr Cash account
 * Owner / partner withdrawals are NOT expenses (see CapitalService).
 */
class ExpenseService
{
    public function __construct(private AccountingService $ledger, private AuditLogger $audit) {}

    public function createCategory(string $name, ?string $nameHi = null): ExpenseCategory
    {
        $acc = $this->ledger->createSubAccount(Accounts::OPERATING_EXPENSES, $name, $nameHi, 'operating_expense');

        return ExpenseCategory::create(['name' => $name, 'name_hi' => $nameHi, 'account_id' => $acc->id]);
    }

    public function create(array $data, bool $approveNow = false, ?string $idempotencyKey = null): Expense
    {
        if (($data['amount'] ?? 0) <= 0) {
            throw new FinancialException(__('Amount must be greater than zero.'));
        }

        return DB::transaction(function () use ($data, $approveNow, $idempotencyKey) {
            $expense = Expense::create([
                'expense_number' => Sequence::next('EXP', 5, (int) substr($data['expense_date'], 0, 4)),
                'expense_date' => $data['expense_date'],
                'amount' => $data['amount'],
                'expense_category_id' => $data['expense_category_id'],
                'cash_account_id' => $data['cash_account_id'],
                'paid_by_user_id' => $data['paid_by_user_id'] ?? null,
                'paid_by_name' => $data['paid_by_name'] ?? null,
                'description' => $data['description'],
                'bill_path' => $data['bill_path'] ?? null,
                'approval_status' => 'pending',
                'status' => 'pending',
                'created_by' => auth()->id(),
            ]);
            $this->audit->log('expense.created', $expense, [], ['amount' => $expense->amount, 'description' => $expense->description]);

            return $approveNow ? $this->approve($expense, $idempotencyKey) : $expense;
        });
    }

    public function approve(Expense $expense, ?string $idempotencyKey = null): Expense
    {
        return DB::transaction(function () use ($expense, $idempotencyKey) {
            $expense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ($expense->status !== 'pending') {
                throw new FinancialException(__('Only pending expenses can be approved.'));
            }
            $cash = CashAccount::findOrFail($expense->cash_account_id);
            $this->ledger->assertSufficientCash($cash, (int) $expense->amount);
            $category = $expense->category;
            $je = $this->ledger->post('expense', $expense->expense_date->toDateString(),
                "Expense {$expense->expense_number}: {$category->name} — {$expense->description}", [
                    ['account' => $category->account_id, 'debit' => (int) $expense->amount, 'memo' => $expense->description],
                    ['account' => $cash->account_id, 'credit' => (int) $expense->amount, 'memo' => $cash->name],
                ], ['source' => $expense, 'idempotency_key' => $idempotencyKey]);
            $expense->update([
                'approval_status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now(),
                'status' => 'posted', 'journal_entry_id' => $je->id,
            ]);
            $this->audit->financial('expense.posted', $expense, ['amount' => $expense->amount, 'category' => $category->name],
                ['reference' => $expense->expense_number, 'effective_date' => $expense->expense_date->toDateString()]);

            return $expense->fresh();
        });
    }

    public function reject(Expense $expense, string $reason): Expense
    {
        if ($expense->status !== 'pending') {
            throw new FinancialException(__('Only pending expenses can be rejected.'));
        }
        $expense->update(['approval_status' => 'rejected', 'status' => 'rejected', 'rejection_reason' => $reason, 'approved_by' => auth()->id(), 'approved_at' => now()]);
        $this->audit->log('expense.rejected', $expense, [], ['status' => 'rejected'], $reason);

        return $expense;
    }
}
