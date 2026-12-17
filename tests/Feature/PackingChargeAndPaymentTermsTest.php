<?php

use App\Livewire\MasterData\PaymentTermManagement;
use App\Livewire\Sales\Wholesale\QuotationManagement;
use App\Livewire\Sales\Wholesale\SalesOrderManagement;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCreditTerm;
use App\Models\PaymentTerm;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DeliveryNoteService;
use App\Services\InvoiceService;
use App\Services\QuotationService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->admin = User::where('username', 'admin')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');
    $this->actingAs($this->admin);

    $company = Company::first();

    $this->branch = Branch::where('branch_code', 'BR-MCT')->first()
        ?? Branch::firstOrCreate(
            ['branch_code' => 'BR-MCT'],
            ['company_id' => $company?->company_id ?? 1, 'branch_name' => 'Muscat Branch', 'is_active' => true]
        );

    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('sales_channel', 'WHOLESALE')
        ->first() ?? Warehouse::where('warehouse_code', 'WH-MCT-WHSL')->first()
        ?? Warehouse::create([
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_code' => 'WH-MCT-WHSL',
            'warehouse_name' => 'Muscat Wholesale Depot',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $this->uom = Uom::where('uom_code', 'PCS')->first()
        ?? Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);

    $this->tax5 = TaxVatRate::where('tax_type', 'VAT')->where('is_active', true)->first()
        ?? TaxVatRate::firstOrCreate(['tax_name' => 'Standard VAT 5%'], [
            'tax_type' => 'VAT',
            'rate_percent' => 5.0,
            'effective_from' => '2021-04-16',
            'is_active' => true,
        ]);

    $this->category = ProductCategory::firstOrCreate(['category_name' => 'Beverages'], ['is_active' => true]);

    $this->product = Product::create([
        'sku_code' => 'SKU-PACK-01',
        'product_name' => 'Premium Juice 1L',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->tax5->tax_rate_id,
        'is_active' => true,
    ]);

    ProductPricingTier::create([
        'product_id' => $this->product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1.0,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);

    $this->batch = StockBatch::create([
        'batch_number' => 'BATCH-TEST-01',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => '2027-01-01',
        'duty_status' => 'DUTY_PAID',
    ]);

    app(StockLedgerService::class)->recordIntake(
        $this->warehouse->warehouse_id,
        $this->product->product_id,
        $this->batch->batch_id,
        500
    );

    $term30 = PaymentTerm::where('days', 30)->first();

    $this->customer = Customer::create([
        'customer_code' => 'CUST-PACK-01',
        'customer_name' => 'Al Fair Supermarket',
        'customer_segment' => 'HORECA',
        'credit_limit' => 10000.000,
        'payment_terms_days' => 30,
        'payment_term_id' => $term30?->payment_term_id,
        'is_active' => true,
    ]);

    CustomerCreditTerm::create([
        'customer_id' => $this->customer->customer_id,
        'credit_limit' => 10000.000,
        'payment_terms_days' => 30,
        'outstanding_balance' => 0.000,
    ]);
});

test('quotation totals with and without packing charge (VAT on packing included)', function () {
    $quotationService = app(QuotationService::class);

    // 1. Without packing charge (default / zero)
    $quoteWithout = $quotationService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'valid_until' => now()->addDays(14)->toDateString(),
        'payment_terms_days' => 30,
        'packing_charge' => 0,
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 10,
            'unit_price' => 10.000,
            'vat_rate' => 5.0,
        ],
    ], $this->admin);

    expect((float) $quoteWithout->subtotal)->toEqual(100.000)
        ->and((float) $quoteWithout->packing_charge)->toEqual(0.000)
        ->and((float) $quoteWithout->packing_vat_amount)->toEqual(0.000)
        ->and((float) $quoteWithout->vat_total)->toEqual(5.000)
        ->and((float) $quoteWithout->grand_total)->toEqual(105.000);

    // 2. Auto-calculated per product rate x quantity (10 units * 1.000/unit = 10.000 OMR) and 5% packing VAT
    $this->product->update(['packing_charge_per_carton' => 1.000]);

    $quoteWith = $quotationService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'valid_until' => now()->addDays(14)->toDateString(),
        'payment_terms_days' => 30,
        'packing_vat_rate' => 5.0,
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 10,
            'unit_price' => 10.000,
            'vat_rate' => 5.0,
        ],
    ], $this->admin);

    expect((float) $quoteWith->subtotal)->toEqual(100.000)
        ->and($quoteWith->is_packing_manual)->toBeFalse()
        ->and((float) $quoteWith->packing_charge)->toEqual(10.000)
        ->and((float) $quoteWith->packing_vat_rate)->toEqual(5.00)
        ->and((float) $quoteWith->packing_vat_amount)->toEqual(0.500)
        ->and((float) $quoteWith->vat_total)->toEqual(5.500)
        ->and((float) $quoteWith->grand_total)->toEqual(115.500);
});

