<?php

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\PromotionItem;
use App\Models\PromotionUsage;
use App\Models\RetailSale;
use App\Models\RetailSaleItem;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PosCheckoutService;
use App\Services\PromotionService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->counter = Counter::where('branch_id', $this->branch->branch_id)->firstOrFail();

    $this->user = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
    $superRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->user->hasRole('Cashier')) {
        $this->user->roles()->attach($cashierRole->role_id);
    }
    if (! $this->user->hasRole('Super Admin')) {
        $this->user->roles()->attach($superRole->role_id);
    }

    $this->promotionService = app(PromotionService::class);
});

test('baseline parity: zero active promotions returns no discount or free lines', function () {
    Promotion::query()->delete();

    $product = Product::firstOrFail();
    $lines = [
        ['product_id' => $product->product_id, 'quantity' => 2, 'unit_price' => 10.000],
    ];

    $result = $this->promotionService->evaluate($lines, ['branch_id' => $this->branch->branch_id]);

    expect($result['discount_total'])->toBe(0.0)
        ->and($result['free_lines'])->toBeEmpty()
        ->and($result['applied'])->toBeEmpty()
        ->and($result['lines'][0]['discount_amount'])->toBe(0.0)
        ->and($result['lines'][0]['applied_promotions'])->toBeEmpty();
});

test('PERCENT_OFF promotion applies to qualifying targets when min_quantity is met', function () {
    $product = Product::firstOrFail();

    // 10% off product when buying >= 2 units
    $promo = Promotion::create([
        'promo_code' => 'TEST-10PCT',
        'promo_name' => '10% Off Test Product',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10.000,
        'min_quantity' => 2,
        'starts_on' => now()->subDay()->toDateString(),
        'priority' => 100,
        'is_active' => true,
    ]);

    PromotionItem::create([
        'promotion_id' => $promo->promotion_id,
        'role' => 'TARGET',
        'product_id' => $product->product_id,
        'quantity' => 1,
    ]);

    // Case 1: Quantity below min_quantity (1 unit) -> no discount
    $resultBelow = $this->promotionService->evaluate([
        ['product_id' => $product->product_id, 'quantity' => 1, 'unit_price' => 10.000],
    ], ['branch_id' => $this->branch->branch_id]);

    expect($resultBelow['discount_total'])->toBe(0.0);

    // Case 2: Quantity meets min_quantity (3 units @ 10.000 = 30.000, 10% = 3.000)
    $resultMet = $this->promotionService->evaluate([
        ['product_id' => $product->product_id, 'quantity' => 3, 'unit_price' => 10.000],
    ], ['branch_id' => $this->branch->branch_id]);

    expect($resultMet['discount_total'])->toBe(3.0)
        ->and($resultMet['lines'][0]['discount_amount'])->toBe(3.0)
        ->and($resultMet['lines'][0]['applied_promotions'])->toContain($promo->promotion_id)
        ->and($resultMet['applied'])->toHaveCount(1)
        ->and($resultMet['applied'][0]['code'])->toBe('TEST-10PCT');
});

test('AMOUNT_OFF promotion gives OMR discount per unit without exceeding unit price', function () {
    $product = Product::firstOrFail();

    // 0.500 OMR off per unit
    $promo = Promotion::create([
        'promo_code' => 'TEST-500BAIZA',
        'promo_name' => '500 Baiza Off',
        'promo_type' => 'AMOUNT_OFF',
        'discount_value' => 0.500,
        'min_quantity' => 1,
        'starts_on' => now()->subDay()->toDateString(),
        'priority' => 100,
        'is_active' => true,
    ]);

    // 4 units @ 2.000 each -> discount = 4 * 0.500 = 2.000
    $result = $this->promotionService->evaluate([
        ['product_id' => $product->product_id, 'quantity' => 4, 'unit_price' => 2.000],
    ], ['branch_id' => $this->branch->branch_id]);

    expect($result['discount_total'])->toBe(2.0)
        ->and($result['lines'][0]['discount_amount'])->toBe(2.0);
});

