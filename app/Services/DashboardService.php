<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Models\Borrower;
use App\Models\CollectionFollowup;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Repayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Every figure here is DERIVED: balances from posted journal lines, expectations from the
 * current repayment schedules. There are no stored / editable dashboard totals.
 *
 *  Available Cash        = Σ cash accounts (ledger)
 *  Outstanding Principal = Loan Principal Receivable (ledger)
 *  Remaining Exp. Int.   = Contractual interest − collected − waived − cancelled − written off
 *  Total Receivable      = Outstanding Principal + Remaining Expected Interest
 *  Realized Net Profit   = Interest collected + other realized income − expenses − credit losses
 *  Current Book Value    = Available Cash + Outstanding Principal + Other Assets − Liabilities
 *  Projected Value       = Current Book Value + Remaining Expected Interest   (ESTIMATE)
 */
class DashboardService
{
    public function __construct(private AccountingService $ledger, private CapitalService $capital) {}

    public function availableCash(?string $asOf = null): int
    {
        return $this->ledger->balanceBySubtype('cash', $asOf);
    }

    public function outstandingPrincipal(?string $asOf = null): int
    {
        return $this->ledger->balance(Accounts::LOAN_RECEIVABLE, $asOf);
    }

    public function interestCollected(?string $asOf = null, ?string $from = null): int
    {
        return $this->ledger->balance(Accounts::INTEREST_INCOME, $asOf, $from);
    }

    public function otherIncome(?string $asOf = null, ?string $from = null): int
    {
        return $this->ledger->balanceBySubtype(['fee_income', 'other_income'], $asOf, $from);
    }

    public function expenses(?string $asOf = null, ?string $from = null): int
    {
        return $this->ledger->balanceBySubtype(['operating_expense', 'cash_shortage'], $asOf, $from);
    }

    public function creditLosses(?string $asOf = null, ?string $from = null): int
    {
        return $this->ledger->balance(Accounts::CREDIT_LOSS, $asOf, $from);
    }

    public function realizedNetProfit(?string $asOf = null, ?string $from = null): int
    {
        return $this->interestCollected($asOf, $from) + $this->otherIncome($asOf, $from)
            - $this->expenses($asOf, $from) - $this->creditLosses($asOf, $from);
    }

    /**
     * Remaining expected interest as of a date, by the documented formula:
     *   Contractual interest of disbursed loans − interest collected − waived/cancelled − written off.
     */
    public function remainingExpectedInterest(?string $asOf = null, ?int $loanId = null): int
    {
        $asOf ??= now()->toDateString();
        $loanIds = DB::table('loan_disbursements')->where('status', 'posted')->where('disbursed_on', '<=', $asOf)
            ->when($loanId, fn ($q) => $q->where('loan_id', $loanId))->pluck('loan_id');
        if ($loanIds->isEmpty()) {
            return 0;
        }
        $contractual = (int) Loan::whereIn('id', $loanIds)->sum('total_interest');

        $collected = (int) DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', Accounts::id(Accounts::INTEREST_INCOME))
            ->whereIn('journal_entries.loan_id', $loanIds)
            ->where('journal_entries.entry_date', '<=', $asOf)
            ->selectRaw('COALESCE(SUM(journal_lines.credit) - SUM(journal_lines.debit), 0) v')->value('v');

        $waived = (int) DB::table('loan_adjustments')->whereIn('loan_id', $loanIds)->where('type', 'interest_waiver')
            ->where('status', 'posted')->where('adjustment_date', '<=', $asOf)->sum('amount');

        $writtenOff = (int) DB::table('loan_write_offs')->whereIn('loan_id', $loanIds)
            ->where('status', 'posted')->where('write_off_date', '<=', $asOf)->sum('interest_amount');

        return max(0, $contractual - $collected - $waived - $writtenOff);
    }

