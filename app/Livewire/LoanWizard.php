<?php

namespace App\Livewire;

use App\Exceptions\FinancialException;
use App\Models\Borrower;
use App\Models\CashAccount;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Partner;
use App\Models\User;
use App\Services\InterestCalculatorService;
use App\Services\LoanService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Step-by-step loan creation with a LIVE calculator. Nothing touches the ledger here:
 * saving creates a DRAFT (or a loan pending review). Only a later confirmed disbursement
 * entry changes cash and outstanding principal.
 */
class LoanWizard extends Component
{
    public ?int $loanId = null;

    public int $step = 1;

    public string $search = '';

    public ?int $borrower_id = null;

    public ?int $loan_product_id = null;

    public string $principal = '';

    public string $interest_method = 'flat_rate';

    public ?string $interest_rate = null;

    public ?string $rate_period = 'monthly';

    public ?string $fixed_interest_amount = null;

    public int|string $duration_value = 6;

    public string $duration_unit = 'months';

    public string $frequency = 'monthly';

    public int|string|null $installments_count = null;

    public string $start_date = '';

    public ?string $first_due_date = null;

    public ?string $purpose = null;

    public ?int $funding_cash_account_id = null;

    public ?int $responsible_partner_id = null;

    public ?int $assigned_staff_id = null;

    public ?int $guarantor_id = null;

    public ?string $processing_fee = null;

    public ?string $notes = null;

    public ?string $change_reason = null;

    public array $custom = [];

    public function mount(?Borrower $borrower = null, ?Loan $loan = null): void
    {
        $this->start_date = now()->toDateString();
        $this->funding_cash_account_id = CashAccount::active()->where('type', 'office')->value('id') ?? CashAccount::active()->value('id');
        if ($loan && $loan->exists) {
            $this->loanId = $loan->id;
            $this->borrower_id = $loan->borrower_id;
            $this->fill([
                'loan_product_id' => $loan->loan_product_id, 'principal' => Money::toRupeesString($loan->principal),
                'interest_method' => $loan->interest_method, 'interest_rate' => $loan->interest_rate !== null ? rtrim(rtrim((string) $loan->interest_rate, '0'), '.') : null,
                'rate_period' => $loan->rate_period, 'fixed_interest_amount' => $loan->fixed_interest_amount !== null ? Money::toRupeesString($loan->fixed_interest_amount) : null,
                'duration_value' => $loan->duration_value, 'duration_unit' => $loan->duration_unit, 'frequency' => $loan->frequency,
                'installments_count' => $loan->terms_snapshot['input']['installments_count'] ?? null,
                'start_date' => $loan->start_date->toDateString(), 'first_due_date' => $loan->first_due_date->toDateString(),
                'purpose' => $loan->purpose, 'funding_cash_account_id' => $loan->funding_cash_account_id, 'responsible_partner_id' => $loan->responsible_partner_id,
                'assigned_staff_id' => $loan->assigned_staff_id, 'guarantor_id' => $loan->guarantor_id,
                'processing_fee' => $loan->processing_fee ? Money::toRupeesString($loan->processing_fee) : null, 'notes' => $loan->notes,
            ]);
            if ($loan->frequency === 'custom') {
                $this->custom = $loan->installments()->get()->map(fn ($i) => ['due_date' => $i->due_date->toDateString(), 'amount' => Money::toRupeesString($i->total_due)])->all();
            }
            $this->step = 2;
        } elseif ($borrower && $borrower->exists) {
            $this->selectBorrower($borrower->id);
        }
    }

    public function selectBorrower(int $id): void
    {
        $b = Borrower::visibleTo(auth()->user())->findOrFail($id);
        $this->borrower_id = $b->id;
        $this->assigned_staff_id ??= $b->assigned_staff_id;
        $this->step = 2;
    }

    public function applyProduct(): void
    {
        if ($p = LoanProduct::find($this->loan_product_id)) {
            $this->interest_method = $p->interest_method;
            $this->interest_rate = $p->interest_rate !== null ? rtrim(rtrim((string) $p->interest_rate, '0'), '.') : null;
            $this->rate_period = $p->rate_period;
            $this->frequency = $p->default_frequency;
            $this->duration_value = $p->default_duration_value;
            $this->duration_unit = $p->default_duration_unit;
        }
    }

    public function updatedInterestMethod(): void
    {
        $this->rate_period = match ($this->interest_method) {
            'simple_annual' => 'annual',
            'fixed_amount' => 'term',
            'reducing_emi' => in_array($this->rate_period, ['monthly', 'annual'], true) ? $this->rate_period : 'annual',
            default => $this->rate_period === 'term' || $this->rate_period === 'annual' || $this->rate_period === 'monthly' ? $this->rate_period : 'monthly',
        };
    }

    public function addCustomRow(): void
    {
        $last = end($this->custom);
        $next = $last && $last['due_date'] ? Carbon::parse($last['due_date'])->addMonth()->toDateString() : now()->addMonth()->toDateString();
        $this->custom[] = ['due_date' => $next, 'amount' => ''];
    }

    public function removeCustomRow(int $i): void
    {
        unset($this->custom[$i]);
        $this->custom = array_values($this->custom);
    }