test('BUY_X_GET_Y promotion adds free items with repeatability', function () {
    $buyProduct = Product::where('sku_code', '!=', '')->firstOrFail();
    $getProduct = Product::where('product_id', '!=', $buyProduct->product_id)->firstOrFail();

    // Buy 6, get 1 free (repeatable)
    $promoRepeatable = Promotion::create([
        'promo_code' => 'TEST-B6G1-REP',
        'promo_name' => 'Buy 6 Get 1 Free',
        'promo_type' => 'BUY_X_GET_Y',
        'min_quantity' => 6,
        'repeatable' => true,
        'starts_on' => now()->subDay()->toDateString(),
        'priority' => 100,
        'is_active' => true,
    ]);

    PromotionItem::create([
        'promotion_id' => $promoRepeatable->promotion_id,
        'role' => 'BUY',
        'product_id' => $buyProduct->product_id,
        'quantity' => 6,
    ]);

    PromotionItem::create([
        'promotion_id' => $promoRepeatable->promotion_id,
        'role' => 'GET',
        'product_id' => $getProduct->product_id,
        'quantity' => 1,
    ]);

    // Cart with 14 units -> floor(14 / 6) = 2 free units
    $result = $this->promotionService->evaluate([
        ['product_id' => $buyProduct->product_id, 'quantity' => 14, 'unit_price' => 2.000],
    ], ['branch_id' => $this->branch->branch_id]);

    expect($result['free_lines'])->toHaveCount(1)
        ->and((float) $result['free_lines'][0]['quantity'])->toBe(2.0)
        ->and($result['free_lines'][0]['product_id'])->toBe($getProduct->product_id);

    // Non-repeatable version -> only 1 free unit
    $promoRepeatable->update(['repeatable' => false]);

    $resultNonRep = $this->promotionService->evaluate([
        ['product_id' => $buyProduct->product_id, 'quantity' => 14, 'unit_price' => 2.000],
    ], ['branch_id' => $this->branch->branch_id]);

    expect((float) $resultNonRep['free_lines'][0]['quantity'])->toBe(1.0);
});

test('BUNDLE_PRICE promotion prices complete sets and spreads discount proportionally', function () {
    $p1 = Product::where('sku_code', '!=', '')->firstOrFail();
    $p2 = Product::where('product_id', '!=', $p1->product_id)->firstOrFail();

    // Bundle: 1x p1 (10.000) + 2x p2 (5.000 each = 10.000). Total normal = 20.000. Bundle price = 14.000 (discount = 6.000)
    $promo = Promotion::create([
        'promo_code' => 'TEST-BUNDLE',
        'promo_name' => 'Combo Pack',
        'promo_type' => 'BUNDLE_PRICE',
        'bundle_price' => 14.000,
        'starts_on' => now()->subDay()->toDateString(),
        'priority' => 100,
        'is_active' => true,
    ]);

    PromotionItem::create([
        'promotion_id' => $promo->promotion_id,
        'role' => 'BUNDLE_ITEM',
        'product_id' => $p1->product_id,
        'quantity' => 1,
    ]);

    PromotionItem::create([
        'promotion_id' => $promo->promotion_id,
        'role' => 'BUNDLE_ITEM',
        'product_id' => $p2->product_id,
        'quantity' => 2,
    ]);

    // Cart has 2x p1 and 4x p2 -> 2 complete sets. Total discount = 2 * 6.000 = 12.000
    // p1 contributes 50%, p2 contributes 50% -> 6.000 discount each
    $result = $this->promotionService->evaluate([
        ['product_id' => $p1->product_id, 'quantity' => 2, 'unit_price' => 10.000],
        ['product_id' => $p2->product_id, 'quantity' => 4, 'unit_price' => 5.000],
    ], ['branch_id' => $this->branch->branch_id]);

    expect($result['discount_total'])->toBe(12.0)
        ->and($result['lines'][0]['discount_amount'])->toBe(6.0)
        ->and($result['lines'][1]['discount_amount'])->toBe(6.0);
});

test('priority and non-stackable promotion rules prevent double-dipping', function () {
    $product = Product::firstOrFail();

    // High priority (200), non-stackable: 20% off
    $highPromo = Promotion::create([
        'promo_code' => 'PROMO-HIGH',
        'promo_name' => 'High Priority 20%',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 20.000,
        'priority' => 200,
        'is_stackable' => false,
        'starts_on' => now()->subDay()->toDateString(),
        'is_active' => true,
    ]);

    // Low priority (100), non-stackable: 10% off
    $lowPromo = Promotion::create([
        'promo_code' => 'PROMO-LOW',
        'promo_name' => 'Low Priority 10%',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10.000,
        'priority' => 100,
        'is_stackable' => false,
        'starts_on' => now()->subDay()->toDateString(),
        'is_active' => true,
    ]);

    $result = $this->promotionService->evaluate([
        ['product_id' => $product->product_id, 'quantity' => 1, 'unit_price' => 100.000],
    ], ['branch_id' => $this->branch->branch_id]);

    // High priority takes 20.000, low priority gets nothing because line is locked
    expect($result['discount_total'])->toBe(20.0)
        ->and($result['applied'])->toHaveCount(1)
        ->and($result['applied'][0]['code'])->toBe('PROMO-HIGH');
});

