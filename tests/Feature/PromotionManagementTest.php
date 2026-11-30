<?php

use App\Livewire\Promotions\PromotionManagement;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->superAdmin = User::where('username', 'admin')->first();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->superAdmin->hasRole('Super Admin')) {
        $this->superAdmin->roles()->attach($superAdminRole->role_id);
    }
    $this->superAdmin->load('roles.permissions');
});

test('user without permission cannot open promotions route', function () {
    // Regular user without Promotions & Expiry Management permission
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('promotions.index'))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($user)
        ->getJson(route('promotions.index'))
        ->assertForbidden();

    Livewire::actingAs($user)
        ->test(PromotionManagement::class)
        ->assertForbidden();
});

test('super admin can open promotions route and view table', function () {
    $this->actingAs($this->superAdmin)
        ->get(route('promotions.index'))
        ->assertOk()
        ->assertSee('Promotions Master')
        ->assertSee('Retail POS promotional rules');
});

test('can create a PERCENT_OFF promotion with targets', function () {
    $category = ProductCategory::firstOrCreate(
        ['category_name' => 'Spirits'],
        ['category_code' => 'CAT-SP', 'is_active' => true]
    );

    $this->actingAs($this->superAdmin);

    Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->set('promo_code', 'PROMO-PCT-10')
        ->set('promo_name', '10% off Spirits')
        ->set('promo_type', 'PERCENT_OFF')
        ->set('discount_value', 10.00)
        ->set('min_quantity', 1)
        ->set('starts_on', now()->toDateString())
        ->set('target_items', [
            [
                'target_type' => 'CATEGORY',
                'product_id' => null,
                'category_id' => $category->category_id,
                'brand_id' => null,
                'quantity' => 1,
            ],
        ])
        ->call('savePromotion')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $promotion = Promotion::where('promo_code', 'PROMO-PCT-10')->first();
    expect($promotion)->not->toBeNull()
        ->and($promotion->promo_type)->toBe('PERCENT_OFF')
        ->and((float)$promotion->discount_value)->toBe(10.0)
        ->and($promotion->items()->count())->toBe(1)
        ->and($promotion->items()->first()->role)->toBe('TARGET')
        ->and($promotion->items()->first()->category_id)->toBe($category->category_id);
});

test('can create an AMOUNT_OFF promotion', function () {
    $this->actingAs($this->superAdmin);

    Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->set('promo_code', 'PROMO-AMT-500')
        ->set('promo_name', 'OMR 0.500 off all products')
        ->set('promo_type', 'AMOUNT_OFF')
        ->set('discount_value', 0.500)
        ->set('min_quantity', 2)
        ->set('starts_on', now()->toDateString())
        ->call('savePromotion')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $promotion = Promotion::where('promo_code', 'PROMO-AMT-500')->first();
    expect($promotion)->not->toBeNull()
        ->and($promotion->promo_type)->toBe('AMOUNT_OFF')
        ->and((float)$promotion->discount_value)->toBe(0.5)
        ->and((float)$promotion->min_quantity)->toBe(2.0);
});

test('can create a BUY_X_GET_Y promotion with buy and get items', function () {
    $product = Product::where('is_active', true)->firstOrFail();

    $this->actingAs($this->superAdmin);

    Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->set('promo_code', 'PROMO-BOGO-HEIN')
        ->set('promo_name', 'Buy 6 Heineken, get 1 free')
        ->set('promo_type', 'BUY_X_GET_Y')
        ->set('starts_on', now()->toDateString())
        ->set('buy_items', [
            ['buy_type' => 'PRODUCT', 'product_id' => $product->product_id, 'category_id' => null, 'quantity' => 6],
        ])
        ->set('get_items', [
            ['product_id' => $product->product_id, 'quantity' => 1],
        ])
        ->set('repeatable', true)
        ->call('savePromotion')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $promotion = Promotion::where('promo_code', 'PROMO-BOGO-HEIN')->first();
    expect($promotion)->not->toBeNull()
        ->and($promotion->promo_type)->toBe('BUY_X_GET_Y')
        ->and($promotion->repeatable)->toBeTrue()
        ->and($promotion->buyItems()->count())->toBe(1)
        ->and((float)$promotion->buyItems()->first()->quantity)->toBe(6.0)
        ->and($promotion->getItems()->count())->toBe(1)
        ->and((float)$promotion->getItems()->first()->quantity)->toBe(1.0);
});

