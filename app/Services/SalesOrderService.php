<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductPricingTier;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderReservation;
use App\Models\StockBatch;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Exception;
use Illuminate\Support\Facades\DB;

class SalesOrderService
{
    protected DocumentSequenceService $sequenceService;
    protected CreditService $creditService;
    protected StockLedgerService $stockLedgerService;

    public function __construct(
        DocumentSequenceService $sequenceService,
        CreditService $creditService,
        StockLedgerService $stockLedgerService
    ) {
        $this->sequenceService = $sequenceService;
        $this->creditService = $creditService;
        $this->stockLedgerService = $stockLedgerService;
    }

    /**
     * Create a new sales order directly.
     */
    public function create(array $data, array $itemsData, User $user): SalesOrder
    {
        if (empty($itemsData)) {
            throw new Exception('A sales order must contain at least one line item.');
        }

        return DB::transaction(function () use ($data, $itemsData, $user) {
            $branchId = (int) ($data['branch_id'] ?? $user->default_branch_id);
            $customer = Customer::findOrFail($data['customer_id']);
            $warehouseId = (int) $data['warehouse_id'];

            $warehouse = Warehouse::where('warehouse_id', $warehouseId)
                ->where('branch_id', $branchId)
                ->first();

            if (! $warehouse) {
                // Fallback to warehouse directly if branch matches or HQ
                $warehouse = Warehouse::findOrFail($warehouseId);
            }

            $soNo = $this->sequenceService->generateNumber($branchId, 'SO');

            $order = SalesOrder::create([
                'so_no' => $soNo,
                'order_channel' => $data['order_channel'] ?? 'WHOLESALE',
                'requisition_id' => $data['requisition_id'] ?? null,
                'quotation_id' => $data['quotation_id'] ?? null,
                'customer_id' => $customer->customer_id,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouse->warehouse_id,
                'status' => 'DRAFT',
                'subtotal' => 0,
                'vat_total' => 0,
                'grand_total' => 0,
                'payment_terms_days' => $data['payment_terms_days'] ?? $customer->getEffectivePaymentTermsDays(),
                'credit_check_status' => 'PENDING',
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->user_id,
            ]);

            $this->persistOrderItemsAndTotals($order, $customer, $data, $itemsData, $user);

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Retail & Wholesale Sales',
                'action' => 'CREATE',
                'record_table' => 'sales_orders',
                'record_id' => $order->order_id,
                'details_json' => [
                    'so_no' => $order->so_no,
                    'customer' => $customer->customer_name,
                    'grand_total' => $order->grand_total,
                ],
                'ip_address' => request()->ip(),
            ]);

            return $order->load(['items.product', 'items.uom', 'customer', 'branch', 'warehouse']);
        });
    }

    /**
     * Update a DRAFT sales order and re-validate warehouse stock and customer credit status.
     */
    public function update(SalesOrder $order, array $data, array $itemsData, User $user): SalesOrder
    {
        if ($order->status !== 'DRAFT') {
            throw new Exception("Sales Order {$order->so_no} is {$order->status} and cannot be edited. Only DRAFT sales orders can be edited.");
        }

        if (empty($itemsData)) {
            throw new Exception('A sales order must contain at least one line item.');
        }

        return DB::transaction(function () use ($order, $data, $itemsData, $user) {
            $branchId = (int) ($data['branch_id'] ?? $order->branch_id);
            $customer = Customer::findOrFail($data['customer_id'] ?? $order->customer_id);
            $warehouseId = (int) ($data['warehouse_id'] ?? $order->warehouse_id);
            $warehouse = Warehouse::findOrFail($warehouseId);

            $isHarbor = ($order->order_channel === 'HARBOR');
            if ($isHarbor && $warehouse->warehouse_type !== 'DUTY_FREE_BONDED') {
                throw new Exception("Harbor sales orders must fulfill from a bonded warehouse ({$warehouse->warehouse_name}).");
            }
            if (! $isHarbor && $warehouse->warehouse_type === 'DUTY_FREE_BONDED') {
                throw new Exception("Wholesale sales orders cannot fulfill from bonded warehouse ({$warehouse->warehouse_name}). Only duty-paid domestic warehouses are allowed.");
            }

            $order->customer_id = $customer->customer_id;
            $order->branch_id = $branchId;
            $order->warehouse_id = $warehouse->warehouse_id;
            $order->payment_terms_days = $data['payment_terms_days'] ?? $order->payment_terms_days;
            if (array_key_exists('notes', $data)) {
                $order->notes = $data['notes'];
            }

            $order->items()->delete();
            $this->persistOrderItemsAndTotals($order, $customer, $data, $itemsData, $user);

            // Re-validate available warehouse stock per product (duty-paid for wholesale, bonded for harbor).
            $dutyStatusRequired = $isHarbor ? 'DUTY_FREE_BONDED' : 'DUTY_PAID';
            $typeLabel = $isHarbor ? 'duty-free bonded' : 'duty-paid';
            $requestedByProduct = [];
            foreach ($order->items()->with('product')->get() as $savedItem) {
                if (! ($savedItem->product?->is_stock_item ?? true)) {
                    continue;
                }
                $pid = (int) $savedItem->product_id;
                $requestedByProduct[$pid] = ($requestedByProduct[$pid] ?? 0.0) + (float) $savedItem->quantity;
            }

            foreach ($requestedByProduct as $pid => $neededQty) {
                $totalAvailable = (float) WarehouseStock::join('stock_batches', 'warehouse_stock.batch_id', '=', 'stock_batches.batch_id')
                    ->where('warehouse_stock.warehouse_id', $warehouse->warehouse_id)
                    ->where('warehouse_stock.product_id', $pid)
                    ->where('warehouse_stock.quantity_available', '>', 0)
                    ->where('stock_batches.duty_status', $dutyStatusRequired)
                    ->where(function ($q) {
                        $q->whereNull('stock_batches.expiry_date')
                            ->orWhere('stock_batches.expiry_date', '>=', now()->toDateString());
                    })
                    ->sum('warehouse_stock.quantity_available');

                if ($totalAvailable < $neededQty) {
                    $prodName = Product::find($pid)?->product_name ?? "Product #{$pid}";
                    throw new Exception("Insufficient {$typeLabel} stock available for '{$prodName}' in warehouse {$warehouse->warehouse_name}. Required: {$neededQty}, Available: {$totalAvailable}.");
                }
            }

            // Re-validate credit status on updated total and clear any stale override.
            if ($order->order_channel === 'ECOMMERCE') {
                $order->credit_check_status = 'PASSED';
            } else {
                $creditCheck = $this->creditService->check($customer, (float) $order->grand_total);
                $order->credit_check_status = $creditCheck['allowed'] ? 'PASSED' : 'BLOCKED';
            }
            $order->credit_override_by = null;
            $order->credit_override_at = null;
            $order->credit_override_reason = null;
            $order->save();

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Retail & Wholesale Sales',
                'action' => 'UPDATE',
                'record_table' => 'sales_orders',
                'record_id' => $order->order_id,
                'details_json' => [
                    'so_no' => $order->so_no,
                    'customer' => $customer->customer_name,
                    'grand_total' => $order->grand_total,
                    'credit_check_status' => $order->credit_check_status,
                ],
                'ip_address' => request()->ip(),
            ]);

            return $order->load(['items.product', 'items.uom', 'customer', 'branch', 'warehouse']);
        });
    }

    /**
     * Persist sales order line items and compute subtotal, packing charge, VAT, and grand total.
     */
    protected function persistOrderItemsAndTotals(SalesOrder $order, Customer $customer, array $data, array $itemsData, User $user): void
    {
        $subtotal = 0.0;
        $vatTotal = 0.0;

        foreach ($itemsData as $item) {
            $product = Product::with('taxRate', 'uom')->findOrFail($item['product_id']);
            $qty = (float) $item['quantity'];

            $enteredUomId = !empty($item['entered_uom_id']) ? (int) $item['entered_uom_id'] : null;
            $enteredQty = isset($item['entered_quantity']) ? (float) $item['entered_quantity'] : null;
            $factor = 1.0;

            if ($enteredUomId && $enteredQty !== null) {
                if ($enteredUomId === (int) $product->base_uom_id) {
                    $factor = 1.0;
                } else {
                    $cartonConv = app(\App\Services\UomConversionService::class)->getCartonConversion($product);
                    if ($cartonConv && (int) $cartonConv['uom_id'] === $enteredUomId) {
                        $factor = (float) $cartonConv['factor'];
                    } elseif (!empty($item['conversion_factor'])) {
                        $factor = (float) $item['conversion_factor'];
                    }
                }
                $qty = (int) round($enteredQty * $factor);
            } else {
                $enteredUomId = $product->base_uom_id;
                $enteredQty = $qty;
                $factor = !empty($item['conversion_factor']) ? (float) $item['conversion_factor'] : 1.0;
            }

            if ($qty <= 0) {
                throw new Exception("Quantity for product {$product->product_name} must be greater than zero.");
            }

            $unitPrice = isset($item['unit_price'])
                ? (float) $item['unit_price']
                : $this->resolveWholesalePrice($product->product_id, $qty, $customer->customer_id);

            $vatRate = isset($item['vat_rate'])
                ? (float) $item['vat_rate']
                : (float) ($product->taxRate?->rate_percent ?? 5.0);

            $lineSubtotal = round($qty * $unitPrice, 3);
            $vatAmount = round($lineSubtotal * ($vatRate / 100), 3);
            $lineTotal = round($lineSubtotal + $vatAmount, 3);

            SalesOrderItem::create([
                'order_id' => $order->order_id,
                'product_id' => $product->product_id,
                'uom_id' => $item['uom_id'] ?? $product->base_uom_id,
                'quantity' => $qty,
                'entered_uom_id' => $enteredUomId,
                'entered_quantity' => $enteredQty,
                'conversion_factor' => $factor,
                'unit_price' => $unitPrice,
                'vat_rate' => $vatRate,
                'vat_amount' => $vatAmount,
                'line_total' => $lineTotal,
                'quantity_reserved' => 0,
                'quantity_dispatched' => 0,
            ]);

            $subtotal += $lineSubtotal;
            $vatTotal += $vatAmount;
        }

        $lcs = app(\App\Services\LandedCostService::class);
        $autoPacking = $lcs->autoPackingChargeFromItems($itemsData);
        $isEcommerce = (($data['order_channel'] ?? $order->order_channel) === 'ECOMMERCE');
        $isPackingManual = ! empty($data['is_packing_manual']);

        if ($isPackingManual) {
            if (! $isEcommerce && ! $lcs->canOverridePacking($user)) {
                throw new Exception('Permission denied: You do not have permission to manually override packing charges.');
            }
            $packingCharge = round((float) ($data['packing_charge'] ?? 0), 3);
        } elseif (! array_key_exists('is_packing_manual', $data) && $autoPacking <= 0 && (float) ($data['packing_charge'] ?? 0) > 0) {
            if (! $isEcommerce && ! $lcs->canOverridePacking($user)) {
                throw new Exception('Permission denied: You do not have permission to manually override packing charges.');
            }
            $isPackingManual = true;
            $packingCharge = round((float) $data['packing_charge'], 3);
        } else {
            $packingCharge = $autoPacking;
        }

        $firstLineVatRate = isset($itemsData[0]['vat_rate']) ? (float) $itemsData[0]['vat_rate'] : 5.0;
        $packingVatRate = isset($data['packing_vat_rate']) ? (float) $data['packing_vat_rate'] : $firstLineVatRate;
        $packingVatAmount = round($packingCharge * ($packingVatRate / 100), 3);

        $order->is_packing_manual = $isPackingManual;
        $order->packing_charge = $packingCharge;
        $order->packing_vat_rate = $packingVatRate;
        $order->packing_vat_amount = $packingVatAmount;
        $order->subtotal = $subtotal;
        $order->vat_total = round($vatTotal + $packingVatAmount, 3);
        $order->grand_total = round($subtotal + $packingCharge + $order->vat_total, 3);
        $order->save();
    }

    /**
     * Confirm sales order:
     * 1. Performs CreditService::check.
     * 2. If blocked, checks if override is provided by an authorized user; otherwise halts.
     * 3. Reserves duty-paid stock only, in FEFO order from the warehouse.
     * 4. Updates order status to CONFIRMED.
     */
    public function confirm(SalesOrder $order, User $user, bool $overrideIfBlocked = false, ?string $overrideReason = null): SalesOrder
    {
        if ($order->status !== 'DRAFT') {
            throw new Exception("Sales Order {$order->so_no} is already {$order->status} and cannot be confirmed.");
        }

        $customer = $order->customer;

        // 1. Credit Check
        if ($order->order_channel === 'ECOMMERCE') {
            $order->credit_check_status = 'PASSED';
            $order->save();
        } elseif ($order->credit_check_status === 'OVERRIDDEN') {
            // Pre-authorized supervisor override in place
        } else {
            $creditCheck = $this->creditService->check($customer, (float) $order->grand_total);

            if (! $creditCheck['allowed']) {
                if ($overrideIfBlocked && ! empty($overrideReason)) {
                    $this->creditService->override($order, $user, $overrideReason);
                } else {
                    $order->credit_check_status = 'BLOCKED';
                    $order->save();
                    throw new Exception("Credit check failed for {$customer->customer_name}: {$creditCheck['reason']}");
                }
            } else {
                $order->credit_check_status = 'PASSED';
                $order->save();
            }
        }

        return DB::transaction(function () use ($order, $user, $customer) {
            $isHarbor = ($order->order_channel === 'HARBOR');
            $dutyStatusRequired = $isHarbor ? 'DUTY_FREE_BONDED' : 'DUTY_PAID';

            // 2. Reserve Stock (duty-paid batches for wholesale, duty-free bonded for harbor, FEFO order)
            $warehouse = $order->warehouse;
            if ($isHarbor) {
                if ($warehouse->warehouse_type !== 'DUTY_FREE_BONDED') {
                    throw new Exception("Harbor sales orders must fulfill from a bonded warehouse ({$warehouse->warehouse_name}).");
                }
            } else {
                if ($warehouse->warehouse_type === 'DUTY_FREE_BONDED') {
                    throw new Exception("Wholesale sales orders cannot fulfill from bonded warehouse ({$warehouse->warehouse_name}). Only duty-paid domestic warehouses are allowed.");
                }
            }

            foreach ($order->items as $item) {
                $neededQty = (float) $item->quantity;

                // Find candidate stocks with duty status in FEFO order, skipping expired batches
                $stocks = WarehouseStock::join('stock_batches', 'warehouse_stock.batch_id', '=', 'stock_batches.batch_id')
                    ->where('warehouse_stock.warehouse_id', $order->warehouse_id)
                    ->where('warehouse_stock.product_id', $item->product_id)
                    ->where('warehouse_stock.quantity_available', '>', 0)
                    ->where('stock_batches.duty_status', $dutyStatusRequired)
                    ->where(function ($q) {
                        $q->whereNull('stock_batches.expiry_date')
                            ->orWhere('stock_batches.expiry_date', '>=', now()->toDateString());
                    })
                    ->select('warehouse_stock.*')
                    ->orderBy('stock_batches.expiry_date', 'asc')
                    ->orderBy('stock_batches.batch_id', 'asc')
                    ->lockForUpdate()
                    ->get();

                $totalAvailable = (float) $stocks->sum('quantity_available');
                if ($totalAvailable < $neededQty) {
                    $prodName = $item->product?->product_name ?? "Product #{$item->product_id}";
                    $hasExpired = WarehouseStock::join('stock_batches', 'warehouse_stock.batch_id', '=', 'stock_batches.batch_id')
                        ->where('warehouse_stock.warehouse_id', $order->warehouse_id)
                        ->where('warehouse_stock.product_id', $item->product_id)
                        ->where('warehouse_stock.quantity_available', '>', 0)
                        ->where('stock_batches.duty_status', $dutyStatusRequired)
                        ->where('stock_batches.expiry_date', '<', now()->toDateString())
                        ->exists();
                    if ($hasExpired) {
                        throw new Exception("Only expired stock is available for {$prodName}");
                    }
                    $typeLabel = $isHarbor ? 'duty-free bonded' : 'duty-paid';
                    throw new Exception("Insufficient {$typeLabel} stock available to reserve for '{$prodName}' in warehouse {$warehouse->warehouse_name}. Required: {$neededQty}, Available: {$totalAvailable}.");
                }

                $remainingToReserve = $neededQty;
                foreach ($stocks as $stock) {
                    if ($remainingToReserve <= 0) {
                        break;
                    }

                    $batch = StockBatch::find($stock->batch_id);
                    if (! $batch || $batch->duty_status !== $dutyStatusRequired) {
                        throw new Exception("Batch #{$stock->batch_id} cannot be reserved for {$order->order_channel} order.");
                    }

                    $allocQty = min((float) $stock->quantity_available, $remainingToReserve);

                    // Call StockLedgerService with appropriate duty scope
                    $this->stockLedgerService->reserveStock(
                        $order->warehouse_id,
                        $item->product_id,
                        $stock->batch_id,
                        $allocQty,
                        $isHarbor ? 'HARBOR' : true
                    );

                    // Record reservation line
                    SalesOrderReservation::create([
                        'order_id' => $order->order_id,
                        'order_item_id' => $item->item_id,
                        'warehouse_id' => $order->warehouse_id,
                        'product_id' => $item->product_id,
                        'batch_id' => $stock->batch_id,
                        'quantity_reserved' => $allocQty,
                        'quantity_dispatched' => 0,
                    ]);

                    $remainingToReserve -= $allocQty;
                }

                $item->quantity_reserved = $neededQty;
                $item->save();
            }

            $order->status = 'CONFIRMED';
            $order->save();

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Retail & Wholesale Sales',
                'action' => 'CONFIRM',
                'record_table' => 'sales_orders',
                'record_id' => $order->order_id,
                'details_json' => [
                    'so_no' => $order->so_no,
                    'customer' => $customer->customer_name,
                    'grand_total' => $order->grand_total,
                    'credit_check_status' => $order->credit_check_status,
                ],
                'ip_address' => request()->ip(),
            ]);

            return $order->load(['items.reservations.batch', 'customer', 'branch', 'warehouse']);
        });
    }

    /**
     * Cancel sales order:
     * Releases any active reservations back to available stock.
     */
    public function cancel(SalesOrder $order, User $user): SalesOrder
    {
        if (in_array($order->status, ['CANCELLED', 'INVOICED', 'DISPATCHED'])) {
            throw new Exception("Order {$order->so_no} is {$order->status} and cannot be cancelled.");
        }

        return DB::transaction(function () use ($order, $user) {
            // Release all active reservations
            $reservations = SalesOrderReservation::where('order_id', $order->order_id)->get();

            foreach ($reservations as $reservation) {
                $unreleased = (float) $reservation->quantity_reserved - (float) $reservation->quantity_dispatched;
                if ($unreleased > 0) {
                    $this->stockLedgerService->releaseReservation(
                        $reservation->warehouse_id,
                        $reservation->product_id,
                        $reservation->batch_id,
                        $unreleased
                    );

                    $reservation->quantity_reserved = $reservation->quantity_dispatched;
                    $reservation->save();
                }
            }

            foreach ($order->items as $item) {
                $item->quantity_reserved = $item->quantity_dispatched;
                $item->save();
            }

            $order->status = 'CANCELLED';
            $order->save();

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Retail & Wholesale Sales',
                'action' => 'CANCEL',
                'record_table' => 'sales_orders',
                'record_id' => $order->order_id,
                'details_json' => [
                    'so_no' => $order->so_no,
                    'reason' => 'User requested cancellation; reservations released',
                ],
                'ip_address' => request()->ip(),
            ]);

            return $order->load(['items', 'customer', 'branch', 'warehouse']);
        });
    }

    /**
     * Resolve wholesale price for product from CustomerPrice first, then fallback to ProductPricingTier (WHOLESALE).
     */
    public function resolveWholesalePrice(int $productId, float $quantity = 1.0, ?int $customerId = null, ?string $date = null): float
    {
        if ($customerId) {
            $customerPrice = app(PriceMasterService::class)->customerPrice($customerId, $productId, $quantity, $date);
            if ($customerPrice !== null) {
                return $customerPrice;
            }
        }

        $tier = ProductPricingTier::where('product_id', $productId)
            ->where('price_tier', 'WHOLESALE')
            ->where('min_quantity', '<=', $quantity)
            ->where(function ($q) use ($date) {
                $checkDate = $date ?? now()->toDateString();
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $checkDate);
            })
            ->orderBy('min_quantity', 'desc')
            ->first();

        if ($tier) {
            return (float) $tier->unit_price;
        }

        // Fallback: any wholesale tier or retail tier
        $fallback = ProductPricingTier::where('product_id', $productId)->first();
        return $fallback ? (float) $fallback->unit_price : 10.000;
    }
}
