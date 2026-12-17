<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingPeriod extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'locked_at' => 'datetime'];
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public static function isDateLocked(string|\DateTimeInterface $date): bool
    {
        $d = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date;

        return static::where('status', 'locked')->whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->exists();
    }
}
