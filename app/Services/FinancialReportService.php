<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Models\Borrower;
use App\Models\CashAccount;
use App\Models\ChartOfAccount;
use App\Models\Expense;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanDisbursement;
use App\Models\LoanWriteOff;
use App\Models\Partner;
use App\Models\PartnerContribution;
use App\Models\PartnerWithdrawal;
use App\Models\ProfitDistributionShare;
use App\Models\Repayment;
use App\Models\User;
use App\Support\FinancialYear;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * All reports return a uniform structure consumed by the generic report view and exporters:
 *   ['title', 'columns' => [key => [label, type]], 'rows' => [...], 'totals' => [...], 'summary' => [...], 'notes' => [...]]
 * Column types: text | money | date | number | percent | status
 * Money values are integer paise. Sensitive identity data is never included.
 */
class FinancialReportService
{
    public const REPORTS = [
        'daily_summary' => ['Daily financial summary', 'दैनिक वित्तीय सारांश', ['date']],
        'cashbook' => ['Daily cashbook', 'दैनिक रोकड़ बही', ['range', 'cash_account']],
        'general_ledger' => ['General ledger', 'सामान्य खाता बही', ['range', 'account']],
        'trial_balance' => ['Trial balance', 'तलपट (ट्रायल बैलेंस)', ['as_of']],
        'capital_statement' => ['Capital statement', 'पूंजी विवरण', ['range', 'partner']],
        'partner_investment' => ['Partner investment statement', 'साझेदार निवेश विवरण', ['as_of', 'partner']],
        'partner_profit' => ['Partner profit statement', 'साझेदार लाभ विवरण', ['range', 'partner']],
        'borrower_statement' => ['Borrower statement', 'ग्राहक विवरण', ['borrower']],
        'loan_statement' => ['Loan statement', 'लोन विवरण', ['loan']],
        'disbursements' => ['Loan disbursement report', 'लोन वितरण रिपोर्ट', ['range', 'staff', 'village', 'district', 'cash_account']],
        'repayments' => ['Repayment report', 'वसूली रिपोर्ट', ['range', 'staff', 'village', 'district', 'cash_account', 'borrower', 'loan']],
        'principal_recovery' => ['Principal recovery report', 'मूलधन वसूली रिपोर्ट', ['range', 'village', 'district']],
        'interest_earning' => ['Interest earning report', 'ब्याज आय रिपोर्ट', ['range', 'village', 'district']],
        'pending_collection' => ['Pending collection report', 'बाकी वसूली रिपोर्ट', ['as_of', 'staff', 'village', 'district']],
        'upcoming_collection' => ['Upcoming collection report', 'आने वाली वसूली रिपोर्ट', ['range', 'staff', 'village', 'district']],
        'outstanding_principal' => ['Outstanding principal report', 'बकाया मूलधन रिपोर्ट', ['staff', 'village', 'district', 'status']],
        'overdue_aging' => ['Overdue aging report', 'बकाया आयु रिपोर्ट', ['as_of', 'staff', 'village', 'district']],
        'village_wise' => ['Village-wise lending report', 'गाँव-वार लोन रिपोर्ट', ['district']],
        'staff_wise' => ['Staff-wise collection report', 'स्टाफ-वार वसूली रिपोर्ट', ['range']],
        'expenses' => ['Expense report', 'खर्च रिपोर्ट', ['range', 'cash_account', 'status']],
        'profit_loss' => ['Profit and loss report', 'लाभ-हानि रिपोर्ट', ['range']],
        'balance_sheet' => ['Management balance sheet', 'प्रबंधन बैलेंस शीट', ['as_of']],
        'written_off' => ['Written-off loan report', 'डूबे लोन की रिपोर्ट', ['range']],
        'settlements' => ['Settlement report', 'समझौता (सेटलमेंट) रिपोर्ट', ['range']],
        'historical_position' => ['Historical financial position', 'ऐतिहासिक वित्तीय स्थिति', ['as_of']],
        'annual' => ['Annual financial year report', 'वार्षिक वित्तीय वर्ष रिपोर्ट', ['fy']],
    ];

    private User $user;

    private bool $maskMobile = true;

    public function __construct(private AccountingService $ledger, private DashboardService $dash, private PartnerService $partners, private CashService $cash) {}

    public function run(string $key, array $f, User $user): array
    {
        abort_unless(isset(self::REPORTS[$key]), 404);
        $this->user = $user;
        $this->maskMobile = ! $user->can('borrowers.edit');
        [$title, $titleHi] = self::REPORTS[$key];
        $f = $this->normalize($f);
        $method = lcfirst(str_replace('_', '', ucwords($key, '_')));
        $result = $this->{$method}($f);

        return $result + [
            'key' => $key, 'title' => $title, 'title_hi' => $titleHi, 'filters' => $f,
            'totals' => $result['totals'] ?? [], 'summary' => $result['summary'] ?? [], 'notes' => $result['notes'] ?? [],
        ];
    }

    private function normalize(array $f): array
    {
        $today = now()->toDateString();
        if (! empty($f['preset'])) {
            [$from, $to] = FinancialYear::range($f['preset'], $f['from'] ?? null, $f['to'] ?? null);
            $f['from'] = $from->toDateString();
            $f['to'] = $to->toDateString();
        }
        $f['from'] = $f['from'] ?? now()->startOfMonth()->toDateString();
        $f['to'] = $f['to'] ?? $today;
        $f['as_of'] = $f['as_of'] ?? $today;
        $f['date'] = $f['date'] ?? $today;

        return $f;
    }

    // ================================================================ helpers

    private function loanScope($q, array $f, string $loanCol = 'loans')
    {
        return $q
            ->when(! $this->user->can('loans.view_all'), fn ($w) => $w->where("$loanCol.assigned_staff_id", $this->user->id))
            ->when($f['staff_id'] ?? null, fn ($w, $v) => $w->where("$loanCol.assigned_staff_id", $v))
            ->when($f['village'] ?? null, fn ($w, $v) => $w->where('borrower_addresses.village', $v))
            ->when($f['district'] ?? null, fn ($w, $v) => $w->where('borrower_addresses.district', $v))
            ->when($f['borrower_id'] ?? null, fn ($w, $v) => $w->where("$loanCol.borrower_id", $v))
            ->when($f['loan_id'] ?? null, fn ($w, $v) => $w->where("$loanCol.id", $v));
    }

    private function joinBorrower($q, string $loanCol = 'loans')
    {
        return $q->join('borrowers', 'borrowers.id', '=', "$loanCol.borrower_id")
            ->leftJoin('borrower_addresses', fn ($j) => $j->on('borrower_addresses.borrower_id', '=', 'borrowers.id')->where('borrower_addresses.type', 'current'));
    }

