<?php

use App\Livewire\Ecommerce\ApiKeyManagement;
use App\Models\Branch;
use App\Models\EcommerceApiKey;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

    // E-Commerce allowed category
    $this->ecomCat = ProductCategory::create([
        'category_code' => 'CAT-ECOM-01',
        'category_name' => 'Online Grocery',
        'is_active' => true,
        'grocery_allowed' => true,
        'ecommerce_allowed' => true,
    ]);

    // Non-ecommerce allowed category
    $this->nonEcomCat = ProductCategory::create([
        'category_code' => 'CAT-NON-ECOM',
        'category_name' => 'Heavy Hardware',
        'is_active' => true,
        'grocery_allowed' => false,
        'ecommerce_allowed' => false,
    ]);

    // Warehouses
    $this->retailWarehouse = Warehouse::create([
        'company_id' => $this->branch->company_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_code' => 'WH-ECOM-RET',
        'warehouse_name' => 'Ecom Retail Fulfillment',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $this->bondedWarehouse = Warehouse::create([
        'company_id' => $this->branch->company_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_code' => 'WH-ECOM-BOND',
        'warehouse_name' => 'Bonded Store',
        'warehouse_type' => 'DUTY_FREE_BONDED',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    // Products
    // 1. Bread (0% VAT, Selling price 1.500)
    $this->productBread = Product::create([
        'sku_code' => 'ECOM-BREAD-01',
        'product_name' => 'Bakery Whole Wheat Bread',
        'category_id' => $this->ecomCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatZero->tax_rate_id,
        'cost_price' => 0.600,
        'selling_price' => 1.500,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    // 2. Juice (5% VAT, Selling price 2.000)
    $this->productJuice = Product::create([
        'sku_code' => 'ECOM-JUICE-01',
        'product_name' => 'Fresh Mango Juice 1L',
        'category_id' => $this->ecomCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatFive->tax_rate_id,
        'cost_price' => 1.000,
        'selling_price' => 2.000,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    // 3. Hardware tool (Non-ecommerce category)
    $this->productTool = Product::create([
        'sku_code' => 'ECOM-TOOL-01',
        'product_name' => 'Industrial Drill Bit',
        'category_id' => $this->nonEcomCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatFive->tax_rate_id,
        'cost_price' => 5.000,
        'selling_price' => 8.000,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    // 4. Liquor product (requires permit)
    $this->productLiquor = Product::create([
        'sku_code' => 'ECOM-LIQ-01',
        'product_name' => 'Scotch Single Malt',
        'category_id' => $this->ecomCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatFive->tax_rate_id,
        'is_permit_required' => true,
        'cost_price' => 20.000,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    // Retail pricing tiers
    \App\Models\ProductPricingTier::create([
        'product_id' => $this->productBread->product_id,
        'price_tier' => 'RETAIL',
        'min_quantity' => 1,
        'unit_price' => 1.500,
        'effective_from' => now()->subDay()->toDateString(),
    ]);

    \App\Models\ProductPricingTier::create([
        'product_id' => $this->productJuice->product_id,
        'price_tier' => 'RETAIL',
        'min_quantity' => 1,
        'unit_price' => 2.000,
        'effective_from' => now()->subDay()->toDateString(),
    ]);

    \App\Models\ProductPricingTier::create([
        'product_id' => $this->productTool->product_id,
        'price_tier' => 'RETAIL',
        'min_quantity' => 1,
        'unit_price' => 8.000,
        'effective_from' => now()->subDay()->toDateString(),
    ]);

    \App\Models\ProductPricingTier::create([
        'product_id' => $this->productLiquor->product_id,
        'price_tier' => 'RETAIL',
        'min_quantity' => 1,
        'unit_price' => 35.000,
        'effective_from' => now()->subDay()->toDateString(),
    ]);

    // Seed stock into duty-paid retail warehouse
    $ledger = app(StockLedgerService::class);
    $batchBread = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-EC-BREAD',
    ], [
        'product_id' => $this->productBread->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addMonths(6),
    ]);
    $ledger->recordIntake($this->retailWarehouse->warehouse_id, $this->productBread->product_id, $batchBread->batch_id, 100);

    $batchJuice = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-EC-JUICE',
    ], [
        'product_id' => $this->productJuice->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => now()->addMonths(6),
    ]);
    $ledger->recordIntake($this->retailWarehouse->warehouse_id, $this->productJuice->product_id, $batchJuice->batch_id, 10);

    // Also seed bonded stock for juice to confirm bonded is excluded from sellable e-commerce stock
    $batchBondedJuice = StockBatch::firstOrCreate([
        'batch_number' => 'BATCH-EC-JUICE-BOND',
    ], [
        'product_id' => $this->productJuice->product_id,
        'duty_status' => 'DUTY_FREE_BONDED',
        'expiry_date' => now()->addMonths(6),
    ]);
    $ledger->recordIntake($this->bondedWarehouse->warehouse_id, $this->productJuice->product_id, $batchBondedJuice->batch_id, 500);

    // Create an API key
    $this->plainKey = Str::random(40);
    $this->apiKey = EcommerceApiKey::create([
        'key_name' => 'Official Web Store',
        'key_prefix' => substr($this->plainKey, 0, 8),
        'key_hash' => hash('sha256', $this->plainKey),
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);

    $this->authHeaders = [
        'Authorization' => "Bearer {$this->plainKey}",
        'Accept' => 'application/json',
    ];
});

test('api returns 401 without key, with wrong key, or with inactive key', function () {
    // 1. Missing Authorization header
    $resNoKey = $this->getJson('/api/v1/ecommerce/products');
    $resNoKey->assertStatus(401);

    // 2. Wrong key
    $resWrongKey = $this->withHeaders(['Authorization' => 'Bearer invalid_random_token_12345'])
        ->getJson('/api/v1/ecommerce/products');
    $resWrongKey->assertStatus(401);

    // 3. Inactive / revoked key
    $this->apiKey->update(['is_active' => false]);
    $resRevoked = $this->withHeaders($this->authHeaders)
        ->getJson('/api/v1/ecommerce/products');
    $resRevoked->assertStatus(401);
});

test('order created with ERP prices and VAT and delivery fee tax', function () {
    $payload = [
        'source' => 'WEB',
        'external_ref' => 'ORDER-101',
        'customer_name' => 'Said Al-Habsi',
        'customer_phone' => '+968 9988 7766',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Azaiba North, Way 102, Building 4B',
        'city' => 'Muscat',
        'payment_method' => 'COD',
        'delivery_fee' => 2.000,
        'items' => [
            // Passing 999.000 as unit_price in payload: ERP must ignore this and use 1.500
            ['sku_code' => 'ECOM-BREAD-01', 'quantity' => 2, 'unit_price' => 999.000],
            // Passing 555.000 as unit_price in payload: ERP must ignore this and use 2.000
            ['sku_code' => 'ECOM-JUICE-01', 'quantity' => 1, 'unit_price' => 555.000],
        ],
    ];

    $response = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', $payload);

    $response->assertStatus(201);
    $data = $response->json();

    expect($data['success'])->toBeTrue();
    expect($data['order_no'])->toStartWith('ONL-');
    expect($data['status'])->toBe('NEW');
    expect($data['payment_status'])->toBe('PENDING');

    // Bread item: unit_price 1.500, vat_rate 0%, line_total 3.000
    $breadItem = collect($data['items'])->firstWhere('sku_code', 'ECOM-BREAD-01');
    expect($breadItem['unit_price'])->toEqual(1.5);
    expect($breadItem['vat_rate'])->toEqual(0.0);
    expect($breadItem['vat_amount'])->toEqual(0.0);
    expect($breadItem['line_total'])->toEqual(3.0);

    // Juice item: unit_price 2.000, vat_rate 5%, vat_amount 0.100, line_total 2.100
    $juiceItem = collect($data['items'])->firstWhere('sku_code', 'ECOM-JUICE-01');
    expect($juiceItem['unit_price'])->toEqual(2.0);
    expect($juiceItem['vat_rate'])->toEqual(5.0);
    expect($juiceItem['vat_amount'])->toEqual(0.1);
    expect($juiceItem['line_total'])->toEqual(2.1);

    // Totals:
    expect($data['totals']['subtotal'])->toEqual(5.0);
    expect($data['totals']['delivery_fee'])->toEqual(2.0);
    expect($data['totals']['vat_total'])->toEqual(0.2);
    expect($data['totals']['grand_total'])->toEqual(7.2);
});

test('prepaid orders accept payment_status PAID', function () {
    $payload = [
        'source' => 'APP',
        'external_ref' => 'APP-PAID-99',
        'customer_name' => 'Fatima Al-Riyami',
        'customer_phone' => '+968 9123 4567',
        'delivery_method' => 'PICKUP',
        'payment_method' => 'PREPAID',
        'payment_status' => 'PAID',
        'items' => [
            ['sku_code' => 'ECOM-BREAD-01', 'quantity' => 1],
        ],
    ];

    $response = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', $payload);
    $response->assertStatus(201);
    expect($response->json('payment_status'))->toBe('PAID');
});

test('idempotent repeat returns existing order with status 200', function () {
    $payload = [
        'source' => 'WEB',
        'external_ref' => 'IDEMP-REPEAT-01',
        'customer_name' => 'Khalid Al-Kharusi',
        'customer_phone' => '+968 9555 4433',
        'delivery_method' => 'PICKUP',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'ECOM-BREAD-01', 'quantity' => 1],
        ],
    ];

    // First request: 201 Created
    $res1 = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', $payload);
    $res1->assertStatus(201);
    $orderNo = $res1->json('order_no');

    // Second request with same (source, external_ref): 200 OK with identical order_no
    $res2 = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', $payload);
    $res2->assertStatus(200);
    expect($res2->json('order_no'))->toBe($orderNo);

    // Verify database has only one order
    expect(OnlineOrder::where('source', 'WEB')->where('external_ref', 'IDEMP-REPEAT-01')->count())->toBe(1);
});

test('liquor and non-ecommerce category products are rejected', function () {
    // 1. Liquor product rejection
    $resLiquor = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', [
        'source' => 'WEB',
        'customer_name' => 'Test User',
        'customer_phone' => '+968 9111 2222',
        'delivery_method' => 'PICKUP',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'ECOM-LIQ-01', 'quantity' => 1],
        ],
    ]);
    $resLiquor->assertStatus(422);
    $resLiquor->assertJsonValidationErrors(['items.0']);

    // 2. Non-ecommerce category product rejection
    $resHardware = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', [
        'source' => 'WEB',
        'customer_name' => 'Test User',
        'customer_phone' => '+968 9111 2222',
        'delivery_method' => 'PICKUP',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'ECOM-TOOL-01', 'quantity' => 1],
        ],
    ]);
    $resHardware->assertStatus(422);
    $resHardware->assertJsonValidationErrors(['items.0']);
});

