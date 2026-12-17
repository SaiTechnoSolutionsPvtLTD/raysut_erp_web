<?php

namespace App\Livewire\PurchaseImport;

use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptNote;
use App\Models\ImportShipment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockBatch;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FinancePostingService;
use App\Services\StockLedgerService;
use App\Services\UomConversionService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class GoodsReceiptManagement extends Component
{
    use WithPagination;

    // Filter properties
    public string $search = '';
    public string $warehouse_filter = '';
    public string $discrepancy_filter = '';
    public string $date_from = '';
    public string $date_to = '';

    // Create / Edit Modal State
    public bool $showModal = false;
    public bool $isEdit = false;
    public ?int $grn_id = null;

    // Form fields
    public string $grn_number = '';
    public string $po_id = '';
    public string $shipment_id = '';
    public string $warehouse_id = ''; // Optional default warehouse to pre-fill new lines
    public string $received_date = '';
    public string $received_by = '';
    public bool $has_discrepancy = false;
    public string $discrepancy_notes = '';

    // Item rows array
    public array $items = [];

    // Selected PO Info preview text
    public ?string $selected_po_info = null;

    // View Details Modal State
    public bool $showViewModal = false;
    public ?int $view_grn_id = null;

    // Delete Confirmation Modal State
    public bool $showItemDeleteModal = false;
    public int $itemToDeleteId = 0;
    public string $itemToDeleteNumber = '';

    protected function rules(): array
    {
        return [
            'grn_number' => 'required|string|max:40|unique:goods_receipt_notes,grn_number,' . ($this->grn_id ?? 'NULL') . ',grn_id',
            'po_id' => 'required|exists:purchase_orders,po_id',
            'warehouse_id' => 'nullable|exists:warehouses,warehouse_id',
            'received_date' => 'required|date',
            'items' => 'required|array|min:1',
            'items.*.warehouse_id' => 'required|exists:warehouses,warehouse_id',
            'items.*.entered_quantity' => 'nullable|integer|min:0',
            'items.*.quantity_received' => 'required|integer|min:0',
        ];
    }

    protected array $messages = [
        'grn_number.required' => 'GRN reference number is required.',
        'grn_number.unique' => 'This GRN number has already been generated.',
        'po_id.required' => 'Please select an associated Purchase Order.',
        'warehouse_id.exists' => 'Selected default warehouse is invalid.',
        'received_date.required' => 'Please enter the received date.',
        'items.required' => 'At least one item line must be received.',
        'items.*.warehouse_id.required' => 'Please select a receiving warehouse for every item line.',
        'items.*.warehouse_id.exists' => 'Selected receiving warehouse is invalid.',
        'items.*.entered_quantity.integer' => 'Quantity must be a whole number.',
        'items.*.entered_quantity.min' => 'Received quantity cannot be negative.',
        'items.*.quantity_received.required' => 'Please enter received quantity for all items.',
        'items.*.quantity_received.integer' => 'Quantity must be a whole number.',
        'items.*.quantity_received.min' => 'Received quantity cannot be negative.',
    ];

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingWarehouseFilter(): void
    {
        $this->resetPage();
    }

    public function updatingDiscrepancyFilter(): void
    {
        $this->resetPage();
    }

    public function mount(): void
    {
        $this->received_date = date('Y-m-d');
        $this->received_by = (string) (Auth::id() ?? User::first()?->user_id ?? 1);
    }

    public function generateGrnNumber(): string
    {
        $year = date('Y');
        $lastGrn = GoodsReceiptNote::latest('grn_id')->first();
        $nextNumber = $lastGrn ? ($lastGrn->grn_id + 1) : 1;
        return 'GRN-' . $year . '-' . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function updatedWarehouseId($value): void
    {
        // Header default warehouse only pre-fills lines that don't have a warehouse selected yet
        if (!empty($value)) {
            foreach ($this->items as $idx => $item) {
                if (empty($item['warehouse_id'])) {
                    $this->items[$idx]['warehouse_id'] = (string) $value;
                }
            }
        }
    }

    public function updatedPoId($value): void
    {
        if (!$value) {
            $this->selected_po_info = null;
            $this->items = [];
            return;
        }

        $po = PurchaseOrder::with([
            'supplier',
            'warehouse',
            'items.product.baseUom',
            'items.product.defaultUom',
            'items.locations.warehouse',
            'items.locations.enteredUom',
            'shipments',
        ])->find($value);

        if (!$po) {
            $this->selected_po_info = null;
            $this->items = [];
            return;
        }

        $this->warehouse_id = (string) ($po->warehouse_id ?? '');

        // Auto-select linked shipment if available
        $latestShipment = $po->shipments->last();
        if ($latestShipment) {
            $this->shipment_id = (string) $latestShipment->shipment_id;
        }

        $this->selected_po_info = "PO: {$po->po_number} • Supplier: {$po->supplier?->supplier_name} • Primary WH: {$po->warehouse?->warehouse_name}";

        $uomService = app(UomConversionService::class);

        $this->items = [];
        foreach ($po->items as $poItem) {
            $product = $poItem->product;
            $units = $product ? $uomService->getAvailableUnits($product) : [];
            $existingGrnLines = GoodsReceiptItem::with('grn:grn_id,warehouse_id')
                ->where('po_item_id', $poItem->po_item_id)
                ->when($this->grn_id, fn ($q) => $q->where('grn_id', '!=', $this->grn_id))
                ->get();

            $totalPrevReceived = (float) $existingGrnLines->sum('quantity_received');

            if ($poItem->locations && $poItem->locations->isNotEmpty()) {
                foreach ($poItem->locations as $locIndex => $loc) {
                    $locWhId = (int) $loc->warehouse_id;
                    $locPrevReceived = (float) $existingGrnLines->filter(function ($gi) use ($locWhId) {
                        $giWh = (int) ($gi->warehouse_id ?: ($gi->grn?->warehouse_id ?? 0));
                        return $giWh === $locWhId;
                    })->sum('quantity_received');

                    $locOrdered = (int) round((float) $loc->quantity_base);
                    $locRemaining = max(0, (int) round($locOrdered - $locPrevReceived));

                    $targetUomId = $loc->entered_uom_id ?: $poItem->entered_uom_id;
                    $selectedUnit = null;
                    if ($targetUomId) {
                        foreach ($units as $u) {
                            if ($u['uom_id'] === (int) $targetUomId) {
                                $selectedUnit = $u;
                                break;
                            }
                        }
                    }
                    if (!$selectedUnit && !empty($units)) {
                        $selectedUnit = $units[0];
                    }

                    $enteredUomId = $selectedUnit ? $selectedUnit['uom_id'] : $product?->base_uom_id;
                    $factor = $selectedUnit ? (float) $selectedUnit['conversion_factor'] : 1.0;
                    $enteredQty = $factor > 0 ? (int) round($locRemaining / $factor) : $locRemaining;
                    $bd = $product ? $uomService->breakdown($locRemaining, $product) : ['formatted' => ''];

                    $this->items[] = [
                        'po_item_id' => $poItem->po_item_id,
                        'product_id' => $poItem->product_id,
                        'product_name' => $product?->product_name ?? 'Product #' . $poItem->product_id,
                        'sku_code' => $product?->sku_code ?? '',
                        'warehouse_id' => (string) $locWhId,
                        'unit_cost' => (float) $poItem->unit_cost,
                        'quantity_ordered' => $locOrdered,
                        'previously_received' => $locPrevReceived,
                        'entered_uom_id' => $enteredUomId,
                        'conversion_factor' => $factor,
                        'entered_quantity' => $enteredQty,
                        'quantity_received' => $locRemaining,
                        'breakdown_formatted' => $bd['formatted'],
                        'available_units' => $units,
                        'batch_number' => 'BATCH-' . strtoupper(substr($product?->sku_code ?? 'ITEM', 0, 8)) . '-' . date('Ymd'),
                        'manufacture_date' => date('Y-m-d', strtotime('-1 month')),
                        'expiry_date' => date('Y-m-d', strtotime('+3 years')),
                    ];
                }
            } else {
                $remainingOrdered = max(0, (float) $poItem->quantity_ordered - $totalPrevReceived);

                $selectedUnit = null;
                if ($poItem->entered_uom_id) {
                    foreach ($units as $u) {
                        if ($u['uom_id'] === (int) $poItem->entered_uom_id) {
                            $selectedUnit = $u;
                            break;
                        }
                    }
                }
                if (!$selectedUnit && !empty($units)) {
                    $selectedUnit = $units[0];
                }

                $enteredUomId = $selectedUnit ? $selectedUnit['uom_id'] : $product?->base_uom_id;
                $factor = $selectedUnit ? (float) $selectedUnit['conversion_factor'] : 1.0;
                $enteredQty = $factor > 0 ? (int) round($remainingOrdered / $factor) : (int) round($remainingOrdered);
                $bd = $product ? $uomService->breakdown($remainingOrdered, $product) : ['formatted' => ''];

                $this->items[] = [
                    'po_item_id' => $poItem->po_item_id,
                    'product_id' => $poItem->product_id,
                    'product_name' => $product?->product_name ?? 'Product #' . $poItem->product_id,
                    'sku_code' => $product?->sku_code ?? '',
                    'warehouse_id' => (string) ($poItem->warehouse_id ?: $po->warehouse_id),
                    'unit_cost' => (float) $poItem->unit_cost,
                    'quantity_ordered' => (float) $poItem->quantity_ordered,
                    'previously_received' => $totalPrevReceived,
                    'entered_uom_id' => $enteredUomId,
                    'conversion_factor' => $factor,
                    'entered_quantity' => $enteredQty,
                    'quantity_received' => $remainingOrdered,
                    'breakdown_formatted' => $bd['formatted'],
                    'available_units' => $units,
                    'batch_number' => 'BATCH-' . strtoupper(substr($product?->sku_code ?? 'ITEM', 0, 8)) . '-' . date('Ymd'),
                    'manufacture_date' => date('Y-m-d', strtotime('-1 month')),
                    'expiry_date' => date('Y-m-d', strtotime('+3 years')),
                ];
            }
        }
    }

    public function addExtraLocationLine(int $sourceIndex): void
    {
        if (!isset($this->items[$sourceIndex])) {
            return;
        }
        $src = $this->items[$sourceIndex];
        $newLine = [
            'po_item_id' => $src['po_item_id'],
            'product_id' => $src['product_id'],
            'product_name' => $src['product_name'],
            'sku_code' => $src['sku_code'],
            'warehouse_id' => $this->warehouse_id ?: '',
            'unit_cost' => $src['unit_cost'],
            'quantity_ordered' => $src['quantity_ordered'],
            'previously_received' => $src['previously_received'] ?? 0,
            'entered_uom_id' => $src['entered_uom_id'],
            'conversion_factor' => $src['conversion_factor'],
            'entered_quantity' => 0,
            'quantity_received' => 0,
            'breakdown_formatted' => '',
            'available_units' => $src['available_units'],
            'batch_number' => $src['batch_number'],
            'manufacture_date' => $src['manufacture_date'],
            'expiry_date' => $src['expiry_date'],
        ];

        array_splice($this->items, $sourceIndex + 1, 0, [$newLine]);
        $this->items = array_values($this->items);
    }

    public function removeGrnItem(int $index): void
    {
        if (count($this->items) > 1 && isset($this->items[$index])) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
        }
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
        $productId = (int)($this->items[$index]['product_id'] ?? 0);

        if ($field === 'entered_uom_id') {
            $units = $this->items[$index]['available_units'] ?? [];
            if (empty($units) && $productId) {
                $units = $uomService->getAvailableUnits($productId);
                $this->items[$index]['available_units'] = $units;
            }

            $matched = null;
            foreach ($units as $u) {
                if ($u['uom_id'] === (int)$value) {
                    $matched = $u;
                    break;
                }
            }

            $factor = $matched ? (float)$matched['conversion_factor'] : 1.0;
            $this->items[$index]['conversion_factor'] = $factor;

            $enteredQty = (float)($this->items[$index]['entered_quantity'] ?? 0);
            $baseQty = (int) round($enteredQty * $factor);
            $this->items[$index]['quantity_received'] = $baseQty;

            if ($productId) {
                $bd = $uomService->breakdown($baseQty, $productId);
                $this->items[$index]['breakdown_formatted'] = $bd['formatted'];
            }
        } elseif ($field === 'entered_quantity') {
            $factor = (float)($this->items[$index]['conversion_factor'] ?? 1.0);
            $enteredQty = (float)$value;
            $baseQty = (int) round($enteredQty * $factor);
            $this->items[$index]['quantity_received'] = $baseQty;

            if ($productId) {
                $bd = $uomService->breakdown($baseQty, $productId);
                $this->items[$index]['breakdown_formatted'] = $bd['formatted'];
            }
        } elseif ($field === 'quantity_received') {
            $factor = (float)($this->items[$index]['conversion_factor'] ?? 1.0);
            $baseQty = (float)$value;
            if ($factor > 0) {
                $this->items[$index]['entered_quantity'] = (int) round($baseQty / $factor);
            }
            if ($productId) {
                $bd = $uomService->breakdown($baseQty, $productId);
                $this->items[$index]['breakdown_formatted'] = $bd['formatted'];
            }
        }
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->isEdit = false;
        $this->grn_id = null;
        $this->grn_number = $this->generateGrnNumber();
        $this->po_id = '';
        $this->shipment_id = '';
        $this->warehouse_id = '';
        $this->received_date = date('Y-m-d');
        $this->received_by = (string) (Auth::id() ?? User::first()?->user_id ?? 1);
        $this->has_discrepancy = false;
        $this->discrepancy_notes = '';
        $this->selected_po_info = null;
        $this->items = [];
        $this->showModal = true;
    }

    public function openEditModal(int $grnId): void
    {
        $this->resetValidation();
        $grn = GoodsReceiptNote::with([
            'items.product.baseUom',
            'items.product.defaultUom',
            'items.batch',
            'items.warehouse',
            'purchaseOrder.supplier',
        ])->find($grnId);
        if (!$grn) return;

        $uomService = app(UomConversionService::class);

        $this->grn_id = $grn->grn_id;
        $this->isEdit = true;
        $this->grn_number = $grn->grn_number;
        $this->po_id = (string) $grn->po_id;
        $this->shipment_id = (string) ($grn->shipment_id ?? '');
        $this->warehouse_id = (string) $grn->warehouse_id;
        $this->received_date = $grn->received_date ? $grn->received_date->format('Y-m-d') : date('Y-m-d');
        $this->received_by = (string) ($grn->received_by ?? Auth::id() ?? 1);
        $this->has_discrepancy = (bool) $grn->has_discrepancy;

        $po = $grn->purchaseOrder;
        if ($po) {
            $this->selected_po_info = "PO: {$po->po_number} • Supplier: {$po->supplier?->supplier_name}";
        }

        $this->items = [];
        foreach ($grn->items as $item) {
            $product = $item->product;
            $units = $product ? $uomService->getAvailableUnits($product) : [];

            $enteredUomId = $item->entered_uom_id ?: $product?->base_uom_id;
            $factor = $item->conversion_factor ? (float)$item->conversion_factor : 1.0;
            $enteredQty = $item->entered_quantity !== null ? (float)$item->entered_quantity : ($factor > 0 ? (float)$item->quantity_received / $factor : (float)$item->quantity_received);

            $bd = $product ? $uomService->breakdown((float)$item->quantity_received, $product) : ['formatted' => ''];

            $this->items[] = [
                'po_item_id' => $item->po_item_id,
                'product_id' => $item->product_id,
                'product_name' => $item->product?->product_name ?? 'Product #' . $item->product_id,
                'sku_code' => $item->product?->sku_code ?? '',
                'warehouse_id' => (string) ($item->warehouse_id ?: $grn->warehouse_id),
                'unit_cost' => (float) ($item->poItem?->unit_cost ?? 0),
                'quantity_ordered' => (float) $item->quantity_ordered,
                'previously_received' => 0,
                'entered_uom_id' => $enteredUomId,
                'conversion_factor' => $factor,
                'entered_quantity' => $enteredQty,
                'quantity_received' => (float) $item->quantity_received,
                'breakdown_formatted' => $bd['formatted'],
                'available_units' => $units,
                'batch_number' => $item->batch?->batch_number ?? ('BATCH-' . date('Ymd')),
                'manufacture_date' => $item->batch?->manufacture_date ? $item->batch->manufacture_date->format('Y-m-d') : date('Y-m-d', strtotime('-1 month')),
                'expiry_date' => $item->batch?->expiry_date ? $item->batch->expiry_date->format('Y-m-d') : date('Y-m-d', strtotime('+3 years')),
            ];
        }

        $this->showModal = true;
    }

    public function saveGrn(): void
    {
        // Backwards compatibility fallback: if a caller only sets header warehouse_id, fill blank line warehouses
        if (!empty($this->warehouse_id)) {
            foreach ($this->items as $idx => $itemData) {
                if (empty($itemData['warehouse_id'])) {
                    $this->items[$idx]['warehouse_id'] = $this->warehouse_id;
                }
            }
        }

        $this->validate();

        // Ensure every line warehouse is active
        $activeWarehouseIds = Warehouse::where('is_active', true)->pluck('warehouse_id')->flip()->all();
        foreach ($this->items as $idx => $itemData) {
            $whId = (int) ($itemData['warehouse_id'] ?? 0);
            if (!$whId || !isset($activeWarehouseIds[$whId])) {
                $this->addError("items.{$idx}.warehouse_id", "Receiving warehouse must be an active warehouse.");
                return;
            }
        }

        if (!empty($this->warehouse_id) && !isset($activeWarehouseIds[(int) $this->warehouse_id])) {
            $this->addError('warehouse_id', 'Default warehouse must be an active warehouse.');
            return;
        }

        $uomService = app(UomConversionService::class);

        // Pre-calculate server-side base quantities
        foreach ($this->items as $idx => $itemData) {
            $productId = (int)($itemData['product_id'] ?? 0);
            $product = Product::with(['baseUom', 'defaultUom'])->find($productId);

            $enteredUomId = !empty($itemData['entered_uom_id']) ? (int)$itemData['entered_uom_id'] : (int)($product?->base_uom_id ?? 1);
            $this->items[$idx]['entered_uom_id'] = $enteredUomId;

            // Factor resolution
            $factor = 1.0;
            if ($product) {
                $units = $uomService->getAvailableUnits($product);
                foreach ($units as $u) {
                    if ($u['uom_id'] === $enteredUomId) {
                        $factor = (float)$u['conversion_factor'];
                        break;
                    }
                }
            }
            if (! $uomService->isWholeNumberFactor($factor)) {
                $this->addError("items.{$idx}.product_id", "Carton size must be a whole number of base units");
                return;
            }
            $this->items[$idx]['conversion_factor'] = $factor;

            // Compute quantity_received strictly from entered_quantity * factor if entered_quantity is given
            if (isset($itemData['entered_quantity']) && $itemData['entered_quantity'] !== '' && $itemData['entered_quantity'] !== null) {
                $this->items[$idx]['quantity_received'] = (int) round((int)$itemData['entered_quantity'] * $factor);
            } else {
                $this->items[$idx]['quantity_received'] = (int) round((float)($itemData['quantity_received'] ?? 0));
                $this->items[$idx]['entered_quantity'] = (int) $this->items[$idx]['quantity_received'];
            }
        }

        $wasEdit = (bool) ($this->isEdit && $this->grn_id);

        if ($wasEdit) {
            $activeLinkedBills = SupplierBill::where('grn_id', (int) $this->grn_id)
                ->where('status', '!=', 'VOID')
                ->get();

            foreach ($activeLinkedBills as $linkedBill) {
                if ($linkedBill->hasActivePayments() || $linkedBill->hasActiveDebitNotes()) {
                    $this->dispatch(
                        'notify',
                        type: 'error',
                        title: 'Action Blocked',
                        message: "Cannot edit GRN {$this->grn_number}: linked supplier bill {$linkedBill->bill_no} already has payments or debit notes."
                    );

                    return;
                }
            }
        }

        $grn = DB::transaction(function () use ($wasEdit) {
            // Check for discrepancies: compare line received vs ordered (or grouped per PO item if split manually)
            $detectedDiscrepancy = false;
            $byPoItem = [];
            foreach ($this->items as $item) {
                $poiId = $item['po_item_id'] ?? null;
                if ($poiId) {
                    $byPoItem[$poiId][] = $item;
                } else {
                    if (round((float) $item['quantity_received'], 2) !== round((float) $item['quantity_ordered'], 2)) {
                        $detectedDiscrepancy = true;
                    }
                }
            }

            foreach ($byPoItem as $poiId => $group) {
                if (count($group) === 1) {
                    if (round((float) $group[0]['quantity_received'], 2) !== round((float) $group[0]['quantity_ordered'], 2)) {
                        $detectedDiscrepancy = true;
                        break;
                    }
                } else {
                    $poItem = PurchaseOrderItem::with('locations')->find($poiId);
                    if ($poItem && $poItem->locations->count() === count($group)) {
                        // Matches location allocations 1-to-N: check each line
                        foreach ($group as $gLine) {
                            if (round((float) $gLine['quantity_received'], 2) !== round((float) $gLine['quantity_ordered'], 2)) {
                                $detectedDiscrepancy = true;
                                break 2;
                            }
                        }
                    } else {
                        // Manually split across locations: check sum vs total PO item ordered
                        $sumRec = collect($group)->sum(fn ($g) => (float) $g['quantity_received']);
                        $targetOrd = $poItem ? (float) $poItem->quantity_ordered : (float) $group[0]['quantity_ordered'];
                        if (round($sumRec, 2) !== round($targetOrd, 2)) {
                            $detectedDiscrepancy = true;
                            break;
                        }
                    }
                }
            }

            $headerWarehouseId = !empty($this->warehouse_id)
                ? (int) $this->warehouse_id
                : (int) ($this->items[0]['warehouse_id']);

            $grnData = [
                'grn_number' => $this->grn_number,
                'po_id' => $this->po_id,
                'shipment_id' => $this->shipment_id ?: null,
                'warehouse_id' => $headerWarehouseId,
                'received_date' => $this->received_date,
                'received_by' => $this->received_by ?: Auth::id(),
                'has_discrepancy' => $detectedDiscrepancy || $this->has_discrepancy,
            ];

            if ($this->isEdit && $this->grn_id) {
                $grn = GoodsReceiptNote::findOrFail($this->grn_id);
                $grn->update($grnData);
                GoodsReceiptItem::where('grn_id', $grn->grn_id)->delete();
            } else {
                $grn = GoodsReceiptNote::create($grnData);
            }

            $stockService = app(StockLedgerService::class);

            // Check if there is a duty assessment for this shipment that has per-product items
            $assessmentForShipment = null;
            if ($this->shipment_id) {
                $assessmentForShipment = \App\Models\DutyAssessment::with('items')
                    ->where('shipment_id', (int) $this->shipment_id)
                    ->whereHas('items')
                    ->latest('assessment_id')
                    ->first();
            }

            foreach ($this->items as $itemData) {
                $qtyRec = (float) ($itemData['quantity_received'] ?? 0);
                $lineWarehouseId = (int) ($itemData['warehouse_id'] ?: $headerWarehouseId);
                $unitCost = (isset($itemData['unit_cost']) && (float) $itemData['unit_cost'] > 0) ? (float) $itemData['unit_cost'] : null;

                // If an assessment with per-product items exists, use landed cost per base as unit cost
                if ($assessmentForShipment) {
                    $landedCost = app(\App\Services\LandedCostService::class)
                        ->getLandedCostPerBase($assessmentForShipment->assessment_id, (int) $itemData['product_id']);
                    if ($landedCost !== null && $landedCost > 0) {
                        $unitCost = $landedCost;
                    }
                }

                // Find or Create StockBatch
                $batch = StockBatch::firstOrCreate(
                    [
                        'batch_number' => $itemData['batch_number'] ?? ('BATCH-' . $grn->grn_id . '-' . $itemData['product_id']),
                        'product_id' => $itemData['product_id'],
                    ],
                    [
                        'manufacture_date' => $itemData['manufacture_date'] ?? date('Y-m-d', strtotime('-1 month')),
                        'expiry_date' => $itemData['expiry_date'] ?? date('Y-m-d', strtotime('+3 years')),
                        'source_grn_id' => $grn->grn_id,
                        'duty_status' => 'DUTY_FREE_BONDED',
                        'cost_per_unit' => $unitCost,
                    ]
                );

                if ($unitCost !== null && ($batch->cost_per_unit === null || (float) $batch->cost_per_unit == 0.0)) {
                    $batch->cost_per_unit = $unitCost;
                    $batch->save();
                }

                // Save GoodsReceiptItem with per-line warehouse and dual units
                GoodsReceiptItem::create([
                    'grn_id' => $grn->grn_id,
                    'po_item_id' => $itemData['po_item_id'] ?? null,
                    'product_id' => $itemData['product_id'],
                    'batch_id' => $batch->batch_id,
                    'warehouse_id' => $lineWarehouseId,
                    'entered_uom_id' => $itemData['entered_uom_id'] ?? null,
                    'entered_quantity' => (float)($itemData['entered_quantity'] ?? $qtyRec),
                    'conversion_factor' => (float)($itemData['conversion_factor'] ?? 1.0),
                    'quantity_received' => $qtyRec,
                    'quantity_ordered' => (float) ($itemData['quantity_ordered'] ?? 0),
                ]);

                // Update PurchaseOrderItem total received quantity across all warehouses and GRNs
                if (!empty($itemData['po_item_id'])) {
                    $poItem = PurchaseOrderItem::find($itemData['po_item_id']);
                    if ($poItem) {
                        $totalRec = GoodsReceiptItem::where('po_item_id', $poItem->po_item_id)->sum('quantity_received');
                        $poItem->update(['quantity_received' => $totalRec]);
                    }
                }

                // Record stock intake into this line's warehouse in BASE units
                if ($qtyRec > 0) {
                    $stockService->recordIntake(
                        warehouseId: $lineWarehouseId,
                        productId: (int) $itemData['product_id'],
                        batchId: (int) $batch->batch_id,
                        quantity: $qtyRec
                    );
                }
            }

            // Auto-update PurchaseOrder Status based on receipt totals across all warehouses
            $po = PurchaseOrder::with('items')->find($this->po_id);
            if ($po) {
                $allCompleted = true;
                $anyReceived = false;

                foreach ($po->items as $pi) {
                    $rec = GoodsReceiptItem::where('po_item_id', $pi->po_item_id)->sum('quantity_received');
                    if ($rec > 0) $anyReceived = true;
                    if ($rec < (float) $pi->quantity_ordered) $allCompleted = false;
                }

                if ($allCompleted) {
                    $po->update(['status' => 'COMPLETED']);
                } elseif ($anyReceived) {
                    $po->update(['status' => 'PARTIALLY_RECEIVED']);
                }
            }

            // Also advance Shipment stage if linked
            if ($this->shipment_id) {
                $shipment = ImportShipment::find($this->shipment_id);
                if ($shipment && $shipment->stage !== 'RECEIVED') {
                    $shipment->update(['stage' => 'RECEIVED']);
                }
            }

            return $grn;
        });

        $postingService = app(FinancePostingService::class);
        $grnJournal = $postingService->guard(function () use ($postingService, $grn, $wasEdit) {
            if ($wasEdit) {
                $postingService->reverseGoodsReceipt($grn, "GRN {$grn->grn_number} updated", Auth::id());
            }

            return $postingService->postGoodsReceipt($grn->fresh());
        }, [
            'event' => $wasEdit ? 'grn_updated' : 'grn_created',
            'record_table' => 'goods_receipt_notes',
            'record_id' => $grn->grn_id,
            'user_id' => Auth::id(),
        ]);

        $billSync = $postingService->guard(
            fn () => $postingService->syncAutoSupplierBillForGrn(
                $grn->fresh(),
                Auth::id(),
                $wasEdit ? "GRN {$grn->grn_number} updated" : null
            ),
            [
                'event' => $wasEdit ? 'grn_bill_adjust' : 'grn_bill_auto_create',
                'record_table' => 'goods_receipt_notes',
                'record_id' => $grn->grn_id,
                'user_id' => Auth::id(),
            ]
        );

        $levelService = app(\App\Services\StockLevelService::class);
        $levelNotes = [];
        foreach ($this->items as $itemData) {
            $qtyRec = (float) ($itemData['quantity_received'] ?? 0);
            if ($qtyRec > 0 && ! empty($itemData['product_id'])) {
                $eval = $levelService->evaluate((int) $itemData['product_id']);
                $levelNotes[] = $eval['message'];
            }
        }

        $summaryMsg = $this->isEdit
            ? "GRN voucher {$this->grn_number} updated successfully."
            : "GRN voucher {$this->grn_number} posted! Inventory ledger updated.";

        if (is_array($billSync) && ! empty($billSync['bill'])) {
            $syncedBill = $billSync['bill'];
            $summaryMsg .= match ($billSync['action'] ?? '') {
                'created' => " Auto-created Supplier Bill {$syncedBill->bill_no}.",
                'adjusted' => " Adjusted linked Supplier Bill {$syncedBill->bill_no} with GL reversal.",
                'voided' => " Voided linked Supplier Bill {$syncedBill->bill_no} with GL reversal.",
                default => " Linked Supplier Bill {$syncedBill->bill_no} verified.",
            };
        } elseif ($grnJournal === null && config('finance.auto_post', true) && collect($this->items)->sum('quantity_received') > 0) {
            $summaryMsg .= ' Accounting posting deferred (FINANCE_POST_FAILED logged).';
        }

        if (! empty($levelNotes)) {
            $summaryMsg .= ' Stock alerts: ' . implode(' | ', $levelNotes);
        }

        $this->dispatch('notify', type: 'success', title: $this->isEdit ? 'GRN Updated' : 'GRN Posted', message: $summaryMsg);
        $this->showModal = false;
    }

    public function openViewModal(int $grnId): void
    {
        $this->view_grn_id = $grnId;
        $this->showViewModal = true;
    }

    public function closeViewModal(): void
    {
        $this->showViewModal = false;
        $this->view_grn_id = null;
    }

    public function confirmDelete(int $id): void
    {
        $grn = GoodsReceiptNote::find($id);
        if ($grn) {
            $this->itemToDeleteId = $id;
            $this->itemToDeleteNumber = $grn->grn_number;
            $this->showItemDeleteModal = true;
        }
    }

    public function executeDeleteItem(): void
    {
        $this->showItemDeleteModal = false;
        if ($this->itemToDeleteId) {
            $this->deleteGrn($this->itemToDeleteId);
        }
        $this->reset(['itemToDeleteId', 'itemToDeleteNumber']);
    }

    public function deleteGrn(int $grnId): void
    {
        $grn = GoodsReceiptNote::with('items')->find($grnId);
        if (!$grn) return;

        $deletedGrnId = (int) $grn->grn_id;
        $deletedGrnNumber = (string) $grn->grn_number;
        $postingService = app(FinancePostingService::class);

        $activeBills = SupplierBill::where('grn_id', $deletedGrnId)
            ->where('status', '!=', 'VOID')
            ->get();

        foreach ($activeBills as $activeBill) {
            if ($activeBill->hasActivePayments() || $activeBill->hasActiveDebitNotes()) {
                $this->dispatch(
                    'notify',
                    type: 'error',
                    title: 'Action Blocked',
                    message: "Cannot delete GRN {$deletedGrnNumber}: linked supplier bill {$activeBill->bill_no} already has payments or debit notes."
                );

                return;
            }
        }

        $voidedBills = [];
        try {
            DB::transaction(function () use ($grn, $deletedGrnId, $deletedGrnNumber, $postingService, &$voidedBills) {
                $voidedBills = $postingService->voidBillsForGrn(
                    $deletedGrnId,
                    $deletedGrnNumber,
                    "GRN {$deletedGrnNumber} deleted",
                    Auth::id()
                );

                $poId = $grn->po_id;
                $poItemIds = $grn->items->pluck('po_item_id')->filter()->unique();

                GoodsReceiptItem::where('grn_id', $grn->grn_id)->delete();
                $grn->delete();

                // Recalculate PO items received quantities
                foreach ($poItemIds as $poiId) {
                    $rec = GoodsReceiptItem::where('po_item_id', $poiId)->sum('quantity_received');
                    PurchaseOrderItem::where('po_item_id', $poiId)->update(['quantity_received' => $rec]);
                }

                // Recalculate PO status
                if ($poId) {
                    $po = PurchaseOrder::with('items')->find($poId);
                    if ($po) {
                        $anyRec = false;
                        foreach ($po->items as $pi) {
                            if ((float) $pi->quantity_received > 0) {
                                $anyRec = true;
                            }
                        }
                        $po->update(['status' => $anyRec ? 'PARTIALLY_RECEIVED' : 'APPROVED']);
                    }
                }
            });
        } catch (DomainException $e) {
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $e->getMessage());

            return;
        }

        $postingService->guard(
            fn () => $postingService->reverseBySource('GOODS_RECEIPT', $deletedGrnId, "GRN {$deletedGrnNumber} deleted", Auth::id(), now()->toDateString()),
            [
                'event' => 'grn_deleted',
                'record_table' => 'goods_receipt_notes',
                'record_id' => $deletedGrnId,
                'user_id' => Auth::id(),
            ]
        );

        $msg = 'GRN voucher deleted and PO balance restored.';
        if (! empty($voidedBills)) {
            $billNos = collect($voidedBills)->pluck('bill_no')->implode(', ');
            $msg = "GRN voucher {$deletedGrnNumber} deleted, PO balance restored, and linked bill(s) voided & reversed ({$billNos}).";
        }

        $this->dispatch('notify', type: 'success', title: 'GRN Deleted', message: $msg);
    }

    public function render()
    {
        $query = GoodsReceiptNote::with([
            'purchaseOrder.supplier',
            'warehouse',
            'receiver',
            'shipment',
            'items.product.baseUom',
            'items.product.defaultUom',
            'items.enteredUom',
            'items.warehouse',
            'items.batch',
        ]);

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('grn_number', 'like', '%' . $this->search . '%')
                  ->orWhereHas('purchaseOrder', function ($pq) {
                      $pq->where('po_number', 'like', '%' . $this->search . '%')
                        ->orWhereHas('supplier', function ($sq) {
                            $sq->where('supplier_name', 'like', '%' . $this->search . '%');
                        });
                  })
                  ->orWhereHas('warehouse', function ($wq) {
                      $wq->where('warehouse_name', 'like', '%' . $this->search . '%');
                  })
                  ->orWhereHas('items.warehouse', function ($lwq) {
                      $lwq->where('warehouse_name', 'like', '%' . $this->search . '%')
                          ->orWhere('warehouse_code', 'like', '%' . $this->search . '%');
                  });
            });
        }

        if ($this->warehouse_filter) {
            $whFilter = $this->warehouse_filter;
            $query->where(function ($q) use ($whFilter) {
                $q->whereHas('items', fn ($iq) => $iq->where('warehouse_id', $whFilter))
                  ->orWhere(function ($sub) use ($whFilter) {
                      $sub->where('warehouse_id', $whFilter)
                          ->whereHas('items', fn ($iq) => $iq->whereNull('warehouse_id'));
                  });
            });
        }

        if ($this->discrepancy_filter === 'clean') {
            $query->where('has_discrepancy', false);
        } elseif ($this->discrepancy_filter === 'discrepancy') {
            $query->where('has_discrepancy', true);
        }

        if ($this->date_from) {
            $query->whereDate('received_date', '>=', $this->date_from);
        }

        if ($this->date_to) {
            $query->whereDate('received_date', '<=', $this->date_to);
        }

        $metrics = [
            'total_grns' => GoodsReceiptNote::count(),
            'clean_receipts' => GoodsReceiptNote::where('has_discrepancy', false)->count(),
            'discrepancies' => GoodsReceiptNote::where('has_discrepancy', true)->count(),
            'total_intake' => GoodsReceiptItem::sum('quantity_received'),
        ];

        $warehouses = Warehouse::where('is_active', true)->orderBy('warehouse_name')->get();
        $pos = PurchaseOrder::whereIn('status', ['APPROVED', 'SHIPPED', 'PARTIALLY_RECEIVED'])
            ->with(['supplier', 'items'])
            ->orderBy('po_id', 'desc')
            ->get();
        $users = User::where('is_active', true)->orderBy('full_name')->get();

        $selectedGrnDetails = null;
        if ($this->view_grn_id) {
            $selectedGrnDetails = GoodsReceiptNote::with([
                'purchaseOrder.supplier',
                'warehouse',
                'receiver',
                'shipment',
                'items.product.baseUom',
                'items.product.defaultUom',
                'items.enteredUom',
                'items.warehouse',
                'items.batch',
            ])->find($this->view_grn_id);
        }

        return view('livewire.purchase-import.goods-receipt-management', [
            'grns' => $query->orderBy('grn_id', 'desc')->paginate(10),
            'metrics' => $metrics,
            'warehouses' => $warehouses,
            'purchaseOrders' => $pos,
            'users' => $users,
            'selectedGrnDetails' => $selectedGrnDetails,
        ])->layout('layouts.app');
    }
}