test('packing charges are carried from quotation to sales order on conversion', function () {
    $quotationService = app(QuotationService::class);
    $this->product->update(['packing_charge_per_carton' => 1.200]);

    $quote = $quotationService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'valid_until' => now()->addDays(14)->toDateString(),
        'payment_terms_days' => 30,
        'packing_vat_rate' => 5.0,
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 10,
            'unit_price' => 10.000,
            'vat_rate' => 5.0,
        ],
    ], $this->admin);

    $so = $quotationService->convertToSalesOrder($quote, $this->warehouse->warehouse_id, $this->admin);

    expect((float) $so->packing_charge)->toEqual(12.000)
        ->and((float) $so->packing_vat_rate)->toEqual(5.00)
        ->and((float) $so->packing_vat_amount)->toEqual(0.600)
        ->and((float) $so->subtotal)->toEqual(100.000)
        ->and((float) $so->vat_total)->toEqual(5.600)
        ->and((float) $so->grand_total)->toEqual(117.600);
});

test('packing charge bills per invoiced quantity across partial invoices without double-billing', function () {
    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    // 20 units @ 0.750/unit = 15.000 total order packing
    $this->product->update(['packing_charge_per_carton' => 0.750]);

    $so = $soService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'payment_terms_days' => 30,
        'packing_vat_rate' => 5.0,
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 20,
            'unit_price' => 10.000,
            'vat_rate' => 5.0,
        ],
    ], $this->admin);

    expect((float) $so->packing_charge)->toEqual(15.000);

    $so = $soService->confirm($so, $this->admin);
    $soItem = $so->items->first();

    // Partial DN 1: 10 units -> bills packing for those 10 units only (7.500 + 0.375 VAT)
    $dn1 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 10],
    ], ['vehicle_no' => 'OM-101'], $this->admin);

    $inv1 = $invoiceService->postFromDeliveryNote($dn1, $this->admin);

    expect((float) $inv1->subtotal)->toEqual(100.000)
        ->and((float) $inv1->packing_charge)->toEqual(7.500)
        ->and((float) $inv1->packing_vat_amount)->toEqual(0.375)
        ->and((float) $inv1->vat_total)->toEqual(5.375)
        ->and((float) $inv1->grand_total)->toEqual(112.875);

    // Partial DN 2: remaining 10 units -> bills packing for remaining 10 units only (7.500 + 0.375 VAT)
    $dn2 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 10],
    ], ['vehicle_no' => 'OM-102'], $this->admin);

    $inv2 = $invoiceService->postFromDeliveryNote($dn2, $this->admin);

    expect((float) $inv2->subtotal)->toEqual(100.000)
        ->and((float) $inv2->packing_charge)->toEqual(7.500)
        ->and((float) $inv2->packing_vat_amount)->toEqual(0.375)
        ->and((float) $inv2->vat_total)->toEqual(5.375)
        ->and((float) $inv2->grand_total)->toEqual(112.875)
        ->and(round((float) $inv1->packing_charge + (float) $inv2->packing_charge, 3))->toEqual(15.000);
});

