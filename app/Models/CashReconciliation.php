<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashReconciliation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reconciliation_date' => 'date', 'denominations' => 'array'];
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function adjustmentEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'adjustment_journal_entry_id');
    }
}
