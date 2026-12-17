<?php

namespace Tests\Feature\Accounting;

use App\Exceptions\FinancialException;
use App\Models\AccountingPeriod;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\AccountingService;
use App\Services\CapitalService;
use App\Services\CashService;
use App\Services\ExpenseService;
use App\Services\PartnerService;
use App\Services\RepaymentService;
use App\Services\TransactionReversalService;
use App\Support\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LedgerRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBusiness();
        Settings::set('compliance.max_annualized_rate', '400'); // the ₹20,000 / ₹5,000 / 30-day case is a math test only
    }

    private function repayInFull($loan): void
    {
        app(RepaymentService::class)->record($loan->fresh(), ['amount' => $loan->fresh()->summary()['outstanding'], 'received_on' => now()->toDateString(),
            'cash_account_id' => $this->office->id, 'idempotency_key' => $this->key()]);
    }

    #[Test]
    public function opening_capital_is_recorded_once_and_is_not_income(): void
    {
        $this->openingCapital(500000);
        $p = $this->position();
        $this->assertSame(500000_00, $p['starting_capital']);
        $this->assertSame(500000_00, $p['available_cash']);
        $this->assertSame(500000_00, $p['net_capital']);
        $this->assertSame(0, $p['realized_net_profit']);

        $this->expectException(FinancialException::class);
        $this->openingCapital(100000);
    }

    #[Test]
    public function additional_capital_increases_capital_added_but_never_profit(): void
    {
        $this->openingCapital(500000);
        app(CapitalService::class)->contribute($this->partnerA, 'additional', 100000_00, $this->office, now()->toDateString());
        $p = $this->position();
        $this->assertSame(500000_00, $p['starting_capital']);
        $this->assertSame(600000_00, $p['capital_added']);
        $this->assertSame(600000_00, $p['available_cash']);
        $this->assertSame(0, $p['realized_net_profit']);
        $this->assertSame(600000_00, $p['book_value']);
    }

    #[Test]
    public function unbalanced_entries_are_rejected_and_posted_lines_are_immutable(): void
    {
        $this->openingCapital(1000);
        $ledger = app(AccountingService::class);
        try {
            $ledger->post('expense', now()->toDateString(), 'Broken', [['account' => '5100', 'debit' => 100], ['account' => $this->office->account_id, 'credit' => 99]]);
            $this->fail('Unbalanced entry was accepted');
        } catch (FinancialException) {
            $this->assertTrue(true);
        }

        $line = JournalLine::first();
        try {
            $line->update(['debit' => 1]);
            $this->fail('Model allowed editing a posted line');
        } catch (\Throwable) {
            $this->assertTrue(true);
        }
        $this->expectException(QueryException::class); // database trigger, even bypassing Eloquent
        DB::table('journal_lines')->where('id', $line->id)->update(['debit' => 1]);
    }

    #[Test]
    public function every_entry_balances_and_trial_balance_agrees(): void
    {
        $this->openingCapital(500000);
        $loan = $this->disbursedLoan();
        app(RepaymentService::class)->record($loan, ['amount' => 6000_00, 'received_on' => now()->toDateString(), 'cash_account_id' => $this->office->id, 'idempotency_key' => $this->key()]);
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertSame((int) $e->lines->sum('debit'), (int) $e->lines->sum('credit'), $e->entry_number);
        }
        $tb = app(AccountingService::class)->trialBalance();
        $this->assertTrue($tb['balanced']);
        $this->assertSame(0, app(AccountingService::class)->integrityReport()['unbalanced_entries']);
    }

    #[Test]
    public function insufficient_cash_blocks_disbursement_and_withdrawal(): void
    {
        $this->openingCapital(10000);
        try {
            $this->disbursedLoan();
            $this->fail('Disbursed more than available cash');
        } catch (FinancialException) {
            $this->assertSame(10000_00, $this->position()['available_cash']);
        }
        $this->expectException(FinancialException::class);
        app(CapitalService::class)->withdraw($this->partnerA, 'capital', 20000_00, $this->office, now()->toDateString());
    }

    #[Test]
    public function cash_transfer_moves_money_between_holders_without_creating_income(): void
    {
        $this->openingCapital(50000);
        $staff = app(CashService::class)->createAccount(['name' => 'Cash with staff', 'type' => 'staff']);
        app(CashService::class)->transfer($this->office, $staff, 7000_00, now()->toDateString(), 'Float for collections');
        $this->assertSame(43000_00, $this->office->balance());
        $this->assertSame(7000_00, $staff->balance());
        $p = $this->position();
        $this->assertSame(50000_00, $p['available_cash']);
        $this->assertSame(0, $p['realized_net_profit']);
        $this->expectException(FinancialException::class);
        app(CashService::class)->transfer($staff, $this->office, 8000_00, now()->toDateString());
    }

    #[Test]
    public function pending_expenses_have_no_effect_until_approved(): void
    {
        $this->openingCapital(50000);
        $svc = app(ExpenseService::class);
        $e = $svc->create(['expense_date' => now()->toDateString(), 'amount' => 1200_00, 'expense_category_id' => ExpenseCategory::value('id'),
            'cash_account_id' => $this->office->id, 'description' => 'Stationery'], false);
        $this->assertSame('pending', $e->status);
        $this->assertSame(50000_00, $this->position()['available_cash']);
        $svc->approve($e);
        $p = $this->position();
        $this->assertSame(48800_00, $p['available_cash']);
        $this->assertSame(1200_00, $p['total_expenses']);
        $this->assertSame(-1200_00, $p['realized_net_profit']);
    }

    #[Test]
    public function expected_interest_is_never_income_and_cannot_be_distributed(): void
    {
        $this->openingCapital(100000);
        $this->disbursedLoan();
        $p = $this->position();
        $this->assertSame(0, $p['interest_collected']);
        $this->assertSame(0, $p['realized_net_profit']);
        $this->assertSame(5000_00, $p['remaining_expected_interest']);
        $this->assertSame($p['book_value'] + 5000_00, $p['projected_value']);
        $this->assertSame(0, app(PartnerService::class)->undistributedProfit());
        $this->expectException(FinancialException::class);
        app(PartnerService::class)->distribute(1_00, now()->toDateString());
    }

    #[Test]
    public function partner_profit_withdrawal_is_limited_to_distributed_profit(): void
    {
        $this->openingCapital(100000);
        $this->repayInFull($this->disbursedLoan());
        $this->assertSame(5000_00, app(PartnerService::class)->undistributedProfit());
        app(PartnerService::class)->distribute(5000_00, now()->toDateString());
        $this->assertSame(0, app(PartnerService::class)->undistributedProfit());
        $capital = app(CapitalService::class);
        try {
            $capital->withdraw($this->partnerA, 'profit', 5000_01, $this->office, now()->toDateString());
            $this->fail('Withdrew more profit than distributed');
        } catch (FinancialException) {
            $this->assertTrue(true);
        }
        $capital->withdraw($this->partnerA, 'profit', 2000_00, $this->office, now()->toDateString());
        $p = $this->position();
        $this->assertSame(2000_00, $p['profit_withdrawn']);
        $this->assertSame(103000_00, $p['available_cash']);
        $this->assertSame(5000_00, $p['realized_net_profit'], 'Withdrawing profit does not change profit earned');
    }

    #[Test]
    public function reinvested_profit_is_not_double_counted_as_new_capital(): void
    {
        $this->openingCapital(100000);
        $this->repayInFull($this->disbursedLoan());
        app(PartnerService::class)->distribute(5000_00, now()->toDateString());
        $before = $this->position();
        app(CapitalService::class)->reinvest($this->partnerA, 3000_00, now()->toDateString());
        $after = $this->position();
        $this->assertSame($before['capital_added'], $after['capital_added']);
        $this->assertSame(3000_00, $after['reinvested']);
        $this->assertSame($before['available_cash'], $after['available_cash']);
        $this->assertSame($before['net_capital'] + 3000_00, $after['net_capital']);
        $this->assertSame($before['book_value'], $after['book_value']);
    }

    #[Test]
    public function dashboard_figures_reconcile_with_the_ledger(): void
    {
        $this->openingCapital(500000);
        $loan = $this->disbursedLoan();
        app(RepaymentService::class)->record($loan, ['amount' => 6000_00, 'received_on' => now()->toDateString(), 'cash_account_id' => $this->office->id, 'idempotency_key' => $this->key()]);
        app(ExpenseService::class)->create(['expense_date' => now()->toDateString(), 'amount' => 500_00, 'expense_category_id' => ExpenseCategory::value('id'),
            'cash_account_id' => $this->office->id, 'description' => 'Fuel'], true);
        $p = $this->position();
        $this->assertSame(500000_00 - 20000_00 + 6000_00 - 500_00, $p['available_cash']);
        $this->assertSame(19000_00, $p['outstanding_principal']);
        $this->assertSame(5000_00, $p['interest_collected']);
        $this->assertSame(4500_00, $p['realized_net_profit']);
        $this->assertSame($p['available_cash'] + $p['outstanding_principal'], $p['book_value']);
        $this->assertSame($p['net_capital'] + $p['realized_net_profit'] - $p['distributed_profit'], $p['book_value'] - 0);
        $this->assertSame(0, $p['remaining_expected_interest']);
        $this->assertSame($p['outstanding_principal'] + $p['remaining_expected_interest'], $p['total_receivable']);
    }

    #[Test]
    public function historical_position_is_reproducible_for_a_past_date(): void
    {
        $this->openingCapital(100000, now()->subDays(40)->toDateString());
        $loan = $this->disbursedLoan([], now()->subDays(30)->toDateString());
        $snapshot = $this->position(now()->subDays(10)->toDateString());
        app(RepaymentService::class)->record($loan, ['amount' => 25000_00, 'received_on' => now()->toDateString(), 'cash_account_id' => $this->office->id, 'idempotency_key' => $this->key()]);
        $this->assertSame($snapshot, $this->position(now()->subDays(10)->toDateString()));
        $this->assertSame(80000_00, $snapshot['available_cash']);
        $this->assertSame(20000_00, $snapshot['outstanding_principal']);
        $this->assertSame(0, $this->position()['outstanding_principal']);
    }

    #[Test]
    public function reversal_restores_balances_and_keeps_history(): void
    {
        $this->openingCapital(50000);
        $e = app(ExpenseService::class)->create(['expense_date' => now()->toDateString(), 'amount' => 900_00, 'expense_category_id' => ExpenseCategory::value('id'),
            'cash_account_id' => $this->office->id, 'description' => 'Wrong amount'], true);
        $rev = app(TransactionReversalService::class)->reverseEntry($e->journalEntry, 'Entered twice by mistake');
        $this->assertSame(50000_00, $this->position()['available_cash']);
        $this->assertSame('reversed', $e->journalEntry->fresh()->status);
        $this->assertSame('reversed', Expense::find($e->id)->status);
        $this->assertSame($e->journal_entry_id, $rev->reversal_of_id);
        $this->assertSame(2, JournalEntry::where('type', '!=', 'capital_contribution')->count());
        $this->expectException(FinancialException::class);
        app(TransactionReversalService::class)->reverseEntry($e->journalEntry->fresh(), 'Second reversal attempt');
    }

    #[Test]
    public function locked_accounting_period_blocks_new_entries(): void
    {
        $this->openingCapital(50000, now()->subDays(20)->toDateString());
        AccountingPeriod::create(['name' => 'Closed', 'start_date' => now()->subMonths(2)->toDateString(), 'end_date' => now()->subDays(5)->toDateString(), 'status' => 'locked']);
        $this->expectException(FinancialException::class);
        app(CashService::class)->transfer($this->office, app(CashService::class)->createAccount(['name' => 'Bank', 'type' => 'bank']), 100_00, now()->subDays(10)->toDateString());
    }
}
