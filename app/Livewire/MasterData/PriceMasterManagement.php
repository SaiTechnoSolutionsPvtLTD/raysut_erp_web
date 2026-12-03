<?php

namespace App\Livewire\MasterData;

use App\Models\Customer;
use App\Models\CustomerPrice;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierPrice;
use App\Services\PriceMasterService;
use Exception;
use Livewire\Component;
use Livewire\WithPagination;

class PriceMasterManagement extends Component
{
    use WithPagination;

    // Active Tab: 'customer' or 'supplier'
    public string $active_tab = 'customer';

    // Filters
    public string $search = '';
    public string $party_filter = '';
    public string $product_filter = '';
    public string $status_filter = '';

    // Create / Edit Modal State
    public bool $showModal = false;
    public bool $isEdit = false;
    public ?int $editing_id = null;

    // Form fields
    public ?int $party_id = null;
    public ?int $product_id = null;
    public ?float $standard_unit_price = null;
    public $unit_price = '';
    public $min_quantity = 1;
    public string $currency_code = 'OMR';
    public string $effective_from = '';
    public ?string $effective_to = null;
    public bool $is_active = true;
    public string $notes = '';

    // Delete Modal State
    public bool $showItemDeleteModal = false;
    public string $itemToDeleteType = '';
    public int $itemToDeleteId = 0;
    public string $itemToDeleteName = '';

