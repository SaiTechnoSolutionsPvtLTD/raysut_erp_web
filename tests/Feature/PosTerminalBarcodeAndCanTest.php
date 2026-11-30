<?php

use App\Models\Branch;
use App\Models\Counter;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('pos terminal returns 200 with products for open shift and accepts checkout with CAN quantity of 24', function () {
    $this->seed();

    $branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $counter = Counter::where('branch_id', $branch->branch_id)->firstOrFail();

    $cashier = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
    if (! $cashier->hasRole('Cashier')) {
        $cashier->roles()->attach($cashierRole->role_id);
    }

    // 1. Open shift for the cashier & counter
    $shiftService = app(ShiftService::class);
    $shift = $shiftService->open($cashier, $counter->counter_id, 50.000);

    // 2. Terminal route returns 200 without bulky inline catalogue
    $response = $this->actingAs($cashier)->get(route('pos.terminal'));
    $response->assertStatus(200);
    $response->assertViewHas('currentShift');
    $response->assertViewMissing('products');

    // 3. Ensure a product with UOM 'CAN' exists and has duty-paid stock
    $canUom = Uom::firstOrCreate(['uom_code' => 'CAN'], ['uom_name' => 'Can']);
    $canProduct = Product::where('sku_code', 'SKU-HEIN-CAN-330')->first();
    if (! $canProduct) {
        $canProduct = Product::firstOrFail();
    }
    $canProduct->base_uom_id = $canUom->uom_id;
    $canProduct->save();

    $warehouse = Warehouse::where('branch_id', $branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->firstOrFail();

    $batch = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-CAN-DP-TEST',
    ], [
        'product_id' => $canProduct->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addYear(),
    ]);

    app(StockLedgerService::class)->recordIntake(
        warehouseId: $warehouse->warehouse_id,
        productId: $canProduct->product_id,
        batchId: $batch->batch_id,
        quantity: 50.0,
        meta: ['movement_type' => 'INTAKE_GRN', 'user_id' => $cashier->user_id]
    );

    // 4. Checkout with CAN line quantity of 24
    $checkoutResponse = $this->actingAs($cashier)->postJson(route('pos.checkout'), [
        'cart' => [
            [
                'product_id' => $canProduct->product_id,
                'quantity' => 24,
                'unit_price' => 1.500,
            ],
        ],
        'payment' => [
            'method' => 'CASH',
            'cash_amount' => 500.000,
        ],
        'civil_id' => '10459823',
        'permit_verification' => [
            'civil_id' => '10459823',
            'holder_name' => 'Ahmed Al-Harthy',
            'permit_no' => 'ROP-10459823-26',
            'annual_limit' => 1000.000,
            'used_amount' => 50.000,
            'remaining_amount' => 950.000,
            'valid_from' => now()->startOfYear()->toDateString(),
            'valid_to' => now()->endOfYear()->toDateString(),
            'verified_at' => now()->toDateTimeString(),
            'entry_method' => 'MANUAL',
            'attested' => true,
        ],
        'counter_id' => $counter->counter_id,
    ]);

    $checkoutResponse->assertStatus(200);
    $checkoutResponse->assertJson(['success' => true]);

    // Assert sale item was created with exact quantity of 24
    $this->assertDatabaseHas('retail_sale_items', [
        'product_id' => $canProduct->product_id,
        'quantity' => 24.00,
    ]);
});

test('master-data products, pos terminal and po create form render with data on sqlite', function () {
    $this->seed();

    $admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $admin->hasRole('Super Admin')) {
        $admin->roles()->attach($superAdminRole->role_id);
    }

    // 1. Verify connection is strictly SQLite in-memory
    expect(config('database.default'))->toBe('sqlite');
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');

    // 2. Open /master-data/products
    $prodResponse = $this->actingAs($admin)->get(route('master-data.products'));
    $prodResponse->assertStatus(200);

    // 3. Open /pos/terminal
    $posResponse = $this->actingAs($admin)->get(route('pos.terminal'));
    $posResponse->assertStatus(200);

    // 4. Open Purchase Order create form
    $poResponse = $this->actingAs($admin)->get(route('purchase-import.purchase-orders'));
    $poResponse->assertStatus(200);
});
