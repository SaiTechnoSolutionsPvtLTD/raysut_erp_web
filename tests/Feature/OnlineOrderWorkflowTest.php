<?php

use App\Livewire\Ecommerce\OnlineOrderManagement;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesOrderReservation;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\OnlineOrderService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['ecommerce.enabled' => true]);
    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }

    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->branch->update(['branch_type' => 'MIXED']);

    $this->vatZero = TaxVatRate::firstOrCreate(
        ['rate_percent' => 0.00],
        ['rate_name' => 'Zero Rated VAT', 'is_active' => true]
    );

    $this->vatFive = TaxVatRate::firstOrCreate(
        ['rate_percent' => 5.00],
        ['rate_name' => 'Standard VAT 5%', 'is_active' => true]
    );

    $this->uomPiece = Uom::firstOrCreate(
        ['uom_code' => 'PCS'],
        ['uom_name' => 'Pieces', 'is_active' => true]
    );

    $this->ecomCat = ProductCategory::create([
        'category_code' => 'CAT-ECOM-WF',
        'category_name' => 'Online Goods',
        'is_active' => true,
        'grocery_allowed' => true,
        'ecommerce_allowed' => true,
    ]);

    $this->warehouse = Warehouse::create([
        'company_id' => $this->branch->company_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_code' => 'WH-WF-RET',
        'warehouse_name' => 'Fulfillment Hub',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $this->product = Product::create([
        'sku_code' => 'WF-PROD-01',
        'product_name' => 'Workflow Test Product',
        'category_id' => $this->ecomCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatFive->tax_rate_id,
        'cost_price' => 2.000,
        'selling_price' => 5.000,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    $this->product->pricingTiers()->create([
        'price_tier' => 'RETAIL',
        'unit_price' => 5.000,
        'min_quantity' => 1,
        'effective_from' => now()->subDay()->toDateString(),
    ]);

    // Seed stock in warehouse (duty-paid, non-expired)
    $ledgerService = app(StockLedgerService::class);
    $batch = \App\Models\StockBatch::create([
        'batch_number' => 'BATCH-WF-001',
        'product_id' => $this->product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addMonths(6)->toDateString(),
        'cost_per_unit' => 2.000,
    ]);

    $ledgerService->recordIntake(
        $this->warehouse->warehouse_id,
        $this->product->product_id,
        $batch->batch_id,
        50
    );
});

test('online order workflow: confirmation reserves stock, creates customer, and links sales order', function () {
    $service = app(OnlineOrderService::class);

    $order = $service->create([
        'source' => 'WEB',
        'customer_name' => 'Nasser Al-Harthy',
        'customer_phone' => '96891234567',
        'customer_email' => 'nasser@test.com',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Villa 12, Muscat Hills',
        'city' => 'Muscat',
        'payment_method' => 'COD',
        'delivery_fee' => 2.000,
        'items' => [
            ['sku_code' => 'WF-PROD-01', 'quantity' => 4],
        ],
    ], $this->admin);

    expect($order->status)->toBe('NEW');

    // Confirm order
    $confirmed = $service->confirm($order, $this->admin);

    expect($confirmed->status)->toBe('CONFIRMED')
        ->and($confirmed->sales_order_id)->not->toBeNull()
        ->and($confirmed->fulfilment_warehouse_id)->toBe($this->warehouse->warehouse_id)
        ->and($confirmed->customer_id)->not->toBeNull();

    // Verify Customer
    $customer = Customer::find($confirmed->customer_id);
    expect($customer)->not->toBeNull()
        ->and($customer->customer_code)->toBe('ECOM-96891234567')
        ->and((float) $customer->credit_limit)->toBe(0.0)
        ->and($customer->payment_terms_days)->toBe(0)
        ->and($customer->customer_segment)->toBe('ECOMMERCE');

    // Verify Sales Order
    $so = SalesOrder::with(['items', 'reservations'])->find($confirmed->sales_order_id);
    expect($so)->not->toBeNull()
        ->and($so->order_channel)->toBe('ECOMMERCE')
        ->and($so->status)->toBe('CONFIRMED')
        ->and((float) $so->packing_charge)->toBe(2.000)
        ->and((float) $so->packing_vat_rate)->toBe(5.00)
        ->and($so->items)->toHaveCount(1)
        ->and((float) $so->items->first()->quantity_reserved)->toBe(4.0);

    // Verify stock was reserved in warehouse_stock
    $stock = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)
        ->where('product_id', $this->product->product_id)
        ->first();

    expect((float) $stock->quantity_reserved)->toBe(4.0)
        ->and((float) $stock->quantity_available)->toBe(46.0);
});

test('online order workflow: pack transitions order from CONFIRMED to PACKED', function () {
    $service = app(OnlineOrderService::class);

    $order = $service->create([
        'source' => 'APP',
        'customer_name' => 'Said Al-Kharusi',
        'customer_phone' => '96892345678',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Flat 402, Bowsher',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'WF-PROD-01', 'quantity' => 2],
        ],
    ], $this->admin);

    $service->confirm($order, $this->admin);
    $packed = $service->pack($order, $this->admin);

    expect($packed->status)->toBe('PACKED')
        ->and($packed->statusLogs()->where('to_status', 'PACKED')->exists())->toBeTrue();
});

