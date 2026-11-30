<?php

namespace Tests\Feature;

use App\Livewire\PurchaseImport\PurchaseOrderManagement;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PurchaseOrderPricingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Supplier $supplier;
    protected Warehouse $whPrimary;
    protected Warehouse $whSecondary;
    protected Uom $btl;
    protected Uom $ctn;
    protected ProductCategory $beerCat;
    protected ProductCategory $spiritsCat;
    protected Product $productWithCarton;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $this->supplier = Supplier::firstOrFail();
        $this->whPrimary = Warehouse::firstOrFail();
        $this->whSecondary = Warehouse::where('warehouse_id', '!=', $this->whPrimary->warehouse_id)->first()
            ?: Warehouse::create([
                'company_id' => $this->whPrimary->company_id,
                'branch_id' => $this->whPrimary->branch_id,
                'warehouse_code' => 'WH-TEST-SEC',
                'warehouse_name' => 'Secondary Test Warehouse',
                'warehouse_type' => 'DOMESTIC_DUTY_PAID',
                'is_active' => true,
            ]);

        $this->btl = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'uom_type' => 'COUNT', 'is_active' => true]);
        $this->ctn = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'uom_type' => 'COUNT', 'is_active' => true]);

        $this->beerCat = ProductCategory::firstOrCreate(['category_name' => 'Beer']);
        $this->spiritsCat = ProductCategory::firstOrCreate(['category_name' => 'Spirits']);

        $this->productWithCarton = Product::create([
            'sku_code' => 'SKU-PRICING-TEST',
            'product_name' => 'Pricing Test Lager 330ml',
            'category_id' => $this->beerCat->category_id,
            'base_uom_id' => $this->btl->uom_id,
            'default_uom_id' => $this->ctn->uom_id,
            'pack_size' => '24x330ml',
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

    /**
     * a. Unit = CTN: line total = cartons * carton price, unit_cost stored as base, entered_unit_price stored as carton price.
     */
    public function test_unit_equals_ctn_line_total_and_storage(): void
    {
        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string)$this->supplier->supplier_id)
            ->set('warehouse_id', (string)$this->whPrimary->warehouse_id)
            ->set('order_date', '2026-05-01')
            ->set('items.0.product_id', (string)$this->productWithCarton->product_id)
            ->set('items.0.entered_uom_id', $this->ctn->uom_id)
            ->set('items.0.entered_quantity', 10)
            ->set('items.0.entered_unit_price', 120.000)
            ->call('savePurchaseOrder')
            ->assertHasNoErrors();

        $po = PurchaseOrder::latest('po_id')->firstOrFail();
        $item = $po->items()->firstOrFail();

        // 10 cartons * 12 factor = 120 base bottles
        $this->assertEquals(120.0, (float)$item->quantity_ordered);
        $this->assertEquals(10.0, (float)$item->entered_quantity);
        // Cartons price = 120.000 OMR / CTN
        $this->assertEquals(120.000, (float)$item->entered_unit_price);
        // Base unit cost = 120 / 12 = 10.000000 OMR / BTL
        $this->assertEquals(10.000000, (float)$item->unit_cost);
        $this->assertEquals($this->ctn->uom_id, $item->entered_price_uom_id);
    }

    /**
     * b. Reopening a PO restores entered_unit_price and entered_price_uom_id exactly.
     */
    public function test_reopening_po_restores_entered_unit_price_and_price_uom_id(): void
    {
        $po = PurchaseOrder::create([
            'po_number' => 'PO-TEST-REOPEN',
            'supplier_id' => $this->supplier->supplier_id,
            'warehouse_id' => $this->whPrimary->warehouse_id,
            'order_date' => '2026-05-01',
            'currency_code' => 'OMR',
            'status' => 'DRAFT',
            'created_by' => $this->user->user_id,
        ]);

        PurchaseOrderItem::create([
            'po_id' => $po->po_id,
            'product_id' => $this->productWithCarton->product_id,
            'entered_uom_id' => $this->ctn->uom_id,
            'entered_quantity' => 10,
            'conversion_factor' => 12.0,
            'quantity_ordered' => 120,
            'quantity_received' => 0,
            'unit_cost' => 10.000000,
            'entered_unit_price' => 120.000,
            'entered_price_uom_id' => $this->ctn->uom_id,
        ]);

        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('editPurchaseOrder', $po->po_id)
            ->assertSet('items.0.entered_unit_price', 120.000)
            ->assertSet('items.0.entered_price_uom_id', $this->ctn->uom_id)
            ->assertSet('items.0.entered_quantity', 10.0)
            ->assertSet('items.0.quantity_ordered', 120.0);
    }

    /**
     * c. Switching unit converts displayed price and preserves line total.
     */
    public function test_switching_unit_converts_displayed_price_and_preserves_line_total(): void
    {
        $component = Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('items.0.product_id', (string)$this->productWithCarton->product_id)
            ->set('items.0.entered_uom_id', $this->ctn->uom_id)
            ->set('items.0.entered_quantity', 10)
            ->set('items.0.entered_unit_price', 120.000);

        // Initial CTN: 10 CTN * 120.000 = 1200.000
        $this->assertEquals(10, (float)$component->get('items.0.entered_quantity'));
        $this->assertEquals(120.000, (float)$component->get('items.0.entered_unit_price'));

        // Switch to base BTL (factor 1)
        $component->set('items.0.entered_uom_id', $this->btl->uom_id);

        // 10 CTN * 12 = 120 BTL, price = 120.000 / 12 = 10.000 / BTL
        $this->assertEquals(120, (float)$component->get('items.0.entered_quantity'));
        $this->assertEquals(10.000, (float)$component->get('items.0.entered_unit_price'));

        // Line total: 120 * 10.000 = 1200.000 (preserved!)
        $lineTotal = (float)$component->get('items.0.entered_quantity') * (float)$component->get('items.0.entered_unit_price');
        $this->assertEquals(1200.000, $lineTotal);

        // Switch back to CTN
        $component->set('items.0.entered_uom_id', $this->ctn->uom_id);
        $this->assertEquals(10, (float)$component->get('items.0.entered_quantity'));
        $this->assertEquals(120.000, (float)$component->get('items.0.entered_unit_price'));
        $this->assertEquals(1200.000, (float)$component->get('items.0.entered_quantity') * (float)$component->get('items.0.entered_unit_price'));
    }

    /**
     * d. Clear product resets row without errors.
     */
    public function test_clear_product_resets_row_without_errors(): void
    {
        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('items.0.product_id', (string)$this->productWithCarton->product_id)
            ->assertSet('items.0.product_id', (string)$this->productWithCarton->product_id)
            ->set('items.0.product_id', '')
            ->assertSet('items.0.product_id', '')
            ->assertSet('items.0.entered_quantity', 0)
            ->assertSet('items.0.entered_unit_price', 0.0)
            ->assertSet('items.0.locations.0.entered_quantity', 0)
            ->assertHasNoErrors();
    }

    /**
     * e. Duplicate product rejected with specific line reference.
     */
    public function test_duplicate_product_rejected_with_specific_line_reference(): void
    {
        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('items.0.product_id', (string)$this->productWithCarton->product_id)
            ->call('addItem')
            ->set('items.1.product_id', (string)$this->productWithCarton->product_id)
            ->assertHasErrors(['items.1.product_id' => 'Already added on line 1']);
    }

    /**
     * f. Location sum mismatch shows carton difference error.
     */
    public function test_location_sum_mismatch_shows_carton_difference_error(): void
    {
        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string)$this->supplier->supplier_id)
            ->set('warehouse_id', (string)$this->whPrimary->warehouse_id)
            ->set('order_date', '2026-05-01')
            ->set('items.0.product_id', (string)$this->productWithCarton->product_id)
            ->set('items.0.entered_uom_id', $this->ctn->uom_id)
            ->set('items.0.entered_quantity', 12) // 12 CTN = 144 BTL
            ->set('items.0.entered_unit_price', 10.000)
            // Put 10 CTN into location 0 (120 BTL), short by 2 CTN (24 BTL)
            ->set('items.0.locations.0.warehouse_id', (string)$this->whPrimary->warehouse_id)
            ->set('items.0.locations.0.entered_uom_id', $this->ctn->uom_id)
            ->set('items.0.locations.0.entered_quantity', 10)
            ->call('savePurchaseOrder')
            ->assertHasErrors(['items.0.locations'])
            ->assertSee('Allocated 10 CTN')
            ->assertSee('2 CTN short');
    }

    /**
     * g. Duplicate warehouse on same line rejected.
     */
    public function test_duplicate_warehouse_on_same_line_rejected(): void
    {
        Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string)$this->supplier->supplier_id)
            ->set('warehouse_id', (string)$this->whPrimary->warehouse_id)
            ->set('order_date', '2026-05-01')
            ->set('items.0.product_id', (string)$this->productWithCarton->product_id)
            ->set('items.0.entered_uom_id', $this->ctn->uom_id)
            ->set('items.0.entered_quantity', 10)
            ->set('items.0.entered_unit_price', 10.000)
            // 2 locations with the same warehouse
            ->set('items.0.locations.0.warehouse_id', (string)$this->whPrimary->warehouse_id)
            ->set('items.0.locations.0.entered_uom_id', $this->ctn->uom_id)
            ->set('items.0.locations.0.entered_quantity', 5)
            ->call('addItemLocation', 0)
            ->set('items.0.locations.1.warehouse_id', (string)$this->whPrimary->warehouse_id)
            ->set('items.0.locations.1.entered_uom_id', $this->ctn->uom_id)
            ->set('items.0.locations.1.entered_quantity', 5)
            ->call('savePurchaseOrder')
            ->assertHasErrors(['items.0.locations.1.warehouse_id']);
    }

    /**
     * h. Category filter narrows search results without affecting existing rows.
     */
    public function test_category_filter_narrows_search_results_without_affecting_existing_rows(): void
    {
        $spiritsProduct = Product::create([
            'sku_code' => 'SKU-SPIRITS-99',
            'product_name' => 'Highland Spirits Whisky',
            'category_id' => $this->spiritsCat->category_id,
            'base_uom_id' => $this->btl->uom_id,
            'is_active' => true,
        ]);

        $component = Livewire::actingAs($this->user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('items.0.product_id', (string)$spiritsProduct->product_id);

        // Search with Beer category filter
        $resultsBeer = $component->instance()->searchProducts('Test', $this->beerCat->category_id);
        $resultIdsBeer = collect($resultsBeer)->pluck('id')->all();

        $this->assertContains((string)$this->productWithCarton->product_id, $resultIdsBeer);
        $this->assertNotContains((string)$spiritsProduct->product_id, $resultIdsBeer);

        // Existing row is still spirits product
        $this->assertEquals((string)$spiritsProduct->product_id, $component->get('items.0.product_id'));
    }
}
