<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Exceptions\FinancialException;
use App\Models\Partner;
use App\Models\ProfitDistribution;
use App\Support\Sequence;
use Illuminate\Support\Facades\DB;

/**
 * Partners, profit-sharing ratios and profit distribution.
 *
 * Profit distribution (allocation) only ever distributes REALIZED net profit
 * (collected interest + other realized income − expenses − credit losses) that has not
 * already been distributed. Expected / uncollected interest is never distributable.
 *
 *   Dr Profit Distributed to Partners (3900)   Cr Partner Profit A/c (each partner)
 */
class PartnerService
{
    public function __construct(private AccountingService $ledger, private AuditLogger $audit) {}

    public function create(array $data): Partner
    {
        return DB::transaction(function () use ($data) {
            $capital = $this->ledger->createSubAccount(Accounts::CAPITAL_GROUP, 'Capital — '.$data['name'], 'पूंजी — '.$data['name'], 'partner_capital');
            $profit = $this->ledger->createSubAccount(Accounts::PROFIT_GROUP, 'Profit A/c — '.$data['name'], 'लाभ खाता — '.$data['name'], 'partner_profit');
            $partner = Partner::create([
                'partner_code' => Sequence::next('PTR', 3, withYear: false),
                'user_id' => $data['user_id'] ?? null,
                'name' => $data['name'],
                'mobile' => $data['mobile'] ?? null,
                'email' => $data['email'] ?? null,
                'type' => $data['type'] ?? 'partner',
                'profit_share_percent' => $data['profit_share_percent'] ?? 0,
                'joined_on' => $data['joined_on'] ?? now()->toDateString(),
                'notes' => $data['notes'] ?? null,
                'capital_account_id' => $capital->id,
                'profit_account_id' => $profit->id,
            ]);
            $this->audit->log('partner.created', $partner, [], $partner->only(['name', 'type', 'profit_share_percent']));

            return $partner;
        });
    }

    /** Profit-sharing ratios are configurable and independent of capital contribution. */
    public function updateShares(array $percentByPartnerId, ?string $reason = null): void
    {
        $total = '0';
        foreach ($percentByPartnerId as $pct) {
            if (bccomp((string) $pct, '0', 4) < 0) {
                throw new FinancialException(__('Profit share cannot be negative.'));
            }
            $total = bcadd($total, (string) $pct, 4);
        }
        if (bccomp($total, '100', 4) !== 0) {
            throw new FinancialException(__('Profit-sharing ratios must total exactly 100%. Current total: :t%', ['t' => $total]));
        }
        DB::transaction(function () use ($percentByPartnerId, $reason) {
            foreach ($percentByPartnerId as $id => $pct) {
                $p = Partner::findOrFail($id);
                $old = $p->profit_share_percent;
                $p->update(['profit_share_percent' => $pct]);
                if ((string) $old !== (string) $p->profit_share_percent) {
                    $this->audit->log('partner.profit_share_changed', $p, ['profit_share_percent' => $old], ['profit_share_percent' => $pct], $reason);
                }
            }
        });
    }

    public function undistributedProfit(?string $asOf = null): int
    {
        return app(DashboardService::class)->realizedNetProfit($asOf) - $this->ledger->balance(Accounts::PROFIT_APPROPRIATION, $asOf);
    }

