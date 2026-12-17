<?php

namespace App\Http\Controllers;

use App\Models\BorrowerAddress;
use App\Models\CollectionFollowup;
use App\Models\Loan;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DashboardService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CollectionController extends Controller
{
    public function __construct(private DashboardService $dashboard) {}

    /** Calendar of due installments: day / week / month / list / village views. */
    public function calendar(Request $request)
    {
        $user = $request->user();
        $view = in_array($request->input('view'), ['day', 'week', 'month', 'list', 'village'], true) ? $request->input('view') : 'month';
        $date = CarbonImmutable::parse($request->input('date', now()->toDateString()));
        [$from, $to] = match ($view) {
            'day' => [$date, $date],
            'week' => [$date->startOfWeek(), $date->endOfWeek()],
            'month' => [$date->startOfMonth()->startOfWeek(), $date->endOfMonth()->endOfWeek()],
            default => [$date->startOfMonth(), $date->endOfMonth()],
        };
        $staffFilter = $user->can('loans.view_all') ? $request->integer('staff_id') : null;

        $installments = $this->dashboard->installmentBase($user, includeSettled: true)
            ->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])
            ->when($staffFilter, fn ($q) => $q->whereHas('loan', fn ($l) => $l->where('assigned_staff_id', $staffFilter)))
            ->when($request->input('village'), fn ($q, $v) => $q->whereHas('loan.borrower.address', fn ($a) => $a->where('village', $v)))
            ->with(['loan.borrower.address', 'loan.staff'])
            ->orderBy('due_date')->get();

        $byDate = $installments->groupBy(fn ($i) => $i->due_date->toDateString());
        $selected = $request->input('day');
        $dayItems = $selected ? ($byDate[$selected] ?? collect()) : collect();

        $legend = ['paid' => 'Paid', 'partial' => 'Partially paid', 'overdue' => 'Overdue', 'today' => 'Due today', 'upcoming' => 'Upcoming', 'written_off' => 'Written off'];

        return view('collections.calendar', [
            'view' => $view, 'date' => $date, 'from' => $from, 'to' => $to,
            'installments' => $installments, 'byDate' => $byDate, 'selected' => $selected, 'dayItems' => $dayItems,
            'byVillage' => $installments->groupBy(fn ($i) => $i->loan->borrower->address?->village ?? '—')->sortKeys(),
            'legend' => $legend,
            'staff' => $user->can('loans.view_all') ? User::role('staff')->orderBy('name')->pluck('name', 'id') : collect(),
            'villages' => BorrowerAddress::query()->distinct()->orderBy('village')->pluck('village'),
            'totals' => [
                'due' => $installments->sum('total_due'),
                'paid' => $installments->sum(fn ($i) => $i->paidTotal()),
                'pending' => $installments->sum(fn ($i) => $i->remaining()),
            ],
        ]);
    }

    /** Printable daily collection sheet for field staff. */
    public function sheet(Request $request)
    {
        $user = $request->user();
        $day = CarbonImmutable::parse($request->input('date', now()->toDateString()))->toDateString();
        $staffId = $user->can('loans.view_all') ? $request->integer('staff_id') : $user->id;
        $withOverdue = $request->boolean('overdue', true);

        $items = $this->dashboard->installmentBase($user)
            ->where(fn ($q) => $withOverdue ? $q->where('due_date', '<=', $day) : $q->where('due_date', $day))
            ->when($staffId, fn ($q) => $q->whereHas('loan', fn ($l) => $l->where('assigned_staff_id', $staffId)))
            ->with(['loan.borrower.address', 'loan.staff'])->orderBy('due_date')->get()
            ->groupBy('loan_id')
            ->map(fn ($rows) => ['loan' => $rows->first()->loan, 'due' => $rows->sum(fn ($i) => $i->remaining()), 'oldest' => $rows->min(fn ($i) => $i->due_date->toDateString()), 'count' => $rows->count()])
            ->sortBy(fn ($r) => ($r['loan']->borrower->address?->village ?? '').$r['loan']->borrower->full_name)->values();

        return view('collections.sheet', [
            'day' => $day, 'items' => $items, 'staffName' => $staffId ? User::find($staffId)?->name : __('All staff'),
            'staff' => $user->can('loans.view_all') ? User::role('staff')->orderBy('name')->pluck('name', 'id') : collect(),
            'withOverdue' => $withOverdue, 'canSeeFullMobile' => true,
        ]);
    }

    public function storeFollowup(Request $request, Loan $loan, AuditLogger $audit)
    {
        $this->authorize('view', $loan);
        $v = $request->validate([
            'contact_type' => ['required', Rule::in(array_keys(CollectionFollowup::CONTACT_TYPES))],
            'outcome' => ['required', Rule::in(array_keys(CollectionFollowup::OUTCOMES))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'promise_to_pay_date' => ['nullable', 'date', 'after_or_equal:today'],
            'promise_amount' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'next_followup_date' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $f = $loan->followups()->create([
            'borrower_id' => $loan->borrower_id, 'user_id' => $request->user()->id, 'followup_date' => now()->toDateString(),
            'contact_type' => $v['contact_type'], 'outcome' => $v['outcome'], 'notes' => $v['notes'] ?? null,
            'promise_to_pay_date' => $v['promise_to_pay_date'] ?? null,
            'promise_amount' => isset($v['promise_amount']) && $v['promise_amount'] !== '' ? Money::toPaise($v['promise_amount']) : null,
            'next_followup_date' => $v['next_followup_date'] ?? null,
        ]);
        $audit->log('followup.created', $f, [], $f->only(['contact_type', 'outcome', 'promise_to_pay_date', 'next_followup_date']), null, 'activity', ['loan_id' => $loan->id, 'borrower_id' => $loan->borrower_id, 'reference' => $loan->loan_number]);

        return back()->with('success', __('Follow-up saved.'));
    }
}
