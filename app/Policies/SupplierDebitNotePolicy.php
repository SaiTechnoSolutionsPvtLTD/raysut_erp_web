<?php

namespace App\Policies;

use App\Models\SupplierDebitNote;
use App\Models\User;

class SupplierDebitNotePolicy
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

    public function view(User $user, SupplierDebitNote $note): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function cancel(User $user, SupplierDebitNote $note): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'APPROVE');
    }
}