test('voided invoice releases packing charge for future invoice', function () {
    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    // 10 units @ 2.000/unit = 20.000 total packing
    $this->product->update(['packing_charge_per_carton' => 2.000]);

    $so = $soService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'payment_terms_days' => 30,
        'packing_vat_rate' => 5.0,
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 10,
            'unit_price' => 10.000,
            'vat_rate' => 5.0,
        ],
    ], $this->admin);

    $so = $soService->confirm($so, $this->admin);
    $soItem = $so->items->first();

    $dn1 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-103'], $this->admin);

    $inv1 = $invoiceService->postFromDeliveryNote($dn1, $this->admin);
    expect((float) $inv1->packing_charge)->toEqual(10.000);

    // Void Invoice 1 -> releases its 10.000 packing back to unbilled pool
    $invoiceService->void($inv1, $this->admin, 'Wrong billing customer');
    expect($inv1->fresh()->status)->toEqual('VOIDED');

    // Dispatch next delivery note (5 units) -> bills 10.000 cleanly without hitting order cap
    $dn2 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-104'], $this->admin);

    $inv2 = $invoiceService->postFromDeliveryNote($dn2, $this->admin);
    expect((float) $inv2->packing_charge)->toEqual(10.000)
        ->and((float) $inv2->packing_vat_amount)->toEqual(0.500)
        ->and((float) $inv2->grand_total)->toEqual(50.000 + 10.000 + 2.500 + 0.500); // 63.000
});

test('payment term CRUD and deletion blocked when assigned to a customer', function () {
    // 1. Create a new payment term via Livewire component
    $component = Livewire::test(PaymentTermManagement::class)
        ->call('openCreateModal')
        ->set('term_code', 'NET75')
        ->set('term_name', 'Net 75 Days')
        ->set('days', 75)
        ->set('is_active', true)
        ->set('sort_order', 10)
        ->call('saveTerm')
        ->assertHasNoErrors();

    $term = PaymentTerm::where('term_code', 'NET75')->first();
    expect($term)->not->toBeNull()
        ->and($term->days)->toEqual(75);

    // 2. Assign term to a customer
    $this->customer->update(['payment_term_id' => $term->payment_term_id]);

    // 3. Attempt to delete term: deletion must be blocked
    $component->call('confirmDelete', $term->payment_term_id)
        ->assertSessionHas('error');

    expect(PaymentTerm::where('term_code', 'NET75')->exists())->toBeTrue();

    // 4. Unassign customer from term
    $this->customer->update(['payment_term_id' => null]);

    // 5. Delete term successfully
    $component->call('confirmDelete', $term->payment_term_id)
        ->call('executeDeleteItem')
        ->assertSessionHas('message');

    expect(PaymentTerm::where('term_code', 'NET75')->exists())->toBeFalse();
});

test('payment term days change propagates to assigned customers and credit terms', function () {
    $term = PaymentTerm::where('term_code', 'NET30')->firstOrFail();

    $this->customer->update([
        'payment_term_id' => $term->payment_term_id,
        'payment_terms_days' => 30,
    ]);
    CustomerCreditTerm::where('customer_id', $this->customer->customer_id)
        ->update(['payment_terms_days' => 30]);

    // Update term days from 30 to 35 via PaymentTermManagement
    Livewire::test(PaymentTermManagement::class)
        ->call('editTerm', $term->payment_term_id)
        ->set('days', 35)
        ->call('saveTerm')
        ->assertHasNoErrors();

    expect($term->fresh()->days)->toEqual(35)
        ->and($this->customer->fresh()->payment_terms_days)->toEqual(35)
        ->and($this->customer->fresh()->creditTerms->payment_terms_days)->toEqual(35);
});

test('invoice due date equals invoice date plus payment term days', function () {
    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    $term45 = PaymentTerm::where('term_code', 'NET45')->firstOrFail();
    $this->customer->update([
        'payment_term_id' => $term45->payment_term_id,
        'payment_terms_days' => 45,
    ]);

    $so = $soService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'payment_terms_days' => 45,
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 5,
            'unit_price' => 10.000,
            'vat_rate' => 5.0,
        ],
    ], $this->admin);

    $so = $soService->confirm($so, $this->admin);
    $soItem = $so->items->first();

    $dn = $dnService->createAndDispatch($so, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-999'], $this->admin);

    $invoiceDate = '2026-11-01';
    $invoice = $invoiceService->postFromDeliveryNote($dn, $this->admin, [
        'invoice_date' => $invoiceDate,
    ]);

    $expectedDueDate = Carbon::parse($invoiceDate)->addDays(45)->toDateString();

    expect($invoice->invoice_date->toDateString())->toEqual('2026-11-01')
        ->and($invoice->due_date->toDateString())->toEqual($expectedDueDate)
        ->and($invoice->due_date->toDateString())->toEqual('2026-12-16');
});

