<?php

namespace App\Models;

use App\Exceptions\FinancialException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Immutable once posted. Only `status` and `reversed_by_id` may change (when reversed).
 * Deletion is blocked here and by a database trigger.
 */
class JournalEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'posted_at' => 'datetime'];
    }

    public const TYPES = [
        'capital_contribution' => 'Capital contribution',
        'capital_withdrawal' => 'Capital withdrawal',
        'profit_distribution' => 'Profit distribution',
        'profit_withdrawal' => 'Profit withdrawal',
        'profit_reinvestment' => 'Profit reinvestment',
        'loan_disbursement' => 'Loan disbursement',
        'repayment' => 'Loan repayment',
        'principal_waiver' => 'Principal waiver',
        'write_off' => 'Loan write-off',
        'expense' => 'Business expense',
        'cash_transfer' => 'Internal cash transfer',
        'cash_adjustment' => 'Cash reconciliation adjustment',
        'reversal' => 'Reversal',
    ];

    protected static function booted(): void
    {
        static::updating(function (JournalEntry $e) {
            $allowed = ['status', 'reversed_by_id', 'updated_at'];
            if (array_diff(array_keys($e->getDirty()), $allowed)) {
                throw new FinancialException('Posted journal entries are immutable. Use a reversal entry.');
            }
        });
        static::deleting(function () {
            throw new FinancialException('Journal entries cannot be deleted. Use a reversal entry.');
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_no');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_of_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversed_by_id');
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function isReversed(): bool
    {
        return $this->status === 'reversed';
    }

    public function isReversal(): bool
    {
        return $this->reversal_of_id !== null;
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type)));
    }
}
