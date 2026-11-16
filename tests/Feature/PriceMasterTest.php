<?php

use App\Livewire\MasterData\PriceMasterManagement;
use App\Livewire\Sales\Wholesale\QuotationManagement;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerPrice;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPrice;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Services\PriceMasterService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->admin = User::where('username', 'admin')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');
    $this->actingAs($this->admin);

    $this->branch = Branch::where('branch_code', 'BR-MCT')->first()
        ?? Branch::firstOrCreate(
            ['branch_code' => 'BR-MCT'],
            ['company_id' => 1, 'branch_name' => 'Muscat Branch', 'is_active' => true]
        );

    $this->uom = Uom::where('uom_code', 'BTL')->first()
        ?? Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $this->tax = TaxVatRate::where('tax_type', 'VAT')->where('is_active', true)->first()
        ?? TaxVatRate::firstOrCreate(['tax_name' => 'Standard VAT 5%'], [
            'tax_type' => 'VAT',
            'rate_percent' => 5.0,
            'effective_from' => '2021-04-16',
            'is_active' => true,
        ]);
    $this->category = ProductCategory::firstOrCreate(['category_name' => 'Spirits'], ['is_active' => true]);

    $this->product = Product::create([
        'sku_code' => 'SKU-PM-TEST-01',
        'product_name' => 'Highland Reserve 12YO',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->tax->tax_rate_id,
        'is_active' => true,
    ]);

    // Create a WHOLESALE tier for product at 15.000 OMR
    ProductPricingTier::create([
        'product_id' => $this->product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1.0,
        'unit_price' => 15.000,
        'effective_from' => '2026-01-01',
    ]);

    $this->customer = Customer::create([
        'customer_code' => 'CUST-PM-01',
        'customer_name' => 'Grand Hyatt Muscat',
        'customer_segment' => 'HORECA',
        'is_active' => true,
    ]);

    $this->supplier = Supplier::create([
        'supplier_code' => 'SUPP-PM-01',
        'supplier_name' => 'Diageo Global Supply',
        'country' => 'United Kingdom',
        'currency_code' => 'USD',
        'is_active' => true,
    ]);
});

