<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Counter;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\StockLedger;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\PosCheckoutService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCartonSaleTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;
    protected Branch $branch;
    protected Counter $counter;
    protected Warehouse $warehouse;
    protected Product $product;
    protected Uom $baseUom;
    protected Uom $cartonUom;
    protected StockBatch $batch;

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

        // Open shift for cashier
        $shiftService = app(ShiftService::class);
        $shiftService->open($this->cashier, $this->counter->counter_id, 50.000);

        // UOMs: Base NOS, Carton CTN with factor 12
        $this->baseUom = Uom::firstOrCreate(['uom_code' => 'NOS'], ['uom_name' => 'Numbers', 'is_active' => true]);
        $this->cartonUom = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'is_active' => true]);

        $this->product = Product::firstOrCreate(['sku_code' => 'SKU-BEER-TEST-12'], [
            'product_name' => 'Test Premium Lager 330ml',
            'category_id' => 1,
            'base_uom_id' => $this->baseUom->uom_id,
            'is_active' => true,
        ]);

        UomConversion::firstOrCreate([
            'product_id' => $this->product->product_id,
            'from_uom_id' => $this->cartonUom->uom_id,
            'to_uom_id' => $this->baseUom->uom_id,
        ], [
            'conversion_factor' => 12.0,
            'is_active' => true,
        ]);

        $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->firstOrFail();

        $this->batch = StockBatch::firstOrCreate([
            'batch_number' => 'BATCH-CTN-TEST-001',
        ], [
            'product_id' => $this->product->product_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'duty_status' => 'DUTY_PAID',
            'expiry_date' => now()->addYear(),
            'cost_per_unit' => 1.000,
        ]);

        // Intake 60 base units into warehouse
        app(StockLedgerService::class)->recordIntake(
            warehouseId: $this->warehouse->warehouse_id,
            productId: $this->product->product_id,
            batchId: $this->batch->batch_id,
            quantity: 60.0,
            meta: ['movement_type' => 'INTAKE_GRN', 'user_id' => $this->cashier->user_id]
        );
    }

    public function test_pos_sell_1_carton_deducts_factor_base_units_and_writes_ledger_row(): void
    {
        $initialStock = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)
            ->where('batch_id', $this->batch->batch_id)
            ->firstOrFail();
        $this->assertEquals(60.0, (float) $initialStock->quantity_on_hand);

        // Sell 1 carton via POS checkout endpoint
        $response = $this->actingAs($this->cashier)->postJson(route('pos.checkout'), [
            'cart' => [
                [
                    'product_id' => $this->product->product_id,
                    'entered_uom_id' => $this->cartonUom->uom_id,
                    'entered_quantity' => 1.0,
                    'quantity' => 1.0,
                    'unit' => 'carton',
                    'unit_price' => 2.000,
                ],
            ],
            'payment' => [
                'method' => 'CASH',
                'cash_amount' => 500.000,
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

        $response->assertStatus(200);
        $saleId = $response->json('sale_id');
        $this->assertNotNull($saleId);

        // Verify RetailSaleItem has carton info and base quantity = 12
        $this->assertDatabaseHas('retail_sale_items', [
            'retail_sale_id' => $saleId,
            'product_id' => $this->product->product_id,
            'quantity' => 12.00,
            'entered_uom_id' => $this->cartonUom->uom_id,
            'entered_quantity' => 1.00,
            'conversion_factor' => 12.000000,
        ]);

        // Verify WarehouseStock reduced by 12 base units (60 - 12 = 48)
        $updatedStock = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)
            ->where('batch_id', $this->batch->batch_id)
            ->firstOrFail();
        $this->assertEquals(48.0, (float) $updatedStock->quantity_on_hand);

        // Verify StockLedger row: movement_type = SALES_RETAIL, quantity = -12.00
        $ledgerRow = StockLedger::where('reference_type', 'retail_sale')
            ->where('reference_id', $saleId)
            ->where('movement_type', 'SALES_RETAIL')
            ->firstOrFail();

        $this->assertEquals(-12.0, (float) $ledgerRow->quantity);
        $this->assertEquals(48.0, (float) $ledgerRow->balance_after);

        // Test void reverses the 12 base units back to stock
        $checkoutService = app(PosCheckoutService::class);
        $sale = \App\Models\RetailSale::findOrFail($saleId);
        $checkoutService->void($sale, 'Customer cancellation', $this->cashier);

        $restoredStock = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)
            ->where('batch_id', $this->batch->batch_id)
            ->firstOrFail();
        $this->assertEquals(60.0, (float) $restoredStock->quantity_on_hand);

        $voidLedgerRow = StockLedger::where('reference_type', 'retail_sale')
            ->where('reference_id', $saleId)
            ->where('movement_type', 'SALES_RETAIL_VOID')
            ->firstOrFail();

        $this->assertEquals(12.0, (float) $voidLedgerRow->quantity);
        $this->assertEquals(60.0, (float) $voidLedgerRow->balance_after);
    }
}
