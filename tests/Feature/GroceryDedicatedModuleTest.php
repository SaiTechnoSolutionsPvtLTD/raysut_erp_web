<?php

use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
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

    // Branch setup: MIXED
    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->branch->update(['branch_type' => 'MIXED']);

    // Tax VAT rates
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

    // Categories
    $this->groceryCat = ProductCategory::create([
        'category_code' => 'CAT-GROC-MOD',
        'category_name' => 'Grocery Dairy & Fresh',
        'is_active' => true,
        'grocery_allowed' => true,
        'ecommerce_allowed' => true,
    ]);

    $this->liquorCat = ProductCategory::create([
        'category_code' => 'CAT-LIQ-MOD',
        'category_name' => 'Spirits & Liquor',
        'is_active' => true,
        'grocery_allowed' => false,
        'ecommerce_allowed' => false,
    ]);

    // Warehouses
    $this->groceryWarehouse = Warehouse::create([
        'company_id' => $this->branch->company_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_code' => 'WH-MCT-GRC-DED',
        'warehouse_name' => 'Dedicated Grocery Warehouse',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    $this->retailWarehouse = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-MCT-RET'],
        [
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_name' => 'Retail Warehouse',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]
    );

    // Counters
    $this->groceryCounter = Counter::create([
        'counter_code' => 'CNT-MCT-GRC-DED',
        'branch_id' => $this->branch->branch_id,
        'counter_name' => 'Dedicated Grocery Counter',
        'terminal_id' => 'TERM-GRC-01',
        'sales_channel' => 'GROCERY',
        'warehouse_id' => $this->groceryWarehouse->warehouse_id,
        'is_active' => true,
    ]);

    $this->retailCounter = Counter::where('counter_code', 'CNT-01')->first()
        ?? Counter::create([
            'counter_code' => 'CNT-01',
            'branch_id' => $this->branch->branch_id,
            'counter_name' => 'Retail Liquor Counter',
            'terminal_id' => 'TERM-RET-01',
            'sales_channel' => 'RETAIL',
            'warehouse_id' => $this->retailWarehouse->warehouse_id,
            'is_active' => true,
        ]);

    // Products
    $this->milkProduct = Product::create([
        'product_code' => 'PRD-MILK-DED',
        'sku_code' => 'SKU-MILK-DED',
        'barcode' => '998877112233',
        'product_name' => 'Fresh Milk 1L',
        'category_id' => $this->groceryCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'is_permit_required' => false,
        'is_active' => true,
        'selling_price' => 0.650,
        'cost_price' => 0.400,
        'tax_rate_id' => $this->vatZero->tax_rate_id,
    ]);

    \App\Models\ProductPricingTier::create([
        'product_id' => $this->milkProduct->product_id,
        'price_tier' => 'RETAIL',
        'unit_price' => 0.650,
        'effective_from' => now()->toDateString(),
    ]);

    $this->whiskyProduct = Product::create([
        'product_code' => 'PRD-WHISKY-DED',
        'sku_code' => 'SKU-WHISKY-DED',
        'barcode' => '554433221100',
        'product_name' => 'Single Malt Scotch',
        'category_id' => $this->liquorCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'is_permit_required' => true,
        'is_active' => true,
        'selling_price' => 28.000,
        'cost_price' => 20.000,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
    ]);

    // Batches & Stock for Milk
    $this->milkBatch = StockBatch::create([
        'product_id' => $this->milkProduct->product_id,
        'batch_number' => 'BATCH-MILK-001',
        'warehouse_id' => $this->groceryWarehouse->warehouse_id,
        'expiry_date' => now()->addDays(20)->toDateString(),
        'duty_status' => 'DUTY_PAID',
    ]);

    app(StockLedgerService::class)->recordIntake(
        $this->groceryWarehouse->warehouse_id,
        $this->milkProduct->product_id,
        $this->milkBatch->batch_id,
        100
    );
});

test('grocery terminal route renders with 200 for open grocery cashier shift', function () {
    // Open a grocery shift
    $shift = CashierShift::create([
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->groceryCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
        'status' => 'OPEN',
    ]);

    $response = $this->actingAs($this->admin)->get(route('grocery.terminal'));

    $response->assertStatus(200);
    $response->assertSee('Grocery Billing Terminal');
    $response->assertSee('Dedicated Grocery Counter');
    $response->assertSee(route('grocery.checkout'));
    $response->assertSee('js/pos-terminal.js');
    $response->assertSee('pos-chips');
    // Ensure permit section is omitted
    $response->assertDontSee('Permit Verification Required');
});

