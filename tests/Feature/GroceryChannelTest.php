<?php

use App\Livewire\BranchOperations\BranchManagement;
use App\Livewire\BranchOperations\CounterManagement;
use App\Livewire\MasterData\CategoryChannelSettings;
use App\Livewire\System\WarehouseManagement;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PosCheckoutService;
use App\Services\ShiftService;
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

    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
    if (! $this->admin->hasRole('Cashier')) {
        $this->admin->roles()->attach($cashierRole->role_id);
    }
});

test('category flags and inheritance work as expected and can be toggled via Livewire', function () {
    $parent = ProductCategory::create([
        'category_code' => 'CAT-FOOD',
        'category_name' => 'Packaged Food',
        'is_active' => true,
        'grocery_allowed' => true,
        'ecommerce_allowed' => false,
    ]);

    $child = ProductCategory::create([
        'category_code' => 'CAT-SNACKS',
        'category_name' => 'Snacks & Biscuits',
        'parent_category_id' => $parent->category_id,
        'is_active' => true,
        'grocery_allowed' => false,
        'ecommerce_allowed' => true,
    ]);

    // Parent assertions
    expect($parent->isGroceryAllowed())->toBeTrue();
    expect($parent->isEcommerceAllowed())->toBeFalse();

    // Child inherits grocery_allowed from parent when its own is false
    expect($child->grocery_allowed)->toBeFalse();
    expect($child->isGroceryAllowed())->toBeTrue();

    // Child own ecommerce_allowed is true
    expect($child->ecommerce_allowed)->toBeTrue();
    expect($child->isEcommerceAllowed())->toBeTrue();

    // Livewire toggleGrocery
    Livewire::actingAs($this->admin)
        ->test(CategoryChannelSettings::class)
        ->assertSee('Category Channel Settings')
        ->assertSee('Packaged Food')
        ->assertSee('Snacks & Biscuits')
        ->call('toggleGrocery', $child->category_id);

    $child->refresh();
    expect($child->grocery_allowed)->toBeTrue();

    // Check AuditLog
    expect(AuditLog::where('record_table', 'product_categories')
        ->where('record_id', $child->category_id)
        ->where('action', 'UPDATE')
        ->exists())->toBeTrue();

    // Toggle ecommerce on parent
    Livewire::actingAs($this->admin)
        ->test(CategoryChannelSettings::class)
        ->call('toggleEcommerce', $parent->category_id);

    $parent->refresh();
    expect($parent->ecommerce_allowed)->toBeTrue();
});

