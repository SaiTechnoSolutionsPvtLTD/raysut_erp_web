<?php

namespace Tests\Feature;

use App\Livewire\Sales\Wholesale\QuotationManagement;
use App\Livewire\Sales\Wholesale\SalesOrderManagement;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\DeliveryNoteItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\ProductType;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WholesaleQuotation;
use App\Services\DeliveryNoteService;
use App\Services\InvoiceService;
use App\Services\QuotationService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->admin = User::where('username', 'admin')->first() ?? User::firstOrCreate(
        ['username' => 'admin_carton_test'],
        [
            'full_name' => 'Admin Carton Test',
            'email' => 'admin_carton@test.com',
            'password_hash' => bcrypt('password'),
            'role' => 'Super Admin',
            'is_active' => true,
        ]
    );

    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin'], ['description' => 'Super Admin']);
    if (! $this->admin->roles()->where('roles.role_id', $superAdminRole->role_id)->exists()) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');
    $this->actingAs($this->admin);

    $this->branch = Branch::where('branch_code', 'BR-MCT')->first()
        ?? Branch::firstOrCreate(
            ['branch_code' => 'BR-TEST-WH'],
            ['company_id' => 1, 'branch_name' => 'Wholesale Test Branch', 'is_active' => true]
        );

    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->whereIn('sales_channel', ['WHOLESALE', 'ALL'])
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->first() ?? Warehouse::create([
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_code' => 'WH-TEST-WH',
            'warehouse_name' => 'Wholesale Test Warehouse',
            'warehouse_type' => 'DOMESTIC_DUTY_PAID',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $this->baseUom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $this->cartonUom = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'is_active' => true]);

    $this->tax = TaxVatRate::firstOrCreate(['tax_name' => 'VAT 5%'], [
        'tax_type' => 'VAT',
        'rate_percent' => 5.0,
        'effective_from' => '2021-04-16',
        'is_active' => true,
    ]);

    $this->category = ProductCategory::firstOrCreate(['category_name' => 'Liquor'], ['is_active' => true]);

    // Product with 1 CTN = 12 BTL
    $this->product = Product::create([
        'sku_code' => 'SKU-CARTON-TEST',
        'product_name' => 'Premium Scotch 12x75cl',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->baseUom->uom_id,
        'tax_rate_id' => $this->tax->tax_rate_id,
        'is_active' => true,
    ]);

    // Conversion: 1 Carton = 12 Bottles
    UomConversion::create([
        'product_id' => $this->product->product_id,
        'from_uom_id' => $this->cartonUom->uom_id,
        'to_uom_id' => $this->baseUom->uom_id,
        'conversion_factor' => 12.000000,
        'is_active' => true,
    ]);

    // Wholesale pricing tier: 10.000 OMR per bottle
    ProductPricingTier::create([
        'product_id' => $this->product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1.0,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);

    $initBatch = StockBatch::create([
        'batch_number' => 'BATCH-CARTON-INIT',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => '2028-01-01',
        'duty_status' => 'DUTY_PAID',
    ]);

    app(\App\Services\StockLedgerService::class)->recordIntake(
        $this->warehouse->warehouse_id,
        $this->product->product_id,
        $initBatch->batch_id,
        100
    );

    $this->customer = Customer::create([
        'customer_code' => 'CUST-WH-CARTON',
        'customer_name' => 'Luxury Hotel Resort',
        'customer_segment' => 'HORECA',
        'credit_limit' => 50000.0,
        'payment_terms_days' => 30,
        'is_active' => true,
    ]);
});

test('quotation line defaults to carton unit with factor 12 and converts carton price', function () {
    $component = Livewire::test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('items.0.product_id', $this->product->product_id);

    // Assert defaults to Carton
    $component->assertSet('items.0.entered_uom_id', $this->cartonUom->uom_id)
        ->assertSet('items.0.conversion_factor', 12.0)
        ->assertSet('items.0.entered_quantity', 1)
        ->assertSet('items.0.quantity', 12) // 1 CTN = 12 BTL
        ->assertSet('items.0.unit_price', 10.0) // 10 OMR per bottle
        ->assertSet('items.0.entered_unit_price', 120.0) // 12 * 10 = 120 OMR per carton
        ->assertSet('items.0.line_subtotal', 120.0)
        ->assertSet('items.0.line_vat', 6.0) // 5% of 120 = 6.0
        ->assertSet('items.0.line_total', 126.0);
});

test('quotation line updates base qty and line total when entered qty is changed', function () {
    $component = Livewire::test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('items.0.product_id', $this->product->product_id)
        ->set('items.0.entered_quantity', 3); // 3 Cartons

    $component->assertSet('items.0.quantity', 36) // 3 * 12 = 36 BTL
        ->assertSet('items.0.line_subtotal', 360.0) // 3 * 120 = 360
        ->assertSet('items.0.line_vat', 18.0)
        ->assertSet('items.0.line_total', 378.0);
});