test('grocery product search returns grocery items and blocks permit liquor', function () {
    CashierShift::create([
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->groceryCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
        'status' => 'OPEN',
    ]);

    // Search for milk
    $responseMilk = $this->actingAs($this->admin)->getJson(route('grocery.products.search', ['q' => 'Milk']));
    $responseMilk->assertStatus(200);
    $dataMilk = $responseMilk->json();
    expect($dataMilk)->not->toBeEmpty();
    expect($dataMilk[0]['name'])->toBe('Fresh Milk 1L');

    // Search for whisky
    $responseWhisky = $this->actingAs($this->admin)->getJson(route('grocery.products.search', ['q' => 'Whisky']));
    $responseWhisky->assertStatus(200);
    $dataWhisky = $responseWhisky->json();
    expect($dataWhisky)->toBeEmpty();

    // Category browse: specific category
    $responseCat = $this->actingAs($this->admin)->getJson(route('grocery.products.search', ['category' => 'Grocery Dairy & Fresh']));
    $responseCat->assertStatus(200);
    expect($responseCat->json())->not->toBeEmpty();
    expect($responseCat->json()[0]['name'])->toBe('Fresh Milk 1L');

    // Category browse: ALL categories
    $responseAll = $this->actingAs($this->admin)->getJson(route('grocery.products.search', ['category' => 'ALL']));
    $responseAll->assertStatus(200);
    expect($responseAll->json())->not->toBeEmpty();
    expect($responseAll->json()[0]['name'])->toBe('Fresh Milk 1L');
});

test('grocery checkout completes with GROCERY sale_channel and returns dedicated grocery URLs', function () {
    $shift = CashierShift::create([
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->groceryCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
        'status' => 'OPEN',
    ]);

    $checkoutPayload = [
        'counter_id' => $this->groceryCounter->counter_id,
        'cart' => [
            [
                'product_id' => $this->milkProduct->product_id,
                'batch_id' => $this->milkBatch->batch_id,
                'quantity' => 3,
                'unit_price' => 0.650,
                'uom_id' => $this->uomPiece->uom_id,
                'applied_tax_percent' => 0.00,
                'tax_type' => 'ZERO_PERCENT',
            ],
        ],
        'payment' => [
            'method' => 'CASH',
            'cash_amount' => 2.000,
        ],
        'buyer_name' => 'Al Barakah Restaurant LLC',
        'buyer_vat_no' => 'OM1234567890',
    ];

    $response = $this->actingAs($this->admin)->postJson(route('grocery.checkout'), $checkoutPayload);

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
    ]);

    $saleId = $response->json('sale_id');
    expect($response->json('receipt_url'))->toBe(route('grocery.receipt', $saleId));
    expect($response->json('invoice_url'))->toBe(route('grocery.sales.invoice', $saleId));

    $sale = RetailSale::findOrFail($saleId);
    expect($sale->sale_channel)->toBe('GROCERY');
    expect($sale->buyer_name)->toBe('Al Barakah Restaurant LLC');
    expect($sale->buyer_vat_no)->toBe('OM1234567890');
    expect($sale->permit_verification_id)->toBeNull();
    expect((float) $sale->grand_total)->toEqual(1.950);
});

test('grocery checkout with shift on retail counter still sets sale_channel to GROCERY and appears in grocery sales list', function () {
    $shift = CashierShift::create([
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->retailCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'opened_at' => now(),
        'opening_float' => 50.000,
        'status' => 'OPEN',
    ]);

    $checkoutPayload = [
        'counter_id' => $this->retailCounter->counter_id,
        'cart' => [
            [
                'product_id' => $this->milkProduct->product_id,
                'batch_id' => $this->milkBatch->batch_id,
                'quantity' => 2,
                'unit_price' => 0.650,
                'uom_id' => $this->uomPiece->uom_id,
                'applied_tax_percent' => 0.00,
                'tax_type' => 'ZERO_PERCENT',
            ],
        ],
        'payment' => [
            'method' => 'CASH',
            'cash_amount' => 2.000,
        ],
        'buyer_name' => 'Walk-in Grocery Shopper',
    ];

    $response = $this->actingAs($this->admin)->postJson(route('grocery.checkout'), $checkoutPayload);

    $response->assertStatus(200);
    $response->assertJson(['success' => true]);

    $saleId = $response->json('sale_id');
    $sale = RetailSale::findOrFail($saleId);

    // Channel MUST be GROCERY despite retail counter
    expect($sale->sale_channel)->toBe('GROCERY');

    // And must appear in grocery sales list
    $listResponse = $this->actingAs($this->admin)->get(route('grocery.sales.index'));
    $listResponse->assertStatus(200);
    $listResponse->assertSee($sale->receipt_no);
    $listResponse->assertSee('Walk-in Grocery Shopper');

    // And must NOT appear in retail sales list
    $retailListResponse = $this->actingAs($this->admin)->get(route('pos.sales.index'));
    $retailListResponse->assertStatus(200);
    $retailListResponse->assertDontSee($sale->receipt_no);
});

