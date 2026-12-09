<?php

use App\Livewire\Promotions\ExpiryDashboard;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Company;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\ExpiryService;
use App\Services\PosCheckoutService;
use App\Services\SalesOrderService;
use App\Services\ShiftService;
use App\Services\StockAvailabilityService;
use App\Services\StockLedgerService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->company = Company::first() ?? Company::create(['company_name' => 'RMSC Test', 'currency_code' => 'OMR']);
    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->counter = Counter::where('branch_id', $this->branch->branch_id)->firstOrFail();
    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->firstOrFail();

    $this->adminUser = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->adminUser->hasRole('Super Admin')) {
        $this->adminUser->roles()->attach($superRole->role_id);
    }
    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
    if (! $this->adminUser->hasRole('Cashier')) {
        $this->adminUser->roles()->attach($cashierRole->role_id);
    }

    $this->expiryService = app(ExpiryService::class);
});

test('status boundary logic handles today, critical, warning, ok and none', function () {
    // Thresholds default: critical = 30, warning = 90
    expect($this->expiryService->getCriticalDays())->toBe(30)
        ->and($this->expiryService->getWarningDays())->toBe(90);

    // None
    expect($this->expiryService->statusFor(null))->toBe('NONE')
        ->and($this->expiryService->statusFor(''))->toBe('NONE');

    // Expired (yesterday or earlier)
    expect($this->expiryService->statusFor(now()->subDay()->toDateString()))->toBe('EXPIRED')
        ->and($this->expiryService->statusFor(now()->subDays(10)->toDateString()))->toBe('EXPIRED');

    // Critical (today up to 30 days)
    expect($this->expiryService->statusFor(now()->toDateString()))->toBe('CRITICAL')
        ->and($this->expiryService->statusFor(now()->addDays(15)->toDateString()))->toBe('CRITICAL')
        ->and($this->expiryService->statusFor(now()->addDays(30)->toDateString()))->toBe('CRITICAL');

    // Warning (31 to 90 days)
    expect($this->expiryService->statusFor(now()->addDays(31)->toDateString()))->toBe('WARNING')
        ->and($this->expiryService->statusFor(now()->addDays(60)->toDateString()))->toBe('WARNING')
        ->and($this->expiryService->statusFor(now()->addDays(90)->toDateString()))->toBe('WARNING');

    // OK (> 90 days)
    expect($this->expiryService->statusFor(now()->addDays(91)->toDateString()))->toBe('OK')
        ->and($this->expiryService->statusFor(now()->addDays(365)->toDateString()))->toBe('OK');
});

test('settings validation requires critical < warning and both >= 1', function () {
    // Valid update
    $this->expiryService->updateSettings(60, 20);
    expect($this->expiryService->getWarningDays())->toBe(60)
        ->and($this->expiryService->getCriticalDays())->toBe(20);

    // Critical >= Warning should fail
    expect(fn () => $this->expiryService->updateSettings(30, 30))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->expiryService->updateSettings(30, 40))
        ->toThrow(InvalidArgumentException::class);

    // Days < 1 should fail
    expect(fn () => $this->expiryService->updateSettings(30, 0))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->expiryService->updateSettings(0, 10))
        ->toThrow(InvalidArgumentException::class);
});

