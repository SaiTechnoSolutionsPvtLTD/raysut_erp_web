<?php

namespace Tests\Feature;

use App\Livewire\MasterData\PriceMasterManagement;
use App\Models\Customer;
use App\Models\CustomerPrice;
use App\Models\Product;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Services\PriceMasterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerPriceRulesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Product $product;
    protected Uom $uom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->admin->hasRole('Super Admin')) {
            $this->admin->roles()->attach($superAdminRole->role_id);
        }

        $this->uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
        $tax = TaxVatRate::first() ?? TaxVatRate::create(['tax_name' => 'VAT 5%', 'rate_percent' => 5.0, 'is_active' => true]);

        $this->product = Product::create([
            'sku_code' => 'SKU-PRICE-RULE-TEST',
            'product_name' => 'Test Premium Wine',
            'category_id' => 1,
            'base_uom_id' => $this->uom->uom_id,
            'tax_rate_id' => $tax->tax_rate_id,
            'packing_charge_per_carton' => 0.000,
            'is_stock_item' => true,
            'is_active' => true,
        ]);

        ProductPricingTier::create([
            'product_id' => $this->product->product_id,
            'price_tier' => 'RETAIL',
            'min_quantity' => 1,
            'unit_price' => 10.000,
            'effective_from' => '2026-01-01',
        ]);

        ProductPricingTier::create([
            'product_id' => $this->product->product_id,
            'price_tier' => 'WHOLESALE',
            'min_quantity' => 1,
            'unit_price' => 8.000,
            'effective_from' => '2026-01-01',
        ]);
    }

    public function test_customer_price_rejected_for_retail_customers(): void
    {
        $retailCustomer = Customer::create([
            'customer_code' => 'CUST-RET-01',
            'customer_name' => 'Retail Walkin Customer',
            'customer_type' => 'RETAIL',
            'is_active' => true,
        ]);

        // UI validation rejects retail customers
        Livewire::actingAs($this->admin)
            ->test(PriceMasterManagement::class)
            ->set('active_tab', 'customer')
            ->call('openCreateModal')
            ->set('party_id', $retailCustomer->customer_id)
            ->set('product_id', $this->product->product_id)
            ->set('unit_price', '7.500')
            ->set('min_quantity', 1)
            ->set('effective_from', '2026-01-01')
            ->call('savePrice')
            ->assertHasErrors(['party_id']);

        // Service resolution returns null for retail customers
        $service = app(PriceMasterService::class);
        $resolved = $service->customerPrice($retailCustomer->customer_id, $this->product->product_id, 1.0);
        $this->assertNull($resolved, 'PriceMasterService must return null for retail customer types');
    }

    public function test_customer_price_allowed_for_wholesale_and_duty_free_customers(): void
    {
        $wholesaleCustomer = Customer::create([
            'customer_code' => 'CUST-WHOLE-01',
            'customer_name' => 'Wholesale Hotel Partner',
            'customer_type' => 'WHOLESALE',
            'is_active' => true,
        ]);

        $dutyFreeCustomer = Customer::create([
            'customer_code' => 'CUST-DF-01',
            'customer_name' => 'Duty Free Diplomatic Mission',
            'customer_type' => 'DUTY_FREE',
            'is_active' => true,
        ]);

        Livewire::actingAs($this->admin)
            ->test(PriceMasterManagement::class)
            ->set('active_tab', 'customer')
            ->call('openCreateModal')
            ->set('party_id', $wholesaleCustomer->customer_id)
            ->set('product_id', $this->product->product_id)
            ->set('unit_price', '7.200')
            ->set('min_quantity', 1)
            ->set('effective_from', '2026-01-01')
            ->call('savePrice')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customer_prices', [
            'customer_id' => $wholesaleCustomer->customer_id,
            'product_id' => $this->product->product_id,
            'unit_price' => 7.200,
        ]);

        Livewire::actingAs($this->admin)
            ->test(PriceMasterManagement::class)
            ->set('active_tab', 'customer')
            ->call('openCreateModal')
            ->set('party_id', $dutyFreeCustomer->customer_id)
            ->set('product_id', $this->product->product_id)
            ->set('unit_price', '6.800')
            ->set('min_quantity', 1)
            ->set('effective_from', '2026-01-01')
            ->call('savePrice')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customer_prices', [
            'customer_id' => $dutyFreeCustomer->customer_id,
            'product_id' => $this->product->product_id,
            'unit_price' => 6.800,
        ]);

        // Service resolution works
        $service = app(PriceMasterService::class);
        $this->assertEquals(7.200, $service->customerPrice($wholesaleCustomer->customer_id, $this->product->product_id));
        $this->assertEquals(6.800, $service->customerPrice($dutyFreeCustomer->customer_id, $this->product->product_id));
    }

    public function test_pos_resolution_never_applies_customer_custom_price(): void
    {
        $wholesaleCustomer = Customer::create([
            'customer_code' => 'CUST-WHOLE-02',
            'customer_name' => 'Special Buyer',
            'customer_type' => 'WHOLESALE',
            'is_active' => true,
        ]);

        CustomerPrice::create([
            'customer_id' => $wholesaleCustomer->customer_id,
            'product_id' => $this->product->product_id,
            'unit_price' => 5.000,
            'min_quantity' => 1,
            'effective_from' => '2026-01-01',
            'is_active' => true,
        ]);

        // Search in POS returns retail tier (10.000), not the custom 5.000
        $response = $this->actingAs($this->admin)->getJson(route('pos.products.search', ['q' => 'Test Premium Wine']));
        $response->assertStatus(200);

        $results = $response->json();
        $this->assertNotEmpty($results);
        $this->assertEquals(10.000, (float) $results[0]['price']);
    }
}
