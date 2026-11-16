<?php

use App\Livewire\MasterData\PaymentTermManagement;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCreditTerm;
use App\Models\PaymentTerm;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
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

    // 2. With packing charge of 10.000 OMR and 5% packing VAT
    $quoteWith = $quotationService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'valid_until' => now()->addDays(14)->toDateString(),
        'payment_terms_days' => 30,
        'packing_charge' => 10.000,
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
        ->and((float) $quoteWith->packing_charge)->toEqual(10.000)
        ->and((float) $quoteWith->packing_vat_rate)->toEqual(5.00)
        ->and((float) $quoteWith->packing_vat_amount)->toEqual(0.500)
        ->and((float) $quoteWith->vat_total)->toEqual(5.500)
        ->and((float) $quoteWith->grand_total)->toEqual(115.500);
});

test('packing charges are carried from quotation to sales order on conversion', function () {
    $quotationService = app(QuotationService::class);

    $quote = $quotationService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'valid_until' => now()->addDays(14)->toDateString(),
        'payment_terms_days' => 30,
        'packing_charge' => 12.000,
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

test('packing charge is billed once across two partial invoices for the same sales order', function () {
    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    // Create SO for 20 units with 15.000 packing charge
    $so = $soService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'payment_terms_days' => 30,
        'packing_charge' => 15.000,
        'packing_vat_rate' => 5.0,
    ], [
        [
            'product_id' => $this->product->product_id,
            'quantity' => 20,
            'unit_price' => 10.000,
            'vat_rate' => 5.0,
        ],
    ], $this->admin);

    $so = $soService->confirm($so, $this->admin);
    $soItem = $so->items->first();

    // Partial DN 1: 10 units
    $dn1 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 10],
    ], ['vehicle_no' => 'OM-101'], $this->admin);

    // Invoice 1: should include the full unbilled packing charge (15.000 + 0.750 VAT)
    $inv1 = $invoiceService->postFromDeliveryNote($dn1, $this->admin);

    expect((float) $inv1->subtotal)->toEqual(100.000)
        ->and((float) $inv1->packing_charge)->toEqual(15.000)
        ->and((float) $inv1->packing_vat_amount)->toEqual(0.750)
        ->and((float) $inv1->vat_total)->toEqual(5.750)
        ->and((float) $inv1->grand_total)->toEqual(120.750);

    // Partial DN 2: remaining 10 units
    $dn2 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 10],
    ], ['vehicle_no' => 'OM-102'], $this->admin);

    // Invoice 2: packing charge already billed on Invoice 1, so packing_charge = 0
    $inv2 = $invoiceService->postFromDeliveryNote($dn2, $this->admin);

    expect((float) $inv2->subtotal)->toEqual(100.000)
        ->and((float) $inv2->packing_charge)->toEqual(0.000)
        ->and((float) $inv2->packing_vat_amount)->toEqual(0.000)
        ->and((float) $inv2->vat_total)->toEqual(5.000)
        ->and((float) $inv2->grand_total)->toEqual(105.000);
});

test('voided invoice releases packing charge for future invoice', function () {
    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    $so = $soService->create([
        'customer_id' => $this->customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'payment_terms_days' => 30,
        'packing_charge' => 20.000,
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
    expect((float) $inv1->packing_charge)->toEqual(20.000);

    // Void Invoice 1
    $invoiceService->void($inv1, $this->admin, 'Wrong billing customer');
    expect($inv1->fresh()->status)->toEqual('VOIDED');

    // Dispatch next delivery note
    $dn2 = $dnService->createAndDispatch($so, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-104'], $this->admin);

    // Invoice 2: since Invoice 1 was voided, unbilled packing is back to 20.000
    $inv2 = $invoiceService->postFromDeliveryNote($dn2, $this->admin);
    expect((float) $inv2->packing_charge)->toEqual(20.000)
        ->and((float) $inv2->packing_vat_amount)->toEqual(1.000)
        ->and((float) $inv2->grand_total)->toEqual(50.000 + 20.000 + 2.500 + 1.000); // 73.500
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
