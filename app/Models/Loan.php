<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Loan extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = [
        'draft' => 'Draft',
        'pending_review' => 'Pending Review',
        'approved' => 'Approved',
        'agreement_pending' => 'Agreement Pending',
        'agreement_acknowledged' => 'Agreement Acknowledged',
        'disbursed' => 'Disbursed',
        'active' => 'Active',
        'partially_paid' => 'Partially Paid',
        'overdue' => 'Overdue',
        'completed' => 'Completed',
        'restructured' => 'Restructured',
        'written_off' => 'Written Off',
        'cancelled' => 'Cancelled',
    ];

    /** Loans that have money in the market (disbursed and not closed). */
    public const RUNNING = ['disbursed', 'active', 'partially_paid', 'overdue', 'restructured'];

    /** Before disbursement — no ledger effect. */
    public const PRE_DISBURSEMENT = ['draft', 'pending_review', 'approved', 'agreement_pending', 'agreement_acknowledged'];

    public const METHODS = [
        'fixed_amount' => 'Fixed total interest amount',
        'flat_rate' => 'Flat interest for the entire term',
        'simple_annual' => 'Simple annual interest (actual days / 365)',
        'reducing_emi' => 'Reducing balance EMI',
    ];

    public const FREQUENCIES = [
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'fortnightly' => 'Fortnightly',
        'monthly' => 'Monthly',
        'single' => 'Single payment on maturity',
        'custom' => 'Custom schedule',
    ];

    public const RATE_PERIODS = [
        'term' => 'for the entire loan term',
        'monthly' => 'per month',
        'annual' => 'per year',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'first_due_date' => 'date',
            'maturity_date' => 'date',
            'disbursed_on' => 'date',
            'closed_on' => 'date',
            'approved_at' => 'datetime',
            'terms_snapshot' => 'array',
            'calculation_notes' => 'array',
            'is_restructured' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class, 'loan_product_id');
    }

    public function guarantor(): BelongsTo
    {
        return $this->belongsTo(Guarantor::class);
    }

    public function fundingAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'funding_cash_account_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'responsible_partner_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_staff_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Current (active schedule version) installments only. */
    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class)->where('is_current', true)->orderBy('installment_no');
    }

    public function allInstallments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('schedule_version')->orderBy('installment_no');
    }

    public function disbursements(): HasMany
    {
        return $this->hasMany(LoanDisbursement::class);
    }

    public function disbursement(): HasOne
    {
        return $this->hasOne(LoanDisbursement::class)->where('status', 'posted')->latestOfMany();
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(Repayment::class)->orderByDesc('received_on')->orderByDesc('id');
    }

    public function postedRepayments(): HasMany
    {
        return $this->hasMany(Repayment::class)->where('status', 'posted');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(LoanAdjustment::class);
    }

    public function restructures(): HasMany
    {
        return $this->hasMany(LoanRestructure::class);
    }

    public function writeOffs(): HasMany
    {
        return $this->hasMany(LoanWriteOff::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(Agreement::class);
    }

    public function agreement(): HasOne
    {
        return $this->hasOne(Agreement::class)->latestOfMany();
    }

    public function followups(): HasMany
    {
        return $this->hasMany(CollectionFollowup::class)->latest('followup_date')->latest('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CollectionAssignment::class);
    }

    public function notesList(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable')->latest();
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->can('loans.view_all')) {
            return $q;
        }

        return $q->where('assigned_staff_id', $user->id);
    }

    public function scopeRunning(Builder $q): Builder
    {
        return $q->whereIn('status', self::RUNNING);
    }

    public function isRunning(): bool
    {
        return in_array($this->status, self::RUNNING, true);
    }

    public function isPreDisbursement(): bool
    {
        return in_array($this->status, self::PRE_DISBURSEMENT, true);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'completed' => 'green',
            'overdue', 'written_off' => 'red',
            'partially_paid' => 'purple',
            'restructured' => 'amber',
            'cancelled' => 'gray',
            'active', 'disbursed' => 'blue',
            default => 'slate',
        };
    }

    public function methodLabel(): string
    {
        return __(self::METHODS[$this->interest_method] ?? $this->interest_method);
    }

    public function frequencyLabel(): string
    {
        return __(self::FREQUENCIES[$this->frequency] ?? $this->frequency);
    }

    public function rateLabel(): string
    {
        if ($this->interest_method === 'fixed_amount') {
            return __('Fixed').' '.inr($this->fixed_interest_amount).' '.__('for the entire loan term');
        }

        return Money::percent($this->interest_rate, 4).' '.__(self::RATE_PERIODS[$this->rate_period] ?? '');
    }

    // ---- Figures derived from the current schedule (operational view). Ledger is the source for dashboards.

    public function summary(): array
    {
        $inst = $this->relationLoaded('installments') ? $this->installments : $this->installments()->get();
        $today = now()->toDateString();

        $principalDue = $inst->sum('principal_due');
        $interestDue = $inst->sum('interest_due');
        $principalPaid = $inst->sum('principal_paid');
        $interestPaid = $inst->sum('interest_paid');
        $principalWaived = $inst->sum('principal_waived');
        $interestWaived = $inst->sum('interest_waived');
        $remP = $principalDue - $principalPaid - $principalWaived;
        $remI = $interestDue - $interestPaid - $interestWaived;

        $overdue = $inst->filter(fn ($i) => $i->due_date->toDateString() < $today && $i->remaining() > 0);
        $next = $inst->first(fn ($i) => $i->remaining() > 0);
        $oldestOverdue = $overdue->first();

        // Principal recovered across ALL schedule versions (restructured loans keep history).
        $recoveredPrincipal = (int) $this->postedRepayments()->sum('principal_amount');
        $recoveredInterest = (int) $this->postedRepayments()->sum('interest_amount');

        return [
            'principal' => (int) $this->principal,
            'total_interest' => (int) $this->total_interest,
            'scheduled_interest' => (int) $interestDue,
            'total_payable' => (int) $this->total_payable,
            'principal_recovered' => $recoveredPrincipal,
            'interest_recovered' => $recoveredInterest,
            'principal_waived' => (int) $principalWaived,
            'interest_waived' => (int) $interestWaived,
            'remaining_principal' => (int) $remP,
            'remaining_interest' => (int) $remI,
            'outstanding' => (int) ($remP + $remI),
            'overdue_principal' => (int) $overdue->sum(fn ($i) => $i->remainingPrincipal()),
            'overdue_interest' => (int) $overdue->sum(fn ($i) => $i->remainingInterest()),
            'overdue_amount' => (int) $overdue->sum(fn ($i) => $i->remaining()),
            'overdue_count' => $overdue->count(),
            'overdue_days' => $oldestOverdue ? (int) $oldestOverdue->due_date->diffInDays(now()->startOfDay()) : 0,
            'next_installment' => $next,
            'final_due_date' => $inst->last()?->due_date,
            'paid_installments' => $inst->whereIn('status', ['paid', 'waived'])->count(),
            'installments' => $inst->count(),
        ];
    }
}
