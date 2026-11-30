<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Counter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PosCheckoutService;
use App\Services\ShiftService;
use App\Services\StockAvailabilityService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosStockVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;
    protected Branch $branch;
    protected Counter $counter;
    protected Warehouse $posWarehouse;
    protected Warehouse $otherWarehouse;
    protected Product $product;
    protected Uom $baseUom;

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

        $this->baseUom = Uom::firstOrCreate(['uom_code' => 'NOS'], ['uom_name' => 'Numbers', 'is_active' => true]);

        $this->product = Product::create([
            'sku_code' => 'SKU-VIS-TEST-01',
            'product_name' => 'Visibility Test Beer 330ml',
            'category_id' => 1,
            'base_uom_id' => $this->baseUom->uom_id,
            'is_stock_item' => true,
            'is_active' => true,
        ]);

        $this->posWarehouse = Warehouse::where('branch_id', $this->branch->branch_id)
            ->where('sales_channel', 'RETAIL')
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->firstOrFail();

        // Create an explicit secondary / main wholesale warehouse
        $this->otherWarehouse = Warehouse::create([
            'company_id' => $this->branch->company_id,
            'warehouse_code' => 'WH-OTHER-DP',
            'warehouse_name' => 'Other Central Depot',
            'warehouse_type' => 'DOMESTIC_DUTY_PAID',
            'sales_channel' => 'WHOLESALE',
            'branch_id' => $this->branch->branch_id,
            'is_active' => true,
        ]);
    }

    public function test_stock_only_in_non_pos_warehouse_shows_stock_zero_and_other_locations_n(): void
    {
        $batch = StockBatch::create([
            'batch_number' => 'BATCH-OTHER-01',
            'product_id' => $this->product->product_id,
            'duty_status' => 'DUTY_PAID',
            'expiry_date' => now()->addYear(),
        ]);

        app(StockLedgerService::class)->recordIntake(
            warehouseId: $this->otherWarehouse->warehouse_id,
            productId: $this->product->product_id,
            batchId: $batch->batch_id,
            quantity: 15,
            meta: ['movement_type' => 'INTAKE_GRN', 'user_id' => $this->cashier->user_id]
        );

        $response = $this->actingAs($this->cashier)->get(route('pos.terminal'));
        $response->assertStatus(200);

        $content = $response->getContent();
        $this->assertStringContainsString('Stock location:', $content);
        $this->assertStringContainsString('Not in this shop', $content);

        $search = $this->actingAs($this->cashier)->getJson(route('pos.products.search', ['q' => 'Visibility Test']));
        $search->assertStatus(200);
        $item = collect($search->json())->firstWhere('id', $this->product->product_id);

        $this->assertNotNull($item);
        $this->assertEquals(0, (int) $item['stock']);
        $this->assertEquals(15, (int) $item['other_stock']);
    }

    public function test_counter_warehouse_id_set_reads_that_warehouse_and_sale_deducts_from_it(): void
    {
        $batch = StockBatch::create([
            'batch_number' => 'BATCH-OTHER-02',
            'product_id' => $this->product->product_id,
            'duty_status' => 'DUTY_PAID',
            'expiry_date' => now()->addYear(),
        ]);

        app(StockLedgerService::class)->recordIntake(
            warehouseId: $this->otherWarehouse->warehouse_id,
            productId: $this->product->product_id,
            batchId: $batch->batch_id,
            quantity: 20,
            meta: ['movement_type' => 'INTAKE_GRN', 'user_id' => $this->cashier->user_id]
        );

        // Map counter directly to $this->otherWarehouse (shared / retail allowed)
        $this->otherWarehouse->update(['sales_channel' => 'ALL']);
        $this->counter->warehouse_id = $this->otherWarehouse->warehouse_id;
        $this->counter->save();

        $response = $this->actingAs($this->cashier)->get(route('pos.terminal'));
        $response->assertStatus(200);

        $search = $this->actingAs($this->cashier)->getJson(route('pos.products.search', ['q' => 'Visibility Test']));
        $search->assertStatus(200);
        $item = collect($search->json())->firstWhere('id', $this->product->product_id);

        $this->assertNotNull($item);
        $this->assertEquals(20, (int) $item['stock']);
        $this->assertEquals(0, (int) $item['other_stock']);

        // Checkout 5 units with permit verification payload
        $checkoutResponse = $this->actingAs($this->cashier)->postJson(route('pos.checkout'), [
            'cart' => [
                [
                    'product_id' => $this->product->product_id,
                    'quantity' => 5,
                    'unit_price' => 2.000,
                ],
            ],
            'payment' => [
                'method' => 'CASH',
                'cash_amount' => 50.000,
            ],
            'civil_id' => '10459823',
            'permit_verification' => [
                'civil_id' => '10459823',
                'holder_name' => 'Ahmed Al-Harthy',
                'permit_no' => 'ROP-10459823-26',
                'annual_limit' => 5000.000,
                'used_amount' => 50.000,
                'remaining_amount' => 4950.000,
                'valid_from' => now()->startOfYear()->toDateString(),
                'valid_to' => now()->endOfYear()->toDateString(),
                'verified_at' => now()->toDateTimeString(),
                'entry_method' => 'MANUAL',
                'attested' => true,
            ],
            'counter_id' => $this->counter->counter_id,
        ]);

        $this->assertEquals(200, $checkoutResponse->status(), json_encode($checkoutResponse->json()));

        // Verify remaining stock in otherWarehouse is 15
        $stockMap = app(StockAvailabilityService::class)->sellableTotals(
            [$this->product->product_id],
            warehouseId: $this->otherWarehouse->warehouse_id
        );
        $this->assertEquals(15, (int) $stockMap[$this->product->product_id]);
    }

    public function test_null_counter_warehouse_id_keeps_old_fallback(): void
    {
        $this->counter->warehouse_id = null;
        $this->counter->save();

        $resolved = app(PosCheckoutService::class)->resolveSaleWarehouse($this->counter, $this->counter->branch_id);

        $this->assertNotNull($resolved);
        $this->assertEquals($this->posWarehouse->warehouse_id, $resolved->warehouse_id);
    }

    public function test_non_stock_item_is_not_stock_limited(): void
    {
        $genCat = ProductCategory::firstOrCreate(
            ['category_name' => 'General Merchandise'],
            ['code' => 'GEN', 'is_active' => true]
        );

        $service = Product::create([
            'sku_code' => 'SKU-SVC-TEST',
            'product_name' => 'Corkage / Service Charge',
            'category_id' => $genCat->category_id,
            'base_uom_id' => $this->baseUom->uom_id,
            'is_stock_item' => false,
            'is_permit_required' => false,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->cashier)->get(route('pos.terminal'));
        $response->assertStatus(200);

        $search = $this->actingAs($this->cashier)->getJson(route('pos.products.search', ['q' => 'Corkage']));
        $search->assertStatus(200);
        $item = collect($search->json())->firstWhere('id', $service->product_id);

        $this->assertNotNull($item);
        $this->assertFalse((bool) $item['is_stock_item']);

        // Checkout non-stock item when its physical stock is 0
        $checkoutResponse = $this->actingAs($this->cashier)->postJson(route('pos.checkout'), [
            'cart' => [
                [
                    'product_id' => $service->product_id,
                    'quantity' => 2,
                    'unit_price' => 5.000,
                ],
            ],
            'payment' => [
                'method' => 'CASH',
                'cash_amount' => 20.000,
            ],
            'counter_id' => $this->counter->counter_id,
        ]);

        $this->assertEquals(200, $checkoutResponse->status(), json_encode($checkoutResponse->json()));
    }

    public function test_products_available_total_equals_sum_of_its_location_breakdown(): void
    {
        $batch1 = StockBatch::create([
            'batch_number' => 'BATCH-LOC-01',
            'product_id' => $this->product->product_id,
            'duty_status' => 'DUTY_PAID',
            'expiry_date' => now()->addYear(),
        ]);
        $batch2 = StockBatch::create([
            'batch_number' => 'BATCH-LOC-02',
            'product_id' => $this->product->product_id,
            'duty_status' => 'DUTY_PAID',
            'expiry_date' => now()->addYear(),
        ]);

        app(StockLedgerService::class)->recordIntake(
            warehouseId: $this->posWarehouse->warehouse_id,
            productId: $this->product->product_id,
            batchId: $batch1->batch_id,
            quantity: 10,
            meta: ['movement_type' => 'INTAKE_GRN', 'user_id' => $this->cashier->user_id]
        );

        app(StockLedgerService::class)->recordIntake(
            warehouseId: $this->otherWarehouse->warehouse_id,
            productId: $this->product->product_id,
            batchId: $batch2->batch_id,
            quantity: 20,
            meta: ['movement_type' => 'INTAKE_GRN', 'user_id' => $this->cashier->user_id]
        );

        $availabilityService = app(StockAvailabilityService::class);
        $totals = $availabilityService->sellableTotals([$this->product->product_id]);
        $totalSellable = (int) $totals[$this->product->product_id];

        $locations = $availabilityService->locationsForProduct($this->product->product_id);
        $sumLocations = (int) collect($locations)->where('warehouse_code', '!=', 'TOTALS')->sum('sellable_available');

        $this->assertEquals(30, $totalSellable);
        $this->assertEquals($totalSellable, $sumLocations);
    }
}