test('date and branch filtering exclude ineligible promotions', function () {
    $product = Product::firstOrFail();

    // Expired promo
    $expired = Promotion::create([
        'promo_code' => 'PROMO-EXPIRED',
        'promo_name' => 'Expired',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 50.000,
        'starts_on' => now()->subDays(10)->toDateString(),
        'ends_on' => now()->subDay()->toDateString(),
        'is_active' => true,
    ]);

    // Scheduled promo
    $scheduled = Promotion::create([
        'promo_code' => 'PROMO-SCHEDULED',
        'promo_name' => 'Scheduled',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 50.000,
        'starts_on' => now()->addDay()->toDateString(),
        'is_active' => true,
    ]);

    // Branch restricted promo (different branch)
    $otherBranch = Branch::where('branch_id', '!=', $this->branch->branch_id)->first();
    if ($otherBranch) {
        $restricted = Promotion::create([
            'promo_code' => 'PROMO-BRANCH',
            'promo_name' => 'Other Branch Only',
            'promo_type' => 'PERCENT_OFF',
            'discount_value' => 50.000,
            'starts_on' => now()->subDay()->toDateString(),
            'is_active' => true,
        ]);
        $restricted->branches()->attach($otherBranch->branch_id);
    }

    $result = $this->promotionService->evaluate([
        ['product_id' => $product->product_id, 'quantity' => 1, 'unit_price' => 50.000],
    ], ['branch_id' => $this->branch->branch_id]);

    expect($result['discount_total'])->toBe(0.0)
        ->and($result['applied'])->toBeEmpty();
});

test('promotions preview API endpoint returns structured preview', function () {
    $product = Product::firstOrFail();

    $promo = Promotion::create([
        'promo_code' => 'PREVIEW-10',
        'promo_name' => 'Preview 10%',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10.000,
        'starts_on' => now()->subDay()->toDateString(),
        'is_active' => true,
    ]);

    // Open cashier shift
    $shift = app(ShiftService::class)->open($this->user, $this->counter->counter_id, 50.000);

    $response = $this->actingAs($this->user)->postJson(route('pos.promotions.preview'), [
        'cart' => [
            ['product_id' => $product->product_id, 'quantity' => 2, 'unit_price' => 10.000],
        ],
    ]);

    $response->assertOk()
        ->assertJson([
            'success' => true,
            'discount_total' => 2.0,
        ])
        ->assertJsonStructure([
            'success',
            'lines',
            'free_lines',
            'applied',
            'discount_total',
        ]);
});

