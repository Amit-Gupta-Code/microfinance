<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollectionFollowup extends Model
{
    protected $guarded = ['id'];

    public const CONTACT_TYPES = ['call' => 'Phone call', 'visit' => 'Home visit', 'note' => 'Note'];

    public const OUTCOMES = [
        'contacted' => 'Contacted',
        'not_reachable' => 'Not reachable',
        'promised' => 'Promised to pay',
        'paid' => 'Paid',
        'refused' => 'Refused / disputed',
        'other' => 'Other',
    ];

    protected function casts(): array
    {
        return ['followup_date' => 'date', 'promise_to_pay_date' => 'date', 'next_followup_date' => 'date'];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
