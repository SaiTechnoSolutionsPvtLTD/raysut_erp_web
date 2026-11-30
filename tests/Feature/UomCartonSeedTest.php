<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Services\UomConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class UomCartonSeedTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Uom $canUom;
    protected Uom $cartonUom;
    protected ProductCategory $category;
    protected TaxVatRate $tax;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->admin->hasRole('Super Admin')) {
            $this->admin->roles()->attach($superAdminRole->role_id);
        }

        $this->canUom = Uom::firstOrCreate(['uom_code' => 'CAN'], ['uom_name' => 'Can', 'is_active' => true]);
        $this->cartonUom = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'is_active' => true]);
        $this->category = ProductCategory::first() ?? ProductCategory::create(['category_name' => 'BEER']);
        $this->tax = TaxVatRate::first() ?? TaxVatRate::create(['tax_name' => 'VAT 5%', 'rate_percent' => 5.0, 'is_active' => true]);
    }

    public function test_uom_seed_carton_conversions_command_parses_pack_size_idempotently(): void
    {
        // Create 2 products with pack_size patterns
        $p1 = Product::create([
            'sku_code' => 'SKU-SEED-24X33',
            'product_name' => 'Carlsberg Can 24X33 CL',
            'pack_size' => '24X33 CL',
            'category_id' => $this->category->category_id,
            'base_uom_id' => $this->canUom->uom_id,
            'tax_rate_id' => $this->tax->tax_rate_id,
            'packing_charge_per_carton' => 0.000,
            'is_stock_item' => true,
            'is_active' => true,
        ]);

        $p2 = Product::create([
            'sku_code' => 'SKU-SEED-12X65',
            'product_name' => 'Heineken Bottle 12 X 65 CL',
            'pack_size' => '12 X 65 CL',
            'category_id' => $this->category->category_id,
            'base_uom_id' => $this->canUom->uom_id,
            'tax_rate_id' => $this->tax->tax_rate_id,
            'packing_charge_per_carton' => 0.000,
            'is_stock_item' => true,
            'is_active' => true,
        ]);

        // Run command
        Artisan::call('uom:seed-carton-conversions');

        $conv1 = UomConversion::where('product_id', $p1->product_id)
            ->where('from_uom_id', $this->cartonUom->uom_id)
            ->where('to_uom_id', $this->canUom->uom_id)
            ->first();

        $this->assertNotNull($conv1);
        $this->assertEquals(24, (int) round($conv1->conversion_factor));

        $conv2 = UomConversion::where('product_id', $p2->product_id)
            ->where('from_uom_id', $this->cartonUom->uom_id)
            ->where('to_uom_id', $this->canUom->uom_id)
            ->first();

        $this->assertNotNull($conv2);
        $this->assertEquals(12, (int) round($conv2->conversion_factor));

        // Re-run command - must be idempotent (no duplicates)
        Artisan::call('uom:seed-carton-conversions');
        $count = UomConversion::where('product_id', $p1->product_id)->count();
        $this->assertEquals(1, $count);
    }

    public function test_uom_conversion_validates_whole_number_factor_gte_1(): void
    {
        $service = app(UomConversionService::class);

        $this->assertTrue($service->isWholeNumberFactor(24.0));
        $this->assertTrue($service->isWholeNumberFactor(12.0));
        $this->assertFalse($service->isWholeNumberFactor(12.5));
        $this->assertFalse($service->isWholeNumberFactor(0.0));
        $this->assertFalse($service->isWholeNumberFactor(-1.0));
    }
}
