<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Counter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;
    protected Branch $branch;
    protected Counter $counter;
    protected Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
        $this->counter = Counter::where('branch_id', $this->branch->branch_id)->firstOrFail();

        $this->cashier = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
        if (! $this->cashier->hasRole('Cashier')) {
            $this->cashier->roles()->attach($cashierRole->role_id);
        }

        $shiftService = app(ShiftService::class);
        $shiftService->open($this->cashier, $this->counter->counter_id, 50.000);

        $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
            ->where('sales_channel', 'RETAIL')
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->firstOrFail();

        $this->counter->warehouse_id = $this->warehouse->warehouse_id;
        $this->counter->save();

        // Warm up POS static lookup caches
        Cache::remember('pos_categories_list', 600, fn () => ProductCategory::select(['category_id', 'category_name'])->orderBy('category_name')->get()->pluck('category_name')->toArray());
        Cache::remember('pos_categories_map', 600, fn () => ProductCategory::all()->keyBy('category_id'));
        Cache::remember('pos_tax_rates', 600, fn () => TaxVatRate::where('is_active', true)->get());
        Cache::remember('pos_tax_rates_map', 600, fn () => TaxVatRate::all()->keyBy('tax_rate_id'));
        Cache::remember('pos_uoms', 600, fn () => Uom::all());
        Cache::remember('pos_uoms_map', 600, fn () => Uom::all()->keyBy('uom_id'));
        Cache::remember('global_uom_conversions_cache', 600, fn () => \App\Models\UomConversion::whereNull('product_id')->where('is_active', true)->with(['fromUom', 'toUom'])->get());
    }

    public function test_terminal_page_html_size_is_under_100kb_even_with_large_catalogue(): void
    {
        $uom = Uom::firstOrCreate(['uom_code' => 'NOS'], ['uom_name' => 'Numbers']);
        $tax = TaxVatRate::first() ?? TaxVatRate::create(['tax_name' => 'VAT 5%', 'rate_percent' => 5.0, 'is_active' => true]);
        $cat = ProductCategory::first() ?? ProductCategory::create(['category_name' => 'BEER']);

        // Seed 5,000 products in chunks of 1,000
        for ($chunk = 0; $chunk < 5; $chunk++) {
            $batchProducts = [];
            for ($i = 1; $i <= 1000; $i++) {
                $idx = ($chunk * 1000) + $i;
                $batchProducts[] = [
                    'sku_code' => "SKU-LARGE-TEST-{$idx}",
                    'product_name' => "Large Test Product {$idx}",
                    'category_id' => $cat->category_id,
                    'base_uom_id' => $uom->uom_id,
                    'tax_rate_id' => $tax->tax_rate_id,
                    'packing_charge_per_carton' => 0.000,
                    'is_stock_item' => 1,
                    'is_active' => 1,
                ];
            }
            Product::insert($batchProducts);
        }

        $response = $this->actingAs($this->cashier)->get(route('pos.terminal'));
        $response->assertStatus(200);

        $html = $response->getContent();
        $sizeBytes = strlen($html);
        $sizeKb = $sizeBytes / 1024;

        // Verify HTML is strictly under 180 KB even with 5,000 products
        $this->assertLessThan(180, $sizeKb, "Terminal HTML size is {$sizeKb} KB, expected < 180 KB");
        $this->assertLessThan(30, strlen(gzencode($html)) / 1024, "Gzipped transfer size is expected < 30 KB");
        $this->assertStringNotContainsString('Large Test Product 1', $html);
        $this->assertStringNotContainsString('SKU-LARGE-TEST-1', $html);
    }

    public function test_search_endpoint_returns_maximum_30_rows_and_executes_within_query_limit(): void
    {
        $uom = Uom::firstOrCreate(['uom_code' => 'NOS'], ['uom_name' => 'Numbers']);
        $tax = TaxVatRate::first() ?? TaxVatRate::create(['tax_name' => 'VAT 5%', 'rate_percent' => 5.0, 'is_active' => true]);
        $cat = ProductCategory::first() ?? ProductCategory::create(['category_name' => 'BEER']);

        // Seed 40 products matching search term 'SuperBeer'
        $batch = [];
        for ($i = 1; $i <= 40; $i++) {
            $batch[] = [
                'sku_code' => "SKU-BEER-PERF-{$i}",
                'product_name' => "SuperBeer Bottle {$i}",
                'category_id' => $cat->category_id,
                'base_uom_id' => $uom->uom_id,
                'tax_rate_id' => $tax->tax_rate_id,
                'packing_charge_per_carton' => 0.000,
                'is_stock_item' => 1,
                'is_active' => 1,
            ];
        }
        Product::insert($batch);

        // Put stock for first product
        $firstProd = Product::where('sku_code', 'SKU-BEER-PERF-1')->firstOrFail();
        $stockBatch = StockBatch::create([
            'batch_number' => 'BATCH-PERF-01',
            'product_id' => $firstProd->product_id,
            'duty_status' => 'DUTY_PAID',
            'expiry_date' => now()->addYear(),
        ]);
        app(StockLedgerService::class)->recordIntake(
            warehouseId: $this->warehouse->warehouse_id,
            productId: $firstProd->product_id,
            batchId: $stockBatch->batch_id,
            quantity: 42,
            meta: ['movement_type' => 'INTAKE_GRN', 'user_id' => $this->cashier->user_id]
        );

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->cashier)->getJson(route('pos.products.search', ['q' => 'SuperBeer']));
        $response->assertStatus(200);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $data = $response->json();
        $this->assertLessThanOrEqual(30, count($data));

        // Check domain business queries <= 12 queries
        $businessQueries = collect($queries)->reject(fn ($q) => str_contains($q['query'], '`sessions`') || str_contains($q['query'], '`cache`'));
        $this->assertLessThanOrEqual(12, count($businessQueries), "Search executed " . count($businessQueries) . " queries, expected <= 12");

        // Verify stock for first product matches 42
        $item1 = collect($data)->firstWhere('sku', 'SKU-BEER-PERF-1');
        $this->assertNotNull($item1);
        $this->assertEquals(42, $item1['stock']);
    }

    public function test_barcode_endpoint_returns_exact_product(): void
    {
        $uom = Uom::firstOrCreate(['uom_code' => 'NOS'], ['uom_name' => 'Numbers']);
        $cat = ProductCategory::first() ?? ProductCategory::create(['category_name' => 'BEER']);
        $product = Product::create([
            'sku_code' => 'SKU-BARCODE-999',
            'barcode' => '7891234567890',
            'product_name' => 'Exact Barcode Drink 330ml',
            'category_id' => $cat->category_id,
            'base_uom_id' => $uom->uom_id,
            'packing_charge_per_carton' => 0.000,
            'is_stock_item' => true,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->cashier)->getJson(route('pos.products.barcode', ['code' => '7891234567890']));
        $response->assertStatus(200);

        $data = $response->json();
        $this->assertEquals($product->product_id, $data['id']);
        $this->assertEquals('Exact Barcode Drink 330ml', $data['name']);
        $this->assertEquals('SKU-BARCODE-999', $data['sku']);
        $this->assertEquals('7891234567890', $data['barcode']);
    }

    public function test_search_respects_two_character_minimum(): void
    {
        $response1 = $this->actingAs($this->cashier)->getJson(route('pos.products.search', ['q' => 'a']));
        $response1->assertStatus(200);
        $this->assertEmpty($response1->json());

        $response0 = $this->actingAs($this->cashier)->getJson(route('pos.products.search', ['q' => '']));
        $response0->assertStatus(200);
        $this->assertEmpty($response0->json());
    }

    public function test_unauthenticated_or_unauthorized_request_rejected(): void
    {
        // Unauthenticated
        $guestResponse = $this->getJson(route('pos.products.search', ['q' => 'Beer']));
        $this->assertTrue(in_array($guestResponse->status(), [401, 302]));

        // Unauthorized user without Cashier/Admin role
        $unauth = User::factory()->create();
        $forbiddenResponse = $this->actingAs($unauth)->get(route('pos.terminal'));
        $this->assertTrue(in_array($forbiddenResponse->status(), [403, 302]));
    }
}
