<?php

namespace App\Livewire\System;

use App\Models\Branch;
use App\Models\Company;
use App\Models\FacilityType;
use App\Models\Warehouse;
use Illuminate\Validation\Rule;
use Livewire\Component;

class WarehouseManagement extends Component
{
    public bool $isModalOpen = false;
    public ?int $editingWarehouseId = null;

    public ?int $branch_id = null;
    public string $warehouse_code = '';
    public string $warehouse_name = '';
    public string $warehouse_type = 'DUTY_FREE_BONDED';
    public string $sales_channel = 'RETAIL';
    public string $customs_bond_ref = '';
    public bool $is_active = true;

    // Filters
    public string $channel_filter = '';

    // Backward-compatibility properties if called programmatically in tests
    public string $custom_warehouse_type = '';
    public bool $isCustomType = false;

    // Delete Modal Properties (Warehouse records)
    public bool $isDeleteModalOpen = false;
    public ?int $deletingWarehouseId = null;
    public string $deletingWarehouseName = '';

    protected function generateWarehouseCode(): string
    {
        $nextId = (Warehouse::max('warehouse_id') ?? 0) + 1;
        do {
            $code = 'WH-' . str_pad((string) $nextId, 3, '0', STR_PAD_LEFT);
            $exists = Warehouse::where('warehouse_code', $code)->exists();
            if ($exists) {
                $nextId++;
            }
        } while ($exists);

        return $code;
    }