test('online order workflow: dispatch for delivery creates delivery note and posts invoice', function () {
    $service = app(OnlineOrderService::class);

    $order = $service->create([
        'source' => 'WEB',
        'customer_name' => 'Fatma Al-Balushi',
        'customer_phone' => '96893456789',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Way 1423, Ruwi',
        'payment_method' => 'COD',
        'delivery_fee' => 1.500,
        'items' => [
            ['sku_code' => 'WF-PROD-01', 'quantity' => 3],
        ],
    ], $this->admin);

    $service->confirm($order, $this->admin);
    $service->pack($order, $this->admin);

    $dispatched = $service->dispatch($order, 'Ahmed Al-Raisi', 'OM-8871', $this->admin);

    expect($dispatched->status)->toBe('OUT_FOR_DELIVERY')
        ->and($dispatched->invoice_id)->not->toBeNull()
        ->and($dispatched->dispatched_at)->not->toBeNull();

    // Verify Sales Invoice
    $invoice = \App\Models\SalesInvoice::find($dispatched->invoice_id);
    expect($invoice)->not->toBeNull()
        ->and($invoice->status)->toBe('POSTED')
        ->and($invoice->order_channel)->toBe('ECOMMERCE')
        ->and((float) $invoice->packing_charge)->toBe(1.500);

    // Verify stock deduction from reserved
    $stock = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)
        ->where('product_id', $this->product->product_id)
        ->first();

    expect((float) $stock->quantity_on_hand)->toBe(47.0)
        ->and((float) $stock->quantity_reserved)->toBe(0.0)
        ->and((float) $stock->quantity_available)->toBe(47.0);
});

test('online order workflow: prepaid order records invoice payment immediately on dispatch', function () {
    $service = app(OnlineOrderService::class);

    $order = $service->create([
        'source' => 'WEB',
        'customer_name' => 'Maryam Al-Hinai',
        'customer_phone' => '96894567890',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Al-Khuwair',
        'payment_method' => 'PREPAID',
        'payment_status' => 'PAID',
        'external_ref' => 'PAY-PREPAID-999',
        'items' => [
            ['sku_code' => 'WF-PROD-01', 'quantity' => 2],
        ],
    ], $this->admin);

    expect($order->payment_status)->toBe('PAID');

    $service->confirm($order, $this->admin);
    $service->pack($order, $this->admin);
    $dispatched = $service->dispatch($order, 'Khamis Driver', 'OM-1122', $this->admin);

    $invoice = \App\Models\SalesInvoice::find($dispatched->invoice_id);
    expect($invoice)->not->toBeNull()
        ->and($invoice->status)->toBe('PAID')
        ->and((float) $invoice->amount_paid)->toBe((float) $invoice->grand_total);
});

test('online order workflow: deliver records payment for COD orders', function () {
    $service = app(OnlineOrderService::class);

    $order = $service->create([
        'source' => 'WEB',
        'customer_name' => 'Ali Al-Amri',
        'customer_phone' => '96895678901',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Azaiba 101',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'WF-PROD-01', 'quantity' => 1],
        ],
    ], $this->admin);

    $service->confirm($order, $this->admin);
    $service->pack($order, $this->admin);
    $service->dispatch($order, 'Said Driver', 'OM-3344', $this->admin);

    expect($order->payment_status)->toBe('PENDING');

    $delivered = $service->deliver($order, 'CASH', $this->admin);

    expect($delivered->status)->toBe('DELIVERED')
        ->and($delivered->payment_status)->toBe('PAID')
        ->and($delivered->delivered_at)->not->toBeNull();

    $invoice = \App\Models\SalesInvoice::find($delivered->invoice_id);
    expect($invoice->status)->toBe('PAID');
});

