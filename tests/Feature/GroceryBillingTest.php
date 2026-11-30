<?php

use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\PromotionItem;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\PosCheckoutService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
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

    // Branch setup: Mixed branch capable of both Retail and Grocery
    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->branch->update(['branch_type' => 'MIXED']);

    // Tax VAT rates: 0% and 5%
    $this->vatZero = TaxVatRate::firstOrCreate(
        ['rate_percent' => 0.00],
        ['rate_name' => 'Zero Rated VAT', 'is_active' => true]
    );

    $this->vatStandard = TaxVatRate::firstOrCreate(
        ['rate_percent' => 5.00],
        ['rate_name' => 'Standard VAT 5%', 'is_active' => true]
    );

    $this->uomPiece = Uom::firstOrCreate(
        ['uom_code' => 'PCS'],
        ['uom_name' => 'Pieces', 'is_active' => true]
    );

    // Categories: Grocery allowed vs not allowed
    $this->groceryCat = ProductCategory::create([
        'category_code' => 'CAT-GROC-TEST',
        'category_name' => 'Grocery Essentials',
        'is_active' => true,
        'grocery_allowed' => true,
        'ecommerce_allowed' => true,
    ]);

    $this->nonGroceryCat = ProductCategory::create([
        'category_code' => 'CAT-NON-GROC',
        'category_name' => 'Hardware & Tools',
        'is_active' => true,
        'grocery_allowed' => false,
        'ecommerce_allowed' => false,
    ]);

    // Warehouses: Grocery & Retail
    $this->groceryWarehouse = Warehouse::create([
        'company_id' => $this->branch->company_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_code' => 'WH-MCT-GROC',
        'warehouse_name' => 'Muscat Grocery Warehouse',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    $this->retailWarehouse = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-MCT-RET'],
        [
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_name' => 'Muscat Retail Warehouse',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]
    );

    // Counters: Grocery & Retail
    $this->groceryCounter = Counter::create([
        'branch_id' => $this->branch->branch_id,
        'counter_code' => 'CNT-GROC-01',
        'counter_name' => 'Grocery Checkout Counter 1',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    $this->retailCounter = Counter::firstOrCreate(
        ['counter_code' => 'CNT-MCT-01'],
        [
            'branch_id' => $this->branch->branch_id,
            'counter_name' => 'Muscat Retail Counter 1',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]
    );

    // Products
    $this->zeroRatedProduct = Product::create([
        'sku_code' => 'GROC-BREAD-01',
        'product_name' => 'Fresh Bread Whole Wheat',
        'category_id' => $this->groceryCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatZero->tax_rate_id,
        'cost_price' => 0.800,
        'selling_price' => 1.500,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    $this->fivePercentProduct = Product::create([
        'sku_code' => 'GROC-JUICE-01',
        'product_name' => 'Orange Juice 1L',
        'category_id' => $this->groceryCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
        'cost_price' => 1.200,
        'selling_price' => 2.000,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    $this->nonGroceryProduct = Product::create([
        'sku_code' => 'HW-HAMMER-01',
        'product_name' => 'Steel Claw Hammer',
        'category_id' => $this->nonGroceryCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
        'cost_price' => 3.000,
        'selling_price' => 5.000,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    // Seed stock into grocery warehouse
    $ledger = app(StockLedgerService::class);
    $batchBread = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-BREAD-01',
    ], [
        'product_id' => $this->zeroRatedProduct->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addMonths(6),
    ]);
    $ledger->recordIntake($this->groceryWarehouse->warehouse_id, $this->zeroRatedProduct->product_id, $batchBread->batch_id, 100);

    $batchJuice = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-JUICE-01',
    ], [
        'product_id' => $this->fivePercentProduct->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addMonths(6),
    ]);
    $ledger->recordIntake($this->groceryWarehouse->warehouse_id, $this->fivePercentProduct->product_id, $batchJuice->batch_id, 100);

    // Also seed some stock in retail warehouse to verify isolation
    $ledger->recordIntake($this->retailWarehouse->warehouse_id, $this->fivePercentProduct->product_id, $batchJuice->batch_id, 50);
});

test('grocery checkout with zero-rated and 5% items calculates VAT and totals correctly', function () {
    $shiftService = app(ShiftService::class);
    $shift = $shiftService->open($this->admin, $this->groceryCounter->counter_id, 20.000);

    $checkoutService = app(PosCheckoutService::class);
    $sale = $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [
            ['product_id' => $this->zeroRatedProduct->product_id, 'quantity' => 2, 'unit_price' => 1.500],
            ['product_id' => $this->fivePercentProduct->product_id, 'quantity' => 1, 'unit_price' => 2.000],
        ],
        ['method' => 'CASH', 'cash_amount' => 10.000],
        null,
        null,
        null,
        null,
        'Oman Trading LLC',
        'OM12345678'
    );

    expect($sale)->toBeInstanceOf(RetailSale::class);
    expect($sale->sale_channel)->toBe('GROCERY');
    expect($sale->buyer_name)->toBe('Oman Trading LLC');
    expect($sale->buyer_vat_no)->toBe('OM12345678');
    expect((float) $sale->subtotal)->toBe(5.000);
    // VAT: 2 * 1.500 * 0% + 1 * 2.000 * 5% = 0.100
    expect((float) $sale->vat_total)->toBe(0.100);
    expect((float) $sale->grand_total)->toBe(5.100);
    expect($sale->status)->toBe('COMPLETED');

    // Check item records
    expect($sale->items)->toHaveCount(2);
    $breadItem = $sale->items->firstWhere('product_id', $this->zeroRatedProduct->product_id);
    expect((float) $breadItem->vat_rate)->toBe(0.00);
    expect((float) $breadItem->vat_amount)->toBe(0.000);

    $juiceItem = $sale->items->firstWhere('product_id', $this->fivePercentProduct->product_id);
    expect((float) $juiceItem->vat_rate)->toBe(5.00);
    expect((float) $juiceItem->vat_amount)->toBe(0.100);
});

test('rejection of liquor or permit-required product on a grocery counter', function () {
    $shiftService = app(ShiftService::class);
    $shiftService->open($this->admin, $this->groceryCounter->counter_id, 10.000);

    // Find or create liquor product
    $whisky = Product::where('requires_permit', true)->first();
    if (! $whisky) {
        $liquorCat = ProductCategory::create([
            'category_code' => 'CAT-LIQ-TEST',
            'category_name' => 'Spirits & Liquor',
            'is_active' => true,
            'grocery_allowed' => false,
        ]);
        $whisky = Product::create([
            'sku_code' => 'LIQ-WHISKY-01',
            'product_name' => 'Scotch Whisky 750ml',
            'category_id' => $liquorCat->category_id,
            'base_uom_id' => $this->uomPiece->uom_id,
            'tax_rate_id' => $this->vatStandard->tax_rate_id,
            'requires_permit' => true,
            'selling_price' => 25.000,
            'cost_price' => 15.000,
            'is_active' => true,
        ]);
    }

    $checkoutService = app(PosCheckoutService::class);

    expect(fn () => $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [['product_id' => $whisky->product_id, 'quantity' => 1, 'unit_price' => 25.000]],
        ['method' => 'CASH', 'cash_amount' => 50.000]
    ))->toThrow(Exception::class, "cannot be sold on the grocery channel");
});

test('rejection of product whose category has grocery_allowed = false', function () {
    $shiftService = app(ShiftService::class);
    $shiftService->open($this->admin, $this->groceryCounter->counter_id, 10.000);

    $checkoutService = app(PosCheckoutService::class);

    expect(fn () => $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [['product_id' => $this->nonGroceryProduct->product_id, 'quantity' => 1, 'unit_price' => 5.000]],
        ['method' => 'CASH', 'cash_amount' => 10.000]
    ))->toThrow(Exception::class, "cannot be sold on the grocery channel");
});

test('stock deduction comes from grocery warehouse and not retail warehouse', function () {
    $shiftService = app(ShiftService::class);
    $shiftService->open($this->admin, $this->groceryCounter->counter_id, 10.000);

    $initialGrocStock = WarehouseStock::where('warehouse_id', $this->groceryWarehouse->warehouse_id)
        ->where('product_id', $this->fivePercentProduct->product_id)
        ->value('quantity_on_hand');

    $initialRetStock = WarehouseStock::where('warehouse_id', $this->retailWarehouse->warehouse_id)
        ->where('product_id', $this->fivePercentProduct->product_id)
        ->value('quantity_on_hand');

    expect((float) $initialGrocStock)->toBe(100.0);
    expect((float) $initialRetStock)->toBe(50.0);

    $checkoutService = app(PosCheckoutService::class);
    $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [['product_id' => $this->fivePercentProduct->product_id, 'quantity' => 5, 'unit_price' => 2.000]],
        ['method' => 'CASH', 'cash_amount' => 20.000]
    );

    $finalGrocStock = WarehouseStock::where('warehouse_id', $this->groceryWarehouse->warehouse_id)
        ->where('product_id', $this->fivePercentProduct->product_id)
        ->value('quantity_on_hand');

    $finalRetStock = WarehouseStock::where('warehouse_id', $this->retailWarehouse->warehouse_id)
        ->where('product_id', $this->fivePercentProduct->product_id)
        ->value('quantity_on_hand');

    // Deducted 5 from grocery warehouse
    expect((float) $finalGrocStock)->toBe(95.0);
    // Retail warehouse untouched
    expect((float) $finalRetStock)->toBe(50.0);
});