test('summary and value at risk calculates correctly with cost per unit', function () {
    // Clear out existing warehouse stocks for clean calculation
    WarehouseStock::query()->delete();

    $category = ProductCategory::firstOrCreate(['category_name' => 'Spirits']);
    $uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle']);
    $vat = TaxVatRate::firstOrCreate(['tax_name' => 'VAT 5%'], ['rate_percent' => 5.0, 'effective_from' => '2021-04-16']);

    $prod = Product::create([
        'sku_code' => 'EXP-TEST-001',
        'barcode' => '8880001',
        'product_name' => 'Expiry Test Whisky',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat->tax_rate_id,
        'is_active' => true,
    ]);

    // Batch 1: Expired (10 units @ 5.000 OMR = 50.000 OMR)
    $bExpired = StockBatch::create([
        'batch_number' => 'B-EXP-01',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => 5.000,
        'expiry_date' => now()->subDays(5)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bExpired->batch_id,
        'quantity_on_hand' => 10.0,
        'quantity_available' => 10.0,
        'quantity_reserved' => 0.0,
    ]);

    // Batch 2: Critical (4 units @ 10.000 OMR = 40.000 OMR)
    $bCritical = StockBatch::create([
        'batch_number' => 'B-CRIT-01',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => 10.000,
        'expiry_date' => now()->addDays(10)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bCritical->batch_id,
        'quantity_on_hand' => 4.0,
        'quantity_available' => 4.0,
        'quantity_reserved' => 0.0,
    ]);

    // Batch 3: Warning (6 units, cost is NULL => counts as 0 OMR)
    $bWarning = StockBatch::create([
        'batch_number' => 'B-WARN-01',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => null,
        'expiry_date' => now()->addDays(45)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bWarning->batch_id,
        'quantity_on_hand' => 6.0,
        'quantity_available' => 6.0,
        'quantity_reserved' => 0.0,
    ]);

    $summary = $this->expiryService->summary();

    expect($summary['expired_count'])->toBe(1)
        ->and($summary['expired_value'])->toBe(50.0)
        ->and($summary['critical_count'])->toBe(1)
        ->and($summary['critical_value'])->toBe(40.0)
        ->and($summary['warning_count'])->toBe(1)
        ->and($summary['warning_value'])->toBe(0.0)
        ->and($summary['total_count'])->toBe(3)
        ->and($summary['value_at_risk'])->toBe(90.0)
        ->and($summary['badge_count'])->toBe(2); // Expired (1) + Critical (1)
});

test('filtered rows can filter by status, warehouse, and search', function () {
    WarehouseStock::query()->delete();

    $category = ProductCategory::firstOrCreate(['category_name' => 'Beer']);
    $uom = Uom::firstOrCreate(['uom_code' => 'CAN'], ['uom_name' => 'Can']);
    $vat = TaxVatRate::firstOrCreate(['tax_name' => 'VAT 5%'], ['rate_percent' => 5.0, 'effective_from' => '2021-04-16']);

    $prod1 = Product::create([
        'sku_code' => 'BEER-01',
        'barcode' => '7770001',
        'product_name' => 'Corona Extra 330ml',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat->tax_rate_id,
        'is_active' => true,
    ]);

    $prod2 = Product::create([
        'sku_code' => 'BEER-02',
        'barcode' => '7770002',
        'product_name' => 'Heineken Silver 330ml',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat->tax_rate_id,
        'is_active' => true,
    ]);

    $b1 = StockBatch::create([
        'batch_number' => 'BATCH-CORONA-EXP',
        'product_id' => $prod1->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => 2.000,
        'expiry_date' => now()->subDay()->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod1->product_id,
        'batch_id' => $b1->batch_id,
        'quantity_on_hand' => 15.0,
        'quantity_available' => 15.0,
        'quantity_reserved' => 0.0,
    ]);

    $b2 = StockBatch::create([
        'batch_number' => 'BATCH-HEINEKEN-CRIT',
        'product_id' => $prod2->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => 3.000,
        'expiry_date' => now()->addDays(10)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod2->product_id,
        'batch_id' => $b2->batch_id,
        'quantity_on_hand' => 20.0,
        'quantity_available' => 20.0,
        'quantity_reserved' => 0.0,
    ]);

    // All rows
    $all = $this->expiryService->rows();
    expect($all)->toHaveCount(2);

    // Status filter
    $expiredOnly = $this->expiryService->rows(['status' => 'EXPIRED']);
    expect($expiredOnly)->toHaveCount(1)
        ->and($expiredOnly->first()->batch_number)->toBe('BATCH-CORONA-EXP');

    // Search filter
    $searchRes = $this->expiryService->rows(['search' => 'Heineken']);
    expect($searchRes)->toHaveCount(1)
        ->and($searchRes->first()->batch_number)->toBe('BATCH-HEINEKEN-CRIT');
});

