<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Borrower extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'is_demo' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function address(): HasOne
    {
        return $this->hasOne(BorrowerAddress::class)->where('type', 'current');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(BorrowerAddress::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(BorrowerDocument::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(BorrowerConsent::class);
    }

    public function guarantors(): HasMany
    {
        return $this->hasMany(Guarantor::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(Repayment::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(Agreement::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_staff_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function notesList(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable')->latest();
    }

    /** Restrict collection staff to their assigned borrowers (prevents URL manipulation). */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->seesAllBorrowers()) {
            return $q;
        }

        return $q->where(function ($w) use ($user) {
            $w->where('assigned_staff_id', $user->id)
                ->orWhereHas('loans', fn ($l) => $l->where('assigned_staff_id', $user->id));
        });
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        if (! $term = trim((string) $term)) {
            return $q;
        }

        return $q->where(function ($w) use ($term) {
            $like = '%'.$term.'%';
            $w->where('borrower_code', 'like', $like)
                ->orWhere('full_name', 'like', $like)
                ->orWhere('mobile', 'like', $like)
                ->orWhere('relation_name', 'like', $like)
                ->orWhereHas('address', fn ($a) => $a->where('village', 'like', $like)->orWhere('district', 'like', $like))
                ->orWhereHas('loans', fn ($l) => $l->where('loan_number', 'like', $like));
        });
    }

    public function relationLabel(): string
    {
        return __(match ($this->relation_type) {
            'husband' => 'Husband',
            'wife' => 'Wife',
            'mother' => 'Mother',
            'other' => 'Guardian',
            default => 'Father',
        });
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->full_name));

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }
}