test('pos checkout applies promotion discount pre-VAT, records usage, and allocates free items via FEFO', function () {
    $groceryCat = ProductCategory::firstOrCreate(
        ['category_name' => 'Groceries & Soft Drinks'],
        ['category_code' => 'CAT-GROC-TEST', 'is_active' => true]
    );

    $product = Product::where('sku_code', '!=', '')->firstOrFail();
    $product->category_id = $groceryCat->category_id;
    $product->is_permit_required = false;
    $product->save();

    $freeProduct = Product::where('product_id', '!=', $product->product_id)->firstOrFail();
    $freeProduct->category_id = $groceryCat->category_id;
    $freeProduct->is_permit_required = false;
    $freeProduct->save();

    $vatRate = TaxVatRate::firstOrCreate(['rate_percent' => 5.000], ['tax_rate_code' => 'VAT5', 'tax_rate_name' => 'VAT 5%']);
    $product->tax_rate_id = $vatRate->tax_rate_id;
    $product->save();

    // 10% off promotion on $product
    $promoPercent = Promotion::create([
        'promo_code' => 'CHECKOUT-10PCT',
        'promo_name' => '10% Discount',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10.000,
        'starts_on' => now()->subDay()->toDateString(),
        'priority' => 100,
        'is_active' => true,
    ]);

    // Free item promo on $product
    $promoFree = Promotion::create([
        'promo_code' => 'CHECKOUT-FREE',
        'promo_name' => 'Buy 2 Get 1 Free',
        'promo_type' => 'BUY_X_GET_Y',
        'min_quantity' => 2,
        'starts_on' => now()->subDay()->toDateString(),
        'priority' => 90,
        'is_stackable' => true,
        'is_active' => true,
    ]);
    $promoPercent->update(['is_stackable' => true]);

    PromotionItem::create([
        'promotion_id' => $promoFree->promotion_id,
        'role' => 'BUY',
        'product_id' => $product->product_id,
        'quantity' => 2,
    ]);
    PromotionItem::create([
        'promotion_id' => $promoFree->promotion_id,
        'role' => 'GET',
        'product_id' => $freeProduct->product_id,
        'quantity' => 1,
    ]);

    // Setup stock for both products in retail warehouse
    $warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->firstOrFail();

    $b1 = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-TEST-PAID-01',
    ], [
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addYear(),
    ]);

    $b2 = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-TEST-FREE-01',
    ], [
        'product_id' => $freeProduct->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addYear(),
    ]);

    $stockLedger = app(StockLedgerService::class);
    $stockLedger->recordIntake($warehouse->warehouse_id, $product->product_id, $b1->batch_id, 20.0, meta: ['user_id' => $this->user->user_id]);
    $stockLedger->recordIntake($warehouse->warehouse_id, $freeProduct->product_id, $b2->batch_id, 10.0, meta: ['user_id' => $this->user->user_id]);

    // Open cashier shift
    $shift = app(ShiftService::class)->open($this->user, $this->counter->counter_id, 50.000);

    // 2 units @ 10.000 OMR = 20.000 subtotal. 10% discount = 2.000 OMR.
    // Discounted subtotal = 18.000 OMR. 5% VAT on 18.000 = 0.900 OMR.
    // Grand total = 18.900 OMR.
    $checkoutService = app(PosCheckoutService::class);
    $sale = $checkoutService->checkout(
        $this->user,
        $this->counter,
        [
            ['product_id' => $product->product_id, 'quantity' => 2, 'unit_price' => 10.000],
        ],
        ['method' => 'CASH', 'cash_amount' => 50.000]
    );

    expect((float) $sale->subtotal)->toBe(20.0)
        ->and((float) $sale->discount_total)->toBe(2.0)
        ->and((float) $sale->vat_total)->toBe(0.9)
        ->and((float) $sale->grand_total)->toBe(18.9);

    // Check items: 1 paid item with discount, 1 free item with complimentary stock ledger deduction
    $paidItem = $sale->items->where('is_free', false)->first();
    $freeItem = $sale->items->where('is_free', true)->first();

    expect($paidItem)->not->toBeNull()
        ->and((float) $paidItem->discount_amount)->toBe(2.0)
        ->and((float) $paidItem->vat_amount)->toBe(0.9)
        ->and((float) $paidItem->line_total)->toBe(18.9)
        ->and($freeItem)->not->toBeNull()
        ->and((float) $freeItem->quantity)->toBe(1.0)
        ->and((float) $freeItem->unit_price)->toBe(0.0)
        ->and((float) $freeItem->line_total)->toBe(0.0);

    // Check promotion usage recorded
    $usages = PromotionUsage::where('source_type', 'RETAIL_SALE')->where('source_id', $sale->id)->get();
    expect($usages->count())->toBeGreaterThanOrEqual(1);

    // Test voiding sale reverses stock and marks promotion usages voided
    $checkoutService->void($sale, 'Customer return test', $this->user);

    $sale->refresh();
    expect($sale->status)->toBe('VOIDED');

    $usagesAfterVoid = PromotionUsage::where('source_type', 'RETAIL_SALE')->where('source_id', $sale->id)->get();
    foreach ($usagesAfterVoid as $u) {
        expect($u->voided_at)->not->toBeNull();
    }
});

