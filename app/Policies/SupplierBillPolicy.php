<?php

namespace App\Policies;

use App\Models\SupplierBill;
use App\Models\User;

class SupplierBillPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole('Super Admin') && ! in_array($ability, ['update', 'delete', 'void'], true)) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function view(User $user, SupplierBill $supplierBill): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function update(User $user, SupplierBill $supplierBill): bool
    {
        if (! $supplierBill->isEditable()) {
            return false;
        }

        return $user->hasRole('Super Admin')
            || $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }

    public function void(User $user, SupplierBill $supplierBill): bool
    {
        if (! $supplierBill->isVoidable()) {
            return false;
        }

        return $user->hasRole('Super Admin')
            || $user->hasPermission('Finance — Core Accounting', 'EDIT')
            || $user->hasPermission('Finance — Core Accounting', 'DELETE');
    }

    public function delete(User $user, SupplierBill $supplierBill): bool
    {
        if (! $supplierBill->isVoidable()) {
            return false;
        }

        return $user->hasRole('Super Admin')
            || $user->hasPermission('Finance — Core Accounting', 'DELETE');
    }
}
