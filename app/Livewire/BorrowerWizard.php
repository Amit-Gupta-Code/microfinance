<?php

namespace App\Livewire;

use App\Http\Controllers\BorrowerDocumentController;
use App\Models\Borrower;
use App\Models\BorrowerAddress;
use App\Models\BorrowerConsent;
use App\Models\BorrowerDocument;
use App\Models\Guarantor;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DocumentVault;
use App\Support\Money;
use App\Support\Sequence;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Multi-step borrower onboarding:
 *  1 Personal · 2 Address · 3 Identity documents & consent · 4 Guarantor (optional) · 5 Review & save
 * Aadhaar is optional (any listed ID works), only the last 4 digits are accepted, and no biometrics are collected.
 */
class BorrowerWizard extends Component
{
    use WithFileUploads;

    public int $step = 1;

    // Step 1
    public string $full_name = '';

    public string $relation_type = 'father';

    public string $relation_name = '';

    public ?string $date_of_birth = null;

    public ?string $gender = null;

    public string $mobile = '';

    public ?string $alt_mobile = null;

    public $photo;

    public ?string $occupation = null;

    public ?string $monthly_income = null;

    public ?string $monthly_expenses = null;

    public ?string $existing_obligations = null;

    public ?string $existing_obligations_notes = null;

    public ?int $assigned_staff_id = null;

    // Step 2
    public string $village = '';

    public ?string $panchayat = null;

    public ?string $post_office = null;

    public ?string $police_station = null;

    public ?string $block = null;

    public string $district = 'West Champaran';

    public string $state = 'Bihar';

    public ?string $pincode = null;

    public ?string $full_address = null;

    public ?string $landmark = null;

    // Step 3
    public array $docs = [];

    public array $docFiles = [];

    public bool $consent = false;

    public string $purpose = 'Identity and address verification (KYC) for recording loans, preparing agreements and contacting the borrower about repayments.';

    public string $retention = '';

    // Step 4
    public bool $hasGuarantor = false;

    public array $g = ['name' => '', 'relationship' => '', 'mobile' => '', 'address' => '', 'consent' => false, 'ack' => false, 'document_type' => 'voter_id', 'id_number' => ''];

    public $gFile;

    public array $warnings = [];

    public function mount(): void
    {
        $this->retention = Settings::get('borrowers.document_retention_years', 8).' years after loan closure';
        $this->docs = [['document_type' => 'aadhaar_masked', 'aadhaar_last4' => '', 'id_number' => '']];
        if (auth()->user()->hasRole('staff')) {
            $this->assigned_staff_id = auth()->id();
        }
    }

    public static function consentText(): string
    {
        return 'I give my consent to collect and store my identity and address documents for KYC verification, loan record keeping and agreement preparation. '
            .'Only the last 4 digits of my Aadhaar are recorded; my full Aadhaar number and biometrics are NOT collected. '
            .'मैं अपने पहचान व पते के दस्तावेज़ KYC, लोन रिकॉर्ड और समझौते के लिए रखने की सहमति देता/देती हूँ। मेरा पूरा आधार नंबर और बायोमेट्रिक नहीं लिया जा रहा है।';
    }