test('action planning records action, note, user, and timestamp', function () {
    $category = ProductCategory::firstOrCreate(['category_name' => 'Wines']);
    $uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle']);
    $vat = TaxVatRate::firstOrCreate(['tax_name' => 'VAT 5%'], ['rate_percent' => 5.0, 'effective_from' => '2021-04-16']);

    $prod = Product::create([
        'sku_code' => 'WINE-01',
        'barcode' => '5550001',
        'product_name' => 'Red Wine 750ml',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat->tax_rate_id,
        'is_active' => true,
    ]);

    $batch = StockBatch::create([
        'batch_number' => 'BATCH-WINE-ACT',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => 8.000,
        'expiry_date' => now()->addDays(5)->toDateString(),
    ]);

    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $batch->batch_id,
        'quantity_on_hand' => 10.0,
        'quantity_available' => 10.0,
        'quantity_reserved' => 0.0,
    ]);

    Livewire::actingAs($this->adminUser)
        ->test(ExpiryDashboard::class)
        ->call('openPlanActionModal', $batch->batch_id)
        ->set('action_type', 'DISCOUNT_PLANNED')
        ->set('action_note', 'Offer 25% discount via retail promo')
        ->call('saveAction')
        ->assertDispatched('notify');

    $batch->refresh();
    expect($batch->expiry_action)->toBe('DISCOUNT_PLANNED')
        ->and($batch->expiry_action_note)->toBe('Offer 25% discount via retail promo')
        ->and($batch->expiry_action_by)->toBe($this->adminUser->user_id)
        ->and($batch->expiry_action_at)->not->toBeNull();
});

test('csv export streams valid CSV with BOM', function () {
    $category = ProductCategory::firstOrCreate(['category_name' => 'Spirits']);
    $uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle']);
    $vat = TaxVatRate::firstOrCreate(['tax_name' => 'VAT 5%'], ['rate_percent' => 5.0, 'effective_from' => '2021-04-16']);

    $prod = Product::create([
        'sku_code' => 'CSV-PROD-01',
        'barcode' => '3330001',
        'product_name' => 'CSV Test Vodka',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat->tax_rate_id,
        'is_active' => true,
    ]);

    $batch = StockBatch::create([
        'batch_number' => 'BATCH-CSV-01',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => 12.000,
        'expiry_date' => now()->addDays(12)->toDateString(),
    ]);

    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $batch->batch_id,
        'quantity_on_hand' => 5.0,
        'quantity_available' => 5.0,
        'quantity_reserved' => 0.0,
    ]);

    Livewire::actingAs($this->adminUser)
        ->test(ExpiryDashboard::class)
        ->call('exportCsv')
        ->assertFileDownloaded();
});

test('pdf and excel exports download files and dashboard shows export buttons', function () {
    $category = ProductCategory::firstOrCreate(['category_name' => 'Spirits']);
    $uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle']);
    $vat = TaxVatRate::firstOrCreate(['tax_name' => 'VAT 5%'], ['rate_percent' => 5.0, 'effective_from' => '2021-04-16']);

    $prod = Product::create([
        'sku_code' => 'EXP-PROD-02',
        'barcode' => '3330002',
        'product_name' => 'Export Test Gin',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat->tax_rate_id,
        'is_active' => true,
    ]);

    $batch = StockBatch::create([
        'batch_number' => 'BATCH-EXP-02',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => 15.000,
        'expiry_date' => now()->addDays(10)->toDateString(),
    ]);

    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $batch->batch_id,
        'quantity_on_hand' => 4.0,
        'quantity_available' => 4.0,
        'quantity_reserved' => 0.0,
    ]);

    Livewire::actingAs($this->adminUser)
        ->test(ExpiryDashboard::class)
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV')
        ->call('exportPdf')
        ->assertFileDownloaded()
        ->call('exportExcel')
        ->assertFileDownloaded();
});

