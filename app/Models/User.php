<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasRoles, Notifiable, TwoFactorAuthenticatable;

    protected $fillable = ['name', 'email', 'password', 'mobile', 'locale', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function partner(): HasOne
    {
        return $this->hasOne(Partner::class);
    }

    public function cashAccount(): HasOne
    {
        return $this->hasOne(CashAccount::class);
    }

    public function assignedLoans(): HasMany
    {
        return $this->hasMany(Loan::class, 'assigned_staff_id');
    }

    public function isOwner(): bool
    {
        return $this->hasRole('owner');
    }

    public function isStaff(): bool
    {
        return $this->hasRole('staff');
    }

    public function isPartner(): bool
    {
        return $this->hasRole('partner');
    }

    /** Collection staff only see borrowers/loans assigned to them. */
    public function seesAllBorrowers(): bool
    {
        return $this->can('borrowers.view_all');
    }

    public function roleLabel(): string
    {
        return __(match (true) {
            $this->hasRole('owner') => 'Owner',
            $this->hasRole('partner') => 'Business Partner',
            $this->hasRole('staff') => 'Collection Staff',
            default => 'User',
        });
    }
}
