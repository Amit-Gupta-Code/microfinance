<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guarantor extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['consent_given' => 'boolean', 'signature_acknowledged' => 'boolean', 'consent_at' => 'datetime'];
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(BorrowerDocument::class);
    }
}