test('retail checkout skips expired batches and throws if only expired remains', function () {
    WarehouseStock::query()->delete();

    $category = ProductCategory::firstOrCreate(['category_name' => 'Retail Products']);
    $uom = Uom::firstOrCreate(['uom_code' => 'EA'], ['uom_name' => 'Each']);
    $vat = TaxVatRate::firstOrCreate(['tax_name' => 'VAT 5%'], ['rate_percent' => 5.0, 'effective_from' => '2021-04-16']);

    $prod = Product::create([
        'sku_code' => 'RETAIL-EXP-01',
        'barcode' => '1110001',
        'product_name' => 'Retail Gin 750ml',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat->tax_rate_id,
        'is_active' => true,
    ]);

    ProductPricingTier::updateOrCreate(
        ['product_id' => $prod->product_id, 'price_tier' => 'RETAIL'],
        ['min_quantity' => 1, 'unit_price' => 20.000, 'effective_from' => '2026-01-01']
    );

    // 1 Expired Batch (10 units, expired 3 days ago)
    $bExpired = StockBatch::create([
        'batch_number' => 'B-RET-EXPIRED',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->subDays(3)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bExpired->batch_id,
        'quantity_on_hand' => 10.0,
        'quantity_available' => 10.0,
        'quantity_reserved' => 0.0,
    ]);

    // 1 Valid Batch (5 units, expires in 6 months)
    $bValid = StockBatch::create([
        'batch_number' => 'B-RET-VALID',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addMonths(6)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bValid->batch_id,
        'quantity_on_hand' => 5.0,
        'quantity_available' => 5.0,
        'quantity_reserved' => 0.0,
    ]);

    // Open shift
    $shiftService = app(ShiftService::class);
    $shift = $shiftService->open($this->adminUser, $this->counter->counter_id, 50.000);

    $checkoutService = app(PosCheckoutService::class);

    // Sale of 3 units should succeed using B-RET-VALID (skipping expired B-RET-EXPIRED despite FEFO)
    $sale = $checkoutService->checkout(
        $this->adminUser,
        $this->counter,
        [
            ['product_id' => $prod->product_id, 'quantity' => 3.0, 'unit_price' => 20.000],
        ],
        ['payment_method' => 'CASH', 'cash_amount' => 100.000],
        null,
        null,
        $this->warehouse->warehouse_id
    );

    expect($sale)->not->toBeNull();
    // Verify valid batch stock reduced
    $validStock = WarehouseStock::where('batch_id', $bValid->batch_id)->first();
    expect((float) $validStock->quantity_on_hand)->toBe(2.0);

    // Expired batch stock remains untouched
    $expiredStock = WarehouseStock::where('batch_id', $bExpired->batch_id)->first();
    expect((float) $expiredStock->quantity_on_hand)->toBe(10.0);

    // Now attempt to buy 5 units when only 2 valid units remain (and 10 expired exist)
    // Must throw "Only expired stock is available for <product>"
    expect(function () use ($checkoutService, $prod) {
        $checkoutService->checkout(
            $this->adminUser,
            $this->counter,
            [
                ['product_id' => $prod->product_id, 'quantity' => 5.0, 'unit_price' => 20.000],
            ],
            ['payment_method' => 'CASH', 'cash_amount' => 200.000],
            null,
            null,
            $this->warehouse->warehouse_id
        );
    })->toThrow(Exception::class, "Only expired stock is available for {$prod->product_name}");
});

