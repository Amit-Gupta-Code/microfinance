<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Repayment extends Model
{
    protected $guarded = ['id'];

    public const METHODS = [
        'cash' => 'Cash',
        'upi_recorded' => 'UPI (received outside app)',
        'bank_transfer_recorded' => 'Bank transfer (received outside app)',
        'cheque' => 'Cheque',
        'other' => 'Other',
    ];

    public const TYPES = [
        'installment' => 'Installment payment',
        'partial' => 'Partial repayment',
        'advance' => 'Advance payment',
        'full' => 'Full repayment',
        'principal_only' => 'Principal-only payment',
        'interest_only' => 'Interest-only payment',
        'settlement' => 'Early settlement',
        'manual' => 'Manual allocation',
    ];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'reversed_at' => 'datetime'];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class)->withTrashed();
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RepaymentAllocation::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function scopePosted(Builder $q): Builder
    {
        return $q->where('status', 'posted');
    }

    public function methodLabel(): string
    {
        return __(self::METHODS[$this->payment_method] ?? $this->payment_method);
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->payment_type] ?? $this->payment_type);
    }
}