test('insufficient stock is rejected with per-line error', function () {
    // Juice only has 10 units in duty-paid retail warehouse (500 in bonded are excluded)
    $payload = [
        'source' => 'MARKETPLACE',
        'customer_name' => 'Stock Test Buyer',
        'customer_phone' => '+968 9222 3333',
        'delivery_method' => 'PICKUP',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'ECOM-JUICE-01', 'quantity' => 25], // Requesting 25, only 10 available
        ],
    ];

    $response = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', $payload);
    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['items.0']);
    $errors = $response->json('errors');
    $err = $errors['items.0'] ?? $response->json('errors.items.0');
    expect($err[0])->toContain('Insufficient sellable stock');
});

test('delivery address is required when delivery_method is DELIVERY', function () {
    $payload = [
        'source' => 'PHONE',
        'customer_name' => 'No Address Buyer',
        'customer_phone' => '+968 9333 4444',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => '', // Empty address
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'ECOM-BREAD-01', 'quantity' => 1],
        ],
    ];

    $response = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', $payload);
    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['delivery_address']);
});

test('order details and timeline endpoint returns order data and status logs', function () {
    // Create order
    $orderRes = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', [
        'source' => 'WHATSAPP',
        'external_ref' => 'WA-7788',
        'customer_name' => 'Maryam Al-Balushi',
        'customer_phone' => '+968 9444 5555',
        'delivery_method' => 'PICKUP',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'ECOM-BREAD-01', 'quantity' => 2],
        ],
    ]);
    $orderRes->assertStatus(201);
    $orderNo = $orderRes->json('order_no');

    // Retrieve via GET /orders/{order_no}
    $showRes = $this->withHeaders($this->authHeaders)->getJson("/api/v1/ecommerce/orders/{$orderNo}");
    $showRes->assertStatus(200);

    expect($showRes->json('order_no'))->toBe($orderNo);
    expect($showRes->json('status'))->toBe('NEW');
    expect($showRes->json('status_label'))->toBe('New');
    expect($showRes->json('customer.name'))->toBe('Maryam Al-Balushi');
    expect($showRes->json('timeline'))->toHaveCount(1);
    expect($showRes->json('timeline.0.to_status'))->toBe('NEW');

    // Cancel order
    $cancelRes = $this->withHeaders($this->authHeaders)->postJson("/api/v1/ecommerce/orders/{$orderNo}/cancel", [
        'reason' => 'Changed order to tomorrow',
    ]);
    $cancelRes->assertStatus(200);
    expect($cancelRes->json('status'))->toBe('CANCELLED');
    expect($cancelRes->json('cancel_reason'))->toBe('Changed order to tomorrow');

    // Re-check timeline now has 2 entries
    $showRes2 = $this->withHeaders($this->authHeaders)->getJson("/api/v1/ecommerce/orders/{$orderNo}");
    expect($showRes2->json('timeline'))->toHaveCount(2);
    expect($showRes2->json('timeline.1.to_status'))->toBe('CANCELLED');
});

