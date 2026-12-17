<?php

namespace App\Policies;

use App\Models\Repayment;
use App\Models\User;

class RepaymentPolicy
{
    public function view(User $user, Repayment $rep): bool
    {
        return $user->can('repayments.view') && ($user->can('loans.view_all') || $rep->loan->assigned_staff_id === $user->id || $rep->collected_by === $user->id);
    }

    /** Previous transactions are never edited; only authorized reversal exists. */
    public function reverse(User $user, Repayment $rep): bool
    {
        return $user->can('transactions.reverse');
    }
}
