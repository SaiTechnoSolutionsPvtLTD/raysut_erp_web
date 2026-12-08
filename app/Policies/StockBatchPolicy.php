<?php

namespace App\Policies;

use App\Models\StockBatch;
use App\Models\User;

class StockBatchPolicy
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
        return $user->hasPermission('Warehouse & Inventory', 'VIEW')
            || $user->hasRole('HQ Admin')
            || $user->hasRole('Branch Admin');
    }

    public function view(User $user, StockBatch $batch): bool
    {
        return $user->hasPermission('Warehouse & Inventory', 'VIEW')
            || $user->hasRole('HQ Admin')
            || $user->hasRole('Branch Admin');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Warehouse & Inventory', 'CREATE')
            || $user->hasRole('HQ Admin')
            || $user->hasRole('Branch Admin');
    }

    public function update(User $user, StockBatch $batch): bool
    {
        return $user->hasPermission('Warehouse & Inventory', 'EDIT')
            || $user->hasRole('HQ Admin')
            || $user->hasRole('Branch Admin');
    }

    public function delete(User $user, StockBatch $batch): bool
    {
        return $user->hasPermission('Warehouse & Inventory', 'DELETE')
            || $user->hasRole('HQ Admin')
            || $user->hasRole('Branch Admin');
    }
}
