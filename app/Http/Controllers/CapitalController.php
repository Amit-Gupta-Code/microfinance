<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateTransactionException;
use App\Models\CashAccount;
use App\Models\Partner;
use App\Models\PartnerContribution;
use App\Models\PartnerWithdrawal;
use App\Models\ProfitDistribution;
use App\Services\CapitalService;
use App\Services\DashboardService;
use App\Services\DocumentVault;
use App\Services\PartnerService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CapitalController extends Controller
{
    public function __construct(private CapitalService $capital, private PartnerService $partners) {}

    public function index(Request $request, DashboardService $dashboard)
    {
        $partners = Partner::orderBy('id')->get();

        return view('capital.index', [
            'position' => $dashboard->position(),
            'partners' => $partners,
            'summaries' => $partners->mapWithKeys(fn ($p) => [$p->id => $this->partners->summary($p)]),
            'ownership' => $this->partners->ownership(),
            'undistributed' => $this->partners->undistributedProfit(),
            'contributions' => PartnerContribution::with(['partner', 'cashAccount', 'creator'])->latest('contribution_date')->latest('id')->limit(50)->get(),
            'withdrawals' => PartnerWithdrawal::with(['partner', 'cashAccount', 'creator'])->latest('withdrawal_date')->latest('id')->limit(50)->get(),
            'distributions' => ProfitDistribution::with('shares.partner')->latest('distribution_date')->latest('id')->limit(20)->get(),
            'accounts' => CashAccount::active()->orderBy('id')->get(),
            'key' => $this->idempotencyKey(),
        ]);
    }

    public function contribute(Request $request, DocumentVault $vault)
    {
        $v = $this->validateEntry($request, ['opening', 'additional']);
        $path = $request->file('document') ? $vault->store($request->file('document'), 'capital')['path'] : null;
        try {
            $c = $this->capital->contribute(Partner::findOrFail($v['partner_id']), $v['type'], Money::toPaise($v['amount']), CashAccount::findOrFail($v['cash_account_id']),
                $v['date'], $v['notes'] ?? null, $path, $v['idempotency_key']);
        } catch (DuplicateTransactionException) {
            return back()->with('success', __('This entry was already recorded.'));
        }

        return back()->with('success', __('Capital entry :n recorded: :a. Available cash and capital both increased.', ['n' => $c->contribution_number, 'a' => inr($c->amount)]));
    }

    public function withdraw(Request $request, DocumentVault $vault)
    {
        $v = $this->validateEntry($request, ['capital', 'profit']);
        $path = $request->file('document') ? $vault->store($request->file('document'), 'capital')['path'] : null;
        try {
            $w = $this->capital->withdraw(Partner::findOrFail($v['partner_id']), $v['type'], Money::toPaise($v['amount']), CashAccount::findOrFail($v['cash_account_id']),
                $v['date'], $v['notes'] ?? null, $path, $v['idempotency_key']);
        } catch (DuplicateTransactionException) {
            return back()->with('success', __('This entry was already recorded.'));
        }

        return back()->with('success', __('Withdrawal :n recorded: :a.', ['n' => $w->withdrawal_number, 'a' => inr($w->amount)]));
    }

    public function reinvest(Request $request)
    {
        $v = $request->validate([
            'partner_id' => ['required', 'exists:partners,id'],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $c = $this->capital->reinvest(Partner::findOrFail($v['partner_id']), Money::toPaise($v['amount']), $v['date'], $v['notes'] ?? null);

        return back()->with('success', __('Reinvestment :n recorded. Moved from profit balance to capital (no new cash).', ['n' => $c->contribution_number]));
    }

    public function distribute(Request $request)
    {
        $v = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'period_from' => ['nullable', 'date'],
            'period_to' => ['nullable', 'date', 'after_or_equal:period_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $d = $this->partners->distribute(Money::toPaise($v['amount']), $v['date'], $v['period_from'] ?? null, $v['period_to'] ?? null, $v['notes'] ?? null);

        return back()->with('success', __('Profit distribution :n recorded: :a allocated to partner profit balances.', ['n' => $d->distribution_number, 'a' => inr($d->total_amount)]));
    }

    private function validateEntry(Request $request, array $types): array
    {
        return $request->validate([
            'partner_id' => ['required', 'exists:partners,id'],
            'type' => ['required', Rule::in($types)],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'cash_account_id' => ['required', Rule::exists('cash_accounts', 'id')->where('is_active', true)],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'document' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
    }
}
