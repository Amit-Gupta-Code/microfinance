<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoanInstallment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'paid_on' => 'date', 'is_current' => 'boolean'];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RepaymentAllocation::class);
    }

    public function remainingPrincipal(): int
    {
        return (int) ($this->principal_due - $this->principal_paid - $this->principal_waived);
    }

    public function remainingInterest(): int
    {
        return (int) ($this->interest_due - $this->interest_paid - $this->interest_waived);
    }

    public function remaining(): int
    {
        return $this->remainingPrincipal() + $this->remainingInterest();
    }

    public function paidTotal(): int
    {
        return (int) ($this->principal_paid + $this->interest_paid);
    }

    /** Recompute status from amounts (never adds penalties). */
    public function recomputeStatus(?string $paidOn = null): void
    {
        if (in_array($this->status, ['superseded', 'written_off'], true)) {
            return;
        }
        $remaining = $this->remaining();
        if ($remaining <= 0) {
            $this->status = ($this->paidTotal() === 0) ? 'waived' : 'paid';
            $this->paid_on ??= $paidOn ?? now()->toDateString();
        } elseif ($this->paidTotal() > 0 || $this->principal_waived + $this->interest_waived > 0) {
            $this->status = 'partial';
            $this->paid_on = null;
        } else {
            $this->status = 'pending';
            $this->paid_on = null;
        }
    }

    /** Calendar colour: paid=green, upcoming=blue, today=orange, overdue=red, partial=purple */
    public function calendarState(): string
    {
        if (in_array($this->status, ['paid', 'waived'], true)) {
            return 'paid';
        }
        if ($this->status === 'written_off') {
            return 'written_off';
        }
        $today = now()->toDateString();
        $due = $this->due_date->toDateString();
        if ($due < $today) {
            return 'overdue';
        }
        if ($this->status === 'partial') {
            return 'partial';
        }

        return $due === $today ? 'today' : 'upcoming';
    }
}
