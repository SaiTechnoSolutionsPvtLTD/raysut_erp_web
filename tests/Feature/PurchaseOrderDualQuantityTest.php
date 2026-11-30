<?php

namespace Tests\Feature;

use App\Livewire\PurchaseImport\PurchaseOrderManagement;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\SupplierPrice;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PurchaseOrderDualQuantityTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Supplier $supplier;
    protected Warehouse $warehouse;
    protected Uom $btl;
    protected Uom $ctn;
    protected Product $productWithCarton;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $this->supplier = Supplier::firstOrFail();
        $this->warehouse = Warehouse::firstOrFail();

        $this->btl = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'uom_type' => 'COUNT', 'is_active' => true]);
        $this->ctn = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'uom_type' => 'COUNT', 'is_active' => true]);

        $cat = ProductCategory::firstOrCreate(['category_name' => 'Spirits']);

        $this->productWithCarton = Product::create([
            'sku_code' => 'SKU-PO-DUAL-01',
            'product_name' => 'Dual Unit Whisky 750ml',
            'category_id' => $cat->category_id,
            'base_uom_id' => $this->btl->uom_id,
            'default_uom_id' => $this->ctn->uom_id,
            'is_active' => true,
        ]);

        UomConversion::create([
            'product_id' => $this->productWithCarton->product_id,
            'from_uom_id' => $this->ctn->uom_id,
            'to_uom_id' => $this->btl->uom_id,
            'conversion_factor' => 12.000000,
            'is_active' => true,
        ]);
    }

    public function test_create_po_with_carton_unit_stores_base_qty_from_factor(): void
    {
        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string)$this->supplier->supplier_id)
            ->set('warehouse_id', (string)$this->warehouse->warehouse_id)
            ->set('order_date', '2026-04-01')
            ->set('items', [
                [
                    'po_item_id' => null,
                    'product_id' => (string)$this->productWithCarton->product_id,
                    'entered_uom_id' => $this->ctn->uom_id,
                    'entered_quantity' => 10,
                    'conversion_factor' => 12.000000,
                    'quantity_ordered' => 120, // 10 * 12
                    'unit_cost' => 5.000,
                ]
            ])
            ->call('savePurchaseOrder')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_order_items', [
            'product_id' => $this->productWithCarton->product_id,
            'entered_uom_id' => $this->ctn->uom_id,
            'entered_quantity' => 10.00,
            'conversion_factor' => 12.000000,
            'quantity_ordered' => 120.00,
            'unit_cost' => 5.000,
        ]);
    }

    public function test_edit_po_changes_unit_and_recomputes_base_qty(): void
    {
        $po = PurchaseOrder::create([
            'po_number' => 'PO-TEST-EDIT-DUAL',
            'supplier_id' => $this->supplier->supplier_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'order_date' => '2026-04-01',
            'currency_code' => 'OMR',
            'status' => 'DRAFT',
            'created_by' => $this->user->user_id,
        ]);

        $item = PurchaseOrderItem::create([
            'po_id' => $po->po_id,
            'product_id' => $this->productWithCarton->product_id,
            'entered_uom_id' => $this->ctn->uom_id,
            'entered_quantity' => 10,
            'conversion_factor' => 12.0,
            'quantity_ordered' => 120,
            'quantity_received' => 0,
            'unit_cost' => 5.000,
        ]);

        // Edit PO: change unit to Base (BTL), entered qty = 50
        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('editPurchaseOrder', $po->po_id)
            ->set("items.0.entered_uom_id", $this->btl->uom_id)
            ->set("items.0.conversion_factor", 1.0)
            ->set("items.0.entered_quantity", 50)
            ->call('savePurchaseOrder')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_order_items', [
            'po_item_id' => $item->po_item_id,
            'entered_uom_id' => $this->btl->uom_id,
            'entered_quantity' => 50.00,
            'conversion_factor' => 1.000000,
            'quantity_ordered' => 50.00,
        ]);
    }

    public function test_server_ignores_tampered_base_qty_and_computes_from_factor(): void
    {
        // Client tries to submit entered_quantity = 5, but tampered base quantity_ordered = 9999
        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string)$this->supplier->supplier_id)
            ->set('warehouse_id', (string)$this->warehouse->warehouse_id)
            ->set('order_date', '2026-04-01')
            ->set('items', [
                [
                    'po_item_id' => null,
                    'product_id' => (string)$this->productWithCarton->product_id,
                    'entered_uom_id' => $this->ctn->uom_id,
                    'entered_quantity' => 5,
                    'conversion_factor' => 12.000000,
                    'quantity_ordered' => 9999, // tampered!
                    'unit_cost' => 5.000,
                ]
            ])
            ->call('savePurchaseOrder')
            ->assertHasNoErrors();

        // Must strictly be 5 * 12 = 60, not 9999
        $this->assertDatabaseHas('purchase_order_items', [
            'product_id' => $this->productWithCarton->product_id,
            'entered_quantity' => 5.00,
            'quantity_ordered' => 60.00,
        ]);
        $this->assertDatabaseMissing('purchase_order_items', [
            'quantity_ordered' => 9999.00,
        ]);
    }

    public function test_supplier_price_tier_uses_base_quantity(): void
    {
        // Create tiered pricing for supplier: tier 1 (qty 1..99): 10.000 OMR; tier 2 (qty >= 100): 8.000 OMR
        SupplierPrice::create([
            'supplier_id' => $this->supplier->supplier_id,
            'product_id' => $this->productWithCarton->product_id,
            'min_quantity' => 1,
            'unit_price' => 10.000,
            'currency_code' => $this->supplier->currency_code ?: 'OMR',
            'effective_from' => '2026-01-01',
            'is_active' => true,
        ]);

        SupplierPrice::create([
            'supplier_id' => $this->supplier->supplier_id,
            'product_id' => $this->productWithCarton->product_id,
            'min_quantity' => 100,
            'unit_price' => 8.000,
            'currency_code' => $this->supplier->currency_code ?: 'OMR',
            'effective_from' => '2026-01-01',
            'is_active' => true,
        ]);

        // Enter 10 CTN -> 120 base units -> should pick tier 2 (8.000 OMR)
        $component = Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string)$this->supplier->supplier_id)
            ->set('items.0.product_id', (string)$this->productWithCarton->product_id)
            ->set('items.0.entered_uom_id', $this->ctn->uom_id)
            ->set('items.0.entered_quantity', 10);

        $this->assertEquals(120.0, (float)$component->get('items.0.quantity_ordered'));
        $this->assertEquals(8.000, (float)$component->get('items.0.unit_cost'));
    }

    public function test_view_modal_renders_carton_and_base_breakdown(): void
    {
        $po = PurchaseOrder::create([
            'po_number' => 'PO-TEST-VIEW-DUAL',
            'supplier_id' => $this->supplier->supplier_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'order_date' => '2026-04-01',
            'currency_code' => 'OMR',
            'status' => 'DRAFT',
            'created_by' => $this->user->user_id,
        ]);

        // 246 bottles with factor 12: 20 CTN + 6 BTL (246 BTL)
        PurchaseOrderItem::create([
            'po_id' => $po->po_id,
            'product_id' => $this->productWithCarton->product_id,
            'entered_uom_id' => $this->btl->uom_id,
            'entered_quantity' => 246,
            'conversion_factor' => 1.0,
            'quantity_ordered' => 246,
            'quantity_received' => 0,
            'unit_cost' => 5.000,
        ]);

        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('viewPurchaseOrder', $po->po_id)
            ->assertStatus(200)
            ->assertSee('Ordered (CTN | NOS)')
            ->assertSee('Received (CTN | NOS)')
            ->assertSee('Balance (CTN | NOS)')
            ->assertSee('20 CTN')
            ->assertSee('6 BTL')
            ->assertSee('(246 BTL)');
    }
}