    private function mobile(?string $m): string
    {
        return $this->maskMobile ? mask_mobile($m) : (string) $m;
    }

    private function cols(array $spec): array
    {
        return collect($spec)->map(fn ($v) => ['label' => $v[0], 'type' => $v[1] ?? 'text'])->all();
    }

    private function sumCols(array $rows, array $keys): array
    {
        $t = [];
        foreach ($keys as $k) {
            $t[$k] = array_sum(array_column($rows, $k));
        }

        return $t;
    }

    // ================================================================ reports

    private function dailySummary(array $f): array
    {
        $d = $f['date'];
        $prev = CarbonImmutable::parse($d)->subDay()->toDateString();
        $openingCash = $this->dash->availableCash($prev);
        $closingCash = $this->dash->availableCash($d);
        $rep = Repayment::posted()->where('received_on', $d);
        $rows = [
            ['item' => __('Opening cash (all accounts)'), 'amount' => $openingCash],
            ['item' => __('Principal collected'), 'amount' => (int) (clone $rep)->sum('principal_amount')],
            ['item' => __('Interest collected'), 'amount' => (int) (clone $rep)->sum('interest_amount')],
            ['item' => __('Number of receipts'), 'amount' => null, 'count' => (clone $rep)->count()],
            ['item' => __('Loans disbursed'), 'amount' => (int) LoanDisbursement::where('status', 'posted')->where('disbursed_on', $d)->sum('amount'), 'count' => LoanDisbursement::where('status', 'posted')->where('disbursed_on', $d)->count()],
            ['item' => __('Expenses'), 'amount' => (int) Expense::where('status', 'posted')->where('expense_date', $d)->sum('amount')],
            ['item' => __('Capital added'), 'amount' => (int) PartnerContribution::whereIn('type', ['opening', 'additional'])->where('status', 'posted')->where('contribution_date', $d)->sum('amount')],
            ['item' => __('Withdrawals (capital + profit)'), 'amount' => (int) PartnerWithdrawal::where('status', 'posted')->where('withdrawal_date', $d)->sum('amount')],
            ['item' => __('Closing cash (all accounts)'), 'amount' => $closingCash],
            ['item' => __('New borrowers'), 'amount' => null, 'count' => Borrower::whereDate('created_at', $d)->count()],
        ];

        return ['columns' => $this->cols(['item' => ['Item'], 'amount' => ['Amount', 'money'], 'count' => ['Count', 'number']]), 'rows' => $rows,
            'summary' => [__('Net cash change') => inr($closingCash - $openingCash)]];
    }

