<?php

namespace Tests\Feature\Http;

use App\Models\BorrowerAddress;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\Repayment;
use App\Models\User;
use App\Services\AgreementService;
use App\Services\CashService;
use App\Services\ExpenseService;
use App\Services\FinancialReportService;
use App\Services\LoanService;
use App\Services\RepaymentService;
use App\Services\SetupService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Renders every screen as owner, partner and staff against realistic data, so that a
 * broken view, a missing relation or a permission leak shows up as a test failure.
 */
class PageSmokeTest extends TestCase
{
    use RefreshDatabase;

    private Loan $loan;

    private Loan $pendingLoan;

    private Repayment $repayment;

    private User $partnerUser;

    private User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpBusiness();
        $this->openingCapital(500000);

        $setup = app(SetupService::class);
        $this->partnerUser = $setup->createUser('Partner User', 'partner@test.local', 'password', 'partner');
        $this->staffUser = $setup->createUser('Staff User', 'staff@test.local', 'password', 'staff');
        $staffCash = app(CashService::class)->createAccount(['name' => 'Cash with Staff', 'type' => 'staff', 'user_id' => $this->staffUser->id]);

        $borrower = $this->borrower(['full_name' => 'Sita Devi', 'assigned_staff_id' => $this->staffUser->id]);
        BorrowerAddress::create(['borrower_id' => $borrower->id, 'type' => 'current', 'village' => 'Bagaha', 'district' => 'West Champaran', 'state' => 'Bihar']);
        $this->loan = $this->disbursedLoan(['assigned_staff_id' => $this->staffUser->id, 'interest_method' => 'flat_rate', 'interest_rate' => '2', 'rate_period' => 'monthly',
            'duration_value' => 3, 'duration_unit' => 'months', 'frequency' => 'monthly', 'fixed_interest_amount' => null], now()->subDays(45)->toDateString(), $borrower);
        $this->loan->update(['assigned_staff_id' => $this->staffUser->id]);

        $this->repayment = app(RepaymentService::class)->record($this->loan->fresh(), [
            'amount' => 3000_00, 'received_on' => now()->toDateString(), 'cash_account_id' => $staffCash->id, 'idempotency_key' => $this->key(), 'collected_by' => $this->staffUser->id,
        ]);
        app(CashService::class)->transfer($staffCash, $this->office, 3000_00, now()->toDateString(), 'Handover');
        app(ExpenseService::class)->create(['expense_date' => now()->toDateString(), 'amount' => 250_00, 'expense_category_id' => ExpenseCategory::value('id'),
            'cash_account_id' => $this->office->id, 'description' => 'Diesel for field visit'], true, $this->key());

