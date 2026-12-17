<?php

namespace App\Models;

use App\Services\AccountingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place where recorded business money is held (office cash, partner's hand, staff, bank).
 * Balances are ALWAYS derived from the ledger account; there is no editable balance column.
 */
class CashAccount extends Model
{
    protected $guarded = ['id'];

    public const TYPES = ['office' => 'Office', 'owner' => 'Owner', 'partner' => 'Partner', 'staff' => 'Collection Staff', 'bank' => 'Bank (manual record)'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'hi' && $this->name_hi ? $this->name_hi : $this->name;
    }

    public function balance(?string $asOf = null): int
    {
        return app(AccountingService::class)->balance($this->account_id, $asOf);
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }
}