    private function cashbook(array $f): array
    {
        $accounts = CashAccount::when($f['cash_account_id'] ?? null, fn ($q, $v) => $q->whereKey($v))->pluck('account_id')->all();
        $opening = $this->ledger->balance($accounts, CarbonImmutable::parse($f['from'])->subDay()->toDateString());
        $lines = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('journal_lines.account_id', $accounts)->whereBetween('journal_entries.entry_date', [$f['from'], $f['to']])
            ->orderBy('journal_entries.entry_date')->orderBy('journal_entries.id')
            ->get(['journal_entries.entry_date', 'journal_entries.entry_number', 'journal_entries.description', 'journal_entries.type', 'chart_of_accounts.name as account', 'journal_lines.debit', 'journal_lines.credit']);
        $bal = $opening;
        $rows = [['date' => $f['from'], 'ref' => '', 'description' => __('Opening balance'), 'account' => '', 'receipt' => null, 'payment' => null, 'balance' => $opening]];
        foreach ($lines as $l) {
            $bal += $l->debit - $l->credit;
            $rows[] = ['date' => $l->entry_date, 'ref' => $l->entry_number, 'description' => $l->description, 'account' => $l->account,
                'receipt' => (int) $l->debit ?: null, 'payment' => (int) $l->credit ?: null, 'balance' => $bal];
        }

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'ref' => ['Entry'], 'description' => ['Description'], 'account' => ['Cash account'],
            'receipt' => ['Receipt (In)', 'money'], 'payment' => ['Payment (Out)', 'money'], 'balance' => ['Balance', 'money']]),
            'rows' => $rows, 'totals' => ['receipt' => (int) $lines->sum('debit'), 'payment' => (int) $lines->sum('credit')],
            'summary' => [__('Opening') => inr($opening), __('Closing') => inr($bal)]];
    }

    private function generalLedger(array $f): array
    {
        $account = isset($f['account_id']) && $f['account_id'] ? ChartOfAccount::find($f['account_id']) : ChartOfAccount::where('code', Accounts::LOAN_RECEIVABLE)->first();
        $opening = $this->ledger->balance($account->id, CarbonImmutable::parse($f['from'])->subDay()->toDateString());
        $sign = $account->normal_balance === 'debit' ? 1 : -1;
        $lines = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->id)->whereBetween('journal_entries.entry_date', [$f['from'], $f['to']])
            ->orderBy('journal_entries.entry_date')->orderBy('journal_entries.id')
            ->get(['journal_entries.id', 'journal_entries.entry_date', 'journal_entries.entry_number', 'journal_entries.description', 'journal_lines.debit', 'journal_lines.credit', 'journal_lines.memo']);
        $bal = $opening;
        $rows = [['date' => $f['from'], 'ref' => '', 'description' => __('Opening balance'), 'debit' => null, 'credit' => null, 'balance' => $opening]];
        foreach ($lines as $l) {
            $bal += $sign * ($l->debit - $l->credit);
            $rows[] = ['date' => $l->entry_date, 'ref' => $l->entry_number, 'description' => $l->description.($l->memo ? ' — '.$l->memo : ''),
                'debit' => (int) $l->debit ?: null, 'credit' => (int) $l->credit ?: null, 'balance' => $bal, '_url' => route('transactions.show', $l->id)];
        }

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'ref' => ['Entry'], 'description' => ['Description'], 'debit' => ['Debit', 'money'], 'credit' => ['Credit', 'money'], 'balance' => ['Balance', 'money']]),
            'rows' => $rows, 'totals' => ['debit' => (int) $lines->sum('debit'), 'credit' => (int) $lines->sum('credit')],
            'summary' => [__('Account') => $account->code.' '.$account->displayName(), __('Closing balance') => inr($bal)]];
    }

    private function trialBalance(array $f): array
    {
        $tb = $this->ledger->trialBalance($f['as_of']);

        return ['columns' => $this->cols(['code' => ['Code'], 'name' => ['Account'], 'type' => ['Type'], 'debit' => ['Debit', 'money'], 'credit' => ['Credit', 'money']]),
            'rows' => $tb['rows'], 'totals' => ['debit' => $tb['total_debit'], 'credit' => $tb['total_credit']],
            'summary' => [__('Balanced') => $tb['balanced'] ? __('Yes — debits equal credits') : __('NO — investigate')]];
    }

    private function capitalStatement(array $f): array
    {
        $c = PartnerContribution::with('partner')->whereBetween('contribution_date', [$f['from'], $f['to']])
            ->when($f['partner_id'] ?? null, fn ($q, $v) => $q->where('partner_id', $v))->get()
            ->map(fn ($x) => ['date' => $x->contribution_date->toDateString(), 'ref' => $x->contribution_number, 'partner' => $x->partner->name,
                'type' => __(PartnerContribution::TYPES[$x->type]), 'in' => (int) $x->amount, 'out' => null, 'status' => $x->status]);
        $w = PartnerWithdrawal::with('partner')->whereBetween('withdrawal_date', [$f['from'], $f['to']])
            ->when($f['partner_id'] ?? null, fn ($q, $v) => $q->where('partner_id', $v))->get()
            ->map(fn ($x) => ['date' => $x->withdrawal_date->toDateString(), 'ref' => $x->withdrawal_number, 'partner' => $x->partner->name,
                'type' => __(PartnerWithdrawal::TYPES[$x->type]), 'in' => null, 'out' => (int) $x->amount, 'status' => $x->status]);
        $rows = $c->concat($w)->sortBy('date')->values()->all();
        $posted = array_filter($rows, fn ($r) => $r['status'] === 'posted');
        $pos = $this->dash->position($f['to']);

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'ref' => ['Ref'], 'partner' => ['Partner'], 'type' => ['Type'], 'in' => ['Added', 'money'], 'out' => ['Withdrawn', 'money'], 'status' => ['Status', 'status']]),
            'rows' => $rows, 'totals' => $this->sumCols($posted, ['in', 'out']),
            'summary' => [__('Starting Capital') => inr($pos['starting_capital']), __('Total Capital Added') => inr($pos['capital_added']),
                __('Capital Withdrawn') => inr($pos['capital_withdrawn']), __('Profit reinvested') => inr($pos['reinvested']), __('Net capital (ledger)') => inr($pos['net_capital'])],
            'notes' => [__('Reinvested profit is shown separately and is not counted again as new capital.')]];
    }

    private function partnerInvestment(array $f): array
    {
        $own = $this->partners->ownership($f['as_of']);
        $rows = Partner::when($f['partner_id'] ?? null, fn ($q, $v) => $q->whereKey($v))->orderBy('id')->get()->map(function ($p) use ($f, $own) {
            $s = $this->partners->summary($p, $f['as_of']);

            return ['partner' => $p->name, 'original' => $s['original_investment'], 'additional' => $s['additional_contribution'], 'reinvested' => $s['reinvested'],
                'returned' => $s['capital_returned'], 'capital' => $s['capital_balance'], 'ownership' => $own[$p->id] ?? '0', 'profit_share' => (string) $p->profit_share_percent,
                'remaining' => $s['remaining_balance'], '_url' => route('partners.show', $p)];
        })->all();

        return ['columns' => $this->cols(['partner' => ['Partner'], 'original' => ['Original investment', 'money'], 'additional' => ['Additional', 'money'], 'reinvested' => ['Reinvested', 'money'],
            'returned' => ['Capital returned', 'money'], 'capital' => ['Capital balance', 'money'], 'ownership' => ['Ownership %', 'percent'], 'profit_share' => ['Profit share %', 'percent'], 'remaining' => ['Total partner balance', 'money']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['original', 'additional', 'reinvested', 'returned', 'capital', 'remaining'])];
    }

    private function partnerProfit(array $f): array
    {
        $rows = Partner::when($f['partner_id'] ?? null, fn ($q, $v) => $q->whereKey($v))->orderBy('id')->get()->map(function ($p) use ($f) {
            $alloc = (int) ProfitDistributionShare::where('partner_id', $p->id)->whereHas('distribution', fn ($q) => $q->where('status', 'posted')->whereBetween('distribution_date', [$f['from'], $f['to']]))->sum('amount');
            $wd = (int) PartnerWithdrawal::where('partner_id', $p->id)->where('type', 'profit')->where('status', 'posted')->whereBetween('withdrawal_date', [$f['from'], $f['to']])->sum('amount');
            $s = $this->partners->summary($p, $f['to']);

            return ['partner' => $p->name, 'share' => (string) $p->profit_share_percent, 'allocated' => $alloc, 'withdrawn' => $wd, 'reinvested' => $s['reinvested'],
                'balance' => $s['profit_balance'], 'undistributed' => $s['undistributed_share']];
        })->all();
        $und = $this->partners->undistributedProfit($f['to']);

        return ['columns' => $this->cols(['partner' => ['Partner'], 'share' => ['Profit share %', 'percent'], 'allocated' => ['Profit allocated (period)', 'money'], 'withdrawn' => ['Profit withdrawn (period)', 'money'],
            'reinvested' => ['Reinvested (to date)', 'money'], 'balance' => ['Profit balance (withdrawable)', 'money'], 'undistributed' => ['Share of undistributed realized profit', 'money']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['allocated', 'withdrawn', 'balance', 'undistributed']),
            'summary' => [__('Realized net profit (to date)') => inr($this->dash->realizedNetProfit($f['to'])), __('Undistributed realized profit') => inr($und)],
            'notes' => [__('Only realized (collected) profit is ever allocated. Expected interest is never distributed.')]];
    }

    private function borrowerStatement(array $f): array
    {
        $b = Borrower::visibleTo($this->user)->find($f['borrower_id'] ?? 0);
        if (! $b) {
            return ['columns' => $this->cols(['info' => ['Select a borrower']]), 'rows' => [], 'notes' => [__('Choose a borrower in the filter to see the statement.')]];
        }
        $rows = [];
        foreach ($b->loans()->with(['disbursements', 'repayments'])->get() as $loan) {
            foreach ($loan->disbursements as $d) {
                $rows[] = ['date' => $d->disbursed_on->toDateString(), 'loan' => $loan->loan_number, 'particulars' => __('Loan disbursed').($d->status !== 'posted' ? ' ('.__('reversed').')' : ''),
                    'debit' => (int) $d->amount, 'credit' => null, 'principal' => null, 'interest' => null, 'ref' => $d->disbursement_number];
            }
            foreach ($loan->repayments as $r) {
                $rows[] = ['date' => $r->received_on->toDateString(), 'loan' => $loan->loan_number, 'particulars' => $r->typeLabel().($r->status !== 'posted' ? ' ('.__('reversed').')' : ''),
                    'debit' => null, 'credit' => (int) $r->amount, 'principal' => (int) $r->principal_amount, 'interest' => (int) $r->interest_amount, 'ref' => $r->receipt_number,
                    '_url' => route('repayments.receipt', $r)];
            }
        }
        usort($rows, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $outstanding = $b->loans->filter->isRunning()->sum(fn ($l) => $l->summary()['outstanding']);

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'loan' => ['Loan'], 'ref' => ['Ref'], 'particulars' => ['Particulars'], 'debit' => ['Given', 'money'],
            'credit' => ['Received', 'money'], 'principal' => ['Principal', 'money'], 'interest' => ['Interest', 'money']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['debit', 'credit', 'principal', 'interest']),
            'summary' => [__('Borrower') => $b->borrower_code.' — '.$b->full_name, __('Mobile') => $this->mobile($b->mobile), __('Total outstanding') => inr($outstanding)]];
    }

    private function loanStatement(array $f): array
    {
        $loan = Loan::visibleTo($this->user)->with(['borrower', 'disbursements', 'repayments', 'adjustments', 'writeOffs'])->find($f['loan_id'] ?? 0);
        if (! $loan) {
            return ['columns' => $this->cols(['info' => ['Select a loan']]), 'rows' => [], 'notes' => [__('Choose a loan in the filter to see the statement.')]];
        }
        $events = [];
        foreach ($loan->disbursements->where('status', 'posted') as $d) {
            $events[] = ['date' => $d->disbursed_on->toDateString(), 'particulars' => __('Disbursed'), 'ref' => $d->disbursement_number, 'p' => (int) $d->amount, 'i' => (int) $loan->total_interest, 'paid_p' => 0, 'paid_i' => 0];
        }
        foreach ($loan->repayments->where('status', 'posted')->sortBy('received_on') as $r) {
            $events[] = ['date' => $r->received_on->toDateString(), 'particulars' => $r->typeLabel(), 'ref' => $r->receipt_number, 'p' => 0, 'i' => 0, 'paid_p' => (int) $r->principal_amount, 'paid_i' => (int) $r->interest_amount];
        }
        foreach ($loan->adjustments->where('status', 'posted') as $a) {
            $events[] = ['date' => $a->adjustment_date->toDateString(), 'particulars' => __($a->type === 'interest_waiver' ? 'Interest waived' : 'Principal waived'), 'ref' => $a->adjustment_number,
                'p' => 0, 'i' => 0, 'paid_p' => $a->type === 'principal_waiver' ? (int) $a->amount : 0, 'paid_i' => $a->type === 'interest_waiver' ? (int) $a->amount : 0];
        }
        foreach ($loan->writeOffs->where('status', 'posted') as $w) {
            $events[] = ['date' => $w->write_off_date->toDateString(), 'particulars' => __('Written off'), 'ref' => $w->write_off_number, 'p' => 0, 'i' => 0, 'paid_p' => (int) $w->principal_amount, 'paid_i' => (int) $w->interest_amount];
        }
        usort($events, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $op = 0;
        $oi = 0;
        $rows = [];
        foreach ($events as $e) {
            $op += $e['p'] - $e['paid_p'];
            $oi += $e['i'] - $e['paid_i'];
            $rows[] = ['date' => $e['date'], 'ref' => $e['ref'], 'particulars' => $e['particulars'], 'principal_in' => $e['paid_p'] ?: null, 'interest_in' => $e['paid_i'] ?: null,
                'out_principal' => $op, 'out_interest' => $oi, 'outstanding' => $op + $oi];
        }
        $s = $loan->summary();

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'ref' => ['Ref'], 'particulars' => ['Particulars'], 'principal_in' => ['Principal received/waived', 'money'],
            'interest_in' => ['Interest received/waived', 'money'], 'out_principal' => ['Principal outstanding', 'money'], 'out_interest' => ['Interest outstanding', 'money'], 'outstanding' => ['Total outstanding', 'money']]),
            'rows' => $rows,
            'summary' => [__('Loan') => $loan->loan_number.' — '.$loan->borrower->full_name, __('Status') => $loan->statusLabel(), __('Principal') => inr($loan->principal),
                __('Total interest') => inr($loan->total_interest), __('Outstanding') => inr($s['outstanding'])]];
    }

    private function disbursements(array $f): array
    {
        $q = $this->joinBorrower(DB::table('loan_disbursements')->join('loans', 'loans.id', '=', 'loan_disbursements.loan_id'))
            ->join('cash_accounts', 'cash_accounts.id', '=', 'loan_disbursements.cash_account_id')
            ->whereBetween('loan_disbursements.disbursed_on', [$f['from'], $f['to']])->where('loan_disbursements.status', 'posted')
            ->when($f['cash_account_id'] ?? null, fn ($w, $v) => $w->where('loan_disbursements.cash_account_id', $v));
        $rows = $this->loanScope($q, $f)->orderBy('loan_disbursements.disbursed_on')
            ->get(['loan_disbursements.disbursed_on', 'loan_disbursements.disbursement_number', 'loans.id as loan_id', 'loans.loan_number', 'borrowers.full_name', 'borrower_addresses.village',
                'loan_disbursements.amount', 'loans.total_interest', 'loans.total_payable', 'cash_accounts.name as cash'])
            ->map(fn ($r) => ['date' => $r->disbursed_on, 'ref' => $r->disbursement_number, 'loan' => $r->loan_number, 'borrower' => $r->full_name, 'village' => $r->village,
                'amount' => (int) $r->amount, 'interest' => (int) $r->total_interest, 'payable' => (int) $r->total_payable, 'cash' => $r->cash, '_url' => route('loans.show', $r->loan_id)])->all();

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'ref' => ['Ref'], 'loan' => ['Loan'], 'borrower' => ['Borrower'], 'village' => ['Village'],
            'amount' => ['Principal', 'money'], 'interest' => ['Contractual interest', 'money'], 'payable' => ['Total payable', 'money'], 'cash' => ['From account']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['amount', 'interest', 'payable'])];
    }

    private function repaymentRows(array $f)
    {
        $collector = $f['staff_id'] ?? null; // for collections, "staff" means who collected
        unset($f['staff_id']);
        $q = $this->joinBorrower(DB::table('repayments')->join('loans', 'loans.id', '=', 'repayments.loan_id'))
            ->join('cash_accounts', 'cash_accounts.id', '=', 'repayments.cash_account_id')
            ->leftJoin('users', 'users.id', '=', 'repayments.collected_by')
            ->whereBetween('repayments.received_on', [$f['from'], $f['to']])->where('repayments.status', 'posted')
            ->when($f['cash_account_id'] ?? null, fn ($w, $v) => $w->where('repayments.cash_account_id', $v))
            ->when($collector, fn ($w, $v) => $w->where('repayments.collected_by', $v));

        return $this->loanScope($q, $f)->orderBy('repayments.received_on')->orderBy('repayments.id');
    }

    private function repayments(array $f): array
    {
        $rows = $this->repaymentRows($f)->get(['repayments.id', 'repayments.received_on', 'repayments.receipt_number', 'loans.id as loan_id', 'loans.loan_number', 'borrowers.full_name', 'borrower_addresses.village',
            'repayments.amount', 'repayments.principal_amount', 'repayments.interest_amount', 'repayments.payment_method', 'cash_accounts.name as cash', 'users.name as collector'])
            ->map(fn ($r) => ['date' => $r->received_on, 'receipt' => $r->receipt_number, 'loan' => $r->loan_number, 'borrower' => $r->full_name, 'village' => $r->village,
                'amount' => (int) $r->amount, 'principal' => (int) $r->principal_amount, 'interest' => (int) $r->interest_amount,
                'method' => __(Repayment::METHODS[$r->payment_method] ?? $r->payment_method), 'cash' => $r->cash, 'collector' => $r->collector, '_url' => route('repayments.receipt', $r->id)])->all();

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'receipt' => ['Receipt'], 'loan' => ['Loan'], 'borrower' => ['Borrower'], 'village' => ['Village'], 'amount' => ['Amount', 'money'],
            'principal' => ['Principal', 'money'], 'interest' => ['Interest', 'money'], 'method' => ['Method'], 'cash' => ['Received in'], 'collector' => ['Collected by']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['amount', 'principal', 'interest']),
            'notes' => [__('Principal recovered is never counted as profit. Only the interest column is income.')]];
    }

    private function principalRecovery(array $f): array
    {
        $rows = $this->repaymentRows($f)->groupBy('loans.id', 'loans.loan_number', 'borrowers.full_name', 'borrower_addresses.village', 'loans.principal')
            ->selectRaw('loans.id, loans.loan_number, borrowers.full_name, borrower_addresses.village, loans.principal, SUM(repayments.principal_amount) p, COUNT(*) n')->get()
            ->map(fn ($r) => ['loan' => $r->loan_number, 'borrower' => $r->full_name, 'village' => $r->village, 'principal' => (int) $r->principal, 'recovered' => (int) $r->p, 'receipts' => (int) $r->n, '_url' => route('loans.show', $r->id)])->all();

        return ['columns' => $this->cols(['loan' => ['Loan'], 'borrower' => ['Borrower'], 'village' => ['Village'], 'principal' => ['Original principal', 'money'], 'recovered' => ['Principal recovered (period)', 'money'], 'receipts' => ['Receipts', 'number']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['principal', 'recovered', 'receipts'])];
    }

    private function interestEarning(array $f): array
    {
        $rows = $this->repaymentRows($f)->groupBy('loans.id', 'loans.loan_number', 'borrowers.full_name', 'borrower_addresses.village', 'loans.total_interest')
            ->selectRaw('loans.id, loans.loan_number, borrowers.full_name, borrower_addresses.village, loans.total_interest, SUM(repayments.interest_amount) i')->get()
            ->map(fn ($r) => ['loan' => $r->loan_number, 'borrower' => $r->full_name, 'village' => $r->village, 'contractual' => (int) $r->total_interest, 'earned' => (int) $r->i, '_url' => route('loans.show', $r->id)])->all();
        $ledgerInterest = $this->dash->interestCollected($f['to'], $f['from']);

        return ['columns' => $this->cols(['loan' => ['Loan'], 'borrower' => ['Borrower'], 'village' => ['Village'], 'contractual' => ['Contractual interest', 'money'], 'earned' => ['Interest collected (period)', 'money']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['contractual', 'earned']),
            'summary' => [__('Interest income per ledger (period)') => inr($ledgerInterest)],
            'notes' => [__('Cash basis: interest is income only when actually collected.')]];
    }

    private function installmentQuery(array $f)
    {
        $q = $this->joinBorrower(DB::table('loan_installments')->join('loans', 'loans.id', '=', 'loan_installments.loan_id'))
            ->leftJoin('users', 'users.id', '=', 'loans.assigned_staff_id')
            ->where('loan_installments.is_current', true)->whereIn('loans.status', Loan::RUNNING)
            ->whereNotIn('loan_installments.status', ['paid', 'waived', 'written_off', 'superseded']);

        return $this->loanScope($q, $f)->select(['loan_installments.*', 'loans.loan_number', 'loans.id as lid', 'borrowers.full_name', 'borrowers.mobile', 'borrower_addresses.village', 'users.name as staff'])
            ->selectRaw('(loan_installments.principal_due - loan_installments.principal_paid - loan_installments.principal_waived) rem_p')
            ->selectRaw('(loan_installments.interest_due - loan_installments.interest_paid - loan_installments.interest_waived) rem_i');
    }

    private function installmentRow($r, string $asOf): array
    {
        return ['due' => $r->due_date, 'loan' => $r->loan_number, 'no' => $r->installment_no, 'borrower' => $r->full_name, 'mobile' => $this->mobile($r->mobile), 'village' => $r->village,
            'installment' => (int) $r->total_due, 'paid' => (int) ($r->principal_paid + $r->interest_paid), 'remaining' => (int) ($r->rem_p + $r->rem_i),
            'days' => max(0, (int) CarbonImmutable::parse($r->due_date)->diffInDays(CarbonImmutable::parse($asOf), false)), 'staff' => $r->staff, '_url' => route('loans.show', $r->lid)];
    }

    private function pendingCollection(array $f): array
    {
        $rows = $this->installmentQuery($f)->where('loan_installments.due_date', '<=', $f['as_of'])->orderBy('loan_installments.due_date')->get()
            ->map(fn ($r) => $this->installmentRow($r, $f['as_of']))->all();

        return ['columns' => $this->instCols(), 'rows' => $rows, 'totals' => $this->sumCols($rows, ['installment', 'paid', 'remaining'])];
    }

    private function upcomingCollection(array $f): array
    {
        $from = max($f['from'], now()->toDateString());
        $to = $f['to'] > $from ? $f['to'] : now()->addDays(30)->toDateString();
        $rows = $this->installmentQuery($f)->whereBetween('loan_installments.due_date', [$from, $to])->orderBy('loan_installments.due_date')->get()
            ->map(fn ($r) => $this->installmentRow($r, $from))->all();

        return ['columns' => $this->instCols(false), 'rows' => $rows, 'totals' => $this->sumCols($rows, ['installment', 'paid', 'remaining'])];
    }

    private function instCols(bool $days = true): array
    {
        $c = ['due' => ['Due date', 'date'], 'loan' => ['Loan'], 'no' => ['Inst #', 'number'], 'borrower' => ['Borrower'], 'mobile' => ['Mobile'], 'village' => ['Village'],
            'installment' => ['Installment', 'money'], 'paid' => ['Paid', 'money'], 'remaining' => ['Remaining', 'money']];
        if ($days) {
            $c['days'] = ['Days overdue', 'number'];
        }
        $c['staff'] = ['Staff'];

        return $this->cols($c);
    }

    private function outstandingPrincipal(array $f): array
    {
        $loans = Loan::visibleTo($this->user)->with(['borrower.address', 'staff', 'installments'])->whereIn('status', ($f['status'] ?? null) ? [$f['status']] : Loan::RUNNING)
            ->when($f['staff_id'] ?? null, fn ($q, $v) => $q->where('assigned_staff_id', $v))
            ->when($f['village'] ?? null, fn ($q, $v) => $q->whereHas('borrower.address', fn ($a) => $a->where('village', $v)))
            ->when($f['district'] ?? null, fn ($q, $v) => $q->whereHas('borrower.address', fn ($a) => $a->where('district', $v)))->get();
        $rows = $loans->map(function ($l) {
            $s = $l->summary();

            return ['loan' => $l->loan_number, 'borrower' => $l->borrower->full_name, 'village' => $l->borrower->address?->village, 'disbursed' => $l->disbursed_on?->toDateString(),
                'principal' => (int) $l->principal, 'recovered' => $s['principal_recovered'], 'outstanding' => $s['remaining_principal'], 'interest_due' => $s['remaining_interest'],
                'status' => $l->statusLabel(), 'staff' => $l->staff?->name, '_url' => route('loans.show', $l)];
        })->all();
        $ledger = $this->dash->outstandingPrincipal();

        return ['columns' => $this->cols(['loan' => ['Loan'], 'borrower' => ['Borrower'], 'village' => ['Village'], 'disbursed' => ['Disbursed', 'date'], 'principal' => ['Principal', 'money'],
            'recovered' => ['Recovered', 'money'], 'outstanding' => ['Outstanding principal', 'money'], 'interest_due' => ['Remaining interest (expected)', 'money'], 'status' => ['Status', 'status'], 'staff' => ['Staff']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['principal', 'recovered', 'outstanding', 'interest_due']),
            'summary' => [__('Outstanding principal per ledger') => inr($ledger)]];
    }

    private function overdueAging(array $f): array
    {
        $byLoan = [];
        foreach ($this->installmentQuery($f)->where('loan_installments.due_date', '<', $f['as_of'])->orderBy('loan_installments.due_date')->get() as $r) {
            $days = (int) CarbonImmutable::parse($r->due_date)->diffInDays(CarbonImmutable::parse($f['as_of']));
            $byLoan[$r->loan_id] ??= ['loan' => $r->loan_number, 'borrower' => $r->full_name, 'mobile' => $this->mobile($r->mobile), 'village' => $r->village, 'days' => $days,
                'b1' => 0, 'b2' => 0, 'b3' => 0, 'b4' => 0, 'b5' => 0, 'b6' => 0, 'total' => 0, 'staff' => $r->staff, '_url' => route('loans.show', $r->lid), 'lid' => $r->lid];
            $amt = (int) ($r->rem_p + $r->rem_i);
            $bucket = match (true) {
                $days <= 7 => 'b1', $days <= 15 => 'b2', $days <= 30 => 'b3', $days <= 60 => 'b4', $days <= 90 => 'b5', default => 'b6'
            };
            $byLoan[$r->loan_id][$bucket] += $amt;
            $byLoan[$r->loan_id]['total'] += $amt;
        }
        $rows = array_values($byLoan);
        foreach ($rows as &$row) {
            $loan = Loan::find($row['lid']);
            $row['last_payment'] = $loan->postedRepayments()->max('received_on');
            $fu = $loan->followups()->first();
            $row['next_followup'] = $fu?->next_followup_date?->toDateString();
            $row['promise'] = $fu?->promise_to_pay_date?->toDateString();
            unset($row['lid']);
        }
        usort($rows, fn ($a, $b) => $b['days'] <=> $a['days']);

        return ['columns' => $this->cols(['loan' => ['Loan'], 'borrower' => ['Borrower'], 'mobile' => ['Mobile'], 'village' => ['Village'], 'days' => ['Days overdue', 'number'],
            'b1' => ['1–7 days', 'money'], 'b2' => ['8–15 days', 'money'], 'b3' => ['16–30 days', 'money'], 'b4' => ['31–60 days', 'money'], 'b5' => ['61–90 days', 'money'], 'b6' => ['90+ days', 'money'],
            'total' => ['Total overdue', 'money'], 'last_payment' => ['Last payment', 'date'], 'promise' => ['Promise to pay', 'date'], 'next_followup' => ['Next follow-up', 'date'], 'staff' => ['Staff']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['b1', 'b2', 'b3', 'b4', 'b5', 'b6', 'total'])];
    }

    private function villageWise(array $f): array
    {
        $rows = Loan::visibleTo($this->user)->with('borrower.address')->whereNotIn('status', array_merge(Loan::PRE_DISBURSEMENT, ['cancelled']))->get()
            ->when($f['district'] ?? null, fn ($c, $v) => $c->filter(fn ($l) => $l->borrower->address?->district === $v))
            ->groupBy(fn ($l) => ($l->borrower->address?->village ?? '—').'|'.($l->borrower->address?->district ?? '—'))
            ->map(function ($loans, $key) {
                [$village, $district] = explode('|', $key);
                $sums = $loans->map(fn ($l) => $l->summary());

                return ['village' => $village, 'district' => $district, 'borrowers' => $loans->pluck('borrower_id')->unique()->count(), 'loans' => $loans->count(),
                    'running' => $loans->filter->isRunning()->count(), 'disbursed' => (int) $loans->sum('principal'),
                    'outstanding' => (int) $sums->sum('remaining_principal'), 'overdue' => (int) $sums->sum('overdue_amount'), 'interest' => (int) $sums->sum('interest_recovered')];
            })->sortByDesc('outstanding')->values()->all();

        return ['columns' => $this->cols(['village' => ['Village'], 'district' => ['District'], 'borrowers' => ['Borrowers', 'number'], 'loans' => ['Loans', 'number'], 'running' => ['Running', 'number'],
            'disbursed' => ['Principal disbursed', 'money'], 'outstanding' => ['Outstanding principal', 'money'], 'overdue' => ['Overdue', 'money'], 'interest' => ['Interest collected', 'money']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['borrowers', 'loans', 'running', 'disbursed', 'outstanding', 'overdue', 'interest'])];
    }

    private function staffWise(array $f): array
    {
        $rows = DB::table('repayments')->leftJoin('users', 'users.id', '=', 'repayments.collected_by')->where('repayments.status', 'posted')
            ->whereBetween('received_on', [$f['from'], $f['to']])
            ->when(! $this->user->can('loans.view_all'), fn ($q) => $q->where('repayments.collected_by', $this->user->id))
            ->groupBy('users.id', 'users.name')->selectRaw('users.name, COUNT(*) n, SUM(amount) a, SUM(principal_amount) p, SUM(interest_amount) i')->get()
            ->map(fn ($r) => ['staff' => $r->name ?? '—', 'receipts' => (int) $r->n, 'amount' => (int) $r->a, 'principal' => (int) $r->p, 'interest' => (int) $r->i])->all();
        $holding = CashAccount::where('type', 'staff')->get()->map(fn ($c) => $c->name.': '.inr($c->balance()))->implode(' · ');

        return ['columns' => $this->cols(['staff' => ['Staff'], 'receipts' => ['Receipts', 'number'], 'amount' => ['Collected', 'money'], 'principal' => ['Principal', 'money'], 'interest' => ['Interest', 'money']]),
            'rows' => $rows, 'totals' => $this->sumCols($rows, ['receipts', 'amount', 'principal', 'interest']),
            'summary' => $holding ? [__('Cash currently with staff') => $holding] : []];
    }

    private function expenses(array $f): array
    {
        $rows = Expense::with(['category', 'cashAccount', 'paidBy'])->whereBetween('expense_date', [$f['from'], $f['to']])
            ->when($f['cash_account_id'] ?? null, fn ($q, $v) => $q->where('cash_account_id', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->orderBy('expense_date')->get()
            ->map(fn ($e) => ['date' => $e->expense_date->toDateString(), 'ref' => $e->expense_number, 'category' => $e->category->displayName(), 'description' => $e->description,
                'amount' => (int) $e->amount, 'cash' => $e->cashAccount->name, 'paid_by' => $e->paidBy?->name ?? $e->paid_by_name, 'status' => $e->status])->all();
        $posted = array_filter($rows, fn ($r) => $r['status'] === 'posted');
        $byCat = collect($posted)->groupBy('category')->map(fn ($g) => inr($g->sum('amount')))->all();

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'ref' => ['Ref'], 'category' => ['Category'], 'description' => ['Description'], 'amount' => ['Amount', 'money'],
            'cash' => ['Paid from'], 'paid_by' => ['Paid by'], 'status' => ['Status', 'status']]),
            'rows' => $rows, 'totals' => $this->sumCols($posted, ['amount']), 'summary' => $byCat,
            'notes' => [__('Totals include posted expenses only. Owner/partner withdrawals are not expenses.')]];
    }

    private function profitLoss(array $f): array
    {
        $rows = [];
        $incomeTotal = 0;
        $expenseTotal = 0;
        foreach (ChartOfAccount::whereIn('type', ['income', 'expense'])->where('subtype', '!=', 'group')->orderBy('code')->get() as $a) {
            $v = $this->ledger->balance($a->id, $f['to'], $f['from']);
            if ($v === 0) {
                continue;
            }
            $rows[] = ['section' => $a->type === 'income' ? __('Income') : __('Expense'), 'code' => $a->code, 'account' => $a->displayName(),
                'income' => $a->type === 'income' ? $v : null, 'expense' => $a->type === 'expense' ? $v : null];
            $a->type === 'income' ? $incomeTotal += $v : $expenseTotal += $v;
        }

        return ['columns' => $this->cols(['section' => ['Section'], 'code' => ['Code'], 'account' => ['Account'], 'income' => ['Income', 'money'], 'expense' => ['Expense', 'money']]),
            'rows' => $rows, 'totals' => ['income' => $incomeTotal, 'expense' => $expenseTotal],
            'summary' => [__('Realized net profit (period)') => inr($incomeTotal - $expenseTotal)],
            'notes' => [__('Cash basis. Principal recovered is not income. Expected interest is excluded. Internal transfers are excluded.')]];
    }

    private function balanceSheet(array $f): array
    {
        $p = $this->dash->position($f['as_of']);
        $rows = [];
        foreach (CashAccount::orderBy('id')->get() as $c) {
            $rows[] = ['section' => __('Assets'), 'item' => $c->displayName(), 'amount' => $c->balance($f['as_of'])];
        }
        $rows[] = ['section' => __('Assets'), 'item' => __('Loan principal receivable'), 'amount' => $p['outstanding_principal']];
        if ($p['other_assets']) {
            $rows[] = ['section' => __('Assets'), 'item' => __('Other recognized assets'), 'amount' => $p['other_assets']];
        }
        $rows[] = ['section' => __('Assets'), 'item' => __('TOTAL ASSETS'), 'amount' => $p['available_cash'] + $p['outstanding_principal'] + $p['other_assets'], '_bold' => true];
        $rows[] = ['section' => __('Liabilities'), 'item' => __('Liabilities'), 'amount' => $p['liabilities']];
        foreach (Partner::orderBy('id')->get() as $partner) {
            $rows[] = ['section' => __('Equity'), 'item' => __('Capital').' — '.$partner->name, 'amount' => $this->ledger->balance($partner->capital_account_id, $f['as_of'])];
            $rows[] = ['section' => __('Equity'), 'item' => __('Distributed profit (undrawn)').' — '.$partner->name, 'amount' => $this->ledger->balance($partner->profit_account_id, $f['as_of'])];
        }
        $und = $p['realized_net_profit'] - $p['distributed_profit'];
        $rows[] = ['section' => __('Equity'), 'item' => __('Undistributed realized profit'), 'amount' => $und];
        $rows[] = ['section' => __('Equity'), 'item' => __('TOTAL LIABILITIES + EQUITY'), 'amount' => $p['liabilities'] + $p['net_capital'] + $this->ledger->balanceBySubtype('partner_profit', $f['as_of']) + $und, '_bold' => true];

        return ['columns' => $this->cols(['section' => ['Section'], 'item' => ['Item'], 'amount' => ['Amount', 'money']]), 'rows' => $rows,
            'summary' => [__('Current Book Value') => inr($p['book_value']), __('Remaining expected interest (memo)') => inr($p['remaining_expected_interest']),
                __('Projected Business Value (estimate)') => inr($p['projected_value'])],
            'notes' => [__('Projected value is an ESTIMATE assuming full recovery, before future expenses and losses.')]];
    }

    private function writtenOff(array $f): array
    {
        $rows = LoanWriteOff::with('loan.borrower')->whereBetween('write_off_date', [$f['from'], $f['to']])->get()
            ->map(fn ($w) => ['date' => $w->write_off_date->toDateString(), 'ref' => $w->write_off_number, 'loan' => $w->loan->loan_number, 'borrower' => $w->loan->borrower->full_name,
                'principal' => (int) $w->principal_amount, 'interest' => (int) $w->interest_amount, 'reason' => $w->reason, 'status' => $w->status, '_url' => route('loans.show', $w->loan_id)])->all();
        $posted = array_filter($rows, fn ($r) => $r['status'] === 'posted');

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'ref' => ['Ref'], 'loan' => ['Loan'], 'borrower' => ['Borrower'], 'principal' => ['Principal written off (loss)', 'money'],
            'interest' => ['Expected interest cancelled (memo)', 'money'], 'reason' => ['Reason'], 'status' => ['Status', 'status']]),
            'rows' => $rows, 'totals' => $this->sumCols($posted, ['principal', 'interest'])];
    }

    private function settlements(array $f): array
    {
        $rows = Repayment::with('loan.borrower')->where('payment_type', 'settlement')->whereBetween('received_on', [$f['from'], $f['to']])->get()
            ->map(function ($r) {
                $waiver = (int) LoanAdjustment::where('loan_id', $r->loan_id)->where('type', 'interest_waiver')->where('status', 'posted')
                    ->where('adjustment_date', $r->received_on)->whereJsonContains('details->context', 'settlement')->sum('amount');

                return ['date' => $r->received_on->toDateString(), 'receipt' => $r->receipt_number, 'loan' => $r->loan->loan_number, 'borrower' => $r->loan->borrower->full_name,
                    'amount' => (int) $r->amount, 'principal' => (int) $r->principal_amount, 'interest' => (int) $r->interest_amount, 'waived' => $waiver, 'status' => $r->status, '_url' => route('loans.show', $r->loan_id)];
            })->all();
        $posted = array_filter($rows, fn ($r) => $r['status'] === 'posted');

        return ['columns' => $this->cols(['date' => ['Date', 'date'], 'receipt' => ['Receipt'], 'loan' => ['Loan'], 'borrower' => ['Borrower'], 'amount' => ['Settlement amount', 'money'],
            'principal' => ['Principal', 'money'], 'interest' => ['Interest', 'money'], 'waived' => ['Interest waived', 'money'], 'status' => ['Status', 'status']]),
            'rows' => $rows, 'totals' => $this->sumCols($posted, ['amount', 'principal', 'interest', 'waived'])];
    }

    private function historicalPosition(array $f): array
    {
        $p = $this->dash->position($f['as_of']);
        $labels = [
            'starting_capital' => 'Starting Capital', 'capital_added' => 'Total Capital Added', 'capital_withdrawn' => 'Capital Withdrawn', 'profit_withdrawn' => 'Profit withdrawn',
            'available_cash' => 'Available Cash', 'outstanding_principal' => 'Outstanding Principal', 'remaining_expected_interest' => 'Remaining Expected Interest',
            'total_receivable' => 'Total Outstanding Receivable', 'interest_collected' => 'Total Interest Collected', 'other_income' => 'Other realized income',
            'total_expenses' => 'Total Expenses', 'credit_losses' => 'Credit losses', 'realized_net_profit' => 'Realized Net Profit', 'book_value' => 'Current Book Value',
            'projected_value' => 'Projected Business Value',
        ];
        $rows = collect($labels)->map(fn ($l, $k) => ['item' => __($l), 'item_hi' => __($l, [], 'hi'), 'amount' => $p[$k]])->values()->all();

        return ['columns' => $this->cols(['item' => ['Item'], 'item_hi' => ['हिंदी'], 'amount' => ['Amount', 'money']]), 'rows' => $rows,
            'summary' => [__('As of') => dmy($f['as_of'])],
            'notes' => [__('Position recomputed from ledger entries dated on or before the selected date.'), __('Projected value is an ESTIMATE assuming full recovery, before future expenses and losses.')]];
    }

    private function annual(array $f): array
    {
        $ref = ! empty($f['fy']) ? CarbonImmutable::create((int) $f['fy'], 4, 1) : CarbonImmutable::today();
        [$s, $e] = FinancialYear::bounds($ref);
        $from = $s->toDateString();
        $to = min($e->toDateString(), now()->toDateString());
        $open = $this->dash->position($s->subDay()->toDateString());
        $close = $this->dash->position($to);
        $rows = [
            ['item' => __('Available Cash'), 'opening' => $open['available_cash'], 'closing' => $close['available_cash']],
            ['item' => __('Outstanding Principal'), 'opening' => $open['outstanding_principal'], 'closing' => $close['outstanding_principal']],
            ['item' => __('Current Book Value'), 'opening' => $open['book_value'], 'closing' => $close['book_value']],
            ['item' => __('Loans disbursed in year'), 'opening' => null, 'closing' => (int) LoanDisbursement::where('status', 'posted')->whereBetween('disbursed_on', [$from, $to])->sum('amount')],
            ['item' => __('Collections in year'), 'opening' => null, 'closing' => (int) Repayment::posted()->whereBetween('received_on', [$from, $to])->sum('amount')],
            ['item' => __('Interest collected in year'), 'opening' => null, 'closing' => $this->dash->interestCollected($to, $from)],
            ['item' => __('Other income in year'), 'opening' => null, 'closing' => $this->dash->otherIncome($to, $from)],
            ['item' => __('Expenses in year'), 'opening' => null, 'closing' => $this->dash->expenses($to, $from)],
            ['item' => __('Credit losses in year'), 'opening' => null, 'closing' => $this->dash->creditLosses($to, $from)],
            ['item' => __('Realized net profit in year'), 'opening' => null, 'closing' => $this->dash->realizedNetProfit($to, $from)],
            ['item' => __('Capital added in year'), 'opening' => null, 'closing' => app(CapitalService::class)->capitalAdded($to, $from)],
            ['item' => __('Capital withdrawn in year'), 'opening' => null, 'closing' => app(CapitalService::class)->withdrawn('capital', $to, $from)],
            ['item' => __('Profit withdrawn in year'), 'opening' => null, 'closing' => app(CapitalService::class)->withdrawn('profit', $to, $from)],
        ];

        return ['columns' => $this->cols(['item' => ['Item'], 'opening' => ['Opening (1 April)', 'money'], 'closing' => ['Closing / Year total', 'money']]), 'rows' => $rows,
            'summary' => [__('Financial year') => FinancialYear::label($ref), __('Period') => dmy($from).' → '.dmy($to)]];
    }
}
