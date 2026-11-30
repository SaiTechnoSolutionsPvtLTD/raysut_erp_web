<?php

namespace Tests\Feature;

use App\Livewire\PurchaseImport\PurchaseOrderManagement;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PurchaseOrderValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_supplier_and_warehouse_are_required_and_must_be_active(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $inactiveSupplier = Supplier::create([
            'supplier_code' => 'SUP-INACT-01',
            'supplier_name' => 'Inactive Supplier',
            'is_active' => false,
        ]);
        $inactiveWarehouse = Warehouse::create([
            'company_id' => $user->company_id ?? 1,
            'warehouse_code' => 'WH-INACT-01',
            'warehouse_name' => 'Inactive Warehouse',
            'warehouse_type' => 'DOMESTIC_DUTY_PAID',
            'is_active' => false,
        ]);

        Livewire::actingAs($user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', '')
            ->set('warehouse_id', '')
            ->call('savePurchaseOrder')
            ->assertHasErrors(['supplier_id', 'warehouse_id']);

        Livewire::actingAs($user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string) $inactiveSupplier->supplier_id)
            ->set('warehouse_id', (string) $inactiveWarehouse->warehouse_id)
            ->call('savePurchaseOrder')
            ->assertHasErrors(['supplier_id']);
    }

    public function test_expected_delivery_date_must_be_on_or_after_order_date(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $supplier = Supplier::where('is_active', true)->firstOrFail();
        $warehouse = Warehouse::where('is_active', true)->firstOrFail();

        Livewire::actingAs($user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string) $supplier->supplier_id)
            ->set('warehouse_id', (string) $warehouse->warehouse_id)
            ->set('order_date', '2026-06-15')
            ->set('expected_delivery_date', '2026-06-10')
            ->call('savePurchaseOrder')
            ->assertHasErrors(['expected_delivery_date']);
    }

    public function test_duplicate_products_are_rejected(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $supplier = Supplier::where('is_active', true)->firstOrFail();
        $warehouse = Warehouse::where('is_active', true)->firstOrFail();
        $product = Product::where('is_active', true)->firstOrFail();

        Livewire::actingAs($user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string) $supplier->supplier_id)
            ->set('warehouse_id', (string) $warehouse->warehouse_id)
            ->set('order_date', '2026-06-15')
            ->set('items.0.product_id', (string) $product->product_id)
            ->set('items.0.entered_quantity', 5)
            ->set('items.0.unit_cost', 2.500)
            ->call('addItem')
            ->set('items.1.product_id', (string) $product->product_id)
            ->set('items.1.entered_quantity', 3)
            ->set('items.1.unit_cost', 2.500)
            ->call('savePurchaseOrder')
            ->assertHasErrors(['items.1.product_id']);
    }

    public function test_location_distribution_sum_must_match_ordered_base_quantity(): void
    {
        $user = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $supplier = Supplier::where('is_active', true)->firstOrFail();
        $warehouse = Warehouse::where('is_active', true)->firstOrFail();
        $product = Product::where('is_active', true)->firstOrFail();

        Livewire::actingAs($user)
            ->test(PurchaseOrderManagement::class)
            ->call('openCreateModal')
            ->set('supplier_id', (string) $supplier->supplier_id)
            ->set('warehouse_id', (string) $warehouse->warehouse_id)
            ->set('order_date', '2026-06-15')
            ->set('items.0.product_id', (string) $product->product_id)
            ->set('items.0.entered_quantity', 10)
            ->set('items.0.unit_cost', 1.000)
            ->call('addItemLocation', 0)
            ->set('items.0.locations.0.entered_quantity', 5)
            ->set('items.0.locations.1.entered_quantity', 3)
            ->call('savePurchaseOrder')
            ->assertHasErrors(['items.0.locations']);
    }
}