test('can create a BUNDLE_PRICE promotion with bundle items', function () {
    $products = Product::where('is_active', true)->take(3)->get();
    expect($products->count())->toBeGreaterThanOrEqual(1);

    $bundleItems = $products->map(fn($p) => [
        'product_id' => $p->product_id,
        'quantity' => 1,
    ])->toArray();

    $this->actingAs($this->superAdmin);

    Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->set('promo_code', 'PROMO-BUNDLE-PARTY')
        ->set('promo_name', 'Party Bundle Package')
        ->set('promo_type', 'BUNDLE_PRICE')
        ->set('bundle_price', 25.000)
        ->set('starts_on', now()->toDateString())
        ->set('bundle_items', $bundleItems)
        ->call('savePromotion')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $promotion = Promotion::where('promo_code', 'PROMO-BUNDLE-PARTY')->first();
    expect($promotion)->not->toBeNull()
        ->and($promotion->promo_type)->toBe('BUNDLE_PRICE')
        ->and((float)$promotion->bundle_price)->toBe(25.0)
        ->and($promotion->bundleItems()->count())->toBe($products->count());
});

test('validation errors on invalid promotion inputs', function () {
    $this->actingAs($this->superAdmin);

    // 1. ends_on before starts_on
    Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->set('promo_code', 'PROMO-INVALID-DATE')
        ->set('promo_name', 'Invalid Dates')
        ->set('promo_type', 'PERCENT_OFF')
        ->set('discount_value', 10)
        ->set('starts_on', '2026-11-20')
        ->set('ends_on', '2026-11-10')
        ->call('savePromotion')
        ->assertHasErrors(['ends_on']);

    // 2. percent > 100 or <= 0
    Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->set('promo_code', 'PROMO-INVALID-PCT')
        ->set('promo_name', 'Invalid Percent')
        ->set('promo_type', 'PERCENT_OFF')
        ->set('discount_value', 150)
        ->call('savePromotion')
        ->assertHasErrors(['discount_value']);

    // 3. bundle without items
    Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->set('promo_code', 'PROMO-EMPTY-BUNDLE')
        ->set('promo_name', 'Empty Bundle')
        ->set('promo_type', 'BUNDLE_PRICE')
        ->set('bundle_price', 25.000)
        ->set('bundle_items', [])
        ->call('savePromotion')
        ->assertHasErrors(['bundle_items']);

    // 4. BUY_X_GET_Y with GET quantity <= 0
    $product = Product::where('is_active', true)->firstOrFail();
    Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->set('promo_code', 'PROMO-INVALID-GET')
        ->set('promo_name', 'Invalid Get')
        ->set('promo_type', 'BUY_X_GET_Y')
        ->set('buy_items', [
            ['buy_type' => 'PRODUCT', 'product_id' => $product->product_id, 'quantity' => 1],
        ])
        ->set('get_items', [
            ['product_id' => $product->product_id, 'quantity' => 0],
        ])
        ->call('savePromotion')
        ->assertHasErrors(['get_items.0.quantity']);
});

test('rule summary text matches expected output for all types', function () {
    $product = Product::where('is_active', true)->firstOrFail();
    $category = ProductCategory::firstOrCreate(
        ['category_name' => 'Spirits'],
        ['category_code' => 'CAT-SP2', 'is_active' => true]
    );

    // 1. PERCENT_OFF: "10% off Spirits"
    $pctPromo = Promotion::create([
        'promo_code' => 'TEST-PCT-SUM',
        'promo_name' => 'Spirits Special',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10.000,
        'starts_on' => now()->toDateString(),
    ]);
    $pctPromo->items()->create([
        'role' => 'TARGET',
        'category_id' => $category->category_id,
        'quantity' => 1,
    ]);
    expect($pctPromo->rule_summary)->toBe('10% off Spirits');

    // 2. BUY_X_GET_Y: "Buy 6 Heineken 330ml, get 1 free"
    $product->update(['product_name' => 'Heineken 330ml']);
    $bogoPromo = Promotion::create([
        'promo_code' => 'TEST-BOGO-SUM',
        'promo_name' => 'Heineken Offer',
        'promo_type' => 'BUY_X_GET_Y',
        'starts_on' => now()->toDateString(),
    ]);
    $bogoPromo->items()->create([
        'role' => 'BUY',
        'product_id' => $product->product_id,
        'quantity' => 6,
    ]);
    $bogoPromo->items()->create([
        'role' => 'GET',
        'product_id' => $product->product_id,
        'quantity' => 1,
    ]);
    expect($bogoPromo->rule_summary)->toBe('Buy 6 Heineken 330ml, get 1 free');

    // 3. BUNDLE_PRICE: "Bundle of 3 items for OMR 25.000"
    $bundlePromo = Promotion::create([
        'promo_code' => 'TEST-BDL-SUM',
        'promo_name' => 'Party Set',
        'promo_type' => 'BUNDLE_PRICE',
        'bundle_price' => 25.000,
        'starts_on' => now()->toDateString(),
    ]);
    for ($i = 0; $i < 3; $i++) {
        $bundlePromo->items()->create([
            'role' => 'BUNDLE_ITEM',
            'product_id' => $product->product_id,
            'quantity' => 1,
        ]);
    }
    expect($bundlePromo->rule_summary)->toBe('Bundle of 3 items for OMR 25.000');
});

