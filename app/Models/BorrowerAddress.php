<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BorrowerAddress extends Model
{
    protected $guarded = ['id'];

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    public function oneLine(): string
    {
        return collect([$this->village, $this->post_office ? 'PO '.$this->post_office : null, $this->police_station ? 'PS '.$this->police_station : null,
            $this->block, $this->district, $this->state, $this->pincode])->filter()->implode(', ');
    }
}