test('packing charge calculates per product rate x carton and loose quantity and displays breakdown across show and print views', function () {
    $canUom = Uom::firstOrCreate(['uom_code' => 'CAN'], ['uom_name' => 'Can', 'is_active' => true]);
    $btlUom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $ctnUom = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'is_active' => true]);

    // Product 1: Beer @ 0.080 OMR per 24-can carton
    $beer = Product::create([
        'sku_code' => 'SKU-BEER-PCK',
        'product_name' => 'Pilsner Beer 24x330ml',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $canUom->uom_id,
        'tax_rate_id' => $this->tax5->tax_rate_id,
        'packing_charge_per_carton' => 0.080,
        'is_active' => true,
    ]);
    UomConversion::create([
        'product_id' => $beer->product_id,
        'from_uom_id' => $ctnUom->uom_id,
        'to_uom_id' => $canUom->uom_id,
        'conversion_factor' => 24.000000,
        'is_active' => true,
    ]);

    // Product 2: Spirits @ 0.150 OMR per 12-bottle carton
    $spirits = Product::create([
        'sku_code' => 'SKU-SPIRITS-PCK',
        'product_name' => 'Single Malt Spirits 12x750ml',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $btlUom->uom_id,
        'tax_rate_id' => $this->tax5->tax_rate_id,
        'packing_charge_per_carton' => 0.150,
        'is_active' => true,
    ]);
    UomConversion::create([
        'product_id' => $spirits->product_id,
        'from_uom_id' => $ctnUom->uom_id,
        'to_uom_id' => $btlUom->uom_id,
        'conversion_factor' => 12.000000,
        'is_active' => true,
    ]);

    $beerBatch = StockBatch::create([
        'batch_number' => 'BATCH-BEER-PCK',
        'product_id' => $beer->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => '2027-01-01',
        'duty_status' => 'DUTY_PAID',
    ]);
    $spiritsBatch = StockBatch::create([
        'batch_number' => 'BATCH-SPIRITS-PCK',
        'product_id' => $spirits->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => '2027-01-01',
        'duty_status' => 'DUTY_PAID',
    ]);

    $stockService = app(StockLedgerService::class);
    $stockService->recordIntake($this->warehouse->warehouse_id, $beer->product_id, $beerBatch->batch_id, 200);
    $stockService->recordIntake($this->warehouse->warehouse_id, $spirits->product_id, $spiritsBatch->batch_id, 200);

    // 30 Beer cans (30 / 24 * 0.080 = 0.100) + 18 Spirits bottles (18 / 12 * 0.150 = 0.225) => 0.325 OMR total packing
    $items = [
        ['product_id' => $beer->product_id, 'quantity' => 30, 'unit_price' => 1.000, 'vat_rate' => 5.0],
        ['product_id' => $spirits->product_id, 'quantity' => 18, 'unit_price' => 10.000, 'vat_rate' => 5.0],
    ];

    $quotationService = app(QuotationService::class);
    $quote = $quotationService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'valid_until' => now()->addDays(14)->toDateString(),
        'packing_vat_rate' => 5.0,
    ], $items, $this->admin);

    expect((float) $quote->packing_charge)->toEqual(0.325)
        ->and((float) $quote->packing_vat_amount)->toEqual(0.016); // round(0.325 * 0.05, 3)

    $so = $quotationService->convertToSalesOrder($quote, $this->warehouse->warehouse_id, $this->admin);
    expect((float) $so->packing_charge)->toEqual(0.325);

    $soService = app(SalesOrderService::class);
    $so = $soService->confirm($so, $this->admin);
    $invoice = app(InvoiceService::class)->postFromSalesOrder($so, $this->admin);

    expect((float) $invoice->packing_charge)->toEqual(0.325)
        ->and((float) $invoice->packing_vat_amount)->toEqual(0.016);

    // Quotation, Order & Invoice show/print views display per-product breakdown lines
    $this->get(route('wholesale.quotations.show', $quote))
        ->assertOk()
        ->assertSee('Pilsner Beer 24x330ml')
        ->assertSee('0.100')
        ->assertSee('Single Malt Spirits 12x750ml')
        ->assertSee('0.225');

    $this->get(route('wholesale.quotations.print', $quote))
        ->assertOk()
        ->assertSee('Pilsner Beer 24x330ml')
        ->assertSee('Single Malt Spirits 12x750ml')
        ->assertSee('0.325');

    $this->get(route('wholesale.orders.show', $so))
        ->assertOk()
        ->assertSee('Pilsner Beer 24x330ml')
        ->assertSee('Single Malt Spirits 12x750ml');

    $this->get(route('wholesale.orders.print', $so))
        ->assertOk()
        ->assertSee('Pilsner Beer 24x330ml')
        ->assertSee('Single Malt Spirits 12x750ml');

    $this->get(route('wholesale.invoices.show', $invoice))
        ->assertOk()
        ->assertSee('Pilsner Beer 24x330ml')
        ->assertSee('Single Malt Spirits 12x750ml');

    $this->get(route('wholesale.invoices.print', $invoice))
        ->assertOk()
        ->assertSee('Pilsner Beer 24x330ml')
        ->assertSee('Single Malt Spirits 12x750ml');
});

