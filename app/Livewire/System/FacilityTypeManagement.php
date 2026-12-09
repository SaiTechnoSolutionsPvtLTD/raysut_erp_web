<?php

namespace App\Livewire\System;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\FacilityType;
use App\Models\Warehouse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class FacilityTypeManagement extends Component
{
    use AuthorizesRequests, WithPagination;

    // Filters
    public string $search = '';
    public string $applies_to_filter = '';
    public string $status_filter = '';

    // Create / Edit Modal State
    public bool $showModal = false;
    public bool $isEdit = false;
    #[Locked]
    public ?int $facilityTypeId = null;

    public string $type_code = '';
    public string $type_name = '';
    public string $applies_to = 'BRANCH';
    public bool $is_active = true;
    public int|string|null $sort_order = 0;

    #[Locked]
    public bool $is_system = false;
    #[Locked]
    public int $usageCount = 0;
    #[Locked]
    public int $branchUsageCount = 0;
    #[Locked]
    public int $warehouseUsageCount = 0;
    #[Locked]
    public bool $isCodeLocked = false;

    // Delete Modal State
    public bool $showItemDeleteModal = false;
    #[Locked]
    public ?int $itemToDeleteId = null;
    #[Locked]
    public string $itemToDeleteName = '';

    protected function rules(): array
    {
        return [
            'type_code'   => [
                'required',
                'string',
                'max:50',
                Rule::unique('facility_types', 'type_code')->ignore($this->facilityTypeId, 'facility_type_id'),
            ],
            'type_name'   => ['required', 'string', 'max:100'],
            'applies_to'  => ['required', Rule::in(['BRANCH', 'WAREHOUSE', 'BOTH'])],
            'is_active'   => ['boolean'],
            'sort_order'  => [
                'required',
                'integer',
                'min:0',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $conflict = FacilityType::where('sort_order', (int) $value)
                        ->when($this->isEdit && $this->facilityTypeId, fn ($q) => $q->where('facility_type_id', '!=', $this->facilityTypeId))
                        ->first(['type_name', 'type_code']);

                    if ($conflict) {
                        $fail("Display order {$value} is already assigned to '{$conflict->type_name}' ({$conflict->type_code}).");
                    }
                },
            ],
        ];
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingAppliesToFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'applies_to_filter', 'status_filter']);
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', FacilityType::class);

        $this->resetForm();
        $this->sort_order = ((int) FacilityType::max('sort_order')) + 1;
        $this->isEdit = false;
        $this->showModal = true;
    }

    public function editType(int $id): void
    {
        $type = FacilityType::findOrFail($id);
        $this->authorize('update', $type);

        $this->resetForm();
        $this->isEdit = true;
        $this->facilityTypeId = $type->facility_type_id;
        $this->type_code = (string) $type->type_code;
        $this->type_name = (string) $type->type_name;
        $this->applies_to = (string) $type->applies_to;
        $this->sort_order = (int) $type->sort_order;
        $this->is_active = (bool) $type->is_active;
        $this->is_system = (bool) $type->is_system;

        $this->branchUsageCount = Branch::where('branch_type', $type->type_code)->count();
        $this->warehouseUsageCount = Warehouse::where('warehouse_type', $type->type_code)->count();
        $this->usageCount = $this->branchUsageCount + $this->warehouseUsageCount;
        $this->isCodeLocked = $type->is_system || ($this->usageCount > 0);

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->reset([
            'isEdit',
            'facilityTypeId',
            'type_code',
            'type_name',
            'applies_to',
            'is_active',
            'sort_order',
            'is_system',
            'usageCount',
            'branchUsageCount',
            'warehouseUsageCount',
            'isCodeLocked',
        ]);
        $this->applies_to = 'BRANCH';
        $this->is_active = true;
        $this->sort_order = 0;
        $this->usageCount = 0;
        $this->branchUsageCount = 0;
        $this->warehouseUsageCount = 0;
        $this->isCodeLocked = false;
        $this->resetValidation();
    }

    public function saveType(): void
    {
        // Auto uppercase and replace spaces with underscores
        $this->type_code = strtoupper(trim(str_replace(' ', '_', $this->type_code)));

        if ($this->isEdit) {
            $type = FacilityType::findOrFail($this->facilityTypeId);
            $this->authorize('update', $type);

            // Recount branch and warehouse usage directly from database and read is_system from loaded model
            $branchesCount = Branch::where('branch_type', $type->type_code)->count();
            $warehousesCount = Warehouse::where('warehouse_type', $type->type_code)->count();
            $totalUsage = $branchesCount + $warehousesCount;
            $isSystem = (bool) $type->is_system;

            // Sync locked public properties with fresh database values
            $this->branchUsageCount = $branchesCount;
            $this->warehouseUsageCount = $warehousesCount;
            $this->usageCount = $totalUsage;
            $this->is_system = $isSystem;
            $this->isCodeLocked = $isSystem || ($totalUsage > 0);

            // Block code modification for system types
            if ($isSystem && $this->type_code !== $type->type_code) {
                $this->addError('type_code', 'The code for a system-defined facility type cannot be changed.');
                return;
            }

            // Block code modification for ANY facility type in use by branches or warehouses
            if ($totalUsage > 0 && $this->type_code !== $type->type_code) {
                $this->addError('type_code', "Code is in use by {$totalUsage} records and cannot be changed.");
                return;
            }

            // Reject applies_to change that excludes a table where the type is already used
            if ($branchesCount > 0 && ! in_array($this->applies_to, ['BRANCH', 'BOTH'], true)) {
                $this->addError('applies_to', "Cannot exclude branches: facility type is currently assigned to {$branchesCount} branch(es). Requires BRANCH or BOTH.");
                return;
            }

            if ($warehousesCount > 0 && ! in_array($this->applies_to, ['WAREHOUSE', 'BOTH'], true)) {
                $this->addError('applies_to', "Cannot exclude warehouses: facility type is currently assigned to {$warehousesCount} warehouse(s). Requires WAREHOUSE or BOTH.");
                return;
            }
        } else {
            $this->authorize('create', FacilityType::class);
        }

        $this->sort_order = ($this->sort_order === '' || $this->sort_order === null) ? null : (int) $this->sort_order;
        $data = $this->validate();
        $data['type_code'] = $this->type_code;
        $data['sort_order'] = (int) $data['sort_order'];

        if ($this->isEdit) {
            $type = FacilityType::findOrFail($this->facilityTypeId);
            if ($isSystem || ($totalUsage ?? 0) > 0) {
                // Ensure code remains unchanged if locked
                $data['type_code'] = $type->type_code;
            }
            $type->update($data);
            $action = 'UPDATE';
            $message = "Facility type '{$type->type_code}' updated successfully.";
        } else {
            $data['is_system'] = false;
            $type = FacilityType::create($data);
            $action = 'CREATE';
            $message = "Facility type '{$type->type_code}' created successfully.";
        }

        $this->audit($action, $type->facility_type_id, [
            'code'       => $type->type_code,
            'name'       => $type->type_name,
            'applies_to' => $type->applies_to,
        ]);

        session()->flash('message', $message);
        $this->dispatch('notify', type: 'success', title: 'Facility Type Saved', message: $message);
        $this->closeModal();
    }

    public function toggleStatus(int $id): void
    {
        $type = FacilityType::findOrFail($id);
        $this->authorize('update', $type);

        $type->is_active = ! $type->is_active;
        $type->save();

        $this->audit('UPDATE', $type->facility_type_id, ['is_active' => $type->is_active]);

        $status = $type->is_active ? 'Active' : 'Inactive';
        $msg = "Facility type '{$type->type_code}' status updated to {$status}.";
        session()->flash('message', $msg);
        $this->dispatch('notify', type: 'success', title: 'Status Updated', message: $msg);
    }

    public function confirmDelete(int $id): void
    {
        $type = FacilityType::findOrFail($id);
        $this->authorize('delete', $type);

        // Block deletion of system facility types
        if ($type->is_system) {
            $msg = "System facility type '{$type->type_code}' cannot be deleted.";
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Deletion Blocked', message: $msg);
            return;
        }

        // Block deletion if used by any branch or warehouse
        $branchCount = Branch::where('branch_type', $type->type_code)->count();
        $whCount = Warehouse::where('warehouse_type', $type->type_code)->count();

        if ($branchCount > 0 || $whCount > 0) {
            $usage = [];
            if ($branchCount > 0) {
                $usage[] = "{$branchCount} branch(es)";
            }
            if ($whCount > 0) {
                $usage[] = "{$whCount} warehouse(s)";
            }
            $msg = "Cannot delete facility type '{$type->type_code}' because it is in use by " . implode(' and ', $usage) . '. Please deactivate it instead.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Deletion Blocked', message: $msg);
            return;
        }

        $this->itemToDeleteId = $type->facility_type_id;
        $this->itemToDeleteName = "{$type->type_name} ({$type->type_code})";
        $this->showItemDeleteModal = true;
    }

    public function executeDeleteItem(): void
    {
        if (! $this->itemToDeleteId) {
            return;
        }

        $type = FacilityType::findOrFail($this->itemToDeleteId);
        $this->authorize('delete', $type);

        if ($type->is_system) {
            $msg = "System facility type '{$type->type_code}' cannot be deleted.";
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Deletion Blocked', message: $msg);
            $this->showItemDeleteModal = false;
            $this->reset(['itemToDeleteId', 'itemToDeleteName']);
            return;
        }

        $branchCount = Branch::where('branch_type', $type->type_code)->count();
        $whCount = Warehouse::where('warehouse_type', $type->type_code)->count();
        if ($branchCount > 0 || $whCount > 0) {
            $msg = "Cannot delete facility type '{$type->type_code}' because it is in use. Deactivate it instead.";
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Deletion Blocked', message: $msg);
            $this->showItemDeleteModal = false;
            $this->reset(['itemToDeleteId', 'itemToDeleteName']);
            return;
        }

        $code = $type->type_code;
        $id = $type->facility_type_id;

        $type->delete();
        $this->audit('DELETE', $id, ['code' => $code]);

        $this->showItemDeleteModal = false;
        $this->reset(['itemToDeleteId', 'itemToDeleteName']);

        $msg = "Facility type '{$code}' deleted successfully.";
        session()->flash('message', $msg);
        $this->dispatch('notify', type: 'success', title: 'Deleted', message: $msg);
    }

    protected function audit(string $action, int $recordId, array $details): void
    {
        try {
            AuditLog::create([
                'user_id'      => auth()->id(),
                'module_name'  => 'Branch & Shift Operations',
                'action'       => $action,
                'record_table' => 'facility_types',
                'record_id'    => $recordId,
                'details_json' => json_encode($details),
                'ip_address'   => request()->ip(),
            ]);
        } catch (\Throwable $e) {
            // Silently ignore audit errors
        }
    }

    public function render()
    {
        $search = trim($this->search);

        $facilityTypes = FacilityType::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('type_code', 'like', "%{$search}%")
                      ->orWhere('type_name', 'like', "%{$search}%");
                });
            })
            ->when($this->applies_to_filter !== '', fn ($q) => $q->where('applies_to', $this->applies_to_filter))
            ->when($this->status_filter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status_filter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('sort_order')
            ->orderBy('type_name')
            ->paginate(10);

        return view('livewire.system.facility-type-management', compact('facilityTypes'))
            ->layout('layouts.app');
    }
}