    /** The complete financial position as of a date. */
    public function position(?string $asOf = null): array
    {
        $asOf ??= now()->toDateString();
        $cash = $this->availableCash($asOf);
        $principal = $this->outstandingPrincipal($asOf);
        $otherAssets = $this->ledger->balanceBySubtype('other_asset', $asOf);
        $liabilities = $this->ledger->balanceBySubtype('liability', $asOf);
        $expectedInterest = $this->remainingExpectedInterest($asOf);
        $book = $cash + $principal + $otherAssets - $liabilities;

        return [
            'as_of' => $asOf,
            'starting_capital' => $this->capital->openingCapital($asOf),
            'capital_added' => $this->capital->capitalAdded($asOf),
            'capital_withdrawn' => $this->capital->withdrawn('capital', $asOf),
            'profit_withdrawn' => $this->capital->withdrawn('profit', $asOf),
            'reinvested' => $this->capital->reinvested($asOf),
            'available_cash' => $cash,
            'outstanding_principal' => $principal,
            'remaining_expected_interest' => $expectedInterest,
            'total_receivable' => $principal + $expectedInterest,
            'interest_collected' => $this->interestCollected($asOf),
            'other_income' => $this->otherIncome($asOf),
            'total_expenses' => $this->expenses($asOf),
            'credit_losses' => $this->creditLosses($asOf),
            'realized_net_profit' => $this->realizedNetProfit($asOf),
            'distributed_profit' => $this->capital->distributedProfit($asOf),
            'other_assets' => $otherAssets,
            'liabilities' => $liabilities,
            'book_value' => $book,
            'projected_value' => $book + $expectedInterest,
            'net_capital' => $this->capital->netCapital($asOf),
        ];
    }

    /** Collection figures relative to a reference day. */
    public function collections(?string $day = null, ?User $user = null): array
    {
        $d = CarbonImmutable::parse($day ?? now()->toDateString());
        $today = $d->toDateString();
        $tomorrow = $d->addDay()->toDateString();

        $base = fn () => $this->installmentBase($user);
        $remainingSql = '(principal_due - principal_paid - principal_waived + interest_due - interest_paid - interest_waived)';

        $sumRemaining = fn ($from, $to) => (int) $base()->whereBetween('due_date', [$from, $to])->sum(DB::raw($remainingSql));

        $overdue = $base()->where('due_date', '<', $today)
            ->selectRaw('COALESCE(SUM(principal_due - principal_paid - principal_waived),0) p, COALESCE(SUM(interest_due - interest_paid - interest_waived),0) i')
            ->first();

        $repayments = fn ($from, $to) => (int) Repayment::posted()->whereBetween('received_on', [$from, $to])
            ->when($user && ! $user->can('loans.view_all'), fn ($q) => $q->whereHas('loan', fn ($l) => $l->where('assigned_staff_id', $user->id)))
            ->sum('amount');

        $expectedToday = (int) $this->installmentBase($user, includeSettled: true)->where('due_date', $today)->sum('total_due');

        return [
            'today_expected' => $expectedToday,
            'today_actual' => $repayments($today, $today),
            'today_pending' => $sumRemaining($today, $today),
            'tomorrow_expected' => $sumRemaining($tomorrow, $tomorrow),
            'next7' => $sumRemaining($tomorrow, $d->addDays(7)->toDateString()),
            'next30' => $sumRemaining($tomorrow, $d->addDays(30)->toDateString()),
            'this_month' => $repayments($d->startOfMonth()->toDateString(), $today),
            'last_month' => $repayments($d->subMonthNoOverflow()->startOfMonth()->toDateString(), $d->subMonthNoOverflow()->endOfMonth()->toDateString()),
            'overdue_principal' => (int) $overdue->p,
            'overdue_interest' => (int) $overdue->i,
            'overdue_total' => (int) $overdue->p + (int) $overdue->i,
        ];
    }

