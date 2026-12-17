<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LoanDisbursement;
use App\Models\Repayment;
use App\Services\DashboardService;
use App\Support\FinancialYear;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $dash)
    {
        $user = $request->user();
        $preset = $request->input('preset', 'this_month');
        [$from, $to] = FinancialYear::range($preset, $request->input('from'), $request->input('to'));
        $from = $from->toDateString();
        $to = $to->toDateString();
        $asOf = $request->date('as_of')?->toDateString() ?? now()->toDateString();
        $financials = $user->can('dashboard.financials');
        $scopeUser = $user->can('loans.view_all') ? null : $user;

        $data = [
            'preset' => $preset, 'from' => $from, 'to' => $to, 'asOf' => $asOf,
            'financials' => $financials,
            'collections' => $dash->collections($asOf, $scopeUser),
            'customers' => $dash->customers($scopeUser),
            'upcoming' => $dash->upcoming($scopeUser),
            'overdue' => $dash->overdueBorrowers($scopeUser),
            'followups' => $dash->followupsDue($scopeUser),
        ];

        if ($financials) {
            $data['position'] = $dash->position($asOf);
            $data['period'] = [
                'interest' => $dash->interestCollected($to, $from),
                'expenses' => $dash->expenses($to, $from),
                'profit' => $dash->realizedNetProfit($to, $from),
                'collected' => (int) Repayment::posted()->whereBetween('received_on', [$from, $to])->sum('amount'),
                'disbursed' => (int) LoanDisbursement::where('status', 'posted')->whereBetween('disbursed_on', [$from, $to])->sum('amount'),
            ];
            $data['charts'] = $dash->charts($scopeUser);
            $data['transactions'] = $dash->recentTransactions(8);
            $data['activity'] = $user->can('audit.view') ? AuditLog::with('user')->latest('id')->limit(8)->get() : collect();
        }

        return view('dashboard.index', $data);
    }
}