test('grocery sales index lists grocery sales and isolates them from retail liquor sales', function () {
    $shift = CashierShift::firstOrCreate([
        'counter_id' => $this->groceryCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'status' => 'OPEN',
    ], [
        'branch_id' => $this->branch->branch_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
    ]);

    // Create grocery sale
    $grocerySale = RetailSale::create([
        'user_id' => $this->admin->user_id,
        'cashier_shift_id' => $shift->shift_id,
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->groceryCounter->counter_id,
        'receipt_no' => 'RCP-GRC-0099',
        'sale_channel' => 'GROCERY',
        'subtotal' => 10.000,
        'discount_total' => 0,
        'vat_total' => 0.500,
        'grand_total' => 10.500,
        'payment_method' => 'CASH',
        'amount_paid' => 10.500,
        'change_given' => 0,
        'buyer_name' => 'Grocery Customer LLC',
        'status' => 'COMPLETED',
    ]);

    // Create retail liquor sale
    $retailSale = RetailSale::create([
        'user_id' => $this->admin->user_id,
        'cashier_shift_id' => $shift->shift_id,
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->retailCounter->counter_id,
        'receipt_no' => 'RCP-RET-0099',
        'sale_channel' => 'RETAIL',
        'subtotal' => 50.000,
        'discount_total' => 0,
        'vat_total' => 2.500,
        'grand_total' => 52.500,
        'payment_method' => 'CARD',
        'amount_paid' => 52.500,
        'change_given' => 0,
        'status' => 'COMPLETED',
    ]);

    $response = $this->actingAs($this->admin)->get(route('grocery.sales.index'));

    $response->assertStatus(200);
    $response->assertSee('RCP-GRC-0099');
    $response->assertSee('Grocery Customer LLC');
    $response->assertDontSee('RCP-RET-0099');
});

test('grocery sale show view renders details, B2B buyer info, and back link', function () {
    $shift = CashierShift::firstOrCreate([
        'counter_id' => $this->groceryCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'status' => 'OPEN',
    ], [
        'branch_id' => $this->branch->branch_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
    ]);

    $sale = RetailSale::create([
        'user_id' => $this->admin->user_id,
        'cashier_shift_id' => $shift->shift_id,
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->groceryCounter->counter_id,
        'receipt_no' => 'RCP-GRC-0100',
        'sale_channel' => 'GROCERY',
        'subtotal' => 5.000,
        'discount_total' => 0,
        'vat_total' => 0.250,
        'grand_total' => 5.250,
        'payment_method' => 'CASH',
        'amount_paid' => 5.250,
        'change_given' => 0,
        'buyer_name' => 'Muscat Catering Co',
        'buyer_vat_no' => 'OM9988776655',
        'status' => 'COMPLETED',
    ]);

    $response = $this->actingAs($this->admin)->get(route('grocery.sales.show', $sale));

    $response->assertStatus(200);
    $response->assertSee('RCP-GRC-0100');
    $response->assertSee('Muscat Catering Co');
    $response->assertSee('OM9988776655');
    $response->assertSee(route('grocery.sales.index'));
    $response->assertSee('Permit-Free Grocery Sale');
});

test('grocery sales invoice renders A4 tax invoice', function () {
    $shift = CashierShift::firstOrCreate([
        'counter_id' => $this->groceryCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'status' => 'OPEN',
    ], [
        'branch_id' => $this->branch->branch_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
    ]);

    $sale = RetailSale::create([
        'user_id' => $this->admin->user_id,
        'cashier_shift_id' => $shift->shift_id,
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->groceryCounter->counter_id,
        'receipt_no' => 'RCP-GRC-0101',
        'sale_channel' => 'GROCERY',
        'subtotal' => 8.000,
        'discount_total' => 0,
        'vat_total' => 0.400,
        'grand_total' => 8.400,
        'payment_method' => 'CARD',
        'amount_paid' => 8.400,
        'change_given' => 0,
        'buyer_name' => 'Sohar Supermarket',
        'buyer_vat_no' => 'OM4455667788',
        'status' => 'COMPLETED',
    ]);

    $response = $this->actingAs($this->admin)->get(route('grocery.sales.invoice', $sale));

    $response->assertStatus(200);
    $response->assertSee('RCP-GRC-0101');
    $response->assertSee('Sohar Supermarket');
});