    public function customers(?User $user = null): array
    {
        $loans = Loan::query()->when($user, fn ($q) => $q->visibleTo($user));
        $counts = (clone $loans)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $borrowers = Borrower::query()->when($user, fn ($q) => $q->visibleTo($user));

        return [
            'total_borrowers' => (clone $borrowers)->count(),
            'active_borrowers' => (clone $borrowers)->whereHas('loans', fn ($q) => $q->whereIn('status', Loan::RUNNING))->count(),
            'active_loans' => (int) collect(Loan::RUNNING)->sum(fn ($s) => $counts[$s] ?? 0),
            'completed_loans' => (int) ($counts['completed'] ?? 0),
            'overdue_loans' => (int) ($counts['overdue'] ?? 0),
            'partially_paid_loans' => (int) ($counts['partially_paid'] ?? 0),
            'restructured_loans' => (int) (clone $loans)->where('is_restructured', true)->whereIn('status', Loan::RUNNING)->count(),
            'written_off_loans' => (int) ($counts['written_off'] ?? 0),
            'pending_loans' => (int) collect(Loan::PRE_DISBURSEMENT)->sum(fn ($s) => $counts[$s] ?? 0),
        ];
    }

    /** Overdue aging buckets by days past due of each unpaid installment. */
    public function aging(?string $asOf = null, ?User $user = null): array
    {
        $asOf ??= now()->toDateString();
        $buckets = ['1-7' => [1, 7], '8-15' => [8, 15], '16-30' => [16, 30], '31-60' => [31, 60], '61-90' => [61, 90], '90+' => [91, 100000]];
        $rows = $this->installmentBase($user)->where('due_date', '<', $asOf)
            ->get(['loan_id', 'due_date', 'principal_due', 'principal_paid', 'principal_waived', 'interest_due', 'interest_paid', 'interest_waived']);
        $out = [];
        foreach ($buckets as $label => [$min, $max]) {
            $out[$label] = ['amount' => 0, 'loans' => []];
        }
        $ref = CarbonImmutable::parse($asOf);
        foreach ($rows as $r) {
            $days = (int) CarbonImmutable::parse($r->due_date)->diffInDays($ref);
            foreach ($buckets as $label => [$min, $max]) {
                if ($days >= $min && $days <= $max) {
                    $out[$label]['amount'] += $r->remaining();
                    $out[$label]['loans'][$r->loan_id] = true;
                }
            }
        }

        return array_map(fn ($b) => ['amount' => $b['amount'], 'loans' => count($b['loans'])], $out);
    }

