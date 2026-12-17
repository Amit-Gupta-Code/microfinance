<?php

namespace App\Services;

use App\Accounting\Accounts;
use App\Exceptions\DuplicateTransactionException;
use App\Exceptions\FinancialException;
use App\Exceptions\InsufficientBalanceException;
use App\Models\AccountingPeriod;
use App\Models\CashAccount;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Support\Sequence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Immutable double-entry ledger.
 *
 *  - Every entry must balance: Σ debit = Σ credit (integer paise).
 *  - Entries are never edited or deleted; corrections are reversal entries.
 *  - All dashboard / report balances are computed from posted lines here.
 */
class AccountingService
{
    /**
     * @param  array<int, array{account: int|string|ChartOfAccount, debit?: int, credit?: int, memo?: string}>  $lines
     * @param  array{source?: Model, borrower_id?: int, loan_id?: int, partner_id?: int, idempotency_key?: string, reversal_of_id?: int, reversal_reason?: string}  $meta
     */
    public function post(string $type, string|\DateTimeInterface $date, string $description, array $lines, array $meta = []): JournalEntry
    {
        $date = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : date('Y-m-d', strtotime($date));

        if (count($lines) < 2) {
            throw new FinancialException('A journal entry needs at least two lines.');
        }

        $resolved = [];
        $totalDebit = 0;
        $totalCredit = 0;
        foreach ($lines as $i => $line) {
            $debit = (int) ($line['debit'] ?? 0);
            $credit = (int) ($line['credit'] ?? 0);
            if ($debit < 0 || $credit < 0 || ($debit > 0) === ($credit > 0)) {
                throw new FinancialException('Each journal line must be either a positive debit or a positive credit.');
            }
            $account = $this->resolveAccount($line['account']);
            if ($account->isGroup()) {
                throw new FinancialException("Cannot post to group account {$account->code}.");
            }
            if (! $account->is_active) {
                throw new FinancialException("Account {$account->code} is inactive.");
            }
            $resolved[] = ['account_id' => $account->id, 'debit' => $debit, 'credit' => $credit, 'memo' => $line['memo'] ?? null, 'line_no' => $i + 1];
            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        if ($totalDebit !== $totalCredit) {
            throw new FinancialException("Unbalanced entry: debits {$totalDebit} ≠ credits {$totalCredit}.");
        }

        $this->assertPeriodOpen($date);

        $key = $meta['idempotency_key'] ?? null;
        if ($key && ($existing = JournalEntry::where('idempotency_key', $key)->value('id'))) {
            throw new DuplicateTransactionException(existingId: $existing);
        }

        try {
            return DB::transaction(function () use ($type, $date, $description, $resolved, $totalDebit, $meta, $key) {
                $source = $meta['source'] ?? null;
                $entry = JournalEntry::create([
                    'entry_number' => Sequence::next('JE', 6, (int) substr($date, 0, 4)),
                    'entry_date' => $date,
                    'type' => $type,
                    'description' => mb_substr($description, 0, 500),
                    'source_type' => $source ? $source->getMorphClass() : null,
                    'source_id' => $source?->getKey(),
                    'borrower_id' => $meta['borrower_id'] ?? null,
                    'loan_id' => $meta['loan_id'] ?? null,
                    'partner_id' => $meta['partner_id'] ?? null,
                    'idempotency_key' => $key,
                    'total_amount' => $totalDebit,
                    'status' => 'posted',
                    'reversal_of_id' => $meta['reversal_of_id'] ?? null,
                    'reversal_reason' => $meta['reversal_reason'] ?? null,
                    'created_by' => auth()->id(),
                    'posted_at' => now(),
                ]);
                foreach ($resolved as $line) {
                    JournalLine::create($line + ['journal_entry_id' => $entry->id, 'created_at' => now()]);
                }

                return $entry->load('lines');
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($key && str_contains($e->getMessage(), 'idempotency_key')) {
                throw new DuplicateTransactionException;
            }
            throw $e;
        }
    }

    /** Post the mirror image of an entry (debits ↔ credits). Domain side-effects are handled by TransactionReversalService. */
    public function reverse(JournalEntry $entry, string $reason, ?string $date = null): JournalEntry
    {
        if (trim($reason) === '') {
            throw new FinancialException('A reason is required to reverse a transaction.');
        }

        return DB::transaction(function () use ($entry, $reason, $date) {
            $entry = JournalEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($entry->status === 'reversed' || $entry->reversed_by_id) {
                throw new FinancialException('This transaction has already been reversed.');
            }
            if ($entry->isReversal()) {
                throw new FinancialException('A reversal entry cannot itself be reversed. Record a fresh transaction instead.');
            }
            $lines = $entry->lines->map(fn (JournalLine $l) => [
                'account' => $l->account_id,
                'debit' => (int) $l->credit,
                'credit' => (int) $l->debit,
                'memo' => 'Reversal: '.($l->memo ?? ''),
            ])->all();

            $reversal = $this->post('reversal', $date ?? now()->toDateString(),
                "Reversal of {$entry->entry_number}: {$reason}", $lines, [
                    'borrower_id' => $entry->borrower_id,
                    'loan_id' => $entry->loan_id,
                    'partner_id' => $entry->partner_id,
                    'reversal_of_id' => $entry->id,
                    'reversal_reason' => $reason,
                    'source' => $entry->source,
                ]);

            $entry->update(['status' => 'reversed', 'reversed_by_id' => $reversal->id]);

            return $reversal;
        });
    }

    public function assertPeriodOpen(string $date): void
    {
        if (AccountingPeriod::isDateLocked($date)) {
            throw new FinancialException(__('The accounting period containing :date is locked. Choose a date in an open period.', ['date' => dmy($date)]));
        }
    }

    public function resolveAccount(int|string|ChartOfAccount $account): ChartOfAccount
    {
        if ($account instanceof ChartOfAccount) {
            return $account;
        }
        if (is_int($account)) {
            return ChartOfAccount::findOrFail($account);
        }

        return ChartOfAccount::where('code', $account)->firstOrFail();
    }

    // ------------------------------------------------------------------ balances

    /**
     * Balance in the account's NORMAL direction (positive = normal).
     * $asOf inclusive; $from inclusive (for period movements).
     */
    public function balance(int|string|array $accounts, ?string $asOf = null, ?string $from = null): int
    {
        $ids = $this->ids($accounts);
        if (! $ids) {
            return 0;
        }
        $normals = ChartOfAccount::whereIn('id', $ids)->pluck('normal_balance', 'id');
        $rows = $this->lineQuery($ids, $asOf, $from)
            ->selectRaw('journal_lines.account_id, COALESCE(SUM(journal_lines.debit),0) d, COALESCE(SUM(journal_lines.credit),0) c')
            ->groupBy('journal_lines.account_id')->get();

        $total = 0;
        foreach ($rows as $r) {
            $net = (int) $r->d - (int) $r->c;
            $total += $normals[$r->account_id] === 'debit' ? $net : -$net;
        }

        return $total;
    }

    /** Sum of balances of all accounts with a given subtype. */
    public function balanceBySubtype(string|array $subtypes, ?string $asOf = null, ?string $from = null): int
    {
        $ids = ChartOfAccount::whereIn('subtype', (array) $subtypes)->pluck('id')->all();

        return $this->balance($ids, $asOf, $from);
    }

    public function balanceByType(string $type, ?string $asOf = null, ?string $from = null): int
    {
        $ids = ChartOfAccount::where('type', $type)->where('subtype', '!=', 'group')->pluck('id')->all();

        return $this->balance($ids, $asOf, $from);
    }

    /** @return array{debit:int, credit:int} raw totals in a period */
    public function movement(int|string|array $accounts, ?string $from, ?string $to, ?array $entryTypes = null): array
    {
        $q = $this->lineQuery($this->ids($accounts), $to, $from);
        if ($entryTypes) {
            $q->whereIn('journal_entries.type', $entryTypes);
        }
        $r = $q->selectRaw('COALESCE(SUM(journal_lines.debit),0) d, COALESCE(SUM(journal_lines.credit),0) c')->first();

        return ['debit' => (int) $r->d, 'credit' => (int) $r->c];
    }

    public function cashBalance(CashAccount|int $cash, ?string $asOf = null): int
    {
        $accountId = $cash instanceof CashAccount ? $cash->account_id : CashAccount::findOrFail($cash)->account_id;

        return $this->balance($accountId, $asOf);
    }

    /** Lock the cash ledger account row and make sure enough recorded money is available. */
    public function assertSufficientCash(CashAccount $cash, int $amount): void
    {
        ChartOfAccount::whereKey($cash->account_id)->lockForUpdate()->first();
        $balance = $this->balance($cash->account_id);
        if ($balance < $amount) {
            throw new InsufficientBalanceException(__('Insufficient balance in :account. Available: :available, required: :required.', [
                'account' => $cash->name, 'available' => inr($balance), 'required' => inr($amount),
            ]));
        }
    }

    /** Trial balance as of a date: every non-group account with raw debit/credit totals. */
    public function trialBalance(?string $asOf = null): array
    {
        $rows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($asOf, fn ($q) => $q->where('journal_entries.entry_date', '<=', $asOf))
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) d, SUM(journal_lines.credit) c')
            ->groupBy('journal_lines.account_id')->get()->keyBy('account_id');

        $out = [];
        $td = 0;
        $tc = 0;
        foreach (ChartOfAccount::where('subtype', '!=', 'group')->orderBy('code')->get() as $acc) {
            $r = $rows[$acc->id] ?? null;
            $net = $r ? (int) $r->d - (int) $r->c : 0;
            if ($net === 0 && ! $r) {
                continue;
            }
            $debit = $net > 0 ? $net : 0;
            $credit = $net < 0 ? -$net : 0;
            $td += $debit;
            $tc += $credit;
            $out[] = ['code' => $acc->code, 'name' => $acc->displayName(), 'type' => $acc->type, 'debit' => $debit, 'credit' => $credit,
                'total_debit' => $r ? (int) $r->d : 0, 'total_credit' => $r ? (int) $r->c : 0];
        }

        return ['rows' => $out, 'total_debit' => $td, 'total_credit' => $tc, 'balanced' => $td === $tc];
    }

    /** Integrity check used by tests and the reconciliation screen. */
    public function integrityReport(): array
    {
        $unbalanced = DB::table('journal_lines')
            ->selectRaw('journal_entry_id, SUM(debit) d, SUM(credit) c')
            ->groupBy('journal_entry_id')->havingRaw('SUM(debit) <> SUM(credit)')->count();
        $tb = $this->trialBalance();

        return ['unbalanced_entries' => $unbalanced, 'trial_balance_balanced' => $tb['balanced'],
            'total_debit' => $tb['total_debit'], 'total_credit' => $tb['total_credit']];
    }

    // ------------------------------------------------------------------ chart maintenance

    /** Idempotently create the system chart of accounts. */
    public function ensureChart(): void
    {
        foreach (Accounts::SYSTEM as $code => [$name, $nameHi, $type, $subtype, $normal, $parent]) {
            ChartOfAccount::firstOrCreate(['code' => $code], [
                'name' => $name, 'name_hi' => $nameHi, 'type' => $type, 'subtype' => $subtype,
                'normal_balance' => $normal, 'is_system' => true,
                'parent_id' => $parent ? ChartOfAccount::where('code', $parent)->value('id') : null,
            ]);
        }
        Accounts::flush();
    }

    /** Create a sub-account under a group, with the next free code (e.g. 1101, 1102 …). */
    public function createSubAccount(string $parentCode, string $name, ?string $nameHi, string $subtype): ChartOfAccount
    {
        $parent = ChartOfAccount::where('code', $parentCode)->firstOrFail();
        $max = ChartOfAccount::where('parent_id', $parent->id)->max('code');
        $code = $max ? (string) ((int) $max + 1) : (string) ((int) $parentCode + 1);

        return ChartOfAccount::create([
            'code' => $code, 'name' => $name, 'name_hi' => $nameHi, 'type' => $parent->type,
            'subtype' => $subtype, 'normal_balance' => $parent->normal_balance, 'parent_id' => $parent->id, 'is_system' => false,
        ]);
    }

    // ------------------------------------------------------------------ internals

    private function ids(int|string|array $accounts): array
    {
        // ints are account ids; strings are chart codes (e.g. "1200")
        return collect((array) $accounts)->map(fn ($a) => is_int($a) ? $a : Accounts::id((string) $a))->all();
    }

    private function lineQuery(array $ids, ?string $asOf, ?string $from)
    {
        return DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $ids)
            ->when($asOf, fn ($q) => $q->where('journal_entries.entry_date', '<=', $asOf))
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from));
    }
}
