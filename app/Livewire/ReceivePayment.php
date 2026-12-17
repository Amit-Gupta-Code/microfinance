<?php

namespace App\Livewire;

use App\Exceptions\DuplicateTransactionException;
use App\Exceptions\FinancialException;
use App\Models\CashAccount;
use App\Models\Loan;
use App\Models\Repayment;
use App\Services\DocumentVault;
use App\Services\RepaymentService;
use App\Support\Money;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Records a repayment that was ALREADY received outside the app. Shows a live allocation
 * preview and requires an explicit confirmation. A per-form idempotency key makes a double
 * click or a resubmitted form post only once.
 */
class ReceivePayment extends Component
{
    use WithFileUploads;

    public string $search = '';

    public ?int $loanId = null;

    public string $amount = '';

    public string $mode = 'auto';

    public string $principal_part = '';

    public string $interest_part = '';

    public string $received_on = '';

    public ?int $cash_account_id = null;

    public string $payment_method = 'cash';

    public ?string $external_reference = null;

    public ?string $notes = null;

    public $proof = null;

    public string $idempotencyKey = '';

    public bool $confirming = false;

    public function mount(?int $loan = null): void
    {
        $this->received_on = today()->toDateString();
        $this->idempotencyKey = (string) Str::uuid();
        $user = auth()->user();
        $this->cash_account_id = $user->cashAccount?->is_active ? $user->cashAccount->id
            : (CashAccount::active()->where('type', 'office')->value('id') ?? CashAccount::active()->value('id'));
        if ($loan) {
            $this->selectLoan($loan);
        }
    }

    protected function visibleLoans()
    {
        return Loan::visibleTo(auth()->user())->whereIn('status', Loan::RUNNING);
    }

    public function selectLoan(int $id): void
    {
        $loan = $this->visibleLoans()->findOrFail($id);
        $this->loanId = $loan->id;
        $next = $loan->summary()['next_installment'];
        $this->amount = $next ? Money::toRupeesString($next->remaining()) : '';
        $this->confirming = false;
    }

    public function clearLoan(): void
    {
        $this->reset('loanId', 'amount', 'principal_part', 'interest_part', 'confirming');
    }

    public function updated($field): void
    {
        if ($field !== 'confirming') {
            $this->confirming = false;
        }
    }

    protected function rules(): array
    {
        $money = 'regex:/^\d{1,10}(\.\d{1,2})?$/';

        return [
            'loanId' => ['required', 'integer'],
            'amount' => ['required', $money],
            'mode' => ['required', Rule::in(['auto', 'principal_only', 'interest_only', 'manual'])],
            'principal_part' => ['required_if:mode,manual', 'nullable', $money],
            'interest_part' => ['required_if:mode,manual', 'nullable', $money],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'cash_account_id' => ['required', Rule::exists('cash_accounts', 'id')->where('is_active', true)],
            'payment_method' => ['required', Rule::in(array_keys(Repayment::METHODS))],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf'],
        ];
    }

    protected function previewFor(Loan $loan): array
    {
        $manual = $this->mode === 'manual';

        return app(RepaymentService::class)->preview(
            $loan,
            Money::toPaise($this->amount),
            $this->mode,
            $manual ? Money::toPaise($this->principal_part ?: '0') : null,
            $manual ? Money::toPaise($this->interest_part ?: '0') : null,
        );
    }

    public function review(): void
    {
        $this->validate();
        $loan = $this->visibleLoans()->findOrFail($this->loanId);
        if ($this->mode === 'manual' && ! auth()->user()->can('repayments.manual_allocation')) {
            $this->addError('mode', __('You are not allowed to allocate payments manually.'));

            return;
        }
        try {
            $this->previewFor($loan);
            $this->confirming = true;
        } catch (FinancialException|\InvalidArgumentException $e) {
            $this->addError('amount', $e->getMessage());
        }
    }

    public function save()
    {
        $this->validate();
        $user = auth()->user();
        abort_unless($user->can('repayments.create'), 403);
        $loan = $this->visibleLoans()->findOrFail($this->loanId);
        abort_unless($user->can('collect', $loan), 403);
        if ($this->mode === 'manual' && ! $user->can('repayments.manual_allocation')) {
            abort(403);
        }
        try {
            $proofPath = $this->proof ? app(DocumentVault::class)->store($this->proof, 'payment-proofs')['path'] : null;
            $rep = app(RepaymentService::class)->record($loan, [
                'amount' => Money::toPaise($this->amount),
                'received_on' => $this->received_on,
                'cash_account_id' => (int) $this->cash_account_id,
                'payment_method' => $this->payment_method,
                'external_reference' => $this->external_reference,
                'notes' => $this->notes,
                'proof_path' => $proofPath,
                'mode' => $this->mode,
                'principal_part' => $this->mode === 'manual' ? Money::toPaise($this->principal_part ?: '0') : null,
                'interest_part' => $this->mode === 'manual' ? Money::toPaise($this->interest_part ?: '0') : null,
                'idempotency_key' => $this->idempotencyKey,
            ]);
        } catch (DuplicateTransactionException $e) {
            session()->flash('success', __('This payment was already recorded. No duplicate was created.'));

            return $this->redirectRoute('repayments.receipt', $e->existingId);
        } catch (FinancialException|\InvalidArgumentException $e) {
            $this->confirming = false;
            $this->addError('amount', $e->getMessage());

            return null;
        }

        session()->flash('success', __('Payment recorded. Receipt :r', ['r' => $rep->receipt_number]));

        return $this->redirectRoute('repayments.receipt', $rep);
    }

    public function render()
    {
        $loan = $this->loanId ? $this->visibleLoans()->with(['borrower.address', 'installments'])->find($this->loanId) : null;
        $summary = $loan?->summary();
        $preview = null;
        $previewError = null;
        if ($loan && $this->amount !== '' && preg_match('/^\d{1,10}(\.\d{1,2})?$/', $this->amount)) {
            try {
                $preview = $this->previewFor($loan);
            } catch (FinancialException|\InvalidArgumentException $e) {
                $previewError = $e->getMessage();
            }
        }
        $matches = collect();
        if (! $loan && mb_strlen($this->search) >= 2) {
            $t = $this->search;
            $matches = $this->visibleLoans()->with('borrower.address')
                ->where(fn ($q) => $q->where('loan_number', 'like', "%{$t}%")->orWhereHas('borrower', fn ($b) => $b->search($t)))
                ->limit(10)->get();
        }

        return view('livewire.receive-payment', [
            'loan' => $loan, 's' => $summary, 'preview' => $preview, 'previewError' => $previewError, 'matches' => $matches,
            'accounts' => CashAccount::active()->orderBy('id')->get(),
        ]);
    }
}
