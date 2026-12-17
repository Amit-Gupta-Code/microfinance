<?php

namespace App\Http\Controllers;

use App\Accounting\Accounts;
use App\Exceptions\DuplicateTransactionException;
use App\Models\Borrower;
use App\Models\CashAccount;
use App\Models\ChartOfAccount;
use App\Models\Loan;
use App\Models\Repayment;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\AuditLogger;
use App\Services\LoanService;
use App\Services\RepaymentService;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LoanController extends Controller
{
    public function __construct(private LoanService $loans, private AuditLogger $audit) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $status = $request->input('status');
        $q = Loan::visibleTo($user)->with(['borrower.address', 'staff', 'installments'])
            ->when($status === 'running', fn ($w) => $w->whereIn('status', Loan::RUNNING))
            ->when($status === 'pending', fn ($w) => $w->whereIn('status', Loan::PRE_DISBURSEMENT))
            ->when($status && ! in_array($status, ['running', 'pending'], true), fn ($w) => $w->where('status', $status))
            ->when($request->boolean('restructured'), fn ($w) => $w->where('is_restructured', true))
            ->when($request->input('staff_id'), fn ($w, $v) => $w->where('assigned_staff_id', $v))
            ->when($request->input('q'), fn ($w, $t) => $w->where(fn ($x) => $x->where('loan_number', 'like', "%{$t}%")
                ->orWhereHas('borrower', fn ($b) => $b->search($t))));
        $q = match ($request->input('sort')) {
            'principal' => $q->orderByDesc('principal'),
            'maturity' => $q->orderBy('maturity_date'),
            default => $q->latest('id'),
        };
        $loans = $q->paginate(20)->withQueryString();
        $staff = User::role('staff')->orderBy('name')->pluck('name', 'id');

        return view('loans.index', compact('loans', 'staff'));
    }

    public function create(Request $request)
    {
        $borrower = $request->integer('borrower') ? Borrower::visibleTo($request->user())->findOrFail($request->integer('borrower')) : null;

        return view('loans.create', ['borrower' => $borrower]);
    }

    public function edit(Loan $loan)
    {
        $this->authorize('update', $loan);

        return view('loans.edit', compact('loan'));
    }

    public function show(Request $request, Loan $loan)
    {
        $this->authorize('view', $loan);
        $loan->load(['borrower.address', 'staff', 'partner', 'fundingAccount', 'guarantor', 'creator', 'approver', 'installments',
            'disbursements.cashAccount', 'adjustments.approver', 'restructures', 'writeOffs', 'agreement.currentVersion', 'followups.user']);
        $summary = $loan->summary();
        $repayments = $loan->repayments()->with(['collector', 'cashAccount'])->get();
        $ledgerPrincipal = app(AccountingService::class)->balance(
            ChartOfAccount::where('code', Accounts::LOAN_RECEIVABLE)->value('id')
        );

        return view('loans.show', [
            'loan' => $loan, 's' => $summary, 'repayments' => $repayments,
            'staff' => User::role('staff')->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'cashAccounts' => CashAccount::active()->orderBy('id')->get(),
            'oldSchedules' => $loan->is_restructured ? $loan->allInstallments()->where('is_current', false)->get()->groupBy('schedule_version') : collect(),
            'key' => $this->idempotencyKey(),
        ]);
    }

    public function printSchedule(Loan $loan)
    {
        $this->authorize('view', $loan);

        return view('loans.schedule-print', ['loan' => $loan->load(['borrower.address', 'installments']), 's' => $loan->summary()]);
    }

    public function submit(Loan $loan)
    {
        $this->authorize('update', $loan);
        $this->loans->submit($loan);

        return back()->with('success', __('Loan submitted for review.'));
    }

    public function approve(Loan $loan)
    {
        $this->authorize('view', $loan);
        $this->loans->approve($loan);

        return back()->with('success', __('Loan approved. Next: generate and sign the agreement. Approval does not change any balance.'));
    }

    public function cancel(Request $request, Loan $loan)
    {
        $this->authorize('view', $loan);
        $v = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->loans->cancel($loan, $v['reason']);

        return back()->with('success', __('Loan cancelled.'));
    }

    public function disburseForm(Loan $loan)
    {
        $this->authorize('view', $loan);
        $accounts = CashAccount::active()->orderBy('id')->get()->map(fn ($c) => ['account' => $c, 'balance' => $c->balance()]);

        return view('loans.disburse', ['loan' => $loan->load('borrower', 'agreement'), 'accounts' => $accounts, 'key' => $this->idempotencyKey(),
            'requireAgreement' => Settings::bool('loans.require_signed_agreement')]);
    }

    public function disburse(Request $request, Loan $loan)
    {
        $this->authorize('view', $loan);
        $v = $request->validate([
            'disbursed_on' => ['required', 'date', 'before_or_equal:today'],
            'cash_account_id' => ['required', Rule::exists('cash_accounts', 'id')->where('is_active', true)],
            'payment_method' => ['required', Rule::in(array_keys(Repayment::METHODS))],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'processing_fee_collected' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
            'confirm' => ['accepted'],
        ]);
        $v['processing_fee_collected'] = Money::toPaise($v['processing_fee_collected'] ?? '0');
        try {
            $d = $this->loans->disburse($loan, $v);
        } catch (DuplicateTransactionException) {
            return redirect()->route('loans.show', $loan)->with('success', __('This disbursement was already recorded.'));
        }

        return redirect()->route('loans.show', $loan)->with('success', __('Disbursement :n recorded: :a. Available cash decreased and outstanding principal increased.', ['n' => $d->disbursement_number, 'a' => inr($d->amount)]));
    }

    public function assign(Request $request, Loan $loan)
    {
        $this->authorize('view', $loan);
        $v = $request->validate(['assigned_staff_id' => ['nullable', 'exists:users,id']]);
        $old = $loan->assigned_staff_id;
        $this->loans->assignStaff($loan, $v['assigned_staff_id'] ? (int) $v['assigned_staff_id'] : null);
        $this->audit->log('loan.staff_assigned', $loan, ['assigned_staff_id' => $old], ['assigned_staff_id' => $v['assigned_staff_id']], null, 'activity', ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id]);

        return back()->with('success', __('Collection staff updated.'));
    }

    public function restructureForm(Loan $loan)
    {
        $this->authorize('view', $loan);

        return view('loans.restructure', ['loan' => $loan->load('borrower'), 's' => $loan->summary()]);
    }

    public function restructure(Request $request, Loan $loan)
    {
        $this->authorize('view', $loan);
        $v = $request->validate([
            'restructure_date' => ['required', 'date', 'before_or_equal:today'],
            'new_interest' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'frequency' => ['required', Rule::in(['daily', 'weekly', 'fortnightly', 'monthly', 'single'])],
            'duration_value' => ['required', 'integer', 'min:1', 'max:3650'],
            'duration_unit' => ['required', Rule::in(['days', 'weeks', 'months'])],
            'installments_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'first_due_date' => ['required', 'date', 'after_or_equal:restructure_date'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $v['new_interest'] = isset($v['new_interest']) && $v['new_interest'] !== '' ? Money::toPaise($v['new_interest']) : null;
        $r = $this->loans->restructure($loan, $v);

        return redirect()->route('loans.show', $loan)->with('success', __('Loan restructured (:n). Original schedule preserved.', ['n' => $r->restructure_number]));
    }

    public function writeOff(Request $request, Loan $loan)
    {
        $this->authorize('view', $loan);
        $v = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000'], 'date' => ['required', 'date', 'before_or_equal:today'], 'confirm' => ['accepted']]);
        $w = $this->loans->writeOff($loan, $v['reason'], $v['date']);

        return back()->with('success', __('Loan written off (:n). Principal loss: :p', ['n' => $w->write_off_number, 'p' => inr($w->principal_amount)]));
    }

    public function waive(Request $request, Loan $loan)
    {
        $this->authorize('view', $loan);
        $v = $request->validate([
            'type' => ['required', Rule::in(['interest', 'principal'])],
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'date' => ['required', 'date', 'before_or_equal:today'],
        ]);
        $amt = Money::toPaise($v['amount']);
        $adj = $v['type'] === 'interest'
            ? $this->loans->waiveInterest($loan, $amt, $v['reason'], $v['date'])
            : $this->loans->waivePrincipal($loan, $amt, $v['reason'], $v['date']);

        return back()->with('success', __('Approved waiver :n recorded.', ['n' => $adj->adjustment_number]));
    }

    public function settle(Request $request, Loan $loan, RepaymentService $repayments)
    {
        $this->authorize('collect', $loan);
        $v = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'waiver' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'waiver_reason' => ['nullable', 'string', 'max:500'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'cash_account_id' => ['required', Rule::exists('cash_accounts', 'id')->where('is_active', true)],
            'payment_method' => ['required', Rule::in(array_keys(Repayment::METHODS))],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        try {
            $rep = $repayments->settle($loan, [
                'amount' => Money::toPaise($v['amount']), 'received_on' => $v['received_on'], 'cash_account_id' => (int) $v['cash_account_id'],
                'payment_method' => $v['payment_method'], 'external_reference' => $v['external_reference'] ?? null, 'idempotency_key' => $v['idempotency_key'],
            ], Money::toPaise($v['waiver'] ?? '0'), $v['waiver_reason'] ?? null);
        } catch (DuplicateTransactionException) {
            return back()->with('success', __('This settlement was already recorded.'));
        }

        return redirect()->route('repayments.receipt', $rep)->with('success', __('Early settlement recorded. Loan closed.'));
    }

    public function addNote(Request $request, Loan $loan)
    {
        $this->authorize('view', $loan);
        $v = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $loan->notesList()->create(['body' => $v['body'], 'user_id' => $request->user()->id]);

        return back()->with('success', __('Note added.'));
    }
}
