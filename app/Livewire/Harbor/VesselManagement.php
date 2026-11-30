<?php

namespace App\Livewire\Harbor;

use App\Models\Customer;
use App\Models\Vessel;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class VesselManagement extends Component
{
    use AuthorizesRequests, WithPagination;

    // Filters
    public string $search = '';
    public string $vessel_type_filter = '';
    public string $status_filter = '';

    // Modal state
    public bool $showModal = false;
    public bool $isEdit = false;
    #[Locked]
    public ?int $editing_vessel_id = null;

    // Form fields
    public string $vessel_name = '';
    public string $imo_number = '';
    public string $call_sign = '';
    public string $flag_country = '';
    public string $vessel_type = 'CARGO';
    public bool $isCustomType = false;
    public string $custom_vessel_type = '';
    public string $agent_customer_id = '';
    public bool $is_active = true;

    // Delete Modal
    public bool $showDeleteModal = false;
    #[Locked]
    public ?int $deleting_vessel_id = null;
    public string $deleting_vessel_name = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Vessel::class);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingVesselTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedVesselType($value): void
    {
        $this->isCustomType = ($value === 'ADD_NEW');
        if ($this->isCustomType) {
            $this->custom_vessel_type = '';
        }
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->vessel_type_filter = '';
        $this->status_filter = '';
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->isEdit = false;
        $this->editing_vessel_id = null;

        $this->vessel_name = '';
        $this->imo_number = '';
        $this->call_sign = '';
        $this->flag_country = '';
        $this->vessel_type = 'CARGO';
        $this->isCustomType = false;
        $this->custom_vessel_type = '';
        $this->agent_customer_id = '';
        $this->is_active = true;

        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->resetValidation();
        $vessel = Vessel::findOrFail($id);

        $this->isEdit = true;
        $this->editing_vessel_id = $vessel->vessel_id;
        $this->vessel_name = $vessel->vessel_name;
        $this->imo_number = $vessel->imo_number ?? '';
        $this->call_sign = $vessel->call_sign ?? '';
        $this->flag_country = $vessel->flag_country ?? '';

        $dynamicTypes = Vessel::getDynamicTypes();
        if (! in_array($vessel->vessel_type, $dynamicTypes, true)) {
            $this->vessel_type = 'ADD_NEW';
            $this->isCustomType = true;
            $this->custom_vessel_type = $vessel->vessel_type;
        } else {
            $this->vessel_type = $vessel->vessel_type;
            $this->isCustomType = false;
            $this->custom_vessel_type = '';
        }

        $this->agent_customer_id = $vessel->agent_customer_id ? (string) $vessel->agent_customer_id : '';
        $this->is_active = (bool) $vessel->is_active;

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->saveVessel();
    }

    public function saveVessel(): void
    {
        $user = auth()->user();
        $requiredAction = $this->isEdit ? 'EDIT' : 'CREATE';
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', $requiredAction)) {
            $this->dispatch('notify', type: 'error', message: "You do not have permission to {$requiredAction} vessels.");
            return;
        }

        $imoValidation = 'nullable|string|max:50|unique:vessels,imo_number,' . ($this->editing_vessel_id ?? 'NULL') . ',vessel_id';

        $finalType = $this->vessel_type;
        if ($this->vessel_type === 'ADD_NEW' || $this->isCustomType) {
            $this->validate(['custom_vessel_type' => 'required|string|max:30']);
            $finalType = strtoupper(trim($this->custom_vessel_type));
        }
        $this->vessel_type = $finalType;

        $this->validate([
            'vessel_name' => 'required|string|max:150',
            'imo_number' => $imoValidation,
            'call_sign' => 'nullable|string|max:50',
            'flag_country' => 'nullable|string|max:100',
            'vessel_type' => 'required|string|max:30',
            'agent_customer_id' => 'nullable|exists:customers,customer_id',
            'is_active' => 'boolean',
        ]);

        $data = [
            'vessel_name' => trim($this->vessel_name),
            'imo_number' => trim($this->imo_number) ?: null,
            'call_sign' => trim($this->call_sign) ?: null,
            'flag_country' => trim($this->flag_country) ?: null,
            'vessel_type' => $this->vessel_type,
            'agent_customer_id' => $this->agent_customer_id ?: null,
            'is_active' => $this->is_active,
        ];

        if ($this->isEdit && $this->editing_vessel_id) {
            $vessel = Vessel::findOrFail($this->editing_vessel_id);
            $vessel->update($data);
            $msg = "Vessel '{$vessel->vessel_name}' updated successfully.";
        } else {
            $vessel = Vessel::create($data);
            $msg = "Vessel '{$vessel->vessel_name}' registered successfully.";
        }

        $this->closeModal();
        $this->dispatch('notify', type: 'success', message: $msg);
    }

    public function confirmDelete(int $id): void
    {
        $vessel = Vessel::findOrFail($id);
        $this->deleting_vessel_id = $vessel->vessel_id;
        $this->deleting_vessel_name = $vessel->vessel_name;
        $this->showDeleteModal = true;
    }

    public function deleteVessel(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'DELETE')) {
            $this->dispatch('notify', type: 'error', message: 'You do not have permission to delete vessels.');
            return;
        }

        $vessel = Vessel::findOrFail($this->deleting_vessel_id);

        if ($vessel->requisitions()->exists()) {
            $vessel->update(['is_active' => false]);
            $this->dispatch('notify', type: 'warning', message: "Vessel has requisitions; deactivated instead of deleting.");
        } else {
            $vessel->delete();
            $this->dispatch('notify', type: 'success', message: "Vessel deleted successfully.");
        }

        $this->showDeleteModal = false;
        $this->deleting_vessel_id = null;
        $this->deleting_vessel_name = '';
    }

    public function render()
    {
        $query = Vessel::with('agentCustomer');

        if ($this->search) {
            $term = trim($this->search);
            $query->where(function ($q) use ($term) {
                $q->where('vessel_name', 'like', "%{$term}%")
                  ->orWhere('imo_number', 'like', "%{$term}%")
                  ->orWhere('call_sign', 'like', "%{$term}%")
                  ->orWhereHas('agentCustomer', fn ($c) => $c->where('customer_name', 'like', "%{$term}%"));
            });
        }

        if ($this->vessel_type_filter) {
            $query->where('vessel_type', $this->vessel_type_filter);
        }

        if ($this->status_filter !== '') {
            $query->where('is_active', (bool) $this->status_filter);
        }

        $vessels = $query->orderBy('vessel_name')->paginate(15);
        $agents = Customer::where('is_active', true)->orderBy('customer_name')->get();
        $vesselTypes = Vessel::getDynamicTypes();

        return view('livewire.harbor.vessel-management', [
            'vessels' => $vessels,
            'agents' => $agents,
            'vesselTypes' => $vesselTypes,
        ])->layout('layouts.app');
    }
}