test('category and product helper methods resolve channels and permit restrictions correctly', function () {
    $groceryCat = ProductCategory::create([
        'category_code' => 'CAT-BEV-NON',
        'category_name' => 'Soft Drinks & Juices',
        'is_active' => true,
        'grocery_allowed' => true,
        'ecommerce_allowed' => true,
    ]);

    $liquorCat = ProductCategory::create([
        'category_code' => 'CAT-BEER-PERMIT',
        'category_name' => 'Beer',
        'is_active' => true,
        'grocery_allowed' => true, // Flag enabled on category, but permit restricted on product
        'ecommerce_allowed' => true,
    ]);

    $uom = Uom::firstOrCreate(['uom_code' => 'NOS'], ['uom_name' => 'Numbers', 'is_active' => true]);

    $nonPermitProduct = Product::create([
        'sku_code' => 'SKU-COCA-330',
        'product_name' => 'Coca Cola Can 330ml',
        'category_id' => $groceryCat->category_id,
        'base_uom_id' => $uom->uom_id,
        'is_permit_required' => false,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    $permitProduct = Product::create([
        'sku_code' => 'SKU-BEER-PERM-01',
        'product_name' => 'Imported Beer 330ml',
        'category_id' => $liquorCat->category_id,
        'base_uom_id' => $uom->uom_id,
        'is_permit_required' => true,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    // Helpers on ProductCategory
    expect($groceryCat->isGroceryAllowed())->toBeTrue();
    expect($groceryCat->isEcommerceAllowed())->toBeTrue();

    // Helpers on Product: non-permit grocery product is sellable
    expect($nonPermitProduct->requiresPermit())->toBeFalse();
    expect($nonPermitProduct->isGrocerySellable())->toBeTrue();
    expect($nonPermitProduct->isEcommerceSellable())->toBeTrue();

    // Permit-controlled products are NEVER grocery or ecommerce sellable
    expect($permitProduct->requiresPermit())->toBeTrue();
    expect($permitProduct->isGrocerySellable())->toBeFalse();
    expect($permitProduct->isEcommerceSellable())->toBeFalse();
});

test('grocery counter is allowed only in grocery and mixed branches', function () {
    $groceryBranch = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-GROC-01',
        'branch_name' => 'Al Khuwair Grocery Supermarket',
        'branch_type' => 'GROCERY',
        'is_active' => true,
    ]);

    $mixedBranch = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-MIX-01',
        'branch_name' => 'Muscat Central Mixed Hypermarket',
        'branch_type' => 'MIXED',
        'is_active' => true,
    ]);

    $retailBranch = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-RET-ONLY',
        'branch_name' => 'Qurum Boutique Retail Store',
        'branch_type' => 'RETAIL',
        'is_active' => true,
    ]);

    // 1. GROCERY counter on GROCERY branch -> OK
    Livewire::actingAs($this->admin)
        ->test(CounterManagement::class)
        ->call('openCreateModal')
        ->set('counter_code', 'CNT-GROC-01')
        ->set('counter_name', 'Grocery Checkout 1')
        ->set('branch_id', $groceryBranch->branch_id)
        ->set('sales_channel', 'GROCERY')
        ->call('saveCounter')
        ->assertHasNoErrors();

    expect(Counter::where('counter_code', 'CNT-GROC-01')->where('sales_channel', 'GROCERY')->exists())->toBeTrue();

    // 2. GROCERY counter on MIXED branch -> OK
    Livewire::actingAs($this->admin)
        ->test(CounterManagement::class)
        ->call('openCreateModal')
        ->set('counter_code', 'CNT-MIX-GROC-01')
        ->set('counter_name', 'Mixed Grocery Checkout')
        ->set('branch_id', $mixedBranch->branch_id)
        ->set('sales_channel', 'GROCERY')
        ->call('saveCounter')
        ->assertHasNoErrors();

    expect(Counter::where('counter_code', 'CNT-MIX-GROC-01')->exists())->toBeTrue();

    // 3. GROCERY counter on RETAIL-only branch -> REJECTED
    Livewire::actingAs($this->admin)
        ->test(CounterManagement::class)
        ->call('openCreateModal')
        ->set('counter_code', 'CNT-RET-FAIL')
        ->set('counter_name', 'Invalid Grocery on Retail')
        ->set('branch_id', $retailBranch->branch_id)
        ->set('sales_channel', 'GROCERY')
        ->call('saveCounter')
        ->assertHasErrors(['sales_channel']);

    expect(Counter::where('counter_code', 'CNT-RET-FAIL')->exists())->toBeFalse();
});

test('retail counter is rejected in a grocery-only branch', function () {
    $groceryBranch = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-GROC-02',
        'branch_name' => 'Mabela Express Grocery',
        'branch_type' => 'GROCERY',
        'is_active' => true,
    ]);

    Livewire::actingAs($this->admin)
        ->test(CounterManagement::class)
        ->call('openCreateModal')
        ->set('counter_code', 'CNT-RET-ON-GROC')
        ->set('counter_name', 'Invalid Retail Counter')
        ->set('branch_id', $groceryBranch->branch_id)
        ->set('sales_channel', 'RETAIL')
        ->call('saveCounter')
        ->assertHasErrors(['sales_channel']);

    expect(Counter::where('counter_code', 'CNT-RET-ON-GROC')->exists())->toBeFalse();
});

test('cashier shift can be opened on a grocery counter', function () {
    $groceryBranch = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-GROC-03',
        'branch_name' => 'Barka Grocery Shop',
        'branch_type' => 'GROCERY',
        'is_active' => true,
    ]);

    $counter = Counter::create([
        'branch_id' => $groceryBranch->branch_id,
        'counter_code' => 'CNT-BARKA-01',
        'counter_name' => 'Barka Checkout 01',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    $shiftService = app(ShiftService::class);
    $shift = $shiftService->open($this->admin, $counter->counter_id, 25.000);

    expect($shift)->toBeInstanceOf(CashierShift::class);
    expect($shift->status)->toBe('OPEN');
    expect($shift->counter_id)->toBe($counter->counter_id);
    expect($shift->branch_id)->toBe($groceryBranch->branch_id);
    expect((float) $shift->opening_float)->toBe(25.0);

    // Opening second shift on same counter must throw exception
    expect(fn () => $shiftService->open($this->admin, $counter->counter_id, 10.000))
        ->toThrow(Exception::class);
});

