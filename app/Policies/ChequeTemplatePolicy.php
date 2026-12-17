<?php

namespace App\Policies;

use App\Models\ChequeTemplate;
use App\Models\User;

class ChequeTemplatePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($ability !== 'delete' && $user->hasRole('Super Admin')) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function view(User $user, ChequeTemplate $template): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function update(User $user, ChequeTemplate $template): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }

    public function delete(User $user, ChequeTemplate $template): bool
    {
        if ($template->isUsed()) {
            return false;
        }

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        return $user->hasPermission('Finance — Core Accounting', 'DELETE');
    }
}
