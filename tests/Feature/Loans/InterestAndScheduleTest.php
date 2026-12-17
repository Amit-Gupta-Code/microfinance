<?php

namespace Tests\Feature\Loans;

use App\Exceptions\FinancialException;
use App\Models\Loan;
use App\Services\InterestCalculatorService;
use App\Services\LoanService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InterestAndScheduleTest extends TestCase
{
    use RefreshDatabase;

    private InterestCalculatorService $calc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBusiness();
        $this->calc = app(InterestCalculatorService::class);
    }

    private function terms(array $t): array
    {
        return $t + ['start_date' => '2026-01-01', 'duration_unit' => 'months'];
    }

    private function assertScheduleConsistent(array $r): void
    {
        $rows = collect($r['schedule']);
        $this->assertSame($r['principal'], $rows->sum('principal'), 'principal parts add up');
        $this->assertSame($r['total_interest'], $rows->sum('interest'), 'interest parts add up');
        $this->assertSame($r['total_payable'], $rows->sum('total'), 'installments add up to total payable');
        $this->assertSame($r['principal'] + $r['total_interest'], $r['total_payable']);
        foreach ($rows as $row) {
            $this->assertSame($row['principal'] + $row['interest'], $row['total']);
        }
    }

    #[Test]
    public function fixed_interest_amount_math_case(): void
    {
        $r = $this->calc->calculate($this->terms(['principal' => 20000_00, 'interest_method' => 'fixed_amount', 'fixed_interest_amount' => 5000_00,
            'duration_value' => 30, 'duration_unit' => 'days', 'frequency' => 'single']));
        $this->assertSame(5000_00, $r['total_interest']);
        $this->assertSame(25000_00, $r['total_payable']);
        $this->assertSame(1, $r['installments_count']);
        $this->assertSame('2026-01-31', $r['maturity_date']);
        $this->assertSame('304.1666', $r['annualized_rate']);
        $this->assertFalse($r['compliance']['ok'], 'The math case exceeds the default 36% limit and must be flagged');
        $this->assertScheduleConsistent($r);
    }

    #[Test]
    public function flat_monthly_rate_over_the_whole_term(): void
    {
        $r = $this->calc->calculate($this->terms(['principal' => 10000_00, 'interest_method' => 'flat_rate', 'interest_rate' => '2', 'rate_period' => 'monthly',
            'duration_value' => 6, 'frequency' => 'monthly']));
        $this->assertSame(1200_00, $r['total_interest']);
        $this->assertSame(6, $r['installments_count']);
        $this->assertSame('2026-02-01', $r['first_due_date']);
        $this->assertSame('2026-07-01', $r['maturity_date']);
        $this->assertScheduleConsistent($r);
    }

    #[Test]
    public function flat_rate_for_the_entire_term_with_weekly_installments(): void
    {
        $r = $this->calc->calculate($this->terms(['principal' => 10000_00, 'interest_method' => 'flat_rate', 'interest_rate' => '10', 'rate_period' => 'term',
            'duration_value' => 10, 'duration_unit' => 'weeks', 'frequency' => 'weekly']));
        $this->assertSame(1000_00, $r['total_interest']);
        $this->assertSame(10, $r['installments_count']);
        $this->assertSame(array_fill(0, 10, 1100_00), array_column($r['schedule'], 'total'));
        $this->assertScheduleConsistent($r);
    }

    #[Test]
    public function simple_annual_interest_uses_actual_days_over_365(): void
    {
        $r = $this->calc->calculate($this->terms(['principal' => 50000_00, 'interest_method' => 'simple_annual', 'interest_rate' => '24', 'rate_period' => 'annual',
            'duration_value' => 90, 'duration_unit' => 'days', 'frequency' => 'single']));
        $this->assertSame(2958_90, $r['total_interest']); // 50,000 × 24% × 90 / 365 = 2,958.90
        $this->assertScheduleConsistent($r);
    }

    #[Test]
    public function reducing_balance_emi_and_its_disclosed_rate(): void
    {
        $r = $this->calc->calculate($this->terms(['principal' => 100000_00, 'interest_method' => 'reducing_emi', 'interest_rate' => '12', 'rate_period' => 'annual',
            'duration_value' => 12, 'frequency' => 'monthly']));
        $this->assertSame(12, $r['installments_count']);
        $this->assertSame(1000_00, $r['schedule'][0]['interest'], 'First month interest = 1% of full principal');
        $this->assertLessThan($r['schedule'][0]['interest'], $r['schedule'][11]['interest'], 'Interest falls as principal is repaid');
        $this->assertEqualsWithDelta(6618_00, $r['total_interest'], 200_00);
        $this->assertSame('12.0000', $r['annualized_rate'], 'Nominal annual rate is disclosed for reducing balance loans');
        $this->assertScheduleConsistent($r);
    }

    #[Test]
    public function installments_are_rounded_to_the_rupee_and_the_final_one_absorbs_the_difference(): void
    {
        $r = $this->calc->calculate($this->terms(['principal' => 10000_00, 'interest_method' => 'fixed_amount', 'fixed_interest_amount' => 1000_00,
            'duration_value' => 3, 'frequency' => 'monthly']));
        $totals = array_column($r['schedule'], 'total');
        $this->assertSame([3667_00, 3667_00, 3666_00], $totals);
        foreach (array_slice($totals, 0, -1) as $t) {
            $this->assertSame(0, $t % 100, 'Regular installments are whole rupees');
        }
        $this->assertScheduleConsistent($r);
    }

    #[Test]
    public function custom_schedule_must_add_up_to_total_payable(): void
    {
        $base = $this->terms(['principal' => 10000_00, 'interest_method' => 'fixed_amount', 'fixed_interest_amount' => 1000_00, 'duration_value' => 3, 'frequency' => 'custom']);
        $ok = $this->calc->calculate($base + ['custom_schedule' => [['due_date' => '2026-02-01', 'amount' => 5000_00], ['due_date' => '2026-03-15', 'amount' => 6000_00]]]);
        $this->assertSame(2, $ok['installments_count']);
        $this->assertScheduleConsistent($ok);

        $this->expectException(FinancialException::class);
        $this->calc->calculate($base + ['custom_schedule' => [['due_date' => '2026-02-01', 'amount' => 5000_00], ['due_date' => '2026-03-15', 'amount' => 5000_00]]]);
    }

    #[Test]
    public function loans_above_the_configured_limits_are_refused(): void
    {
        $loans = app(LoanService::class);
        $terms = $this->terms(['principal' => 20000_00, 'interest_method' => 'fixed_amount', 'fixed_interest_amount' => 5000_00,
            'duration_value' => 30, 'duration_unit' => 'days', 'frequency' => 'single', 'funding_cash_account_id' => $this->office->id, 'start_date' => now()->toDateString()]);
        try {
            $loans->create($this->borrower(), $terms);
            $this->fail('A loan above the annualized limit was created');
        } catch (FinancialException) {
            $this->assertSame(0, Loan::count());
        }

        Settings::set('compliance.max_annualized_rate', '400');
        $loan = $loans->create($this->borrower(), $terms);
        Settings::set('compliance.max_principal', '1000000'); // limit lowered to ₹10,000 before approval
        try {
            $loans->approve($loan);
            $this->fail('A loan above the principal limit was approved');
        } catch (FinancialException) {
            $this->assertSame('draft', $loan->fresh()->status);
        }
    }

    #[Test]
    public function created_loan_stores_the_schedule_from_the_calculator(): void
    {
        Settings::set('compliance.max_annualized_rate', '36');
        $loan = app(LoanService::class)->create($this->borrower(), $this->terms(['principal' => 10000_00, 'interest_method' => 'flat_rate', 'interest_rate' => '2',
            'rate_period' => 'monthly', 'duration_value' => 6, 'frequency' => 'monthly', 'funding_cash_account_id' => $this->office->id]));
        $this->assertSame(1200_00, (int) $loan->total_interest);
        $this->assertSame(11200_00, (int) $loan->total_payable);
        $this->assertSame(6, $loan->installments()->count());
        $this->assertSame(11200_00, (int) $loan->installments()->sum('total_due'));
        $this->assertSame(0, $this->position()['outstanding_principal'], 'Creating a loan moves no money');
    }
}