test('two products with partial invoices bill only invoiced quantities and void releases packing cleanly', function () {
    $canUom = Uom::firstOrCreate(['uom_code' => 'CAN'], ['uom_name' => 'Can', 'is_active' => true]);
    $btlUom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $ctnUom = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'is_active' => true]);

    $beer = Product::create([
        'sku_code' => 'SKU-BEER-PART',
        'product_name' => 'Draft Beer 24x330ml',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $canUom->uom_id,
        'tax_rate_id' => $this->tax5->tax_rate_id,
        'packing_charge_per_carton' => 0.080,
        'is_active' => true,
    ]);
    UomConversion::create([
        'product_id' => $beer->product_id,
        'from_uom_id' => $ctnUom->uom_id,
        'to_uom_id' => $canUom->uom_id,
        'conversion_factor' => 24.000000,
        'is_active' => true,
    ]);

    $spirits = Product::create([
        'sku_code' => 'SKU-SPIRITS-PART',
        'product_name' => 'Aged Whisky 12x750ml',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $btlUom->uom_id,
        'tax_rate_id' => $this->tax5->tax_rate_id,
        'packing_charge_per_carton' => 0.150,
        'is_active' => true,
    ]);
    UomConversion::create([
        'product_id' => $spirits->product_id,
        'from_uom_id' => $ctnUom->uom_id,
        'to_uom_id' => $btlUom->uom_id,
        'conversion_factor' => 12.000000,
        'is_active' => true,
    ]);

    $b1 = StockBatch::create([
        'batch_number' => 'BATCH-BP-1',
        'product_id' => $beer->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => '2027-01-01',
        'duty_status' => 'DUTY_PAID',
    ]);
    $b2 = StockBatch::create([
        'batch_number' => 'BATCH-SP-1',
        'product_id' => $spirits->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => '2027-01-01',
        'duty_status' => 'DUTY_PAID',
    ]);
    $stockService = app(StockLedgerService::class);
    $stockService->recordIntake($this->warehouse->warehouse_id, $beer->product_id, $b1->batch_id, 200);
    $stockService->recordIntake($this->warehouse->warehouse_id, $spirits->product_id, $b2->batch_id, 200);

    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    // 48 Beer cans (0.160) + 24 Spirits bottles (0.300) = 0.460 total packing
    $so = $soService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'packing_vat_rate' => 5.0,
    ], [
        ['product_id' => $beer->product_id, 'quantity' => 48, 'unit_price' => 1.000, 'vat_rate' => 5.0],
        ['product_id' => $spirits->product_id, 'quantity' => 24, 'unit_price' => 10.000, 'vat_rate' => 5.0],
    ], $this->admin);

    expect((float) $so->packing_charge)->toEqual(0.460);

    $so = $soService->confirm($so, $this->admin);
    $beerItem = $so->items->firstWhere('product_id', $beer->product_id);
    $spiritsItem = $so->items->firstWhere('product_id', $spirits->product_id);

    // Partial DN 1: 24 Beer (0.080) + 6 Spirits (0.075) => 0.155
    $dn1 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $beerItem->item_id, 'quantity' => 24],
        ['order_item_id' => $spiritsItem->item_id, 'quantity' => 6],
    ], ['vehicle_no' => 'OM-P1'], $this->admin);
    $inv1 = $invoiceService->postFromDeliveryNote($dn1, $this->admin);
    expect((float) $inv1->packing_charge)->toEqual(0.155);

    // Partial DN 2: 24 Beer (0.080) + 6 Spirits (0.075) => 0.155
    $dn2 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $beerItem->item_id, 'quantity' => 24],
        ['order_item_id' => $spiritsItem->item_id, 'quantity' => 6],
    ], ['vehicle_no' => 'OM-P2'], $this->admin);
    $inv2 = $invoiceService->postFromDeliveryNote($dn2, $this->admin);
    expect((float) $inv2->packing_charge)->toEqual(0.155);

    // Void Invoice 2 -> releases 0.155 back to remaining order packing (0.460 - 0.155 = 0.305)
    $invoiceService->void($inv2, $this->admin, 'Wrong truck dispatch');

    // Partial DN 3: remaining 12 Spirits (0.150)
    $dn3 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $spiritsItem->item_id, 'quantity' => 12],
    ], ['vehicle_no' => 'OM-P3'], $this->admin);
    $inv3 = $invoiceService->postFromDeliveryNote($dn3, $this->admin);

    expect((float) $inv3->packing_charge)->toEqual(0.150)
        ->and(round((float) $inv1->packing_charge + (float) $inv3->packing_charge, 3))->toEqual(0.305);
});