    protected function stepRules(int $step): array
    {
        $money = ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

        return match ($step) {
            1 => [
                'full_name' => ['required', 'string', 'max:150'],
                'relation_type' => ['required', Rule::in(['father', 'husband', 'wife', 'mother', 'other'])],
                'relation_name' => ['required', 'string', 'max:150'],
                'date_of_birth' => ['nullable', 'date', 'before:-18 years'],
                'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
                'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
                'alt_mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/', 'different:mobile'],
                'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
                'occupation' => ['nullable', 'string', 'max:120'],
                'monthly_income' => $money, 'monthly_expenses' => $money, 'existing_obligations' => $money,
                'existing_obligations_notes' => ['nullable', 'string', 'max:1000'],
                'assigned_staff_id' => ['nullable', 'exists:users,id'],
            ],
            2 => [
                'village' => ['required', 'string', 'max:100'], 'panchayat' => ['nullable', 'string', 'max:100'],
                'post_office' => ['nullable', 'string', 'max:100'], 'police_station' => ['nullable', 'string', 'max:100'],
                'block' => ['nullable', 'string', 'max:100'], 'district' => ['required', 'string', 'max:100'],
                'state' => ['required', 'string', 'max:60'], 'pincode' => ['nullable', 'digits:6'],
                'full_address' => ['nullable', 'string', 'max:500'], 'landmark' => ['nullable', 'string', 'max:150'],
            ],
            3 => [
                'docs' => ['array', 'max:8'],
                'docs.*.document_type' => ['required', Rule::in(array_keys(BorrowerDocument::TYPES))],
                'docs.*.aadhaar_last4' => ['nullable', 'digits:4'],
                'docs.*.id_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\/ -]+$/'],
                'docFiles.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
                'consent' => ['accepted'],
                'purpose' => ['required', 'string', 'max:500'],
                'retention' => ['required', 'string', 'max:120'],
            ],
            4 => $this->hasGuarantor ? [
                'g.name' => ['required', 'string', 'max:150'], 'g.relationship' => ['nullable', 'string', 'max:60'],
                'g.mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'], 'g.address' => ['nullable', 'string', 'max:500'],
                'g.consent' => ['accepted'], 'g.id_number' => ['nullable', 'string', 'max:30'],
                'gFile' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            ] : [],
            default => [],
        };
    }

    public function next(): void
    {
        $this->validate($this->stepRules($this->step));
        if ($this->step === 3) {
            foreach ($this->docs as $i => $d) {
                if ($d['document_type'] === 'aadhaar_masked' && ! preg_match('/^\d{4}$/', (string) ($d['aadhaar_last4'] ?? ''))) {
                    $this->addError("docs.$i.aadhaar_last4", __('Enter only the LAST 4 digits of Aadhaar.'));

                    return;
                }
                if (preg_match('/^\d{12}$/', preg_replace('/\D/', '', (string) ($d['id_number'] ?? '')))) {
                    $this->addError("docs.$i.id_number", __('Full 12-digit Aadhaar numbers must not be stored. Use "Masked Aadhaar" with only the last 4 digits.'));

                    return;
                }
            }
        }
        $this->step = min(5, $this->step + 1);
        if ($this->step === 5) {
            $this->checkDuplicates();
        }
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function goTo(int $step): void
    {
        if ($step < $this->step) {
            $this->step = $step;
        }
    }

    public function addDoc(): void
    {
        $this->docs[] = ['document_type' => 'voter_id', 'aadhaar_last4' => '', 'id_number' => ''];
    }

    public function removeDoc(int $i): void
    {
        unset($this->docs[$i], $this->docFiles[$i]);
        $this->docs = array_values($this->docs);
        $this->docFiles = array_values($this->docFiles);
    }

    public function updatedMobile(): void
    {
        if (preg_match('/^[6-9]\d{9}$/', $this->mobile)) {
            $this->checkDuplicates();
        }
    }

    public function checkDuplicates(): void
    {
        $this->warnings = [];
        $sameMobile = Borrower::withTrashed()->where('mobile', $this->mobile)->orWhere('alt_mobile', $this->mobile)->get(['id', 'borrower_code', 'full_name']);
        foreach ($sameMobile as $b) {
            $this->warnings[] = __('Mobile :m is already used by :code — :name.', ['m' => $this->mobile, 'code' => $b->borrower_code, 'name' => $b->full_name]);
        }
        if ($this->full_name && $this->village) {
            $similar = Borrower::where('full_name', 'like', '%'.trim($this->full_name).'%')
                ->whereHas('address', fn ($a) => $a->where('village', $this->village))
                ->when($this->relation_name, fn ($q) => $q->where('relation_name', 'like', '%'.trim($this->relation_name).'%'))
                ->get(['borrower_code', 'full_name']);
            foreach ($similar as $b) {
                $this->warnings[] = __('Possible duplicate: :code — :name in the same village.', ['code' => $b->borrower_code, 'name' => $b->full_name]);
            }
        }
    }

    public function save(DocumentVault $vault, AuditLogger $audit)
    {
        foreach ([1, 2, 3, 4] as $s) {
            $this->validate($this->stepRules($s));
        }

        $borrower = DB::transaction(function () use ($vault, $audit) {
            $b = Borrower::create([
                'borrower_code' => Sequence::next('BOR', 5),
                'full_name' => trim($this->full_name), 'relation_type' => $this->relation_type, 'relation_name' => trim($this->relation_name),
                'date_of_birth' => $this->date_of_birth ?: null, 'gender' => $this->gender ?: null,
                'mobile' => $this->mobile, 'alt_mobile' => $this->alt_mobile ?: null, 'occupation' => $this->occupation,
                'monthly_income' => $this->monthly_income ? Money::toPaise($this->monthly_income) : null,
                'monthly_expenses' => $this->monthly_expenses ? Money::toPaise($this->monthly_expenses) : null,
                'existing_obligations' => $this->existing_obligations ? Money::toPaise($this->existing_obligations) : null,
                'existing_obligations_notes' => $this->existing_obligations_notes,
                'assigned_staff_id' => $this->assigned_staff_id ?: null,
                'status' => 'active', 'kyc_status' => 'pending', 'created_by' => auth()->id(),
            ]);
            if ($this->photo) {
                $stored = $vault->store($this->photo, 'photos/'.$b->id, ['image/jpeg', 'image/png', 'image/webp']);
                $b->update(['photo_path' => $stored['path']]);
            }
            BorrowerAddress::create(['borrower_id' => $b->id, 'type' => 'current'] + collect($this->only(['village', 'panchayat', 'post_office', 'police_station', 'block', 'district', 'state', 'pincode', 'full_address', 'landmark']))->all());

            foreach ($this->docs as $i => $d) {
                $file = $this->docFiles[$i] ?? null;
                if (($d['document_type'] === 'aadhaar_masked' && empty($d['aadhaar_last4'])) && ! $file) {
                    continue;
                }
                if ($d['document_type'] !== 'aadhaar_masked' && empty($d['id_number']) && ! $file) {
                    continue;
                }
                BorrowerDocumentController::createDocument($b, $d, $file, $vault);
            }

            BorrowerConsent::create([
                'borrower_id' => $b->id, 'consent_type' => 'kyc_collection', 'consent_text' => self::consentText(),
                'purpose' => $this->purpose, 'retention_period' => $this->retention, 'given_at' => now(),
                'recorded_by' => auth()->id(), 'ip_address' => request()->ip(),
            ]);

            if ($this->hasGuarantor) {
                $g = Guarantor::create([
                    'borrower_id' => $b->id, 'name' => $this->g['name'], 'relationship' => $this->g['relationship'] ?: null,
                    'mobile' => $this->g['mobile'] ?: null, 'address' => $this->g['address'] ?: null,
                    'consent_given' => true, 'consent_at' => now(), 'signature_acknowledged' => (bool) $this->g['ack'],
                ]);
                if ($this->gFile || ! empty($this->g['id_number'])) {
                    BorrowerDocumentController::createDocument($b, ['document_type' => 'guarantor_id', 'id_number' => $this->g['id_number'] ?: null, 'guarantor_id' => $g->id], $this->gFile, $vault);
                }
            }
            $audit->log('borrower.created', $b, [], ['code' => $b->borrower_code, 'name' => $b->full_name, 'village' => $this->village], null, 'activity', ['borrower_id' => $b->id, 'reference' => $b->borrower_code]);

            return $b;
        });

        session()->flash('success', __('Borrower :code created.', ['code' => $borrower->borrower_code]));

        return $this->redirectRoute('borrowers.show', $borrower);
    }

    public function render()
    {
        return view('livewire.borrower-wizard', [
            'staff' => User::role('staff')->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'docTypes' => collect(BorrowerDocument::TYPES)->except('guarantor_id')->map(fn ($l) => __($l)),
            'villages' => DB::table('borrower_addresses')->distinct()->orderBy('village')->pluck('village'),
        ]);
    }
}
