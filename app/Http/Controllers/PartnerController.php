<?php

namespace App\Http\Controllers;

use App\Models\JournalLine;
use App\Models\Partner;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PartnerService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PartnerController extends Controller
{
    public function __construct(private PartnerService $partners) {}

    public function index()
    {
        $partners = Partner::with('user')->orderBy('id')->get();

        return view('partners.index', [
            'partners' => $partners,
            'summaries' => $partners->mapWithKeys(fn ($p) => [$p->id => $this->partners->summary($p)]),
            'ownership' => $this->partners->ownership(),
            'undistributed' => $this->partners->undistributedProfit(),
        ]);
    }

    public function create()
    {
        return view('partners.create', ['users' => User::role(['owner', 'partner'])->whereDoesntHave('partner')->orderBy('name')->pluck('name', 'id')]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'type' => ['required', Rule::in(['owner', 'partner'])],
            'user_id' => ['nullable', 'exists:users,id', 'unique:partners,user_id'],
            'joined_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $v['profit_share_percent'] = 0;
        $p = $this->partners->create($v);

        return redirect()->route('partners.index')->with('success', __('Partner :n added. Set profit-sharing ratios so they total 100%, then record the opening capital.', ['n' => $p->name]));
    }

    public function updateShares(Request $request)
    {
        $v = $request->validate([
            'shares' => ['required', 'array'],
            'shares.*' => ['required', 'numeric', 'min:0', 'max:100'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $this->partners->updateShares(array_map('strval', $v['shares']), $v['reason'] ?? null);

        return back()->with('success', __('Profit-sharing ratios updated.'));
    }

    public function show(Request $request, Partner $partner)
    {
        $user = $request->user();
        abort_unless($user->can('partners.manage') || $user->can('partners.view'), 403);
        $lines = JournalLine::with('entry')
            ->whereIn('account_id', [$partner->capital_account_id, $partner->profit_account_id])
            ->orderBy('id')->get();
        $running = 0;
        $statement = $lines->map(function ($l) use (&$running, $partner) {
            $delta = (int) $l->credit - (int) $l->debit;
            $running += $delta;

            return ['line' => $l, 'account' => $l->account_id === $partner->capital_account_id ? __('Capital') : __('Profit'), 'delta' => $delta, 'balance' => $running];
        })->reverse()->values();

        return view('partners.show', [
            'partner' => $partner->load(['user', 'contributions.cashAccount', 'withdrawals.cashAccount', 'shares.distribution']),
            's' => $this->partners->summary($partner),
            'ownership' => $this->partners->ownership()[$partner->id] ?? '0.00',
            'statement' => $statement,
        ]);
    }

    public function update(Request $request, Partner $partner, AuditLogger $audit)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $partner->update(array_merge($v, ['is_active' => $request->boolean('is_active')]));
        $audit->changes('partner.updated', $partner);

        return back()->with('success', __('Partner updated.'));
    }
}
