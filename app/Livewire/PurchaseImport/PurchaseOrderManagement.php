<?php

namespace App\Livewire\PurchaseImport;

use App\Models\ImportShipment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderItemLocation;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\Warehouse;
use App\Services\PriceMasterService;
use App\Services\UomConversionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class PurchaseOrderManagement extends Component
{
    use WithPagination;

    // Filters
    public string $search = '';
    public string $supplier_filter = '';
    public string $warehouse_filter = '';
    public string $status_filter = '';
    public string $date_from = '';
    public string $date_to = '';

    // Create / Edit Modal State
    public bool $showModal = false;
    public bool $isEdit = false;
    public ?int $po_id = null;

    // Category filter for catalogue search in items builder
    public ?int $item_category_filter = null;

    // Form fields
    public string $po_number = '';
    public string $supplier_id = '';
    public string $warehouse_id = ''; // Primary / default location
    public string $order_date = '';
    public string $expected_delivery_date = '';
    public string $currency_code = 'OMR';
    public string $status = 'DRAFT';

    public array $items = [];

    // View Details Modal State
    public bool $showViewModal = false;
    public ?int $view_po_id = null;

    // Delete Confirmation Modal State
    public bool $showItemDeleteModal = false;
    public int $itemToDeleteId = 0;
    public string $itemToDeleteNumber = '';

    protected function rules(): array
    {
        return [
            'po_number' => 'required|string|max:30|unique:purchase_orders,po_number,' . ($this->po_id ?? 'NULL') . ',po_id',
            'supplier_id' => ['required', Rule::exists('suppliers', 'supplier_id')->where('is_active', true)],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'warehouse_id')->where('is_active', true)],
            'order_date' => 'required|date',
            'expected_delivery_date' => 'nullable|date|after_or_equal:order_date',
            'currency_code' => 'required|string|size:3',
            'status' => 'required|in:DRAFT,APPROVED,SHIPPED,PARTIALLY_RECEIVED,COMPLETED,CANCELLED',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,product_id',
            'items.*.entered_uom_id' => 'nullable|exists:uom,uom_id',
            'items.*.entered_quantity' => 'nullable|integer|min:1',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
            'items.*.entered_unit_price' => 'nullable|numeric|min:0',
            'items.*.locations' => 'nullable|array',
            'items.*.locations.*.warehouse_id' => 'nullable|exists:warehouses,warehouse_id',
            'items.*.locations.*.entered_uom_id' => 'nullable|exists:uom,uom_id',
            'items.*.locations.*.entered_quantity' => 'nullable|integer|min:1',
        ];
    }

    protected $messages = [
        'po_number.required' => 'PO number is required.',
        'po_number.unique' => 'This PO number has already been taken.',
        'supplier_id.required' => 'Please select a supplier.',
        'warehouse_id.required' => 'Please select a primary destination warehouse.',
        'order_date.required' => 'Order date is required.',
        'order_date.date' => 'Order date must be a valid date.',
        'expected_delivery_date.after_or_equal' => 'Expected delivery date must be on or after the order date.',
        'currency_code.required' => 'Please select a supplier to determine the currency.',
        'currency_code.size' => 'Currency code must be 3 characters.',
        'status.required' => 'Please select an order status.',
        'items.required' => 'At least one product line item is required.',
        'items.min' => 'At least one product line item is required.',
        'items.*.product_id.required' => 'Please select a product for each row.',
        'items.*.entered_uom_id.required' => 'Please select a unit of measure for each row.',
        'items.*.entered_quantity.required' => 'Quantity is required.',
        'items.*.entered_quantity.integer' => 'Quantity must be a whole number.',
        'items.*.entered_quantity.min' => 'Quantity must be at least 1.',
        'items.*.unit_cost.min' => 'Unit cost cannot be negative.',
        'items.*.entered_unit_price.min' => 'Unit price cannot be negative.',
        'items.*.locations.*.warehouse_id.exists' => 'Selected delivery warehouse is invalid.',
        'items.*.locations.*.entered_quantity.integer' => 'Quantity must be a whole number.',
        'items.*.locations.*.entered_quantity.min' => 'Location quantity must be at least 1.',
    ];

    public function mount(): void
    {
        $this->order_date = date('Y-m-d');
    }

    public function searchProducts(string $q, $categoryId = null, $supplierId = null): array
    {
        $term = trim($q);
        if (strlen($term) < 2) {
            return [];
        }

        $catId = !empty($categoryId) ? (int)$categoryId : null;
        $query = Product::where('is_active', true)
            ->select(['product_id', 'product_name', 'sku_code', 'barcode', 'pack_size', 'category_id', 'base_uom_id'])
            ->with('baseUom:uom_id,uom_code,uom_name');

        if ($catId) {
            $query->where('category_id', $catId);
        }

        $query->where(function ($sq) use ($term) {
            $sq->where('sku_code', 'like', $term . '%')
               ->orWhere('barcode', 'like', $term . '%')
               ->orWhere('product_name', 'like', '%' . $term . '%')
               ->orWhere('sku_code', 'like', '%' . $term . '%');
        });

        $query->orderByRaw("CASE 
            WHEN sku_code = ? OR barcode = ? THEN 1
            WHEN sku_code LIKE ? OR barcode LIKE ? THEN 2
            WHEN product_name LIKE ? THEN 3
            ELSE 4
        END", [$term, $term, $term . '%', $term . '%', $term . '%'])
        ->orderBy('product_name')
        ->limit(20);

        return $query->get()->map(function ($p) {
            return [
                'id' => (string) $p->product_id,
                'label' => $p->product_name . ($p->pack_size ? ' (' . $p->pack_size . ')' : ''),
                'sublabel' => $p->pack_size ? 'Pack: ' . $p->pack_size : null,
                'keywords' => trim(($p->sku_code ?? '') . ' ' . ($p->barcode ?? '')),
            ];
        })->all();
    }

    protected function makeBlankItem(): array
    {
        return [
            'po_item_id' => null,
            'product_id' => '',
            'product_name' => '',
            'warehouse_id' => $this->warehouse_id,
            'entered_uom_id' => null,
            'entered_quantity' => 1,
            'conversion_factor' => 1.000000,
            'quantity_ordered' => 1.0,
            'quantity_received' => 0.0,
            'unit_cost' => 0.000000,
            'entered_unit_price' => 0.000,
            'entered_price_uom_id' => null,
            'cost_per_carton' => 0.000,
            'breakdown_formatted' => '',
            'available_units' => [],
            'show_locations' => false,
            'locations' => [
                [
                    'po_item_location_id' => null,
                    'warehouse_id' => $this->warehouse_id,
                    'entered_uom_id' => null,
                    'entered_quantity' => 1,
                    'conversion_factor' => 1.000000,
                    'quantity_base' => 1.0,
                    'breakdown_formatted' => '',
                ],
            ],
        ];
    }

    public function updatingWarehouseId($value): void
    {
        $oldWh = $this->warehouse_id;
        foreach ($this->items as $idx => $item) {
            if (($item['warehouse_id'] ?? '') === '' || ($item['warehouse_id'] ?? '') === $oldWh) {
                $this->items[$idx]['warehouse_id'] = (string) $value;
            }
            if (isset($item['locations']) && count($item['locations']) === 1) {
                $locWh = $item['locations'][0]['warehouse_id'] ?? '';
                if ($locWh === '' || $locWh === $oldWh) {
                    $this->items[$idx]['locations'][0]['warehouse_id'] = (string) $value;
                }
            }
        }
    }

    public function updatedSupplierId($value): void
    {
        if (!empty($value)) {
            $supplier = Supplier::find($value);
            if ($supplier) {
                $this->currency_code = $supplier->currency_code ?? 'OMR';

                // Update unit costs for already selected products if known
                foreach ($this->items as $idx => $item) {
                    if (!empty($item['product_id'])) {
                        $qty = (float)($item['quantity_ordered'] ?? 1);
                        $date = !empty($this->order_date) ? $this->order_date : null;
                        $suppPrice = app(PriceMasterService::class)->supplierPrice((int)$value, (int)$item['product_id'], $qty, $date);

                        $basePrice = 0.0;
                        if ($suppPrice !== null && $suppPrice['currency_code'] === $this->currency_code) {
                            $basePrice = (float)$suppPrice['price'];
                        } else {
                            $suppProd = SupplierProduct::where('supplier_id', $value)
                                ->where('product_id', $item['product_id'])
                                ->first();
                            if ($suppProd && $suppProd->last_purchase_cost > 0) {
                                $basePrice = (float)$suppProd->last_purchase_cost;
                            }
                        }

                        $factor = (float)($this->items[$idx]['conversion_factor'] ?? 1.0);
                        $this->items[$idx]['unit_cost'] = round($basePrice, 6);
                        $this->items[$idx]['cost_per_carton'] = round($basePrice * $factor, 3);
                        if ($factor > 1.0) {
                            $this->items[$idx]['entered_unit_price'] = round($basePrice * $factor, 3);
                        } else {
                            $this->items[$idx]['entered_unit_price'] = round($basePrice, 3);
                        }
                    }
                }
            } else {
                $this->currency_code = '';
            }
        } else {
            $this->currency_code = '';
        }

        $this->validateOnly('supplier_id');
        if (!empty($this->currency_code)) {
            $this->validateOnly('currency_code');
        }
    }

    public function updatedOrderDate(): void
    {
        $this->validateOnly('order_date');
        if (!empty($this->expected_delivery_date)) {
            $this->validateOnly('expected_delivery_date');
        }
    }

    public function updatedExpectedDeliveryDate(): void
    {
        if (!empty($this->expected_delivery_date)) {
            $this->validateOnly('expected_delivery_date');
        }
    }

    public function toggleLocations(int $index): void
    {
        if (!isset($this->items[$index])) {
            return;
        }
        $this->items[$index]['show_locations'] = !($this->items[$index]['show_locations'] ?? false);
        if (empty($this->items[$index]['locations'])) {
            $this->syncSingleDefaultLocation($index);
        }
    }

    public function addItemLocation(int $index): void
    {
        if (!isset($this->items[$index])) {
            return;
        }

        if (empty($this->items[$index]['locations'])) {
            $this->syncSingleDefaultLocation($index);
        }

        $uomService = app(UomConversionService::class);
        $productId = (int) ($this->items[$index]['product_id'] ?? 0);
        $lineBase = (float) ($this->items[$index]['quantity_ordered'] ?? 0);
        $allocated = 0.0;
        foreach ($this->items[$index]['locations'] as $loc) {
            $allocated += (float) ($loc['quantity_base'] ?? 0);
        }

        $remainingBase = max(0, (int) round($lineBase - $allocated));
        $enteredUomId = $this->items[$index]['entered_uom_id'] ?? null;
        $factor = (float) ($this->items[$index]['conversion_factor'] ?? 1.0);
        $enteredQty = ($factor > 0 && $remainingBase > 0) ? (int) round($remainingBase / $factor) : 0;
        $baseQty = (int) round($enteredQty * $factor);
        $bdFormatted = $productId ? ($uomService->breakdown($baseQty, $productId)['formatted'] ?? '') : '';

        $this->items[$index]['locations'][] = [
            'po_item_location_id' => null,
            'warehouse_id' => $this->warehouse_id,
            'entered_uom_id' => $enteredUomId,
            'entered_quantity' => $enteredQty > 0 ? $enteredQty : 1,
            'conversion_factor' => $factor,
            'quantity_base' => $enteredQty > 0 ? $baseQty : round(1 * $factor, 2),
            'breakdown_formatted' => $bdFormatted,
        ];
        $this->items[$index]['show_locations'] = true;
    }

    public function removeItemLocation(int $index, int $locIndex): void
    {
        if (!isset($this->items[$index]['locations'])) {
            return;
        }
        if (count($this->items[$index]['locations']) > 1) {
            unset($this->items[$index]['locations'][$locIndex]);
            $this->items[$index]['locations'] = array_values($this->items[$index]['locations']);
        }
    }

    public function autoFillRemaining(int $itemIndex, int $locIndex): void
    {
        if (!isset($this->items[$itemIndex]['locations'][$locIndex])) {
            return;
        }
        $lineBase = (int) round((float)($this->items[$itemIndex]['quantity_ordered'] ?? 0));
        $otherAllocatedBase = 0;
        foreach ($this->items[$itemIndex]['locations'] as $idx => $loc) {
            if ($idx !== $locIndex) {
                $otherAllocatedBase += (int) round((float)($loc['quantity_base'] ?? 0));
            }
        }
        $remainingBase = max(0, $lineBase - $otherAllocatedBase);
        $factor = (float)($this->items[$itemIndex]['locations'][$locIndex]['conversion_factor'] ?? 1.0);
        if ($factor <= 0) {
            $factor = 1.0;
        }

        $newQty = (int) round($remainingBase / $factor);
        $this->items[$itemIndex]['locations'][$locIndex]['entered_quantity'] = $newQty;
        $this->items[$itemIndex]['locations'][$locIndex]['quantity_base'] = (int) round($newQty * $factor);

        $productId = (int)($this->items[$itemIndex]['product_id'] ?? 0);
        if ($productId) {
            $uomService = app(UomConversionService::class);
            $this->items[$itemIndex]['locations'][$locIndex]['breakdown_formatted'] =
                $uomService->breakdown($this->items[$itemIndex]['locations'][$locIndex]['quantity_base'], $productId)['formatted'] ?? '';
        }
    }

    protected function syncSingleDefaultLocation(int $index): void
    {
        if (!isset($this->items[$index])) {
            return;
        }
        $existingLoc = $this->items[$index]['locations'][0] ?? null;
        $whId = !empty($existingLoc['warehouse_id'])
            ? (string) $existingLoc['warehouse_id']
            : (!empty($this->items[$index]['warehouse_id']) ? (string) $this->items[$index]['warehouse_id'] : $this->warehouse_id);

        $this->items[$index]['locations'] = [
            [
                'po_item_location_id' => $existingLoc['po_item_location_id'] ?? null,
                'warehouse_id' => $whId,
                'entered_uom_id' => $this->items[$index]['entered_uom_id'],
                'entered_quantity' => $this->items[$index]['entered_quantity'],
                'conversion_factor' => $this->items[$index]['conversion_factor'],
                'quantity_base' => $this->items[$index]['quantity_ordered'],
                'breakdown_formatted' => $this->items[$index]['breakdown_formatted'] ?? '',
            ],
        ];
    }

    public function updatedItems($value, $key): void
    {
        $parts = explode('.', $key);
        $index = (int)$parts[0];
        $field = $parts[1] ?? '';

        if (!isset($this->items[$index])) {
            return;
        }

        $uomService = app(UomConversionService::class);

        if ($field === 'locations' && count($parts) >= 4) {
            $locIndex = (int) $parts[2];
            $locField = $parts[3];
            if (!isset($this->items[$index]['locations'][$locIndex])) {
                return;
            }

            $productId = (int) ($this->items[$index]['product_id'] ?? 0);

            if ($locField === 'entered_uom_id') {
                $units = $this->items[$index]['available_units'] ?? [];
                if (empty($units) && $productId) {
                    $units = $uomService->getAvailableUnits($productId);
                    $this->items[$index]['available_units'] = $units;
                }
                $factor = 1.0;
                foreach ($units as $u) {
                    if ($u['uom_id'] === (int) $value) {
                        $factor = (float) $u['conversion_factor'];
                        break;
                    }
                }
                $this->items[$index]['locations'][$locIndex]['conversion_factor'] = $factor;
                $enteredQty = (float) ($this->items[$index]['locations'][$locIndex]['entered_quantity'] ?? 0);
                $baseQty = (int) round($enteredQty * $factor);
                $this->items[$index]['locations'][$locIndex]['quantity_base'] = $baseQty;
                $this->items[$index]['locations'][$locIndex]['breakdown_formatted'] = $productId
                    ? ($uomService->breakdown($baseQty, $productId)['formatted'] ?? '')
                    : '';
            } elseif ($locField === 'entered_quantity') {
                $factor = (float) ($this->items[$index]['locations'][$locIndex]['conversion_factor'] ?? 1.0);
                $baseQty = (int) round((float) $value * $factor);
                $this->items[$index]['locations'][$locIndex]['quantity_base'] = $baseQty;
                $this->items[$index]['locations'][$locIndex]['breakdown_formatted'] = $productId
                    ? ($uomService->breakdown($baseQty, $productId)['formatted'] ?? '')
                    : '';
            }
            return;
        }

        if ($field === 'product_id') {
            if (empty($value)) {
                // Clear product cleanly
                $this->items[$index]['product_id'] = '';
                $this->items[$index]['product_name'] = '';
                $this->items[$index]['entered_uom_id'] = null;
                $this->items[$index]['entered_quantity'] = 0;
                $this->items[$index]['conversion_factor'] = 1.0;
                $this->items[$index]['quantity_ordered'] = 0;
                $this->items[$index]['unit_cost'] = 0.000000;
                $this->items[$index]['entered_unit_price'] = 0.000;
                $this->items[$index]['entered_price_uom_id'] = null;
                $this->items[$index]['cost_per_carton'] = 0.000;
                $this->items[$index]['breakdown_formatted'] = '';
                $this->items[$index]['available_units'] = [];
                $this->items[$index]['show_locations'] = false;
                $this->items[$index]['locations'] = [
                    [
                        'po_item_location_id' => null,
                        'warehouse_id' => $this->warehouse_id,
                        'entered_uom_id' => null,
                        'entered_quantity' => 0,
                        'conversion_factor' => 1.000000,
                        'quantity_base' => 0,
                        'breakdown_formatted' => '',
                    ],
                ];
                $this->resetErrorBag([
                    "items.{$index}",
                    "items.{$index}.product_id",
                    "items.{$index}.entered_uom_id",
                    "items.{$index}.entered_quantity",
                    "items.{$index}.unit_cost",
                    "items.{$index}.entered_unit_price",
                    "items.{$index}.locations",
                ]);
                return;
            }

            // Duplicate product check on selection
            $duplicateLine = null;
            foreach ($this->items as $oIdx => $oItem) {
                if ($oIdx !== $index && (string)($oItem['product_id'] ?? '') === (string)$value) {
                    $duplicateLine = $oIdx + 1;
                    break;
                }
            }
            if ($duplicateLine !== null) {
                $this->addError("items.{$index}.product_id", "Already added on line {$duplicateLine}");
            } else {
                $this->resetErrorBag(["items.{$index}.product_id"]);
            }

            $product = Product::with(['baseUom', 'defaultUom'])->find($value);
            if ($product) {
                $this->items[$index]['product_name'] = $product->product_name;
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
                if (!$defaultUnit && $product->default_uom_id) {
                    foreach ($units as $u) {
                        if ($u['uom_id'] === (int)$product->default_uom_id) {
                            $defaultUnit = $u;
                            break;
                        }
                    }
                }
                if (!$defaultUnit && !empty($units)) {
                    $defaultUnit = $units[0];
                }

                $factor = $defaultUnit ? (float)$defaultUnit['conversion_factor'] : 1.0;
                $uomId = $defaultUnit ? $defaultUnit['uom_id'] : $product->base_uom_id;

                $this->items[$index]['entered_uom_id'] = $uomId;
                $this->items[$index]['entered_price_uom_id'] = $uomId;
                $this->items[$index]['conversion_factor'] = $factor;

                $enteredQty = (int)($this->items[$index]['entered_quantity'] ?? 0);
                if ($enteredQty <= 0) {
                    $enteredQty = 1;
                    $this->items[$index]['entered_quantity'] = 1;
                }

                $baseQty = (int) round($enteredQty * $factor);
                $this->items[$index]['quantity_ordered'] = $baseQty;

                // Price lookup with base quantity
                $basePrice = 0.0;
                if (!empty($this->supplier_id)) {
                    $date = !empty($this->order_date) ? $this->order_date : null;
                    $suppPrice = app(PriceMasterService::class)->supplierPrice((int)$this->supplier_id, (int)$value, $baseQty, $date);

                    if ($suppPrice !== null && $suppPrice['currency_code'] === $this->currency_code) {
                        $basePrice = (float)$suppPrice['price'];
                    } else {
                        $suppProd = SupplierProduct::where('supplier_id', $this->supplier_id)
                            ->where('product_id', $value)
                            ->first();
                        if ($suppProd && $suppProd->last_purchase_cost > 0) {
                            $basePrice = (float)$suppProd->last_purchase_cost;
                        }
                    }
                }

                $isCarton = $factor > 1.0;
                if ($isCarton) {
                    $cartonPrice = round($basePrice * $factor, 3);
                    $this->items[$index]['entered_unit_price'] = $cartonPrice;
                    $this->items[$index]['unit_cost'] = $factor > 0 ? round($cartonPrice / $factor, 6) : $basePrice;
                    $this->items[$index]['cost_per_carton'] = $cartonPrice;
                } else {
                    $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                    $this->items[$index]['unit_cost'] = round($basePrice, 6);
                    $cFactor = 1.0;
                    foreach ($units as $u) {
                        if ($u['is_carton']) {
                            $cFactor = (float)$u['conversion_factor'];
                            break;
                        }
                    }
                    $this->items[$index]['cost_per_carton'] = round($basePrice * $cFactor, 3);
                }

                // Derived breakdown
                $bd = $uomService->breakdown($baseQty, $product);
                $this->items[$index]['breakdown_formatted'] = $bd['formatted'];

                $this->syncSingleDefaultLocation($index);
            }
        } elseif ($field === 'entered_uom_id') {
            $productId = (int)($this->items[$index]['product_id'] ?? 0);
            if ($productId) {
                $units = $this->items[$index]['available_units'] ?? [];
                if (empty($units)) {
                    $units = $uomService->getAvailableUnits($productId);
                    $this->items[$index]['available_units'] = $units;
                }

                $oldFactor = (float)($this->items[$index]['conversion_factor'] ?? 1.0);
                $oldPrice = (float)($this->items[$index]['entered_unit_price'] ?? 0);
                $oldQty = (float)($this->items[$index]['entered_quantity'] ?? 1);

                $matched = null;
                foreach ($units as $u) {
                    if ($u['uom_id'] === (int)$value) {
                        $matched = $u;
                        break;
                    }
                }

                $newFactor = $matched ? (float)$matched['conversion_factor'] : 1.0;
                if ($newFactor <= 0) {
                    $newFactor = 1.0;
                }
                $this->items[$index]['conversion_factor'] = $newFactor;
                $this->items[$index]['entered_price_uom_id'] = (int)$value;

                // Switching unit converts displayed price and entered quantity so line total is preserved
                if ($oldFactor > 1.0 && $newFactor == 1.0) {
                    // Carton to Base
                    $newQty = (int) round($oldQty * $oldFactor);
                    $newPrice = $oldFactor > 0 ? round($oldPrice / $oldFactor, 3) : $oldPrice;
                } elseif ($oldFactor == 1.0 && $newFactor > 1.0) {
                    // Base to Carton
                    $newQty = $newFactor > 0 ? max(1, (int) round($oldQty / $newFactor)) : (int)$oldQty;
                    $newPrice = round($oldPrice * $newFactor, 3);
                } else {
                    $newQty = (int) round($oldQty);
                    $newPrice = $oldPrice;
                }

                $this->items[$index]['entered_quantity'] = $newQty;
                $this->items[$index]['entered_unit_price'] = $newPrice;

                $baseQty = (int) round($newQty * $newFactor);
                $this->items[$index]['quantity_ordered'] = $baseQty;

                if ($newFactor > 1.0) {
                    $this->items[$index]['unit_cost'] = round($newPrice / $newFactor, 6);
                    $this->items[$index]['cost_per_carton'] = $newPrice;
                } else {
                    $this->items[$index]['unit_cost'] = round($newPrice, 6);
                    $cFactor = 1.0;
                    foreach ($units as $u) {
                        if ($u['is_carton']) {
                            $cFactor = (float)$u['conversion_factor'];
                            break;
                        }
                    }
                    $this->items[$index]['cost_per_carton'] = round($newPrice * $cFactor, 3);
                }

                $bd = $uomService->breakdown($baseQty, $productId);
                $this->items[$index]['breakdown_formatted'] = $bd['formatted'];

                // Re-run supplier price lookup if supplier is selected
                if (!empty($this->supplier_id)) {
                    $date = !empty($this->order_date) ? $this->order_date : null;
                    $suppPrice = app(PriceMasterService::class)->supplierPrice((int)$this->supplier_id, $productId, $baseQty, $date);
                    if ($suppPrice !== null && $suppPrice['currency_code'] === $this->currency_code) {
                        $basePrice = (float)$suppPrice['price'];
                        $this->items[$index]['unit_cost'] = round($basePrice, 6);
                        $this->items[$index]['cost_per_carton'] = round($basePrice * $newFactor, 3);
                        if ($newFactor > 1.0) {
                            $this->items[$index]['entered_unit_price'] = round($basePrice * $newFactor, 3);
                        } else {
                            $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                        }
                    }
                }

                if (count($this->items[$index]['locations'] ?? []) <= 1) {
                    $this->syncSingleDefaultLocation($index);
                }
            }
        } elseif ($field === 'entered_quantity') {
            $productId = (int)($this->items[$index]['product_id'] ?? 0);
            $factor = (float)($this->items[$index]['conversion_factor'] ?? 1.0);
            $enteredQty = (float)$value;
            $baseQty = (int) round($enteredQty * $factor);
            $this->items[$index]['quantity_ordered'] = $baseQty;

            // Re-run supplier price lookup if supplier is selected
            if ($productId && !empty($this->supplier_id)) {
                $date = !empty($this->order_date) ? $this->order_date : null;
                $suppPrice = app(PriceMasterService::class)->supplierPrice((int)$this->supplier_id, $productId, $baseQty, $date);
                if ($suppPrice !== null && $suppPrice['currency_code'] === $this->currency_code) {
                    $basePrice = (float)$suppPrice['price'];
                    $this->items[$index]['unit_cost'] = round($basePrice, 6);
                    $this->items[$index]['cost_per_carton'] = round($basePrice * $factor, 3);
                    if ($factor > 1.0) {
                        $this->items[$index]['entered_unit_price'] = round($basePrice * $factor, 3);
                    } else {
                        $this->items[$index]['entered_unit_price'] = round($basePrice, 3);
                    }
                }
            }

            if ($productId) {
                $bd = $uomService->breakdown($baseQty, $productId);
                $this->items[$index]['breakdown_formatted'] = $bd['formatted'];
            }

            if (count($this->items[$index]['locations'] ?? []) <= 1) {
                $this->syncSingleDefaultLocation($index);
            }
        } elseif ($field === 'entered_unit_price') {
            $price = (float)$value;
            $factor = (float)($this->items[$index]['conversion_factor'] ?? 1.0);
            $this->items[$index]['entered_unit_price'] = $price;
            if ($factor > 1.0) {
                $this->items[$index]['unit_cost'] = $factor > 0 ? round($price / $factor, 6) : 0;
                $this->items[$index]['cost_per_carton'] = round($price, 3);
            } else {
                $this->items[$index]['unit_cost'] = round($price, 6);
                $cFactor = 1.0;
                foreach (($this->items[$index]['available_units'] ?? []) as $u) {
                    if ($u['is_carton']) {
                        $cFactor = (float)$u['conversion_factor'];
                        break;
                    }
                }
                $this->items[$index]['cost_per_carton'] = round($price * $cFactor, 3);
            }
        } elseif ($field === 'unit_cost') {
            $cost = (float)$value;
            $factor = (float)($this->items[$index]['conversion_factor'] ?? 1.0);
            $this->items[$index]['unit_cost'] = round($cost, 6);
            if ($factor > 1.0) {
                $this->items[$index]['entered_unit_price'] = round($cost * $factor, 3);
                $this->items[$index]['cost_per_carton'] = round($cost * $factor, 3);
            } else {
                $this->items[$index]['entered_unit_price'] = round($cost, 3);
                $cFactor = 1.0;
                foreach (($this->items[$index]['available_units'] ?? []) as $u) {
                    if ($u['is_carton']) {
                        $cFactor = (float)$u['conversion_factor'];
                        break;
                    }
                }
                $this->items[$index]['cost_per_carton'] = round($cost * $cFactor, 3);
            }
        } elseif ($field === 'cost_per_carton') {
            $factor = (float)($this->items[$index]['conversion_factor'] ?? 1.0);
            if ($factor > 0) {
                $this->items[$index]['unit_cost'] = round((float)$value / $factor, 6);
                if ($factor > 1.0) {
                    $this->items[$index]['entered_unit_price'] = round((float)$value, 3);
                }
            }
        }
    }

    protected function generatePoNumber(): string
    {
        $year = date('Y');
        $prefix = "PO-{$year}-";

        $latest = PurchaseOrder::where('po_number', 'like', $prefix . '%')
            ->orderBy('po_id', 'desc')
            ->first();

        if ($latest) {
            $num = (int) substr($latest->po_number, strlen($prefix));
            $nextNum = $num + 1;
        } else {
            $count = PurchaseOrder::count();
            $nextNum = $count + 1;
        }

        do {
            $code = $prefix . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT);
            $exists = PurchaseOrder::where('po_number', $code)->exists();
            if ($exists) {
                $nextNum++;
            }
        } while ($exists);

        return $code;
    }

    public function openCreateModal(): void
    {
        if (! auth()->user()?->hasPermission('Purchase & Import', 'CREATE')) {
            abort(403, 'Unauthorized action: You do not have permission to CREATE purchase orders.');
        }

        $this->reset([
            'po_id', 'supplier_id', 'warehouse_id', 'expected_delivery_date', 'item_category_filter'
        ]);
        $this->resetValidation();

        $defaultWarehouse = Warehouse::where('is_active', true)->first();
        $this->warehouse_id = $defaultWarehouse ? (string)$defaultWarehouse->warehouse_id : '';
        $this->po_number = $this->generatePoNumber();
        $this->order_date = date('Y-m-d');
        $this->currency_code = '';
        $this->status = 'DRAFT';
        $this->items = [
            $this->makeBlankItem()
        ];
        $this->isEdit = false;
        $this->showModal = true;
    }

    public function addItem(): void
    {
        $this->items[] = $this->makeBlankItem();
    }

    public function removeItem(int $index): void
    {
        if (count($this->items) > 1) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
        } else {
            $this->items = [
                $this->makeBlankItem()
            ];
        }
    }

    public function editPurchaseOrder(int $id): void
    {
        if (! auth()->user()?->hasPermission('Purchase & Import', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to EDIT purchase orders.');
        }

        $this->resetValidation();
        $po = PurchaseOrder::with([
            'items.product.baseUom',
            'items.product.defaultUom',
            'items.locations.warehouse',
            'items.locations.enteredUom',
        ])->findOrFail($id);
        $uomService = app(UomConversionService::class);

        $this->po_id = $po->po_id;
        $this->po_number = $po->po_number;
        $this->supplier_id = (string)$po->supplier_id;
        $this->warehouse_id = (string)$po->warehouse_id;
        $this->order_date = $po->order_date ? $po->order_date->format('Y-m-d') : date('Y-m-d');
        $this->expected_delivery_date = $po->expected_delivery_date ? $po->expected_delivery_date->format('Y-m-d') : '';
        $this->currency_code = $po->currency_code ?? 'OMR';
        $this->status = $po->status ?? 'DRAFT';
        $this->item_category_filter = null;

        $this->items = [];
        foreach ($po->items as $item) {
            $product = $item->product;
            $units = $product ? $uomService->getAvailableUnits($product) : [];

            $enteredUomId = $item->entered_uom_id ?: $product?->base_uom_id;
            $enteredQty = $item->entered_quantity !== null ? (float)$item->entered_quantity : (float)$item->quantity_ordered;
            $factor = $item->conversion_factor ? (float)$item->conversion_factor : 1.0;
            $baseQty = (float)$item->quantity_ordered;

            $enteredUnitPrice = $item->entered_unit_price !== null
                ? (float)$item->entered_unit_price
                : (($factor > 1.0) ? round((float)$item->unit_cost * $factor, 3) : (float)$item->unit_cost);
            $enteredPriceUomId = $item->entered_price_uom_id ?: $enteredUomId;

            $bd = $product ? $uomService->breakdown($baseQty, $product) : ['formatted' => ''];

            $locRows = [];
            if ($item->locations->isNotEmpty()) {
                foreach ($item->locations as $loc) {
                    $locBase = (float) $loc->quantity_base;
                    $locBd = $product ? $uomService->breakdown($locBase, $product) : ['formatted' => ''];
                    $locRows[] = [
                        'po_item_location_id' => $loc->po_item_location_id,
                        'warehouse_id' => (string) $loc->warehouse_id,
                        'entered_uom_id' => $loc->entered_uom_id ?: $enteredUomId,
                        'entered_quantity' => (float) $loc->entered_quantity,
                        'conversion_factor' => (float) ($loc->conversion_factor ?: 1.0),
                        'quantity_base' => $locBase,
                        'breakdown_formatted' => $locBd['formatted'],
                    ];
                }
            } else {
                $locRows[] = [
                    'po_item_location_id' => null,
                    'warehouse_id' => (string) ($item->warehouse_id ?: $po->warehouse_id),
                    'entered_uom_id' => $enteredUomId,
                    'entered_quantity' => $enteredQty,
                    'conversion_factor' => $factor,
                    'quantity_base' => $baseQty,
                    'breakdown_formatted' => $bd['formatted'],
                ];
            }

            $isSplit = count($locRows) > 1 || ((string)($locRows[0]['warehouse_id'] ?? '') !== (string)$po->warehouse_id);

            $this->items[] = [
                'po_item_id' => $item->po_item_id,
                'product_id' => (string)$item->product_id,
                'product_name' => $product?->product_name ?? '',
                'warehouse_id' => (string)($item->warehouse_id ?: $po->warehouse_id),
                'entered_uom_id' => $enteredUomId,
                'entered_quantity' => $enteredQty,
                'conversion_factor' => $factor,
                'quantity_ordered' => $baseQty,
                'quantity_received' => (float)$item->quantity_received,
                'entered_unit_price' => $enteredUnitPrice,
                'entered_price_uom_id' => $enteredPriceUomId,
                'unit_cost' => (float)$item->unit_cost,
                'cost_per_carton' => round((float)$item->unit_cost * ($factor > 1 ? $factor : 1), 3),
                'breakdown_formatted' => $bd['formatted'],
                'available_units' => $units,
                'show_locations' => $isSplit,
                'locations' => $locRows,
            ];
        }

        if (empty($this->items)) {
            $this->items = [
                $this->makeBlankItem()
            ];
        }

        $this->isEdit = true;
        $this->showModal = true;
    }

    public function viewPurchaseOrder(int $id): void
    {
        $this->view_po_id = $id;
        $this->showViewModal = true;
    }

    public function closeViewModal(): void
    {
        $this->showViewModal = false;
        $this->view_po_id = null;
    }

    protected function resolveFactorForProduct(Product $product, int $uomId, UomConversionService $uomService): ?float
    {
        $availableUnits = $uomService->getAvailableUnits($product);
        foreach ($availableUnits as $u) {
            if ($u['uom_id'] === $uomId) {
                return (float) $u['conversion_factor'];
            }
        }
        if ($uomId === (int) $product->base_uom_id) {
            return 1.0;
        }
        return null;
    }

    public function savePurchaseOrder(): void
    {
        $requiredAction = $this->po_id ? 'EDIT' : 'CREATE';
        if (! auth()->user()?->hasPermission('Purchase & Import', $requiredAction)) {
            abort(403, "Unauthorized action: You do not have permission to {$requiredAction} purchase orders.");
        }

        if (!$this->po_id && empty($this->po_number)) {
            $this->po_number = $this->generatePoNumber();
        }

        $this->validate();

        // Check supplier is active
        $supplier = Supplier::find((int) $this->supplier_id);
        if (!$supplier || !$supplier->is_active) {
            $this->addError('supplier_id', 'Selected supplier is inactive or does not exist.');
            return;
        }

        // Check primary warehouse is active
        if (!Warehouse::where('warehouse_id', (int) $this->warehouse_id)->where('is_active', true)->exists()) {
            $this->addError('warehouse_id', 'Selected primary warehouse is inactive or does not exist.');
            return;
        }

        $activeWarehouseIds = Warehouse::where('is_active', true)->pluck('warehouse_id')->flip()->all();
        $uomService = app(UomConversionService::class);
        $hasErrors = false;

        // Duplicate product check
        $seenProducts = [];
        foreach ($this->items as $idx => $itemData) {
            $pid = (int)($itemData['product_id'] ?? 0);
            if ($pid > 0) {
                if (isset($seenProducts[$pid])) {
                    $firstLine = $seenProducts[$pid] + 1;
                    $this->addError("items.{$idx}.product_id", "Already added on line {$firstLine}");
                    $hasErrors = true;
                }
                $seenProducts[$pid] = $idx;
            } else {
                $this->addError("items.{$idx}.product_id", "Please select a product for each row.");
                $hasErrors = true;
            }
        }

        // Server-side verification, conversion & location sum validation
        foreach ($this->items as $idx => $itemData) {
            $productId = (int)($itemData['product_id'] ?? 0);
            if ($productId <= 0) {
                continue;
            }

            $product = Product::with(['baseUom', 'defaultUom'])->find($productId);
            if (!$product || !$product->is_active) {
                $this->addError("items.{$idx}.product_id", "Selected product is inactive or does not exist.");
                $hasErrors = true;
                continue;
            }

            $enteredUomId = !empty($itemData['entered_uom_id']) ? (int)$itemData['entered_uom_id'] : (int)$product->base_uom_id;
            $this->items[$idx]['entered_uom_id'] = $enteredUomId;

            $enteredQty = !empty($itemData['entered_quantity']) ? (int) $itemData['entered_quantity'] : (int) round((float)($itemData['quantity_ordered'] ?? 1));
            if ($enteredQty <= 0) {
                $this->addError("items.{$idx}.entered_quantity", "Quantity must be at least 1.");
                $hasErrors = true;
                continue;
            }
            $this->items[$idx]['entered_quantity'] = $enteredQty;

            $factor = $this->resolveFactorForProduct($product, $enteredUomId, $uomService);
            if ($factor === null) {
                $this->addError("items.{$idx}.entered_uom_id", "No active conversion exists for the selected unit on this product.");
                $hasErrors = true;
                continue;
            }
            if ($factor <= 0) {
                $this->addError("items.{$idx}.entered_uom_id", "Conversion factor must be greater than zero.");
                $hasErrors = true;
                continue;
            }
            if (! $uomService->isWholeNumberFactor($factor)) {
                $this->addError("items.{$idx}.product_id", "Carton size must be a whole number of base units");
                $hasErrors = true;
                continue;
            }

            $lineBaseQty = (int) round($enteredQty * $factor);
            $this->items[$idx]['conversion_factor'] = $factor;
            $this->items[$idx]['quantity_ordered'] = $lineBaseQty;

            // Unit price calculation
            $enteredPrice = isset($itemData['entered_unit_price']) ? (float)$itemData['entered_unit_price'] : 0.0;
            $unitCost = isset($itemData['unit_cost']) ? (float)$itemData['unit_cost'] : 0.0;
            if ($enteredPrice <= 0 && $unitCost > 0) {
                $enteredPrice = ($factor > 1.0) ? round($unitCost * $factor, 3) : round($unitCost, 3);
            }
            if ($unitCost <= 0 && $enteredPrice > 0) {
                $unitCost = ($factor > 0) ? round($enteredPrice / $factor, 6) : $enteredPrice;
            }
            $this->items[$idx]['entered_unit_price'] = $enteredPrice;
            $this->items[$idx]['unit_cost'] = $unitCost;
            $this->items[$idx]['entered_price_uom_id'] = !empty($itemData['entered_price_uom_id']) ? (int)$itemData['entered_price_uom_id'] : $enteredUomId;

            // Validate & normalize delivery locations
            $rawLocations = $itemData['locations'] ?? [];
            if (empty($rawLocations)) {
                $fallbackWh = !empty($itemData['warehouse_id']) ? (string)$itemData['warehouse_id'] : $this->warehouse_id;
                $rawLocations = [[
                    'po_item_location_id' => null,
                    'warehouse_id' => $fallbackWh,
                    'entered_uom_id' => $enteredUomId,
                    'entered_quantity' => $enteredQty,
                    'conversion_factor' => $factor,
                    'quantity_base' => $lineBaseQty,
                ]];
            }

            $locBaseSum = 0;
            $normalizedLocations = [];
            $seenLineWh = [];

            foreach ($rawLocations as $lIdx => $loc) {
                $locWhId = !empty($loc['warehouse_id']) ? (int)$loc['warehouse_id'] : 0;
                if (!$locWhId) {
                    $this->addError("items.{$idx}.locations.{$lIdx}.warehouse_id", "Please select a delivery warehouse.");
                    $this->items[$idx]['show_locations'] = true;
                    $hasErrors = true;
                    continue;
                }

                if (!isset($activeWarehouseIds[$locWhId])) {
                    $this->addError("items.{$idx}.locations.{$lIdx}.warehouse_id", "Please select a valid active delivery warehouse.");
                    $this->items[$idx]['show_locations'] = true;
                    $hasErrors = true;
                    continue;
                }

                if (isset($seenLineWh[$locWhId])) {
                    $whName = Warehouse::find($locWhId)?->warehouse_name ?? "Warehouse #{$locWhId}";
                    $this->addError("items.{$idx}.locations.{$lIdx}.warehouse_id", "Warehouse '{$whName}' selected twice on this line.");
                    $this->items[$idx]['show_locations'] = true;
                    $hasErrors = true;
                    continue;
                }
                $seenLineWh[$locWhId] = true;

                $locUomId = !empty($loc['entered_uom_id']) ? (int)$loc['entered_uom_id'] : $enteredUomId;
                $locEnteredQty = isset($loc['entered_quantity']) && $loc['entered_quantity'] !== ''
                    ? (int)$loc['entered_quantity']
                    : 0;

                if ($locEnteredQty <= 0) {
                    $this->addError("items.{$idx}.locations.{$lIdx}.entered_quantity", "Location quantity must be at least 1.");
                    $this->items[$idx]['show_locations'] = true;
                    $hasErrors = true;
                    continue;
                }

                $locFactor = $this->resolveFactorForProduct($product, $locUomId, $uomService);
                if ($locFactor === null || $locFactor <= 0) {
                    $this->addError("items.{$idx}.locations.{$lIdx}.entered_uom_id", "Invalid UOM for this product.");
                    $this->items[$idx]['show_locations'] = true;
                    $hasErrors = true;
                    continue;
                }
                if (! $uomService->isWholeNumberFactor($locFactor)) {
                    $this->addError("items.{$idx}.product_id", "Carton size must be a whole number of base units");
                    $this->items[$idx]['show_locations'] = true;
                    $hasErrors = true;
                    continue;
                }

                $locBaseQty = (int) round($locEnteredQty * $locFactor);
                $locBaseSum += $locBaseQty;

                $normalizedLocations[] = [
                    'po_item_location_id' => $loc['po_item_location_id'] ?? null,
                    'warehouse_id' => $locWhId,
                    'entered_uom_id' => $locUomId,
                    'entered_quantity' => $locEnteredQty,
                    'conversion_factor' => $locFactor,
                    'quantity_base' => $locBaseQty,
                    'breakdown_formatted' => $uomService->breakdown($locBaseQty, $product)['formatted'],
                ];
            }

            $this->items[$idx]['locations'] = $normalizedLocations;

            if ($locBaseSum !== $lineBaseQty) {
                $diff = $lineBaseQty - $locBaseSum;

                $formatCartonQty = function ($baseQty) use ($uomService, $product) {
                    $bd = $uomService->breakdown($baseQty, $product);
                    $c = $bd['cartons'];
                    $l = $bd['loose'];
                    $baseCode = $bd['base_uom']?->uom_code ?? 'NOS';
                    if ($bd['has_carton']) {
                        if ($c > 0 && $l > 0) {
                            return "{$c} CTN + {$l} {$baseCode}";
                        } elseif ($c > 0) {
                            return "{$c} CTN";
                        } else {
                            return "{$l} {$baseCode}";
                        }
                    }
                    return "{$baseQty} {$baseCode}";
                };

                $allocText = $formatCartonQty($locBaseSum);
                $lineText = $formatCartonQty($lineBaseQty);
                $diffText = $formatCartonQty(abs($diff));

                if ($diff > 0) {
                    $msg = "Allocated {$allocText}, line needs {$lineText} ({$diffText} short)";
                } else {
                    $msg = "Allocated {$allocText}, line needs {$lineText} ({$diffText} exceeded)";
                }

                $this->addError("items.{$idx}.locations", $msg);
                $this->items[$idx]['show_locations'] = true;
                $hasErrors = true;
            }
        }

        if ($hasErrors) {
            $this->dispatch('focus-first-error');
            return;
        }

        try {
            DB::transaction(function () {
                $isNew = !$this->po_id;
                $userId = auth()->id() ?? 1;

                $approvedBy = null;
                if ($this->status === 'APPROVED') {
                    $approvedBy = $userId;
                }

                $po = PurchaseOrder::updateOrCreate(
                    ['po_id' => $this->po_id],
                    [
                        'po_number' => trim($this->po_number),
                        'supplier_id' => (int)$this->supplier_id,
                        'warehouse_id' => (int)$this->warehouse_id,
                        'order_date' => $this->order_date,
                        'expected_delivery_date' => $this->expected_delivery_date ?: null,
                        'currency_code' => strtoupper(trim($this->currency_code)),
                        'status' => $this->status,
                        'created_by' => $isNew ? $userId : DB::raw('created_by'),
                        'approved_by' => $this->status === 'APPROVED' ? ($approvedBy ?: DB::raw('approved_by')) : ($this->status === 'DRAFT' ? null : DB::raw('approved_by')),
                    ]
                );

                // Sync items with dual unit & multi-location tracking
                $existingItemIds = [];
                foreach ($this->items as $itemData) {
                    $locations = $itemData['locations'] ?? [];
                    $itemWarehouseId = count($locations) === 1
                        ? (int) $locations[0]['warehouse_id']
                        : null; // null = split across multiple locations / falls back to primary

                    $item = PurchaseOrderItem::updateOrCreate(
                        [
                            'po_item_id' => $itemData['po_item_id'] ?? null,
                            'po_id' => $po->po_id,
                        ],
                        [
                            'product_id' => (int)$itemData['product_id'],
                            'warehouse_id' => $itemWarehouseId,
                            'entered_uom_id' => (int)$itemData['entered_uom_id'],
                            'entered_quantity' => (float)$itemData['entered_quantity'],
                            'conversion_factor' => (float)$itemData['conversion_factor'],
                            'quantity_ordered' => (float)$itemData['quantity_ordered'],
                            'quantity_received' => (float)($itemData['quantity_received'] ?? 0),
                            'unit_cost' => (float)$itemData['unit_cost'],
                            'entered_unit_price' => (float)($itemData['entered_unit_price'] ?? $itemData['unit_cost']),
                            'entered_price_uom_id' => !empty($itemData['entered_price_uom_id']) ? (int)$itemData['entered_price_uom_id'] : (int)$itemData['entered_uom_id'],
                        ]
                    );
                    $existingItemIds[] = $item->po_item_id;

                    // Sync per-item locations
                    $keptLocIds = [];
                    foreach ($locations as $locData) {
                        $locRow = PurchaseOrderItemLocation::updateOrCreate(
                            [
                                'po_item_location_id' => $locData['po_item_location_id'] ?? null,
                                'po_item_id' => $item->po_item_id,
                            ],
                            [
                                'warehouse_id' => (int)$locData['warehouse_id'],
                                'entered_quantity' => (float)$locData['entered_quantity'],
                                'entered_uom_id' => (int)$locData['entered_uom_id'],
                                'conversion_factor' => (float)$locData['conversion_factor'],
                                'quantity_base' => (float)$locData['quantity_base'],
                            ]
                        );
                        $keptLocIds[] = $locRow->po_item_location_id;
                    }

                    PurchaseOrderItemLocation::where('po_item_id', $item->po_item_id)
                        ->whereNotIn('po_item_location_id', $keptLocIds)
                        ->delete();

                    // Update or seed supplier_products last purchase cost (per base unit)
                    SupplierProduct::updateOrCreate(
                        [
                            'supplier_id' => (int)$this->supplier_id,
                            'product_id' => (int)$itemData['product_id'],
                        ],
                        [
                            'last_purchase_cost' => (float)$itemData['unit_cost'],
                        ]
                    );
                }

                // Remove deleted items if editing
                if (!$isNew) {
                    PurchaseOrderItem::where('po_id', $po->po_id)
                        ->whereNotIn('po_item_id', $existingItemIds)
                        ->delete();
                }

                // Auto-convert/sync to Shipping Manifest when status is SHIPPED
                if ($this->status === 'SHIPPED') {
                    $this->syncShipmentForPO($po);
                }
            });

            session()->flash('message', $this->isEdit ? 'Purchase Order updated successfully.' : 'Purchase Order created successfully.');
            $this->dispatch('notify', type: 'success', title: 'Purchase Order Saved', message: 'PO ' . $this->po_number . ' ' . ($this->isEdit ? 'updated' : 'created') . ' successfully.');
            $this->showModal = false;
        } catch (\Throwable $e) {
            $this->addError('general', 'Failed to save purchase order: ' . $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Save Failed', message: $e->getMessage());
        }
    }

    protected function syncShipmentForPO(PurchaseOrder $po): ImportShipment
    {
        $existingShipment = ImportShipment::where('po_id', $po->po_id)->first();
        if (!$existingShipment) {
            $year = date('Y');
            $prefix = "SHIP-{$year}-";
            $latest = ImportShipment::where('shipment_ref', 'like', $prefix . '%')
                ->orderBy('shipment_id', 'desc')
                ->first();

            $nextNum = $latest ? ((int) substr($latest->shipment_ref, strlen($prefix)) + 1) : (ImportShipment::count() + 1);

            do {
                $shipmentRef = $prefix . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT);
                $exists = ImportShipment::where('shipment_ref', $shipmentRef)->exists();
                if ($exists) {
                    $nextNum++;
                }
            } while ($exists);

            return ImportShipment::create([
                'shipment_ref' => $shipmentRef,
                'po_id' => $po->po_id,
                'port_of_entry' => 'Sohar Port Customs Station',
                'stage' => 'IN_TRANSIT',
                'eta_date' => $po->expected_delivery_date ?: date('Y-m-d', strtotime('+14 days')),
            ]);
        } else {
            if ($existingShipment->stage === 'ORDERED') {
                $existingShipment->stage = 'IN_TRANSIT';
                $existingShipment->save();
            }
            return $existingShipment;
        }
    }

    public function quickApprovePO(int $id): void
    {
        if (! auth()->user()?->hasPermission('Purchase & Import', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to APPROVE purchase orders.');
        }

        $po = PurchaseOrder::findOrFail($id);
        $po->status = 'APPROVED';
        $po->approved_by = auth()->id() ?? 1;
        $po->save();

        $this->dispatch('notify', type: 'success', title: 'PO Approved', message: "Purchase Order {$po->po_number} has been approved.");
    }

    public function quickShipPO(int $id): void
    {
        if (! auth()->user()?->hasPermission('Purchase & Import', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to SHIP purchase orders.');
        }

        $po = PurchaseOrder::findOrFail($id);
        $po->status = 'SHIPPED';
        $po->save();

        $shipment = $this->syncShipmentForPO($po);

        $this->dispatch('notify', type: 'success', title: 'PO Dispatched & Shipped', message: "PO {$po->po_number} marked as Shipped and converted to Shipment {$shipment->shipment_ref} in the Shipping Register!");
    }

    public function confirmDeletePO(int $id, string $poNumber): void
    {
        $this->itemToDeleteId = $id;
        $this->itemToDeleteNumber = $poNumber;
        $this->showItemDeleteModal = true;
    }

    public function executeDeleteItem(): void
    {
        $this->showItemDeleteModal = false;
        if ($this->itemToDeleteId) {
            $this->deletePurchaseOrder($this->itemToDeleteId);
        }
        $this->reset(['itemToDeleteId', 'itemToDeleteNumber']);
    }

    public function deletePurchaseOrder(int $id): void
    {
        if (! auth()->user()?->hasPermission('Purchase & Import', 'DELETE')) {
            abort(403, 'Unauthorized action: You do not have permission to DELETE purchase orders.');
        }

        $po = PurchaseOrder::find($id);
        if ($po) {
            if ($po->shipments()->exists() || $po->grns()->exists()) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete PO', message: "Cannot delete PO '{$po->po_number}' because shipments or goods receipts are linked to it.");
                return;
            }

            try {
                $number = $po->po_number;
                $po->items()->delete();
                $po->delete();
                $this->dispatch('notify', type: 'warning', title: 'PO Removed', message: "Purchase Order '{$number}' deleted successfully.");
            } catch (\Throwable $e) {
                $this->dispatch('notify', type: 'error', title: 'Cannot Delete PO', message: "Cannot delete Purchase Order: " . $e->getMessage());
            }
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'supplier_filter', 'warehouse_filter', 'status_filter', 'date_from', 'date_to']);
        $this->resetPage();
    }

    public function render()
    {
        $query = PurchaseOrder::with([
            'supplier:supplier_id,supplier_name,supplier_code,currency_code,country',
            'warehouse:warehouse_id,warehouse_name,warehouse_code',
            'items:po_item_id,po_id,product_id,warehouse_id,entered_uom_id,entered_quantity,conversion_factor,quantity_ordered,quantity_received,unit_cost,entered_unit_price,entered_price_uom_id',
            'items.product:product_id,sku_code,product_name,base_uom_id,default_uom_id',
            'items.product.baseUom:uom_id,uom_code,uom_name',
            'items.enteredUom:uom_id,uom_code,uom_name',
            'items.enteredPriceUom:uom_id,uom_code,uom_name',
            'items.warehouse:warehouse_id,warehouse_name,warehouse_code',
            'items.locations.warehouse:warehouse_id,warehouse_name,warehouse_code',
        ]);

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('po_number', 'like', '%' . $this->search . '%')
                  ->orWhereHas('supplier', function ($sq) {
                      $sq->where('supplier_name', 'like', '%' . $this->search . '%')
                        ->orWhere('supplier_code', 'like', '%' . $this->search . '%');
                  })
                  ->orWhereHas('warehouse', function ($wq) {
                      $wq->where('warehouse_name', 'like', '%' . $this->search . '%')
                        ->orWhere('warehouse_code', 'like', '%' . $this->search . '%');
                  })
                  ->orWhereHas('items.locations.warehouse', function ($lwq) {
                      $lwq->where('warehouse_name', 'like', '%' . $this->search . '%')
                          ->orWhere('warehouse_code', 'like', '%' . $this->search . '%');
                  });
            });
        }

        if ($this->supplier_filter) {
            $query->where('supplier_id', $this->supplier_filter);
        }

        if ($this->warehouse_filter) {
            $whFilter = $this->warehouse_filter;
            $query->where(function ($q) use ($whFilter) {
                $q->where('warehouse_id', $whFilter)
                  ->orWhereHas('items', function ($iq) use ($whFilter) {
                      $iq->where('warehouse_id', $whFilter)
                         ->orWhereHas('locations', fn ($lq) => $lq->where('warehouse_id', $whFilter));
                  });
            });
        }

        if ($this->status_filter) {
            $query->where('status', $this->status_filter);
        }

        if ($this->date_from) {
            $query->whereDate('order_date', '>=', $this->date_from);
        }

        if ($this->date_to) {
            $query->whereDate('order_date', '<=', $this->date_to);
        }

        // Metrics for summary cards
        $metrics = [
            'total_pos' => PurchaseOrder::count(),
            'approved_pos' => PurchaseOrder::where('status', 'APPROVED')->count(),
            'shipped_pos' => PurchaseOrder::where('status', 'SHIPPED')->count(),
            'draft_pos' => PurchaseOrder::where('status', 'DRAFT')->count(),
            'completed_pos' => PurchaseOrder::where('status', 'COMPLETED')->count(),
        ];

        $suppliers = Supplier::where('is_active', true)
            ->select(['supplier_id', 'supplier_name', 'supplier_code', 'currency_code', 'country'])
            ->orderBy('supplier_name')
            ->get();

        $warehouses = Warehouse::where('is_active', true)
            ->select(['warehouse_id', 'warehouse_name', 'warehouse_code'])
            ->orderBy('warehouse_name')
            ->get();

        $categories = ProductCategory::orderBy('category_name')
            ->get(['category_id', 'category_name']);

        $selectedPoDetails = null;
        if ($this->view_po_id) {
            $selectedPoDetails = PurchaseOrder::with([
                'supplier:supplier_id,supplier_name,supplier_code,currency_code,country',
                'warehouse:warehouse_id,warehouse_name,warehouse_code',
                'items.product:product_id,sku_code,product_name,pack_size,base_uom_id,default_uom_id',
                'items.product.baseUom:uom_id,uom_name,uom_code',
                'items.product.defaultUom:uom_id,uom_name,uom_code',
                'items.enteredUom:uom_id,uom_name,uom_code',
                'items.enteredPriceUom:uom_id,uom_name,uom_code',
                'items.warehouse:warehouse_id,warehouse_name,warehouse_code',
                'items.locations.warehouse:warehouse_id,warehouse_name,warehouse_code',
                'items.locations.enteredUom:uom_id,uom_name,uom_code',
                'items.grnItems.warehouse:warehouse_id,warehouse_name,warehouse_code',
                'items.grnItems.grn:grn_id,warehouse_id,grn_number',
                'creator:user_id,full_name',
                'approver:user_id,full_name',
                'shipments:shipment_id,po_id,shipment_ref,stage',
                'grns:grn_id,po_id,grn_number,received_date,warehouse_id',
            ])->find($this->view_po_id);
        }

        return view('livewire.purchase-import.purchase-order-management', [
            'purchaseOrders' => $query->orderBy('po_id', 'desc')->paginate(10),
            'metrics' => $metrics,
            'suppliers' => $suppliers,
            'warehouses' => $warehouses,
            'categories' => $categories,
            'selectedPoDetails' => $selectedPoDetails,
        ])->layout('layouts.app');
    }
}
