<?php

namespace App\Policies;

use App\Models\BankReconciliation;
use App\Models\User;

class BankReconciliationPolicy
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

    public function view(User $user, BankReconciliation $reconciliation): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function update(User $user, BankReconciliation $reconciliation): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'CREATE')
            || $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }

    public function finalise(User $user, ?BankReconciliation $reconciliation = null): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }
}