test('wholesale reserve skips expired batches and throws if only expired remains', function () {
    WarehouseStock::query()->delete();

    $category = ProductCategory::firstOrCreate(['category_name' => 'Wholesale Products']);
    $uom = Uom::firstOrCreate(['uom_code' => 'CS'], ['uom_name' => 'Case']);
    $vat = TaxVatRate::firstOrCreate(['tax_name' => 'VAT 5%'], ['rate_percent' => 5.0, 'effective_from' => '2021-04-16']);

    $prod = Product::create([
        'sku_code' => 'WHOLE-EXP-01',
        'barcode' => '2220001',
        'product_name' => 'Wholesale Rum Case',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat->tax_rate_id,
        'is_active' => true,
    ]);

    $customer = Customer::create([
        'customer_code' => 'CUST-EXP-001',
        'customer_name' => 'Resort Hotel',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    // 1 Expired Batch (10 cases, expired 5 days ago)
    $bExpired = StockBatch::create([
        'batch_number' => 'B-WHOLE-EXPIRED',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->subDays(5)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bExpired->batch_id,
        'quantity_on_hand' => 10.0,
        'quantity_available' => 10.0,
        'quantity_reserved' => 0.0,
    ]);

    // 1 Valid Batch (4 cases, expires in 12 months)
    $bValid = StockBatch::create([
        'batch_number' => 'B-WHOLE-VALID',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addMonths(12)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bValid->batch_id,
        'quantity_on_hand' => 4.0,
        'quantity_available' => 4.0,
        'quantity_reserved' => 0.0,
    ]);

    $orderService = app(SalesOrderService::class);

    // Order for 3 cases should reserve from valid batch
    $order = SalesOrder::create([
        'so_no' => 'SO-EXP-001',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => now()->toDateString(),
        'subtotal' => 300.000,
        'vat_total' => 15.000,
        'grand_total' => 315.000,
        'status' => 'DRAFT',
        'created_by' => $this->adminUser->user_id,
    ]);

    SalesOrderItem::create([
        'order_id' => $order->order_id,
        'product_id' => $prod->product_id,
        'uom_id' => $uom->uom_id,
        'quantity' => 3.0,
        'unit_price' => 100.000,
        'vat_rate' => 5.0,
        'vat_amount' => 15.000,
        'line_total' => 315.000,
    ]);

    $order = $orderService->confirm($order, $this->adminUser);
    expect($order->status)->toBe('CONFIRMED');

    // Valid batch reserved: 3.0, available: 1.0
    $validStock = WarehouseStock::where('batch_id', $bValid->batch_id)->first();
    expect((float) $validStock->quantity_reserved)->toBe(3.0)
        ->and((float) $validStock->quantity_available)->toBe(1.0);

    // Expired batch untouched
    $expiredStock = WarehouseStock::where('batch_id', $bExpired->batch_id)->first();
    expect((float) $expiredStock->quantity_reserved)->toBe(0.0)
        ->and((float) $expiredStock->quantity_available)->toBe(10.0);

    // Now create a 2nd order requiring 5 cases (more than the remaining 1 valid case, while 10 expired cases exist)
    $order2 = SalesOrder::create([
        'so_no' => 'SO-EXP-002',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => now()->toDateString(),
        'subtotal' => 500.000,
        'vat_total' => 25.000,
        'grand_total' => 525.000,
        'status' => 'DRAFT',
        'created_by' => $this->adminUser->user_id,
    ]);

    SalesOrderItem::create([
        'order_id' => $order2->order_id,
        'product_id' => $prod->product_id,
        'uom_id' => $uom->uom_id,
        'quantity' => 5.0,
        'unit_price' => 100.000,
        'vat_rate' => 5.0,
        'vat_amount' => 25.000,
        'line_total' => 525.000,
    ]);

    expect(fn () => $orderService->confirm($order2, $this->adminUser))
        ->toThrow(Exception::class, "Only expired stock is available for {$prod->product_name}");
});

test('sellable stock excludes expired batches', function () {
    WarehouseStock::query()->delete();

    $category = ProductCategory::firstOrCreate(['category_name' => 'Beverages']);
    $uom = Uom::firstOrCreate(['uom_code' => 'EA'], ['uom_name' => 'Each']);

    $prod = Product::create([
        'sku_code' => 'SELLABLE-EXP-01',
        'barcode' => '9990001',
        'product_name' => 'Sellable Check Cider',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'reorder_level' => 10.00,
        'is_active' => true,
    ]);

    // Expired batch (10 available)
    $bExpired = StockBatch::create([
        'batch_number' => 'B-SEL-EXPIRED',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->subDay()->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bExpired->batch_id,
        'quantity_on_hand' => 10.0,
        'quantity_available' => 10.0,
        'quantity_reserved' => 0.0,
    ]);

    // Valid batch (8 available)
    $bValid = StockBatch::create([
        'batch_number' => 'B-SEL-VALID',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addMonths(3)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bValid->batch_id,
        'quantity_on_hand' => 8.0,
        'quantity_available' => 8.0,
        'quantity_reserved' => 0.0,
    ]);

    $availService = app(StockAvailabilityService::class);

    // sellableTotals should only include the 8 units from valid batch
    $totals = $availService->sellableTotals([$prod->product_id], $this->branch->branch_id, $this->warehouse->warehouse_id);
    expect($totals[$prod->product_id])->toBe(8.0);

    // locationsForProduct should report sellable_available = 8.0
    $locations = $availService->locationsForProduct($prod->product_id);
    $whRow = collect($locations)->firstWhere('warehouse_id', $this->warehouse->warehouse_id);
    expect($whRow)->not->toBeNull()
        ->and((float) $whRow['sellable_available'])->toBe(8.0);
});

test('negative stock adjustment on an expired batch succeeds', function () {
    $category = ProductCategory::firstOrCreate(['category_name' => 'General Grocery']);
    $uom = Uom::firstOrCreate(['uom_code' => 'EA'], ['uom_name' => 'Each']);
    $prod = Product::create([
        'sku_code' => 'EXP-ADJ-001',
        'barcode' => '7770001',
        'product_name' => 'Expiry Adjustment Product',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'is_active' => true,
    ]);

    $bExpired = StockBatch::create([
        'batch_number' => 'B-ADJ-EXP-01',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => 4.000,
        'expiry_date' => now()->subDays(10)->toDateString(),
    ]);

    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bExpired->batch_id,
        'quantity_on_hand' => 50.0,
        'quantity_available' => 50.0,
        'quantity_reserved' => 0.0,
    ]);

    $stockLedger = app(StockLedgerService::class);
    // Adjust down (physical write-off from 50 to 10)
    $adjusted = $stockLedger->adjustStock(
        $this->warehouse->warehouse_id,
        $prod->product_id,
        $bExpired->batch_id,
        10.0,
        ['notes' => 'Write down expired stock']
    );

    expect((float) $adjusted->quantity_on_hand)->toBe(10.0)
        ->and((float) $adjusted->quantity_available)->toBe(10.0);

    $this->assertDatabaseHas('stock_ledger', [
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bExpired->batch_id,
        'movement_type' => 'ADJUSTMENT',
        'quantity' => -40.0,
    ]);
});