test('storage of sale_channel, buyer_name, and buyer_vat_no', function () {
    $shiftService = app(ShiftService::class);
    $shiftService->open($this->admin, $this->groceryCounter->counter_id, 10.000);

    $checkoutService = app(PosCheckoutService::class);
    $sale = $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [['product_id' => $this->zeroRatedProduct->product_id, 'quantity' => 1, 'unit_price' => 1.500]],
        ['method' => 'CASH', 'cash_amount' => 5.000],
        null,
        null,
        null,
        null,
        'Al Maha Hypermarket',
        'OM99887766'
    );

    $sale->refresh();
    expect($sale->sale_channel)->toBe('GROCERY');
    expect($sale->buyer_name)->toBe('Al Maha Hypermarket');
    expect($sale->buyer_vat_no)->toBe('OM99887766');
});

test('promotion engine applies discount on grocery sale', function () {
    $shiftService = app(ShiftService::class);
    $shiftService->open($this->admin, $this->groceryCounter->counter_id, 10.000);

    // 10% discount promo on juice
    $promo = Promotion::create([
        'promo_code' => 'GROC-JUICE-10',
        'promo_name' => '10% Off Orange Juice',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10.000,
        'min_quantity' => 2,
        'starts_on' => now()->subDay()->toDateString(),
        'priority' => 10,
        'is_active' => true,
    ]);

    PromotionItem::create([
        'promotion_id' => $promo->promotion_id,
        'role' => 'TARGET',
        'product_id' => $this->fivePercentProduct->product_id,
        'quantity' => 1,
    ]);

    $checkoutService = app(PosCheckoutService::class);
    $sale = $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [['product_id' => $this->fivePercentProduct->product_id, 'quantity' => 2, 'unit_price' => 2.000]],
        ['method' => 'CASH', 'cash_amount' => 10.000]
    );

    // 2 * 2.000 = 4.000 subtotal. Discount 10% = 0.400.
    // Net = 3.600. VAT 5% on 3.600 = 0.180.
    // Grand total = 3.780.
    expect((float) $sale->subtotal)->toBe(4.000);
    expect((float) $sale->discount_total)->toBe(0.400);
    expect((float) $sale->vat_total)->toBe(0.180);
    expect((float) $sale->grand_total)->toBe(3.780);
});

