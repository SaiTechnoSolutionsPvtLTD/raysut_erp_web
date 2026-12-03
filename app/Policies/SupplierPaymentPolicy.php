<?php

namespace App\Policies;

use App\Models\SupplierPayment;
use App\Models\User;

class SupplierPaymentPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasRole('Super Admin') && ! in_array($ability, ['void', 'delete'], true)) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function view(User $user, SupplierPayment $supplierPayment): bool
    {
        return $user->hasPermission('Finance — Core Accounting', 'VIEW');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('Super Admin')
            || $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function void(User $user, SupplierPayment $supplierPayment): bool
    {
        if (! $supplierPayment->isVoidable()) {
            return false;
        }

        return $user->hasRole('Super Admin')
            || $user->hasPermission('Finance — Core Accounting', 'EDIT')
            || $user->hasPermission('Finance — Core Accounting', 'DELETE');
    }

    public function delete(User $user, SupplierPayment $supplierPayment): bool
    {
        return $this->void($user, $supplierPayment);
    }
}