test('quotation line switches to bottle base unit and converts quantity and price', function () {
    $component = Livewire::test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('items.0.product_id', $this->product->product_id)
        // Switch to Bottle (base unit)
        ->set('items.0.entered_uom_id', $this->baseUom->uom_id);

    $component->assertSet('items.0.conversion_factor', 1.0)
        ->assertSet('items.0.entered_quantity', 12) // Converted 1 CTN to 12 BTL
        ->assertSet('items.0.quantity', 12)
        ->assertSet('items.0.entered_unit_price', 10.0) // 10 OMR per BTL
        ->assertSet('items.0.unit_price', 10.0)
        ->assertSet('items.0.line_subtotal', 120.0)
        ->assertSet('items.0.line_total', 126.0);
});

test('quotation saves dual unit fields to database', function () {
    Livewire::test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('valid_until', now()->addDays(30)->toDateString())
        ->set('items.0.product_id', $this->product->product_id)
        ->set('items.0.entered_quantity', 2) // 2 Cartons
        ->call('saveQuotation');

    $quotation = WholesaleQuotation::latest('quotation_id')->first();
    expect($quotation)->not->toBeNull();
    $item = $quotation->items->first();
    expect($item)->not->toBeNull()
        ->and($item->entered_uom_id)->toEqual($this->cartonUom->uom_id)
        ->and((float)$item->entered_quantity)->toEqual(2.0)
        ->and((float)$item->conversion_factor)->toEqual(12.0)
        ->and((float)$item->quantity)->toEqual(24.0)
        ->and((float)$item->unit_price)->toEqual(10.0)
        ->and((float)$item->line_total)->toEqual(252.0); // 240 + 5% = 252
});

