<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Exceptions\FinancialException;
use App\Models\CashAccount;
use App\Models\Partner;
use App\Models\PartnerContribution;
use App\Models\PartnerWithdrawal;
use App\Support\Sequence;
use Illuminate\Support\Facades\DB;

/**
 * Partner capital movements.
 *
 *  Opening / additional capital:  Dr Cash               Cr Partner Capital
 *  Capital withdrawal:            Dr Partner Capital     Cr Cash
 *  Profit withdrawal:             Dr Partner Profit A/c  Cr Cash
 *  Profit reinvestment:           Dr Partner Profit A/c  Cr Partner Capital   (no cash moves; never double counted)
 */
class CapitalService
{
    public function __construct(private AccountingService $ledger, private AuditLogger $audit) {}

    public function contribute(Partner $partner, string $type, int $amount, CashAccount $cash, string $date, ?string $notes = null, ?string $documentPath = null, ?string $idempotencyKey = null): PartnerContribution
    {
        if (! in_array($type, ['opening', 'additional'], true)) {
            throw new FinancialException('Invalid contribution type.');
        }
        if ($amount <= 0) {
            throw new FinancialException(__('Amount must be greater than zero.'));
        }

        return DB::transaction(function () use ($partner, $type, $amount, $cash, $date, $notes, $documentPath, $idempotencyKey) {
            Partner::whereKey($partner->id)->lockForUpdate()->first();
            if ($type === 'opening' && PartnerContribution::where('partner_id', $partner->id)->where('type', 'opening')->where('status', 'posted')->exists()) {
                throw new FinancialException(__('Opening capital for :name is already recorded. Use "Additional investment" instead so opening capital is never counted twice.', ['name' => $partner->name]));
            }

            $c = PartnerContribution::create([
                'contribution_number' => Sequence::next('CAP', 5, (int) substr($date, 0, 4)),
                'partner_id' => $partner->id, 'type' => $type, 'amount' => $amount,
                'contribution_date' => $date, 'cash_account_id' => $cash->id,
                'document_path' => $documentPath, 'notes' => $notes, 'status' => 'posted', 'created_by' => auth()->id(),
            ]);
            $label = $type === 'opening' ? 'Opening capital' : 'Additional capital';
            $je = $this->ledger->post('capital_contribution', $date, "{$label} — {$partner->name}", [
                ['account' => $cash->account_id, 'debit' => $amount, 'memo' => $cash->name],
                ['account' => $partner->capital_account_id, 'credit' => $amount, 'memo' => $partner->name],
            ], ['source' => $c, 'partner_id' => $partner->id, 'idempotency_key' => $idempotencyKey]);
            $c->update(['journal_entry_id' => $je->id]);
            $this->audit->financial('capital.'.$type, $c, ['amount' => $amount, 'partner' => $partner->name, 'cash_account' => $cash->name],
                ['reference' => $c->contribution_number, 'effective_date' => $date]);

            return $c;
        });
    }

    public function withdraw(Partner $partner, string $type, int $amount, CashAccount $cash, string $date, ?string $notes = null, ?string $documentPath = null, ?string $idempotencyKey = null): PartnerWithdrawal
    {
        if (! in_array($type, ['capital', 'profit'], true)) {
            throw new FinancialException('Invalid withdrawal type.');
        }
        if ($amount <= 0) {
            throw new FinancialException(__('Amount must be greater than zero.'));
        }

        return DB::transaction(function () use ($partner, $type, $amount, $cash, $date, $notes, $documentPath, $idempotencyKey) {
            Partner::whereKey($partner->id)->lockForUpdate()->first();
            $equityAccount = $type === 'capital' ? $partner->capital_account_id : $partner->profit_account_id;
            $available = $this->ledger->balance($equityAccount);
            if ($amount > $available) {
                throw new FinancialException($type === 'capital'
                    ? __(':name\'s capital balance is only :bal.', ['name' => $partner->name, 'bal' => inr($available)])
                    : __(':name\'s distributed (withdrawable) profit is only :bal. Distribute realized profit first.', ['name' => $partner->name, 'bal' => inr($available)]));
            }
            $this->ledger->assertSufficientCash($cash, $amount);

            $w = PartnerWithdrawal::create([
                'withdrawal_number' => Sequence::next('WDL', 5, (int) substr($date, 0, 4)),
                'partner_id' => $partner->id, 'type' => $type, 'amount' => $amount, 'withdrawal_date' => $date,
                'cash_account_id' => $cash->id, 'document_path' => $documentPath, 'notes' => $notes,
                'status' => 'posted', 'created_by' => auth()->id(),
            ]);
            $je = $this->ledger->post($type === 'capital' ? 'capital_withdrawal' : 'profit_withdrawal', $date,
                ($type === 'capital' ? 'Capital withdrawal' : 'Profit withdrawal')." — {$partner->name}", [
                    ['account' => $equityAccount, 'debit' => $amount, 'memo' => $partner->name],
                    ['account' => $cash->account_id, 'credit' => $amount, 'memo' => $cash->name],
                ], ['source' => $w, 'partner_id' => $partner->id, 'idempotency_key' => $idempotencyKey]);
            $w->update(['journal_entry_id' => $je->id]);
            $this->audit->financial('withdrawal.'.$type, $w, ['amount' => $amount, 'partner' => $partner->name],
                ['reference' => $w->withdrawal_number, 'effective_date' => $date]);

            return $w;
        });
    }