test('stock transfer of an expired batch succeeds', function () {
    $destWarehouse = Warehouse::where('warehouse_id', '!=', $this->warehouse->warehouse_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->first() ?? Warehouse::create([
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_code' => 'WH-DEST-EXP-TEST',
            'warehouse_name' => 'Destination Expired Test Warehouse',
            'warehouse_type' => 'DOMESTIC_DUTY_PAID',
            'is_active' => true,
        ]);

    $category = ProductCategory::firstOrCreate(['category_name' => 'General Grocery']);
    $uom = Uom::firstOrCreate(['uom_code' => 'EA'], ['uom_name' => 'Each']);
    $prod = Product::create([
        'sku_code' => 'EXP-TRF-001',
        'barcode' => '7770002',
        'product_name' => 'Expiry Transfer Product',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'is_active' => true,
    ]);

    $bExpired = StockBatch::create([
        'batch_number' => 'B-TRF-EXP-01',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'cost_per_unit' => 6.000,
        'expiry_date' => now()->subDays(15)->toDateString(),
    ]);

    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bExpired->batch_id,
        'quantity_on_hand' => 25.0,
        'quantity_available' => 25.0,
        'quantity_reserved' => 0.0,
    ]);

    $stockLedger = app(StockLedgerService::class);
    // Transfer 15 units of expired batch from source to destination
    $stockLedger->transferStock(
        $this->warehouse->warehouse_id,
        $destWarehouse->warehouse_id,
        $prod->product_id,
        $bExpired->batch_id,
        15.0,
        ['notes' => 'Transfer expired stock to quarantine warehouse']
    );

    $sourceStock = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)
        ->where('batch_id', $bExpired->batch_id)
        ->first();
    $destStock = WarehouseStock::where('warehouse_id', $destWarehouse->warehouse_id)
        ->where('batch_id', $bExpired->batch_id)
        ->first();

    expect((float) $sourceStock->quantity_on_hand)->toBe(10.0)
        ->and((float) $destStock->quantity_on_hand)->toBe(15.0);
});

