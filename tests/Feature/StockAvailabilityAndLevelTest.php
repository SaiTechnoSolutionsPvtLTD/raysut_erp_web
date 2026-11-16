<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Counter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ShiftService;
use App\Services\StockAvailabilityService;
use App\Services\StockLedgerService;
use App\Services\StockLevelService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('sellable totals exclude bonded stock', function () {
    $this->seed();

    $company = Company::first() ?? Company::create(['company_name' => 'RMSC Test', 'currency_code' => 'OMR']);
    $branch = Branch::whereIn('branch_type', ['RETAIL', 'MIXED'])->first() ?? Branch::create([
        'branch_code' => 'BR-TEST',
        'branch_name' => 'Test Branch',
        'branch_type' => 'RETAIL',
        'company_id' => $company->company_id,
        'is_active' => true,
    ]);

    $uom = Uom::first() ?? Uom::create(['uom_code' => 'EA', 'uom_name' => 'Each']);
    $category = ProductCategory::first() ?? ProductCategory::create(['category_name' => 'Beer']);

    $product = Product::create([
        'sku_code' => 'TEST-SKU-001',
        'barcode' => '7770001',
        'product_name' => 'Test Heineken 330ml',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'reorder_level' => 50.00,
        'is_active' => true,
    ]);

    // Active Retail warehouse (sellable)
    $retailWh = Warehouse::create([
        'company_id' => $company->company_id,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-RTL-01',
        'warehouse_name' => 'Retail Shop Muscat',
        'warehouse_type' => 'CENTRAL',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    // Active Duty-Free Bonded warehouse
    $bondedWh = Warehouse::create([
        'company_id' => $company->company_id,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-BND-01',
        'warehouse_name' => 'Bonded Warehouse',
        'warehouse_type' => 'DUTY_FREE_BONDED',
        'sales_channel' => 'WHOLESALE',
        'is_active' => true,
    ]);

    // Duty-paid batch in retail WH (should be sellable)
    $dpBatch = StockBatch::create([
        'batch_number' => 'B-DP-001',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
    ]);

    // Duty-free bonded batch in retail WH (should NOT be sellable)
    $bondedBatchInRetail = StockBatch::create([
        'batch_number' => 'B-BND-001',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);

    // Duty-free bonded batch in bonded WH (should NOT be sellable)
    $bondedBatchInBonded = StockBatch::create([
        'batch_number' => 'B-BND-002',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);

    $ledgerService = app(StockLedgerService::class);
    $ledgerService->recordIntake($retailWh->warehouse_id, $product->product_id, $dpBatch->batch_id, 100);
    $ledgerService->recordIntake($retailWh->warehouse_id, $product->product_id, $bondedBatchInRetail->batch_id, 40);
    $ledgerService->recordIntake($bondedWh->warehouse_id, $product->product_id, $bondedBatchInBonded->batch_id, 80);

    $availabilityService = app(StockAvailabilityService::class);

    $sellable = $availabilityService->sellableTotals([$product->product_id]);
    $bonded = $availabilityService->bondedTotals([$product->product_id]);

    expect((float) $sellable[$product->product_id])->toBe(100.0);
    expect((float) $bonded[$product->product_id])->toBe(120.0);
});

test('evaluate is LOW before and OK after a recordIntake that crosses reorder_level, and OUT at zero', function () {
    $this->seed();

    $company = Company::first() ?? Company::create(['company_name' => 'RMSC Test', 'currency_code' => 'OMR']);
    $branch = Branch::whereIn('branch_type', ['RETAIL', 'MIXED'])->first() ?? Branch::create([
        'branch_code' => 'BR-TEST2',
        'branch_name' => 'Test Branch 2',
        'branch_type' => 'RETAIL',
        'company_id' => $company->company_id,
        'is_active' => true,
    ]);

    $uom = Uom::first() ?? Uom::create(['uom_code' => 'EA', 'uom_name' => 'Each']);
    $category = ProductCategory::first() ?? ProductCategory::create(['category_name' => 'Beer']);

    $product = Product::create([
        'sku_code' => 'TEST-SKU-002',
        'barcode' => '7770002',
        'product_name' => 'Test Amstel 330ml',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'reorder_level' => 50.00,
        'is_active' => true,
    ]);

    $warehouse = Warehouse::create([
        'company_id' => $company->company_id,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-RTL-02',
        'warehouse_name' => 'Retail Shop 2',
        'warehouse_type' => 'CENTRAL',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $batch = StockBatch::create([
        'batch_number' => 'B-DP-002',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
    ]);

    $levelService = app(StockLevelService::class);
    $ledgerService = app(StockLedgerService::class);

    // Initial state: 0 stock -> OUT
    $evalOut = $levelService->evaluate($product->product_id);
    expect($evalOut['status'])->toBe('OUT');
    expect((float) $evalOut['total'])->toBe(0.0);
    expect((float) $evalOut['shortfall'])->toBe(50.0);

    // Intake 30 (below reorder_level 50) -> LOW
    $ledgerService->recordIntake($warehouse->warehouse_id, $product->product_id, $batch->batch_id, 30);
    $evalLow = $levelService->evaluate($product->product_id);
    expect($evalLow['status'])->toBe('LOW');
    expect((float) $evalLow['total'])->toBe(30.0);
    expect((float) $evalLow['shortfall'])->toBe(20.0);

    // Intake 30 more (total 60, above reorder_level 50) -> OK
    $ledgerService->recordIntake($warehouse->warehouse_id, $product->product_id, $batch->batch_id, 30);
    $evalOk = $levelService->evaluate($product->product_id);
    expect($evalOk['status'])->toBe('OK');
    expect((float) $evalOk['total'])->toBe(60.0);
    expect((float) $evalOk['shortfall'])->toBe(0.0);
});

test('the endpoint returns every location, marks bonded rows not sellable, groups retail and non-retail correctly, and returns 422 without product_id', function () {
    $this->seed();

    $admin = User::where('username', 'admin')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $admin->hasRole('Super Admin')) {
        $admin->roles()->attach($superAdminRole->role_id);
    }

    $branch = Branch::whereIn('branch_type', ['RETAIL', 'MIXED'])->firstOrFail();
    $counter = Counter::firstOrCreate(
        ['counter_code' => 'CNT-POS-AVAIL'],
        [
            'counter_name' => 'Test Counter Avail',
            'branch_id' => $branch->branch_id,
            'terminal_id' => 'POS-T998',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]
    );

    // Ensure open shift
    $shiftService = app(ShiftService::class);
    $shift = $shiftService->getCurrentShift($admin);
    if (! $shift) {
        $shift = $shiftService->open($admin, $counter->counter_id, 50.000);
    }

    $this->actingAs($admin);

    // Without product_id -> 422
    $respWithout = $this->getJson(route('pos.stock-availability'));
    $respWithout->assertStatus(422);
    $respWithout->assertJsonValidationErrors(['product_id']);

    // Non-existent product_id -> 422
    $respInvalid = $this->getJson(route('pos.stock-availability', ['product_id' => 999999]));
    $respInvalid->assertStatus(422);

    $company = Company::first() ?? Company::create(['company_name' => 'RMSC Test', 'currency_code' => 'OMR']);
    $uom = Uom::first() ?? Uom::create(['uom_code' => 'EA', 'uom_name' => 'Each']);
    $category = ProductCategory::first() ?? ProductCategory::create(['category_name' => 'Beer']);

    $product = Product::create([
        'sku_code' => 'TEST-SKU-003',
        'barcode' => '7770003',
        'product_name' => 'Test Corona 330ml',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'reorder_level' => 20.00,
        'is_active' => true,
    ]);

    $retailWh = Warehouse::create([
        'company_id' => $company->company_id,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-AVAIL-RTL',
        'warehouse_name' => 'Retail Shop Avail',
        'warehouse_type' => 'CENTRAL',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $wholesaleWh = Warehouse::create([
        'company_id' => $company->company_id,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-AVAIL-WHL',
        'warehouse_name' => 'Wholesale Depot Avail',
        'warehouse_type' => 'CENTRAL',
        'sales_channel' => 'WHOLESALE',
        'is_active' => true,
    ]);

    $bondedWh = Warehouse::create([
        'company_id' => $company->company_id,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-AVAIL-BND',
        'warehouse_name' => 'Bonded Avail',
        'warehouse_type' => 'DUTY_FREE_BONDED',
        'sales_channel' => 'WHOLESALE',
        'is_active' => true,
    ]);

    $batch1 = StockBatch::create([
        'batch_number' => 'B-AVAIL-01',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addMonths(6)->format('Y-m-d'),
    ]);

    $batch2 = StockBatch::create([
        'batch_number' => 'B-AVAIL-02',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_FREE_BONDED',
        'expiry_date' => now()->addMonths(12)->format('Y-m-d'),
    ]);

    $ledgerService = app(StockLedgerService::class);
    $ledgerService->recordIntake($retailWh->warehouse_id, $product->product_id, $batch1->batch_id, 25);
    $ledgerService->recordIntake($wholesaleWh->warehouse_id, $product->product_id, $batch1->batch_id, 45);
    $ledgerService->recordIntake($bondedWh->warehouse_id, $product->product_id, $batch2->batch_id, 15);

    // Call endpoint with valid product_id
    $resp = $this->getJson(route('pos.stock-availability', ['product_id' => $product->product_id]));
    $resp->assertStatus(200);

    $data = $resp->json();
    expect($data)->toBeArray();

    $locations = collect($data);
    $rtlLoc = $locations->firstWhere('warehouse_id', $retailWh->warehouse_id);
    $whlLoc = $locations->firstWhere('warehouse_id', $wholesaleWh->warehouse_id);
    $bndLoc = $locations->firstWhere('warehouse_id', $bondedWh->warehouse_id);
    $totals = $locations->firstWhere('location_group', 'TOTALS');

    expect($rtlLoc)->not->toBeNull();
    expect($rtlLoc['location_group'])->toBe('RETAIL_SHOP');
    expect($rtlLoc['sellable'])->toBeTrue();
    expect((float) $rtlLoc['available'])->toBe(25.0);

    expect($whlLoc)->not->toBeNull();
    expect($whlLoc['location_group'])->toBe('WAREHOUSE');
    expect($whlLoc['sellable'])->toBeTrue();
    expect((float) $whlLoc['available'])->toBe(45.0);

    expect($bndLoc)->not->toBeNull();
    expect($bndLoc['sellable'])->toBeFalse();
    expect((float) $bndLoc['available'])->toBe(15.0);

    expect($totals)->not->toBeNull();
    expect((float) $totals['on_hand'])->toBe(85.0);
    expect((float) $totals['available'])->toBe(85.0);
    expect((float) $totals['sellable_available'])->toBe(70.0);
});
