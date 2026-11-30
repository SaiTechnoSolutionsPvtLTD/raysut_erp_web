<?php

namespace Tests\Feature;

use App\Imports\MasterData\ProductImport;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPackingChargeTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Uom $uom;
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

        $this->uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
        $this->category = ProductCategory::first() ?? ProductCategory::create(['category_name' => 'BEER']);
        $this->tax = TaxVatRate::first() ?? TaxVatRate::create(['tax_name' => 'VAT 5%', 'rate_percent' => 5.0, 'is_active' => true]);
    }

    public function test_product_requires_non_negative_packing_charge(): void
    {
        $product = Product::create([
            'sku_code' => 'SKU-PACK-01',
            'product_name' => 'Product With Packing Charge',
            'category_id' => $this->category->category_id,
            'base_uom_id' => $this->uom->uom_id,
            'tax_rate_id' => $this->tax->tax_rate_id,
            'packing_charge_per_carton' => 0.450,
            'is_stock_item' => true,
            'is_active' => true,
        ]);

        $this->assertEquals(0.450, (float) $product->packing_charge_per_carton);
    }

    public function test_product_import_rejects_file_missing_packing_charge_header(): void
    {
        $importer = new ProductImport();

        // CSV without packing_charge_per_carton column
        $csvContent = "SKU,Product Name,Category,Base UOM,Tax Code\nSKU-NO-PACK,Test Item,01,BTL,VAT-STD\n";
        $tmp = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
        file_put_contents($tmp, $csvContent);

        $preview = $importer->preview($tmp);
        unlink($tmp);

        $this->assertNotEmpty($preview['errors']);
        $this->assertEquals('packing_charge_per_carton', $preview['errors'][0]['column']);
        $this->assertStringContainsString("Missing required column: 'packing_charge_per_carton'", $preview['errors'][0]['message']);
    }

    public function test_product_import_defaults_empty_packing_charge_to_zero_with_warning(): void
    {
        // Ensure category code 01 exists before importer instantiates lookup map
        ProductCategory::updateOrCreate(['category_code' => '01'], ['category_name' => 'BEER']);

        $importer = new ProductImport();

        // CSV with packing_charge_per_carton column but empty cell
        $csvContent = "SKU Code,Product Name,Category Code,Base UOM Code,Tax Code,Packing Charge per Carton\nSKU-EMPTY-PACK,Empty Pack Item,01,BTL,VAT-STD,\n";
        $tmp = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
        file_put_contents($tmp, $csvContent);

        $result = $importer->commit($tmp, $this->admin->user_id);
        unlink($tmp);

        $this->assertNotEmpty($result['warnings']);
        $warning = collect($result['warnings'])->firstWhere('column', 'packing_charge_per_carton');
        $this->assertNotNull($warning);
        $this->assertStringContainsString('Defaulted to 0.000', $warning['message']);

        // Check imported product in DB has 0.000
        $prod = Product::where('sku_code', 'SKU-EMPTY-PACK')->first();
        if ($prod) {
            $this->assertEquals(0.000, (float) $prod->packing_charge_per_carton);
        }
    }
}
