<?php

namespace App\Http\Controllers;

use App\Exports\ReportExport;
use App\Models\Borrower;
use App\Models\BorrowerAddress;
use App\Models\CashAccount;
use App\Models\ChartOfAccount;
use App\Models\Loan;
use App\Models\Partner;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FinancialReportService;
use App\Services\PdfService;
use App\Support\ReportFormat;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    /** Which reports belong under which heading on the index page. */
    public const GROUPS = [
        'Daily & cash' => ['daily_summary', 'cashbook', 'general_ledger', 'trial_balance'],
        'Capital & partners' => ['capital_statement', 'partner_investment', 'partner_profit'],
        'Borrowers & loans' => ['borrower_statement', 'loan_statement', 'disbursements', 'repayments', 'principal_recovery', 'interest_earning'],
        'Collections' => ['pending_collection', 'upcoming_collection', 'outstanding_principal', 'overdue_aging', 'village_wise', 'staff_wise'],
        'Financial statements' => ['expenses', 'profit_loss', 'balance_sheet', 'written_off', 'settlements', 'historical_position', 'annual'],
    ];

    private const FILTER_KEYS = ['preset', 'from', 'to', 'as_of', 'date', 'fy', 'cash_account_id', 'account_id', 'partner_id', 'borrower_id', 'loan_id', 'staff_id', 'village', 'district', 'status'];

    public function __construct(private FinancialReportService $reports) {}

    public function index()
    {
        return view('reports.index', ['groups' => self::GROUPS, 'reports' => FinancialReportService::REPORTS]);
    }

    public function show(Request $request, string $report)
    {
        abort_unless(isset(FinancialReportService::REPORTS[$report]), 404);
        $result = $this->reports->run($report, $this->filters($request), $request->user());
        $rows = collect($result['rows']);

        if ($term = trim((string) $request->input('search'))) {
            $rows = $rows->filter(fn ($r) => collect($r)->except(['_url', '_bold'])->contains(fn ($v) => is_scalar($v) && mb_stripos((string) $v, $term) !== false));
        }
        if (($sort = $request->input('sort')) && isset($result['columns'][$sort])) {
            $rows = $request->input('dir') === 'desc' ? $rows->sortByDesc($sort, SORT_NATURAL) : $rows->sortBy($sort, SORT_NATURAL);
        }
        $perPage = 50;
        $page = max(1, $request->integer('page', 1));
        $paginator = new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('reports.show', [
            'report' => $result, 'key' => $report, 'rows' => $paginator,
            'needs' => FinancialReportService::REPORTS[$report][2],
            'options' => $this->options(FinancialReportService::REPORTS[$report][2]),
        ]);
    }

    public function export(Request $request, string $report, string $format, PdfService $pdf, AuditLogger $audit)
    {
        abort_unless(isset(FinancialReportService::REPORTS[$report]) && in_array($format, ['csv', 'xlsx', 'pdf', 'print'], true), 404);
        $result = $this->reports->run($report, $this->filters($request), $request->user());
        $name = $report.'_'.now()->format('Ymd_His');
        $audit->log('report.exported', null, [], ['report' => $report, 'format' => $format, 'filters' => $result['filters']], null, 'security');

        return match ($format) {
            'csv' => response()->streamDownload(function () use ($result) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Hindi correctly
                fputcsv($out, [$result['title'].' / '.$result['title_hi']]);
                fputcsv($out, array_map(fn ($c) => __($c['label']).($c['type'] === 'money' ? ' (₹)' : ''), array_values($result['columns'])));
                foreach (ReportFormat::table($result, true) as $line) {
                    fputcsv($out, $line);
                }
                fclose($out);
            }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']),
            'xlsx' => Excel::download(new ReportExport($result), $name.'.xlsx'),
            'pdf' => $pdf->download($pdf->render(view('reports.document', ['report' => $result])->render(), null, count($result['columns']) > 6 ? 'L' : 'P', $result['title']), $name.'.pdf'),
            'print' => view('reports.print', ['report' => $result]),
        };
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $f = array_filter($request->only(self::FILTER_KEYS), fn ($v) => $v !== null && $v !== '');
        foreach (['from', 'to', 'as_of', 'date'] as $d) {
            if (isset($f[$d])) {
                $request->validate([$d => ['date']]);
            }
        }

        return $f;
    }

    /** Select options for the filters a report needs. */
    private function options(array $needs): array
    {
        $o = [];
        if (in_array('cash_account', $needs, true)) {
            $o['cash_account_id'] = CashAccount::orderBy('id')->get()->mapWithKeys(fn ($c) => [$c->id => $c->displayName()]);
        }
        if (in_array('account', $needs, true)) {
            $o['account_id'] = ChartOfAccount::where('subtype', '!=', 'group')->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->code.' '.$a->displayName()]);
        }
        if (in_array('partner', $needs, true)) {
            $o['partner_id'] = Partner::orderBy('id')->pluck('name', 'id');
        }
        if (in_array('borrower', $needs, true)) {
            $o['borrower_id'] = Borrower::visibleTo(auth()->user())->orderBy('full_name')->get()->mapWithKeys(fn ($b) => [$b->id => $b->full_name.' ('.$b->borrower_code.')']);
        }
        if (in_array('loan', $needs, true)) {
            $o['loan_id'] = Loan::visibleTo(auth()->user())->with('borrower')->latest('id')->get()->mapWithKeys(fn ($l) => [$l->id => $l->loan_number.' — '.$l->borrower->full_name]);
        }
        if (in_array('staff', $needs, true)) {
            $o['staff_id'] = User::role('staff')->orderBy('name')->pluck('name', 'id');
        }
        if (in_array('village', $needs, true)) {
            $o['village'] = BorrowerAddress::query()->distinct()->orderBy('village')->pluck('village', 'village');
        }
        if (in_array('district', $needs, true)) {
            $o['district'] = BorrowerAddress::query()->distinct()->orderBy('district')->pluck('district', 'district');
        }
        if (in_array('status', $needs, true)) {
            $o['status'] = collect(Loan::STATUSES)->map(fn ($l) => __($l))->merge(['posted' => __('Posted'), 'pending' => __('Pending')]);
        }
        if (in_array('fy', $needs, true)) {
            $y = (int) now()->format('Y') - (now()->month < 4 ? 1 : 0);
            $o['fy'] = collect(range($y, $y - 5))->mapWithKeys(fn ($s) => [$s => $s.'-'.substr((string) ($s + 1), -2)]);
        }

        return $o;
    }
}