    public function charts(?User $user = null): array
    {
        $months = collect(range(11, 0))->map(fn ($i) => CarbonImmutable::today()->startOfMonth()->subMonths($i));
        $monthKeys = $months->map(fn ($m) => $m->format('Y-m'));
        $labels = $months->map(fn ($m) => $m->translatedFormat('M y'))->all();

        $monthly = fn (string $table, string $dateCol, string $amountCol, array $where = []) => DB::table($table)
            ->selectRaw("DATE_FORMAT({$dateCol}, '%Y-%m') ym, SUM({$amountCol}) v")
            ->where($dateCol, '>=', $months->first()->toDateString())
            ->where($where)->groupBy('ym')->pluck('v', 'ym');

        $ledgerMonthly = function (array $subtypes, bool $creditNormal) use ($months) {
            return DB::table('journal_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
                ->whereIn('chart_of_accounts.subtype', $subtypes)
                ->where('journal_entries.entry_date', '>=', $months->first()->toDateString())
                ->selectRaw("DATE_FORMAT(journal_entries.entry_date, '%Y-%m') ym, SUM(".($creditNormal ? 'credit - debit' : 'debit - credit').') v')
                ->groupBy('ym')->pluck('v', 'ym');
        };

        $interest = $ledgerMonthly(['interest_income'], true);
        $otherIncome = $ledgerMonthly(['fee_income', 'other_income'], true);
        $expense = $ledgerMonthly(['operating_expense', 'cash_shortage', 'credit_loss'], false);
        $disbursed = $monthly('loan_disbursements', 'disbursed_on', 'amount', [['status', '=', 'posted']]);
        $collected = $monthly('repayments', 'received_on', 'amount', [['status', '=', 'posted']]);
        $expected = DB::table('loan_installments')->join('loans', 'loans.id', '=', 'loan_installments.loan_id')
            ->where('loan_installments.is_current', true)->whereNotIn('loans.status', array_merge(Loan::PRE_DISBURSEMENT, ['cancelled']))
            ->where('due_date', '>=', $months->first()->toDateString())->where('due_date', '<=', CarbonImmutable::today()->endOfMonth()->toDateString())
            ->selectRaw("DATE_FORMAT(due_date, '%Y-%m') ym, SUM(total_due) v")->groupBy('ym')->pluck('v', 'ym');

        $pick = fn ($series) => $monthKeys->map(fn ($k) => round(((int) ($series[$k] ?? 0)) / 100, 2))->all();

        $outstandingTrend = $months->map(fn ($m) => round($this->outstandingPrincipal(min($m->endOfMonth()->toDateString(), now()->toDateString())) / 100, 2))->all();

        $days = collect(range(29, 0))->map(fn ($i) => CarbonImmutable::today()->subDays($i));
        $daily = DB::table('repayments')->where('status', 'posted')->where('received_on', '>=', $days->first()->toDateString())
            ->selectRaw('received_on d, SUM(amount) v')->groupBy('d')->pluck('v', 'd');

        $pos = $this->position();
        $aging = $this->aging(null, $user);

        return [
            'months' => $labels,
            'interest' => $pick($interest),
            'profit' => $monthKeys->map(fn ($k) => round((((int) ($interest[$k] ?? 0)) + ((int) ($otherIncome[$k] ?? 0)) - ((int) ($expense[$k] ?? 0))) / 100, 2))->all(),
            'expenses' => $pick($expense),
            'disbursed' => $pick($disbursed),
            'collected' => $pick($collected),
            'expected' => $pick($expected),
            'outstanding' => $outstandingTrend,
            'daily_labels' => $days->map(fn ($d) => $d->format('d M'))->all(),
            'daily' => $days->map(fn ($d) => round(((int) ($daily[$d->toDateString()] ?? 0)) / 100, 2))->all(),
            'utilization' => ['cash' => round($pos['available_cash'] / 100, 2), 'principal' => round($pos['outstanding_principal'] / 100, 2)],
            'aging_labels' => array_keys($aging),
            'aging' => array_map(fn ($b) => round($b['amount'] / 100, 2), array_values($aging)),
        ];
    }

    public function upcoming(?User $user = null, int $days = 7, int $limit = 10)
    {
        return $this->installmentBase($user)->with('loan.borrower.address')
            ->whereBetween('due_date', [now()->toDateString(), now()->addDays($days)->toDateString()])
            ->orderBy('due_date')->limit($limit)->get();
    }

    public function overdueBorrowers(?User $user = null, int $limit = 10)
    {
        return Loan::with('borrower.address')->where('status', 'overdue')
            ->when($user, fn ($q) => $q->visibleTo($user))->limit($limit)->get()
            ->map(fn ($l) => ['loan' => $l, 'summary' => $l->summary()])
            ->sortByDesc(fn ($r) => $r['summary']['overdue_days'])->values();
    }

    public function recentTransactions(int $limit = 10)
    {
        return JournalEntry::with('creator')->latest('id')->limit($limit)->get();
    }

    public function followupsDue(?User $user = null)
    {
        return CollectionFollowup::with('loan.borrower')->whereDate('next_followup_date', '<=', now()->toDateString())
            ->when($user && ! $user->can('loans.view_all'), fn ($q) => $q->whereHas('loan', fn ($l) => $l->where('assigned_staff_id', $user->id)))
            ->latest('next_followup_date')->limit(10)->get();
    }

    /** Current installments of running loans with something still outstanding. */
    public function installmentBase(?User $user = null, bool $includeSettled = false)
    {
        return LoanInstallment::query()
            ->where('is_current', true)
            ->when(! $includeSettled, fn ($q) => $q->whereNotIn('loan_installments.status', ['paid', 'waived', 'written_off', 'superseded']))
            ->when($includeSettled, fn ($q) => $q->whereNotIn('loan_installments.status', ['written_off', 'superseded']))
            ->whereHas('loan', function ($q) use ($user, $includeSettled) {
                $q->whereIn('status', $includeSettled ? [...Loan::RUNNING, 'completed'] : Loan::RUNNING);
                if ($user && ! $user->can('loans.view_all')) {
                    $q->where('assigned_staff_id', $user->id);
                }
            });
    }
}
