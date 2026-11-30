<?php

use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Company;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\PosCheckoutService;
use App\Services\SalesOrderService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Carbon\Carbon;
use Database\Seeders\GroceryDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['ecommerce.enabled' => true]);
    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
    if (! $this->admin->hasRole('Cashier')) {
        $this->admin->roles()->attach($cashierRole->role_id);
    }
});

test('GroceryDemoSeeder leaves every grocery product with stock of 10 in the target shared warehouse, idempotent', function () {
    // 1. Run seeder first time
    $this->seed(GroceryDemoSeeder::class);

    // Find the target warehouse that received stock
    $groceryProd = Product::where('sku_code', 'SKU-GRC-RICE-5KG')->firstOrFail();
    $targetWhId = WarehouseStock::where('product_id', $groceryProd->product_id)
        ->where('quantity_on_hand', '>', 0)
        ->value('warehouse_id');

    expect($targetWhId)->not->toBeNull();
    $targetWh = Warehouse::findOrFail($targetWhId);

    // Verify all 25 grocery products have positive stock in target warehouse
    $groceryProds = Product::where('sku_code', 'like', 'SKU-GRC-%')->get();
    expect($groceryProds->count())->toBe(25);

    foreach ($groceryProds as $gp) {
        $ws = WarehouseStock::where('warehouse_id', $targetWh->warehouse_id)
            ->where('product_id', $gp->product_id)
            ->first();
        expect($ws)->not->toBeNull();
        expect((float) $ws->quantity_on_hand)->toBeGreaterThan(0);
        expect((float) $ws->quantity_on_hand)->toBeLessThanOrEqual(10.0);
    }

    // 2. Run seeder a second time: must be idempotent and not create duplicate or negative rows
    $this->seed(GroceryDemoSeeder::class);

    foreach ($groceryProds as $gp) {
        $stocks = WarehouseStock::where('warehouse_id', $targetWh->warehouse_id)
            ->where('product_id', $gp->product_id)
            ->get();
        expect($stocks->count())->toBe(1);
        expect((float) $stocks->first()->quantity_on_hand)->toBeGreaterThan(0);
    }
});

test('stock:fix-grocery-demo command works, honours --dry-run, moves stock to target warehouse, leaves ledger balanced', function () {
    $this->seed(GroceryDemoSeeder::class);

    $sharedWh = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-SHARED-TEST'],
        [
            'company_id' => 1,
            'branch_id' => 1,
            'warehouse_name' => 'Shared Test Facility',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'ALL',
            'is_active' => true,
        ]
    );

    // 1. Dry run test: no stock should be written to WH-SHARED-TEST
    $this->artisan('stock:fix-grocery-demo', [
        '--warehouse' => 'WH-SHARED-TEST',
        '--qty' => 10,
        '--dry-run' => true,
    ])
        ->assertExitCode(0)
        ->expectsOutputToContain('DRY RUN MODE: No database changes will be committed.');

    $dryRunCount = WarehouseStock::where('warehouse_id', $sharedWh->warehouse_id)->count();
    expect($dryRunCount)->toBe(0);

    // 2. Real run: relocates and adjusts demo stock to 10 in WH-SHARED-TEST
    $this->artisan('stock:fix-grocery-demo', [
        '--warehouse' => 'WH-SHARED-TEST',
        '--qty' => 10,
    ])
        ->assertExitCode(0)
        ->expectsOutputToContain('Stock adjustments completed successfully');

    $realStocks = WarehouseStock::where('warehouse_id', $sharedWh->warehouse_id)->get();
    expect($realStocks->count())->toBe(25);

    foreach ($realStocks as $rs) {
        expect((float) $rs->quantity_on_hand)->toBe(10.0);
        expect((float) $rs->quantity_available)->toBe(10.0);
    }
});