    /** Convert a partner's distributed profit into capital. No cash moves. */
    public function reinvest(Partner $partner, int $amount, string $date, ?string $notes = null): PartnerContribution
    {
        return DB::transaction(function () use ($partner, $amount, $date, $notes) {
            Partner::whereKey($partner->id)->lockForUpdate()->first();
            $available = $this->ledger->balance($partner->profit_account_id);
            if ($amount <= 0 || $amount > $available) {
                throw new FinancialException(__(':name\'s distributed profit available to reinvest is :bal.', ['name' => $partner->name, 'bal' => inr($available)]));
            }
            $c = PartnerContribution::create([
                'contribution_number' => Sequence::next('CAP', 5, (int) substr($date, 0, 4)),
                'partner_id' => $partner->id, 'type' => 'reinvestment', 'amount' => $amount,
                'contribution_date' => $date, 'cash_account_id' => null, 'notes' => $notes,
                'status' => 'posted', 'created_by' => auth()->id(),
            ]);
            $je = $this->ledger->post('profit_reinvestment', $date, "Profit reinvested as capital — {$partner->name}", [
                ['account' => $partner->profit_account_id, 'debit' => $amount],
                ['account' => $partner->capital_account_id, 'credit' => $amount],
            ], ['source' => $c, 'partner_id' => $partner->id]);
            $c->update(['journal_entry_id' => $je->id]);
            $this->audit->financial('capital.reinvestment', $c, ['amount' => $amount, 'partner' => $partner->name],
                ['reference' => $c->contribution_number, 'effective_date' => $date]);

            return $c;
        });
    }

    // ------------------------------------------------------------------ figures

    /** Opening capital (posted, not reversed). */
    public function openingCapital(?string $asOf = null): int
    {
        return (int) PartnerContribution::where('type', 'opening')->where('status', 'posted')
            ->when($asOf, fn ($q) => $q->where('contribution_date', '<=', $asOf))->sum('amount');
    }

    /** Opening + additional CASH capital (reinvestments excluded to prevent double counting). */
    public function capitalAdded(?string $asOf = null, ?string $from = null): int
    {
        return (int) PartnerContribution::whereIn('type', ['opening', 'additional'])->where('status', 'posted')
            ->when($asOf, fn ($q) => $q->where('contribution_date', '<=', $asOf))
            ->when($from, fn ($q) => $q->where('contribution_date', '>=', $from))->sum('amount');
    }

    public function reinvested(?string $asOf = null): int
    {
        return (int) PartnerContribution::where('type', 'reinvestment')->where('status', 'posted')
            ->when($asOf, fn ($q) => $q->where('contribution_date', '<=', $asOf))->sum('amount');
    }

    public function withdrawn(string $type, ?string $asOf = null, ?string $from = null): int
    {
        return (int) PartnerWithdrawal::where('type', $type)->where('status', 'posted')
            ->when($asOf, fn ($q) => $q->where('withdrawal_date', '<=', $asOf))
            ->when($from, fn ($q) => $q->where('withdrawal_date', '>=', $from))->sum('amount');
    }

    /** Total net capital (all partner capital accounts) from the ledger. */
    public function netCapital(?string $asOf = null): int
    {
        return $this->ledger->balanceBySubtype('partner_capital', $asOf);
    }

    public function distributedProfit(?string $asOf = null): int
    {
        return $this->ledger->balance(Accounts::PROFIT_APPROPRIATION, $asOf);
    }
}