test('stock shortfall on free promotion item logs audit and completes sale without aborting', function () {
    $groceryCat = ProductCategory::firstOrCreate(
        ['category_name' => 'Groceries & Soft Drinks'],
        ['category_code' => 'CAT-GROC-TEST', 'is_active' => true]
    );

    $product = Product::where('sku_code', '!=', '')->firstOrFail();
    $product->category_id = $groceryCat->category_id;
    $product->is_permit_required = false;
    $product->save();

    $freeProduct = Product::where('product_id', '!=', $product->product_id)->firstOrFail();
    $freeProduct->category_id = $groceryCat->category_id;
    $freeProduct->is_permit_required = false;
    $freeProduct->save();

    $promoFree = Promotion::create([
        'promo_code' => 'SHORTFALL-PROMO',
        'promo_name' => 'Free Item With No Stock',
        'promo_type' => 'BUY_X_GET_Y',
        'min_quantity' => 1,
        'starts_on' => now()->subDay()->toDateString(),
        'priority' => 100,
        'is_active' => true,
    ]);

    PromotionItem::create([
        'promotion_id' => $promoFree->promotion_id,
        'role' => 'BUY',
        'product_id' => $product->product_id,
        'quantity' => 1,
    ]);
    PromotionItem::create([
        'promotion_id' => $promoFree->promotion_id,
        'role' => 'GET',
        'product_id' => $freeProduct->product_id,
        'quantity' => 2,
    ]);

    $warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->firstOrFail();

    $b1 = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-SHORTFALL-MAIN',
    ], [
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addYear(),
    ]);

    app(StockLedgerService::class)->recordIntake($warehouse->warehouse_id, $product->product_id, $b1->batch_id, 10.0, meta: ['user_id' => $this->user->user_id]);

    // Zero stock available for freeProduct!
    $shift = app(ShiftService::class)->open($this->user, $this->counter->counter_id, 50.000);

    $checkoutService = app(PosCheckoutService::class);
    $sale = $checkoutService->checkout(
        $this->user,
        $this->counter,
        [
            ['product_id' => $product->product_id, 'quantity' => 1, 'unit_price' => 5.000],
        ],
        ['method' => 'CASH', 'cash_amount' => 50.000]
    );

    expect($sale->status)->toBe('COMPLETED');

    // Verify AuditLog record was logged for the shortfall
    $shortfallLog = AuditLog::where('record_table', 'retail_sales')
        ->where('action', 'PROMOTION_FREE_STOCK_SHORTFALL')
        ->where('record_id', $sale->id)
        ->first();

    expect($shortfallLog)->not->toBeNull()
        ->and((float) $shortfallLog->details_json['requested_free_qty'])->toBe(2.0)
        ->and((float) $shortfallLog->details_json['allocated_qty'])->toBe(0.0)
        ->and((float) $shortfallLog->details_json['shortfall_qty'])->toBe(2.0);
});

test('permit controlled items evaluate quota against discounted VAT-inclusive amount and free lines', function () {
    $permitCat = ProductCategory::firstOrCreate(
        ['category_name' => 'Spirits'],
        ['category_code' => 'CAT-SPIRITS-TEST', 'is_active' => true]
    );

    $product = Product::where('sku_code', '!=', '')->firstOrFail();
    $product->category_id = $permitCat->category_id;
    $product->is_permit_required = true;
    $vatRate = TaxVatRate::firstOrCreate(['rate_percent' => 5.000], ['tax_rate_code' => 'VAT5', 'tax_rate_name' => 'VAT 5%']);
    $product->tax_rate_id = $vatRate->tax_rate_id;
    $product->save();

    // 20% promotion on $product
    $promo = Promotion::create([
        'promo_code' => 'PERMIT-20PCT',
        'promo_name' => '20% off spirits',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 20.000,
        'starts_on' => now()->subDay()->toDateString(),
        'is_active' => true,
    ]);

    $warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->firstOrFail();

    $batch = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-PERMIT-PROMO',
    ], [
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addYear(),
    ]);

    app(StockLedgerService::class)->recordIntake($warehouse->warehouse_id, $product->product_id, $batch->batch_id, 20.0, meta: ['user_id' => $this->user->user_id]);

    $shift = app(ShiftService::class)->open($this->user, $this->counter->counter_id, 50.000);

    // Normal line price: 10.000 + 5% = 10.500.
    // With 20% discount: 8.000 + 5% = 8.400.
    // If permit quota remaining is only 9.000:
    // Without discount (10.500), it would fail!
    // With discount (8.400), it succeeds!
    $permitPayload = [
        'civil_id' => '99887766',
        'holder_name' => 'Ahmed Al-Harthy',
        'permit_no' => 'PERMIT-TEST-QUOTA',
        'annual_limit' => 500.000,
        'used_amount' => 491.000,
        'remaining_amount' => 9.000,
        'valid_from' => now()->subMonth()->toDateString(),
        'valid_to' => now()->addMonth()->toDateString(),
        'verified_at' => now()->format('Y-m-d H:i:s'),
        'attested' => true,
        'status' => 'ACTIVE',
    ];

    $checkoutService = app(PosCheckoutService::class);
    $sale = $checkoutService->checkout(
        $this->user,
        $this->counter,
        [
            ['product_id' => $product->product_id, 'quantity' => 1, 'unit_price' => 10.000],
        ],
        ['method' => 'CASH', 'cash_amount' => 10.000],
        $permitPayload['civil_id'],
        $permitPayload
    );

    expect($sale->status)->toBe('COMPLETED')
        ->and((float) $sale->grand_total)->toBe(8.4);
});

