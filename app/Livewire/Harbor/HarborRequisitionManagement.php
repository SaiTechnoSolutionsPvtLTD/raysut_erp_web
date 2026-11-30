<?php

namespace App\Livewire\Harbor;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\HarborRequisition;
use App\Models\Product;
use App\Models\Vessel;
use App\Services\HarborRequisitionService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class HarborRequisitionManagement extends Component
{
    use AuthorizesRequests, WithPagination;

    // Filters
    public string $search = '';
    public string $status_filter = '';
    public string $branch_filter = '';

    // Create / Edit Modal State
    public bool $showModal = false;
    public bool $isEdit = false;
    #[Locked]
    public ?int $editing_requisition_id = null;

    // Form Fields
    public string $vessel_id = '';
    public string $agent_customer_id = '';
    public string $branch_id = '';
    public string $port_name = 'Port of Salalah';
    public string $berth = '';
    public string $eta_date = '';
    public string $etd_date = '';
    public string $delivery_location = '';
    public string $remarks = '';

    // Line items: [['product_id' => ..., 'quantity' => 1, 'unit_price' => ..., 'vat_rate' => 0.0, 'line_total' => ...]]
    public array $items = [];

    // Computed live totals
    public float $subtotal = 0.0;
    public float $vat_total = 0.0;
    public float $grand_total = 0.0;

    // Rejection Modal State
    public bool $showRejectModal = false;
    #[Locked]
    public ?int $rejecting_requisition_id = null;
    public string $reject_reason = '';

    public function mount(): void
    {
        $this->authorize('viewAny', HarborRequisition::class);
        $this->eta_date = now()->addDays(2)->toDateString();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingBranchFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status_filter = '';
        $this->branch_filter = '';
        $this->resetPage();
    }

    public function updatedVesselId($val): void
    {
        if ($val) {
            $vessel = Vessel::find($val);
            if ($vessel && $vessel->agent_customer_id) {
                $this->agent_customer_id = (string) $vessel->agent_customer_id;
                $this->refreshItemPrices();
            }
        }
    }

    public function updatedAgentCustomerId($val): void
    {
        $this->refreshItemPrices();
    }

    public function updatedItems($value, $key): void
    {
        $parts = explode('.', $key);
        if (count($parts) === 2) {
            $index = (int) $parts[0];
            $field = $parts[1];

            if ($field === 'product_id') {
                $this->productSelected($index, $value);
            } else {
                $this->updateLineTotal($index);
            }
        }
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->isEdit = false;
        $this->editing_requisition_id = null;

        $harborBranches = Branch::where('branch_type', 'HARBOR')->where('is_active', true)->get();
        $defaultBranch = $harborBranches->first() ?? Branch::where('is_active', true)->first();

        $this->vessel_id = '';
        $this->agent_customer_id = '';
        $this->branch_id = $defaultBranch ? (string) $defaultBranch->branch_id : '';
        $this->port_name = 'Port of Salalah';
        $this->berth = '';
        $this->eta_date = now()->addDays(2)->toDateString();
        $this->etd_date = now()->addDays(4)->toDateString();
        $this->delivery_location = 'Berth Quay Side';
        $this->remarks = '';

        $this->items = [
            ['product_id' => '', 'quantity' => 1, 'unit_price' => 0.0, 'vat_rate' => 0.0, 'line_total' => 0.0],
        ];

        $this->calculateLiveTotals();
        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->resetValidation();
        $req = HarborRequisition::with('items')->findOrFail($id);

        if ($req->status !== 'DRAFT') {
            $this->dispatch('notify', type: 'error', message: "Only DRAFT requisitions can be edited. Current status: {$req->status}.");
            return;
        }

        $this->isEdit = true;
        $this->editing_requisition_id = $req->requisition_id;
        $this->vessel_id = (string) $req->vessel_id;
        $this->agent_customer_id = (string) $req->agent_customer_id;
        $this->branch_id = (string) $req->branch_id;
        $this->port_name = $req->port_name;
        $this->berth = $req->berth ?? '';
        $this->eta_date = $req->eta_date ? $req->eta_date->toDateString() : '';
        $this->etd_date = $req->etd_date ? $req->etd_date->toDateString() : '';
        $this->delivery_location = $req->delivery_location ?? '';
        $this->remarks = $req->remarks ?? '';

        $this->items = [];
        foreach ($req->items as $it) {
            $this->items[] = [
                'product_id' => (string) $it->product_id,
                'quantity' => (float) $it->quantity,
                'unit_price' => (float) $it->unit_price,
                'vat_rate' => (float) $it->vat_rate,
                'line_total' => (float) $it->line_total,
            ];
        }

        $this->calculateLiveTotals();
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
    }

    public function addItem(): void
    {
        $this->items[] = [
            'product_id' => '',
            'quantity' => 1,
            'unit_price' => 0.0,
            'vat_rate' => 0.0,
            'line_total' => 0.0,
        ];
    }

    public function removeItem(int $index): void
    {
        if (count($this->items) > 1) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
            $this->calculateLiveTotals();
        }
    }

    public function productSelected(int $index, $productId): void
    {
        if (! isset($this->items[$index])) {
            return;
        }

        $this->items[$index]['product_id'] = (string) $productId;

        if ($productId) {
            $agentId = $this->agent_customer_id ? (int) $this->agent_customer_id : null;
            $qty = (float) ($this->items[$index]['quantity'] ?? 1);
            $price = app(SalesOrderService::class)->resolveWholesalePrice((int) $productId, $qty, $agentId);
            $this->items[$index]['unit_price'] = $price;
        }

        $this->updateLineTotal($index);
    }

    public function updateLineTotal(int $index): void
    {
        if (! isset($this->items[$index])) {
            return;
        }

        $qty = (float) ($this->items[$index]['quantity'] ?? 0);
        $price = (float) ($this->items[$index]['unit_price'] ?? 0);
        $vatRate = (float) ($this->items[$index]['vat_rate'] ?? 0);

        $lineSubtotal = round($qty * $price, 3);
        $vat = round($lineSubtotal * ($vatRate / 100), 3);
        $this->items[$index]['line_total'] = round($lineSubtotal + $vat, 3);

        $this->calculateLiveTotals();
    }

    protected function refreshItemPrices(): void
    {
        $agentId = $this->agent_customer_id ? (int) $this->agent_customer_id : null;
        $salesOrderService = app(SalesOrderService::class);

        foreach ($this->items as $idx => $line) {
            if (! empty($line['product_id'])) {
                $qty = (float) ($line['quantity'] ?? 1);
                $this->items[$idx]['unit_price'] = $salesOrderService->resolveWholesalePrice((int) $line['product_id'], $qty, $agentId);
                $this->updateLineTotal($idx);
            }
        }
    }

    public function calculateLiveTotals(): void
    {
        $sub = 0.0;
        $vat = 0.0;

        foreach ($this->items as $it) {
            $qty = (float) ($it['quantity'] ?? 0);
            $price = (float) ($it['unit_price'] ?? 0);
            $rate = (float) ($it['vat_rate'] ?? 0);

            $lineSub = round($qty * $price, 3);
            $sub += $lineSub;
            $vat += round($lineSub * ($rate / 100), 3);
        }

        $this->subtotal = round($sub, 3);
        $this->vat_total = round($vat, 3);
        $this->grand_total = round($sub + $vat, 3);
    }

    public function saveRequisition(HarborRequisitionService $service): void
    {
        $user = auth()->user();
        $action = $this->isEdit ? 'EDIT' : 'CREATE';
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', $action)) {
            $this->dispatch('notify', type: 'error', message: "You do not have permission to {$action} harbor requisitions.");
            return;
        }

        $this->validate([
            'vessel_id' => 'required|exists:vessels,vessel_id',
            'agent_customer_id' => 'required|exists:customers,customer_id',
            'branch_id' => 'required|exists:branches,branch_id',
            'port_name' => 'required|string|max:100',
            'berth' => 'nullable|string|max:50',
            'eta_date' => 'required|date',
            'etd_date' => 'nullable|date|after_or_equal:eta_date',
            'delivery_location' => 'nullable|string|max:255',
            'remarks' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,product_id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0|max:100',
        ], [
            'items.*.product_id.required' => 'Please select a product for every line.',
            'items.*.quantity.integer' => 'Quantity must be a whole number.',
            'items.*.quantity.min' => 'Quantity must be at least 1.',
        ]);

        $data = [
            'vessel_id' => (int) $this->vessel_id,
            'agent_customer_id' => (int) $this->agent_customer_id,
            'branch_id' => (int) $this->branch_id,
            'port_name' => trim($this->port_name),
            'berth' => trim($this->berth) ?: null,
            'eta_date' => $this->eta_date,
            'etd_date' => $this->etd_date ?: null,
            'delivery_location' => trim($this->delivery_location) ?: null,
            'remarks' => trim($this->remarks) ?: null,
        ];

        try {
            if ($this->isEdit && $this->editing_requisition_id) {
                $req = HarborRequisition::findOrFail($this->editing_requisition_id);
                $service->update($req, $data, $this->items, $user);
                $msg = "Harbor Requisition {$req->requisition_no} updated successfully.";
            } else {
                $req = $service->create($data, $this->items, $user);
                $msg = "Harbor Requisition {$req->requisition_no} created successfully in DRAFT.";
            }

            $this->closeModal();
            $this->dispatch('notify', type: 'success', message: $msg);
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function submitRequisition(int $id, HarborRequisitionService $service): void
    {
        $user = auth()->user();
        try {
            $req = HarborRequisition::findOrFail($id);
            $service->submit($req, $user);
            $this->dispatch('notify', type: 'success', message: "Requisition {$req->requisition_no} submitted for approval.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function approveRequisition(int $id, HarborRequisitionService $service): void
    {
        $user = auth()->user();
        try {
            $req = HarborRequisition::findOrFail($id);
            $service->approve($req, $user);
            $this->dispatch('notify', type: 'success', message: "Requisition {$req->requisition_no} approved successfully.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function openRejectModal(int $id): void
    {
        $this->rejecting_requisition_id = $id;
        $this->reject_reason = '';
        $this->showRejectModal = true;
    }

    public function confirmReject(HarborRequisitionService $service): void
    {
        $user = auth()->user();
        if (empty(trim($this->reject_reason))) {
            $this->dispatch('notify', type: 'error', message: 'Rejection reason is required.');
            return;
        }

        try {
            $req = HarborRequisition::findOrFail($this->rejecting_requisition_id);
            $service->reject($req, $this->reject_reason, $user);
            $this->showRejectModal = false;
            $this->rejecting_requisition_id = null;
            $this->reject_reason = '';
            $this->dispatch('notify', type: 'warning', message: "Requisition {$req->requisition_no} rejected.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function cancelRequisition(int $id, HarborRequisitionService $service): void
    {
        $user = auth()->user();
        try {
            $req = HarborRequisition::findOrFail($id);
            $service->cancel($req, $user);
            $this->dispatch('notify', type: 'info', message: "Requisition {$req->requisition_no} cancelled.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        $query = HarborRequisition::with(['vessel', 'agentCustomer', 'branch', 'requestedBy', 'approvedBy', 'items']);

        if ($this->search) {
            $term = trim($this->search);
            $query->where(function ($q) use ($term) {
                $q->where('requisition_no', 'like', "%{$term}%")
                  ->orWhere('port_name', 'like', "%{$term}%")
                  ->orWhere('berth', 'like', "%{$term}%")
                  ->orWhereHas('vessel', fn ($v) => $v->where('vessel_name', 'like', "%{$term}%")->orWhere('imo_number', 'like', "%{$term}%"))
                  ->orWhereHas('agentCustomer', fn ($c) => $c->where('customer_name', 'like', "%{$term}%"));
            });
        }

        if ($this->status_filter) {
            $query->where('status', $this->status_filter);
        }

        if ($this->branch_filter) {
            $query->where('branch_id', $this->branch_filter);
        }

        $requisitions = $query->orderBy('requisition_id', 'desc')->paginate(15);

        $vessels = Vessel::where('is_active', true)->orderBy('vessel_name')->get();
        $agents = Customer::where('is_active', true)->orderBy('customer_name')->get();
        $harborBranches = Branch::where('branch_type', 'HARBOR')->where('is_active', true)->get();
        if ($harborBranches->isEmpty()) {
            $harborBranches = Branch::where('is_active', true)->get();
        }
        $products = Product::where('is_active', true)->orderBy('product_name')->get();

        return view('livewire.harbor.harbor-requisition-management', [
            'requisitions' => $requisitions,
            'vessels' => $vessels,
            'agents' => $agents,
            'branches' => $harborBranches,
            'products' => $products,
        ])->layout('layouts.app');
    }
}
