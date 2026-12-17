<?php

namespace App\Livewire\Sales\Wholesale;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Services\CreditService;
use App\Services\SalesOrderService;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class SalesOrderManagement extends Component
{
    use AuthorizesRequests, WithPagination;

    // Filters
    public string $search = '';
    public string $status_filter = '';
    public string $branch_filter = '';
    public string $date_from = '';
    public string $date_to = '';

    // Modal state (create)
    public bool $showModal = false;
    public bool $isEdit = false;
    public ?int $order_id = null;
    public ?string $so_no = null;

    // Form fields
    public ?int $customer_id = null;
    public ?int $branch_id = null;
    public ?int $warehouse_id = null;
    public ?int $payment_terms_days = 30;
    public string $notes = '';

    // Dynamic line items
    public array $items = [];

    // Packing Charge & VAT
    public $packing_charge = 0.0;
    public bool $is_packing_manual = false;
    public $packing_vat_rate = 5.0;
    public float $packing_vat_amount = 0.0;
    public string $payment_term_name = '';

    // Customer Credit & Standing Panel
    public float $customer_outstanding = 0.0;
    public float $customer_credit_limit = 0.0;
    public float $customer_available_credit = 0.0;
    public bool $customer_has_overdue = false;

    // Totals
    public float $subtotal = 0.0;
    public float $vat_total = 0.0;
    public float $grand_total = 0.0;

    // Confirm / Override Modal
    public bool $showConfirmModal = false;
    public ?int $confirmOrderId = null;
    public ?SalesOrder $confirmOrder = null;
    public ?array $creditCheckResult = null;
    public bool $requiresOverride = false;
    public string $overrideReason = '';

    // Cancel modal
    public bool $showCancelModal = false;
    public ?int $cancelOrderId = null;

    // Delete modal
    public bool $showItemDeleteModal = false;
    public string $itemToDeleteType = 'Sales Order';
    public ?int $itemToDeleteId = null;
    public string $itemToDeleteName = '';

    protected function rules(): array
    {
        return [
            'customer_id' => ['required', 'exists:customers,customer_id'],
            'branch_id' => ['required', 'exists:branches,branch_id'],
            'warehouse_id' => [
                'required',
                Rule::exists('warehouses', 'warehouse_id')->where(function ($query) {
                    $query->where('is_active', true)
                          ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED');
                }),
            ],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'packing_charge' => ['nullable', 'numeric', 'min:0'],
            'packing_vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,product_id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.vat_rate' => ['nullable', 'numeric', 'min:0'],
            'items.*.uom_id' => ['nullable', 'exists:uom,uom_id'],
            'items.*.entered_uom_id' => ['nullable', 'exists:uom,uom_id'],
            'items.*.entered_quantity' => ['nullable', 'numeric', 'min:1'],
            'items.*.entered_unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.conversion_factor' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function mount(): void
    {
        $user = auth()->user();
        if ($user && ! ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin'))) {
            $this->branch_id = $user->default_branch_id;
        }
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

    public function updatingDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatingDateTo(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status_filter', 'branch_filter', 'date_from', 'date_to']);
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        try {
            $this->authorize('create', SalesOrder::class);

            $user = auth()->user();
            $this->resetValidation();
            $this->reset(['order_id', 'so_no', 'customer_id', 'notes', 'packing_charge', 'is_packing_manual', 'packing_vat_amount', 'payment_term_name', 'customer_outstanding', 'customer_credit_limit', 'customer_available_credit', 'customer_has_overdue']);
            $this->isEdit = false;
            $this->payment_terms_days = 30;
            $this->packing_vat_rate = 5.0;

            if ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin')) {
                $this->branch_id = session('active_branch_id') ?: Branch::where('is_active', true)->value('branch_id');
            } else {
                $this->branch_id = $user->default_branch_id;
            }

            // Set default non-bonded wholesale warehouse for selected branch
            $this->updateWarehousesForBranch();

            $this->items = [];
            $this->addItem();
            $this->showModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to create sales orders.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function updatedBranchId(): void
    {
        $this->updateWarehousesForBranch();
    }

    protected function updateWarehousesForBranch(): void
    {
        if ($this->branch_id) {
            $firstWh = Warehouse::where('branch_id', $this->branch_id)
                ->where('is_active', true)
                ->whereIn('sales_channel', ['WHOLESALE', 'ALL'])
                ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                ->first();

            if (! $firstWh) {
                $firstWh = Warehouse::where('branch_id', $this->branch_id)
                    ->where('is_active', true)
                    ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                    ->first();
            }

            $this->warehouse_id = $firstWh?->warehouse_id;
        }
    }

    protected function loadCustomerSummary(?int $customerId, bool $applyTerms = true): void
    {
        if ($customerId) {
            $cust = Customer::with('paymentTerm')->find($customerId);
            if ($cust) {
                if ($applyTerms && $cust->payment_terms_days !== null) {
                    $this->payment_terms_days = (int) $cust->payment_terms_days;
                }
                $this->payment_term_name = $cust->paymentTerm?->term_name ?? ($cust->paymentTerm?->term_code ?? ($cust->payment_terms_days !== null ? "{$cust->payment_terms_days} Days" : ''));

                $creditService = app(CreditService::class);
                $this->customer_outstanding = $creditService->getOutstandingBalance($cust);
                $this->customer_credit_limit = (float) $cust->getEffectiveCreditLimit();
                $this->customer_available_credit = max(0.0, round($this->customer_credit_limit - $this->customer_outstanding, 3));
                $this->customer_has_overdue = $creditService->hasOverdueInvoices($cust);
                return;
            }
        }

        $this->payment_term_name = '';
        $this->customer_outstanding = 0.0;
        $this->customer_credit_limit = 0.0;
        $this->customer_available_credit = 0.0;
        $this->customer_has_overdue = false;
    }

    public function updatedCustomerId($val): void
    {
        $this->loadCustomerSummary($val ? (int) $val : null, true);

        foreach ($this->items as $idx => $item) {
            if (! empty($item['product_id']) && ($item['price_source'] ?? '') !== 'MANUAL') {
                $this->resolveLinePrice($idx, (int) $item['product_id'], max(1.0, (float) ($item['quantity'] ?? 0)));
                $basePrice = (float) ($this->items[$idx]['unit_price'] ?? 0.0);
                $factor = (float) ($item['conversion_factor'] ?? 1.0);
                if ($factor > 1.0) {
                    $this->items[$idx]['entered_unit_price'] = round($basePrice * $factor, 3);
                    $this->items[$idx]['unit_price'] = round($basePrice, 6);
                } else {
                    $this->items[$idx]['entered_unit_price'] = round($basePrice, 3);
                    $this->items[$idx]['unit_price'] = round($basePrice, 6);
                }
                $this->calculateLine($idx);
            }
        }
    }

    public function getCanOverridePackingProperty(): bool
    {
        return app(\App\Services\LandedCostService::class)->canOverridePacking(auth()->user());
    }

    public function getPackingBreakdownProperty(): array
    {
        return app(\App\Services\LandedCostService::class)->calculatePackingBreakdown($this->items);
    }

    public function updatedPackingCharge($val): void
    {
        if (! $this->canOverridePacking) {
            $this->is_packing_manual = false;
            $this->recalculateTotals();
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: 'You do not have permission to manually override packing charges.');
            return;
        }

        $this->packing_charge = ($val === '' || $val === null) ? 0.0 : round((float) $val, 3);
        $this->is_packing_manual = true;
        $this->recalculateTotals();
    }

    public function updatedIsPackingManual($val): void
    {
        if ($val && ! $this->canOverridePacking) {
            $this->is_packing_manual = false;
            $this->recalculateTotals();
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: 'You do not have permission to manually override packing charges.');
            return;
        }

        if (! $val) {
            $this->recalculateTotals();
        }
    }

    public function updatedPackingVatRate($val): void
    {
        $this->packing_vat_rate = ($val === '' || $val === null) ? 0.0 : (float) $val;
        $this->recalculateTotals();
    }

    public function addItem(): void
    {
        $this->items[] = [
            'product_id' => '',
            'product_name' => '',
            'sku_code' => '',
            'entered_uom_id' => null,
            'entered_quantity' => '',
            'conversion_factor' => 1.000000,
            'quantity' => 0,
            'unit_price' => 0.0,
            'entered_unit_price' => 0.0,
            'price_source' => 'TIER',
            'vat_rate' => 5.0,
            'uom_id' => null,
            'uom_code' => '',
            'breakdown_formatted' => '',
            'available_units' => [],
            'line_subtotal' => 0.0,
            'line_vat' => 0.0,
            'line_total' => 0.0,
        ];
        $this->recalculateTotals();
    }

    public function removeItem(int $index): void
    {
        if (isset($this->items[$index])) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
            $this->recalculateTotals();
        }
    }

    protected function resolveLinePrice(int $index, ?int $productId = null, ?float $qty = null, bool $force = false): void
    {
        if (! isset($this->items[$index])) return;

        $prodId = (int) ($productId ?? $this->items[$index]['product_id']);
        if (! $prodId) return;

        $quantity = (float) ($qty ?? $this->items[$index]['quantity'] ?? 1.0);
        $currentSource = $this->items[$index]['price_source'] ?? 'TIER';

        if ($currentSource === 'MANUAL' && ! $force) {
            return;
        }

        $customerId = $this->customer_id ? (int) $this->customer_id : null;
        $date = now()->toDateString();
        $priceService = app(\App\Services\PriceMasterService::class);

        $customerPrice = $customerId ? $priceService->customerPrice($customerId, $prodId, $quantity, $date) : null;

        if ($customerPrice !== null) {
            $this->items[$index]['unit_price'] = (float) $customerPrice;
            $this->items[$index]['price_source'] = 'CUSTOMER';
        } else {
            $product = Product::with('pricingTiers')->find($prodId);
            $wholesaleTier = $product?->pricingTiers
                ->where('price_tier', 'WHOLESALE')
                ->where('min_quantity', '<=', $quantity)
                ->sortByDesc('min_quantity')
                ->first()
                ?? $product?->pricingTiers->firstWhere('price_tier', 'WHOLESALE')
                ?? $product?->pricingTiers->firstWhere('tier_name', 'WHOLESALE');

            if ($wholesaleTier) {
                $this->items[$index]['unit_price'] = (float) $wholesaleTier->unit_price;
            } else {
                $retailTier = $product?->pricingTiers->firstWhere('price_tier', 'RETAIL')
                    ?? $product?->pricingTiers->firstWhere('tier_name', 'RETAIL');
                $this->items[$index]['unit_price'] = (float) ($retailTier?->unit_price ?? 0.0);
            }
            $this->items[$index]['price_source'] = 'TIER';
        }
    }

    public function updatedItemProduct(int $index, $productId): void
    {
        if (! isset($this->items[$index])) return;

        if (empty($productId)) {
            $this->items[$index] = [
                'product_id' => '',
                'product_name' => '',
                'sku_code' => '',
                'entered_uom_id' => null,
                'entered_quantity' => '',
                'conversion_factor' => 1.000000,
                'quantity' => 0,
                'unit_price' => 0.0,
                'entered_unit_price' => 0.0,
                'price_source' => 'TIER',
                'vat_rate' => 5.0,
                'uom_id' => null,
                'uom_code' => '',
                'breakdown_formatted' => '',
                'available_units' => [],
                'line_subtotal' => 0.0,
                'line_vat' => 0.0,
                'line_total' => 0.0,
            ];
            $this->recalculateTotals();
            return;
        }

        $product = Product::with(['taxRate', 'uom', 'pricingTiers', 'baseUom', 'defaultUom'])->find($productId);
        if ($product) {
            $uomService = app(\App\Services\UomConversionService::class);
            $units = $uomService->getAvailableUnits($product);
            $this->items[$index]['available_units'] = $units;

            // Default to the base UOM ("eaches", e.g. Bottle/Can); Carton stays selectable in available_units.
            $defaultUnit = null;
            foreach ($units as $u) {
                if (! empty($u['is_base']) || (int) $u['uom_id'] === (int) $product->base_uom_id) {
                    $defaultUnit = $u;
                    break;
                }
            }
            if (! $defaultUnit && ! empty($units)) {
                $defaultUnit = $units[0];
            }

            $factor = $defaultUnit ? (float) $defaultUnit['conversion_factor'] : 1.0;
            $uomId = $defaultUnit ? $defaultUnit['uom_id'] : $product->base_uom_id;

            $this->items[$index]['product_id'] = $product->product_id;
            $this->items[$index]['product_name'] = $product->product_name;
            $this->items[$index]['sku_code'] = $product->sku_code;
            $this->items[$index]['uom_id'] = $product->base_uom_id;
            $this->items[$index]['uom_code'] = $product->uom?->uom_code ?? 'PCS';
            $this->items[$index]['entered_uom_id'] = $uomId;
            $this->items[$index]['conversion_factor'] = $factor;

            // Leave Qty empty on product selection; user must explicitly enter a quantity > 0.
            $this->items[$index]['entered_quantity'] = '';
            $this->items[$index]['quantity'] = 0;

            $this->items[$index]['vat_rate'] = (float) ($product->taxRate?->rate_percent ?? $product->taxRate?->rate_percentage ?? 5.0);

            // Unit price from PriceMasterService or wholesale tier
            $this->resolveLinePrice($index, (int) $productId, 1.0, force: true);

            $basePrice = (float) ($this->items[$index]['unit_price'] ?? 0.0);
            if ($factor > 1.0) {
                $cartonPrice = round($basePrice * $factor, 3);
                $this->items[$index]['entered_unit_price'] = $cartonPrice;
                $this->items[$index]['unit_price'] = $factor > 0 ? round($cartonPrice / $factor, 6) : $basePrice;
            } else {
                $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                $this->items[$index]['unit_price'] = round($basePrice, 6);
            }

            $this->items[$index]['breakdown_formatted'] = '';

            $this->calculateLine($index);
        }
    }

    public function updatedItems($value, $key): void
    {
        $parts = explode('.', $key);
        if (count($parts) >= 2) {
            $index = (int) $parts[0];
            $field = $parts[1];

            if (! isset($this->items[$index])) return;

            $uomService = app(\App\Services\UomConversionService::class);

            if ($field === 'product_id') {
                $this->updatedItemProduct($index, $value);
            } elseif ($field === 'entered_uom_id') {
                $productId = (int) ($this->items[$index]['product_id'] ?? 0);
                if ($productId) {
                    $units = $this->items[$index]['available_units'] ?? [];
                    if (empty($units)) {
                        $units = $uomService->getAvailableUnits($productId);
                        $this->items[$index]['available_units'] = $units;
                    }

                    $oldFactor = (float) ($this->items[$index]['conversion_factor'] ?? 1.0);
                    $oldPrice = (float) ($this->items[$index]['entered_unit_price'] ?? 0);
                    $rawQty = $this->items[$index]['entered_quantity'] ?? '';
                    $hasQty = $rawQty !== '' && $rawQty !== null && (float) $rawQty > 0;
                    $oldQty = $hasQty ? (float) $rawQty : 0.0;

                    $matched = null;
                    foreach ($units as $u) {
                        if ($u['uom_id'] === (int) $value) {
                            $matched = $u;
                            break;
                        }
                    }

                    $newFactor = $matched ? (float) $matched['conversion_factor'] : 1.0;
                    if ($newFactor <= 0) {
                        $newFactor = 1.0;
                    }
                    $this->items[$index]['conversion_factor'] = $newFactor;
                    $this->items[$index]['entered_uom_id'] = (int) $value;

                    // Switching unit converts displayed price and entered quantity so line total is preserved
                    if (! $hasQty) {
                        $newQty = '';
                        $newPrice = $oldFactor != $newFactor && $oldFactor > 0
                            ? round(($oldPrice / $oldFactor) * $newFactor, 3)
                            : $oldPrice;
                    } elseif ($oldFactor > 1.0 && $newFactor == 1.0) {
                        // Carton to Base
                        $newQty = (int) round($oldQty * $oldFactor);
                        $newPrice = $oldFactor > 0 ? round($oldPrice / $oldFactor, 3) : $oldPrice;
                    } elseif ($oldFactor == 1.0 && $newFactor > 1.0) {
                        // Base to Carton
                        $newQty = $newFactor > 0 ? max(1, (int) round($oldQty / $newFactor)) : (int) $oldQty;
                        $newPrice = round($oldPrice * $newFactor, 3);
                    } else {
                        $newQty = (int) round($oldQty);
                        $newPrice = $oldPrice;
                    }

                    $this->items[$index]['entered_quantity'] = $newQty;
                    $this->items[$index]['entered_unit_price'] = $newPrice;

                    $baseQty = $hasQty ? (int) round((float) $newQty * $newFactor) : 0;
                    $this->items[$index]['quantity'] = $baseQty;
                    $this->items[$index]['unit_price'] = $newFactor > 0 ? round($newPrice / $newFactor, 6) : $newPrice;

                    if (($this->items[$index]['price_source'] ?? '') !== 'MANUAL') {
                        $this->resolveLinePrice($index, $productId, max(1.0, (float) $baseQty));
                        $basePrice = (float) ($this->items[$index]['unit_price'] ?? 0.0);
                        if ($newFactor > 1.0) {
                            $this->items[$index]['entered_unit_price'] = round($basePrice * $newFactor, 3);
                            $this->items[$index]['unit_price'] = round($basePrice, 6);
                        } else {
                            $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                            $this->items[$index]['unit_price'] = round($basePrice, 6);
                        }
                    }

                    if ($baseQty > 0) {
                        $bd = $uomService->breakdown($baseQty, $productId);
                        $this->items[$index]['breakdown_formatted'] = $bd['formatted'] ?? '';
                    } else {
                        $this->items[$index]['breakdown_formatted'] = '';
                    }

                    $this->calculateLine($index);
                }
            } elseif ($field === 'entered_quantity') {
                $productId = (int) ($this->items[$index]['product_id'] ?? 0);
                $factor = (float) ($this->items[$index]['conversion_factor'] ?? 1.0);
                $isEmpty = $value === '' || $value === null;
                $enteredQty = $isEmpty ? 0.0 : (float) $value;
                $baseQty = $enteredQty > 0 ? (int) round($enteredQty * $factor) : 0;
                $this->items[$index]['entered_quantity'] = $isEmpty ? '' : (int) round($enteredQty);
                $this->items[$index]['quantity'] = $baseQty;

                if ($productId && ($this->items[$index]['price_source'] ?? '') !== 'MANUAL') {
                    $this->resolveLinePrice($index, $productId, max(1.0, (float) $baseQty));
                    $basePrice = (float) ($this->items[$index]['unit_price'] ?? 0.0);
                    if ($factor > 1.0) {
                        $this->items[$index]['entered_unit_price'] = round($basePrice * $factor, 3);
                        $this->items[$index]['unit_price'] = round($basePrice, 6);
                    } else {
                        $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                        $this->items[$index]['unit_price'] = round($basePrice, 6);
                    }
                }

                if ($productId && $baseQty > 0) {
                    $bd = $uomService->breakdown($baseQty, $productId);
                    $this->items[$index]['breakdown_formatted'] = $bd['formatted'] ?? '';
                } else {
                    $this->items[$index]['breakdown_formatted'] = '';
                }

                $this->calculateLine($index);
            } elseif ($field === 'entered_unit_price') {
                $price = ($value === '' || $value === null) ? 0.0 : round((float) $value, 3);
                $factor = (float) ($this->items[$index]['conversion_factor'] ?? 1.0);
                $this->items[$index]['entered_unit_price'] = $price;
                $this->items[$index]['price_source'] = 'MANUAL';
                if ($factor > 1.0) {
                    $this->items[$index]['unit_price'] = $factor > 0 ? round($price / $factor, 6) : 0.0;
                } else {
                    $this->items[$index]['unit_price'] = round($price, 6);
                }
                $this->calculateLine($index);
            } elseif ($field === 'unit_price') {
                $this->items[$index]['price_source'] = 'MANUAL';
                $factor = (float) ($this->items[$index]['conversion_factor'] ?? 1.0);
                $basePrice = (float) $value;
                $this->items[$index]['unit_price'] = round($basePrice, 6);
                if ($factor > 1.0) {
                    $this->items[$index]['entered_unit_price'] = round($basePrice * $factor, 3);
                } else {
                    $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                }
                $this->calculateLine($index);
            } elseif ($field === 'quantity') {
                $factor = (float) ($this->items[$index]['conversion_factor'] ?? 1.0);
                $baseQty = (float) $value;
                $this->items[$index]['quantity'] = (int) round($baseQty);
                $this->items[$index]['entered_quantity'] = $factor > 0 ? max(1, (int) round($baseQty / $factor)) : (int) $baseQty;
                if (($this->items[$index]['price_source'] ?? '') !== 'MANUAL') {
                    $this->resolveLinePrice($index, null, (float) $baseQty);
                    $basePrice = (float) ($this->items[$index]['unit_price'] ?? 0.0);
                    if ($factor > 1.0) {
                        $this->items[$index]['entered_unit_price'] = round($basePrice * $factor, 3);
                        $this->items[$index]['unit_price'] = round($basePrice, 6);
                    } else {
                        $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                        $this->items[$index]['unit_price'] = round($basePrice, 6);
                    }
                }
                $productId = (int) ($this->items[$index]['product_id'] ?? 0);
                if ($productId) {
                    $bd = $uomService->breakdown((int) round($baseQty), $productId);
                    $this->items[$index]['breakdown_formatted'] = $bd['formatted'] ?? '';
                }
                $this->calculateLine($index);
            } elseif ($field === 'vat_rate') {
                $this->calculateLine($index);
            }
        }
    }

    protected function calculateLine(int $index): void
    {
        if (! isset($this->items[$index])) return;

        $enteredQty = (float) ($this->items[$index]['entered_quantity'] ?? 0);
        $enteredPrice = (float) ($this->items[$index]['entered_unit_price'] ?? 0);

        if ($enteredQty > 0 && $enteredPrice > 0) {
            $lineSubtotal = round($enteredQty * $enteredPrice, 3);
        } else {
            $qty = (float) ($this->items[$index]['quantity'] ?? 0);
            $price = (float) ($this->items[$index]['unit_price'] ?? 0);
            $lineSubtotal = round($qty * $price, 3);
        }

        $vatRate = (float) ($this->items[$index]['vat_rate'] ?? 0);
        $lineVat = round($lineSubtotal * ($vatRate / 100), 3);
        $lineTotal = round($lineSubtotal + $lineVat, 3);

        $this->items[$index]['line_subtotal'] = $lineSubtotal;
        $this->items[$index]['line_vat'] = $lineVat;
        $this->items[$index]['line_total'] = $lineTotal;

        $this->recalculateTotals();
    }

    protected function recalculateTotals(): void
    {
        $sub = 0.0;
        $vat = 0.0;

        foreach ($this->items as $item) {
            $sub += (float) ($item['line_subtotal'] ?? 0);
            $vat += (float) ($item['line_vat'] ?? 0);
        }

        $this->subtotal = round($sub, 3);
        $packing = (float) ($this->packing_charge ?? 0);

        // Auto packing: recalculate from product carton rates unless manually overridden
        if (! $this->is_packing_manual) {
            /** @var \App\Services\LandedCostService $lcs */
            $lcs = app(\App\Services\LandedCostService::class);
            $auto = count($this->items) > 0 ? $lcs->autoPackingChargeFromItems($this->items) : 0.0;
            $this->packing_charge = $auto;
            $packing = $auto;
        }

        $pVatRate = (float) ($this->packing_vat_rate ?? 0);
        $this->packing_vat_amount = round($packing * ($pVatRate / 100), 3);
        $this->vat_total = round($vat + $this->packing_vat_amount, 3);
        $this->grand_total = round($this->subtotal + $packing + $this->vat_total, 3);
    }

    public function editOrder(int $id): void
    {
        try {
            $order = SalesOrder::with(['items.product.uom', 'items.product.baseUom', 'items.uom', 'customer.paymentTerm'])->findOrFail($id);
            $this->authorize('update', $order);

            if ($order->status !== 'DRAFT') {
                $err = "Sales Order {$order->so_no} is {$order->status} and cannot be edited. Only DRAFT sales orders can be edited.";
                session()->flash('error', $err);
                $this->dispatch('notify', type: 'error', title: 'Cannot Edit', message: $err);
                return;
            }

            $this->resetValidation();
            $this->order_id = $order->order_id;
            $this->so_no = $order->so_no;
            $this->customer_id = $order->customer_id;
            $this->branch_id = $order->branch_id;
            $this->warehouse_id = $order->warehouse_id;
            $this->payment_terms_days = $order->payment_terms_days;
            $this->packing_charge = (float) ($order->packing_charge ?? 0);
            $this->is_packing_manual = (bool) ($order->is_packing_manual ?? false);
            $this->packing_vat_rate = (float) ($order->packing_vat_rate ?? 5.0);
            $this->packing_vat_amount = (float) ($order->packing_vat_amount ?? 0);
            $this->notes = $order->notes ?? '';
            $this->isEdit = true;

            $this->loadCustomerSummary($order->customer_id, false);

            $uomService = app(\App\Services\UomConversionService::class);
            $this->items = [];
            foreach ($order->items as $item) {
                $product = $item->product;
                $units = $product ? $uomService->getAvailableUnits($product) : [];
                $factor = (float) ($item->conversion_factor ?? 1.0);
                if ($factor <= 0) {
                    $factor = 1.0;
                }
                $enteredUomId = $item->entered_uom_id ?? ($item->uom_id ?? $product?->base_uom_id);
                $rawEnteredQty = (float) ($item->entered_quantity ?? ($factor > 0 ? round($item->quantity / $factor, 2) : $item->quantity));
                $enteredQty = (float) ((int) round($rawEnteredQty)) == $rawEnteredQty ? (int) round($rawEnteredQty) : $rawEnteredQty;
                $basePrice = (float) $item->unit_price;
                $enteredPrice = $factor > 1.0 ? round($basePrice * $factor, 3) : round($basePrice, 3);
                $bd = $product ? $uomService->breakdown((int) round($item->quantity), $product) : ['formatted' => ''];

                $this->items[] = [
                    'product_id' => $item->product_id,
                    'product_name' => $product?->product_name ?? '',
                    'sku_code' => $product?->sku_code ?? '',
                    'entered_uom_id' => $enteredUomId,
                    'entered_quantity' => $enteredQty,
                    'conversion_factor' => $factor,
                    'quantity' => (int) round($item->quantity),
                    'unit_price' => $basePrice,
                    'entered_unit_price' => $enteredPrice,
                    'price_source' => 'MANUAL',
                    'vat_rate' => (float) $item->vat_rate,
                    'uom_id' => $item->uom_id,
                    'uom_code' => $item->uom?->uom_code ?? $product?->uom?->uom_code ?? 'PCS',
                    'breakdown_formatted' => $bd['formatted'] ?? '',
                    'available_units' => $units,
                    'line_subtotal' => round((float) $item->line_total - (float) $item->vat_amount, 3),
                    'line_vat' => round((float) $item->vat_amount, 3),
                    'line_total' => round((float) $item->line_total, 3),
                ];
            }

            $this->recalculateTotals();
            $this->showModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to edit this sales order.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function saveSalesOrder(SalesOrderService $salesOrderService): void
    {
        $this->validate();

        $targetWh = Warehouse::find($this->warehouse_id);
        if ($targetWh && $targetWh->sales_channel === 'RETAIL') {
            $hasWholesale = Warehouse::where('branch_id', $targetWh->branch_id)
                ->whereIn('sales_channel', ['WHOLESALE', 'ALL'])
                ->exists();
            if ($hasWholesale || $targetWh->sales_channel === 'RETAIL') {
                $this->addError('warehouse_id', 'Selected warehouse is not a WHOLESALE facility.');
                return;
            }
        }

        try {
            $user = auth()->user();

            if ($this->isEdit && $this->order_id) {
                $order = SalesOrder::findOrFail($this->order_id);
                $this->authorize('update', $order);

                $order = $salesOrderService->update($order, [
                    'customer_id' => $this->customer_id,
                    'branch_id' => $this->branch_id,
                    'warehouse_id' => $this->warehouse_id,
                    'payment_terms_days' => $this->payment_terms_days,
                    'is_packing_manual' => $this->is_packing_manual,
                    'packing_charge' => $this->packing_charge,
                    'packing_vat_rate' => $this->packing_vat_rate,
                    'notes' => $this->notes,
                ], $this->items, $user);

                $msg = "Sales Order {$order->so_no} updated successfully.";
                $title = 'Sales Order Updated';
            } else {
                $this->authorize('create', SalesOrder::class);

                $order = $salesOrderService->create([
                    'customer_id' => $this->customer_id,
                    'branch_id' => $this->branch_id,
                    'warehouse_id' => $this->warehouse_id,
                    'payment_terms_days' => $this->payment_terms_days,
                    'is_packing_manual' => $this->is_packing_manual,
                    'packing_charge' => $this->packing_charge,
                    'packing_vat_rate' => $this->packing_vat_rate,
                    'notes' => $this->notes,
                ], $this->items, $user);

                $msg = "Sales Order {$order->so_no} created successfully.";
                $title = 'Sales Order Created';
            }

            $this->closeModal();
            session()->flash('message', $msg);
            $this->dispatch('notify', type: 'success', title: $title, message: $msg);
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to save this sales order.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
        $this->reset(['order_id', 'so_no', 'customer_id', 'notes', 'items', 'subtotal', 'vat_total', 'grand_total', 'packing_charge', 'is_packing_manual', 'packing_vat_amount', 'payment_term_name', 'customer_outstanding', 'customer_credit_limit', 'customer_available_credit', 'customer_has_overdue']);
        $this->packing_vat_rate = 5.0;
        $this->isEdit = false;
    }

    // Confirm Order Flow
    public function openConfirmModal(int $id, CreditService $creditService): void
    {
        try {
            $order = SalesOrder::with(['customer'])->findOrFail($id);
            $this->authorize('confirm', $order);

            $this->confirmOrderId = $id;
            $this->confirmOrder = $order;
            $this->overrideReason = '';

            // Run Credit Check
            $check = $creditService->check($order->customer, (float) $order->grand_total);
            $this->creditCheckResult = $check;
            $this->requiresOverride = ! $check['allowed'];
            $this->showConfirmModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to confirm this sales order.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function executeConfirmOrder(SalesOrderService $salesOrderService): void
    {
        if (! $this->confirmOrderId) return;

        try {
            $order = SalesOrder::findOrFail($this->confirmOrderId);
            $this->authorize('confirm', $order);

            $user = auth()->user();

            if ($this->requiresOverride) {
                $canApprove = $user->hasRole('Super Admin') || $user->hasRole('HQ Admin') || $user->hasRole('Branch Admin') || $user->hasPermission('Retail & Wholesale Sales', 'APPROVE');
                if (! $canApprove) {
                    session()->flash('error', 'Supervisor approval permission is required to override credit limit.');
                    $this->dispatch('notify', type: 'error', title: 'Permission Denied', message: 'Supervisor approval permission is required to override credit limit.');
                    return;
                }

                if (empty(trim($this->overrideReason))) {
                    $this->addError('overrideReason', 'Override reason is required when credit check is blocked.');
                    return;
                }
            }

            $salesOrderService->confirm(
                $order,
                $user,
                $this->requiresOverride,
                $this->requiresOverride ? $this->overrideReason : null
            );

            $this->showConfirmModal = false;
            $msg = "Sales Order {$order->so_no} confirmed and stock reserved successfully.";
            session()->flash('message', $msg);
            $this->dispatch('notify', type: 'success', title: 'Order Confirmed', message: $msg);
        } catch (AuthorizationException $e) {
            $this->showConfirmModal = false;
            $msg = $e->getMessage() ?: 'You are not authorized to confirm this sales order.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Confirmation Failed', message: $e->getMessage());
        }
    }

    // Cancel Order Flow
    public function confirmCancelOrder(int $id): void
    {
        try {
            $order = SalesOrder::findOrFail($id);
            $this->authorize('cancel', $order);

            $this->cancelOrderId = $id;
            $this->showCancelModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to cancel this sales order.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function executeCancelOrder(SalesOrderService $salesOrderService): void
    {
        if (! $this->cancelOrderId) return;

        try {
            $order = SalesOrder::findOrFail($this->cancelOrderId);
            $this->authorize('cancel', $order);

            $salesOrderService->cancel($order, auth()->user());
            $this->showCancelModal = false;
            $msg = "Sales Order {$order->so_no} cancelled and stock reservations released.";
            session()->flash('message', $msg);
            $this->dispatch('notify', type: 'warning', title: 'Order Cancelled', message: $msg);
        } catch (AuthorizationException $e) {
            $this->showCancelModal = false;
            $msg = $e->getMessage() ?: 'You are not authorized to cancel this sales order.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    // Delete item modal
    public function confirmDeleteItem(int $id, string $soNo): void
    {
        try {
            $order = SalesOrder::findOrFail($id);
            $this->authorize('delete', $order);

            $this->itemToDeleteType = 'Sales Order';
            $this->itemToDeleteId = $id;
            $this->itemToDeleteName = $soNo;
            $this->showItemDeleteModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to delete this sales order.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function executeDeleteItem(): void
    {
        if ($this->itemToDeleteId) {
            try {
                $order = SalesOrder::find($this->itemToDeleteId);
                if ($order) {
                    $this->authorize('delete', $order);

                    if ($order->deliveryNotes()->exists() || $order->invoices()->exists()) {
                        $err = "Cannot delete Sales Order '{$order->so_no}' because linked delivery notes or invoices exist.";
                        session()->flash('error', $err);
                        $this->dispatch('notify', type: 'error', title: 'Cannot Delete', message: $err);
                        $this->showItemDeleteModal = false;
                        return;
                    }

                    $soNo = $order->so_no;
                    $order->delete();

                    AuditLog::create([
                        'user_id' => auth()->id(),
                        'module_name' => 'Retail & Wholesale Sales',
                        'action' => 'DELETE',
                        'record_table' => 'sales_orders',
                        'record_id' => $this->itemToDeleteId,
                        'details_json' => ['so_no' => $soNo],
                        'ip_address' => request()->ip(),
                    ]);

                    session()->flash('message', "Sales Order '{$soNo}' deleted successfully.");
                    $this->dispatch('notify', type: 'warning', title: 'Order Deleted', message: "Sales Order '{$soNo}' deleted successfully.");
                }
            } catch (AuthorizationException $e) {
                $msg = $e->getMessage() ?: 'You are not authorized to delete this sales order.';
                session()->flash('error', $msg);
                $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
            } catch (Exception $e) {
                session()->flash('error', $e->getMessage());
                $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
            }
        }

        $this->showItemDeleteModal = false;
        $this->reset(['itemToDeleteId', 'itemToDeleteType', 'itemToDeleteName']);
    }

    public function render()
    {
        $user = auth()->user();
        $query = SalesOrder::with(['customer', 'branch', 'warehouse', 'creator', 'items']);

        // Branch Isolation Scope
        if ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin')) {
            if ($activeBranchId = session('active_branch_id')) {
                $query->where('branch_id', $activeBranchId);
            }
        } else {
            $accessibleBranchIds = $user->branches->pluck('branch_id')->push($user->default_branch_id)->filter();
            $query->whereIn('branch_id', $accessibleBranchIds);
        }

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('so_no', 'like', '%' . $this->search . '%')
                  ->orWhereHas('customer', fn($c) => $c->where('customer_name', 'like', '%' . $this->search . '%'));
            });
        }

        if ($this->status_filter !== '') {
            $query->where('status', $this->status_filter);
        }

        if ($this->branch_filter !== '') {
            $query->where('branch_id', $this->branch_filter);
        }

        if ($this->date_from !== '') {
            $query->whereDate('created_at', '>=', $this->date_from);
        }

        if ($this->date_to !== '') {
            $query->whereDate('created_at', '<=', $this->date_to);
        }

        $customers = Customer::where('is_active', true)->orderBy('customer_name')->get();
        $branches = ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin'))
            ? Branch::where('is_active', true)->orderBy('branch_name')->get()
            : $user->branches;

        $targetBranchId = $this->branch_id ?: ($branches->first()?->branch_id);
        $warehouses = Warehouse::where('is_active', true)
            ->where('branch_id', $targetBranchId)
            ->whereIn('sales_channel', ['WHOLESALE', 'ALL'])
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->get();

        if ($warehouses->isEmpty()) {
            $warehouses = Warehouse::where('is_active', true)
                ->where('branch_id', $targetBranchId)
                ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                ->get();
        }

        $products = Product::where('is_active', true)
            ->where(function ($q) {
                $q->where('is_duty_free_eligible', false)
                    ->orWhereNull('is_duty_free_eligible');
            })
            ->where('sku_code', 'not like', 'DF%')
            ->where('sku_code', 'not like', 'DG%')
            ->whereDoesntHave('productType', fn ($tq) => $tq->whereIn('type_code', ['DF', 'DG']))
            ->with(['taxRate', 'uom', 'pricingTiers', 'baseUom', 'defaultUom'])
            ->orderBy('product_name')
            ->get();

        return view('livewire.sales.wholesale.sales-order-management', [
            'orders' => $query->orderBy('order_id', 'desc')->paginate(10),
            'customers' => $customers,
            'branches' => $branches,
            'warehouses' => $warehouses,
            'products' => $products,
        ])->layout('layouts.app');
    }
}