test('customer price beats wholesale tier', function () {
    $service = app(PriceMasterService::class);
    $salesOrderService = app(SalesOrderService::class);

    // Prior to customer price: resolveWholesalePrice returns tier price (15.000)
    $priceBefore = $salesOrderService->resolveWholesalePrice($this->product->product_id, 1.0, $this->customer->customer_id);
    expect($priceBefore)->toEqual(15.000);

    // Create Customer Price at 12.000 OMR
    CustomerPrice::create([
        'customer_id' => $this->customer->customer_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 12.000,
        'min_quantity' => 1.0,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    $resolvedCustomerPrice = $service->customerPrice($this->customer->customer_id, $this->product->product_id, 1.0);
    expect($resolvedCustomerPrice)->toEqual(12.000);

    // resolveWholesalePrice with customer_id should now return 12.000
    $priceAfter = $salesOrderService->resolveWholesalePrice($this->product->product_id, 1.0, $this->customer->customer_id);
    expect($priceAfter)->toEqual(12.000);

    // Another customer without specific price still gets wholesale tier (15.000)
    $anotherCustomer = Customer::create([
        'customer_code' => 'CUST-PM-02',
        'customer_name' => 'Al Bustan Palace',
        'customer_segment' => 'HORECA',
        'is_active' => true,
    ]);
    $otherPrice = $salesOrderService->resolveWholesalePrice($this->product->product_id, 1.0, $anotherCustomer->customer_id);
    expect($otherPrice)->toEqual(15.000);
});

test('quantity breaks pick the right row', function () {
    $service = app(PriceMasterService::class);

    // Tier 1: min_qty 1 -> 12.000
    CustomerPrice::create([
        'customer_id' => $this->customer->customer_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 12.000,
        'min_quantity' => 1.0,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    // Tier 2: min_qty 50 -> 10.000
    CustomerPrice::create([
        'customer_id' => $this->customer->customer_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 10.000,
        'min_quantity' => 50.0,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    expect($service->customerPrice($this->customer->customer_id, $this->product->product_id, 10.0))->toEqual(12.000);
    expect($service->customerPrice($this->customer->customer_id, $this->product->product_id, 50.0))->toEqual(10.000);
    expect($service->customerPrice($this->customer->customer_id, $this->product->product_id, 100.0))->toEqual(10.000);
});

test('expired and inactive rows are ignored', function () {
    $service = app(PriceMasterService::class);

    // Expired row (ended yesterday)
    CustomerPrice::create([
        'customer_id' => $this->customer->customer_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 9.000,
        'min_quantity' => 1.0,
        'effective_from' => '2026-01-01',
        'effective_to' => now()->subDay()->toDateString(),
        'is_active' => true,
    ]);

    // Inactive row
    CustomerPrice::create([
        'customer_id' => $this->customer->customer_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 8.000,
        'min_quantity' => 1.0,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => false,
    ]);

    expect($service->customerPrice($this->customer->customer_id, $this->product->product_id, 1.0))->toBeNull();
});

test('overlapping rows are rejected', function () {
    $service = app(PriceMasterService::class);

    CustomerPrice::create([
        'customer_id' => $this->customer->customer_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 12.000,
        'min_quantity' => 1.0,
        'effective_from' => '2026-01-01',
        'effective_to' => '2026-06-30',
        'is_active' => true,
    ]);

    // Overlapping date range (2026-05-01 to 2026-12-31) for same party, product, min_qty
    $hasOverlap = $service->hasCustomerOverlap(
        $this->customer->customer_id,
        $this->product->product_id,
        1.0,
        '2026-05-01',
        '2026-12-31'
    );
    expect($hasOverlap)->toBeTrue();

    // Non-overlapping date range (2026-07-01 to 2026-12-31)
    $nonOverlap = $service->hasCustomerOverlap(
        $this->customer->customer_id,
        $this->product->product_id,
        1.0,
        '2026-07-01',
        '2026-12-31'
    );
    expect($nonOverlap)->toBeFalse();

    // Different min_quantity does not conflict
    $differentQty = $service->hasCustomerOverlap(
        $this->customer->customer_id,
        $this->product->product_id,
        50.0,
        '2026-05-01',
        '2026-12-31'
    );
    expect($differentQty)->toBeFalse();

    // Test rejection in Livewire PriceMasterManagement
    Livewire::test(PriceMasterManagement::class)
        ->set('active_tab', 'customer')
        ->set('party_id', $this->customer->customer_id)
        ->set('product_id', $this->product->product_id)
        ->set('unit_price', '11.500')
        ->set('min_quantity', 1.0)
        ->set('effective_from', '2026-05-01')
        ->set('effective_to', '2026-12-31')
        ->call('savePrice')
        ->assertHasErrors(['effective_from']);
});

test('supplier price returned with currency', function () {
    $service = app(PriceMasterService::class);

    SupplierPrice::create([
        'supplier_id' => $this->supplier->supplier_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 8.500,
        'currency_code' => 'USD',
        'min_quantity' => 1.0,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    $result = $service->supplierPrice($this->supplier->supplier_id, $this->product->product_id, 1.0);
    expect($result)->not()->toBeNull()
        ->and($result['price'])->toEqual(8.500)
        ->and($result['currency_code'])->toEqual('USD');
});

test('quotation auto-pick sets price and badge', function () {
    // Create customer price at 11.250 OMR
    CustomerPrice::create([
        'customer_id' => $this->customer->customer_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 11.250,
        'min_quantity' => 1.0,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    // Product without customer price (uses wholesale tier)
    $otherProduct = Product::create([
        'sku_code' => 'SKU-PM-TEST-02',
        'product_name' => 'Standard Grain Whisky',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->tax->tax_rate_id,
        'is_active' => true,
    ]);
    ProductPricingTier::create([
        'product_id' => $otherProduct->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1.0,
        'unit_price' => 7.500,
        'effective_from' => '2026-01-01',
    ]);

    $branch = $this->branch;

    Livewire::test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $branch->branch_id)
        // Select product with customer price
        ->set('items.0.product_id', $this->product->product_id)
        ->assertSet('items.0.unit_price', 11.250)
        ->assertSet('items.0.price_source', 'CUSTOMER')
        ->assertSee('Customer price')
        // Add second row with other product
        ->call('addItem')
        ->set('items.1.product_id', $otherProduct->product_id)
        ->assertSet('items.1.unit_price', 7.500)
        ->assertSet('items.1.price_source', 'TIER')
        ->assertSee('Standard');
});

test('manual price is not overwritten when customer changes', function () {
    // Customer 1 has price 12.000
    CustomerPrice::create([
        'customer_id' => $this->customer->customer_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 12.000,
        'min_quantity' => 1.0,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    // Customer 2 has price 9.500
    $customer2 = Customer::create([
        'customer_code' => 'CUST-PM-03',
        'customer_name' => 'Shangri-La Barr Al Jissah',
        'customer_segment' => 'HORECA',
        'is_active' => true,
    ]);
    CustomerPrice::create([
        'customer_id' => $customer2->customer_id,
        'product_id' => $this->product->product_id,
        'unit_price' => 9.500,
        'min_quantity' => 1.0,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    $branch = $this->branch;

    $comp = Livewire::test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $branch->branch_id)
        ->set('items.0.product_id', $this->product->product_id)
        ->assertSet('items.0.unit_price', 12.000)
        ->assertSet('items.0.price_source', 'CUSTOMER');

    // Manually edit the unit price to 14.500
    $comp->set('items.0.unit_price', 14.500)
        ->assertSet('items.0.price_source', 'MANUAL');

    // Change customer to Customer 2
    $comp->set('customer_id', $customer2->customer_id);

    // The manual price of 14.500 must NOT be overwritten!
    $comp->assertSet('items.0.unit_price', 14.500)
        ->assertSet('items.0.price_source', 'MANUAL');
});
