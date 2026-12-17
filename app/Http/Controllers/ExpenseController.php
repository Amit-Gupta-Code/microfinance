<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateTransactionException;
use App\Models\CashAccount;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\DocumentVault;
use App\Services\ExpenseService;
use App\Support\FinancialYear;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public function __construct(private ExpenseService $expenses) {}

    public function index(Request $request)
    {
        [$from, $to] = FinancialYear::range($request->input('preset', 'this_month'), $request->input('from'), $request->input('to'));
        $base = Expense::query()
            ->when($from, fn ($q) => $q->whereDate('expense_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('expense_date', '<=', $to))
            ->when($request->input('category'), fn ($q, $v) => $q->where('expense_category_id', $v))
            ->when($request->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('description', 'like', "%{$t}%")->orWhere('expense_number', 'like', "%{$t}%")));
        $byCategory = (clone $base)->where('status', 'posted')->selectRaw('expense_category_id, SUM(amount) total')->groupBy('expense_category_id')->pluck('total', 'expense_category_id');

        return view('expenses.index', [
            'expenses' => $base->with(['category', 'cashAccount', 'creator', 'approver'])->latest('expense_date')->latest('id')->paginate(25)->withQueryString(),
            'categories' => ExpenseCategory::orderBy('name')->get(),
            'byCategory' => $byCategory, 'from' => $from, 'to' => $to,
            'pendingCount' => Expense::where('status', 'pending')->count(),
        ]);
    }

    public function create()
    {
        return view('expenses.create', [
            'categories' => ExpenseCategory::where('is_active', true)->orderBy('name')->get(),
            'accounts' => CashAccount::active()->orderBy('id')->get(),
            'users' => User::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'key' => $this->idempotencyKey(),
        ]);
    }

    public function store(Request $request, DocumentVault $vault)
    {
        $v = $request->validate([
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'expense_category_id' => ['required', Rule::exists('expense_categories', 'id')->where('is_active', true)],
            'cash_account_id' => ['required', Rule::exists('cash_accounts', 'id')->where('is_active', true)],
            'paid_by_user_id' => ['nullable', 'exists:users,id'],
            'paid_by_name' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:500'],
            'bill' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $v['amount'] = Money::toPaise($v['amount']);
        $v['bill_path'] = $request->file('bill') ? $vault->store($request->file('bill'), 'bills')['path'] : null;
        $approveNow = $request->user()->can('expenses.approve') && $request->boolean('approve_now', true);
        try {
            $e = $this->expenses->create($v, $approveNow, $v['idempotency_key']);
        } catch (DuplicateTransactionException) {
            return redirect()->route('expenses.index')->with('success', __('This expense was already recorded.'));
        }

        return redirect()->route('expenses.index')->with('success', $e->status === 'posted'
            ? __('Expense :n recorded and posted: :a. Available cash decreased.', ['n' => $e->expense_number, 'a' => inr($e->amount)])
            : __('Expense :n saved and waiting for approval. No balance changes until approved.', ['n' => $e->expense_number]));
    }

    public function approve(Expense $expense)
    {
        $this->expenses->approve($expense, 'exp-approve:'.$expense->id);

        return back()->with('success', __('Expense approved and posted.'));
    }

    public function reject(Request $request, Expense $expense)
    {
        $v = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $this->expenses->reject($expense, $v['reason']);

        return back()->with('success', __('Expense rejected.'));
    }

    public function bill(Expense $expense, DocumentVault $vault)
    {
        abort_unless($expense->bill_path && $vault->exists($expense->bill_path), 404);

        return $vault->response($expense->bill_path, null, $expense->expense_number.'-bill');
    }

    public function storeCategory(Request $request)
    {
        $v = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:expense_categories,name'], 'name_hi' => ['nullable', 'string', 'max:100']]);
        $this->expenses->createCategory($v['name'], $v['name_hi'] ?? null);

        return back()->with('success', __('Expense category added.'));
    }
}
