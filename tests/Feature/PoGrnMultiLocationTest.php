<?php

namespace Tests\Feature;

use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Livewire\PurchaseImport\PurchaseOrderManagement;
use App\Models\Branch;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptNote;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderItemLocation;
use App\Models\Role;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PoGrnMultiLocationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Supplier $supplier;
    protected Warehouse $whPrimary;
    protected Warehouse $whSecondary;
    protected Product $product;
    protected Uom $baseUom;
    protected Uom $cartonUom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::where('username', 'admin')->first()
            ?: User::firstOrFail();

        $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->user->hasRole('Super Admin')) {
            $this->user->roles()->attach($superAdminRole->role_id);
        }

        $branch = Branch::firstOrFail();

        $this->whPrimary = Warehouse::create([
            'company_id' => $branch->company_id,
            'branch_id' => $branch->branch_id,
            'warehouse_code' => 'WH-ML-01',
            'warehouse_name' => 'Muscat Primary Depot',
            'warehouse_type' => 'DOMESTIC_DUTY_PAID',
            'is_active' => true,
        ]);

        $this->whSecondary = Warehouse::create([
            'company_id' => $branch->company_id,
            'branch_id' => $branch->branch_id,
            'warehouse_code' => 'WH-ML-02',
            'warehouse_name' => 'Salalah Secondary Depot',
            'warehouse_type' => 'DOMESTIC_DUTY_PAID',
            'is_active' => true,
        ]);

        $this->supplier = Supplier::firstOrCreate(['supplier_code' => 'SUP-ML-TEST'], [
            'supplier_name' => 'Multi Location Imports LLC',
            'currency_code' => 'OMR',
            'country' => 'UAE',
            'is_active' => true,
        ]);

        $this->baseUom = Uom::firstOrCreate(['uom_code' => 'NOS'], ['uom_name' => 'Numbers', 'is_active' => true]);
        $this->cartonUom = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'is_active' => true]);

        $this->product = Product::firstOrCreate(['sku_code' => 'SKU-ML-12'], [
            'product_name' => 'Multi Location Reserve Whisky',
            'category_id' => 1,
            'base_uom_id' => $this->baseUom->uom_id,
            'default_uom_id' => $this->cartonUom->uom_id,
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
    }

    public function test_po_line_split_across_2_warehouses_validates_sum_and_persists(): void
    {
        $this->actingAs($this->user);

        // 3 CTN = 36 NOS ordered
        $component = Livewire::test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string) $this->supplier->supplier_id)
            ->set('warehouse_id', (string) $this->whPrimary->warehouse_id)
            ->set('status', 'APPROVED')
            ->set('items.0.product_id', (string) $this->product->product_id)
            ->set('items.0.entered_uom_id', $this->cartonUom->uom_id)
            ->set('items.0.entered_quantity', 3)
            ->set('items.0.unit_cost', 2.500)
            // Split: 2 CTN (24 NOS) to Primary, 0.5 CTN (6 NOS) to Secondary -> sum = 30 != 36
            ->set('items.0.locations.0.warehouse_id', (string) $this->whPrimary->warehouse_id)
            ->set('items.0.locations.0.entered_uom_id', $this->cartonUom->uom_id)
            ->set('items.0.locations.0.entered_quantity', 2)
            ->call('addItemLocation', 0)
            ->set('items.0.locations.1.warehouse_id', (string) $this->whSecondary->warehouse_id)
            ->set('items.0.locations.1.entered_uom_id', $this->baseUom->uom_id)
            ->set('items.0.locations.1.entered_quantity', 6)
            ->call('savePurchaseOrder')
            ->assertHasErrors(['items.0.locations']);

        // Fix second location to 12 NOS (24 + 12 = 36 NOS)
        $component
            ->set('items.0.locations.1.entered_quantity', 12)
            ->call('savePurchaseOrder')
            ->assertHasNoErrors();

        $po = PurchaseOrder::latest('po_id')->firstOrFail();
        $poItem = $po->items()->firstOrFail();

        $this->assertEquals(36.0, (float) $poItem->quantity_ordered);
        $this->assertNull($poItem->warehouse_id);
        $this->assertEquals(2, $poItem->locations()->count());

        $this->assertDatabaseHas('purchase_order_item_locations', [
            'po_item_id' => $poItem->po_item_id,
            'warehouse_id' => $this->whPrimary->warehouse_id,
            'quantity_base' => 24.00,
        ]);
        $this->assertDatabaseHas('purchase_order_item_locations', [
            'po_item_id' => $poItem->po_item_id,
            'warehouse_id' => $this->whSecondary->warehouse_id,
            'quantity_base' => 12.00,
        ]);

        // List & view modal show Primary + extra location badge
        Livewire::test(PurchaseOrderManagement::class)
            ->assertSee('Primary:')
            ->assertSee('+1 more location')
            ->call('viewPurchaseOrder', $po->po_id)
            ->assertSee($this->whPrimary->warehouse_name)
            ->assertSee($this->whSecondary->warehouse_name)
            ->assertSee('2 CTN')
            ->assertSee('24 NOS')
            ->assertSee('1 CTN')
            ->assertSee('12 NOS');
    }

    public function test_grn_receives_same_po_line_into_2_warehouses_and_creates_2_ledger_and_stock_rows(): void
    {
        $this->actingAs($this->user);

        // Create split PO: 36 NOS (24 Primary + 12 Secondary)
        $po = PurchaseOrder::create([
            'po_number' => 'PO-ML-2026-0001',
            'supplier_id' => $this->supplier->supplier_id,
            'warehouse_id' => $this->whPrimary->warehouse_id,
            'order_date' => date('Y-m-d'),
            'currency_code' => 'OMR',
            'status' => 'APPROVED',
            'created_by' => $this->user->user_id,
        ]);

        $poItem = PurchaseOrderItem::create([
            'po_id' => $po->po_id,
            'product_id' => $this->product->product_id,
            'entered_uom_id' => $this->cartonUom->uom_id,
            'entered_quantity' => 3,
            'conversion_factor' => 12.0,
            'quantity_ordered' => 36.0,
            'quantity_received' => 0.0,
            'unit_cost' => 3.000,
        ]);

        PurchaseOrderItemLocation::create([
            'po_item_id' => $poItem->po_item_id,
            'warehouse_id' => $this->whPrimary->warehouse_id,
            'entered_quantity' => 2,
            'entered_uom_id' => $this->cartonUom->uom_id,
            'conversion_factor' => 12.0,
            'quantity_base' => 24.0,
        ]);

        PurchaseOrderItemLocation::create([
            'po_item_id' => $poItem->po_item_id,
            'warehouse_id' => $this->whSecondary->warehouse_id,
            'entered_quantity' => 1,
            'entered_uom_id' => $this->cartonUom->uom_id,
            'conversion_factor' => 12.0,
            'quantity_base' => 12.0,
        ]);

        // Select PO in GRN -> prefills 2 lines (one per PO location)
        $grnTest = Livewire::test(GoodsReceiptManagement::class)
            ->call('openCreateModal')
            ->set('po_id', (string) $po->po_id)
            ->assertCount('items', 2)
            ->assertSet('items.0.warehouse_id', (string) $this->whPrimary->warehouse_id)
            ->assertSet('items.0.quantity_received', 24.0)
            ->assertSet('items.1.warehouse_id', (string) $this->whSecondary->warehouse_id)
            ->assertSet('items.1.quantity_received', 12.0)
            ->set('items.0.batch_number', 'BATCH-ML-A')
            ->set('items.1.batch_number', 'BATCH-ML-B')
            ->call('saveGrn')
            ->assertHasNoErrors();

        $grn = GoodsReceiptNote::latest('grn_id')->firstOrFail();
        $this->assertFalse((bool) $grn->has_discrepancy);
        $this->assertEquals(2, $grn->items()->count());

        // 2 stock_ledger rows & 2 warehouse_stock rows
        $this->assertEquals(1, StockLedger::where('warehouse_id', $this->whPrimary->warehouse_id)->where('product_id', $this->product->product_id)->where('quantity', 24.0)->count());
        $this->assertEquals(1, StockLedger::where('warehouse_id', $this->whSecondary->warehouse_id)->where('product_id', $this->product->product_id)->where('quantity', 12.0)->count());

        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $this->whPrimary->warehouse_id,
            'product_id' => $this->product->product_id,
            'quantity_on_hand' => 24.00,
        ]);
        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $this->whSecondary->warehouse_id,
            'product_id' => $this->product->product_id,
            'quantity_on_hand' => 12.00,
        ]);

        // PO status is COMPLETED and list shows Multiple (2), warehouse filter matches both
        $this->assertEquals('COMPLETED', $po->fresh()->status);

        Livewire::test(GoodsReceiptManagement::class)
            ->assertSee('Multiple (2)')
            ->set('warehouse_filter', (string) $this->whSecondary->warehouse_id)
            ->assertSee($grn->grn_number);
    }

    public function test_po_status_becomes_partially_received_then_completed_across_2_grns(): void
    {
        $this->actingAs($this->user);

        $po = PurchaseOrder::create([
            'po_number' => 'PO-ML-2026-0002',
            'supplier_id' => $this->supplier->supplier_id,
            'warehouse_id' => $this->whPrimary->warehouse_id,
            'order_date' => date('Y-m-d'),
            'currency_code' => 'OMR',
            'status' => 'APPROVED',
            'created_by' => $this->user->user_id,
        ]);

        $poItem = PurchaseOrderItem::create([
            'po_id' => $po->po_id,
            'product_id' => $this->product->product_id,
            'entered_uom_id' => $this->cartonUom->uom_id,
            'entered_quantity' => 2,
            'conversion_factor' => 12.0,
            'quantity_ordered' => 24.0,
            'quantity_received' => 0.0,
            'unit_cost' => 3.000,
        ]);

        PurchaseOrderItemLocation::create([
            'po_item_id' => $poItem->po_item_id,
            'warehouse_id' => $this->whPrimary->warehouse_id,
            'entered_quantity' => 1,
            'entered_uom_id' => $this->cartonUom->uom_id,
            'conversion_factor' => 12.0,
            'quantity_base' => 12.0,
        ]);

        PurchaseOrderItemLocation::create([
            'po_item_id' => $poItem->po_item_id,
            'warehouse_id' => $this->whSecondary->warehouse_id,
            'entered_quantity' => 1,
            'entered_uom_id' => $this->cartonUom->uom_id,
            'conversion_factor' => 12.0,
            'quantity_base' => 12.0,
        ]);

        // GRN 1: Receive only Location 1 (Primary: 1 CTN = 12 NOS), 0 at Location 2
        Livewire::test(GoodsReceiptManagement::class)
            ->call('openCreateModal')
            ->set('po_id', (string) $po->po_id)
            ->set('items.0.entered_quantity', 1)
            ->set('items.1.entered_quantity', 0)
            ->call('saveGrn')
            ->assertHasNoErrors();

        $this->assertEquals('PARTIALLY_RECEIVED', $po->fresh()->status);
        $this->assertEquals(12.0, (float) $poItem->fresh()->quantity_received);

        // GRN 2: Receive remaining Location 2 (Secondary: 1 CTN = 12 NOS)
        Livewire::test(GoodsReceiptManagement::class)
            ->call('openCreateModal')
            ->set('po_id', (string) $po->po_id)
            ->assertSet('items.0.entered_quantity', 0.0)
            ->assertSet('items.1.entered_quantity', 1.0)
            ->call('saveGrn')
            ->assertHasNoErrors();

        $this->assertEquals('COMPLETED', $po->fresh()->status);
        $this->assertEquals(24.0, (float) $poItem->fresh()->quantity_received);
    }

    public function test_old_single_warehouse_po_and_grn_still_works(): void
    {
        $this->actingAs($this->user);

        // PO created in single primary warehouse (no manual locations call)
        Livewire::test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string) $this->supplier->supplier_id)
            ->set('warehouse_id', (string) $this->whPrimary->warehouse_id)
            ->set('status', 'APPROVED')
            ->set('items.0.product_id', (string) $this->product->product_id)
            ->set('items.0.entered_uom_id', $this->baseUom->uom_id)
            ->set('items.0.entered_quantity', 10)
            ->set('items.0.unit_cost', 2.000)
            ->call('savePurchaseOrder')
            ->assertHasNoErrors();

        $po = PurchaseOrder::latest('po_id')->firstOrFail();
        $poItem = $po->items()->firstOrFail();
        $this->assertEquals($this->whPrimary->warehouse_id, $poItem->warehouse_id);

        Livewire::test(GoodsReceiptManagement::class)
            ->call('openCreateModal')
            ->set('po_id', (string) $po->po_id)
            ->set('warehouse_id', (string) $this->whPrimary->warehouse_id)
            ->call('saveGrn')
            ->assertHasNoErrors();

        $this->assertEquals('COMPLETED', $po->fresh()->status);
        $this->assertDatabaseHas('warehouse_stock', [
            'warehouse_id' => $this->whPrimary->warehouse_id,
            'product_id' => $this->product->product_id,
            'quantity_on_hand' => 10.00,
        ]);
    }
}