test('sale void reverses stock back to the grocery warehouse', function () {
    $shiftService = app(ShiftService::class);
    $shift = $shiftService->open($this->admin, $this->groceryCounter->counter_id, 10.000);

    $checkoutService = app(PosCheckoutService::class);
    $sale = $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [['product_id' => $this->fivePercentProduct->product_id, 'quantity' => 10, 'unit_price' => 2.000]],
        ['method' => 'CASH', 'cash_amount' => 50.000]
    );

    $stockAfterSale = WarehouseStock::where('warehouse_id', $this->groceryWarehouse->warehouse_id)
        ->where('product_id', $this->fivePercentProduct->product_id)
        ->value('quantity_on_hand');
    expect((float) $stockAfterSale)->toBe(90.0);

    // Void the sale
    $checkoutService->void($sale, 'Customer change of mind', $this->admin);

    $sale->refresh();
    expect($sale->status)->toBe('VOIDED');

    $stockAfterVoid = WarehouseStock::where('warehouse_id', $this->groceryWarehouse->warehouse_id)
        ->where('product_id', $this->fivePercentProduct->product_id)
        ->value('quantity_on_hand');
    expect((float) $stockAfterVoid)->toBe(100.0);
});

test('terminal endpoint shows Grocery Billing Terminal and hides permit UI for a grocery counter', function () {
    $shiftService = app(ShiftService::class);
    $shiftService->open($this->admin, $this->groceryCounter->counter_id, 10.000);

    $response = $this->actingAs($this->admin)->get(route('grocery.terminal'));

    $response->assertStatus(200);
    $response->assertSee('Grocery Billing Terminal');
    $response->assertSee('Grocery');
    // The permit modal was wrapped with @if(!($isGrocery ?? false))
    $response->assertDontSee('Oman Government Permit Verification');
});

test('retail terminal continues to function with permit verification as before', function () {
    $shiftService = app(ShiftService::class);
    $shiftService->open($this->admin, $this->retailCounter->counter_id, 10.000);

    $response = $this->actingAs($this->admin)->get(route('pos.terminal'));

    $response->assertStatus(200);
    $response->assertSee('Retail POS Billing Terminal');
    $response->assertSee('Oman Government Permit Verification');
});

