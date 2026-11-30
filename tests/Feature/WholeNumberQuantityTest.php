<?php

namespace Tests\Feature;

use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Livewire\PurchaseImport\PurchaseOrderManagement;
use App\Models\Branch;
use App\Models\Counter;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptNote;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use App\Support\QuantityFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class WholeNumberQuantityTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Branch $branch;
    protected Warehouse $warehouse;
    protected Supplier $supplier;
    protected Product $product;
    protected Uom $nos;
    protected Uom $ctn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::where('username', 'admin')->first() ?: User::firstOrFail();
        $superAdmin = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->user->hasRole('Super Admin')) {
            $this->user->roles()->attach($superAdmin->role_id);
        }

        $this->branch = Branch::where('branch_code', 'BR-MCT')->first() ?: Branch::firstOrFail();
        $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->firstOrFail();
        $this->supplier = Supplier::firstOrCreate(['supplier_code' => 'SUP-WN-01'], [
            'supplier_name' => 'Whole Number Supplier',
            'currency_code' => 'OMR',
            'is_active' => true,
        ]);

        $this->nos = Uom::firstOrCreate(['uom_code' => 'NOS'], ['uom_name' => 'Numbers', 'is_active' => true]);
        $this->ctn = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'is_active' => true]);

        $this->product = Product::firstOrCreate(['sku_code' => 'SKU-WN-24'], [
            'product_name' => 'Whole Number Test Product 24pk',
            'category_id' => 1,
            'base_uom_id' => $this->nos->uom_id,
            'default_uom_id' => $this->ctn->uom_id,
            'is_active' => true,
        ]);

        UomConversion::firstOrCreate([
            'product_id' => $this->product->product_id,
            'from_uom_id' => $this->ctn->uom_id,
            'to_uom_id' => $this->nos->uom_id,
        ], [
            'conversion_factor' => 24.0,
            'is_active' => true,
        ]);
    }

    public function test_quantity_formatter_returns_whole_numbers_without_decimals(): void
    {
        $this->assertSame('10 CTN + 6 NOS (246 NOS)', QuantityFormatter::format(246.00, $this->product));
        $this->assertSame('12 NOS', QuantityFormatter::format(12.0, $this->product));
        $this->assertSame('10 CTN / 6 NOS', QuantityFormatter::formatCompact(246.00, $this->product));
    }

    public function test_po_grn_and_pos_reject_decimal_quantity_with_whole_number_message(): void
    {
        $this->actingAs($this->user);

        // 1. PO rejects 2.5
        Livewire::test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string) $this->supplier->supplier_id)
            ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
            ->set('items.0.product_id', (string) $this->product->product_id)
            ->set('items.0.entered_uom_id', $this->ctn->uom_id)
            ->set('items.0.entered_quantity', 2.5)
            ->set('items.0.unit_cost', 2.000)
            ->call('savePurchaseOrder')
            ->assertHasErrors(['items.0.entered_quantity'])
            ->assertSee('Quantity must be a whole number.');

        // Create valid approved PO for GRN test
        $po = PurchaseOrder::create([
            'po_number' => 'PO-WN-2026-0001',
            'supplier_id' => $this->supplier->supplier_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'order_date' => date('Y-m-d'),
            'currency_code' => 'OMR',
            'status' => 'APPROVED',
            'created_by' => $this->user->user_id,
        ]);
        PurchaseOrderItem::create([
            'po_id' => $po->po_id,
            'product_id' => $this->product->product_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'entered_uom_id' => $this->ctn->uom_id,
            'entered_quantity' => 2,
            'conversion_factor' => 24.0,
            'quantity_ordered' => 48,
            'quantity_received' => 0,
            'unit_cost' => 2.000,
        ]);

        // 2. GRN rejects 2.5
        Livewire::test(GoodsReceiptManagement::class)
            ->call('openCreateModal')
            ->set('po_id', (string) $po->po_id)
            ->set('items.0.entered_quantity', 2.5)
            ->call('saveGrn')
            ->assertHasErrors(['items.0.entered_quantity'])
            ->assertSee('Quantity must be a whole number.');

        // 3. POS checkout rejects 2.5
        $counter = Counter::where('branch_id', $this->branch->branch_id)->firstOrFail();
        app(ShiftService::class)->open($this->user, $counter->counter_id, 50.000);

        $response = $this->withoutMiddleware()->actingAs($this->user)->postJson(route('pos.checkout'), [
            'cart' => [
                [
                    'product_id' => $this->product->product_id,
                    'quantity' => 2.5,
                    'unit_price' => 2.000,
                ],
            ],
            'payment' => [
                'method' => 'CASH',
                'cash_amount' => 100.000,
            ],
            'counter_id' => $counter->counter_id,
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Quantity must be a whole number.', json_encode($response->json()));
    }

    public function test_po_and_grn_view_modals_render_no_decimal_zeros_in_quantity_cells(): void
    {
        $this->actingAs($this->user);

        $po = PurchaseOrder::create([
            'po_number' => 'PO-WN-2026-0002',
            'supplier_id' => $this->supplier->supplier_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'order_date' => date('Y-m-d'),
            'currency_code' => 'OMR',
            'status' => 'COMPLETED',
            'created_by' => $this->user->user_id,
        ]);
        $poItem = PurchaseOrderItem::create([
            'po_id' => $po->po_id,
            'product_id' => $this->product->product_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'entered_uom_id' => $this->nos->uom_id,
            'entered_quantity' => 246,
            'conversion_factor' => 1.0,
            'quantity_ordered' => 246,
            'quantity_received' => 246,
            'unit_cost' => 1.250,
        ]);

        $poHtml = Livewire::test(PurchaseOrderManagement::class)
            ->call('viewPurchaseOrder', $po->po_id)
            ->html();

        // Extract quantity cells inside the PO view modal table and ensure no ".00" appears in quantities
        $this->assertStringContainsString('10 CTN', $poHtml);
        $this->assertStringContainsString('6 NOS', $poHtml);
        $this->assertStringContainsString('(246 NOS)', $poHtml);
        $this->assertStringNotContainsString('246.00', $poHtml);
        $this->assertStringNotContainsString('10.00', $poHtml);

        $batch = StockBatch::firstOrCreate([
            'batch_number' => 'BATCH-WN-VIEW',
        ], [
            'product_id' => $this->product->product_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'duty_status' => 'DUTY_PAID',
            'expiry_date' => now()->addYear(),
        ]);

        $grn = GoodsReceiptNote::create([
            'grn_number' => 'GRN-WN-2026-0001',
            'po_id' => $po->po_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'received_date' => date('Y-m-d'),
            'received_by' => $this->user->user_id,
            'has_discrepancy' => false,
        ]);

        GoodsReceiptItem::create([
            'grn_id' => $grn->grn_id,
            'po_item_id' => $poItem->po_item_id,
            'product_id' => $this->product->product_id,
            'batch_id' => $batch->batch_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'entered_uom_id' => $this->nos->uom_id,
            'entered_quantity' => 246,
            'conversion_factor' => 1.0,
            'quantity_received' => 246,
            'quantity_ordered' => 246,
        ]);

        app(StockLedgerService::class)->recordIntake(
            warehouseId: $this->warehouse->warehouse_id,
            productId: $this->product->product_id,
            batchId: $batch->batch_id,
            quantity: 246,
            meta: ['movement_type' => 'INTAKE_GRN', 'user_id' => $this->user->user_id]
        );

        $grnHtml = Livewire::test(GoodsReceiptManagement::class)
            ->call('openViewModal', $grn->grn_id)
            ->html();

        $this->assertStringContainsString('10 CTN', $grnHtml);
        $this->assertStringContainsString('(246 NOS)', $grnHtml);
        $this->assertStringNotContainsString('246.00', $grnHtml);
        $this->assertStringNotContainsString('10.00', $grnHtml);

        $shipment = \App\Models\ImportShipment::create([
            'shipment_ref' => 'SHIP-WN-2026-0001',
            'po_id' => $po->po_id,
            'port_of_entry' => 'Sohar Port Customs Station',
            'stage' => 'CUSTOMS_CLEARANCE',
            'eta_date' => now()->addDays(14)->toDateString(),
        ]);

        $shipmentHtml = Livewire::test(\App\Livewire\PurchaseImport\ImportShipmentManagement::class)
            ->call('viewShipment', $shipment->shipment_id)
            ->html();

        $this->assertStringContainsString('CTN', $shipmentHtml);
        $this->assertStringContainsString('10 CTN', $shipmentHtml);
        $this->assertStringContainsString('(246 NOS)', $shipmentHtml);
        $this->assertStringNotContainsString('246.00', $shipmentHtml);
        $this->assertStringNotContainsString('10.00', $shipmentHtml);
    }

    public function test_migration_rounds_fractional_quantity_row_to_whole_number(): void
    {
        $po = PurchaseOrder::create([
            'po_number' => 'PO-WN-MIG-TEST',
            'supplier_id' => $this->supplier->supplier_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'order_date' => date('Y-m-d'),
            'currency_code' => 'OMR',
            'status' => 'DRAFT',
            'created_by' => $this->user->user_id,
        ]);

        $poItemId = DB::table('purchase_order_items')->insertGetId([
            'po_id' => $po->po_id,
            'product_id' => $this->product->product_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'entered_uom_id' => $this->nos->uom_id,
            'entered_quantity' => 12.50,
            'conversion_factor' => 1.0,
            'quantity_ordered' => 12.50,
            'quantity_received' => 0,
            'unit_cost' => 1.000,
        ]);

        // Re-run the rounding migration
        $migration = require database_path('migrations/2026_11_26_000004_round_quantities_to_whole_numbers.php');
        $migration->up();

        $row = DB::table('purchase_order_items')->where('po_item_id', $poItemId)->first();
        $this->assertEquals(13, (int) $row->entered_quantity);
        $this->assertEquals(13, (int) $row->quantity_ordered);
    }
}