test('status computation by date correctly reflects lifecycle', function () {
    $today = now()->toDateString();
    $yesterday = now()->subDays(2)->toDateString();
    $tomorrow = now()->addDays(2)->toDateString();

    // 1. Inactive
    $promoInactive = Promotion::create([
        'promo_code' => 'ST-INACTIVE',
        'promo_name' => 'Inactive Promo',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10,
        'starts_on' => $today,
        'is_active' => false,
    ]);
    expect($promoInactive->computed_status)->toBe('Inactive');

    // 2. Scheduled (starts in future)
    $promoScheduled = Promotion::create([
        'promo_code' => 'ST-SCHEDULED',
        'promo_name' => 'Scheduled Promo',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10,
        'starts_on' => $tomorrow,
        'is_active' => true,
    ]);
    expect($promoScheduled->computed_status)->toBe('Scheduled');

    // 3. Expired (ends in past)
    $promoExpired = Promotion::create([
        'promo_code' => 'ST-EXPIRED',
        'promo_name' => 'Expired Promo',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10,
        'starts_on' => now()->subDays(10)->toDateString(),
        'ends_on' => $yesterday,
        'is_active' => true,
    ]);
    expect($promoExpired->computed_status)->toBe('Expired');

    // 4. Active now (starts today or past, ends in future or null)
    $promoActive = Promotion::create([
        'promo_code' => 'ST-ACTIVE',
        'promo_name' => 'Active Promo',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10,
        'starts_on' => $today,
        'ends_on' => $tomorrow,
        'is_active' => true,
    ]);
    expect($promoActive->computed_status)->toBe('Active now');
});

test('can activate and deactivate a promotion', function () {
    $promo = Promotion::create([
        'promo_code' => 'PROMO-TOGGLE',
        'promo_name' => 'Toggle Promo',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 5,
        'starts_on' => now()->toDateString(),
        'is_active' => true,
    ]);

    $this->actingAs($this->superAdmin);

    Livewire::test(PromotionManagement::class)
        ->call('toggleActive', $promo->promotion_id);

    expect($promo->fresh()->is_active)->toBeFalse();

    Livewire::test(PromotionManagement::class)
        ->call('toggleActive', $promo->promotion_id);

    expect($promo->fresh()->is_active)->toBeTrue();
});

test('active promotion cannot be deleted until deactivated', function () {
    $promo = Promotion::create([
        'promo_code' => 'PROMO-DEL-TEST',
        'promo_name' => 'Delete Test',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 5,
        'starts_on' => now()->toDateString(),
        'is_active' => true,
    ]);

    $this->actingAs($this->superAdmin);

    // Try deleting while active
    Livewire::test(PromotionManagement::class)
        ->call('deletePromotion', $promo->promotion_id);

    expect(Promotion::where('promo_code', 'PROMO-DEL-TEST')->exists())->toBeTrue();

    // Deactivate first
    $promo->update(['is_active' => false]);

    // Now delete succeeds
    Livewire::test(PromotionManagement::class)
        ->call('deletePromotion', $promo->promotion_id);

    expect(Promotion::where('promo_code', 'PROMO-DEL-TEST')->exists())->toBeFalse();
});