    public function mount(): void
    {
        $this->effective_from = now()->toDateString();
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['customer', 'supplier'])) {
            $this->active_tab = $tab;
            $this->resetFilters();
            $this->closeModal();
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingPartyFilter(): void
    {
        $this->resetPage();
    }

    public function updatingProductFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'party_filter', 'product_filter', 'status_filter']);
        $this->resetPage();
    }

    public function updatedPartyId($value): void
    {
        if ($this->active_tab === 'supplier' && ! empty($value)) {
            $supplier = Supplier::find($value);
            if ($supplier && $supplier->currency_code) {
                $this->currency_code = $supplier->currency_code;
            }
        }
    }

    public function updatedProductId($value): void
    {
        $this->loadStandardUnitPrice($value ? (int) $value : null);
    }

    protected function loadStandardUnitPrice(?int $productId): void
    {
        if (! $productId) {
            $this->standard_unit_price = null;
            return;
        }

        $product = Product::with('pricingTiers')->find($productId);
        if ($product) {
            $tier = $product->pricingTiers->firstWhere('price_tier', 'RETAIL')
                ?: $product->pricingTiers->firstWhere('price_tier', 'WHOLESALE')
                ?: $product->pricingTiers->first();
            $this->standard_unit_price = $tier ? (float) $tier->unit_price : 0.0;
        } else {
            $this->standard_unit_price = null;
        }
    }

    public function openCreateModal(): void
    {
        if (! auth()->user()?->hasPermission('Master Data', 'CREATE')) {
            abort(403, 'Unauthorized action: You do not have permission to create price master records.');
        }

        $this->resetValidation();
        $this->reset([
            'party_id',
            'product_id',
            'unit_price',
            'effective_to',
            'notes',
            'editing_id',
        ]);

        $this->min_quantity = 1;
        $this->currency_code = 'OMR';
        $this->effective_from = now()->toDateString();
        $this->standard_unit_price = null;
        $this->is_active = true;
        $this->isEdit = false;
        $this->showModal = true;
    }

    public function editPrice(int $id): void
    {
        if (! auth()->user()?->hasPermission('Master Data', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to edit price master records.');
        }

        $this->resetValidation();
        $this->editing_id = $id;
        $this->isEdit = true;

        if ($this->active_tab === 'customer') {
            $record = CustomerPrice::findOrFail($id);
            $this->party_id = $record->customer_id;
            $this->product_id = $record->product_id;
            $this->unit_price = (float) $record->unit_price;
            $this->min_quantity = (float) $record->min_quantity;
            $this->effective_from = $record->effective_from ? $record->effective_from->format('Y-m-d') : '';
            $this->effective_to = $record->effective_to ? $record->effective_to->format('Y-m-d') : null;
            $this->is_active = (bool) $record->is_active;
            $this->notes = $record->notes ?? '';
            $this->loadStandardUnitPrice($record->product_id);
        } else {
            $record = SupplierPrice::findOrFail($id);
            $this->party_id = $record->supplier_id;
            $this->product_id = $record->product_id;
            $this->unit_price = (float) $record->unit_price;
            $this->currency_code = $record->currency_code ?? 'OMR';
            $this->min_quantity = (float) $record->min_quantity;
            $this->effective_from = $record->effective_from ? $record->effective_from->format('Y-m-d') : '';
            $this->effective_to = $record->effective_to ? $record->effective_to->format('Y-m-d') : null;
            $this->is_active = (bool) $record->is_active;
            $this->notes = $record->notes ?? '';
            $this->loadStandardUnitPrice($record->product_id);
        }

        $this->showModal = true;
    }

    public function savePrice(PriceMasterService $priceMasterService): void
    {
        $rules = [
            'party_id' => [
                'required',
                'integer',
                $this->active_tab === 'customer' ? 'exists:customers,customer_id' : 'exists:suppliers,supplier_id',
            ],
            'product_id' => ['required', 'integer', 'exists:products,product_id'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'min_quantity' => ['required', 'integer', 'min:1'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];

        if ($this->active_tab === 'supplier') {
            $rules['currency_code'] = ['required', 'string', 'size:3'];
        }

        $this->validate($rules);

        if ($this->active_tab === 'customer') {
            $customer = Customer::find($this->party_id);
            if (! $customer || ! in_array(strtoupper((string) $customer->customer_type), PriceMasterService::ELIGIBLE_CUSTOMER_TYPES, true)) {
                $this->addError('party_id', 'Customer pricing is only permitted for WHOLESALE, DUTY_FREE, and CORPORATE customers.');
                return;
            }
        }

        // Check for overlapping rows with same party, product, and min_quantity
        $hasOverlap = $this->active_tab === 'customer'
            ? $priceMasterService->hasCustomerOverlap(
                (int) $this->party_id,
                (int) $this->product_id,
                (float) $this->min_quantity,
                $this->effective_from,
                $this->effective_to ?: null,
                $this->isEdit ? $this->editing_id : null
            )
            : $priceMasterService->hasSupplierOverlap(
                (int) $this->party_id,
                (int) $this->product_id,
                (float) $this->min_quantity,
                $this->effective_from,
                $this->effective_to ?: null,
                $this->isEdit ? $this->editing_id : null
            );

        if ($hasOverlap) {
            $this->addError('effective_from', 'An overlapping price already exists for this party, product, and minimum quantity in the specified date range.');
            return;
        }

        try {
            if ($this->active_tab === 'customer') {
                if ($this->isEdit && $this->editing_id) {
                    $record = CustomerPrice::findOrFail($this->editing_id);
                    $record->update([
                        'customer_id' => $this->party_id,
                        'product_id' => $this->product_id,
                        'unit_price' => $this->unit_price,
                        'min_quantity' => $this->min_quantity,
                        'effective_from' => $this->effective_from,
                        'effective_to' => $this->effective_to ?: null,
                        'is_active' => $this->is_active,
                        'notes' => $this->notes,
                    ]);
                    $msg = 'Customer price updated successfully.';
                } else {
                    CustomerPrice::create([
                        'customer_id' => $this->party_id,
                        'product_id' => $this->product_id,
                        'unit_price' => $this->unit_price,
                        'min_quantity' => $this->min_quantity,
                        'effective_from' => $this->effective_from,
                        'effective_to' => $this->effective_to ?: null,
                        'is_active' => $this->is_active,
                        'notes' => $this->notes,
                    ]);
                    $msg = 'Customer price created successfully.';
                }
            } else {
                if ($this->isEdit && $this->editing_id) {
                    $record = SupplierPrice::findOrFail($this->editing_id);
                    $record->update([
                        'supplier_id' => $this->party_id,
                        'product_id' => $this->product_id,
                        'unit_price' => $this->unit_price,
                        'currency_code' => strtoupper($this->currency_code),
                        'min_quantity' => $this->min_quantity,
                        'effective_from' => $this->effective_from,
                        'effective_to' => $this->effective_to ?: null,
                        'is_active' => $this->is_active,
                        'notes' => $this->notes,
                    ]);
                    $msg = 'Supplier price updated successfully.';
                } else {
                    SupplierPrice::create([
                        'supplier_id' => $this->party_id,
                        'product_id' => $this->product_id,
                        'unit_price' => $this->unit_price,
                        'currency_code' => strtoupper($this->currency_code),
                        'min_quantity' => $this->min_quantity,
                        'effective_from' => $this->effective_from,
                        'effective_to' => $this->effective_to ?: null,
                        'is_active' => $this->is_active,
                        'notes' => $this->notes,
                    ]);
                    $msg = 'Supplier price created successfully.';
                }
            }

            $this->closeModal();
            $this->dispatch('notify', type: 'success', title: 'Price Master Saved', message: $msg);
        } catch (Exception $e) {
            $this->dispatch('notify', type: 'error', title: 'Save Failed', message: $e->getMessage());
        }
    }

    public function toggleStatus(int $id): void
    {
        if (! auth()->user()?->hasPermission('Master Data', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to edit price master records.');
        }

        if ($this->active_tab === 'customer') {
            $record = CustomerPrice::findOrFail($id);
            $record->is_active = ! $record->is_active;
            $record->save();
            $state = $record->is_active ? 'activated' : 'deactivated';
            $this->dispatch('notify', type: 'info', title: 'Status Changed', message: "Customer price has been {$state}.");
        } else {
            $record = SupplierPrice::findOrFail($id);
            $record->is_active = ! $record->is_active;
            $record->save();
            $state = $record->is_active ? 'activated' : 'deactivated';
            $this->dispatch('notify', type: 'info', title: 'Status Changed', message: "Supplier price has been {$state}.");
        }
    }

    public function confirmDelete(int $id, string $name): void
    {
        if (! auth()->user()?->hasPermission('Master Data', 'DELETE')) {
            abort(403, 'Unauthorized action: You do not have permission to delete price master records.');
        }

        $this->itemToDeleteType = $this->active_tab === 'customer' ? 'Customer Price' : 'Supplier Price';
        $this->itemToDeleteId = $id;
        $this->itemToDeleteName = $name;
        $this->showItemDeleteModal = true;
    }

    public function executeDeleteItem(): void
    {
        if (! auth()->user()?->hasPermission('Master Data', 'DELETE')) {
            abort(403, 'Unauthorized action: You do not have permission to delete price master records.');
        }

        if ($this->itemToDeleteId) {
            if ($this->active_tab === 'customer') {
                $record = CustomerPrice::find($this->itemToDeleteId);
                if ($record) {
                    $record->delete();
                }
            } else {
                $record = SupplierPrice::find($this->itemToDeleteId);
                if ($record) {
                    $record->delete();
                }
            }
            $this->dispatch('notify', type: 'warning', title: 'Record Deleted', message: "{$this->itemToDeleteType} deleted successfully.");
        }

        $this->showItemDeleteModal = false;
        $this->reset(['itemToDeleteId', 'itemToDeleteType', 'itemToDeleteName']);
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
        $this->reset([
            'party_id',
            'product_id',
            'unit_price',
            'effective_to',
            'notes',
            'editing_id',
        ]);
        $this->isEdit = false;
    }

    public function render()
    {
        $products = Product::where('is_active', true)->orderBy('product_name')->get();
        $customers = Customer::where('is_active', true)
            ->whereIn('customer_type', PriceMasterService::ELIGIBLE_CUSTOMER_TYPES)
            ->orderBy('customer_name')
            ->get();
        $suppliers = Supplier::where('is_active', true)->orderBy('supplier_name')->get();

        if ($this->active_tab === 'customer') {
            $query = CustomerPrice::with(['customer', 'product.pricingTiers']);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->whereHas('customer', function ($c) {
                        $c->where('customer_name', 'like', '%' . $this->search . '%')
                          ->orWhere('customer_code', 'like', '%' . $this->search . '%');
                    })->orWhereHas('product', function ($p) {
                        $p->where('product_name', 'like', '%' . $this->search . '%')
                          ->orWhere('sku_code', 'like', '%' . $this->search . '%');
                    });
                });
            }

            if ($this->party_filter) {
                $query->where('customer_id', $this->party_filter);
            }

            if ($this->product_filter) {
                $query->where('product_id', $this->product_filter);
            }

            if ($this->status_filter !== '') {
                $query->where('is_active', $this->status_filter === 'active');
            }

            $prices = $query->orderBy('customer_price_id', 'desc')->paginate(15);
        } else {
            $query = SupplierPrice::with(['supplier', 'product']);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->whereHas('supplier', function ($s) {
                        $s->where('supplier_name', 'like', '%' . $this->search . '%')
                          ->orWhere('supplier_code', 'like', '%' . $this->search . '%');
                    })->orWhereHas('product', function ($p) {
                        $p->where('product_name', 'like', '%' . $this->search . '%')
                          ->orWhere('sku_code', 'like', '%' . $this->search . '%');
                    });
                });
            }

            if ($this->party_filter) {
                $query->where('supplier_id', $this->party_filter);
            }

            if ($this->product_filter) {
                $query->where('product_id', $this->product_filter);
            }

            if ($this->status_filter !== '') {
                $query->where('is_active', $this->status_filter === 'active');
            }

            $prices = $query->orderBy('supplier_price_id', 'desc')->paginate(15);
        }

        return view('livewire.master-data.price-master-management', [
            'prices' => $prices,
            'products' => $products,
            'customers' => $customers,
            'suppliers' => $suppliers,
        ])->layout('layouts.app');
    }
}

