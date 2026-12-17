<?php

namespace App\Policies;

use App\Models\Cheque;
use App\Models\User;

class ChequePolicy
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

    public function view(User $user, Cheque $cheque): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function update(User $user, Cheque $cheque): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }

    public function bounce(User $user, Cheque $cheque): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'APPROVE');
    }

    public function print(User $user, Cheque $cheque): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }
}