test('resolveSaleWarehouse prefers the matching channel warehouse', function () {
    $mixedBranch = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-SOH-MIX',
        'branch_name' => 'Sohar Multi Channel Facility',
        'branch_type' => 'MIXED',
        'is_active' => true,
    ]);

    $retailWarehouse = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $mixedBranch->branch_id,
        'warehouse_code' => 'WH-SOH-RET',
        'warehouse_name' => 'Sohar Retail Floor Warehouse',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $groceryWarehouse = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $mixedBranch->branch_id,
        'warehouse_code' => 'WH-SOH-GROC',
        'warehouse_name' => 'Sohar Grocery Store Warehouse',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    $retailCounter = Counter::create([
        'branch_id' => $mixedBranch->branch_id,
        'counter_code' => 'CNT-SOH-RET-01',
        'counter_name' => 'Sohar Retail Counter 1',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $groceryCounter = Counter::create([
        'branch_id' => $mixedBranch->branch_id,
        'counter_code' => 'CNT-SOH-GROC-01',
        'counter_name' => 'Sohar Grocery Counter 1',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    $checkoutService = app(PosCheckoutService::class);

    // Retail counter resolves Retail warehouse
    $resolvedRetail = $checkoutService->resolveSaleWarehouse($retailCounter);
    expect($resolvedRetail->warehouse_id)->toBe($retailWarehouse->warehouse_id);
    expect($resolvedRetail->sales_channel)->toBe('RETAIL');

    // Grocery counter resolves Grocery warehouse
    $resolvedGrocery = $checkoutService->resolveSaleWarehouse($groceryCounter);
    expect($resolvedGrocery->warehouse_id)->toBe($groceryWarehouse->warehouse_id);
    expect($resolvedGrocery->sales_channel)->toBe('GROCERY');

    // Scope check on Warehouse and Counter models
    expect(Warehouse::grocery()->where('warehouse_id', $groceryWarehouse->warehouse_id)->exists())->toBeTrue();
    expect(Counter::grocery()->where('counter_id', $groceryCounter->counter_id)->exists())->toBeTrue();
});

test('a counter mapped to a WHOLESALE warehouse is ignored and falls through to matching channel warehouse', function () {
    $branch = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-TEST-WH1',
        'branch_name' => 'Wholesale Mapping Test Facility',
        'branch_type' => 'MIXED',
        'is_active' => true,
    ]);

    $retailWarehouse = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-TEST-RET-01',
        'warehouse_name' => 'Test Retail Floor',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $wholesaleWarehouse = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-TEST-WHS-01',
        'warehouse_name' => 'Test Wholesale Depot',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'WHOLESALE',
        'is_active' => true,
    ]);

    $counter = Counter::create([
        'branch_id' => $branch->branch_id,
        'counter_code' => 'CNT-TEST-RET-WHS',
        'counter_name' => 'Retail Counter Mapped to Wholesale',
        'sales_channel' => 'RETAIL',
        'warehouse_id' => $wholesaleWarehouse->warehouse_id,
        'is_active' => true,
    ]);

    $checkoutService = app(PosCheckoutService::class);
    $resolved = $checkoutService->resolveSaleWarehouse($counter);

    expect($resolved)->not->toBeNull();
    expect($resolved->warehouse_id)->not->toBe($wholesaleWarehouse->warehouse_id);
    expect($resolved->warehouse_id)->toBe($retailWarehouse->warehouse_id);
    expect($resolved->sales_channel)->toBe('RETAIL');
});

test('a counter mapped to a bonded warehouse is ignored and falls through to matching channel warehouse', function () {
    $branch = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-TEST-BOND',
        'branch_name' => 'Bonded Mapping Test Facility',
        'branch_type' => 'MIXED',
        'is_active' => true,
    ]);

    $retailWarehouse = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-TEST-RET-02',
        'warehouse_name' => 'Test Retail Floor 2',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $bondedWarehouse = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-TEST-BOND-01',
        'warehouse_name' => 'Test Bonded Warehouse',
        'warehouse_type' => 'DUTY_FREE_BONDED',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $counter = Counter::create([
        'branch_id' => $branch->branch_id,
        'counter_code' => 'CNT-TEST-RET-BOND',
        'counter_name' => 'Retail Counter Mapped to Bonded',
        'sales_channel' => 'RETAIL',
        'warehouse_id' => $bondedWarehouse->warehouse_id,
        'is_active' => true,
    ]);

    $checkoutService = app(PosCheckoutService::class);
    $resolved = $checkoutService->resolveSaleWarehouse($counter);

    expect($resolved)->not->toBeNull();
    expect($resolved->warehouse_id)->not->toBe($bondedWarehouse->warehouse_id);
    expect($resolved->warehouse_type)->not->toBe('DUTY_FREE_BONDED');
    expect($resolved->warehouse_id)->toBe($retailWarehouse->warehouse_id);
    expect($resolved->sales_channel)->toBe('RETAIL');
});

