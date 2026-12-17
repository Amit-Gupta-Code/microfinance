<?php

namespace App\Policies;

use App\Models\Loan;
use App\Models\User;

class LoanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('loans.view');
    }

    public function view(User $user, Loan $loan): bool
    {
        return $user->can('loans.view') && ($user->can('loans.view_all') || $loan->assigned_staff_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->can('loans.create');
    }

    public function update(User $user, Loan $loan): bool
    {
        return $user->can('loans.create') && $loan->isPreDisbursement();
    }

    public function collect(User $user, Loan $loan): bool
    {
        return $user->can('repayments.create') && $this->view($user, $loan) && $loan->isRunning();
    }
}