    public function create(): void
    {
        if (! auth()->user()?->hasPermission('Warehouse & Inventory', 'CREATE')) {
            abort(403, 'Unauthorized action: You do not have permission to CREATE warehouses.');
        }

        $this->reset(['editingWarehouseId', 'branch_id', 'warehouse_name', 'customs_bond_ref', 'custom_warehouse_type']);
        $this->warehouse_code = $this->generateWarehouseCode();
        $this->sales_channel = 'RETAIL';

        $defaultType = FacilityType::whereIn('applies_to', ['WAREHOUSE', 'BOTH'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->value('type_code') ?? 'DUTY_FREE_BONDED';
        $this->warehouse_type = $defaultType;

        $this->isCustomType = false;
        $this->is_active = true;
        $this->isModalOpen = true;
    }

    public function edit(int $warehouseId): void
    {
        if (! auth()->user()?->hasPermission('Warehouse & Inventory', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to EDIT warehouses.');
        }

        $wh = Warehouse::findOrFail($warehouseId);
        $this->editingWarehouseId = $wh->warehouse_id;
        $this->branch_id = $wh->branch_id;
        $this->warehouse_code = $wh->warehouse_code;
        $this->warehouse_name = $wh->warehouse_name;
        $this->warehouse_type = $wh->warehouse_type;
        $this->sales_channel = $wh->sales_channel ?? 'RETAIL';
        $this->customs_bond_ref = $wh->customs_bond_ref ?? '';
        $this->is_active = (bool) $wh->is_active;
        $this->isCustomType = false;
        $this->custom_warehouse_type = '';

        $this->isModalOpen = true;
    }

    public function save(): void
    {
        $requiredAction = $this->editingWarehouseId ? 'EDIT' : 'CREATE';
        if (! auth()->user()?->hasPermission('Warehouse & Inventory', $requiredAction)) {
            abort(403, "Unauthorized action: You do not have permission to {$requiredAction} warehouses.");
        }

        // Handle legacy ADD_NEW flow if called via tests
        if ($this->warehouse_type === 'ADD_NEW' && ! empty($this->custom_warehouse_type)) {
            $cleanCustom = strtoupper(trim(str_replace(' ', '_', $this->custom_warehouse_type)));
            FacilityType::firstOrCreate(
                ['type_code' => $cleanCustom],
                [
                    'type_name'  => ucwords(strtolower(str_replace('_', ' ', $cleanCustom))),
                    'applies_to' => 'WAREHOUSE',
                    'is_system'  => false,
                    'is_active'  => true,
                    'sort_order' => 30,
                ]
            );
            $this->warehouse_type = $cleanCustom;
        }

        $this->validate([
            'branch_id'        => 'nullable|exists:branches,branch_id',
            'warehouse_code'   => 'required|string|max:20',
            'warehouse_name'   => 'required|string|max:150',
            'warehouse_type'   => [
                'required',
                'string',
                'max:50',
                Rule::exists('facility_types', 'type_code')->where(function ($query) {
                    $query->whereIn('applies_to', ['WAREHOUSE', 'BOTH']);
                    if ($this->editingWarehouseId) {
                        $currentType = Warehouse::where('warehouse_id', $this->editingWarehouseId)->value('warehouse_type');
                        $query->where(function ($q) use ($currentType) {
                            $q->where('is_active', true)
                              ->orWhere('type_code', $currentType);
                        });
                    } else {
                        $query->where('is_active', true);
                    }
                }),
            ],
            'sales_channel'    => ['required', Rule::in(['RETAIL', 'WHOLESALE', 'GROCERY', 'ALL'])],
            'customs_bond_ref' => 'nullable|string|max:50',
            'is_active'        => 'boolean',
        ]);

        $companyId = Company::first()?->company_id ?? 1;

        if ($this->editingWarehouseId) {
            $wh = Warehouse::findOrFail($this->editingWarehouseId);
        } else {
            $wh = new Warehouse();
            $wh->company_id = $companyId;
            if (empty($this->warehouse_code)) {
                $this->warehouse_code = $this->generateWarehouseCode();
            }
        }

        $wh->fill([
            'branch_id'        => $this->branch_id ?: null,
            'warehouse_code'   => $this->warehouse_code,
            'warehouse_name'   => $this->warehouse_name,
            'warehouse_type'   => $this->warehouse_type,
            'sales_channel'    => $this->sales_channel,
            'customs_bond_ref' => $this->customs_bond_ref,
            'is_active'        => $this->is_active,
        ]);

        $wh->save();

        session()->flash('message', 'Warehouse ' . ($this->editingWarehouseId ? 'updated' : 'created') . ' successfully.');
        $this->dispatch('notify', type: 'success', title: 'Warehouse Saved', message: 'Warehouse ' . ($this->editingWarehouseId ? 'updated' : 'created') . ' successfully.');
        $this->isModalOpen = false;
    }

    public function confirmDelete(int $warehouseId): void
    {
        if (! auth()->user()?->hasPermission('Warehouse & Inventory', 'DELETE')) {
            abort(403, 'Unauthorized action: You do not have permission to DELETE warehouses.');
        }

        $wh = Warehouse::findOrFail($warehouseId);
        $this->deletingWarehouseId = $wh->warehouse_id;
        $this->deletingWarehouseName = $wh->warehouse_name;
        $this->isDeleteModalOpen = true;
    }

    public function deleteWarehouse(): void
    {
        if (! auth()->user()?->hasPermission('Warehouse & Inventory', 'DELETE')) {
            abort(403, 'Unauthorized action: You do not have permission to DELETE warehouses.');
        }

        if ($this->deletingWarehouseId) {
            $name = $this->deletingWarehouseName ?: 'Warehouse';
            Warehouse::destroy($this->deletingWarehouseId);
            session()->flash('message', "Warehouse '{$name}' deleted successfully.");
            $this->dispatch('notify', type: 'warning', title: 'Warehouse Removed', message: "Warehouse '{$name}' deleted successfully.");
            $this->isDeleteModalOpen = false;
        }
    }

    public function render()
    {
        $warehouseTypesQuery = FacilityType::query()
            ->whereIn('applies_to', ['WAREHOUSE', 'BOTH']);

        if ($this->editingWarehouseId && $this->warehouse_type) {
            $current = $this->warehouse_type;
            $warehouseTypesQuery->where(function ($q) use ($current) {
                $q->where('is_active', true)
                  ->orWhere('type_code', $current);
            });
        } else {
            $warehouseTypesQuery->where('is_active', true);
        }

        $warehouseTypes = $warehouseTypesQuery->orderBy('sort_order')->orderBy('type_name')->get();

        $warehouses = Warehouse::with(['company', 'branch'])
            ->when($this->channel_filter !== '', fn($q) => $q->where('sales_channel', $this->channel_filter))
            ->get();

        return view('livewire.system.warehouse-management', [
            'warehouses'     => $warehouses,
            'branches'       => Branch::where('is_active', true)->get(),
            'warehouseTypes' => $warehouseTypes,
        ])->layout('layouts.app');
    }
}
