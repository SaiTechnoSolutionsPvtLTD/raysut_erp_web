<?php

namespace App\Policies;

use App\Models\HarborRequisition;
use App\Models\User;

class HarborRequisitionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('Harbor, Grocery & E-Commerce', 'VIEW')
            || $user->hasRole('Super Admin')
            || $user->hasRole('Branch Admin');
    }

    public function view(User $user, HarborRequisition $requisition): bool
    {
        if ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin')) {
            return true;
        }

        if (! $this->viewAny($user)) {
            return false;
        }

        $accessibleBranchIds = $user->branches->pluck('branch_id')->push($user->default_branch_id)->filter();
        return $accessibleBranchIds->contains($requisition->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE')
            || $user->hasRole('Super Admin')
            || $user->hasRole('Branch Admin');
    }

    public function update(User $user, HarborRequisition $requisition): bool
    {
        if ($requisition->status !== 'DRAFT') {
            return false;
        }

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        $hasPerm = $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT') || $user->hasRole('Branch Admin');
        if (! $hasPerm) {
            return false;
        }

        $accessibleBranchIds = $user->branches->pluck('branch_id')->push($user->default_branch_id)->filter();
        return $accessibleBranchIds->contains($requisition->branch_id);
    }

    public function approve(User $user, HarborRequisition $requisition): bool
    {
        if ($requisition->status !== 'SUBMITTED') {
            return false;
        }

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        $hasPerm = $user->hasPermission('Harbor, Grocery & E-Commerce', 'APPROVE');
        if (! $hasPerm) {
            return false;
        }

        $accessibleBranchIds = $user->branches->pluck('branch_id')->push($user->default_branch_id)->filter();
        return $accessibleBranchIds->contains($requisition->branch_id);
    }

    public function delete(User $user, HarborRequisition $requisition): bool
    {
        if ($requisition->status !== 'DRAFT') {
            return false;
        }

        return $user->hasPermission('Harbor, Grocery & E-Commerce', 'DELETE')
            || $user->hasRole('Super Admin');
    }
}