test('auto generates promo code on create modal open', function () {
    $this->actingAs($this->superAdmin);

    $component = Livewire::test(PromotionManagement::class)
        ->call('openCreateModal');

    $code = $component->get('promo_code');
    expect($code)->toMatch('/^PROMO-\d{4}$/');
});

test('dynamically switches promotion type fields and initializes items in create modal', function () {
    $this->actingAs($this->superAdmin);

    $component = Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->assertSet('promo_type', 'PERCENT_OFF')
        ->set('promo_type', 'BUY_X_GET_Y');

    expect($component->get('buy_items'))->not->toBeEmpty()
        ->and($component->get('get_items'))->not->toBeEmpty();

    $component->set('promo_type', 'BUNDLE_PRICE');
    expect(count($component->get('bundle_items')))->toBeGreaterThanOrEqual(2);

    $component->set('promo_type', 'AMOUNT_OFF');
    expect((float) $component->get('discount_value'))->toBe(0.5);
});

test('dynamically switches promotion type and updates items in edit modal', function () {
    $this->actingAs($this->superAdmin);
    $product = Product::where('is_active', true)->firstOrFail();
    $freeProduct = Product::where('is_active', true)->where('product_id', '!=', $product->product_id)->first() ?? $product;

    $promo = Promotion::create([
        'promo_code' => 'EDIT-DYNAMIC-TYPE',
        'promo_name' => 'Original Percent Promo',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 10.0,
        'starts_on' => now()->toDateString(),
        'is_active' => true,
    ]);
    $promo->items()->create([
        'role' => 'TARGET',
        'product_id' => $product->product_id,
        'quantity' => 1,
    ]);

    Livewire::test(PromotionManagement::class)
        ->call('editPromotion', $promo->promotion_id)
        ->assertSet('promo_type', 'PERCENT_OFF')
        ->set('promo_type', 'BUY_X_GET_Y')
        ->set('buy_items', [
            ['buy_type' => 'PRODUCT', 'product_id' => $product->product_id, 'quantity' => 3],
        ])
        ->set('get_items', [
            ['product_id' => $freeProduct->product_id, 'quantity' => 1],
        ])
        ->call('savePromotion')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $updated = $promo->fresh();
    expect($updated->promo_type)->toBe('BUY_X_GET_Y')
        ->and($updated->items()->where('role', 'BUY')->count())->toBe(1)
        ->and($updated->items()->where('role', 'GET')->count())->toBe(1)
        ->and($updated->items()->where('role', 'TARGET')->count())->toBe(0);
});

test('supports custom dynamic promotion type creation via ADD_NEW', function () {
    $this->actingAs($this->superAdmin);

    Livewire::test(PromotionManagement::class)
        ->call('openCreateModal')
        ->set('promo_name', 'Midnight Flash Deal')
        ->set('promo_type', 'ADD_NEW')
        ->assertSet('isCustomType', true)
        ->set('custom_promo_type', 'FLASH_DEAL')
        ->set('discount_value', 15.0)
        ->set('min_quantity', 1)
        ->set('starts_on', now()->toDateString())
        ->call('savePromotion')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $promo = Promotion::where('promo_name', 'Midnight Flash Deal')->first();
    expect($promo)->not->toBeNull()
        ->and($promo->promo_type)->toBe('FLASH_DEAL');

    $dynamicTypes = Promotion::getDynamicTypes();
    expect($dynamicTypes)->toHaveKey('FLASH_DEAL');
});

test('can filter promotions by dynamic promotion type in toolbar', function () {
    $this->actingAs($this->superAdmin);

    $promoA = Promotion::create([
        'promo_code' => 'TYPE-FLT-A',
        'promo_name' => 'Percent Discount Test',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 5,
        'starts_on' => now()->toDateString(),
        'is_active' => true,
    ]);

    $promoB = Promotion::create([
        'promo_code' => 'TYPE-FLT-B',
        'promo_name' => 'Bundle Test',
        'promo_type' => 'BUNDLE_PRICE',
        'bundle_price' => 20,
        'starts_on' => now()->toDateString(),
        'is_active' => true,
    ]);

    Livewire::test(PromotionManagement::class)
        ->set('type_filter', 'BUNDLE_PRICE')
        ->assertSee('TYPE-FLT-B')
        ->assertDontSee('TYPE-FLT-A');
});