test('a grocery counter mapped to a matching GROCERY warehouse in another branch of the same company still resolves to it', function () {
    $branchA = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-TEST-GRC-A',
        'branch_name' => 'Grocery Branch A',
        'branch_type' => 'GROCERY',
        'is_active' => true,
    ]);

    $branchB = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-TEST-GRC-B',
        'branch_name' => 'Grocery Branch B',
        'branch_type' => 'GROCERY',
        'is_active' => true,
    ]);

    $warehouseA = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $branchA->branch_id,
        'warehouse_code' => 'WH-TEST-GRC-A',
        'warehouse_name' => 'Branch A Grocery Warehouse',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    $warehouseB = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $branchB->branch_id,
        'warehouse_code' => 'WH-TEST-GRC-B',
        'warehouse_name' => 'Branch B Grocery Central Warehouse',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    // Counter belongs to Branch A, but explicitly mapped to Warehouse in Branch B
    $groceryCounter = Counter::create([
        'branch_id' => $branchA->branch_id,
        'counter_code' => 'CNT-TEST-GRC-CROSS',
        'counter_name' => 'Grocery Counter Cross Branch Mapped',
        'sales_channel' => 'GROCERY',
        'warehouse_id' => $warehouseB->warehouse_id,
        'is_active' => true,
    ]);

    $checkoutService = app(PosCheckoutService::class);
    $resolved = $checkoutService->resolveSaleWarehouse($groceryCounter);

    expect($resolved)->not->toBeNull();
    expect($resolved->warehouse_id)->toBe($warehouseB->warehouse_id);
    expect($resolved->branch_id)->toBe($branchB->branch_id);
    expect($resolved->branch_id)->not->toBe($groceryCounter->branch_id);
    expect($resolved->sales_channel)->toBe('GROCERY');
});

test('a retail counter can never end up with a GROCERY or WHOLESALE warehouse', function () {
    $branch = Branch::create([
        'company_id' => 1,
        'branch_code' => 'BR-TEST-RET-ISO',
        'branch_name' => 'Retail Channel Isolation Facility',
        'branch_type' => 'MIXED',
        'is_active' => true,
    ]);

    $retailWh = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-TEST-RET-ISO',
        'warehouse_name' => 'Retail Floor Warehouse',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $groceryWh = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-TEST-GRC-ISO',
        'warehouse_name' => 'Grocery Floor Warehouse',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    $wholesaleWh = Warehouse::create([
        'company_id' => 1,
        'branch_id' => $branch->branch_id,
        'warehouse_code' => 'WH-TEST-WHS-ISO',
        'warehouse_name' => 'Wholesale Depot',
        'warehouse_type' => 'MAIN',
        'sales_channel' => 'WHOLESALE',
        'is_active' => true,
    ]);

    $checkoutService = app(PosCheckoutService::class);

    // Case A: Unmapped retail counter in mixed branch
    $unmappedCounter = Counter::create([
        'branch_id' => $branch->branch_id,
        'counter_code' => 'CNT-RET-UNMAPPED',
        'counter_name' => 'Unmapped Retail Counter',
        'sales_channel' => 'RETAIL',
        'warehouse_id' => null,
        'is_active' => true,
    ]);
    $resA = $checkoutService->resolveSaleWarehouse($unmappedCounter);
    expect($resA->sales_channel)->toBe('RETAIL');
    expect($resA->sales_channel)->not->toBe('GROCERY');
    expect($resA->sales_channel)->not->toBe('WHOLESALE');
    expect($resA->warehouse_id)->toBe($retailWh->warehouse_id);

    // Case B: Retail counter explicitly mis-mapped to a GROCERY warehouse
    $mappedToGrocery = Counter::create([
        'branch_id' => $branch->branch_id,
        'counter_code' => 'CNT-RET-MIS-GRC',
        'counter_name' => 'Retail Counter Mis-mapped to Grocery',
        'sales_channel' => 'RETAIL',
        'warehouse_id' => $groceryWh->warehouse_id,
        'is_active' => true,
    ]);
    $resB = $checkoutService->resolveSaleWarehouse($mappedToGrocery);
    expect($resB->sales_channel)->toBe('RETAIL');
    expect($resB->sales_channel)->not->toBe('GROCERY');
    expect($resB->sales_channel)->not->toBe('WHOLESALE');
    expect($resB->warehouse_id)->toBe($retailWh->warehouse_id);

    // Case C: Retail counter explicitly mis-mapped to a WHOLESALE warehouse
    $mappedToWholesale = Counter::create([
        'branch_id' => $branch->branch_id,
        'counter_code' => 'CNT-RET-MIS-WHS',
        'counter_name' => 'Retail Counter Mis-mapped to Wholesale',
        'sales_channel' => 'RETAIL',
        'warehouse_id' => $wholesaleWh->warehouse_id,
        'is_active' => true,
    ]);
    $resC = $checkoutService->resolveSaleWarehouse($mappedToWholesale);
    expect($resC->sales_channel)->toBe('RETAIL');
    expect($resC->sales_channel)->not->toBe('GROCERY');
    expect($resC->sales_channel)->not->toBe('WHOLESALE');
    expect($resC->warehouse_id)->toBe($retailWh->warehouse_id);
});
