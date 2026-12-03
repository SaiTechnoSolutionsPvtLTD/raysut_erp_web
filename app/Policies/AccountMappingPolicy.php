<?php

namespace App\Policies;

use App\Models\AccountMapping;
use App\Models\User;

class AccountMappingPolicy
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

    public function update(User $user, ?AccountMapping $mapping = null): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }
}