        $this->pendingLoan = app(LoanService::class)->create($borrower, [
            'principal' => 10000_00, 'interest_method' => 'fixed_amount', 'fixed_interest_amount' => 500_00, 'duration_value' => 10, 'duration_unit' => 'weeks',
            'frequency' => 'weekly', 'start_date' => now()->toDateString(), 'funding_cash_account_id' => $this->office->id,
        ]);
        app(LoanService::class)->approve($this->pendingLoan);
        Settings::set('loans.require_signed_agreement', '1');
        app(AgreementService::class)->generate($this->pendingLoan->fresh(), 'hi');
    }

    /** @return array<int, string> */
    private function ownerPages(): array
    {
        $b = $this->loan->borrower_id;
        $l = $this->loan->id;
        $agreement = $this->pendingLoan->fresh()->agreement;
        $pages = [
            '/dashboard', '/dashboard?preset=this_fy', '/search?q=Sita', '/borrowers', '/borrowers/create', "/borrowers/$b/edit",
            '/loans', '/loans/create', "/loans/create?borrower=$b", "/loans/$l", "/loans/$l/schedule/print", "/loans/$l/restructure",
            "/loans/{$this->pendingLoan->id}", "/loans/{$this->pendingLoan->id}/edit", "/loans/{$this->pendingLoan->id}/disburse",
            '/payments/receive', "/payments/receive?loan=$l", '/repayments', "/repayments/{$this->repayment->id}/receipt", "/repayments/{$this->repayment->id}/receipt.pdf",
            '/collections', '/collections?view=week', '/collections?view=day', '/collections?view=list', '/collections?view=village', '/collections?day='.now()->toDateString(),
            '/collections/sheet', '/overdue', '/capital', '/partners', '/partners/create', "/partners/{$this->partnerA->id}",
            '/cash', '/cash/daily', '/cash/transfer', '/cash/reconcile', "/cash/{$this->office->id}",
            '/expenses', '/expenses/create', '/agreements', "/agreements/{$agreement->id}", "/agreement-versions/{$agreement->current_version_id}/pdf",
            '/transactions', '/transactions/integrity', '/transactions/'.JournalEntry::value('id'),
            '/reports', '/staff', '/staff/create', "/staff/{$this->staffUser->id}/edit", '/activity', '/backups', '/settings',
            '/profile/security', '/notifications',
        ];
        foreach (array_keys(FinancialReportService::REPORTS) as $r) {
            $pages[] = "/reports/$r?borrower_id=$b&loan_id=$l";
        }
        foreach (['overview', 'personal', 'documents', 'active', 'previous', 'repayments', 'agreements', 'outstanding', 'notes', 'timeline'] as $tab) {
            $pages[] = "/borrowers/$b?tab=$tab";
        }

        return $pages;
    }

    #[Test]
    public function owner_can_open_every_page(): void
    {
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()]);
        $agreement = $this->pendingLoan->fresh()->agreement;
        foreach (array_merge($this->ownerPages(), ["/agreement-versions/{$agreement->current_version_id}/sign"]) as $url) {
            $res = $this->get($url);
            $this->assertSame(200, $res->getStatusCode(), "GET $url returned {$res->getStatusCode()}: ".($res->exception ? $res->exception->getMessage().' @ '.$res->exception->getFile().':'.$res->exception->getLine() : ''));
        }
    }

    #[Test]
    public function integrity_checks_all_pass_on_realistic_data(): void
    {
        $this->actingAs($this->owner)->get('/transactions/integrity')->assertOk()->assertDontSee('✗');
    }

    #[Test]
    public function every_report_exports_in_every_format(): void
    {
        $this->actingAs($this->owner);
        foreach (['trial_balance', 'repayments', 'profit_loss', 'balance_sheet', 'loan_statement'] as $r) {
            foreach (['csv', 'xlsx', 'pdf', 'print'] as $fmt) {
                $res = $this->get("/reports/$r/export/$fmt?loan_id={$this->loan->id}");
                $this->assertSame(200, $res->getStatusCode(), "$r.$fmt failed");
            }
        }
    }

    #[Test]
    public function partner_is_read_only(): void
    {
        $this->actingAs($this->partnerUser);
        foreach (['/dashboard', '/borrowers', "/borrowers/{$this->loan->borrower_id}", "/loans/{$this->loan->id}", '/capital', '/partners', '/cash', '/expenses', '/reports', '/reports/profit_loss', '/transactions', '/collections', '/agreements'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/borrowers/create', '/loans/create', '/payments/receive', '/expenses/create', '/cash/transfer', '/staff', '/backups', '/settings', '/activity', "/borrowers/{$this->loan->borrower_id}/edit"] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/capital/contributions', [])->assertForbidden();
        $this->post("/loans/{$this->loan->id}/write-off", [])->assertForbidden();
        $this->get("/borrowers/{$this->loan->borrower_id}?tab=documents")->assertOk()->assertDontSee(__('Upload securely'));
    }

    #[Test]
    public function staff_sees_only_assigned_work_and_no_financials(): void
    {
        $other = $this->borrower(['full_name' => 'Unassigned Person']);
        $this->actingAs($this->staffUser);
        foreach (['/dashboard', '/borrowers', "/borrowers/{$this->loan->borrower_id}", "/loans/{$this->loan->id}", '/payments/receive', '/collections', '/collections/sheet', '/overdue', '/repayments'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/dashboard')->assertDontSee(__('Realized net profit'))->assertDontSee(__('Net capital'));
        $this->get('/borrowers')->assertSee('Sita Devi')->assertDontSee('Unassigned Person');
        $this->get("/borrowers/{$other->id}")->assertForbidden();
        foreach (['/capital', '/partners', '/cash', '/expenses', '/reports', '/transactions', '/staff', '/backups', '/settings', '/agreements', '/loans/create'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/transactions/'.$this->repayment->journal_entry_id.'/reverse', ['reason' => 'mistake entry'])->assertForbidden();
    }

    #[Test]
    public function guests_are_redirected_and_registration_is_disabled(): void
    {
        auth()->logout();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk();
        $this->get('/register')->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
    }
}