test('online order workflow: pickup handover dispatches, invoices, and collects payment', function () {
    $service = app(OnlineOrderService::class);

    $order = $service->create([
        'source' => 'PHONE',
        'customer_name' => 'Salim Al-Busaidi',
        'customer_phone' => '96896789012',
        'delivery_method' => 'PICKUP',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'WF-PROD-01', 'quantity' => 2],
        ],
    ], $this->admin);

    $service->confirm($order, $this->admin);
    $service->pack($order, $this->admin);

    $collected = $service->handover($order, 'CARD', $this->admin);

    expect($collected->status)->toBe('COLLECTED')
        ->and($collected->payment_status)->toBe('PAID')
        ->and($collected->invoice_id)->not->toBeNull();

    $invoice = \App\Models\SalesInvoice::find($collected->invoice_id);
    expect($invoice->status)->toBe('PAID');
});

test('online order workflow: cancellation releases reserved stock and sets refund flag if paid', function () {
    $service = app(OnlineOrderService::class);

    $order = $service->create([
        'source' => 'WEB',
        'customer_name' => 'Tariq Al-Lawati',
        'customer_phone' => '96897890123',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Muttrah Corniche',
        'payment_method' => 'PREPAID',
        'payment_status' => 'PAID',
        'items' => [
            ['sku_code' => 'WF-PROD-01', 'quantity' => 5],
        ],
    ], $this->admin);

    $service->confirm($order, $this->admin);

    // Stock was reserved (5 pcs)
    $stockBefore = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)
        ->where('product_id', $this->product->product_id)
        ->first();
    expect((float) $stockBefore->quantity_reserved)->toBe(5.0);

    // Cancel order
    $cancelled = $service->cancel($order, 'Customer requested order cancellation', $this->admin);

    expect($cancelled->status)->toBe('CANCELLED')
        ->and($cancelled->payment_status)->toBe('REFUNDED')
        ->and($cancelled->cancelled_at)->not->toBeNull();

    // Verify linked Sales Order is cancelled and reservations released
    $so = SalesOrder::find($order->sales_order_id);
    expect($so->status)->toBe('CANCELLED');

    $stockAfter = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)
        ->where('product_id', $this->product->product_id)
        ->first();
    expect((float) $stockAfter->quantity_reserved)->toBe(0.0)
        ->and((float) $stockAfter->quantity_available)->toBe(50.0);
});

test('online order management livewire component renders and handles new order and transitions', function () {
    $this->actingAs($this->admin);

    $service = app(OnlineOrderService::class);
    $order = $service->create([
        'source' => 'WHATSAPP',
        'customer_name' => 'Hamad Al-Fazari',
        'customer_phone' => '96898901234',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Sohar Port Road',
        'city' => 'Sohar',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'WF-PROD-01', 'quantity' => 2],
        ],
    ], $this->admin);

    Livewire::test(OnlineOrderManagement::class)
        ->assertSee($order->order_no)
        ->assertSee('Hamad Al-Fazari')
        ->call('openDetailDrawer', $order->online_order_id)
        ->assertSet('showDetailDrawer', true)
        ->assertSee('Choose Fulfilment Warehouse')
        ->call('confirmOrder')
        ->assertSee('Confirmed')
        ->call('packOrder')
        ->assertSee('Packed');
});

test('wholesale orders and invoices display Online order badge for ecommerce channel', function () {
    $this->actingAs($this->admin);

    $service = app(OnlineOrderService::class);
    $order = $service->create([
        'source' => 'WEB',
        'customer_name' => 'Badriya Al-Siyabi',
        'customer_phone' => '96899123456',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Seeb',
        'payment_method' => 'PREPAID',
        'payment_status' => 'PAID',
        'items' => [
            ['sku_code' => 'WF-PROD-01', 'quantity' => 1],
        ],
    ], $this->admin);

    $service->confirm($order, $this->admin);
    $salesOrder = SalesOrder::find($order->sales_order_id);

    expect($salesOrder->order_channel)->toBe('ECOMMERCE');

    $response = $this->get(route('wholesale.orders.show', $salesOrder));
    $response->assertOk();
    $response->assertSee('Online order');
});