test('products feed only lists ecommerce sellable products and excludes liquor and non-ecommerce', function () {
    $response = $this->withHeaders($this->authHeaders)->getJson('/api/v1/ecommerce/products');
    $response->assertStatus(200);

    $skus = collect($response->json('data'))->pluck('sku');

    // Bread and Juice are sellable on ecommerce
    expect($skus)->toContain('ECOM-BREAD-01');
    expect($skus)->toContain('ECOM-JUICE-01');

    // Tool (non-ecommerce category) and Liquor (requires permit) MUST NOT appear
    expect($skus)->not->toContain('ECOM-TOOL-01');
    expect($skus)->not->toContain('ECOM-LIQ-01');

    // Juice stock must reflect only sellable duty-paid retail stock (10), not bonded (500)
    $juice = collect($response->json('data'))->firstWhere('sku', 'ECOM-JUICE-01');
    expect((float) $juice['available_qty'])->toEqual(10.0);
});

test('ApiKeyManagement livewire screen generates plain key once, stores hash, and revoke blocks access', function () {
    $this->actingAs($this->admin);

    $test = Livewire::test(ApiKeyManagement::class)
        ->assertSee('E-Commerce API Keys')
        ->set('keyName', 'Mobile App Client')
        ->call('generateKey')
        ->assertSet('showPlainKeyModal', true);

    $plainKey = $test->get('generatedPlainKey');
    expect($plainKey)->toBeString();
    expect(strlen($plainKey))->toBe(40);

    // Verify key in DB
    $createdKey = EcommerceApiKey::where('key_name', 'Mobile App Client')->first();
    expect($createdKey)->not->toBeNull();
    expect($createdKey->key_prefix)->toBe(substr($plainKey, 0, 8));
    expect($createdKey->key_hash)->toBe(hash('sha256', $plainKey));
    expect($createdKey->is_active)->toBeTrue();

    // Call API with this newly created key -> 200 OK
    $res = $this->withHeaders(['Authorization' => "Bearer {$plainKey}"])
        ->getJson('/api/v1/ecommerce/products');
    $res->assertStatus(200);

    // Revoke the key via Livewire
    Livewire::actingAs($this->admin)->test(ApiKeyManagement::class)
        ->call('toggleStatus', $createdKey->api_key_id);

    $createdKey->refresh();
    expect($createdKey->is_active)->toBeFalse();

    // Now calling API with the revoked key must return 401
    $resRevoked = $this->withHeaders(['Authorization' => "Bearer {$plainKey}"])
        ->getJson('/api/v1/ecommerce/products');
    $resRevoked->assertStatus(401);
});