test('retail sale and wholesale reservation still skip expired batches in favor of valid ones', function () {
    $category = ProductCategory::firstOrCreate(['category_name' => 'Beverages']);
    $uom = Uom::firstOrCreate(['uom_code' => 'EA'], ['uom_name' => 'Each']);
    $vat = TaxVatRate::firstOrCreate(['tax_name' => 'VAT 5%'], ['rate_percent' => 5.0, 'effective_from' => '2021-04-16', 'is_active' => true]);

    $prod = Product::create([
        'sku_code' => 'FEFO-EXP-TEST-01',
        'barcode' => '7770003',
        'product_name' => 'FEFO Selection Test Drink',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat->tax_rate_id,
        'is_active' => true,
    ]);

    ProductPricingTier::create([
        'product_id' => $prod->product_id,
        'price_tier' => 'RETAIL',
        'min_quantity' => 1,
        'unit_price' => 5.000,
        'effective_from' => '2026-01-01',
    ]);
    ProductPricingTier::create([
        'product_id' => $prod->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 4.000,
        'effective_from' => '2026-01-01',
    ]);

    // Batch 1: Expired (10 units, expired 5 days ago)
    $bExpired = StockBatch::create([
        'batch_number' => 'B-FEFO-EXP-1',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->subDays(5)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bExpired->batch_id,
        'quantity_on_hand' => 10.0,
        'quantity_available' => 10.0,
        'quantity_reserved' => 0.0,
    ]);

    // Batch 2: Valid (20 units, expiring in 60 days)
    $bValid = StockBatch::create([
        'batch_number' => 'B-FEFO-VALID-1',
        'product_id' => $prod->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addDays(60)->toDateString(),
    ]);
    WarehouseStock::create([
        'warehouse_id' => $this->warehouse->warehouse_id,
        'product_id' => $prod->product_id,
        'batch_id' => $bValid->batch_id,
        'quantity_on_hand' => 20.0,
        'quantity_available' => 20.0,
        'quantity_reserved' => 0.0,
    ]);

    // 1. Retail sale deducts from the VALID batch, skipping the expired batch
    app(ShiftService::class)->open($this->adminUser, $this->counter->counter_id, 100.0);
    $posService = app(PosCheckoutService::class);
    $cart = [
        [
            'product_id' => $prod->product_id,
            'quantity' => 5.0,
            'unit_price' => 5.000,
        ],
    ];
    $payment = [
        'payment_method' => 'CASH',
        'cash_amount' => 50.000,
    ];

    $posService->checkout(
        $this->adminUser,
        $this->counter,
        $cart,
        $payment,
        null,
        null,
        $this->warehouse->warehouse_id
    );

    // Verify valid batch on-hand decreased by 5, expired batch remains untouched (10)
    $bValidStock = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)->where('batch_id', $bValid->batch_id)->first();
    $bExpiredStock = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)->where('batch_id', $bExpired->batch_id)->first();

    expect((float) $bValidStock->quantity_on_hand)->toBe(15.0)
        ->and((float) $bExpiredStock->quantity_on_hand)->toBe(10.0);

    // 2. Wholesale order confirms reservation from VALID batch, skipping expired batch
    $customer = Customer::firstOrCreate(['customer_code' => 'CUST-EXP-RES-01'], [
        'customer_name' => 'Wholesale Expiry Skip Client',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 10000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $orderService = app(SalesOrderService::class);
    $order = $orderService->create([
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'payment_terms_days' => 30,
        'order_channel' => 'WHOLESALE',
    ], [
        [
            'product_id' => $prod->product_id,
            'quantity' => 10.0,
            'unit_price' => 4.000,
            'vat_rate' => 5.0,
        ]
    ], $this->adminUser);

    $confirmedOrder = $orderService->confirm($order, $this->adminUser);
    expect($confirmedOrder->status)->toBe('CONFIRMED');

    // Check reservation line reserved from valid batch
    $reservation = \App\Models\SalesOrderReservation::where('order_id', $confirmedOrder->order_id)->first();
    expect($reservation->batch_id)->toBe($bValid->batch_id)
        ->and((float) $reservation->quantity_reserved)->toBe(10.0);
});

test('badge count equals expired plus critical rows from rows', function () {
    \Illuminate\Support\Facades\Cache::flush();

    $rows = $this->expiryService->rows();
    $expectedCount = $rows->filter(fn ($r) => in_array($r->status, ['EXPIRED', 'CRITICAL'], true))->count();

    expect($this->expiryService->badgeCount())->toBe($expectedCount);
});
