<?php

namespace Tests;

use App\Models\Borrower;
use App\Models\CashAccount;
use App\Models\Loan;
use App\Models\Partner;
use App\Models\User;
use App\Services\CapitalService;
use App\Services\DashboardService;
use App\Services\LoanService;
use App\Services\PartnerService;
use App\Services\SetupService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected User $owner;

    protected CashAccount $office;

    protected Partner $partnerA;

    /** Private documents, signatures and agreement files go to a fake disk, never real storage. */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** Fresh business: chart of accounts, roles, an owner and one partner (100% profit share). */
    protected function setUpBusiness(): void
    {
        app(SetupService::class)->run();
        $this->owner = app(SetupService::class)->createUser('Owner', 'owner@test.local', 'password', 'owner');
        $this->actingAs($this->owner);
        $this->office = CashAccount::where('type', 'office')->firstOrFail();
        $this->partnerA = app(PartnerService::class)->create(['name' => 'Partner A', 'type' => 'owner', 'profit_share_percent' => 100]);
        Settings::set('loans.require_signed_agreement', '0');
    }

    protected function openingCapital(int $rupees, ?string $date = null): void
    {
        app(CapitalService::class)->contribute($this->partnerA, 'opening', $rupees * 100, $this->office, $date ?? now()->subDays(60)->toDateString());
    }

    protected function borrower(array $attrs = []): Borrower
    {
        return Borrower::create($attrs + [
            'borrower_code' => 'BOR-T-'.Str::random(6),
            'full_name' => 'Test Borrower '.Str::random(4),
            'relation_name' => 'Test Father',
            'mobile' => '9'.random_int(100000000, 999999999),
        ]);
    }

    /** Create + approve + disburse a loan using the real services. */
    protected function disbursedLoan(array $terms = [], ?string $disburseOn = null, ?Borrower $borrower = null): Loan
    {
        $start = $terms['start_date'] ?? now()->subDays(30)->toDateString();
        $loans = app(LoanService::class);
        $loan = $loans->create($borrower ?? $this->borrower(), $terms + [
            'principal' => 20000_00,
            'interest_method' => 'fixed_amount',
            'fixed_interest_amount' => 5000_00,
            'duration_value' => 30,
            'duration_unit' => 'days',
            'frequency' => 'single',
            'start_date' => $start,
            'funding_cash_account_id' => $this->office->id,
        ]);
        $loans->approve($loan);
        $loans->disburse($loan->fresh(), ['disbursed_on' => $disburseOn ?? $start, 'cash_account_id' => $this->office->id]);

        return $loan->fresh();
    }

    protected function position(?string $asOf = null): array
    {
        return app(DashboardService::class)->position($asOf);
    }

    protected function key(): string
    {
        return (string) Str::uuid();
    }
}
