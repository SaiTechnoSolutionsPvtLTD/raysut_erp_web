<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Services\UomConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UomConversionBreakdownTest extends TestCase
{
    use RefreshDatabase;

    protected UomConversionService $service;
    protected Uom $btl;
    protected Uom $ctn;
    protected ProductCategory $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new UomConversionService();

        $this->btl = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'uom_type' => 'COUNT', 'is_active' => true]);
        $this->ctn = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'uom_type' => 'COUNT', 'is_active' => true]);
        $this->cat = ProductCategory::firstOrCreate(['category_name' => 'Spirits']);
    }

    public function test_breakdown_with_exact_cartons(): void
    {
        $product = Product::create([
            'sku_code' => 'TEST-SKU-EXACT',
            'product_name' => 'Exact Carton Test',
            'category_id' => $this->cat->category_id,
            'base_uom_id' => $this->btl->uom_id,
            'default_uom_id' => $this->ctn->uom_id,
            'is_active' => true,
        ]);

        UomConversion::create([
            'product_id' => $product->product_id,
            'from_uom_id' => $this->ctn->uom_id,
            'to_uom_id' => $this->btl->uom_id,
            'conversion_factor' => 12.000000,
            'is_active' => true,
        ]);

        $res = $this->service->breakdown(240, $product->product_id);

        $this->assertTrue($res['has_carton']);
        $this->assertEquals(20, $res['cartons']);
        $this->assertEquals(0, $res['loose']);
        $this->assertEquals(240.0, $res['base']);
        $this->assertEquals(12.0, $res['carton_factor']);
        $this->assertStringContainsString('20 CTN', $res['formatted']);
        $this->assertStringContainsString('240 BTL', $res['formatted']);
    }

    public function test_breakdown_with_cartons_and_loose_units(): void
    {
        $product = Product::create([
            'sku_code' => 'TEST-SKU-LOOSE',
            'product_name' => 'Carton Plus Loose Test',
            'category_id' => $this->cat->category_id,
            'base_uom_id' => $this->btl->uom_id,
            'default_uom_id' => $this->ctn->uom_id,
            'is_active' => true,
        ]);

        UomConversion::create([
            'product_id' => $product->product_id,
            'from_uom_id' => $this->ctn->uom_id,
            'to_uom_id' => $this->btl->uom_id,
            'conversion_factor' => 24.000000,
            'is_active' => true,
        ]);

        $res = $this->service->breakdown(246, $product->product_id);

        $this->assertTrue($res['has_carton']);
        $this->assertEquals(10, $res['cartons']);
        $this->assertEquals(6, $res['loose']);
        $this->assertEquals(246.0, $res['base']);
        $this->assertEquals(24.0, $res['carton_factor']);
        $this->assertStringContainsString('10 CTN + 6 BTL (246 BTL)', $res['formatted']);
    }

    public function test_breakdown_without_carton_conversion(): void
    {
        $product = Product::create([
            'sku_code' => 'TEST-SKU-NOCONV',
            'product_name' => 'No Conversion Test',
            'category_id' => $this->cat->category_id,
            'base_uom_id' => $this->btl->uom_id,
            'is_active' => true,
        ]);

        $res = $this->service->breakdown(15, $product->product_id);

        $this->assertFalse($res['has_carton']);
        $this->assertEquals(0, $res['cartons']);
        $this->assertEquals(15.0, $res['loose']);
        $this->assertEquals(15.0, $res['base']);
        $this->assertNull($res['carton_factor']);
        $this->assertEquals('15 BTL', $res['formatted']);
    }

    public function test_breakdown_with_inverse_only_rule(): void
    {
        $product = Product::create([
            'sku_code' => 'TEST-SKU-INVERSE',
            'product_name' => 'Inverse Rule Test',
            'category_id' => $this->cat->category_id,
            'base_uom_id' => $this->btl->uom_id,
            'default_uom_id' => $this->ctn->uom_id,
            'is_active' => true,
        ]);

        // Only inverse rule stored: base_uom -> carton with factor 1/12 = 0.083333
        UomConversion::create([
            'product_id' => $product->product_id,
            'from_uom_id' => $this->btl->uom_id,
            'to_uom_id' => $this->ctn->uom_id,
            'conversion_factor' => 0.083333,
            'is_active' => true,
        ]);

        $res = $this->service->breakdown(30, $product->product_id);

        $this->assertTrue($res['has_carton']);
        $this->assertEquals(2, $res['cartons']); // 2 cartons = 24 bottles
        $this->assertEquals(6, $res['loose']);   // 6 loose bottles
        $this->assertEquals(30.0, $res['base']);
        $this->assertEquals(12.0, $res['carton_factor']);
        $this->assertStringContainsString('2 CTN + 6 BTL (30 BTL)', $res['formatted']);
    }
}
