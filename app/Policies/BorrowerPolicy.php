<?php

namespace App\Policies;

use App\Models\Borrower;
use App\Models\User;

/**
 * Backend enforcement: a staff member can never open another staff member's borrower,
 * even by editing the URL — visibility is checked against the assignment.
 */
class BorrowerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('borrowers.view');
    }

    public function view(User $user, Borrower $borrower): bool
    {
        if (! $user->can('borrowers.view')) {
            return false;
        }

        return $user->seesAllBorrowers() || Borrower::visibleTo($user)->whereKey($borrower->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('borrowers.create');
    }

    public function update(User $user, Borrower $borrower): bool
    {
        return $user->can('borrowers.edit') && $this->view($user, $borrower);
    }

    public function viewDocuments(User $user, Borrower $borrower): bool
    {
        return $user->can('documents.view') && $this->view($user, $borrower);
    }

    public function uploadDocuments(User $user, Borrower $borrower): bool
    {
        return $user->can('documents.upload') && $this->view($user, $borrower);
    }

    public function delete(User $user, Borrower $borrower): bool
    {
        return $user->can('borrowers.edit') && ! $borrower->loans()->exists();
    }
}
