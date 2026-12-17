<?php

namespace App\Livewire\Sales\Wholesale;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WholesaleQuotation;
use App\Services\QuotationService;
use App\Services\StockAvailabilityService;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Livewire\WithPagination;

class QuotationManagement extends Component
{
    use AuthorizesRequests, WithPagination;

    // Filters
    public string $search = '';
    public string $status_filter = '';
    public string $branch_filter = '';
    public string $date_from = '';
    public string $date_to = '';

    // Modal state (create / edit)
    public bool $showModal = false;
    public bool $isEdit = false;
    public ?int $quotation_id = null;
    public ?string $quote_no = null;

    // Form fields
    public ?int $customer_id = null;
    public ?int $branch_id = null;
    public ?int $prepared_by = null;
    public string $valid_until = '';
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

    // Totals
    public float $subtotal = 0.0;
    public float $vat_total = 0.0;
    public float $grand_total = 0.0;

    // Convert to SO modal
    public bool $showConvertModal = false;
    public ?int $convertQuotationId = null;
    public ?int $targetWarehouseId = null;
    public array $convertWarehouses = [];

    // Reject modal
    public bool $showRejectModal = false;
    public ?int $rejectQuotationId = null;
    public string $rejectReason = '';

    // Delete modal
    public bool $showItemDeleteModal = false;
    public string $itemToDeleteType = 'Wholesale Quotation';
    public ?int $itemToDeleteId = null;
    public string $itemToDeleteName = '';

