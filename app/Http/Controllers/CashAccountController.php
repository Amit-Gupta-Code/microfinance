<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateTransactionException;
use App\Models\CashAccount;
use App\Models\CashReconciliation;
use App\Models\CashTransfer;
use App\Models\JournalLine;
use App\Models\Partner;
use App\Models\User;
use App\Services\CashReconciliationService;
use App\Services\CashService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CashAccountController extends Controller
{
    public function __construct(private CashService $cash) {}

    public function index()
    {
        return view('cash.index', [
            'holdings' => $this->cash->holdings(),
            'transfers' => CashTransfer::with(['from', 'to', 'creator'])->latest('transfer_date')->latest('id')->limit(20)->get(),
            'reconciliations' => CashReconciliation::with(['cashAccount', 'reconciler'])->latest('id')->limit(10)->get(),
            'partners' => Partner::orderBy('name')->pluck('name', 'id'),
            'users' => User::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, CashAccount $cashAccount)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->toDateString());
        $opening = $cashAccount->balance(Carbon::parse($from)->subDay()->toDateString());
        $lines = JournalLine::with('entry')->where('account_id', $cashAccount->account_id)
            ->whereHas('entry', fn ($q) => $q->whereBetween('entry_date', [$from, $to]))
            ->get()->sortBy(fn ($l) => $l->entry->entry_date->toDateString().str_pad((string) $l->journal_entry_id, 10, '0', STR_PAD_LEFT))->values();
        $running = $opening;
        $rows = $lines->map(function ($l) use (&$running) {
            $running += (int) $l->debit - (int) $l->credit;

            return ['line' => $l, 'balance' => $running];
        });

        return view('cash.show', ['account' => $cashAccount, 'rows' => $rows, 'opening' => $opening, 'closing' => $running, 'from' => $from, 'to' => $to,
            'in' => $lines->sum('debit'), 'out' => $lines->sum('credit')]);
    }

    public function daily(Request $request)
    {
        $date = $request->input('date', now()->toDateString());

        return view('cash.daily', ['date' => $date, 'report' => ['accounts' => $this->cash->dailyCashReport($date)]]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_hi' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(CashAccount::TYPES))],
            'partner_id' => ['nullable', 'exists:partners,id'],
            'user_id' => ['nullable', 'exists:users,id'],
            'bank_details' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $c = $this->cash->createAccount($v);

        return back()->with('success', __('Cash account :n created.', ['n' => $c->name]));
    }

    public function transferForm()
    {
        return view('cash.transfer', ['accounts' => CashAccount::active()->orderBy('id')->get(), 'key' => $this->idempotencyKey()]);
    }

    public function transfer(Request $request)
    {
        $v = $request->validate([
            'from_cash_account_id' => ['required', Rule::exists('cash_accounts', 'id')->where('is_active', true)],
            'to_cash_account_id' => ['required', 'different:from_cash_account_id', Rule::exists('cash_accounts', 'id')->where('is_active', true)],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        try {
            $t = $this->cash->transfer(CashAccount::findOrFail($v['from_cash_account_id']), CashAccount::findOrFail($v['to_cash_account_id']),
                Money::toPaise($v['amount']), $v['date'], $v['notes'] ?? null, $v['idempotency_key']);
        } catch (DuplicateTransactionException) {
            return redirect()->route('cash.index')->with('success', __('This transfer was already recorded.'));
        }

        return redirect()->route('cash.index')->with('success', __('Transfer :n recorded: :a. Total cash is unchanged; it is not income.', ['n' => $t->transfer_number, 'a' => inr($t->amount)]));
    }

    public function reconcileForm(Request $request)
    {
        $accounts = CashAccount::active()->orderBy('id')->get();
        $selected = $accounts->firstWhere('id', $request->integer('cash_account_id')) ?? $accounts->first();

        return view('cash.reconcile', ['accounts' => $accounts, 'selected' => $selected, 'recorded' => $selected?->balance() ?? 0]);
    }

    public function reconcile(Request $request, CashReconciliationService $service)
    {
        $v = $request->validate([
            'cash_account_id' => ['required', Rule::exists('cash_accounts', 'id')->where('is_active', true)],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'denominations' => ['nullable', 'array'],
            'denominations.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'physical' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'post_adjustment' => ['boolean'],
        ]);
        $r = $service->reconcile(CashAccount::findOrFail($v['cash_account_id']), $v['date'], Money::toPaise($v['physical']),
            array_filter($v['denominations'] ?? []), $v['notes'] ?? null, $request->boolean('post_adjustment'));
        $msg = $r->difference === 0 ? __('Cash matched the records.') : __('Difference of :d recorded (:s).', ['d' => inr(abs($r->difference)), 's' => $r->difference < 0 ? __('shortage') : __('excess')]);

        return redirect()->route('cash.index')->with('success', $msg);
    }
}
