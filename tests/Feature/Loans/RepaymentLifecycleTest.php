<?php

namespace Tests\Feature\Loans;

use App\Exceptions\DuplicateTransactionException;
use App\Exceptions\FinancialException;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\Repayment;
use App\Services\LoanService;
use App\Services\RepaymentService;
use App\Services\TransactionReversalService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RepaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private RepaymentService $repayments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBusiness();
        Settings::set('compliance.max_annualized_rate', '400');
        $this->openingCapital(500000);
        $this->repayments = app(RepaymentService::class);
    }

    private function pay(Loan $loan, int $amount, array $extra = []): Repayment
    {
        return $this->repayments->record($loan->fresh(), $extra + ['amount' => $amount, 'received_on' => now()->toDateString(), 'cash_account_id' => $this->office->id, 'idempotency_key' => $this->key()]);
    }

    private function monthlyLoan(?string $start = null): Loan
    {
        return $this->disbursedLoan(['interest_method' => 'flat_rate', 'interest_rate' => '2', 'rate_period' => 'monthly', 'fixed_interest_amount' => null,
            'principal' => 12000_00, 'duration_value' => 3, 'duration_unit' => 'months', 'frequency' => 'monthly', 'start_date' => $start ?? now()->toDateString()]);
    }

    #[Test]
    public function partial_payment_goes_to_interest_first_then_principal(): void
    {
        $loan = $this->disbursedLoan();
        $rep = $this->pay($loan, 6000_00);
        $this->assertSame(5000_00, (int) $rep->interest_amount);
        $this->assertSame(1000_00, (int) $rep->principal_amount);
        $s = $loan->fresh()->summary();
        $this->assertSame(19000_00, $s['remaining_principal']);
        $this->assertSame(0, $s['remaining_interest']);
        $this->assertSame('partially_paid', $loan->fresh()->status);
        $this->assertSame(5000_00, $this->position()['interest_collected']);
    }

    #[Test]
    public function full_repayment_closes_the_loan(): void
    {
        $loan = $this->disbursedLoan();
        $this->pay($loan, 25000_00);
        $loan->refresh();
        $this->assertSame('completed', $loan->status);
        $this->assertSame(0, $loan->summary()['outstanding']);
        $this->assertSame(505000_00, $this->position()['available_cash']);
        $this->assertSame(5000_00, $this->position()['realized_net_profit']);
    }

    #[Test]
    public function advance_payment_is_applied_to_future_installments_in_order(): void
    {
        $loan = $this->monthlyLoan();
        $inst = $loan->installments()->get();
        $rep = $this->pay($loan, (int) ($inst[0]->total_due + $inst[1]->total_due));
        $inst = $loan->installments()->get();
        $this->assertSame(['paid', 'paid', 'pending'], $inst->pluck('status')->all());
        $this->assertSame(2, $rep->allocations()->count());
    }

    #[Test]
    public function overpayment_is_refused(): void
    {
        $loan = $this->disbursedLoan();
        $this->expectException(FinancialException::class);
        $this->pay($loan, 25000_01);
    }

    #[Test]
    public function duplicate_submission_with_the_same_key_records_only_once(): void
    {
        $loan = $this->disbursedLoan();
        $key = $this->key();
        $this->pay($loan, 1000_00, ['idempotency_key' => $key]);
        try {
            $this->pay($loan, 1000_00, ['idempotency_key' => $key]);
            $this->fail('Duplicate payment was recorded');
        } catch (DuplicateTransactionException $e) {
            $this->assertNotNull($e->existingId);
        }
        $this->assertSame(1, Repayment::count());
        $this->assertSame(1, JournalEntry::where('type', 'repayment')->count());
    }

    #[Test]
    public function concurrent_payments_cannot_exceed_the_outstanding_amount(): void
    {
        $loan = $this->disbursedLoan();
        $stale = $loan->fresh(); // both collectors opened the loan at the same time
        $this->pay($loan, 20000_00);
        try {
            $this->repayments->record($stale, ['amount' => 20000_00, 'received_on' => now()->toDateString(), 'cash_account_id' => $this->office->id, 'idempotency_key' => $this->key()]);
            $this->fail('Second concurrent payment over-collected');
        } catch (FinancialException) {
            $this->assertSame(5000_00, $loan->fresh()->summary()['outstanding']);
        }
    }

    #[Test]
    public function payment_dates_must_be_between_disbursement_and_today(): void
    {
        $loan = $this->disbursedLoan([], now()->subDays(10)->toDateString());
        foreach ([now()->subDays(11)->toDateString(), now()->addDay()->toDateString()] as $bad) {
            try {
                $this->pay($loan, 100_00, ['received_on' => $bad]);
                $this->fail("Payment dated $bad accepted");
            } catch (FinancialException) {
                $this->assertSame(0, Repayment::count());
            }
        }
    }

    #[Test]
    public function payments_on_undisbursed_loans_are_refused(): void
    {
        $loan = app(LoanService::class)->create($this->borrower(), ['principal' => 20000_00, 'interest_method' => 'fixed_amount', 'fixed_interest_amount' => 5000_00,
            'duration_value' => 30, 'duration_unit' => 'days', 'frequency' => 'single', 'start_date' => now()->toDateString(), 'funding_cash_account_id' => $this->office->id]);
        $this->expectException(FinancialException::class);
        $this->pay($loan, 100_00);
    }

    #[Test]
    public function early_settlement_with_an_approved_interest_waiver(): void
    {
        $loan = $this->monthlyLoan();
        $s = $loan->summary();
        $this->assertSame(720_00, $s['remaining_interest']);
        $this->repayments->settle($loan, ['amount' => 12000_00 + 220_00, 'received_on' => now()->toDateString(), 'cash_account_id' => $this->office->id,
            'idempotency_key' => $this->key()], 500_00, 'Paid early within first week');
        $loan->refresh();
        $this->assertSame('completed', $loan->status);
        $p = $this->position();
        $this->assertSame(220_00, $p['interest_collected'], 'Only interest actually received is income');
        $this->assertSame(0, $p['remaining_expected_interest']);
        $this->assertSame(1, $loan->adjustments()->where('type', 'interest_waiver')->count());
    }

    #[Test]
    public function interest_waiver_reduces_expected_interest_without_touching_income(): void
    {
        $loan = $this->disbursedLoan();
        $entries = JournalEntry::count();
        app(LoanService::class)->waiveInterest($loan, 1000_00, 'Hardship approved by owner', now()->toDateString());
        $this->assertSame(JournalEntry::count(), $entries, 'Interest waiver is memo-only');
        $this->assertSame(4000_00, $loan->fresh()->summary()['remaining_interest']);
        $this->assertSame(4000_00, $this->position()['remaining_expected_interest']);
        $this->assertSame(0, $this->position()['interest_collected']);
    }

    #[Test]
    public function overdue_status_and_days_are_computed_without_penalties(): void
    {
        $loan = $this->disbursedLoan(['start_date' => now()->subDays(60)->toDateString()]);
        app(LoanService::class)->refreshStatus($loan);
        $loan->refresh();
        $this->assertSame('overdue', $loan->status);
        $s = $loan->summary();
        $this->assertSame(30, $s['overdue_days']);
        $this->assertSame(25000_00, $s['overdue_amount']);
        $this->assertSame(25000_00, (int) $loan->total_payable, 'No penalty or compounding is added');
    }

    #[Test]
    public function write_off_records_remaining_principal_as_credit_loss(): void
    {
        $loan = $this->disbursedLoan();
        $this->pay($loan, 6000_00);
        app(LoanService::class)->writeOff($loan->fresh(), 'Borrower migrated, unrecoverable', now()->toDateString());
        $p = $this->position();
        $this->assertSame('written_off', $loan->fresh()->status);
        $this->assertSame(0, $p['outstanding_principal']);
        $this->assertSame(19000_00, $p['credit_losses']);
        $this->assertSame(5000_00 - 19000_00, $p['realized_net_profit']);
        $this->assertSame(0, $p['remaining_expected_interest']);
    }

    #[Test]
    public function reversing_a_repayment_restores_the_schedule_and_balances(): void
    {
        $loan = $this->disbursedLoan();
        $before = $this->position();
        $rep = $this->pay($loan, 25000_00);
        $this->assertSame('completed', $loan->fresh()->status);
        app(TransactionReversalService::class)->reverseEntry($rep->journalEntry, 'Cheque bounced');
        $loan->refresh();
        $this->assertNotSame('completed', $loan->status);
        $this->assertSame(25000_00, $loan->summary()['outstanding']);
        $this->assertSame('reversed', $rep->fresh()->status);
        $this->assertSame($before['available_cash'], $this->position()['available_cash']);
        $this->assertSame(0, $this->position()['interest_collected']);
    }

    #[Test]
    public function restructure_preserves_original_schedule_and_never_adds_interest(): void
    {
        $loan = $this->monthlyLoan(now()->subMonths(2)->toDateString());
        $s = $loan->summary();
        app(LoanService::class)->restructure($loan, ['restructure_date' => now()->toDateString(), 'new_interest' => $s['remaining_interest'],
            'frequency' => 'monthly', 'duration_value' => 6, 'duration_unit' => 'months', 'first_due_date' => now()->addMonth()->toDateString(), 'reason' => 'Crop failure']);
        $loan->refresh();
        $this->assertSame(2, (int) $loan->schedule_version);
        $this->assertSame(3, $loan->allInstallments()->where('is_current', false)->count());
        $this->assertSame(6, $loan->installments()->count());
        $this->assertSame($s['outstanding'], $loan->summary()['outstanding']);
        $this->expectException(FinancialException::class);
        app(LoanService::class)->restructure($loan, ['restructure_date' => now()->toDateString(), 'new_interest' => $s['remaining_interest'] + 1,
            'frequency' => 'monthly', 'duration_value' => 6, 'duration_unit' => 'months', 'first_due_date' => now()->addMonth()->toDateString(), 'reason' => 'More interest']);
    }
}
