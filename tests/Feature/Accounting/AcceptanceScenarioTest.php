<?php

namespace Tests\Feature\Accounting;

use App\Models\ExpenseCategory;
use App\Services\AccountingService;
use App\Services\ExpenseService;
use App\Services\RepaymentService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Section 11 — Financial calculation acceptance test.
 * Uses ONLY the real services so the ledger, schedule and dashboard must agree.
 *
 * NOTE: ₹5,000 interest on ₹20,000 for 30 days is a mathematical test case only
 * (≈304% annualized). The compliance ceiling is raised for this test explicitly; it is
 * not a default product and is not represented as legally permitted.
 */
class AcceptanceScenarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_acceptance_scenario(): void
    {
        $this->setUpBusiness();
        Settings::set('compliance.max_annualized_rate', '400');

        // STEP 1 — Opening capital ₹5,00,000
        $this->openingCapital(500000);
        $p = $this->position();
        $this->assertSame(500000_00, $p['available_cash']);
        $this->assertSame(0, $p['outstanding_principal']);
        $this->assertSame(0, $p['realized_net_profit']);
        $this->assertSame(500000_00, $p['starting_capital']);

        // STEP 2 — Disburse ₹20,000 with demo contractual interest ₹5,000
        $loan = $this->disbursedLoan(['start_date' => now()->subDays(10)->toDateString()]);
        $this->assertSame(25000_00, (int) $loan->total_payable);
        $p = $this->position();
        $this->assertSame(480000_00, $p['available_cash']);
        $this->assertSame(20000_00, $p['outstanding_principal']);
        $this->assertSame(5000_00, $p['remaining_expected_interest']);
        $this->assertSame(25000_00, $p['total_receivable']);
        $this->assertSame(0, $p['realized_net_profit']);
        $this->assertSame(500000_00, $p['book_value']);
        $this->assertSame(505000_00, $p['projected_value']);

        // STEP 3 — Repayment ₹10,000 allocated Principal ₹8,000 + Interest ₹2,000
        $repay = app(RepaymentService::class);
        $repay->record($loan, [
            'amount' => 10000_00, 'received_on' => now()->subDays(5)->toDateString(), 'cash_account_id' => $this->office->id,
            'mode' => 'manual', 'principal_part' => 8000_00, 'interest_part' => 2000_00, 'idempotency_key' => $this->key(),
        ]);
        $p = $this->position();
        $this->assertSame(490000_00, $p['available_cash']);
        $this->assertSame(12000_00, $p['outstanding_principal']);
        $this->assertSame(3000_00, $p['remaining_expected_interest']);
        $this->assertSame(15000_00, $p['total_receivable']);
        $this->assertSame(2000_00, $p['realized_net_profit']);
        $this->assertSame(502000_00, $p['book_value']);
        $this->assertSame(505000_00, $p['projected_value']);
        $s = $loan->fresh()->summary();
        $this->assertSame(12000_00, $s['remaining_principal']);
        $this->assertSame(3000_00, $s['remaining_interest']);

        // STEP 4 — Remaining ₹15,000
        $repay->record($loan->fresh(), [
            'amount' => 15000_00, 'received_on' => now()->toDateString(), 'cash_account_id' => $this->office->id,
            'idempotency_key' => $this->key(),
        ]);
        $p = $this->position();
        $this->assertSame(505000_00, $p['available_cash']);
        $this->assertSame(0, $p['outstanding_principal']);
        $this->assertSame(0, $p['remaining_expected_interest']);
        $this->assertSame(5000_00, $p['realized_net_profit']);
        $this->assertSame('completed', $loan->fresh()->status);

        // STEP 5 — Business expense ₹1,000
        app(ExpenseService::class)->create([
            'expense_date' => now()->toDateString(), 'amount' => 1000_00,
            'expense_category_id' => ExpenseCategory::first()->id, 'cash_account_id' => $this->office->id,
            'description' => 'Stationery',
        ], approveNow: true);
        $p = $this->position();
        $this->assertSame(504000_00, $p['available_cash']);
        $this->assertSame(4000_00, $p['realized_net_profit']);
        $this->assertSame(504000_00, $p['book_value']);

        // Ledger integrity: every entry balanced; trial balance balanced.
        $integrity = app(AccountingService::class)->integrityReport();
        $this->assertSame(0, $integrity['unbalanced_entries']);
        $this->assertTrue($integrity['trial_balance_balanced']);

        // Historical position: as of the day after disbursement, before any repayment.
        $hist = $this->position(now()->subDays(9)->toDateString());
        $this->assertSame(480000_00, $hist['available_cash']);
        $this->assertSame(20000_00, $hist['outstanding_principal']);
        $this->assertSame(5000_00, $hist['remaining_expected_interest']);
    }
}
