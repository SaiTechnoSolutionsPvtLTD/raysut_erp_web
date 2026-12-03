<?php

declare(strict_types=1);

use App\Livewire\Finance\AccountsDashboard;
use App\Livewire\Finance\SupplierBillManagement;
use App\Livewire\PurchaseImport\DutyAssessmentManagement;
use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\DutyAssessment;
use App\Models\ExchangeRate;
use App\Models\GoodsReceiptNote;
use App\Models\ImportShipment;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ApLedgerService;
use App\Services\ArLedgerService;
use App\Services\DeliveryNoteService;
use App\Services\InvoiceService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-02 10:00:00');
    config(['finance.auto_post' => true]);

    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');

    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->branch->update(['branch_type' => 'MIXED', 'is_active' => true]);

    $this->receivingWh = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('is_active', true)
        ->orderBy('warehouse_id')
        ->first()
        ?? Warehouse::create([
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_code' => 'WH-EXIT-APAR',
            'warehouse_name' => 'Exit AP/AR Main Warehouse',
            'warehouse_type' => 'DISTRIBUTION_CENTER',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $this->salesWh = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->first()
        ?? Warehouse::create([
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_code' => 'WH-EXIT-WS',
            'warehouse_name' => 'Exit Wholesale Warehouse',
            'warehouse_type' => 'DISTRIBUTION_CENTER',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $this->vatStandard = TaxVatRate::firstOrCreate(
        ['rate_percent' => 5.00],
        ['tax_name' => 'Standard VAT 5%', 'tax_type' => 'VAT', 'effective_from' => '2021-04-16', 'is_active' => true]
    );
    $this->uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $this->category = ProductCategory::firstOrCreate(
        ['category_code' => 'CAT-EXIT-APAR'],
        ['category_name' => 'Exit AP/AR Beverages', 'is_active' => true]
    );

    $this->importProduct = Product::create([
        'sku_code' => 'SKU-EXIT-IMP-01',
        'product_name' => 'Highland Single Malt 1L',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
        'is_duty_free_eligible' => false,
        'customs_duty_rate_percent' => 100.0,
        'cost_price' => 5.000,
        'selling_price' => 12.000,
        'is_stock_item' => true,
        'is_active' => true,
    ]);
    ProductPricingTier::create([
        'product_id' => $this->importProduct->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
        ['rate_to_base' => 0.385000, 'source' => 'TEST', 'is_active' => true]
    );

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

test('phase 5 AP and AR exit scenario reconciles USD PO, GRN, landed cost, supplier bill, FX payments, wholesale AR, and dashboard trial balance', function () {
    // =========================================================================
    // PART A: Purchase-to-Pay (USD PO -> GRN -> Landed Cost -> USD Bill -> Partial + Final FX Payment)
    // =========================================================================
    $supplier = Supplier::create([
        'supplier_code' => 'SUP-EXIT-USD',
        'supplier_name' => 'Scottish Highlands Distillery',
        'country' => 'United Kingdom',
        'currency_code' => 'USD',
        'payment_terms_days' => 30,
        'is_active' => true,
    ]);

    // 1. USD PO: 100 units @ $10.000 = $1,000.000 (@ 0.385000 = 385.000 OMR)
    $po = PurchaseOrder::create([
        'po_number' => 'PO-EXIT-USD-01',
        'supplier_id' => $supplier->supplier_id,
        'warehouse_id' => $this->receivingWh->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'USD',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->importProduct->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 100,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 100,
        'quantity_received' => 0,
        'unit_cost' => 10.000,
    ]);

    // 2. GRN posts Dr Inventory (1140) 385.000 / Cr Payable (2110) 385.000
    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-EXIT-USD-01')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->receivingWh->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-EXIT-USD-01')->firstOrFail();
    $grnJv = JournalEntry::with('lines')
        ->where('source_type', 'GOODS_RECEIPT')
        ->where('source_id', $grn->grn_id)
        ->where('status', 'POSTED')
        ->firstOrFail();
    expect((float) $grnJv->total_debit)->toBe(385.000);

    // 3. Import Shipment + Landed Cost duty assessment (100% duty = 385.000 + Freight 65.000 = 450.000 OMR)
    $shipment = ImportShipment::create([
        'shipment_ref' => 'SHP-EXIT-01',
        'po_id' => $po->po_id,
        'port_of_entry' => 'Port of Sohar',
        'stage' => 'CUSTOMS_CLEARANCE',
        'bayan_declaration_no' => 'BAYAN-EXIT-01',
    ]);

    Livewire::actingAs($this->admin)
        ->test(DutyAssessmentManagement::class)
        ->call('openCreateModal')
        ->set('shipment_id', (string) $shipment->shipment_id)
        ->set('assessed_date', '2026-12-02')
        ->set('cost_components', [
            ['charge_type' => 'Freight & Marine Transport', 'amount' => '65.000', 'allocation_method' => 'BY_VALUE', 'is_auto_packing' => false],
        ])
        ->call('saveAssessment')
        ->assertHasNoErrors();

    $assessment = DutyAssessment::where('shipment_id', $shipment->shipment_id)->firstOrFail();
    $expectedLandedTotal = round((float) $assessment->duty_amount + (float) $assessment->other_charges, 3);
    $lcJv = JournalEntry::with('lines')
        ->where('source_type', 'LANDED_COST')
        ->where('source_id', $assessment->assessment_id)
        ->where('status', 'POSTED')
        ->firstOrFail();
    expect((float) $lcJv->total_debit)->toBe($expectedLandedTotal)
        ->and((float) $lcJv->lines->firstWhere('account_id', $this->accounts['1140'])?->debit)->toBe($expectedLandedTotal)
        ->and((float) $lcJv->lines->firstWhere('account_id', $this->accounts['2130'])?->credit)->toBe($expectedLandedTotal);

    // 4. Create & post GRN-linked USD Supplier Bill for $1,000.000 @ 0.385000 = 385.000 OMR
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openCreateModal')
        ->set('supplier_id', (string) $supplier->supplier_id)
        ->set('po_id', (string) $po->po_id)
        ->set('grn_id', (string) $grn->grn_id)
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('supplier_bill_ref', 'VND-EXIT-1001')
        ->set('bill_date', '2026-12-02')
        ->set('due_date', '2027-01-01')
        ->set('currency_code', 'USD')
        ->set('exchange_rate', '0.385000')
        ->set('foreign_amount', '1000.000')
        ->call('save')
        ->assertHasNoErrors();

    $bill = SupplierBill::where('supplier_id', $supplier->supplier_id)->firstOrFail();
    expect($bill->status)->toBe('OPEN')
        ->and((float) $bill->base_amount)->toBe(385.000);

    $apLedger = app(ApLedgerService::class);
    expect($apLedger->supplierBalance($supplier->supplier_id))->toBe(385.000);

    // 5. Partial USD payment: $400 @ 0.380000 (cash paid 152.000, settled AP 154.000 -> realized FX gain +2.000)
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->set('pay_payment_date', '2026-12-02')
        ->set('pay_method', 'BANK_TRANSFER')
        ->set('pay_foreign_amount', '400.000')
        ->set('pay_exchange_rate', '0.380000')
        ->set('pay_reference', 'WIRE-EXIT-1')
        ->call('recordPayment')
        ->assertHasNoErrors();

    $bill->refresh();
    expect($bill->status)->toBe('PARTIALLY_PAID')
        ->and($apLedger->supplierBalance($supplier->supplier_id))->toBe(231.000);

    $midAgeing = $apLedger->ageing('2026-12-02', $supplier->supplier_id);
    expect((float) $midAgeing['totals']['current'])->toBe(231.000)
        ->and((float) $midAgeing['totals']['total'])->toBe(231.000);

    // 6. Final USD payment: $600 @ 0.395000 (cash paid 237.000, settled AP 231.000 -> realized FX loss -6.000)
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->set('pay_payment_date', '2026-12-02')
        ->set('pay_method', 'BANK_TRANSFER')
        ->set('pay_foreign_amount', '600.000')
        ->set('pay_exchange_rate', '0.395000')
        ->set('pay_reference', 'WIRE-EXIT-2')
        ->call('recordPayment')
        ->assertHasNoErrors();

    $bill->refresh();
    expect($bill->status)->toBe('PAID')
        ->and($apLedger->supplierBalance($supplier->supplier_id))->toBe(0.0);

    $finalAgeing = $apLedger->ageing('2026-12-02', $supplier->supplier_id);
    expect($finalAgeing['rows'])->toBeEmpty()
        ->and((float) $finalAgeing['totals']['total'])->toBe(0.0);

    $apStatement = $apLedger->statement($supplier->supplier_id);
    expect($apStatement['rows'])->toHaveCount(3)
        ->and($apStatement['closing_balance'])->toBe(0.0)
        ->and((float) $apStatement['total_credit'])->toBe(385.000)
        ->and((float) $apStatement['total_debit'])->toBe(385.000);

    // Verify Supplier Payable (2110) nets to 0.000 after full settlement and Inventory (1140) equals GRN + Landed Cost
    $pmtIds = SupplierPayment::where('supplier_id', $supplier->supplier_id)->pluck('payment_id')->all();
    $apJournalIds = JournalEntry::whereIn('status', ['POSTED', 'REVERSED'])
        ->where(function ($q) use ($grn, $bill, $pmtIds, $assessment) {
            $q->where(fn ($s) => $s->where('source_type', 'GOODS_RECEIPT')->where('source_id', $grn->grn_id))
              ->orWhere(fn ($s) => $s->where('source_type', 'SUPPLIER_BILL')->where('source_id', $bill->bill_id))
              ->orWhere(fn ($s) => $s->where('source_type', 'SUPPLIER_PAYMENT')->whereIn('source_id', $pmtIds))
              ->orWhere(fn ($s) => $s->where('source_type', 'LANDED_COST')->where('source_id', $assessment->assessment_id));
        })
        ->pluck('journal_id')
        ->all();

    $payableNet = DB::table('journal_lines')
        ->whereIn('journal_id', $apJournalIds)
        ->where('account_id', $this->accounts['2110'])
        ->selectRaw('COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) as bal')
        ->value('bal');
    $inventoryNet = DB::table('journal_lines')
        ->whereIn('journal_id', $apJournalIds)
        ->where('account_id', $this->accounts['1140'])
        ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as bal')
        ->value('bal');
    $fxNet = DB::table('journal_lines')
        ->whereIn('journal_id', $apJournalIds)
        ->where('account_id', $this->accounts['4210'])
        ->selectRaw('COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) as bal')
        ->value('bal');

    expect(round((float) $payableNet, 3))->toBe(0.000)
        ->and(round((float) $inventoryNet, 3))->toBe(round(385.000 + $expectedLandedTotal, 3))
        ->and(round((float) $fxNet, 3))->toBe(-4.000); // +2.000 gain - 6.000 loss

    // =========================================================================
    // PART B: Order-to-Cash (Wholesale SO -> DN -> Invoice -> Partial Payment -> AR Ledger/Ageing)
    // =========================================================================
    $stockBatch = StockBatch::create([
        'batch_number' => 'EXIT-BATCH-01',
        'product_id' => $this->importProduct->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-12-31',
    ]);
    app(StockLedgerService::class)->recordIntake($this->salesWh->warehouse_id, $this->importProduct->product_id, $stockBatch->batch_id, 50);

    $customer = Customer::create([
        'customer_code' => 'CUST-EXIT-WS',
        'customer_name' => 'Al Mouj Hospitality LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    // 10 * 10.000 + 5% VAT = 105.000 OMR
    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->salesWh->warehouse_id,
    ], [
        ['product_id' => $this->importProduct->product_id, 'quantity' => 10, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);

    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 10],
    ], ['vehicle_no' => 'OM-771', 'driver_name' => 'Hilal'], $this->admin);

    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin);
    expect((float) $invoice->grand_total)->toBe(105.000);

    app(InvoiceService::class)->recordPayment($invoice->fresh(), [
        'amount' => 45.000,
        'method' => 'CASH',
        'reference' => 'AR-EXIT-PART-01',
    ], $this->admin);

    $arLedger = app(ArLedgerService::class);
    $arBalance = $arLedger->customerBalance($customer->customer_id);
    $arAgeing = $arLedger->ageing('2026-12-02', $customer->customer_id);
    $arStatement = $arLedger->statement($customer->customer_id);

    $arGlBalance = DB::table('journal_lines')
        ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
        ->where('journal_entries.status', 'POSTED')
        ->where('journal_lines.account_id', $this->accounts['1130'])
        ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) - COALESCE(SUM(journal_lines.credit), 0) as bal')
        ->value('bal');

    expect($arBalance)->toBe(60.000)
        ->and((float) $arAgeing['totals']['current'])->toBe(60.000)
        ->and((float) $arAgeing['totals']['total'])->toBe(60.000)
        ->and((float) $arStatement['closing_balance'])->toBe(60.000)
        ->and(round((float) $arGlBalance, 3))->toBe(60.000);

    // =========================================================================
    // PART C: Trial Balance & AccountsDashboard Books Check
    // =========================================================================
    $journals = JournalEntry::with('lines')->whereIn('status', ['POSTED', 'REVERSED'])->get();
    expect($journals)->not->toBeEmpty();

    foreach ($journals as $j) {
        $lineDr = round((float) $j->lines->sum('debit'), 3);
        $lineCr = round((float) $j->lines->sum('credit'), 3);
        expect(abs($lineDr - $lineCr))->toBeLessThan(0.001)
            ->and(abs((float) $j->total_debit - (float) $j->total_credit))->toBeLessThan(0.001);
    }

    $totals = DB::table('journal_lines')
        ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
        ->whereIn('journal_entries.status', ['POSTED', 'REVERSED'])
        ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as dr, COALESCE(SUM(journal_lines.credit), 0) as cr')
        ->first();

    expect(round((float) $totals->dr, 3))->toBe(round((float) $totals->cr, 3));

    Livewire::actingAs($this->admin)
        ->test(AccountsDashboard::class)
        ->assertViewHas('isBooksBalanced', true)
        ->assertViewHas('booksDiff', fn ($v) => abs((float) $v) < 0.001)
        ->assertSee('Balanced')
        ->assertSee('Debits equal credits');
});