test('sales order line defaults to base unit and empty qty while keeping carton selectable and convertible', function () {
    $component = Livewire::test(SalesOrderManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('warehouse_id', $this->warehouse->warehouse_id)
        ->set('items.0.product_id', $this->product->product_id);

    $availableUomIds = collect($component->get('items.0.available_units'))->pluck('uom_id')->all();
    expect($availableUomIds)->toContain($this->baseUom->uom_id)
        ->toContain($this->cartonUom->uom_id);

    $component->assertSet('items.0.entered_uom_id', $this->baseUom->uom_id)
        ->assertSet('items.0.conversion_factor', 1.0)
        ->assertSet('items.0.entered_quantity', '')
        ->assertSet('items.0.quantity', 0)
        ->assertSet('items.0.entered_unit_price', 10.0)
        ->assertSet('items.0.unit_price', 10.0)
        ->assertSet('items.0.line_subtotal', 0.0)
        ->assertSet('items.0.line_total', 0.0);

    $component->set('items.0.entered_uom_id', $this->cartonUom->uom_id)
        ->assertSet('items.0.entered_quantity', '')
        ->assertSet('items.0.conversion_factor', 12.0)
        ->assertSet('items.0.entered_unit_price', 120.0)
        ->set('items.0.entered_quantity', 1)
        ->assertSet('items.0.quantity', 12)
        ->assertSet('items.0.unit_price', 10.0)
        ->assertSet('items.0.line_subtotal', 120.0)
        ->assertSet('items.0.line_total', 126.0);
});

test('quotation converted to sales order preserves entered carton unit, quantity and factor', function () {
    Livewire::test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('valid_until', now()->addDays(30)->toDateString())
        ->set('items.0.product_id', $this->product->product_id)
        ->set('items.0.entered_quantity', 4) // 4 Cartons
        ->call('saveQuotation');

    $quotation = WholesaleQuotation::latest('quotation_id')->first();
    expect($quotation)->not->toBeNull();

    // Accept quotation
    $quotation->status = 'ACCEPTED';
    $quotation->save();

    // Convert to Sales Order via QuotationService
    $quotationService = app(QuotationService::class);
    $so = $quotationService->convertToSalesOrder($quotation, $this->warehouse->warehouse_id, $this->admin);

    expect($so)->not->toBeNull();
    $soItem = $so->items->first();
    expect($soItem)->not->toBeNull()
        ->and($soItem->entered_uom_id)->toEqual($this->cartonUom->uom_id)
        ->and((float)$soItem->entered_quantity)->toEqual(4.0)
        ->and((float)$soItem->conversion_factor)->toEqual(12.0)
        ->and((float)$soItem->quantity)->toEqual(48.0) // 4 * 12 = 48
        ->and((float)$soItem->unit_price)->toEqual(10.0);
});

test('sales order saves dual unit fields and converts through whole wholesale chain', function () {
    Livewire::test(SalesOrderManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('warehouse_id', $this->warehouse->warehouse_id)
        ->set('items.0.product_id', $this->product->product_id)
        ->set('items.0.entered_uom_id', $this->cartonUom->uom_id)
        ->set('items.0.entered_quantity', 5) // 5 Cartons
        ->call('saveSalesOrder')
        ->assertHasNoErrors();

    $so = SalesOrder::latest('order_id')->first();
    expect($so)->not->toBeNull();
    $soItem = $so->items->first();
    expect($soItem)->not->toBeNull()
        ->and($soItem->entered_uom_id)->toEqual($this->cartonUom->uom_id)
        ->and((float)$soItem->entered_quantity)->toEqual(5.0)
        ->and((float)$soItem->conversion_factor)->toEqual(12.0)
        ->and((float)$soItem->quantity)->toEqual(60.0); // 5 * 12 = 60

    $batch = StockBatch::create([
        'batch_number' => 'BATCH-TEST-DP',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => '2027-01-01',
        'duty_status' => 'DUTY_PAID',
    ]);

    WarehouseStock::create([
        'warehouse_id' => $so->warehouse_id,
        'product_id' => $this->product->product_id,
        'batch_id' => $batch->batch_id,
        'quantity_on_hand' => 100,
        'quantity_reserved' => 0,
        'quantity_available' => 100,
    ]);

    // Downstream Delivery Note creation carries over dual unit
    $dn = DeliveryNote::create([
        'dn_no' => 'DN-TEST-001',
        'sales_order_id' => $so->order_id,
        'branch_id' => $so->branch_id,
        'warehouse_id' => $so->warehouse_id,
        'status' => 'DISPATCHED',
    ]);

    $dnItem = DeliveryNoteItem::create([
        'delivery_note_id' => $dn->delivery_note_id,
        'order_item_id' => $soItem->item_id,
        'product_id' => $soItem->product_id,
        'batch_id' => $batch->batch_id,
        'uom_id' => $soItem->uom_id,
        'quantity_dispatched' => 60,
        'entered_uom_id' => $soItem->entered_uom_id,
        'entered_quantity' => $soItem->entered_quantity,
        'conversion_factor' => $soItem->conversion_factor,
    ]);

    expect($dnItem)->not->toBeNull()
        ->and($dnItem->entered_uom_id)->toEqual($this->cartonUom->uom_id)
        ->and((float)$dnItem->entered_quantity)->toEqual(5.0)
        ->and((float)$dnItem->conversion_factor)->toEqual(12.0)
        ->and((float)$dnItem->quantity_dispatched)->toEqual(60.0);

    // Downstream Invoice posting carries over dual unit
    $invoiceService = app(InvoiceService::class);
    $invoice = $invoiceService->postFromDeliveryNote($dn, $this->admin);

    expect($invoice)->not->toBeNull();
    $invItem = $invoice->items->first();
    expect($invItem)->not->toBeNull()
        ->and($invItem->entered_uom_id)->toEqual($this->cartonUom->uom_id)
        ->and((float)$invItem->entered_quantity)->toEqual(5.0)
        ->and((float)$invItem->conversion_factor)->toEqual(12.0)
        ->and((float)$invItem->quantity)->toEqual(60.0);
});

test('sales order product dropdown excludes duty free skus and includes duty paid skus', function () {
    $dpType = ProductType::firstOrCreate(
        ['type_code' => '04'],
        ['type_name' => 'DUTYPAY', 'is_active' => true]
    );
    $dfType = ProductType::firstOrCreate(
        ['type_code' => 'DF'],
        ['type_name' => 'DUTY FREE', 'is_active' => true]
    );

    Product::create([
        'sku_code' => '001577',
        'product_name' => 'Grey Goose Vodka 6x1L',
        'category_id' => $this->category->category_id,
        'product_type_id' => $dpType->product_type_id,
        'base_uom_id' => $this->baseUom->uom_id,
        'tax_rate_id' => $this->tax->tax_rate_id,
        'is_duty_free_eligible' => false,
        'is_active' => true,
    ]);

    Product::create([
        'sku_code' => 'DF0035',
        'product_name' => 'Grey Goose Vodka DF 6x1L',
        'category_id' => $this->category->category_id,
        'product_type_id' => $dfType->product_type_id,
        'base_uom_id' => $this->baseUom->uom_id,
        'tax_rate_id' => $this->tax->tax_rate_id,
        'is_duty_free_eligible' => true,
        'is_active' => true,
    ]);

    Product::create([
        'sku_code' => 'SKU-DF-ELIG-ONLY',
        'product_name' => 'Belvedere Vodka Flagged DF',
        'category_id' => $this->category->category_id,
        'product_type_id' => $dpType->product_type_id,
        'base_uom_id' => $this->baseUom->uom_id,
        'tax_rate_id' => $this->tax->tax_rate_id,
        'is_duty_free_eligible' => true,
        'is_active' => true,
    ]);

    Livewire::test(SalesOrderManagement::class)
        ->call('openCreateModal')
        ->assertSee('Grey Goose Vodka 6x1L')
        ->assertSee('001577')
        ->assertDontSee('DF0035')
        ->assertDontSee('Grey Goose Vodka DF 6x1L')
        ->assertDontSee('SKU-DF-ELIG-ONLY')
        ->assertDontSee('Belvedere Vodka Flagged DF');
});

test('sales order blocks save with inline error when qty is empty after selecting product', function () {
    $beforeCount = SalesOrder::count();

    Livewire::test(SalesOrderManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('warehouse_id', $this->warehouse->warehouse_id)
        ->set('items.0.product_id', $this->product->product_id)
        ->assertSet('items.0.entered_quantity', '')
        ->call('saveSalesOrder')
        ->assertHasErrors(['items.0.quantity' => 'min'])
        ->assertSee('must be at least 1');

    expect(SalesOrder::count())->toEqual($beforeCount);
});
