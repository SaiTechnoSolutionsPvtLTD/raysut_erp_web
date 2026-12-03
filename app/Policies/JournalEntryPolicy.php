<?php

namespace App\Policies;

use App\Models\JournalEntry;
use App\Models\User;

class JournalEntryPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function view(User $user, JournalEntry $journal): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function update(User $user, JournalEntry $journal): bool
    {
        if (! $journal->isDraft()) {
            return false;
        }

        return $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }

    public function delete(User $user, JournalEntry $journal): bool
    {
        if (! $journal->isDraft()) {
            return false;
        }

        return $user->hasPermission('Finance — Core Accounting', 'DELETE');
    }

    public function post(User $user, JournalEntry $journal): bool
    {
        if (! $journal->isDraft()) {
            return false;
        }

        return $user->hasPermission('Finance — Core Accounting', 'APPROVE')
            || $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function reverse(User $user, JournalEntry $journal): bool
    {
        if (! $journal->isPosted()) {
            return false;
        }

        return $user->hasPermission('Finance — Core Accounting', 'APPROVE')
            || $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }
}
