<?php

namespace App\Policies;

use App\Models\ExchangeRate;
use App\Models\User;

class ExchangeRatePolicy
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

    public function view(User $user, ExchangeRate $exchangeRate): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function update(User $user, ExchangeRate $exchangeRate): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }

    public function delete(User $user, ExchangeRate $exchangeRate): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'DELETE');
    }
}