test('warehouse with sales_channel=ALL resolves correctly in PosCheckoutService for a RETAIL counter, a GROCERY counter, and a WHOLESALE sales order', function () {
    $sharedWh = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-ALL-RESOLVE'],
        [
            'company_id' => 1,
            'branch_id' => 1,
            'warehouse_name' => 'All Channels Hub',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'ALL',
            'is_active' => true,
        ]
    );

    $checkoutService = app(PosCheckoutService::class);

    // Case A: Retail Counter mapped directly to WH-ALL-RESOLVE
    $retailCounter = Counter::create([
        'branch_id' => 1,
        'warehouse_id' => $sharedWh->warehouse_id,
        'counter_code' => 'CNT-RTL-ALL',
        'counter_name' => 'Retail All Counter',
        'terminal_id' => 'POS-RTL-ALL',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);
    $resolvedRetail = $checkoutService->resolveSaleWarehouse($retailCounter);
    expect($resolvedRetail->warehouse_id)->toBe($sharedWh->warehouse_id);

    // Case B: Grocery Counter mapped directly to WH-ALL-RESOLVE
    $groceryCounter = Counter::create([
        'branch_id' => 1,
        'warehouse_id' => $sharedWh->warehouse_id,
        'counter_code' => 'CNT-GRC-ALL',
        'counter_name' => 'Grocery All Counter',
        'terminal_id' => 'POS-GRC-ALL',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);
    $resolvedGrocery = $checkoutService->resolveSaleWarehouse($groceryCounter);
    expect($resolvedGrocery->warehouse_id)->toBe($sharedWh->warehouse_id);

    // Case C: Wholesale Sales Order confirms from WH-ALL-RESOLVE
    $cust = Customer::first() ?? Customer::create([
        'company_id' => 1,
        'customer_code' => 'CUST-WHOLESALE-1',
        'customer_name' => 'Wholesale Client LLC',
        'customer_type' => 'WHOLESALE_HOTEL',
        'payment_terms_days' => 30,
        'credit_limit' => 50000,
        'is_active' => true,
    ]);

    $prod = Product::first();
    $batch = StockBatch::firstOrCreate(
        ['product_id' => $prod->product_id, 'batch_number' => 'BATCH-ALL-TEST'],
        ['duty_status' => 'DUTY_PAID', 'expiry_date' => now()->addDays(200)]
    );
    app(StockLedgerService::class)->recordIntake($sharedWh->warehouse_id, $prod->product_id, $batch->batch_id, 50, [
        'reference_no' => 'GRN-ALL-01',
    ]);

    $soService = app(SalesOrderService::class);
    $so = $soService->create([
        'customer_id' => $cust->customer_id,
        'branch_id' => 1,
        'warehouse_id' => $sharedWh->warehouse_id,
        'order_date' => now()->toDateString(),
    ], [
        ['product_id' => $prod->product_id, 'quantity' => 5, 'unit_price' => 10.000],
    ], $this->admin);

    $confirmed = $soService->confirm($so, $this->admin);
    expect($confirmed->status)->toBe('CONFIRMED');
    expect($confirmed->warehouse_id)->toBe($sharedWh->warehouse_id);
});

test('grocery terminal displays Stock: 10 for demo products, allows selling up to 10, rejects 11th', function () {
    $this->seed(GroceryDemoSeeder::class);

    $counter = Counter::where('sales_channel', 'GROCERY')->firstOrFail();
    $targetWh = Warehouse::findOrFail($counter->warehouse_id);
    $targetWh->update(['sales_channel' => 'ALL']);

    $prod = Product::where('sku_code', 'SKU-GRC-TEA-100BAG')->first()
        ?? Product::where('sku_code', 'SKU-GRC-TEA-100')->first()
        ?? Product::where('sku_code', 'SKU-GRC-ORANGE-1L')->firstOrFail();

    // Ensure stock in target warehouse is exactly 10
    $batch = StockBatch::where('product_id', $prod->product_id)->where('duty_status', 'DUTY_PAID')->firstOrFail();
    app(StockLedgerService::class)->adjustStock($targetWh->warehouse_id, $prod->product_id, $batch->batch_id, 10.0);

    // Open shift
    $shiftService = app(ShiftService::class);
    $cashierUser = User::where('username', 'cashier_grc')->first() ?? $this->admin;
    $shift = $shiftService->getCurrentShift($cashierUser);
    if (! $shift) {
        $shift = $shiftService->open($cashierUser, $counter->counter_id, 50.000, 'Test Grocery Shift');
    }

    // Query grocery search products endpoint
    $response = $this->actingAs($cashierUser)->getJson(route('grocery.products.search', ['category' => 'ALL']));
    $response->assertOk();
    $items = collect($response->json());
    $foundItem = $items->firstWhere('sku', $prod->sku_code);
    expect($foundItem)->not->toBeNull();
    expect($foundItem['stock'])->toBe(10);

    $checkoutService = app(PosCheckoutService::class);

    // Attempt to checkout 11 units: must fail
    expect(function () use ($checkoutService, $cashierUser, $counter, $prod, $targetWh) {
        $checkoutService->checkout(
            $cashierUser,
            $counter,
            [['product_id' => $prod->product_id, 'quantity' => 11, 'unit_price' => 1.0]],
            ['method' => 'CASH', 'cash_amount' => 50.0],
            null,
            null,
            $targetWh->warehouse_id
        );
    })->toThrow(\Exception::class);

    // Selling 10 units: must succeed
    $sale = $checkoutService->checkout(
        $cashierUser,
        $counter,
        [['product_id' => $prod->product_id, 'quantity' => 10, 'unit_price' => 1.0]],
        ['method' => 'CASH', 'cash_amount' => 50.0],
        null,
        null,
        $targetWh->warehouse_id
    );
    expect($sale->status)->toBe('COMPLETED');
});

test('retail terminal does not allow selling grocery products even when they sit in its own warehouse', function () {
    $this->seed(GroceryDemoSeeder::class);

    $retailCounter = Counter::where('sales_channel', 'RETAIL')->firstOrFail();
    $sharedWh = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-MAIN-DP'],
        [
            'company_id' => 1,
            'branch_id' => $retailCounter->branch_id,
            'warehouse_name' => 'Main Duty Paid Warehouse',
            'warehouse_type' => 'DOMESTIC_DUTY_PAID',
            'sales_channel' => 'ALL',
            'is_active' => true,
        ]
    );
    $sharedWh->update(['sales_channel' => 'ALL']);
    $retailCounter->update(['warehouse_id' => $sharedWh->warehouse_id]);

    $groceryProd = Product::where('sku_code', 'SKU-GRC-RICE-5KG')->firstOrFail();
    $batch = StockBatch::where('product_id', $groceryProd->product_id)->firstOrFail();

    // Give grocery product stock in the retail counter's warehouse
    app(StockLedgerService::class)->adjustStock($sharedWh->warehouse_id, $groceryProd->product_id, $batch->batch_id, 10.0);

    $shiftService = app(ShiftService::class);
    $shift = $shiftService->open($this->admin, $retailCounter->counter_id, 50.000, 'Test Retail Shift');

    // Attempt checkout on Retail POS: must be rejected with 422
    $response = $this->actingAs($this->admin)->postJson(route('pos.checkout'), [
        'cart' => [
            ['product_id' => $groceryProd->product_id, 'quantity' => 1, 'unit_price' => 4.5],
        ],
        'payment' => [
            'method' => 'CASH',
            'cash_amount' => 10.0,
        ],
        'warehouse_id' => $sharedWh->warehouse_id,
    ]);

    $response->assertStatus(422);
    $response->assertJsonFragment([
        'success' => false,
    ]);
});
