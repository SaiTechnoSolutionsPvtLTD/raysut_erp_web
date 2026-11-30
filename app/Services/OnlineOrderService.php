<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\OnlineOrderStatusLog;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OnlineOrderService
{
    protected DocumentSequenceService $sequenceService;
    protected StockAvailabilityService $stockService;
    protected SalesOrderService $salesOrderService;
    protected DeliveryNoteService $deliveryNoteService;
    protected InvoiceService $invoiceService;

    public function __construct(
        DocumentSequenceService $sequenceService,
        StockAvailabilityService $stockService,
        SalesOrderService $salesOrderService,
        DeliveryNoteService $deliveryNoteService,
        InvoiceService $invoiceService
    ) {
        $this->sequenceService = $sequenceService;
        $this->stockService = $stockService;
        $this->salesOrderService = $salesOrderService;
        $this->deliveryNoteService = $deliveryNoteService;
        $this->invoiceService = $invoiceService;
    }

    /**
     * Create an online order from API payload with validation, stock check, ERP pricing & VAT.
     * Idempotent for identical (source, external_ref).
     *
     * @param array $data
     * @param User|null $user
     * @param int|null $apiKeyId
     * @return OnlineOrder
     * @throws ValidationException|Exception
     */
    public function create(array $data, ?User $user = null, ?int $apiKeyId = null): OnlineOrder
    {
        // 1. Basic field validation
        $errors = [];

        $customerName = trim((string) ($data['customer_name'] ?? ''));
        if ($customerName === '') {
            $errors['customer_name'] = ['Customer name is required.'];
        }

        $customerPhone = trim((string) ($data['customer_phone'] ?? ''));
        if ($customerPhone === '') {
            $errors['customer_phone'] = ['Customer phone is required.'];
        }

        $source = strtoupper(trim((string) ($data['source'] ?? '')));
        $validSources = ['WEB', 'APP', 'MARKETPLACE', 'PHONE', 'WHATSAPP'];
        if (! in_array($source, $validSources, true)) {
            $errors['source'] = ['Invalid order source. Allowed: ' . implode(', ', $validSources)];
        }

        $deliveryMethod = strtoupper(trim((string) ($data['delivery_method'] ?? '')));
        $validDeliveryMethods = ['DELIVERY', 'PICKUP'];
        if (! in_array($deliveryMethod, $validDeliveryMethods, true)) {
            $errors['delivery_method'] = ['Invalid delivery method. Allowed: DELIVERY, PICKUP'];
        }

        $deliveryAddress = trim((string) ($data['delivery_address'] ?? ''));
        if ($deliveryMethod === 'DELIVERY' && $deliveryAddress === '') {
            $errors['delivery_address'] = ['Delivery address is required for DELIVERY orders.'];
        }

        $paymentMethod = strtoupper(trim((string) ($data['payment_method'] ?? '')));
        $validPaymentMethods = ['COD', 'PREPAID', 'CARD_ON_DELIVERY'];
        if (! in_array($paymentMethod, $validPaymentMethods, true)) {
            $errors['payment_method'] = ['Invalid payment method. Allowed: COD, PREPAID, CARD_ON_DELIVERY'];
        }

        $rawItems = $data['items'] ?? [];
        if (! is_array($rawItems) || empty($rawItems)) {
            $errors['items'] = ['Order must contain at least one line item.'];
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        // 2. Idempotency check: (source, external_ref)
        $externalRef = isset($data['external_ref']) ? trim((string) $data['external_ref']) : null;
        if ($externalRef !== null && $externalRef !== '') {
            $existing = OnlineOrder::where('source', $source)
                ->where('external_ref', $externalRef)
                ->with(['items', 'statusLogs'])
                ->first();

            if ($existing) {
                $existing->wasRecentlyCreated = false;
                return $existing;
            }
        }

        // 3. Resolve line items, products, pricing & stock
        $resolvedLines = [];
        $lineErrors = [];
        $productIds = [];

        foreach ($rawItems as $idx => $line) {
            $sku = trim((string) ($line['sku_code'] ?? $line['sku'] ?? ''));
            $barcode = trim((string) ($line['barcode'] ?? ''));
            $productId = ! empty($line['product_id']) ? (int) $line['product_id'] : null;

            $product = null;
            if ($productId) {
                $product = Product::with(['category', 'taxRate', 'pricingTiers'])->find($productId);
            } elseif ($sku !== '') {
                $product = Product::with(['category', 'taxRate', 'pricingTiers'])->where('sku_code', $sku)->first();
            } elseif ($barcode !== '') {
                $product = Product::with(['category', 'taxRate', 'pricingTiers'])->where('barcode', $barcode)->first();
            }

            if (! $product || ! $product->is_active) {
                $lineErrors["items.{$idx}"] = ["Product not found or inactive for item at line " . ($idx + 1) . "."];
                continue;
            }

            // Ecommerce sellable check (category allowed and NOT permit-controlled)
            if (! $product->isEcommerceSellable()) {
                $lineErrors["items.{$idx}"] = ["Product '{$product->product_name}' cannot be sold on the ecommerce channel."];
                continue;
            }

            $qty = (float) ($line['quantity'] ?? $line['qty'] ?? 0);
            if ($qty <= 0) {
                $lineErrors["items.{$idx}"] = ["Quantity must be greater than zero for item '{$product->product_name}'."];
                continue;
            }

            $productIds[] = $product->product_id;
            $resolvedLines[$idx] = [
                'product' => $product,
                'quantity' => $qty,
            ];
        }

        if (! empty($lineErrors)) {
            throw ValidationException::withMessages($lineErrors);
        }

        // 4. Stock check across active duty-paid non-bonded RETAIL / GROCERY warehouses
        $sellableTotals = $this->stockService->ecommerceSellableTotals(array_unique($productIds));

        $stockErrors = [];
        // Group required quantities by product_id in case product appears in multiple lines
        $groupedNeeded = [];
        foreach ($resolvedLines as $idx => $item) {
            $pId = $item['product']->product_id;
            $groupedNeeded[$pId] = ($groupedNeeded[$pId] ?? 0.0) + $item['quantity'];
        }

        foreach ($resolvedLines as $idx => $item) {
            $p = $item['product'];
            $needed = $groupedNeeded[$p->product_id];
            $available = $sellableTotals[$p->product_id] ?? 0.0;

            if ($available < $needed) {
                $stockErrors["items.{$idx}"] = [
                    "Insufficient sellable stock for '{$p->product_name}' (SKU: {$p->sku_code}). Available: " . (int)$available . ", Requested: " . (int)$needed . "."
                ];
            }
        }

        if (! empty($stockErrors)) {
            throw ValidationException::withMessages($stockErrors);
        }

        // 5. Calculate ERP prices, VAT, Delivery Fee & Totals
        // Delivery Fee: 0 - 100 OMR, taxed at 5%
        $deliveryFee = isset($data['delivery_fee']) ? (float) $data['delivery_fee'] : 0.000;
        if ($deliveryFee < 0 || $deliveryFee > 100) {
            throw ValidationException::withMessages(['delivery_fee' => ['Delivery fee must be between 0 and 100 OMR.']]);
        }
        $deliveryVat = round($deliveryFee * 0.05, 3);

        $subtotal = 0.000;
        $itemsVat = 0.000;
        $preparedItems = [];

        foreach ($resolvedLines as $idx => $item) {
            $p = $item['product'];
            $qty = $item['quantity'];

            // Price from RETAIL tier or fallback selling_price. Store prices are ignored.
            $retailTier = $p->pricingTiers->where('price_tier', 'RETAIL')->first();
            $unitPrice = $retailTier ? (float) $retailTier->unit_price : (float) ($p->selling_price ?? 0.000);

            // VAT rate from taxRate
            $vatRate = (float) ($p->taxRate?->rate_percent ?? 0.00);

            $lineSubtotal = round($qty * $unitPrice, 3);
            $lineVat = round($lineSubtotal * ($vatRate / 100), 3);
            $lineTotal = round($lineSubtotal + $lineVat, 3);

            $subtotal += $lineSubtotal;
            $itemsVat += $lineVat;

            $preparedItems[] = [
                'product_id' => $p->product_id,
                'sku_code' => $p->sku_code,
                'product_name' => $p->product_name,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'vat_rate' => $vatRate,
                'vat_amount' => $lineVat,
                'line_total' => $lineTotal,
            ];
        }

        $vatTotal = round($itemsVat + $deliveryVat, 3);
        $grandTotal = round($subtotal + $deliveryFee + $vatTotal, 3);

        // Payment status rule: PREPAID orders accept payment_status PAID from API, others start PENDING
        $passedPaymentStatus = strtoupper(trim((string) ($data['payment_status'] ?? '')));
        if ($paymentMethod === 'PREPAID' && $passedPaymentStatus === 'PAID') {
            $paymentStatus = 'PAID';
        } else {
            $paymentStatus = 'PENDING';
        }

        // Staff-only fields: API calls ($apiKeyId present) must ignore customer_id, fulfilment_branch_id, fulfilment_warehouse_id, created_by
        $isApi = ! is_null($apiKeyId);
        $customerId = $isApi ? null : (! empty($data['customer_id']) ? (int) $data['customer_id'] : null);
        $fulfilmentBranchId = $isApi ? null : (! empty($data['fulfilment_branch_id']) ? (int) $data['fulfilment_branch_id'] : null);
        $fulfilmentWarehouseId = $isApi ? null : (! empty($data['fulfilment_warehouse_id']) ? (int) $data['fulfilment_warehouse_id'] : null);
        $createdBy = $isApi ? null : $user?->user_id;

        // 6. Generate order_no via DocumentSequenceService (ONL-{YYYY}-{6 digits})
        $orderNo = $this->sequenceService->generateOnlineOrderNumber($fulfilmentBranchId);

        // 7. Atomic persistence under DB Transaction
        return DB::transaction(function () use (
            $data, $orderNo, $source, $externalRef, $customerName, $customerPhone,
            $deliveryMethod, $deliveryAddress, $paymentMethod, $paymentStatus,
            $subtotal, $deliveryFee, $vatTotal, $grandTotal, $customerId,
            $fulfilmentBranchId, $fulfilmentWarehouseId, $createdBy,
            $preparedItems, $apiKeyId
        ) {
            $order = OnlineOrder::create([
                'order_no' => $orderNo,
                'source' => $source,
                'external_ref' => $externalRef ?: null,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'customer_email' => ! empty($data['customer_email']) ? trim($data['customer_email']) : null,
                'customer_id' => $customerId,
                'delivery_method' => $deliveryMethod,
                'delivery_address' => $deliveryAddress ?: null,
                'city' => ! empty($data['city']) ? trim($data['city']) : null,
                'delivery_notes' => ! empty($data['delivery_notes']) ? trim($data['delivery_notes']) : null,
                'fulfilment_branch_id' => $fulfilmentBranchId,
                'fulfilment_warehouse_id' => $fulfilmentWarehouseId,
                'status' => 'NEW',
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'vat_total' => $vatTotal,
                'grand_total' => $grandTotal,
                'placed_at' => now(),
                'created_by' => $createdBy,
                'api_key_id' => $apiKeyId,
            ]);

            foreach ($preparedItems as $itemRow) {
                $itemRow['online_order_id'] = $order->online_order_id;
                OnlineOrderItem::create($itemRow);
            }

            // Status log
            OnlineOrderStatusLog::create([
                'online_order_id' => $order->online_order_id,
                'from_status' => null,
                'to_status' => 'NEW',
                'user_id' => $createdBy,
                'note' => 'Order placed via ' . $source . ($externalRef ? " (Ref: {$externalRef})" : ''),
                'created_at' => now(),
            ]);

            // AuditLog entry
            AuditLog::create([
                'user_id' => $createdBy,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'ONLINE_ORDER_CREATED',
                'record_table' => 'online_orders',
                'record_id' => $order->online_order_id,
                'details_json' => json_encode([
                    'order_no' => $order->order_no,
                    'source' => $source,
                    'external_ref' => $externalRef,
                    'grand_total' => $grandTotal,
                    'items_count' => count($preparedItems),
                    'api_key_id' => $apiKeyId,
                ]),
                'ip_address' => request()?->ip(),
            ]);

            $order->load(['items', 'statusLogs']);
            $order->wasRecentlyCreated = true;

            return $order;
        });
    }

    /**
     * Get candidate fulfilment warehouses with stock coverage for each line.
     * Candidate warehouses are active, non-bonded (DUTY_PAID) with sales_channel RETAIL or GROCERY.
     *
     * @param OnlineOrder $order
     * @return array
     */
    public function getCandidateWarehouses(OnlineOrder $order): array
    {
        $order->loadMissing('items.product');

        $warehouses = Warehouse::where('is_active', true)
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->whereIn('sales_channel', ['RETAIL', 'GROCERY', 'ALL'])
            ->with('branch')
            ->orderBy('warehouse_id')
            ->get();

        $productIds = $order->items->pluck('product_id')->unique()->filter()->toArray();

        // Query available duty-paid non-expired stock per warehouse and product
        $stockMap = [];
        if (! empty($productIds)) {
            $stocks = DB::table('warehouse_stock')
                ->join('stock_batches', 'warehouse_stock.batch_id', '=', 'stock_batches.batch_id')
                ->whereIn('warehouse_stock.warehouse_id', $warehouses->pluck('warehouse_id'))
                ->whereIn('warehouse_stock.product_id', $productIds)
                ->where('stock_batches.duty_status', 'DUTY_PAID')
                ->where(function ($q) {
                    $q->whereNull('stock_batches.expiry_date')
                        ->orWhere('stock_batches.expiry_date', '>=', now()->toDateString());
                })
                ->select(
                    'warehouse_stock.warehouse_id',
                    'warehouse_stock.product_id',
                    DB::raw('SUM(warehouse_stock.quantity_available) as available_qty')
                )
                ->groupBy('warehouse_stock.warehouse_id', 'warehouse_stock.product_id')
                ->get();

            foreach ($stocks as $s) {
                $stockMap[$s->warehouse_id][$s->product_id] = (float) $s->available_qty;
            }
        }

        $candidateList = [];
        foreach ($warehouses as $wh) {
            $coversAll = true;
            $lines = [];

            foreach ($order->items as $item) {
                $avail = (float) ($stockMap[$wh->warehouse_id][$item->product_id] ?? 0.0);
                $required = (float) $item->quantity;
                $coversLine = ($avail >= $required);
                if (! $coversLine) {
                    $coversAll = false;
                }

                $lines[] = [
                    'product_id' => $item->product_id,
                    'sku_code' => $item->sku_code,
                    'product_name' => $item->product_name,
                    'required_quantity' => $required,
                    'available_quantity' => $avail,
                    'covers' => $coversLine,
                ];
            }

            $candidateList[] = [
                'warehouse_id' => $wh->warehouse_id,
                'warehouse_code' => $wh->warehouse_code,
                'warehouse_name' => $wh->warehouse_name,
                'sales_channel' => $wh->sales_channel,
                'branch_id' => $wh->branch_id,
                'branch_name' => $wh->branch?->branch_name ?? '-',
                'covers_all' => $coversAll,
                'items' => $lines,
            ];
        }

        return $candidateList;
    }

    /**
     * Confirm an online order:
     * - Only allowed for NEW orders.
     * - Selects fulfilment warehouse (provided, or first covering all lines).
     * - Resolves or creates Customer by phone (ECOM-<digits>, limit 0, terms 0 days).
     * - Creates SalesOrder with order_channel = 'ECOMMERCE', copies items, sets delivery_fee as packing_charge with 5% VAT.
     * - Confirms SalesOrder via SalesOrderService::confirm (reserves stock, credit check skipped).
     * - Sets order status to CONFIRMED, confirmed_at, links sales_order_id, branch, warehouse.
     * - Logs status change and audit log.
     */
    public function confirm(OnlineOrder $order, ?User $user = null, ?int $warehouseId = null): OnlineOrder
    {
        if ($order->status !== 'NEW') {
            throw new Exception("Only NEW orders can be confirmed (current: {$order->status}).");
        }

        $actingUser = $user ?? ($order->created_by ? User::find($order->created_by) : null) ?? User::first();
        if (! $actingUser) {
            throw new Exception("No user found to confirm the order.");
        }

        $candidates = $this->getCandidateWarehouses($order);

        $selectedWh = null;
        if ($warehouseId) {
            $candidate = collect($candidates)->firstWhere('warehouse_id', $warehouseId);
            if (! $candidate) {
                throw new Exception("Warehouse #{$warehouseId} is not a valid candidate fulfilment warehouse.");
            }
            if (! $candidate['covers_all']) {
                throw new Exception("Warehouse {$candidate['warehouse_name']} does not have sufficient stock to cover all order lines.");
            }
            $selectedWh = Warehouse::findOrFail($warehouseId);
        } else {
            $firstCovering = collect($candidates)->firstWhere('covers_all', true);
            if (! $firstCovering) {
                throw new Exception("No candidate warehouse has sufficient stock to fulfill order {$order->order_no}.");
            }
            $selectedWh = Warehouse::findOrFail($firstCovering['warehouse_id']);
        }

        return DB::transaction(function () use ($order, $selectedWh, $actingUser) {
            // Find or create Customer by phone
            $phoneDigits = preg_replace('/\D/', '', (string) $order->customer_phone);
            $customerCode = 'ECOM-' . ($phoneDigits ?: $order->online_order_id);

            $customer = null;
            if ($order->customer_id) {
                $customer = Customer::find($order->customer_id);
            }
            if (! $customer && ! empty($order->customer_phone)) {
                $customer = Customer::where('phone', $order->customer_phone)
                    ->orWhere('customer_code', $customerCode)
                    ->first();
            }
            if (! $customer) {
                $customer = Customer::create([
                    'customer_code' => $customerCode,
                    'customer_name' => $order->customer_name,
                    'customer_segment' => 'ECOMMERCE',
                    'customer_type' => 'RETAIL',
                    'phone' => $order->customer_phone,
                    'email' => $order->customer_email,
                    'credit_limit' => 0.000,
                    'payment_terms_days' => 0,
                    'credit_status' => 'ACTIVE',
                    'is_active' => true,
                ]);
            }

            // Create Sales Order for selected warehouse & branch
            $soData = [
                'branch_id' => $selectedWh->branch_id,
                'customer_id' => $customer->customer_id,
                'warehouse_id' => $selectedWh->warehouse_id,
                'order_channel' => 'ECOMMERCE',
                'payment_terms_days' => 0,
                'notes' => "Online Order {$order->order_no}",
                'is_packing_manual' => true,
                'packing_charge' => (float) $order->delivery_fee,
                'packing_vat_rate' => 5.00,
            ];

            $itemsData = [];
            foreach ($order->items as $item) {
                $itemsData[] = [
                    'product_id' => $item->product_id,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'vat_rate' => (float) $item->vat_rate,
                ];
            }

            $salesOrder = $this->salesOrderService->create($soData, $itemsData, $actingUser);

            // Confirm Sales Order (reserves stock in warehouse, credit check skipped)
            $confirmedSo = $this->salesOrderService->confirm($salesOrder, $actingUser);

            $fromStatus = $order->status;
            $order->customer_id = $customer->customer_id;
            $order->fulfilment_branch_id = $selectedWh->branch_id;
            $order->fulfilment_warehouse_id = $selectedWh->warehouse_id;
            $order->sales_order_id = $confirmedSo->order_id;
            $order->status = 'CONFIRMED';
            $order->confirmed_at = now();
            $order->save();

            OnlineOrderStatusLog::create([
                'online_order_id' => $order->online_order_id,
                'from_status' => $fromStatus,
                'to_status' => 'CONFIRMED',
                'user_id' => $actingUser->user_id,
                'note' => "Order confirmed. Linked to Sales Order {$confirmedSo->so_no} from {$selectedWh->warehouse_name}.",
                'created_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $actingUser->user_id,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'ONLINE_ORDER_CONFIRMED',
                'record_table' => 'online_orders',
                'record_id' => $order->online_order_id,
                'details_json' => json_encode([
                    'order_no' => $order->order_no,
                    'sales_order_id' => $confirmedSo->order_id,
                    'so_no' => $confirmedSo->so_no,
                    'warehouse_id' => $selectedWh->warehouse_id,
                ]),
                'ip_address' => request()?->ip(),
            ]);

            return $order->load(['items', 'statusLogs', 'salesOrder']);
        });
    }

    /**
     * Mark an order as PACKED.
     * Allowed for CONFIRMED orders. No stock movement.
     */
    public function pack(OnlineOrder $order, ?User $user = null): OnlineOrder
    {
        if ($order->status !== 'CONFIRMED') {
            throw new Exception("Only CONFIRMED orders can be packed (current: {$order->status}).");
        }

        $actingUser = $user ?? ($order->created_by ? User::find($order->created_by) : null) ?? User::first();

        return DB::transaction(function () use ($order, $actingUser) {
            $fromStatus = $order->status;
            $order->status = 'PACKED';
            $order->save();

            OnlineOrderStatusLog::create([
                'online_order_id' => $order->online_order_id,
                'from_status' => $fromStatus,
                'to_status' => 'PACKED',
                'user_id' => $actingUser?->user_id,
                'note' => 'Order items packed and prepared for fulfillment.',
                'created_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $actingUser?->user_id,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'ONLINE_ORDER_PACKED',
                'record_table' => 'online_orders',
                'record_id' => $order->online_order_id,
                'details_json' => json_encode(['order_no' => $order->order_no]),
                'ip_address' => request()?->ip(),
            ]);

            return $order->load(['items', 'statusLogs']);
        });
    }

    /**
     * Dispatch a DELIVERY order for delivery.
     * PACKED -> OUT_FOR_DELIVERY.
     * Creates & dispatches DeliveryNote, posts SalesInvoice, records payment if PREPAID (already PAID).
     */
    public function dispatch(OnlineOrder $order, ?string $driver = null, ?string $vehicle = null, ?User $user = null): OnlineOrder
    {
        if ($order->status !== 'PACKED') {
            throw new Exception("Only PACKED orders can be dispatched (current: {$order->status}).");
        }
        if ($order->delivery_method !== 'DELIVERY') {
            throw new Exception("Only DELIVERY orders can be dispatched for delivery (method: {$order->delivery_method}). For PICKUP orders, use handover.");
        }
        if (! $order->sales_order_id) {
            throw new Exception("Order has no linked sales order.");
        }

        $actingUser = $user ?? ($order->created_by ? User::find($order->created_by) : null) ?? User::first();
        if (! $actingUser) {
            throw new Exception("No user found to perform dispatch.");
        }

        return DB::transaction(function () use ($order, $driver, $vehicle, $actingUser) {
            $salesOrder = SalesOrder::with('items')->findOrFail($order->sales_order_id);

            $dnItems = [];
            foreach ($salesOrder->items as $item) {
                $dnItems[] = [
                    'order_item_id' => $item->item_id,
                    'quantity' => (float) $item->quantity,
                ];
            }

            $meta = [
                'driver_name' => $driver,
                'vehicle_no' => $vehicle,
                'notes' => "Dispatch for Online Order {$order->order_no}",
            ];

            $dn = $this->deliveryNoteService->createAndDispatch($salesOrder, $dnItems, $meta, $actingUser);

            $invoice = $this->invoiceService->postFromDeliveryNote($dn, $actingUser, [
                'invoice_date' => now()->toDateString(),
                'payment_terms_days' => 0,
                'notes' => "Invoice for Online Order {$order->order_no}",
            ]);

            // For PREPAID orders already marked PAID, record the payment against the invoice immediately
            if ($order->payment_status === 'PAID') {
                $this->invoiceService->recordPayment($invoice, [
                    'amount' => (float) $invoice->grand_total,
                    'method' => 'ONLINE',
                    'reference' => $order->external_ref ?? $order->order_no,
                    'notes' => "Prepaid online order {$order->order_no}",
                ], $actingUser);
            }

            $fromStatus = $order->status;
            $order->invoice_id = $invoice->invoice_id;
            $order->status = 'OUT_FOR_DELIVERY';
            $order->dispatched_at = now();
            $order->save();

            OnlineOrderStatusLog::create([
                'online_order_id' => $order->online_order_id,
                'from_status' => $fromStatus,
                'to_status' => 'OUT_FOR_DELIVERY',
                'user_id' => $actingUser->user_id,
                'note' => "Order dispatched via DN {$dn->dn_no}, Invoice {$invoice->invoice_no}." . ($driver ? " Driver: {$driver}" : ''),
                'created_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $actingUser->user_id,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'ONLINE_ORDER_DISPATCHED',
                'record_table' => 'online_orders',
                'record_id' => $order->online_order_id,
                'details_json' => json_encode([
                    'order_no' => $order->order_no,
                    'dn_no' => $dn->dn_no,
                    'invoice_no' => $invoice->invoice_no,
                    'driver' => $driver,
                    'vehicle' => $vehicle,
                ]),
                'ip_address' => request()?->ip(),
            ]);

            return $order->load(['items', 'statusLogs', 'salesOrder', 'invoice']);
        });
    }

    /**
     * Mark an OUT_FOR_DELIVERY order as DELIVERED.
     * Records payment for COD or CARD_ON_DELIVERY and updates payment_status = PAID.
     */
    public function deliver(OnlineOrder $order, ?string $paymentMethod = null, ?User $user = null): OnlineOrder
    {
        if ($order->status !== 'OUT_FOR_DELIVERY') {
            throw new Exception("Only OUT_FOR_DELIVERY orders can be marked delivered (current: {$order->status}).");
        }

        $actingUser = $user ?? ($order->created_by ? User::find($order->created_by) : null) ?? User::first();
        if (! $actingUser) {
            throw new Exception("No user found to perform delivery.");
        }

        return DB::transaction(function () use ($order, $paymentMethod, $actingUser) {
            $invoice = $order->invoice;
            if (! $invoice && $order->invoice_id) {
                $invoice = \App\Models\SalesInvoice::find($order->invoice_id);
            }

            if ($invoice && ! in_array($invoice->status, ['PAID'])) {
                $method = $paymentMethod ?: ($order->payment_method === 'CARD_ON_DELIVERY' ? 'CARD' : 'CASH');
                $this->invoiceService->recordPayment($invoice, [
                    'amount' => (float) $invoice->balance_due,
                    'method' => $method,
                    'reference' => "Delivery payment for {$order->order_no}",
                    'notes' => "Payment collected upon delivery",
                ], $actingUser);
            }

            $fromStatus = $order->status;
            $order->status = 'DELIVERED';
            $order->payment_status = 'PAID';
            $order->delivered_at = now();
            $order->save();

            OnlineOrderStatusLog::create([
                'online_order_id' => $order->online_order_id,
                'from_status' => $fromStatus,
                'to_status' => 'DELIVERED',
                'user_id' => $actingUser->user_id,
                'note' => 'Order successfully delivered to customer.',
                'created_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $actingUser->user_id,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'ONLINE_ORDER_DELIVERED',
                'record_table' => 'online_orders',
                'record_id' => $order->online_order_id,
                'details_json' => json_encode([
                    'order_no' => $order->order_no,
                    'payment_method' => $paymentMethod ?? $order->payment_method,
                ]),
                'ip_address' => request()?->ip(),
            ]);

            return $order->load(['items', 'statusLogs', 'invoice']);
        });
    }

    /**
     * Handover a PICKUP order at counter:
     * PACKED -> COLLECTED.
     * Dispatches DeliveryNote, posts SalesInvoice, records payment, updates payment_status = PAID.
     */
    public function handover(OnlineOrder $order, ?string $paymentMethod = null, ?User $user = null): OnlineOrder
    {
        if ($order->status !== 'PACKED') {
            throw new Exception("Only PACKED pickup orders can be handed over (current: {$order->status}).");
        }
        if ($order->delivery_method !== 'PICKUP') {
            throw new Exception("Only PICKUP orders can be handed over (method: {$order->delivery_method}). For DELIVERY orders, use dispatch and deliver.");
        }
        if (! $order->sales_order_id) {
            throw new Exception("Order has no linked sales order.");
        }

        $actingUser = $user ?? ($order->created_by ? User::find($order->created_by) : null) ?? User::first();
        if (! $actingUser) {
            throw new Exception("No user found to perform handover.");
        }

        return DB::transaction(function () use ($order, $paymentMethod, $actingUser) {
            $salesOrder = SalesOrder::with('items')->findOrFail($order->sales_order_id);

            $dnItems = [];
            foreach ($salesOrder->items as $item) {
                $dnItems[] = [
                    'order_item_id' => $item->item_id,
                    'quantity' => (float) $item->quantity,
                ];
            }

            $meta = [
                'notes' => "Customer pickup handover for Online Order {$order->order_no}",
            ];

            $dn = $this->deliveryNoteService->createAndDispatch($salesOrder, $dnItems, $meta, $actingUser);

            $invoice = $this->invoiceService->postFromDeliveryNote($dn, $actingUser, [
                'invoice_date' => now()->toDateString(),
                'payment_terms_days' => 0,
                'notes' => "Invoice for Online Order Pickup {$order->order_no}",
            ]);

            // Records payment taken at counter (or prepaid)
            if (! in_array($invoice->status, ['PAID'])) {
                $method = $paymentMethod ?: ($order->payment_method === 'PREPAID' ? 'ONLINE' : 'CASH');
                $this->invoiceService->recordPayment($invoice, [
                    'amount' => (float) $invoice->balance_due,
                    'method' => $method,
                    'reference' => "Pickup payment for {$order->order_no}",
                    'notes' => "Payment collected at counter handover",
                ], $actingUser);
            }

            $fromStatus = $order->status;
            $order->invoice_id = $invoice->invoice_id;
            $order->status = 'COLLECTED';
            $order->payment_status = 'PAID';
            $order->dispatched_at = now();
            $order->delivered_at = now();
            $order->save();

            OnlineOrderStatusLog::create([
                'online_order_id' => $order->online_order_id,
                'from_status' => $fromStatus,
                'to_status' => 'COLLECTED',
                'user_id' => $actingUser->user_id,
                'note' => "Order collected by customer at counter. DN: {$dn->dn_no}, Invoice: {$invoice->invoice_no}.",
                'created_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $actingUser->user_id,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'ONLINE_ORDER_COLLECTED',
                'record_table' => 'online_orders',
                'record_id' => $order->online_order_id,
                'details_json' => json_encode([
                    'order_no' => $order->order_no,
                    'dn_no' => $dn->dn_no,
                    'invoice_no' => $invoice->invoice_no,
                ]),
                'ip_address' => request()?->ip(),
            ]);

            return $order->load(['items', 'statusLogs', 'salesOrder', 'invoice']);
        });
    }

    /**
     * Cancel an online order.
     * Allowed for NEW, CONFIRMED, and PACKED orders.
     * Releases reserved stock via SalesOrderService::cancel if confirmed/packed.
     * Sets payment_status = 'REFUNDED' if order was PAID.
     */
    public function cancel(OnlineOrder $order, string $reason, ?User $user = null): OnlineOrder
    {
        if (! in_array($order->status, ['NEW', 'CONFIRMED', 'PACKED'])) {
            throw new Exception("Order {$order->order_no} is {$order->status} and cannot be cancelled. Only NEW, CONFIRMED, or PACKED orders can be cancelled.");
        }

        $actingUser = $user ?? ($order->created_by ? User::find($order->created_by) : null) ?? User::first();

        return DB::transaction(function () use ($order, $reason, $actingUser) {
            if ($order->sales_order_id && in_array($order->status, ['CONFIRMED', 'PACKED'])) {
                $salesOrder = SalesOrder::find($order->sales_order_id);
                if ($salesOrder && ! in_array($salesOrder->status, ['CANCELLED'])) {
                    $this->salesOrderService->cancel($salesOrder, $actingUser ?? User::first());
                }
            }

            $fromStatus = $order->status;
            $order->status = 'CANCELLED';
            $order->cancelled_at = now();
            $order->cancel_reason = $reason;
            if ($order->payment_status === 'PAID') {
                $order->payment_status = 'REFUNDED';
            }
            $order->save();

            OnlineOrderStatusLog::create([
                'online_order_id' => $order->online_order_id,
                'from_status' => $fromStatus,
                'to_status' => 'CANCELLED',
                'user_id' => $actingUser?->user_id,
                'note' => $reason,
                'created_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $actingUser?->user_id,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'ONLINE_ORDER_CANCELLED',
                'record_table' => 'online_orders',
                'record_id' => $order->online_order_id,
                'details_json' => json_encode([
                    'order_no' => $order->order_no,
                    'cancel_reason' => $reason,
                    'from_status' => $fromStatus,
                ]),
                'ip_address' => request()?->ip(),
            ]);

            return $order->load(['items', 'statusLogs', 'salesOrder']);
        });
    }
}
