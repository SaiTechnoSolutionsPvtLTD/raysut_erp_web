<?php

namespace App\Policies;

use App\Models\FacilityType;
use App\Models\User;

class FacilityTypePolicy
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
        return $user->hasPermission('Branch & Shift Operations', 'VIEW');
    }

    public function view(User $user, FacilityType $facilityType): bool
    {
        return $user->hasPermission('Branch & Shift Operations', 'VIEW');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Branch & Shift Operations', 'CREATE');
    }

    public function update(User $user, FacilityType $facilityType): bool
    {
        return $user->hasPermission('Branch & Shift Operations', 'EDIT');
    }

    public function delete(User $user, FacilityType $facilityType): bool
    {
        return $user->hasPermission('Branch & Shift Operations', 'DELETE');
    }
}

