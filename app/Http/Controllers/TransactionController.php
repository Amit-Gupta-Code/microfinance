<?php

namespace App\Http\Controllers;

use App\Accounting\Accounts;
use App\Models\CashAccount;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Services\AccountingService;
use App\Services\DashboardService;
use App\Services\TransactionReversalService;
use App\Support\FinancialYear;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        [$from, $to] = FinancialYear::range($request->input('preset', 'this_month'), $request->input('from'), $request->input('to'));
        $entries = JournalEntry::with(['creator', 'lines.account'])
            ->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))
            ->when($request->input('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('account_id'), fn ($q, $v) => $q->whereHas('lines', fn ($l) => $l->where('account_id', $v)))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('entry_number', 'like', "%{$t}%")->orWhere('description', 'like', "%{$t}%")))
            ->latest('entry_date')->latest('id')->paginate(30)->withQueryString();

        return view('transactions.index', [
            'entries' => $entries,
            'accounts' => ChartOfAccount::where('subtype', '!=', 'group')->orderBy('code')->get(),
        ]);
    }

    public function show(JournalEntry $entry)
    {
        $entry->load(['lines.account', 'creator', 'reversalOf', 'reversedBy', 'source']);

        return view('transactions.show', ['entry' => $entry, 'reversible' => $entry->status === 'posted' && ! $entry->reversal_of_id && $entry->type !== 'reversal']);
    }

    public function reverse(Request $request, JournalEntry $entry, TransactionReversalService $reversals)
    {
        $v = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $rev = $reversals->reverseEntry($entry, $v['reason']);

        return redirect()->route('transactions.show', $rev)->with('success', __('Reversal :n posted. The original entry is kept for history.', ['n' => $rev->entry_number]));
    }

    public function reverseAdjustment(Request $request, LoanAdjustment $adjustment, TransactionReversalService $reversals)
    {
        $v = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $reversals->reverseAdjustment($adjustment, $v['reason']);

        return back()->with('success', __('Adjustment :n reversed.', ['n' => $adjustment->adjustment_number]));
    }

    /** Self-checks: ledger balance, sub-ledgers vs control accounts, and the dashboard equation. */
    public function integrity(AccountingService $ledger, DashboardService $dashboard)
    {
        $report = $ledger->integrityReport();
        $tb = $ledger->trialBalance();
        $p = $dashboard->position();

        $loanSubledger = Loan::whereIn('status', Loan::RUNNING)->with('installments')->get()->sum(fn ($l) => $l->summary()['remaining_principal']);
        $loanControl = $ledger->balance(Accounts::id(Accounts::LOAN_RECEIVABLE));
        $cashSubledger = CashAccount::all()->sum(fn ($c) => $c->balance());
        $cashControl = $ledger->balanceBySubtype('cash');

        // Raw debit/credit nets per account type (contra accounts such as 3900 net naturally).
        $net = fn (string $type) => collect($tb['rows'])->where('type', $type)->sum(fn ($r) => $r['debit'] - $r['credit']);
        $assets = $net('asset');
        $liabilities = -$net('liability');
        $equity = -$net('equity');
        $income = -$net('income');
        $expenses = $net('expense');

        $checks = [
            ['label' => __('Every journal entry balances (debit = credit)'), 'ok' => (int) $report['unbalanced_entries'] === 0, 'detail' => (int) $report['unbalanced_entries'].' '.__('unbalanced')],
            ['label' => __('Trial balance totals agree'), 'ok' => $tb['balanced'], 'detail' => inr($tb['total_debit']).' = '.inr($tb['total_credit'])],
            ['label' => __('Loan schedules agree with Loan Principal Receivable'), 'ok' => $loanSubledger === $loanControl, 'detail' => inr($loanSubledger).' / '.inr($loanControl)],
            ['label' => __('Cash accounts agree with cash in the ledger'), 'ok' => $cashSubledger === $cashControl, 'detail' => inr($cashSubledger).' / '.inr($cashControl)],
            ['label' => __('Assets = Liabilities + Equity + (Income − Expenses)'), 'ok' => $assets === $liabilities + $equity + $income - $expenses, 'detail' => inr($assets).' = '.inr($liabilities + $equity + $income - $expenses)],
            ['label' => __('Book value = Net capital + Undistributed realized profit + Partner profit balances'), 'ok' => $p['book_value'] === $equity + $income - $expenses, 'detail' => inr($p['book_value']).' / '.inr($equity + $income - $expenses)],
            ['label' => __('Available cash on dashboard = ledger cash'), 'ok' => $p['available_cash'] === $cashControl, 'detail' => inr($p['available_cash'])],
        ];

        return view('transactions.integrity', ['checks' => $checks, 'tb' => $tb, 'position' => $p]);
    }
}
