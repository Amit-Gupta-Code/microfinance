<?php

namespace App\Policies;

use App\Models\Agreement;
use App\Models\User;

class AgreementPolicy
{
    public function view(User $user, Agreement $agreement): bool
    {
        return $user->can('agreements.view') && app(LoanPolicy::class)->view($user, $agreement->loan);
    }

    public function manage(User $user, Agreement $agreement): bool
    {
        return $user->can('agreements.manage');
    }
}