    /** Build service input (paise) from the form; throws on malformed money. */
    public function input(): array
    {
        return [
            'loan_product_id' => $this->loan_product_id,
            'principal' => Money::toPaise($this->principal ?: '0'),
            'interest_method' => $this->interest_method,
            'interest_rate' => $this->interest_method === 'fixed_amount' ? null : ($this->interest_rate === '' ? null : $this->interest_rate),
            'rate_period' => $this->rate_period,
            'fixed_interest_amount' => $this->interest_method === 'fixed_amount' ? Money::toPaise($this->fixed_interest_amount ?: '0') : null,
            'duration_value' => (int) $this->duration_value,
            'duration_unit' => $this->duration_unit,
            'frequency' => $this->frequency,
            'installments_count' => $this->installments_count ? (int) $this->installments_count : null,
            'start_date' => $this->start_date,
            'first_due_date' => $this->first_due_date ?: null,
            'custom_schedule' => $this->frequency === 'custom'
                ? array_map(fn ($r) => ['due_date' => $r['due_date'], 'amount' => Money::toPaise($r['amount'] ?: '0')], array_filter($this->custom, fn ($r) => $r['due_date']))
                : null,
            'purpose' => $this->purpose,
            'funding_cash_account_id' => $this->funding_cash_account_id,
            'responsible_partner_id' => $this->responsible_partner_id,
            'assigned_staff_id' => $this->assigned_staff_id,
            'guarantor_id' => $this->guarantor_id,
            'processing_fee' => Money::toPaise($this->processing_fee ?: '0'),
            'notes' => $this->notes,
            'change_reason' => $this->change_reason,
        ];
    }

    protected function rules(): array
    {
        $money = ['regex:/^\d{1,10}(\.\d{1,2})?$/'];

        return [
            'borrower_id' => ['required', 'exists:borrowers,id'],
            'principal' => array_merge(['required'], $money),
            'interest_method' => ['required', Rule::in(array_keys(Loan::METHODS))],
            'interest_rate' => ['nullable', 'required_unless:interest_method,fixed_amount', 'numeric', 'min:0', 'max:1000'],
            'rate_period' => ['nullable', Rule::in(['term', 'monthly', 'annual'])],
            'fixed_interest_amount' => array_merge(['nullable', 'required_if:interest_method,fixed_amount'], $money),
            'duration_value' => ['required', 'integer', 'min:1', 'max:3650'],
            'duration_unit' => ['required', Rule::in(['days', 'weeks', 'months'])],
            'frequency' => ['required', Rule::in(array_keys(Loan::FREQUENCIES))],
            'installments_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'start_date' => ['required', 'date'],
            'first_due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'funding_cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'responsible_partner_id' => ['nullable', 'exists:partners,id'],
            'assigned_staff_id' => ['nullable', 'exists:users,id'],
            'guarantor_id' => ['nullable', 'exists:guarantors,id'],
            'processing_fee' => array_merge(['nullable'], $money),
            'notes' => ['nullable', 'string', 'max:2000'],
            'custom.*.due_date' => ['required_if:frequency,custom', 'nullable', 'date'],
            'custom.*.amount' => ['required_if:frequency,custom', 'nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];
    }

    public function review(): void
    {
        $this->validate();
        try {
            $calc = app(InterestCalculatorService::class)->calculate($this->input());
            app(LoanService::class)->assertCompliant($calc, $this->input());
            $this->step = 3;
        } catch (FinancialException|\InvalidArgumentException $e) {
            $this->addError('calc', $e->getMessage());
        }
    }

    public function save(bool $submit = false)
    {
        $this->validate();
        $service = app(LoanService::class);
        try {
            if ($this->loanId) {
                $loan = Loan::findOrFail($this->loanId);
                abort_unless(auth()->user()->can('update', $loan), 403);
                $loan = $service->update($loan, $this->input());
                if ($submit && $loan->status === 'draft') {
                    $service->submit($loan);
                }
            } else {
                abort_unless(auth()->user()->can('loans.create'), 403);
                $borrower = Borrower::visibleTo(auth()->user())->findOrFail($this->borrower_id);
                $loan = $service->create($borrower, $this->input(), $submit);
            }
        } catch (FinancialException|\InvalidArgumentException $e) {
            $this->addError('calc', $e->getMessage());
            $this->step = 2;

            return null;
        }
        session()->flash('success', __('Loan :n saved as :s. No money has moved; disbursement is a separate confirmed entry.', ['n' => $loan->loan_number, 's' => $loan->statusLabel()]));

        return $this->redirectRoute('loans.show', $loan);
    }

    public function render()
    {
        $preview = null;
        $error = null;
        if ($this->step >= 2 && $this->principal !== '') {
            try {
                $preview = app(InterestCalculatorService::class)->calculate($this->input());
            } catch (FinancialException|\InvalidArgumentException $e) {
                $error = $e->getMessage();
            } catch (\Throwable $e) {
                $error = __('Check the values entered.');
            }
        }
        $fund = $this->funding_cash_account_id ? CashAccount::find($this->funding_cash_account_id) : null;
        $fundBalance = $fund?->balance();
        $borrower = $this->borrower_id ? Borrower::with('address', 'guarantors')->find($this->borrower_id) : null;

        return view('livewire.loan-wizard', [
            'preview' => $preview, 'calcError' => $error, 'borrower' => $borrower,
            'fund' => $fund, 'fundBalance' => $fundBalance,
            'matches' => $this->step === 1 && mb_strlen($this->search) >= 2
                ? Borrower::visibleTo(auth()->user())->search($this->search)->with('address')->limit(8)->get() : collect(),
            'products' => LoanProduct::where('is_active', true)->get(),
            'accounts' => CashAccount::active()->orderBy('id')->get(),
            'partners' => Partner::where('is_active', true)->orderBy('id')->pluck('name', 'id'),
            'staff' => User::role('staff')->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
