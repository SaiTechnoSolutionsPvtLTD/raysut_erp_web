<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vessel;

class VesselPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('Harbor, Grocery & E-Commerce', 'VIEW')
            || $user->hasRole('Super Admin')
            || $user->hasRole('Branch Admin');
    }

    public function view(User $user, Vessel $vessel): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE')
            || $user->hasRole('Super Admin')
            || $user->hasRole('Branch Admin');
    }

    public function update(User $user, Vessel $vessel): bool
    {
        return $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')
            || $user->hasRole('Super Admin')
            || $user->hasRole('Branch Admin');
    }

    public function delete(User $user, Vessel $vessel): bool
    {
        return $user->hasPermission('Harbor, Grocery & E-Commerce', 'DELETE')
            || $user->hasRole('Super Admin');
    }
}
