<?php

declare(strict_types=1);

use App\Livewire\Finance\SupplierBillManagement;
use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\GoodsReceiptNote;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FinancePostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-09 10:00:00');
    config(['finance.auto_post' => true]);

    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');

    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->warehouse = Warehouse::create([
        'company_id' => $this->branch->company_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_code' => 'WH-AUTO-SB-01',
        'warehouse_name' => 'Auto SB Warehouse',
        'warehouse_type' => 'MAIN_WAREHOUSE',
        'is_active' => true,
    ]);

    $this->uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $cat = ProductCategory::firstOrCreate(['category_code' => 'CAT-AUTO-SB'], ['category_name' => 'Auto SB Goods', 'is_active' => true]);

    $this->product = Product::create([
        'sku_code' => 'SKU-AUTO-SB-01',
        'product_name' => 'Reserve Vintage',
        'category_id' => $cat->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    $this->supplier = Supplier::firstOrCreate(['supplier_code' => 'SUP-AUTO-USD'], [
        'supplier_name' => 'Auto Bill Exports LLC',
        'currency_code' => 'USD',
        'payment_terms_days' => 30,
        'country' => 'UK',
        'is_active' => true,
    ]);

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
        ['rate_to_base' => 0.385000, 'source' => 'TEST', 'is_active' => true]
    );
});

test('GRN post creates one supplier bill, double post creates no duplicate, edit adjusts it, and delete voids and reverses', function () {
    $po = PurchaseOrder::create([
        'po_number' => 'PO-AUTO-001',
        'supplier_id' => $this->supplier->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'USD',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);

    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->product->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 10,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 10,
        'quantity_received' => 0,
        'unit_cost' => 10.000,
    ]);

    // 1. GRN post creates one bill (10 * $10 = $100 @ 0.385 = 38.500 OMR)
    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-AUTO-001')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-09')
        ->call('saveGrn')
        ->assertDispatched('notify', type: 'success');

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-AUTO-001')->firstOrFail();
    expect(SupplierBill::where('grn_id', $grn->grn_id)->count())->toBe(1);

    $bill = SupplierBill::where('grn_id', $grn->grn_id)->firstOrFail();
    expect($bill->bill_no)->toStartWith('SB-')
        ->and($bill->currency_code)->toBe('USD')
        ->and((float) $bill->foreign_amount)->toBe(100.000)
        ->and((float) $bill->exchange_rate)->toBe(0.385000)
        ->and((float) $bill->base_amount)->toBe(38.500)
        ->and($bill->due_date->toDateString())->toBe('2027-01-08');

    // 2. Double-posting the same GRN creates no duplicate bill
    $postingService = app(FinancePostingService::class);
    $dupResult = $postingService->syncAutoSupplierBillForGrn($grn->fresh(), $this->admin->user_id);
    expect($dupResult['action'])->toBe('existing')
        ->and(SupplierBill::where('grn_id', $grn->grn_id)->count())->toBe(1);

    // 3. Editing GRN adjusts linked bill & reverses/reposts GRN accrual
    $editComp = Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openEditModal', $grn->grn_id);
    $items = $editComp->get('items');
    $items[0]['entered_quantity'] = 6;
    $items[0]['quantity_received'] = 6;
    $editComp->set('items', $items)
        ->call('saveGrn')
        ->assertDispatched('notify', type: 'success');

    $bill->refresh();
    expect((float) $bill->foreign_amount)->toBe(60.000)
        ->and((float) $bill->base_amount)->toBe(23.100);

    // 4. Deleting GRN voids linked bill & reverses GRN accrual with toast
    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('confirmDelete', $grn->grn_id)
        ->call('executeDeleteItem')
        ->assertDispatched('notify', type: 'success');

    $bill->refresh();
    expect($bill->status)->toBe('VOID')
        ->and($bill->void_reason)->toContain('GRN-AUTO-001')
        ->and(JournalEntry::where('source_type', 'GOODS_RECEIPT')->where('source_id', $grn->grn_id)->where('status', 'POSTED')->count())->toBe(0)
        ->and(JournalEntry::where('source_type', 'GOODS_RECEIPT')->where('source_id', $grn->grn_id)->where('status', 'REVERSED')->exists())->toBeTrue();
});

test('manual supplier bill creation is disabled in policy and livewire component', function () {
    expect($this->admin->can('create', SupplierBill::class))->toBeFalse()
        ->and(method_exists(SupplierBillManagement::class, 'openCreateModal'))->toBeFalse();

    $this->actingAs($this->admin)
        ->get(route('finance.supplier-bills'))
        ->assertOk()
        ->assertDontSee('New supplier bill')
        ->assertSee('Auto-Generated from PO / GRN');

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->set('supplier_bill_ref', 'MANUAL-ATTEMPT')
        ->call('save')
        ->assertForbidden();

    expect(SupplierBill::where('supplier_bill_ref', 'MANUAL-ATTEMPT')->exists())->toBeFalse();
});
