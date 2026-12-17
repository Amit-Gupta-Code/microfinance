<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Partner extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['joined_on' => 'date', 'is_active' => 'boolean', 'profit_share_percent' => 'decimal:4'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function capitalAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'capital_account_id');
    }

    public function profitAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'profit_account_id');
    }

    public function cashAccount(): HasOne
    {
        return $this->hasOne(CashAccount::class);
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(PartnerContribution::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(PartnerWithdrawal::class);
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ProfitDistributionShare::class);
    }
}