    protected function rules(): array
    {
        return [
            'customer_id' => ['required', 'exists:customers,customer_id'],
            'branch_id' => ['required', 'exists:branches,branch_id'],
            'prepared_by' => ['nullable', 'exists:users,user_id'],
            'valid_until' => ['required', 'date'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'packing_charge' => ['nullable', 'numeric', 'min:0'],
            'packing_vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,product_id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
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
        if ($user) {
            $this->prepared_by = $user->user_id;
            if (! ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin'))) {
                $this->branch_id = $user->default_branch_id;
            }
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
            $this->authorize('create', WholesaleQuotation::class);

            $user = auth()->user();
            $this->resetValidation();
            $this->reset(['quotation_id', 'quote_no', 'customer_id', 'notes', 'packing_charge', 'is_packing_manual', 'packing_vat_amount', 'payment_term_name']);
            $this->isEdit = false;
            $this->valid_until = now()->addDays(30)->toDateString();
            $this->payment_terms_days = 30;
            $this->packing_vat_rate = 5.0;

            if ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin')) {
                $this->branch_id = session('active_branch_id') ?: Branch::where('is_active', true)->value('branch_id');
            } else {
                $this->branch_id = $user->default_branch_id;
            }

            $this->items = [];
            $this->addItem();
            $this->showModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to create quotations.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function updatedCustomerId($val): void
    {
        if ($val) {
            $cust = Customer::with('paymentTerm')->find($val);
            if ($cust) {
                $this->payment_terms_days = (int) $cust->getEffectivePaymentTermsDays();
                $this->payment_term_name = $cust->paymentTerm?->term_name ?? ($cust->payment_terms_days !== null ? "{$cust->payment_terms_days} Days" : '');
            }
        } else {
            $this->payment_term_name = '';
        }

        foreach ($this->items as $idx => $item) {
            if (! empty($item['product_id']) && ($item['price_source'] ?? '') !== 'MANUAL') {
                $this->resolveLinePrice($idx, (int) $item['product_id'], (float) ($item['quantity'] ?? 1));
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

    public function updatedPackingVatRate(): void
    {
        $this->recalculateTotals();
    }

    public function addItem(): void
    {
        $this->items[] = [
            'product_id' => '',
            'product_name' => '',
            'sku_code' => '',
            'entered_uom_id' => null,
            'entered_quantity' => 1,
            'conversion_factor' => 1.000000,
            'quantity' => 1,
            'unit_price' => 0.0,
            'entered_unit_price' => 0.0,
            'price_source' => 'TIER',
            'vat_rate' => 5.0,
            'uom_id' => null,
            'uom_code' => '',
            'breakdown_formatted' => '',
            'available_units' => [],
            'available_stock' => null,
            'is_stock_item' => true,
            'line_subtotal' => 0.0,
            'line_vat' => 0.0,
            'line_total' => 0.0,
        ];
        $this->recalculateTotals();
    }

    protected function getAvailableStockForProduct(int $productId): float
    {
        $totals = app(StockAvailabilityService::class)->sellableTotals([$productId]);
        return (float) ($totals[$productId] ?? 0.0);
    }

    protected function validateLineStock(int $index): bool
    {
        if (! isset($this->items[$index])) {
            return true;
        }

        $row = $this->items[$index];
        $productId = (int) ($row['product_id'] ?? 0);
        $isStockItem = (bool) ($row['is_stock_item'] ?? true);

        if (! $productId || ! $isStockItem) {
            $this->resetErrorBag(["items.{$index}.entered_quantity", "items.{$index}.quantity"]);
            return true;
        }

        $available = (float) ($row['available_stock'] ?? $this->getAvailableStockForProduct($productId));
        $baseQty = (float) ($row['quantity'] ?? 0);
        $baseCode = ! empty($row['uom_code']) ? $row['uom_code'] : 'PCS';

        if ($baseQty > $available) {
            $availStr = rtrim(rtrim(number_format($available, 3, '.', ''), '0'), '.');
            $reqStr = rtrim(rtrim(number_format($baseQty, 3, '.', ''), '0'), '.');
            $msg = "Requested quantity ({$reqStr} {$baseCode}) exceeds available stock ({$availStr} {$baseCode}).";
            $this->addError("items.{$index}.entered_quantity", $msg);
            $this->addError("items.{$index}.quantity", $msg);
            return false;
        }

        $this->resetErrorBag(["items.{$index}.entered_quantity", "items.{$index}.quantity"]);
        return true;
    }

    public function removeItem(int $index): void
    {
        if (isset($this->items[$index])) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
            $this->recalculateTotals();
        }
    }

    protected function resolveLinePrice(int $index, ?int $productId = null, ?float $qty = null, bool $force = false, ?Product $loadedProduct = null): void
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
            $product = $loadedProduct ?? Product::with('pricingTiers')->find($prodId);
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

    public function searchProducts(string $q): array
    {
        $term = trim($q);
        if (strlen($term) < 2) {
            return [];
        }

        return Product::where('is_active', true)
            ->select(['product_id', 'product_name', 'sku_code', 'barcode'])
            ->where(function ($sq) use ($term) {
                $sq->where('sku_code', 'like', $term . '%')
                    ->orWhere('barcode', 'like', $term . '%')
                    ->orWhere('product_name', 'like', '%' . $term . '%')
                    ->orWhere('sku_code', 'like', '%' . $term . '%');
            })
            ->orderByRaw("CASE
                WHEN sku_code = ? OR barcode = ? THEN 1
                WHEN sku_code LIKE ? OR barcode LIKE ? THEN 2
                WHEN product_name LIKE ? THEN 3
                ELSE 4
            END", [$term, $term, $term . '%', $term . '%', $term . '%'])
            ->orderBy('product_name')
            ->limit(25)
            ->get()
            ->map(fn ($p) => [
                'id' => (string) $p->product_id,
                'label' => $p->product_name,
                'sublabel' => $p->sku_code,
                'keywords' => $p->barcode,
            ])
            ->all();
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
                'entered_quantity' => 1,
                'conversion_factor' => 1.000000,
                'quantity' => 1,
                'unit_price' => 0.0,
                'entered_unit_price' => 0.0,
                'price_source' => 'TIER',
                'vat_rate' => 5.0,
                'uom_id' => null,
                'uom_code' => '',
                'breakdown_formatted' => '',
                'available_units' => [],
                'available_stock' => null,
                'is_stock_item' => true,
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

            // Pick default unit: carton if available, else default_uom, else base_uom
            $defaultUnit = null;
            foreach ($units as $u) {
                if ($u['is_carton']) {
                    $defaultUnit = $u;
                    break;
                }
            }
            if (! $defaultUnit && $product->default_uom_id) {
                foreach ($units as $u) {
                    if ($u['uom_id'] === (int) $product->default_uom_id) {
                        $defaultUnit = $u;
                        break;
                    }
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

            $enteredQty = (int) ($this->items[$index]['entered_quantity'] ?? 0);
            if ($enteredQty <= 0) {
                $enteredQty = 1;
                $this->items[$index]['entered_quantity'] = 1;
            }

            $baseQty = (int) round($enteredQty * $factor);
            $this->items[$index]['quantity'] = $baseQty;

            // VAT rate
            $this->items[$index]['vat_rate'] = (float) ($product->taxRate?->rate_percent ?? $product->taxRate?->rate_percentage ?? 5.0);

            // Unit price from PriceMasterService or wholesale tier
            $this->resolveLinePrice($index, (int) $productId, (float) $baseQty, force: true, loadedProduct: $product);

            $basePrice = (float) ($this->items[$index]['unit_price'] ?? 0.0);
            if ($factor > 1.0) {
                $cartonPrice = round($basePrice * $factor, 3);
                $this->items[$index]['entered_unit_price'] = $cartonPrice;
                $this->items[$index]['unit_price'] = $factor > 0 ? round($cartonPrice / $factor, 6) : $basePrice;
            } else {
                $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                $this->items[$index]['unit_price'] = round($basePrice, 6);
            }

            $bd = $uomService->breakdown($baseQty, $product);
            $this->items[$index]['breakdown_formatted'] = $bd['formatted'] ?? '';
            $this->items[$index]['is_stock_item'] = (bool) ($product->is_stock_item ?? true);
            $this->items[$index]['available_stock'] = $this->items[$index]['is_stock_item']
                ? $this->getAvailableStockForProduct((int) $product->product_id)
                : null;

            $this->calculateLine($index);
            $this->validateLineStock($index);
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
                    $oldQty = (float) ($this->items[$index]['entered_quantity'] ?? 1);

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
                    if ($oldFactor > 1.0 && $newFactor == 1.0) {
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

                    $baseQty = (int) round($newQty * $newFactor);
                    $this->items[$index]['quantity'] = $baseQty;
                    $this->items[$index]['unit_price'] = $newFactor > 0 ? round($newPrice / $newFactor, 6) : $newPrice;

                    if (($this->items[$index]['price_source'] ?? '') !== 'MANUAL') {
                        $this->resolveLinePrice($index, $productId, (float) $baseQty);
                        $basePrice = (float) ($this->items[$index]['unit_price'] ?? 0.0);
                        if ($newFactor > 1.0) {
                            $this->items[$index]['entered_unit_price'] = round($basePrice * $newFactor, 3);
                            $this->items[$index]['unit_price'] = round($basePrice, 6);
                        } else {
                            $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                            $this->items[$index]['unit_price'] = round($basePrice, 6);
                        }
                    }

                    $bd = $uomService->breakdown($baseQty, $productId);
                    $this->items[$index]['breakdown_formatted'] = $bd['formatted'] ?? '';

                    $this->calculateLine($index);
                    $this->validateLineStock($index);
                }
            } elseif ($field === 'entered_quantity') {
                $productId = (int) ($this->items[$index]['product_id'] ?? 0);
                $factor = (float) ($this->items[$index]['conversion_factor'] ?? 1.0);
                $enteredQty = (float) $value;
                $baseQty = (int) round($enteredQty * $factor);
                $this->items[$index]['quantity'] = $baseQty;

                if ($productId && ($this->items[$index]['price_source'] ?? '') !== 'MANUAL') {
                    $this->resolveLinePrice($index, $productId, (float) $baseQty);
                    $basePrice = (float) ($this->items[$index]['unit_price'] ?? 0.0);
                    if ($factor > 1.0) {
                        $this->items[$index]['entered_unit_price'] = round($basePrice * $factor, 3);
                        $this->items[$index]['unit_price'] = round($basePrice, 6);
                    } else {
                        $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                        $this->items[$index]['unit_price'] = round($basePrice, 6);
                    }
                }

                if ($productId) {
                    $bd = $uomService->breakdown($baseQty, $productId);
                    $this->items[$index]['breakdown_formatted'] = $bd['formatted'] ?? '';
                }

                $this->calculateLine($index);
                $this->validateLineStock($index);
            } elseif ($field === 'entered_unit_price') {
                $price = (float) $value;
                $factor = (float) ($this->items[$index]['conversion_factor'] ?? 1.0);
                $this->items[$index]['entered_unit_price'] = $price;
                $this->items[$index]['price_source'] = 'MANUAL';
                if ($factor > 1.0) {
                    $this->items[$index]['unit_price'] = $factor > 0 ? round($price / $factor, 6) : 0;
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
                $this->validateLineStock($index);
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

        $pCharge = (float) $this->packing_charge;
        $pVatRate = (float) $this->packing_vat_rate;

        // Auto packing: recalculate from product carton rates unless manually overridden
        if (! $this->is_packing_manual) {
            /** @var \App\Services\LandedCostService $lcs */
            $lcs = app(\App\Services\LandedCostService::class);
            $auto = count($this->items) > 0 ? $lcs->autoPackingChargeFromItems($this->items) : 0.0;
            $this->packing_charge = $auto;
            $pCharge = $auto;
        }

        $pVatAmount = round($pCharge * ($pVatRate / 100), 3);
        $this->packing_vat_amount = $pVatAmount;
        $this->subtotal = round($sub, 3);
        $this->vat_total = round($vat + $pVatAmount, 3);
        $this->grand_total = round($this->subtotal + $pCharge + $this->vat_total, 3);
    }

    public function editQuotation(int $id): void
    {
        try {
            $quotation = WholesaleQuotation::with(['items.product.uom', 'items.product.baseUom', 'items.product.defaultUom', 'items.uom'])->findOrFail($id);
            $this->authorize('update', $quotation);

            if (in_array($quotation->status, ['CONVERTED', 'REJECTED'])) {
                $err = "Quotation {$quotation->quote_no} is locked and cannot be edited.";
                session()->flash('error', $err);
                $this->dispatch('notify', type: 'error', title: 'Cannot Edit', message: $err);
                return;
            }

            $this->resetValidation();
            $this->quotation_id = $quotation->quotation_id;
            $this->quote_no = $quotation->quote_no;
            $this->customer_id = $quotation->customer_id;
            $this->branch_id = $quotation->branch_id;
            $this->prepared_by = $quotation->prepared_by ?? $quotation->created_by ?? auth()->id();
            $this->valid_until = $quotation->valid_until ? $quotation->valid_until->format('Y-m-d') : now()->addDays(30)->toDateString();
            $this->payment_terms_days = $quotation->payment_terms_days;
            $this->packing_charge = (float) ($quotation->packing_charge ?? 0);
            $this->is_packing_manual = (bool) ($quotation->is_packing_manual ?? false);
            $this->packing_vat_rate = (float) ($quotation->packing_vat_rate ?? 5.0);
            $this->packing_vat_amount = (float) ($quotation->packing_vat_amount ?? 0);
            $this->payment_term_name = $quotation->customer?->paymentTerm?->term_name ?? ($quotation->payment_terms_days !== null ? "{$quotation->payment_terms_days} Days" : '');
            $this->notes = $quotation->notes ?? '';
            $this->isEdit = true;

            $uomService = app(\App\Services\UomConversionService::class);
            $itemProductIds = $quotation->items->pluck('product_id')->unique()->filter()->values()->all();
            $sellableMap = app(StockAvailabilityService::class)->sellableTotals($itemProductIds);
            $this->items = [];
            foreach ($quotation->items as $item) {
                $product = $item->product;
                $units = $product ? $uomService->getAvailableUnits($product) : [];
                $factor = (float) ($item->conversion_factor ?? 1.0);
                if ($factor <= 0) $factor = 1.0;
                $enteredUomId = $item->entered_uom_id ?? ($item->uom_id ?? $product?->base_uom_id);
                $enteredQty = (float) ($item->entered_quantity ?? ($factor > 0 ? round($item->quantity / $factor, 2) : $item->quantity));
                $basePrice = (float) $item->unit_price;
                $enteredPrice = $factor > 1.0 ? round($basePrice * $factor, 3) : round($basePrice, 3);
                $bd = $product ? $uomService->breakdown((int) round($item->quantity), $product) : ['formatted' => ''];

                $this->items[] = [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product?->product_name ?? '',
                    'sku_code' => $item->product?->sku_code ?? '',
                    'entered_uom_id' => $enteredUomId,
                    'entered_quantity' => $enteredQty,
                    'conversion_factor' => $factor,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => $basePrice,
                    'entered_unit_price' => $enteredPrice,
                    'price_source' => 'MANUAL',
                    'vat_rate' => (float) $item->vat_rate,
                    'uom_id' => $item->uom_id,
                    'uom_code' => $item->uom?->uom_code ?? $item->product?->uom?->uom_code ?? 'PCS',
                    'breakdown_formatted' => $bd['formatted'] ?? '',
                    'available_units' => $units,
                    'is_stock_item' => (bool) ($product?->is_stock_item ?? true),
                    'available_stock' => ($product?->is_stock_item ?? true) ? (float) ($sellableMap[$item->product_id] ?? 0.0) : null,
                    'line_subtotal' => (float) $item->line_total - (float) $item->vat_amount,
                    'line_vat' => (float) $item->vat_amount,
                    'line_total' => (float) $item->line_total,
                ];
            }

            $this->recalculateTotals();
            $this->showModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to edit this quotation.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function saveQuotation(QuotationService $quotationService): void
    {
        $this->validate();

        // Enforce available stock on save using the shared StockAvailabilityService
        $productIds = collect($this->items)->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $productsById = Product::with('uom')->whereIn('product_id', $productIds)->get()->keyBy('product_id');
        $sellableTotals = app(StockAvailabilityService::class)->sellableTotals($productIds);

        $requestedByProduct = [];
        $hasStockError = false;
        foreach ($this->items as $idx => $row) {
            $pid = (int) ($row['product_id'] ?? 0);
            $prod = $productsById->get($pid);
            if (! $pid || ! $prod || ! ($prod->is_stock_item ?? true)) {
                continue;
            }

            $factor = (float) ($row['conversion_factor'] ?? 1.0);
            if ($factor <= 0) {
                $factor = 1.0;
            }
            $baseQty = isset($row['entered_quantity'])
                ? (int) round((float) $row['entered_quantity'] * $factor)
                : (int) round((float) ($row['quantity'] ?? 0));

            $available = (float) ($sellableTotals[$pid] ?? 0.0);
            $this->items[$idx]['available_stock'] = $available;
            $requestedByProduct[$pid] = ($requestedByProduct[$pid] ?? 0) + $baseQty;

            if ($baseQty > $available || $requestedByProduct[$pid] > $available) {
                $baseCode = $prod->uom?->uom_code ?? ($row['uom_code'] ?: 'PCS');
                $availStr = rtrim(rtrim(number_format($available, 3, '.', ''), '0'), '.');
                $reqStr = rtrim(rtrim(number_format((float) $requestedByProduct[$pid], 3, '.', ''), '0'), '.');
                $msg = "Insufficient stock: requested {$reqStr} {$baseCode}, available {$availStr} {$baseCode}.";
                $this->addError("items.{$idx}.entered_quantity", $msg);
                $this->addError("items.{$idx}.quantity", $msg);
                $hasStockError = true;
            }
        }

        if ($hasStockError) {
            return;
        }

        try {
            $user = auth()->user();

            if ($this->isEdit && $this->quotation_id) {
                $quotation = WholesaleQuotation::findOrFail($this->quotation_id);
                $this->authorize('update', $quotation);

                $quotationService->update($quotation, [
                    'valid_until' => $this->valid_until,
                    'payment_terms_days' => $this->payment_terms_days,
                    'prepared_by' => $this->prepared_by ?? $user->user_id,
                    'is_packing_manual' => $this->is_packing_manual,
                    'packing_charge' => $this->packing_charge,
                    'packing_vat_rate' => $this->packing_vat_rate,
                    'notes' => $this->notes,
                ], $this->items, $user);

                $msg = "Wholesale Quotation {$quotation->quote_no} updated successfully.";
            } else {
                $this->authorize('create', WholesaleQuotation::class);

                $quotation = $quotationService->create([
                    'customer_id' => $this->customer_id,
                    'branch_id' => $this->branch_id,
                    'prepared_by' => $this->prepared_by ?? $user->user_id,
                    'valid_until' => $this->valid_until,
                    'payment_terms_days' => $this->payment_terms_days,
                    'is_packing_manual' => $this->is_packing_manual,
                    'packing_charge' => $this->packing_charge,
                    'packing_vat_rate' => $this->packing_vat_rate,
                    'notes' => $this->notes,
                ], $this->items, $user);

                $msg = "Wholesale Quotation {$quotation->quote_no} created successfully.";
            }

            $this->closeModal();
            session()->flash('message', $msg);
            $this->dispatch('notify', type: 'success', title: 'Quotation Saved', message: $msg);
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to perform this action.';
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
        $this->reset(['quotation_id', 'quote_no', 'customer_id', 'notes', 'items', 'subtotal', 'vat_total', 'grand_total', 'packing_charge', 'is_packing_manual', 'packing_vat_amount', 'payment_term_name']);
        $this->prepared_by = auth()->id();
        $this->packing_vat_rate = 5.0;
        $this->isEdit = false;
    }

    // Status Actions
    public function sendQuotation(int $id, QuotationService $quotationService): void
    {
        try {
            $quotation = WholesaleQuotation::findOrFail($id);
            $this->authorize('update', $quotation);

            $quotationService->send($quotation, auth()->user());
            session()->flash('message', "Quotation {$quotation->quote_no} marked as SENT.");
            $this->dispatch('notify', type: 'info', title: 'Quotation Sent', message: "Quotation {$quotation->quote_no} marked as SENT.");
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to send this quotation.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function acceptQuotation(int $id, QuotationService $quotationService): void
    {
        try {
            $quotation = WholesaleQuotation::findOrFail($id);
            $this->authorize('approve', $quotation);

            $quotationService->accept($quotation, auth()->user());
            session()->flash('message', "Quotation {$quotation->quote_no} marked as ACCEPTED.");
            $this->dispatch('notify', type: 'success', title: 'Quotation Accepted', message: "Quotation {$quotation->quote_no} marked as ACCEPTED.");
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to approve this quotation.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function openRejectModal(int $id): void
    {
        try {
            $quotation = WholesaleQuotation::findOrFail($id);
            $this->authorize('approve', $quotation);

            $this->rejectQuotationId = $id;
            $this->rejectReason = '';
            $this->showRejectModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to reject this quotation.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function confirmReject(QuotationService $quotationService): void
    {
        if (! $this->rejectQuotationId) return;

        try {
            $quotation = WholesaleQuotation::findOrFail($this->rejectQuotationId);
            $this->authorize('approve', $quotation);

            $quotationService->reject($quotation, auth()->user(), $this->rejectReason);
            $this->showRejectModal = false;
            session()->flash('message', "Quotation {$quotation->quote_no} has been REJECTED.");
            $this->dispatch('notify', type: 'warning', title: 'Quotation Rejected', message: "Quotation {$quotation->quote_no} has been REJECTED.");
        } catch (AuthorizationException $e) {
            $this->showRejectModal = false;
            $msg = $e->getMessage() ?: 'You are not authorized to reject this quotation.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function openConvertModal(int $id): void
    {
        try {
            $quotation = WholesaleQuotation::findOrFail($id);
            $this->authorize('update', $quotation);

            $this->convertQuotationId = $id;
            $this->convertWarehouses = Warehouse::where('branch_id', $quotation->branch_id)
                ->where('is_active', true)
                ->whereIn('sales_channel', ['WHOLESALE', 'ALL'])
                ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                ->get()
                ->toArray();

            if (empty($this->convertWarehouses)) {
                $this->convertWarehouses = Warehouse::where('branch_id', $quotation->branch_id)
                    ->where('is_active', true)
                    ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                    ->get()
                    ->toArray();
            }

            $this->targetWarehouseId = !empty($this->convertWarehouses) ? $this->convertWarehouses[0]['warehouse_id'] : null;
            $this->showConvertModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to convert this quotation.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Failed', message: $e->getMessage());
        }
    }

    public function confirmConvert(QuotationService $quotationService): void
    {
        if (! $this->convertQuotationId || ! $this->targetWarehouseId) return;

        try {
            $quotation = WholesaleQuotation::findOrFail($this->convertQuotationId);
            $this->authorize('update', $quotation);

            $targetWh = Warehouse::find((int) $this->targetWarehouseId);
            if ($targetWh && $targetWh->sales_channel === 'RETAIL') {
                $hasWholesale = Warehouse::where('branch_id', $targetWh->branch_id)
                    ->whereIn('sales_channel', ['WHOLESALE', 'ALL'])
                    ->exists();
                if ($hasWholesale) {
                    throw new Exception("Selected warehouse '{$targetWh->warehouse_name}' is not a WHOLESALE facility.");
                }
            }

            $so = $quotationService->convertToSalesOrder($quotation, (int) $this->targetWarehouseId, auth()->user());
            $this->showConvertModal = false;
            session()->flash('message', "Quotation {$quotation->quote_no} converted to Sales Order {$so->so_no}.");
            $this->dispatch('notify', type: 'success', title: 'Converted to SO', message: "Quotation {$quotation->quote_no} converted to Sales Order {$so->so_no}.");
        } catch (AuthorizationException $e) {
            $this->showConvertModal = false;
            $msg = $e->getMessage() ?: 'You are not authorized to convert this quotation.';
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Unauthorized', message: $msg);
        } catch (Exception $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Conversion Failed', message: $e->getMessage());
        }
    }

    // Delete item modal
    public function confirmDeleteItem(int $id, string $quoteNo): void
    {
        try {
            $quotation = WholesaleQuotation::findOrFail($id);
            $this->authorize('delete', $quotation);

            $this->itemToDeleteType = 'Wholesale Quotation';
            $this->itemToDeleteId = $id;
            $this->itemToDeleteName = $quoteNo;
            $this->showItemDeleteModal = true;
        } catch (AuthorizationException $e) {
            $msg = $e->getMessage() ?: 'You are not authorized to delete this quotation.';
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
                $quotation = WholesaleQuotation::find($this->itemToDeleteId);
                if ($quotation) {
                    $this->authorize('delete', $quotation);

                    if ($quotation->status === 'CONVERTED' || ($quotation->salesOrder()->exists())) {
                        $err = "Cannot delete Quotation '{$quotation->quote_no}' because it has already been converted to a Sales Order.";
                        session()->flash('error', $err);
                        $this->dispatch('notify', type: 'error', title: 'Cannot Delete', message: $err);
                        $this->showItemDeleteModal = false;
                        return;
                    }

                    $quoteNo = $quotation->quote_no;
                    $quotation->delete();

                    AuditLog::create([
                        'user_id' => auth()->id(),
                        'module_name' => 'Retail & Wholesale Sales',
                        'action' => 'DELETE',
                        'record_table' => 'wholesale_quotations',
                        'record_id' => $this->itemToDeleteId,
                        'details_json' => ['quote_no' => $quoteNo],
                        'ip_address' => request()->ip(),
                    ]);

                    session()->flash('message', "Quotation '{$quoteNo}' deleted successfully.");
                    $this->dispatch('notify', type: 'warning', title: 'Quotation Deleted', message: "Quotation '{$quoteNo}' deleted successfully.");
                }
            } catch (AuthorizationException $e) {
                $msg = $e->getMessage() ?: 'You are not authorized to delete this quotation.';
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
        $query = WholesaleQuotation::with(['customer', 'branch', 'creator', 'preparedBy', 'salesOrder']);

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
                $q->where('quote_no', 'like', '%' . $this->search . '%')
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

        $customers = $this->showModal
            ? Customer::where('is_active', true)->select(['customer_id', 'customer_name', 'customer_code'])->orderBy('customer_name')->get()
            : collect();
        $branches = ($this->showModal || $user->hasRole('Super Admin') || $user->hasRole('HQ Admin'))
            ? (($user->hasRole('Super Admin') || $user->hasRole('HQ Admin'))
                ? Branch::where('is_active', true)->select(['branch_id', 'branch_name', 'branch_code'])->orderBy('branch_name')->get()
                : $user->branches)
            : collect();
        $users = $this->showModal
            ? User::where('is_active', true)->with('roles:role_id,role_name')->select(['user_id', 'full_name', 'username'])->orderBy('full_name')->get()
            : collect();

        return view('livewire.sales.wholesale.quotation-management', [
            'quotations' => $query->orderBy('quotation_id', 'desc')->paginate(10),
            'customers' => $customers,
            'branches' => $branches,
            'users' => $users,
        ])->layout('layouts.app');
    }
}