test('manual packing override requires permission while calculated default is used otherwise', function () {
    $this->product->update(['packing_charge_per_carton' => 0.500]);

    $clerkRole = Role::firstOrCreate(['role_name' => 'Sales Clerk No Packing Override']);
    $perms = Permission::where('module_name', 'Retail & Wholesale Sales')
        ->whereIn('action_code', ['VIEW', 'CREATE', 'EDIT'])
        ->pluck('permission_id');
    $clerkRole->permissions()->syncWithoutDetaching($perms);

    $clerk = User::create([
        'employee_id' => 'EMP-PCK-CLERK',
        'username' => 'packing_clerk',
        'password_hash' => bcrypt('password'),
        'full_name' => 'Packing Clerk',
        'email' => 'packing_clerk@test.com',
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $clerk->roles()->attach($clerkRole->role_id);
    $clerk->branches()->attach($this->branch->branch_id);
    $clerk->load('roles.permissions');

    // Unauthorized clerk cannot override packing total in component or service
    Livewire::actingAs($clerk)
        ->test(SalesOrderManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('warehouse_id', $this->warehouse->warehouse_id)
        ->set('items.0.product_id', $this->product->product_id)
        ->set('items.0.entered_quantity', 4) // auto = 2.000
        ->assertSet('packing_charge', 2.0)
        ->set('packing_charge', 50.0)
        ->assertSet('is_packing_manual', false)
        ->assertSet('packing_charge', 2.0)
        ->assertDispatched('notify', type: 'error');

    Livewire::actingAs($clerk)
        ->test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('items.0.product_id', $this->product->product_id)
        ->set('items.0.entered_quantity', 4)
        ->assertSet('packing_charge', 2.0)
        ->set('is_packing_manual', true)
        ->assertSet('is_packing_manual', false)
        ->assertDispatched('notify', type: 'error');

    expect(fn () => app(SalesOrderService::class)->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'is_packing_manual' => true,
        'packing_charge' => 99.000,
    ], [
        ['product_id' => $this->product->product_id, 'quantity' => 4, 'unit_price' => 10.0],
    ], $clerk))->toThrow(Exception::class, 'Permission denied');

    // Default without is_packing_manual uses calculated value (2.000), ignoring stale flat amount
    $so = app(SalesOrderService::class)->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'packing_charge' => 99.000,
    ], [
        ['product_id' => $this->product->product_id, 'quantity' => 4, 'unit_price' => 10.0],
    ], $clerk);

    expect((float) $so->packing_charge)->toEqual(2.000)
        ->and($so->is_packing_manual)->toBeFalse();

    // Authorized admin can manually override
    $manualSo = app(SalesOrderService::class)->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'is_packing_manual' => true,
        'packing_charge' => 9.500,
    ], [
        ['product_id' => $this->product->product_id, 'quantity' => 4, 'unit_price' => 10.0],
    ], $this->admin);

    expect((float) $manualSo->packing_charge)->toEqual(9.500)
        ->and($manualSo->is_packing_manual)->toBeTrue();
});
