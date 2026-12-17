<?php

namespace Database\Seeders;

use App\Livewire\BorrowerWizard;
use App\Models\Agreement;
use App\Models\Borrower;
use App\Models\BorrowerAddress;
use App\Models\BorrowerConsent;
use App\Models\CashAccount;
use App\Models\CollectionFollowup;
use App\Models\ExpenseCategory;
use App\Models\Guarantor;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Partner;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\AgreementService;
use App\Services\CapitalService;
use App\Services\CashReconciliationService;
use App\Services\CashService;
use App\Services\ExpenseService;
use App\Services\LoanService;
use App\Services\PartnerService;
use App\Services\RepaymentService;
use App\Services\SetupService;
use App\Support\Sequence;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fictional demonstration data, created ONLY through the real services so that every rupee
 * follows the same ledger rules as production. No real people, no real identity documents.
 * Real lending mode stays OFF, so every agreement and receipt is watermarked DEMO.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo@12345';

    private const VILLAGES = [
        ['Narkatiaganj', 'Narkatiaganj', '845455'], ['Bagaha', 'Bagaha-1', '845101'], ['Bettiah', 'Bettiah', '845438'],
        ['Ramnagar', 'Ramnagar', '845106'], ['Chanpatia', 'Chanpatia', '845449'],
    ];

    private const PEOPLE = [
        ['Sunita Devi', 'husband', 'Ramesh Sah', 'female', 'Vegetable vendor'], ['Manoj Kumar', 'father', 'Shivnath Prasad', 'male', 'Kirana shop'],
        ['Rinku Devi', 'husband', 'Pappu Mahto', 'female', 'Dairy (2 cows)'], ['Shankar Mahto', 'father', 'Bhola Mahto', 'male', 'Farmer'],
        ['Pooja Kumari', 'father', 'Jagdish Ram', 'female', 'Tailoring'], ['Lalita Devi', 'husband', 'Suresh Yadav', 'female', 'Goat rearing'],
        ['Arvind Yadav', 'father', 'Kailash Yadav', 'male', 'E-rickshaw driver'], ['Geeta Devi', 'husband', 'Mohan Paswan', 'female', 'Bangle shop'],
        ['Mukesh Paswan', 'father', 'Rambali Paswan', 'male', 'Mason'], ['Anita Devi', 'husband', 'Rajkumar Sah', 'female', 'Tea stall'],
        ['Santosh Kushwaha', 'father', 'Ramdeo Kushwaha', 'male', 'Vegetable farming'], ['Kiran Devi', 'husband', 'Umesh Ram', 'female', 'Papad making'],
        ['Rajesh Ram', 'father', 'Shyam Ram', 'male', 'Bicycle repair'], ['Babita Kumari', 'father', 'Naresh Thakur', 'female', 'Beauty parlour'],
        ['Vinod Prasad', 'father', 'Ganesh Prasad', 'male', 'Mobile recharge shop'], ['Sarita Devi', 'husband', 'Dilip Chaudhary', 'female', 'Poultry'],
        ['Dinesh Chaudhary', 'father', 'Mahesh Chaudhary', 'male', 'Carpenter'], ['Meena Devi', 'husband', 'Ajay Baitha', 'female', 'Pickle making'],
        ['Ajay Thakur', 'father', 'Ramesh Thakur', 'male', 'Barber shop'], ['Pinki Devi', 'husband', 'Sonu Kumar', 'female', 'Stitching'],
        ['Suresh Baitha', 'father', 'Lakhan Baitha', 'male', 'Fish selling'], ['Rekha Devi', 'husband', 'Bablu Mishra', 'female', 'Snacks stall'],
        ['Umesh Mishra', 'father', 'Kamlesh Mishra', 'male', 'Auto parts'], ['Kavita Kumari', 'father', 'Raju Sah', 'female', 'Coaching classes'],
        ['Bharat Sahni', 'father', 'Deoraj Sahni', 'male', 'Boat repair'],
    ];

    private CarbonImmutable $today;

    private User $owner;

    private array $staff = [];

    private array $staffCash = [];

    private CashAccount $office;

    public function run(): void
    {
        if (Borrower::withTrashed()->exists() || Loan::exists() || JournalEntry::exists()) {
            throw new \RuntimeException('Demo data can only be loaded into an empty database. Existing records were found, so nothing was changed.');
        }
        DB::transaction(fn () => $this->seed());
    }

    private function seed(): void
    {
        mt_srand(20261217);
        $this->today = CarbonImmutable::today();
        app(SetupService::class)->run();
        Settings::set('compliance.real_lending_mode', '0');
        Settings::set('loans.require_signed_agreement', '1');
        Settings::set('business.phone', '06253-000000');
        Settings::set('business.registration_details', 'DEMO DATA — fictional business for evaluation only');

        $this->users();
        $this->capital();
        $borrowers = $this->borrowers();
        $this->loans($borrowers);
        $this->expensesAndCash();
        $this->profit();
        app(LoanService::class)->refreshAllStatuses();
        Settings::set('setup.completed', '1');
        Auth::logout();
    }

    private function users(): void
    {
        $setup = app(SetupService::class);
        $this->owner = User::where('email', 'owner@apnafinance.test')->first() ?? $setup->createUser('Ramesh Prasad (Owner)', 'owner@apnafinance.test', self::PASSWORD, 'owner', '9000000001');
        Auth::login($this->owner);
        $p1 = $setup->createUser('Anil Kumar Singh', 'partner1@apnafinance.test', self::PASSWORD, 'partner', '9000000002');
        $p2 = $setup->createUser('Sushila Devi', 'partner2@apnafinance.test', self::PASSWORD, 'partner', '9000000003');
        $this->staff[] = $setup->createUser('Raju Kumar (Staff)', 'staff1@apnafinance.test', self::PASSWORD, 'staff', '9000000004');
        $this->staff[] = $setup->createUser('Priya Kumari (Staff)', 'staff2@apnafinance.test', self::PASSWORD, 'staff', '9000000005');

        $partners = app(PartnerService::class);
        $start = $this->today->subDays(240)->toDateString();
        $partners->create(['name' => $this->owner->name, 'type' => 'owner', 'user_id' => $this->owner->id, 'joined_on' => $start, 'mobile' => '9000000001']);
        $partners->create(['name' => $p1->name, 'type' => 'partner', 'user_id' => $p1->id, 'joined_on' => $start, 'mobile' => '9000000002']);
        $partners->create(['name' => $p2->name, 'type' => 'partner', 'user_id' => $p2->id, 'joined_on' => $start, 'mobile' => '9000000003']);
        $ids = Partner::orderBy('id')->pluck('id')->all();
        $partners->updateShares([$ids[0] => '50', $ids[1] => '25', $ids[2] => '25'], 'Initial demo ratios');

        $cash = app(CashService::class);
        $this->office = CashAccount::where('type', 'office')->firstOrFail();
        foreach ($this->staff as $s) {
            $this->staffCash[$s->id] = $cash->createAccount(['name' => 'Cash with '.Str::before($s->name, ' ('), 'name_hi' => Str::before($s->name, ' (').' के पास नकद', 'type' => 'staff', 'user_id' => $s->id]);
        }
        foreach (Partner::where('type', 'partner')->get() as $p) {
            $cash->createAccount(['name' => 'Cash with '.$p->name, 'name_hi' => $p->name.' के पास नकद', 'type' => 'partner', 'partner_id' => $p->id]);
        }
        $cash->createAccount(['name' => 'SBI Current A/c (record only)', 'name_hi' => 'एसबीआई चालू खाता (केवल रिकॉर्ड)', 'type' => 'bank', 'bank_details' => 'DEMO XXXX1234 — no bank connection']);
    }

    private function capital(): void
    {
        $capital = app(CapitalService::class);
        $date = $this->today->subDays(235)->toDateString();
        [$owner, $p1, $p2] = Partner::orderBy('id')->get()->all();
        $capital->contribute($owner, 'opening', 300000_00, $this->office, $date, 'Opening capital (DEMO)');
        $capital->contribute($p1, 'opening', 100000_00, $this->office, $date, 'Opening capital (DEMO)');
        $capital->contribute($p2, 'opening', 100000_00, $this->office, $date, 'Opening capital (DEMO)');
        // Partner keeps some business cash at home: an internal transfer, not income.
        $partnerCash = CashAccount::where('partner_id', $p1->id)->first();
        app(CashService::class)->transfer($this->office, $partnerCash, 15000_00, $this->today->subDays(200)->toDateString(), 'Cash kept with partner for weekend collections');
        $bank = CashAccount::where('type', 'bank')->first();
        app(CashService::class)->transfer($this->office, $bank, 40000_00, $this->today->subDays(230)->toDateString(), 'Deposited to bank (recorded manually)');
    }

    /** @return array<int, Borrower> */
    private function borrowers(): array
    {
        $out = [];
        foreach (self::PEOPLE as $i => [$name, $relType, $relName, $gender, $occupation]) {
            [$village, $block, $pin] = self::VILLAGES[$i % count(self::VILLAGES)];
            $staff = $this->staff[$i % 2];
            $b = Borrower::create([
                'borrower_code' => Sequence::next('BOR', 5), 'full_name' => $name, 'relation_type' => $relType, 'relation_name' => $relName,
                'date_of_birth' => $this->today->subYears(24 + ($i * 7) % 30)->subDays($i * 11)->toDateString(), 'gender' => $gender,
                'mobile' => sprintf('90000%05d', 100 + $i), 'occupation' => $occupation,
                'monthly_income' => (8000 + ($i * 1300) % 14000) * 100, 'monthly_expenses' => (5000 + ($i * 900) % 7000) * 100,
                'existing_obligations' => $i % 4 === 0 ? 10000_00 : 0, 'existing_obligations_notes' => $i % 4 === 0 ? 'SHG loan (DEMO)' : null,
                'assigned_staff_id' => $staff->id, 'status' => 'active', 'kyc_status' => $i % 5 === 0 ? 'pending' : 'verified',
                'is_demo' => true, 'created_by' => $this->owner->id, 'notes' => 'Fictional DEMO borrower',
                'created_at' => $this->today->subDays(220 - $i * 3),
            ]);
            BorrowerAddress::create(['borrower_id' => $b->id, 'type' => 'current', 'village' => $village, 'panchayat' => $village.' Panchayat',
                'post_office' => $village, 'police_station' => $village, 'block' => $block, 'district' => 'West Champaran', 'state' => 'Bihar', 'pincode' => $pin,
                'full_address' => 'Ward '.(($i % 12) + 1).', near '.['Hanuman Mandir', 'Primary School', 'Panchayat Bhawan', 'Pokhar', 'Bazaar Chowk'][$i % 5].', '.$village, 'landmark' => 'DEMO']);
            BorrowerConsent::create(['borrower_id' => $b->id, 'consent_type' => 'kyc_collection', 'consent_text' => BorrowerWizard::consentText(),
                'purpose' => 'Loan record keeping and identity verification (DEMO)', 'retention_period' => '8 years after loan closure',
                'given_at' => $b->created_at, 'recorded_by' => $this->owner->id]);
            if ($i % 3 === 0) {
                Guarantor::create(['borrower_id' => $b->id, 'name' => ['Rakesh Kumar', 'Sanjay Sah', 'Mahendra Ram', 'Lal Babu Yadav', 'Prakash Mahto', 'Jitendra Paswan', 'Gopal Thakur', 'Naveen Prasad', 'Ravi Shankar'][$i / 3 % 9],
                    'relationship' => 'Neighbour', 'mobile' => sprintf('90000%05d', 500 + $i), 'address' => $village.', West Champaran', 'consent_given' => true, 'consent_at' => $b->created_at, 'signature_acknowledged' => true]);
            }
            $out[] = $b;
        }

        return $out;
    }

    /**
     * 20 loans: 5 completed, 15 running (3 of them overdue), all within the 36% p.a. limit.
     *
     * @param  array<int, Borrower>  $borrowers
     */
    private function loans(array $borrowers): void
    {
        $plans = [
            // [daysAgo, principal ₹, method, rate, period, duration, unit, frequency, behaviour]
            [210, 25000, 'flat_rate', '2', 'monthly', 4, 'months', 'monthly', 'complete'],
            [200, 15000, 'flat_rate', '5', 'term', 12, 'weeks', 'weekly', 'complete'],
            [190, 40000, 'reducing_emi', '24', 'annual', 4, 'months', 'monthly', 'complete'],
            [170, 20000, 'flat_rate', '2', 'monthly', 3, 'months', 'monthly', 'settle'],
            [160, 10000, 'fixed_amount', '600', 'term', 90, 'days', 'single', 'complete'],
            [150, 30000, 'flat_rate', '2', 'monthly', 6, 'months', 'monthly', 'overdue'],
            [140, 50000, 'reducing_emi', '24', 'annual', 10, 'months', 'monthly', 'current'],
            [130, 20000, 'flat_rate', '1.5', 'monthly', 6, 'months', 'monthly', 'current'],
            [120, 12000, 'flat_rate', '2', 'monthly', 6, 'months', 'monthly', 'overdue'],
            [110, 25000, 'simple_annual', '24', 'annual', 180, 'days', 'single', 'current'],
            [100, 18000, 'flat_rate', '2', 'monthly', 6, 'months', 'monthly', 'partial'],
            [90, 35000, 'reducing_emi', '24', 'annual', 12, 'months', 'monthly', 'current'],
            [80, 10000, 'flat_rate', '5', 'term', 10, 'weeks', 'weekly', 'overdue'],
            [70, 22000, 'flat_rate', '2', 'monthly', 5, 'months', 'monthly', 'advance'],
            [60, 15000, 'flat_rate', '2', 'monthly', 4, 'months', 'monthly', 'current'],
            [45, 40000, 'reducing_emi', '20', 'annual', 12, 'months', 'monthly', 'current'],
            [30, 8000, 'flat_rate', '4', 'term', 8, 'weeks', 'weekly', 'current'],
            [20, 25000, 'flat_rate', '1.5', 'monthly', 6, 'months', 'monthly', 'current'],
            [10, 12000, 'flat_rate', '2', 'monthly', 3, 'months', 'monthly', 'current'],
            [3, 30000, 'flat_rate', '2', 'monthly', 6, 'months', 'monthly', 'current'],
        ];
        $loans = app(LoanService::class);
        $products = LoanProduct::pluck('id')->all();
        $partners = Partner::orderBy('id')->pluck('id')->all();

        foreach ($plans as $i => [$ago, $rupees, $method, $rate, $period, $dur, $unit, $freq, $behaviour]) {
            $borrower = $borrowers[$i];
            $start = $this->today->subDays($ago)->toDateString();
            $terms = [
                'principal' => $rupees * 100, 'interest_method' => $method, 'rate_period' => $method === 'fixed_amount' ? 'term' : $period,
                'interest_rate' => $method === 'fixed_amount' ? null : $rate, 'fixed_interest_amount' => $method === 'fixed_amount' ? (int) $rate * 100 : null,
                'duration_value' => $dur, 'duration_unit' => $unit, 'frequency' => $freq, 'start_date' => $start,
                'purpose' => ['Shop stock', 'Dairy cattle', 'Seeds and fertiliser', 'Sewing machine', 'Business working capital'][$i % 5],
                'funding_cash_account_id' => $this->office->id, 'responsible_partner_id' => $partners[$i % 3],
                'assigned_staff_id' => $borrower->assigned_staff_id, 'processing_fee' => $i % 4 === 0 ? $rupees : 0, // 1% of principal
                'loan_product_id' => $products[$i % count($products)] ?? null, 'guarantor_id' => $borrower->guarantors()->value('id'),
            ];
            $this->handOverCollections($start);
            $loan = $loans->create($borrower, $terms, true);
            $loan->forceFill(['is_demo' => true])->save();
            $loans->approve($loan->fresh());
            $this->signAgreement($loan->fresh(), $i % 4 === 3 ? 'en' : 'hi');
            $loans->disburse($loan->fresh(), ['disbursed_on' => $start, 'cash_account_id' => $this->office->id, 'payment_method' => $i % 3 === 0 ? 'upi_recorded' : 'cash',
                'processing_fee_collected' => $terms['processing_fee'], 'external_reference' => $i % 3 === 0 ? 'DEMO-UPI-'.(1000 + $i) : null]);
            $this->repay($loan->fresh(), $behaviour);
        }
    }

    /** Staff hand over everything they collected up to $date to the office (an internal transfer, never income). */
    private function handOverCollections(string $date): void
    {
        foreach ($this->staffCash as $acc) {
            $held = $acc->balance($date);
            if ($held > 0) {
                app(CashService::class)->transfer($acc, $this->office, $held, $date, 'Collections handed over to office (DEMO)');
            }
        }
    }

    private function signAgreement(Loan $loan, string $lang): void
    {
        $svc = app(AgreementService::class);
        $version = $svc->generate($loan, $lang, ['witness_name' => 'Mahesh Kumar (DEMO witness)', 'witness_address' => 'Narkatiaganj', 'place' => $loan->borrower->address?->village]);
        $sigs = ['borrower' => $this->signature(1), 'lender' => $this->signature(2), 'witness' => $this->signature(3)];
        if ($loan->guarantor_id) {
            $sigs['guarantor'] = $this->signature(4);
        }
        $svc->sign($version, $sigs, ['consent_confirmed' => true, 'lender_name' => $this->owner->name, 'witness_name' => 'Mahesh Kumar (DEMO witness)', 'place' => $loan->borrower->address?->village]);
        Agreement::where('loan_id', $loan->id)->update(['is_demo' => true]);
    }

    /** A drawn-looking PNG squiggle (fictional signature). */
    private function signature(int $seed): string
    {
        $img = imagecreatetruecolor(360, 110);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        $ink = imagecolorallocate($img, 15, 26, 53);
        imagesetthickness($img, 3);
        $x = 20;
        $y = 60;
        for ($k = 0; $k < 14; $k++) {
            $nx = $x + 20 + mt_rand(0, 6);
            $ny = 30 + (int) (35 * sin(($k + $seed) * 1.3)) + mt_rand(0, 20);
            imageline($img, $x, $y, $nx, $ny, $ink);
            [$x, $y] = [$nx, $ny];
        }
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function repay(Loan $loan, string $behaviour): void
    {
        $svc = app(RepaymentService::class);
        $staffId = $loan->assigned_staff_id;
        $cash = $this->staffCash[$staffId] ?? $this->office;
        $pay = function (int $amount, string $date, string $mode = 'auto') use ($svc, $loan, $staffId, $cash) {
            if ($amount <= 0) {
                return;
            }
            $svc->record($loan->fresh(), ['amount' => $amount, 'received_on' => $date, 'cash_account_id' => $cash->id, 'collected_by' => $staffId,
                'payment_method' => mt_rand(0, 3) === 0 ? 'upi_recorded' : 'cash', 'mode' => $mode, 'idempotency_key' => (string) Str::uuid(), 'notes' => 'DEMO']);
        };
        $installments = $loan->installments()->get();
        $todayStr = $this->today->toDateString();

        switch ($behaviour) {
            case 'complete':
                foreach ($installments as $inst) {
                    $pay((int) $inst->total_due, min($inst->due_date->toDateString(), $todayStr));
                }
                break;
            case 'settle':
                $first = $installments->first();
                $pay((int) $first->total_due, $first->due_date->toDateString());
                $s = $loan->fresh()->summary();
                $waiver = intdiv($s['remaining_interest'], 2);
                $svc->settle($loan->fresh(), ['amount' => $s['remaining_principal'] + $s['remaining_interest'] - $waiver, 'received_on' => $first->due_date->addDays(10)->toDateString(),
                    'cash_account_id' => $this->office->id, 'payment_method' => 'cash', 'collected_by' => $this->owner->id, 'idempotency_key' => (string) Str::uuid()],
                    $waiver, 'Early settlement — half of remaining interest waived (DEMO)');
                break;
            case 'overdue':
                foreach ($installments->take(1) as $inst) {
                    $pay((int) $inst->total_due, $inst->due_date->toDateString());
                }
                $last = $installments->where('due_date', '<', $this->today)->last();
                if ($last) {
                    CollectionFollowup::create(['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'user_id' => $staffId, 'followup_date' => $this->today->subDays(2)->toDateString(),
                        'contact_type' => 'visit', 'outcome' => 'promised', 'notes' => 'Visited home politely; borrower expects harvest money (DEMO)',
                        'promise_to_pay_date' => $this->today->addDays(5)->toDateString(), 'promise_amount' => (int) $last->total_due, 'next_followup_date' => $this->today->addDays(1)->toDateString()]);
                }
                break;
            case 'partial':
                // All due installments paid; half of the next (not yet due) installment paid early.
                foreach ($installments->where('due_date', '<=', $this->today) as $inst) {
                    $pay((int) $inst->total_due, $inst->due_date->toDateString());
                }
                $next = $installments->firstWhere('due_date', '>', $this->today);
                if ($next) {
                    $half = intdiv((int) $next->total_due, 2);
                    $pay($half - $half % 100, $this->today->subDays(2)->toDateString());
                }
                break;
            case 'advance':
                $pay((int) $installments->take(3)->sum('total_due'), min($installments->first()->due_date->toDateString(), $todayStr));
                break;
            default: // current: every installment due so far was paid on time
                foreach ($installments->where('due_date', '<=', $this->today) as $inst) {
                    $pay((int) $inst->total_due, $inst->due_date->toDateString());
                }
        }
    }

    private function expensesAndCash(): void
    {
        $exp = app(ExpenseService::class);
        $cats = ExpenseCategory::pluck('id', 'name');
        $list = [
            [200, 'Office rent', 500, 'Shared office room rent (DEMO)'], [170, 'Office rent', 500, 'Shared office room rent (DEMO)'], [140, 'Office rent', 500, 'Shared office room rent (DEMO)'],
            [110, 'Office rent', 500, 'Shared office room rent (DEMO)'], [80, 'Office rent', 500, 'Shared office room rent (DEMO)'], [50, 'Office rent', 500, 'Shared office room rent (DEMO)'], [20, 'Office rent', 500, 'Shared office room rent (DEMO)'],
            [150, 'Fuel', 850, 'Petrol for field visits (DEMO)'], [95, 'Fuel', 920, 'Petrol for field visits (DEMO)'], [40, 'Fuel', 780, 'Petrol for field visits (DEMO)'],
            [130, 'Stationery', 450, 'Receipt books and printing (DEMO)'], [60, 'Internet', 399, 'Mobile recharge (DEMO)'], [25, 'Internet', 399, 'Mobile recharge (DEMO)'],
            [70, 'Staff salary', 1000, 'Field staff travel honorarium (DEMO)'], [40, 'Staff salary', 1000, 'Field staff travel honorarium (DEMO)'], [10, 'Staff salary', 1000, 'Field staff travel honorarium (DEMO)'],
        ];
        foreach ($list as [$ago, $cat, $rupees, $desc]) {
            $catId = $cats[$cat] ?? $cats->first();
            $exp->create(['expense_date' => $this->today->subDays($ago)->toDateString(), 'amount' => $rupees * 100, 'expense_category_id' => $catId,
                'cash_account_id' => $this->office->id, 'paid_by_user_id' => $this->owner->id, 'description' => $desc], true, (string) Str::uuid());
        }
        $exp->create(['expense_date' => $this->today->subDay()->toDateString(), 'amount' => 650_00, 'expense_category_id' => $cats->first(),
            'cash_account_id' => $this->office->id, 'paid_by_user_id' => $this->staff[0]->id, 'description' => 'Tea and snacks for borrower meeting (DEMO, pending approval)']);

        // Staff hand over collections to the office; one keeps today's cash in hand.
        foreach ($this->staffCash as $staffId => $acc) {
            $bal = $acc->balance();
            $keep = $staffId === $this->staff[0]->id ? min($bal, 2500_00) : 0;
            if ($bal - $keep > 0) {
                app(CashService::class)->transfer($acc, $this->office, $bal - $keep, $this->today->subDay()->toDateString(), 'Collections handed over to office (DEMO)');
            }
        }
        app(CashReconciliationService::class)->reconcile($this->office, $this->today->subDay()->toDateString(), $this->office->balance($this->today->subDay()->toDateString()),
            [500 => 10, 200 => 5], 'Daily cash count matched (DEMO)');
    }

    private function profit(): void
    {
        $partners = app(PartnerService::class);
        $date = $this->today->subDays(7)->toDateString();
        $available = $partners->undistributedProfit($date);
        if ($available > 1000_00) {
            $partners->distribute(intdiv($available, 2) - intdiv($available, 2) % 100, $date, $this->today->subDays(240)->toDateString(), $date, 'Half of realized profit distributed (DEMO)');
            [$owner, $p1, $p2] = Partner::orderBy('id')->get()->all();
            $partnerCash = CashAccount::where('partner_id', $p2->id)->first();
            $profitBal = app(AccountingService::class)->balance($p2->profit_account_id);
            if ($profitBal >= 500_00) {
                app(CapitalService::class)->withdraw($p2, 'profit', intdiv($profitBal, 2) - intdiv($profitBal, 2) % 100, $this->office, $this->today->subDays(5)->toDateString(), 'Profit withdrawal (DEMO)');
            }
            $ownerBal = app(AccountingService::class)->balance($owner->profit_account_id);
            if ($ownerBal >= 500_00) {
                app(CapitalService::class)->reinvest($owner, intdiv($ownerBal, 2) - intdiv($ownerBal, 2) % 100, $this->today->subDays(3)->toDateString(), 'Owner reinvested part of profit (DEMO)');
            }
            unset($partnerCash);
        }
    }
}
