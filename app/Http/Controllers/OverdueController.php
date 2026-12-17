<?php

namespace App\Http\Controllers;

use App\Models\BorrowerAddress;
use App\Models\Loan;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Http\Request;

class OverdueController extends Controller
{
    public function index(Request $request, DashboardService $dashboard)
    {
        $user = $request->user();
        $bucket = $request->input('bucket');
        $rows = Loan::visibleTo($user)->whereIn('status', Loan::RUNNING)
            ->whereHas('installments', fn ($q) => $q->where('due_date', '<', now()->toDateString())->whereNotIn('status', ['paid', 'waived', 'written_off', 'superseded']))
            ->when($request->integer('staff_id') && $user->can('loans.view_all'), fn ($q) => $q->where('assigned_staff_id', $request->integer('staff_id')))
            ->when($request->input('village'), fn ($q, $v) => $q->whereHas('borrower.address', fn ($a) => $a->where('village', $v)))
            ->with(['borrower.address', 'staff', 'installments', 'followups' => fn ($q) => $q->latest('id')])
            ->get()
            ->map(fn ($l) => ['loan' => $l, 's' => $l->summary(), 'last' => $l->followups->first()])
            ->filter(fn ($r) => $r['s']['overdue_amount'] > 0)
            ->filter(function ($r) use ($bucket) {
                if (! $bucket) {
                    return true;
                }
                [$min, $max] = ['1-7' => [1, 7], '8-15' => [8, 15], '16-30' => [16, 30], '31-60' => [31, 60], '61-90' => [61, 90], '90+' => [91, PHP_INT_MAX]][$bucket] ?? [0, PHP_INT_MAX];

                return $r['s']['overdue_days'] >= $min && $r['s']['overdue_days'] <= $max;
            })
            ->sortByDesc(fn ($r) => $r['s']['overdue_days'])->values();

        return view('overdue.index', [
            'rows' => $rows, 'aging' => $dashboard->aging(null, $user), 'bucket' => $bucket,
            'total' => $rows->sum(fn ($r) => $r['s']['overdue_amount']),
            'followups' => $dashboard->followupsDue($user),
            'staff' => $user->can('loans.view_all') ? User::role('staff')->orderBy('name')->pluck('name', 'id') : collect(),
            'villages' => BorrowerAddress::query()->distinct()->orderBy('village')->pluck('village'),
        ]);
    }
}