test('api order creation ignores customer_id and staff-only fields', function () {
    $payload = [
        'source' => 'WEB',
        'external_ref' => 'ORDER-STAFF-IGNORE',
        'customer_name' => 'Salim Al-Busaidi',
        'customer_phone' => '+968 9123 9999',
        'customer_id' => 999,
        'fulfilment_branch_id' => 888,
        'fulfilment_warehouse_id' => 777,
        'created_by' => 555,
        'delivery_method' => 'PICKUP',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'ECOM-BREAD-01', 'quantity' => 1],
        ],
    ];

    $response = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', $payload);
    $response->assertStatus(201);

    $order = OnlineOrder::where('external_ref', 'ORDER-STAFF-IGNORE')->firstOrFail();
    expect($order->customer_id)->toBeNull();
    expect($order->fulfilment_branch_id)->toBeNull();
    expect($order->fulfilment_warehouse_id)->toBeNull();
    expect($order->created_by)->toBeNull();
    expect($order->api_key_id)->toBe($this->apiKey->api_key_id);
});

test('api key cannot view or cancel another keys order', function () {
    // 1. Create order with primary key
    $payload = [
        'source' => 'WEB',
        'external_ref' => 'ORDER-KEY1',
        'customer_name' => 'Key One Customer',
        'customer_phone' => '+968 9111 0000',
        'delivery_method' => 'PICKUP',
        'payment_method' => 'COD',
        'items' => [
            ['sku_code' => 'ECOM-BREAD-01', 'quantity' => 1],
        ],
    ];

    $createRes = $this->withHeaders($this->authHeaders)->postJson('/api/v1/ecommerce/orders', $payload);
    $createRes->assertStatus(201);
    $orderNo = $createRes->json('order_no');

    // 2. Create second API key
    $secondPlainKey = Str::random(40);
    $secondApiKey = EcommerceApiKey::create([
        'key_name' => 'Secondary Partner Store',
        'key_prefix' => substr($secondPlainKey, 0, 8),
        'key_hash' => hash('sha256', $secondPlainKey),
        'is_active' => true,
        'created_by' => $this->admin->user_id,
    ]);
    $secondHeaders = [
        'Authorization' => "Bearer {$secondPlainKey}",
        'Accept' => 'application/json',
    ];

    // 3. Second key tries to GET the order -> 404
    $showRes = $this->withHeaders($secondHeaders)->getJson("/api/v1/ecommerce/orders/{$orderNo}");
    $showRes->assertStatus(404);

    // 4. Second key tries to cancel the order -> 404
    $cancelRes = $this->withHeaders($secondHeaders)->postJson("/api/v1/ecommerce/orders/{$orderNo}/cancel", [
        'reason' => 'Unauthorized cancellation',
    ]);
    $cancelRes->assertStatus(404);

    // Verify order was NOT cancelled
    $order = OnlineOrder::where('order_no', $orderNo)->firstOrFail();
    expect($order->status)->toBe('NEW');
});

