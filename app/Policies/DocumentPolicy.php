<?php

namespace App\Policies;

use App\Models\BorrowerDocument;
use App\Models\User;

/** Identity documents: owner by default. Partners & staff have no document permission. */
class DocumentPolicy
{
    public function view(User $user, BorrowerDocument $doc): bool
    {
        return $user->can('documents.view') && app(BorrowerPolicy::class)->view($user, $doc->borrower);
    }

    public function update(User $user, BorrowerDocument $doc): bool
    {
        return $user->can('documents.upload') && app(BorrowerPolicy::class)->view($user, $doc->borrower);
    }
}