test('grocery sale void voids the sale and redirects to grocery sales index', function () {
    CashierShift::create([
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->groceryCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
        'status' => 'OPEN',
    ]);

    $checkoutPayload = [
        'counter_id' => $this->groceryCounter->counter_id,
        'cart' => [
            [
                'product_id' => $this->milkProduct->product_id,
                'batch_id' => $this->milkBatch->batch_id,
                'quantity' => 2,
                'unit_price' => 0.650,
                'uom_id' => $this->uomPiece->uom_id,
                'applied_tax_percent' => 0.00,
                'tax_type' => 'ZERO_PERCENT',
            ],
        ],
        'payment' => [
            'method' => 'CASH',
            'cash_amount' => 2.000,
        ],
        'buyer_name' => 'Void Test Buyer',
    ];

    $checkoutRes = $this->actingAs($this->admin)->postJson(route('grocery.checkout'), $checkoutPayload);
    $checkoutRes->assertStatus(200);
    $saleId = $checkoutRes->json('sale_id');
    $sale = RetailSale::findOrFail($saleId);

    $response = $this->actingAs($this->admin)->post(route('grocery.sales.void', $sale), [
        'reason' => 'Customer requested refund before leaving counter',
    ]);

    $response->assertRedirect(route('grocery.sales.index'));
    $sale->refresh();
    expect($sale->status)->toBe('VOIDED');
});

test('sidebar renders separate Retail Sales and Grocery Sales groups', function () {
    $response = $this->actingAs($this->admin)->get(route('dashboard'));

    $response->assertStatus(200);
    $response->assertSee('Retail Sales');
    $response->assertSee('Retail POS Billing');
    $response->assertSee('Grocery Sales');
    $response->assertSee('Grocery POS Billing');
    $response->assertSee('Grocery Sales & Invoices');
});

test('retail pos terminal excludes grocery and ecommerce categories from categories list', function () {
    $response = $this->actingAs($this->admin)->get(route('pos.terminal'));
    $response->assertStatus(200);

    $categories = $response->viewData('categories');
    expect($categories)->toContain('Spirits & Liquor');
    expect($categories)->not->toContain('Grocery Dairy & Fresh');
});

test('retail pos product search excludes grocery products and grocery categories', function () {
    CashierShift::create([
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->retailCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
        'status' => 'OPEN',
    ]);

    // Search for grocery item Milk should be empty
    $responseMilk = $this->actingAs($this->admin)->getJson(route('pos.products.search', ['q' => 'Milk']));
    $responseMilk->assertStatus(200);
    expect($responseMilk->json())->toBeEmpty();

    // Querying grocery category directly returns empty
    $responseCat = $this->actingAs($this->admin)->getJson(route('pos.products.search', ['category' => 'Grocery Dairy & Fresh']));
    $responseCat->assertStatus(200);
    expect($responseCat->json())->toBeEmpty();

    // Search for liquor item returns product
    $responseScotch = $this->actingAs($this->admin)->getJson(route('pos.products.search', ['q' => 'Scotch']));
    $responseScotch->assertStatus(200);
    $dataScotch = $responseScotch->json();
    expect($dataScotch)->not->toBeEmpty();
    expect(collect($dataScotch)->pluck('name'))->toContain('Single Malt Scotch');
});

test('retail pos barcode scan rejects grocery products with 422', function () {
    CashierShift::create([
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->retailCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
        'status' => 'OPEN',
    ]);

    $response = $this->actingAs($this->admin)->getJson(route('pos.products.barcode', ['code' => '998877112233']));
    $response->assertStatus(422);
    $response->assertJson([
        'error' => "Product 'Fresh Milk 1L' is a grocery/e-commerce product and cannot be sold on the Retail Liquor terminal. Please use the Grocery Billing Terminal.",
    ]);
});

test('retail pos checkout rejects carts with grocery products with 422', function () {
    CashierShift::create([
        'branch_id' => $this->branch->branch_id,
        'counter_id' => $this->retailCounter->counter_id,
        'user_id' => $this->admin->user_id,
        'opened_at' => now(),
        'opening_float' => 30.000,
        'status' => 'OPEN',
    ]);

    $checkoutPayload = [
        'counter_id' => $this->retailCounter->counter_id,
        'cart' => [
            [
                'product_id' => $this->milkProduct->product_id,
                'quantity' => 1,
            ],
        ],
        'payment' => [
            'method' => 'CASH',
            'cash_amount' => 1.000,
        ],
    ];

    $response = $this->actingAs($this->admin)->postJson(route('pos.checkout'), $checkoutPayload);
    $response->assertStatus(422);
    $response->assertJson([
        'success' => false,
        'error' => "Product 'Fresh Milk 1L' is a grocery/e-commerce item and cannot be sold on the Retail Liquor terminal. Please use the Grocery Billing Terminal.",
    ]);
});