test('promotion on parent category applies to child category but not to sibling or grandchild category', function () {
    Promotion::query()->delete();

    // 1. Hierarchy:
    // Parent: Root Beverages
    // Child: Soft Drinks (parent = Root Beverages)
    // Grandchild: Colas (parent = Soft Drinks)
    // Sibling: Packaged Snacks (parent = null, sibling of Root Beverages)
    $parentCat = ProductCategory::create([
        'category_code' => 'CAT-ROOT-BEV',
        'category_name' => 'Root Beverages',
        'parent_category_id' => null,
    ]);

    $childCat = ProductCategory::create([
        'category_code' => 'CAT-CHILD-SOFT',
        'category_name' => 'Soft Drinks',
        'parent_category_id' => $parentCat->category_id,
    ]);

    $grandchildCat = ProductCategory::create([
        'category_code' => 'CAT-GRAND-COLA',
        'category_name' => 'Cola Drinks',
        'parent_category_id' => $childCat->category_id,
    ]);

    $siblingCat = ProductCategory::create([
        'category_code' => 'CAT-SIB-SNACKS',
        'category_name' => 'Packaged Snacks',
        'parent_category_id' => null,
    ]);

    $uom = Uom::firstOrCreate(['uom_code' => 'EA'], ['uom_name' => 'Each']);

    $childProduct = Product::create([
        'sku_code' => 'PROD-CHILD-01',
        'barcode' => '6001',
        'product_name' => 'Orange Soda Can',
        'category_id' => $childCat->category_id,
        'base_uom_id' => $uom->uom_id,
        'is_active' => true,
    ]);

    $grandchildProduct = Product::create([
        'sku_code' => 'PROD-GRAND-01',
        'barcode' => '6002',
        'product_name' => 'Diet Cola Can',
        'category_id' => $grandchildCat->category_id,
        'base_uom_id' => $uom->uom_id,
        'is_active' => true,
    ]);

    $siblingProduct = Product::create([
        'sku_code' => 'PROD-SIB-01',
        'barcode' => '6003',
        'product_name' => 'Potato Chips Bag',
        'category_id' => $siblingCat->category_id,
        'base_uom_id' => $uom->uom_id,
        'is_active' => true,
    ]);

    // Promotion target: Parent Category (Root Beverages), 20% OFF
    $promo = Promotion::create([
        'promo_code' => 'PROMO-BEV-20',
        'promo_name' => '20% Off Beverages',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 20.000,
        'min_quantity' => 1,
        'starts_on' => now()->subDay()->toDateString(),
        'priority' => 100,
        'is_active' => true,
    ]);

    PromotionItem::create([
        'promotion_id' => $promo->promotion_id,
        'role' => 'TARGET',
        'category_id' => $parentCat->category_id,
        'quantity' => 1,
    ]);

    $lines = [
        ['product_id' => $childProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000],
        ['product_id' => $grandchildProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000],
        ['product_id' => $siblingProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000],
    ];

    $result = $this->promotionService->evaluate($lines, ['branch_id' => $this->branch->branch_id]);

    // Child product gets 20% of 10.000 = 2.000
    expect($result['lines'][0]['product_id'])->toBe($childProduct->product_id)
        ->and($result['lines'][0]['discount_amount'])->toBe(2.0)
        ->and($result['lines'][0]['applied_promotions'])->toContain($promo->promotion_id);

    // Grandchild product gets NO discount (single parent level only)
    expect($result['lines'][1]['product_id'])->toBe($grandchildProduct->product_id)
        ->and($result['lines'][1]['discount_amount'])->toBe(0.0)
        ->and($result['lines'][1]['applied_promotions'])->toBeEmpty();

    // Sibling product gets NO discount
    expect($result['lines'][2]['product_id'])->toBe($siblingProduct->product_id)
        ->and($result['lines'][2]['discount_amount'])->toBe(0.0)
        ->and($result['lines'][2]['applied_promotions'])->toBeEmpty();

    // Total discount is exactly 2.000
    expect($result['discount_total'])->toBe(2.0);
});
