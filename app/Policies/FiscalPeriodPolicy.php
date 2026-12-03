<?php

namespace App\Policies;

use App\Models\FiscalPeriod;
use App\Models\User;

class FiscalPeriodPolicy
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

    public function create(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function close(User $user, ?FiscalPeriod $period = null): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }

    public function reopen(User $user, ?FiscalPeriod $period = null): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'APPROVE');
    }
}
