<?php

use App\Livewire\Sales\Wholesale\QuotationManagement;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCreditTerm;
use App\Models\CustomerPrice;
use App\Models\PaymentTerm;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WholesaleQuotation;
use App\Services\CreditService;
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
        'sku_code' => 'SKU-E2E-WINE-01',
        'product_name' => 'Vintage Shiraz 750ml',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->tax5->tax_rate_id,
        'is_active' => true,
    ]);

    // Standard WHOLESALE tier is 15.000 OMR
    ProductPricingTier::create([
        'product_id' => $this->product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1.0,
        'unit_price' => 15.000,
        'effective_from' => '2026-01-01',
    ]);

    // Seed intake batch so stock is available
    $this->batch = StockBatch::create([
        'batch_number' => 'BATCH-E2E-001',
        'product_id' => $this->product->product_id,
        'manufacture_date' => '2025-01-01',
        'expiry_date' => '2027-01-01',
        'duty_status' => 'DUTY_PAID',
    ]);

    app(StockLedgerService::class)->recordIntake(
        $this->warehouse->warehouse_id,
        $this->product->product_id,
        $this->batch->batch_id,
        1000
    );

    $this->customer = Customer::create([
        'customer_code' => 'CUST-E2E-001',
        'customer_name' => 'Shangri-La Barr Al Jissah',
        'customer_segment' => 'HORECA',
        'credit_limit' => 20000.000,
        'payment_terms_days' => 30,
        'is_active' => true,
    ]);

    CustomerCreditTerm::create([
        'customer_id' => $this->customer->customer_id,
        'credit_limit' => 20000.000,
        'payment_terms_days' => 30,
        'outstanding_balance' => 0.000,
    ]);
});