    /** Distribute realized profit among active partners according to their profit-sharing ratio. */
    public function distribute(int $amount, string $date, ?string $from = null, ?string $to = null, ?string $notes = null): ProfitDistribution
    {
        return DB::transaction(function () use ($amount, $date, $from, $to, $notes) {
            DB::table('chart_of_accounts')->where('code', Accounts::PROFIT_APPROPRIATION)->lockForUpdate()->first();
            $available = $this->undistributedProfit($date);
            if ($amount <= 0) {
                throw new FinancialException(__('Amount must be greater than zero.'));
            }
            if ($amount > $available) {
                throw new FinancialException(__('Only :amt of realized profit is available to distribute as of :date. Expected (uncollected) interest can never be distributed.', ['amt' => inr(max(0, $available)), 'date' => dmy($date)]));
            }
            $partners = Partner::where('is_active', true)->where('profit_share_percent', '>', 0)->orderBy('id')->get();
            $total = $partners->reduce(fn ($c, $p) => bcadd($c, (string) $p->profit_share_percent, 4), '0');
            if ($partners->isEmpty() || bccomp($total, '100', 4) !== 0) {
                throw new FinancialException(__('Profit-sharing ratios of active partners must total 100% before distributing.'));
            }

            $dist = ProfitDistribution::create([
                'distribution_number' => Sequence::next('PDS', 5, (int) substr($date, 0, 4)),
                'distribution_date' => $date, 'period_from' => $from, 'period_to' => $to,
                'total_amount' => $amount, 'notes' => $notes, 'status' => 'posted', 'created_by' => auth()->id(),
            ]);

            $lines = [['account' => Accounts::PROFIT_APPROPRIATION, 'debit' => $amount]];
            $allocated = 0;
            foreach ($partners->values() as $i => $p) {
                $share = $i === $partners->count() - 1
                    ? $amount - $allocated
                    : (int) bcdiv(bcmul((string) $amount, (string) $p->profit_share_percent, 4), '100', 0);
                $allocated += $share;
                if ($share > 0) {
                    $dist->shares()->create(['partner_id' => $p->id, 'share_percent' => $p->profit_share_percent, 'amount' => $share]);
                    $lines[] = ['account' => $p->profit_account_id, 'credit' => $share, 'memo' => $p->name.' '.$p->profit_share_percent.'%'];
                }
            }
            $je = $this->ledger->post('profit_distribution', $date, 'Distribution of realized profit '.$dist->distribution_number, $lines, ['source' => $dist]);
            $dist->update(['journal_entry_id' => $je->id]);
            $this->audit->financial('profit.distributed', $dist, ['amount' => $amount], ['reference' => $dist->distribution_number, 'effective_date' => $date]);

            return $dist;
        });
    }

    /** Separate figures per partner, all from the ledger / posted records. */
    public function summary(Partner $p, ?string $asOf = null): array
    {
        $sum = fn ($rel, $type, $dateCol) => (int) $p->{$rel}()->where('type', $type)->where('status', 'posted')
            ->when($asOf, fn ($q) => $q->where($dateCol, '<=', $asOf))->sum('amount');

        $original = $sum('contributions', 'opening', 'contribution_date');
        $additional = $sum('contributions', 'additional', 'contribution_date');
        $reinvested = $sum('contributions', 'reinvestment', 'contribution_date');
        $capitalReturned = $sum('withdrawals', 'capital', 'withdrawal_date');
        $profitWithdrawn = $sum('withdrawals', 'profit', 'withdrawal_date');
        $profitAllocated = (int) $p->shares()->whereHas('distribution', fn ($q) => $q->where('status', 'posted')
            ->when($asOf, fn ($w) => $w->where('distribution_date', '<=', $asOf)))->sum('amount');

        $capitalBalance = $this->ledger->balance($p->capital_account_id, $asOf);
        $profitBalance = $this->ledger->balance($p->profit_account_id, $asOf);
        $undistributedShare = (int) bcdiv(bcmul((string) max(0, $this->undistributedProfit($asOf)), (string) $p->profit_share_percent, 4), '100', 0);

        return [
            'original_investment' => $original,
            'additional_contribution' => $additional,
            'reinvested' => $reinvested,
            'capital_returned' => $capitalReturned,
            'profit_allocated' => $profitAllocated,
            'profit_withdrawn' => $profitWithdrawn,
            'capital_balance' => $capitalBalance,
            'profit_balance' => $profitBalance,
            'undistributed_share' => $undistributedShare,
            'remaining_balance' => $capitalBalance + $profitBalance,
        ];
    }

    /** Ownership % = partner net capital / total net capital. */
    public function ownership(?string $asOf = null): array
    {
        $partners = Partner::orderBy('id')->get();
        $balances = $partners->mapWithKeys(fn ($p) => [$p->id => $this->ledger->balance($p->capital_account_id, $asOf)]);
        $total = $balances->sum();

        return $partners->mapWithKeys(fn ($p) => [$p->id => $total > 0 ? bcdiv(bcmul((string) $balances[$p->id], '100', 4), (string) $total, 2) : '0.00'])->all();
    }
}