test('product feed handles 200 products with small query count and pagination of 50', function () {
    // Create 200 products in ecomCat
    for ($i = 1; $i <= 200; $i++) {
        $sku = sprintf('BULK-ECOM-%03d', $i);
        Product::create([
            'sku_code' => $sku,
            'product_name' => "Bulk Product {$i}",
            'category_id' => $this->ecomCat->category_id,
            'base_uom_id' => $this->uomPiece->uom_id,
            'tax_rate_id' => $this->vatFive->tax_rate_id,
            'selling_price' => 1.000 + ($i * 0.1),
            'is_active' => true,
            'is_stock_item' => true,
        ]);
    }

    // Enable query log to count queries
    DB::enableQueryLog();

    $response = $this->withHeaders($this->authHeaders)->getJson('/api/v1/ecommerce/products');
    $response->assertStatus(200);

    $queries = DB::getQueryLog();
    // Query count: auth check + count(*) + products select + eager loads (category, taxRate, pricingTiers) + 1 grouped stock query <= 10
    expect(count($queries))->toBeLessThan(10);

    $json = $response->json();
    expect($json['success'])->toBeTrue();
    expect($json['meta']['per_page'])->toBe(50);
    expect($json['meta']['current_page'])->toBe(1);
    // Total should include 200 bulk products + 2 original (bread & juice) = 202
    expect($json['meta']['total'])->toBe(202);
    expect($json['meta']['last_page'])->toBe(5);
    expect($json['data'])->toHaveCount(50);

    DB::disableQueryLog();
});