test('end to end wholesale change requests flow from customer price and packing to invoice and outstanding balance', function () {
    // 1. Assign a payment term to a customer (NET45: 45 days)
    $paymentTerm = PaymentTerm::where('term_code', 'NET45')->firstOrFail();
    $this->customer->update([
        'payment_term_id' => $paymentTerm->payment_term_id,
        'payment_terms_days' => $paymentTerm->days,
    ]);
    CustomerCreditTerm::where('customer_id', $this->customer->customer_id)
        ->update(['payment_terms_days' => $paymentTerm->days]);

    expect($this->customer->fresh()->payment_term_id)->toEqual($paymentTerm->payment_term_id)
        ->and($this->customer->fresh()->payment_terms_days)->toEqual(45);

    // 2. Create a customer price (12.000 OMR beats standard tier 15.000 OMR)
    $customerPrice = CustomerPrice::create([
        'customer_id' => $this->customer->customer_id,
        'product_id' => $this->product->product_id,
        'min_quantity' => 1.0,
        'unit_price' => 12.000,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);
    expect($customerPrice)->not->toBeNull();

    // 3. Build a quotation with a packing charge (assert customer price is auto-picked)
    $component = Livewire::test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $this->customer->customer_id)
        ->set('branch_id', $this->branch->branch_id)
        ->set('items.0.product_id', $this->product->product_id)
        ->assertSet('items.0.unit_price', 12.000)
        ->assertSet('items.0.price_source', 'CUSTOMER')
        ->set('items.0.quantity', 10)
        ->set('packing_charge', 15.000)
        ->set('packing_vat_rate', 5.0)
        ->call('saveQuotation')
        ->assertHasNoErrors();

    $quote = WholesaleQuotation::where('customer_id', $this->customer->customer_id)->latest('quotation_id')->firstOrFail();
    expect((float) $quote->subtotal)->toEqual(120.000)
        ->and((float) $quote->packing_charge)->toEqual(15.000)
        ->and((float) $quote->packing_vat_amount)->toEqual(0.750)
        ->and((float) $quote->vat_total)->toEqual(6.750)
        ->and((float) $quote->grand_total)->toEqual(141.750)
        ->and($quote->payment_terms_days)->toEqual(45);

    // 4. Send, accept and convert it to a sales order (packing carried over)
    $quotationService = app(QuotationService::class);
    $quotationService->send($quote, $this->admin);
    $quotationService->accept($quote, $this->admin);
    $order = $quotationService->convertToSalesOrder($quote, $this->warehouse->warehouse_id, $this->admin);

    expect($order)->not->toBeNull()
        ->and((float) $order->packing_charge)->toEqual(15.000)
        ->and((float) $order->packing_vat_rate)->toEqual(5.00)
        ->and((float) $order->packing_vat_amount)->toEqual(0.750)
        ->and((float) $order->subtotal)->toEqual(120.000)
        ->and((float) $order->vat_total)->toEqual(6.750)
        ->and((float) $order->grand_total)->toEqual(141.750)
        ->and($order->payment_terms_days)->toEqual(45);

    // 5. Confirm the order
    $soService = app(SalesOrderService::class);
    $order = $soService->confirm($order, $this->admin);
    expect($order->status)->toEqual('CONFIRMED');

    // 6. Dispatch delivery note 1 (partial 5 units)
    $dnService = app(DeliveryNoteService::class);
    $soItem = $order->items->first();
    $dn1 = $dnService->createAndDispatch($order, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-E2E-1'], $this->admin);
    expect($dn1->status)->toEqual('DISPATCHED');

    // 7. Post the invoice from delivery note 1
    $invoiceService = app(InvoiceService::class);
    $inv1 = $invoiceService->postFromDeliveryNote($dn1, $this->admin, [
        'invoice_date' => '2026-11-01',
    ]);
    expect($inv1->status)->toEqual('POSTED');

    // 8. Assert packing is on the first invoice only
    expect((float) $inv1->packing_charge)->toEqual(15.000)
        ->and((float) $inv1->packing_vat_amount)->toEqual(0.750)
        ->and((float) $inv1->subtotal)->toEqual(60.000)
        ->and((float) $inv1->vat_total)->toEqual(3.750)
        ->and((float) $inv1->grand_total)->toEqual(78.750);

    // Dispatch delivery note 2 (remaining 5 units) and post invoice 2
    $dn2 = $dnService->createAndDispatch($order, [
        ['order_item_id' => $soItem->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-E2E-2'], $this->admin);

    $inv2 = $invoiceService->postFromDeliveryNote($dn2, $this->admin, [
        'invoice_date' => '2026-11-02',
    ]);

    expect((float) $inv2->packing_charge)->toEqual(0.000)
        ->and((float) $inv2->packing_vat_amount)->toEqual(0.000)
        ->and((float) $inv2->subtotal)->toEqual(60.000)
        ->and((float) $inv2->vat_total)->toEqual(3.000)
        ->and((float) $inv2->grand_total)->toEqual(63.000);

    // 9. Due date equals invoice date plus the term days (2026-11-01 + 45 days = 2026-12-16)
    $expectedDueDate = Carbon::parse('2026-11-01')->addDays(45)->toDateString();
    expect($inv1->due_date->toDateString())->toEqual($expectedDueDate)
        ->and($inv1->due_date->toDateString())->toEqual('2026-12-16');

    // 10. Outstanding shown on sales order page and invoice page equals CreditService::getOutstandingBalance
    $creditService = app(CreditService::class);
    $liveOutstanding = $creditService->getOutstandingBalance($this->customer);
    $formattedOutstanding = number_format($liveOutstanding, 3) . ' OMR';

    // Check sales order show page
    $soPage = $this->get(route('wholesale.orders.show', $order));
    $soPage->assertStatus(200);
    $soPage->assertSee('Outstanding:');
    $soPage->assertSee($formattedOutstanding);

    // Check sales invoice show page
    $invPage = $this->get(route('wholesale.invoices.show', $inv1));
    $invPage->assertStatus(200);
    $invPage->assertSee('Customer Outstanding:');
    $invPage->assertSee($formattedOutstanding);
});
