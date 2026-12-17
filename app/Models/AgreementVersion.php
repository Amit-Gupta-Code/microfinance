<?php

namespace App\Models;

use App\Exceptions\FinancialException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Once signed (locked_at set) a version can never be modified or deleted.
 * The only permitted change is marking it superseded when a newer version is created.
 */
class AgreementVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'terms_snapshot' => 'array',
            'signed_at' => 'datetime',
            'locked_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (AgreementVersion $v) {
            if ($v->getOriginal('locked_at') !== null) {
                $allowed = ['status', 'superseded_at', 'updated_at'];
                if (array_diff(array_keys($v->getDirty()), $allowed) || ($v->isDirty('status') && $v->status !== 'superseded')) {
                    throw new FinancialException('Signed agreement versions are locked. Create a new version instead.');
                }
            }
        });
        static::deleting(function (AgreementVersion $v) {
            if ($v->locked_at) {
                throw new FinancialException('Signed agreement versions cannot be deleted.');
            }
        });
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}
