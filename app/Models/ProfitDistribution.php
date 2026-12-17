<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProfitDistribution extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['distribution_date' => 'date', 'period_from' => 'date', 'period_to' => 'date'];
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ProfitDistributionShare::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