test('A4 tax invoice route returns 200 with amount in words and enforces branch isolation', function () {
    $shiftService = app(ShiftService::class);
    $shiftService->open($this->admin, $this->groceryCounter->counter_id, 10.000);

    $checkoutService = app(PosCheckoutService::class);
    $sale = $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [['product_id' => $this->fivePercentProduct->product_id, 'quantity' => 2, 'unit_price' => 2.000]],
        ['method' => 'CASH', 'cash_amount' => 10.000],
        null,
        null,
        null,
        null,
        'Oman Logistics Corp',
        'OM11223344'
    );

    // 1. Authorized user in same branch
    $response = $this->actingAs($this->admin)->get(route('pos.sales.invoice', $sale->id));
    $response->assertStatus(200);
    $response->assertSee('TAX INVOICE');
    $response->assertSee($sale->receipt_no);
    $response->assertSee('Oman Logistics Corp');
    $response->assertSee('OM11223344');
    $response->assertSee('Baisa Only');

    // 2. Branch isolation check
    $otherBranch = Branch::firstOrCreate(
        ['branch_code' => 'BR-SLL'],
        [
            'company_id' => $this->branch->company_id,
            'branch_name' => 'Salalah Branch',
            'branch_type' => 'RETAIL',
            'is_active' => true,
        ]
    );

    $otherCashier = User::factory()->create([
        'default_branch_id' => $otherBranch->branch_id,
    ]);
    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
    $otherCashier->roles()->attach($cashierRole->role_id);

    $isolatedResponse = $this->actingAs($otherCashier)->get(route('pos.sales.invoice', $sale->id));
    expect(in_array($isolatedResponse->status(), [403, 404]))->toBeTrue();
});

test('ShiftService buildReport returns sales_channel_breakdown', function () {
    $shiftService = app(ShiftService::class);
    $shift = $shiftService->open($this->admin, $this->groceryCounter->counter_id, 25.000);

    $checkoutService = app(PosCheckoutService::class);
    $sale = $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [['product_id' => $this->fivePercentProduct->product_id, 'quantity' => 3, 'unit_price' => 2.000]],
        ['method' => 'CASH', 'cash_amount' => 10.000]
    );

    $report = $shiftService->buildReport($shift);

    expect($report)->toHaveKey('sales_channel_breakdown');
    $breakdown = $report['sales_channel_breakdown'];
    expect($breakdown)->toHaveKey('GROCERY');
    expect($breakdown['GROCERY']['count'])->toBe(1);
    expect((float) $breakdown['GROCERY']['gross_total'])->toBe((float) $sale->grand_total);
});

test('grocery stock availability endpoint returns 200 for grocery product and rejects non-grocery product', function () {
    $this->actingAs($this->admin);

    // 1. Grocery product check succeeds
    $response = $this->getJson(route('grocery.stock-availability', ['product_id' => $this->zeroRatedProduct->product_id]));
    $response->assertStatus(200);
    $data = $response->json();
    expect($data)->toBeArray();
    expect(count($data))->toBeGreaterThan(0);

    // Check that grocery warehouse is grouped under RETAIL_SHOP (grocery shop)
    $groceryWhRow = collect($data)->firstWhere('warehouse_id', $this->groceryWarehouse->warehouse_id);
    expect($groceryWhRow)->not->toBeNull();
    expect($groceryWhRow['location_group'])->toBe('RETAIL_SHOP');

    // 2. Non-grocery product check fails with 422
    $failResponse = $this->getJson(route('grocery.stock-availability', ['product_id' => $this->nonGroceryProduct->product_id]));
    $failResponse->assertStatus(422);
    expect($failResponse->json('error'))->toContain('Product is not permitted in the grocery channel');
});

test('grocery searchProducts returns products for auto search when query is empty or category is ALL', function () {
    $this->actingAs($this->admin);

    // Search with empty query and category ALL (browsing / auto-search)
    $responseAll = $this->getJson(route('grocery.products.search', ['category' => 'ALL']));
    $responseAll->assertStatus(200);
    $results = $responseAll->json();
    expect(count($results))->toBeGreaterThanOrEqual(2);

    // Search with query auto-filters matching products
    $responseQuery = $this->getJson(route('grocery.products.search', ['q' => substr($this->zeroRatedProduct->product_name, 0, 4)]));
    $responseQuery->assertStatus(200);
    $queryResults = $responseQuery->json();
    expect(collect($queryResults)->pluck('id'))->toContain($this->zeroRatedProduct->product_id);
});
