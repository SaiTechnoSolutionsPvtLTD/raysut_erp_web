<?php

namespace Tests\Feature;

use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Models\GoodsReceiptNote;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GoodsReceiptManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_goods_receipt_screen_renders_with_metrics_and_table(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();

        Livewire::actingAs($user)
            ->test(GoodsReceiptManagement::class)
            ->assertStatus(200)
            ->assertSee('Goods Receipt Notes (GRN)')
            ->assertSee('Total GRNs Posted')
            ->assertSee('GRN-2026-0001');
    }

    public function test_can_create_new_goods_receipt_note_with_items_and_batches(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $po = PurchaseOrder::with('items')->firstOrFail();
        $warehouse = Warehouse::firstOrFail();

        Livewire::actingAs($user)
            ->test(GoodsReceiptManagement::class)
            ->call('openCreateModal')
            ->set('po_id', (string) $po->po_id)
            ->set('warehouse_id', (string) $warehouse->warehouse_id)
            ->set('received_date', '2026-04-15')
            ->set('received_by', (string) $user->user_id)
            ->call('saveGrn')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('goods_receipt_notes', [
            'po_id' => $po->po_id,
            'warehouse_id' => $warehouse->warehouse_id,
            'received_date' => '2026-04-15 00:00:00',
        ]);
    }

    public function test_auto_flags_discrepancy_when_received_quantity_differs_from_ordered(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $po = PurchaseOrder::with('items')->firstOrFail();
        $warehouse = Warehouse::firstOrFail();

        $component = Livewire::actingAs($user)
            ->test(GoodsReceiptManagement::class)
            ->call('openCreateModal')
            ->set('po_id', (string) $po->po_id);

        $items = $component->get('items');
        if (count($items) > 0) {
            $items[0]['quantity_received'] = (float) $items[0]['quantity_ordered'] - 10.0;
        }

        $component->set('items', $items)
            ->call('saveGrn')
            ->assertHasNoErrors();

        $lastGrn = GoodsReceiptNote::latest('grn_id')->first();
        $this->assertTrue((bool) $lastGrn->has_discrepancy);
    }

    public function test_can_view_goods_receipt_details(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $grn = GoodsReceiptNote::firstOrFail();

        Livewire::actingAs($user)
            ->test(GoodsReceiptManagement::class)
            ->call('openViewModal', $grn->grn_id)
            ->assertSet('showViewModal', true)
            ->assertSet('view_grn_id', $grn->grn_id)
            ->assertSee($grn->grn_number);
    }

    public function test_can_edit_goods_receipt_note(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $grn = GoodsReceiptNote::firstOrFail();

        Livewire::actingAs($user)
            ->test(GoodsReceiptManagement::class)
            ->call('openEditModal', $grn->grn_id)
            ->assertSet('isEdit', true)
            ->set('received_date', '2026-05-01')
            ->call('saveGrn')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('goods_receipt_notes', [
            'grn_id' => $grn->grn_id,
            'received_date' => '2026-05-01 00:00:00',
        ]);
    }

    public function test_can_delete_goods_receipt_note(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $grn = GoodsReceiptNote::firstOrFail();

        Livewire::actingAs($user)
            ->test(GoodsReceiptManagement::class)
            ->call('confirmDelete', $grn->grn_id)
            ->assertSet('showItemDeleteModal', true)
            ->call('executeDeleteItem')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('goods_receipt_notes', [
            'grn_id' => $grn->grn_id,
        ]);
    }

    public function test_goods_receipt_posting_sets_stock_batch_cost_per_unit_when_none_exists(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $po = PurchaseOrder::with('items')->firstOrFail();
        $warehouse = Warehouse::firstOrFail();

        $batchNumber = 'BATCH-COST-TEST-' . uniqid();

        $component = Livewire::actingAs($user)
            ->test(GoodsReceiptManagement::class)
            ->call('openCreateModal')
            ->set('po_id', (string) $po->po_id)
            ->set('warehouse_id', (string) $warehouse->warehouse_id)
            ->set('received_date', '2026-04-20');

        $items = $component->get('items');
        if (count($items) > 0) {
            $items[0]['batch_number'] = $batchNumber;
            $items[0]['unit_cost'] = 14.750;
            $items[0]['quantity_received'] = 10.0;
        }

        $component->set('items', $items)
            ->call('saveGrn')
            ->assertHasNoErrors();

        $batch = \App\Models\StockBatch::where('batch_number', $batchNumber)->first();
        $this->assertNotNull($batch);
        $this->assertEquals(14.750, (float) $batch->cost_per_unit);
    }

    public function test_partial_receipt_in_cartons_updates_base_quantity_and_po_balance(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $supplier = \App\Models\Supplier::firstOrFail();
        $warehouse = Warehouse::firstOrFail();
        $btl = \App\Models\Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
        $ctn = \App\Models\Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'is_active' => true]);

        $product = \App\Models\Product::create([
            'sku_code' => 'SKU-GRN-CTN-01',
            'product_name' => 'GRN Carton Test Product',
            'category_id' => 1,
            'base_uom_id' => $btl->uom_id,
            'default_uom_id' => $ctn->uom_id,
            'is_active' => true,
        ]);

        \App\Models\UomConversion::create([
            'product_id' => $product->product_id,
            'from_uom_id' => $ctn->uom_id,
            'to_uom_id' => $btl->uom_id,
            'conversion_factor' => 12.000000,
            'is_active' => true,
        ]);

        $po = PurchaseOrder::create([
            'po_number' => 'PO-GRN-DUAL-01',
            'supplier_id' => $supplier->supplier_id,
            'warehouse_id' => $warehouse->warehouse_id,
            'order_date' => '2026-04-01',
            'currency_code' => 'OMR',
            'status' => 'APPROVED',
            'created_by' => $user->user_id,
        ]);

        $poItem = PurchaseOrderItem::create([
            'po_id' => $po->po_id,
            'product_id' => $product->product_id,
            'entered_uom_id' => $ctn->uom_id,
            'entered_quantity' => 10,
            'conversion_factor' => 12.0,
            'quantity_ordered' => 120, // 10 CTN = 120 BTL
            'quantity_received' => 0,
            'unit_cost' => 5.000,
        ]);

        // Receive 4 CTN (48 base units)
        Livewire::actingAs($user)
            ->test(GoodsReceiptManagement::class)
            ->call('openCreateModal')
            ->set('po_id', (string)$po->po_id)
            ->set('warehouse_id', (string)$warehouse->warehouse_id)
            ->set('received_date', '2026-04-10')
            ->set('items.0.entered_uom_id', $ctn->uom_id)
            ->set('items.0.conversion_factor', 12.0)
            ->set('items.0.entered_quantity', 4)
            ->call('saveGrn')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('goods_receipt_items', [
            'po_item_id' => $poItem->po_item_id,
            'entered_uom_id' => $ctn->uom_id,
            'entered_quantity' => 4.00,
            'conversion_factor' => 12.000000,
            'quantity_received' => 48.00,
        ]);

        $this->assertEquals(48.00, (float)$poItem->fresh()->quantity_received);
        $this->assertEquals('PARTIALLY_RECEIVED', $po->fresh()->status);
    }
}
