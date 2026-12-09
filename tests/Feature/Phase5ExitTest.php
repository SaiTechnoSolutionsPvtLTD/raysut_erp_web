<?php

declare(strict_types=1);

use App\Livewire\Finance\OpeningBalanceEntry;
use App\Livewire\Finance\SupplierBillManagement;
use App\Livewire\Finance\VoucherManagement;
use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Models\AccountGroup;
use App\Models\AccountType;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\GoodsReceiptNote;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ApLedgerService;
use App\Services\ArLedgerService;
use App\Services\CashBankDayBookService;
use App\Services\DeliveryNoteService;
use App\Services\FinancialStatementsService;
use App\Services\InvoiceService;
use App\Services\JournalService;
use App\Services\PosCheckoutService;
use App\Services\SalesOrderService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use App\Services\VatReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function ensureExitPeriods(): void
{
    $fy = FiscalYear::firstOrCreate(
        ['year_name' => 'FY 2026'],
        [
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'OPEN',
        ]
    );

    $months = [
        10 => ['name' => 'October 2026', 'start' => '2026-10-01', 'end' => '2026-10-31', 'status' => 'CLOSED'],
        11 => ['name' => 'November 2026', 'start' => '2026-11-01', 'end' => '2026-11-30', 'status' => 'OPEN'],
        12 => ['name' => 'December 2026', 'start' => '2026-12-01', 'end' => '2026-12-31', 'status' => 'OPEN'],
    ];

    foreach ($months as $monthNum => $cfg) {
        FiscalPeriod::updateOrCreate(
            ['fiscal_year_id' => $fy->fiscal_year_id, 'period_name' => $cfg['name']],
            [
                'period_name' => $cfg['name'],
                'start_date' => $cfg['start'],
                'end_date' => $cfg['end'],
                'status' => $cfg['status'],
            ]
        );
    }
}

beforeEach(function () {
    $this->travelTo('2026-12-03 10:00:00');
    config(['finance.auto_post' => true]);

    $this->seed();
    ensureExitPeriods();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    foreach ([$superAdminRole, Role::firstOrCreate(['role_name' => 'Cashier'])] as $role) {
        if (! $this->admin->hasRole($role->role_name)) {
            $this->admin->roles()->attach($role->role_id);
        }
    }
    $this->admin->load('roles.permissions');

    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->branch->update(['branch_type' => 'MIXED', 'is_active' => true]);

    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->orderBy('warehouse_id')
        ->firstOrFail();

    $this->counter = Counter::firstOrCreate(
        ['counter_code' => 'CNT-P5-EXIT'],
        [
            'branch_id' => $this->branch->branch_id,
            'counter_name' => 'Phase5 Exit POS Counter',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]
    );

    $this->vatStandard = TaxVatRate::firstOrCreate(
        ['rate_percent' => 5.00],
        ['tax_name' => 'Standard VAT 5%', 'tax_type' => 'VAT', 'effective_from' => '2021-04-16', 'is_active' => true]
    );
    $this->uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $this->category = ProductCategory::firstOrCreate(
        ['category_code' => 'CAT-P5-EXIT'],
        ['category_name' => 'Phase 5 Exit Beverages', 'is_active' => true]
    );

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');

    // Ensure an Expense account exists under 5200 for Voucher & Input VAT testing
    $expenseType = AccountType::where('type_code', 'EXPENSE')->firstOrFail();
    $opexGroup = AccountGroup::where('account_type_id', $expenseType->account_type_id)
        ->where('group_name', 'Operating Expenses')
        ->first();
    $opexHeader = ChartOfAccount::where('account_code', '5200')->first();

    $utilityAcc = ChartOfAccount::firstOrCreate(
        ['account_code' => '5220'],
        [
            'account_name' => 'Utilities & Office Expenses',
            'account_type_id' => $expenseType->account_type_id,
            'account_group_id' => $opexGroup?->account_group_id,
            'parent_account_id' => $opexHeader?->account_id,
            'is_group' => false,
            'is_active' => true,
            'is_system' => false,
        ]
    );
    $this->accounts->put('5220', $utilityAcc->account_id);

    BankAccount::firstOrCreate(
        ['account_no' => '0301-P5EXIT-001'],
        [
            'bank_name' => 'Bank Muscat',
            'branch_name' => 'Ruwi Main',
            'iban' => 'OM990270301000000001',
            'currency_code' => 'OMR',
            'gl_account_id' => $this->accounts['1120'],
            'is_active' => true,
        ]
    );

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
        ['rate_to_base' => 0.385000, 'source' => 'TEST', 'is_active' => true]
    );
});

test('end-to-end Phase 5 finance integration reconciles all statements, sub-ledgers, VAT, and cash/bank', function () {
    $journalService = app(JournalService::class);

    // 1. Opening Balance voucher via OpeningBalanceEntry (2026-12-01)
    Livewire::actingAs($this->admin)
        ->test(OpeningBalanceEntry::class)
        ->set('as_of_date', '2026-12-01')
        ->set('branch_id', $this->branch->branch_id)
        ->set('amounts.' . $this->accounts['1110'] . '.debit', '1000.000')
        ->set('amounts.' . $this->accounts['1120'] . '.debit', '5000.000')
        ->set('amounts.' . $this->accounts['3110'] . '.credit', '6000.000')
        ->call('postOpeningBalances')
        ->assertHasNoErrors()
        ->assertSet('formError', '');

    $openingJv = JournalEntry::where('source_type', 'OPENING_BALANCE')
        ->where('status', 'POSTED')
        ->firstOrFail();
    expect($openingJv->journal_number)->toStartWith('OPB-');

    // 2. Prior-month JV (2026-11-15) so December statements carry prior opening balances
    $novDraft = $journalService->createDraft([
        'journal_date' => '2026-11-15',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'November capital contribution',
    ], [
        ['account_id' => $this->accounts['1120'], 'debit' => 2000.000, 'credit' => 0.0, 'narration' => 'Bank capital deposit'],
        ['account_id' => $this->accounts['3110'], 'debit' => 0.0, 'credit' => 2000.000, 'narration' => 'Retained equity'],
    ], $this->admin->user_id);
    $journalService->post($novDraft, $this->admin->user_id);

    // Prepare product & opening physical stock
    $product = Product::create([
        'sku_code' => 'SKU-P5EXIT-01',
        'product_name' => 'Premium Beverage Reserve',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
        'cost_price' => 5.000,
        'selling_price' => 10.000,
        'is_stock_item' => true,
        'is_active' => true,
    ]);
    ProductPricingTier::create([
        'product_id' => $product->product_id,
        'price_tier' => 'RETAIL',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);
    ProductPricingTier::create([
        'product_id' => $product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);
    $batch = StockBatch::create([
        'batch_number' => 'P5-EXIT-B01',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-12-31',
    ]);
    app(StockLedgerService::class)->recordIntake($this->warehouse->warehouse_id, $product->product_id, $batch->batch_id, 200);

    // 3. Wholesale Sales Invoice (5% VAT, COGS, partial CASH payment)
    $customer = Customer::create([
        'customer_code' => 'CUST-P5-EXIT',
        'customer_name' => 'Muscat Bay Trading LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 10000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    // 10 * 10.000 + 5% VAT = 105.000 OMR; pay 50.000 -> open AR = 55.000
    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [
        ['product_id' => $product->product_id, 'quantity' => 10, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 10],
    ], ['vehicle_no' => 'OM-555', 'driver_name' => 'Tariq'], $this->admin);
    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin);
    app(InvoiceService::class)->recordPayment($invoice->fresh(), [
        'amount' => 50.000,
        'method' => 'CASH',
        'reference' => 'RCPT-P5-01',
    ], $this->admin);

    // 4. Local OMR Purchase: PO -> GRN -> GRN-linked SupplierBill (100.000 OMR) + Input VAT voucher (10.000 VAT on 200.000)
    $localSupplier = Supplier::create([
        'supplier_code' => 'SUP-P5-LOC',
        'supplier_name' => 'Oman Local Packaging LLC',
        'country' => 'Oman',
        'currency_code' => 'OMR',
        'payment_terms_days' => 30,
        'is_active' => true,
    ]);
    $localPo = PurchaseOrder::create([
        'po_number' => 'PO-P5-LOC-01',
        'supplier_id' => $localSupplier->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-02',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $localPo->po_id,
        'product_id' => $product->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 20,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 20,
        'quantity_received' => 0,
        'unit_cost' => 5.000,
    ]);
    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-P5-LOC-01')
        ->set('po_id', (string) $localPo->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $localGrn = GoodsReceiptNote::where('grn_number', 'GRN-P5-LOC-01')->firstOrFail();
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openCreateModal')
        ->set('supplier_id', (string) $localSupplier->supplier_id)
        ->set('po_id', (string) $localPo->po_id)
        ->set('grn_id', (string) $localGrn->grn_id)
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('supplier_bill_ref', 'LOC-BILL-01')
        ->set('bill_date', '2026-12-02')
        ->set('due_date', '2027-01-01')
        ->set('currency_code', 'OMR')
        ->set('exchange_rate', '1.000000')
        ->set('foreign_amount', '100.000')
        ->call('save')
        ->assertHasNoErrors();

    // Post an Input VAT expense entry (200.000 net + 10.000 Input VAT = 210.000 paid from Bank)
    $vatJvDraft = $journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Taxable office services with 5% Input VAT',
    ], [
        [
            'account_id' => $this->accounts['5220'],
            'debit' => 200.000,
            'credit' => 0.0,
            'narration' => 'Taxable supply expense',
        ],
        [
            'account_id' => $this->accounts['1150'],
            'debit' => 10.000,
            'credit' => 0.0,
            'narration' => 'Input VAT 5% on office services',
            'tax_rate_id' => $this->vatStandard->tax_rate_id,
            'tax_base' => 200.000,
            'tax_amount' => 10.000,
            'vat_type' => 'INPUT',
        ],
        [
            'account_id' => $this->accounts['1120'],
            'debit' => 0.0,
            'credit' => 210.000,
            'narration' => 'Bank transfer for office services',
        ],
    ], $this->admin->user_id);
    $journalService->post($vatJvDraft, $this->admin->user_id);

    // 5. Foreign USD Purchase: PO -> GRN -> USD SupplierBill -> Partial USD payment with realized FX gain
    $usdSupplier = Supplier::create([
        'supplier_code' => 'SUP-P5-USD',
        'supplier_name' => 'Speyside Exports UK',
        'country' => 'United Kingdom',
        'currency_code' => 'USD',
        'payment_terms_days' => 45,
        'is_active' => true,
    ]);
    $usdPo = PurchaseOrder::create([
        'po_number' => 'PO-P5-USD-01',
        'supplier_id' => $usdSupplier->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-02',
        'currency_code' => 'USD',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $usdPo->po_id,
        'product_id' => $product->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 50,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 50,
        'quantity_received' => 0,
        'unit_cost' => 20.000,
    ]);
    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-P5-USD-01')
        ->set('po_id', (string) $usdPo->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $usdGrn = GoodsReceiptNote::where('grn_number', 'GRN-P5-USD-01')->firstOrFail();
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openCreateModal')
        ->set('supplier_id', (string) $usdSupplier->supplier_id)
        ->set('po_id', (string) $usdPo->po_id)
        ->set('grn_id', (string) $usdGrn->grn_id)
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('supplier_bill_ref', 'USD-INV-9001')
        ->set('bill_date', '2026-12-02')
        ->set('due_date', '2027-01-16')
        ->set('currency_code', 'USD')
        ->set('exchange_rate', '0.385000')
        ->set('foreign_amount', '1000.000')
        ->call('save')
        ->assertHasNoErrors();

    $usdBill = SupplierBill::where('supplier_id', $usdSupplier->supplier_id)->firstOrFail();
    // Pay $400 @ 0.380000 (cash paid 152.000, settled AP 154.000 => realized FX gain 2.000 OMR)
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $usdBill->bill_id)
        ->set('pay_payment_date', '2026-12-03')
        ->set('pay_method', 'BANK_TRANSFER')
        ->set('pay_foreign_amount', '400.000')
        ->set('pay_exchange_rate', '0.380000')
        ->set('pay_reference', 'SWIFT-USD-400')
        ->call('recordPayment')
        ->assertHasNoErrors();

    // 6. POS shift + sale (2 * 10.000 = 20.000 + 1.000 VAT = 21.000 Cash)
    $shiftService = app(ShiftService::class);
    $checkoutService = app(PosCheckoutService::class);
    $shift = $shiftService->open($this->admin, $this->counter->counter_id, 50.000);
    $checkoutService->checkout(
        $this->admin,
        $this->counter,
        [['product_id' => $product->product_id, 'quantity' => 2, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 25.000]
    );
    $shiftService->close($shift->fresh(), 71.000, 0.000, 'Balanced close', 5.000, $this->admin);

    // 7. Vouchers: Cash Payment, Bank Payment with Cheque No, Contra, and Cancelled Voucher
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'CASH_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('payee_name', 'Oman Courier Co')
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('lines', [['account_id' => (string) $this->accounts['5220'], 'amount' => '15.000', 'narration' => 'Courier charges']])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'BANK_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('payee_name', 'Muscat Power & Water')
        ->set('credit_account_id', (string) $this->accounts['1120'])
        ->set('cheque_no', 'CHQ-5001')
        ->set('cheque_date', '2026-12-03')
        ->set('lines', [['account_id' => (string) $this->accounts['5220'], 'amount' => '35.000', 'narration' => 'Electricity bill']])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'CONTRA')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('from_account_id', (string) $this->accounts['1110'])
        ->set('to_account_id', (string) $this->accounts['1120'])
        ->set('contra_amount', '100.000')
        ->set('narration', 'Cash deposit to Bank Muscat')
        ->call('saveVoucher')
        ->assertHasNoErrors();

    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'CASH_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('payee_name', 'Voided Payee')
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('lines', [['account_id' => (string) $this->accounts['5220'], 'amount' => '10.000', 'narration' => 'Duplicate voucher']])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $toCancel = JournalEntry::where('source_type', 'CASH_PAYMENT')
        ->where('payee_name', 'Voided Payee')
        ->firstOrFail();

    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCancelModal', $toCancel->journal_id)
        ->set('cancelReason', 'Duplicate entry')
        ->call('cancelVoucher')
        ->assertHasNoErrors();

    expect($toCancel->fresh()->status)->toBe('REVERSED');

    // =========================================================================
    // ASSERTIONS
    // =========================================================================

    // A. Zero FINANCE_POST_FAILED audit entries
    expect(AuditLog::where('action', 'FINANCE_POST_FAILED')->count())->toBe(0);

    // B. Every posted/reversed journal balances
    $journals = JournalEntry::with('lines')->whereIn('status', ['POSTED', 'REVERSED'])->get();
    expect($journals)->not->toBeEmpty();
    foreach ($journals as $j) {
        $dr = round((float) $j->lines->sum('debit'), 3);
        $cr = round((float) $j->lines->sum('credit'), 3);
        expect(abs($dr - $cr))->toBeLessThan(0.001)
            ->and(abs((float) $j->total_debit - (float) $j->total_credit))->toBeLessThan(0.001);
    }

    $statements = app(FinancialStatementsService::class);

    // C. Trial Balance balanced (closing_diff == 0.000)
    $tb = $statements->trialBalance('2026-12-01', '2026-12-31', null, 'detailed', false);
    expect($tb['totals']['is_balanced'])->toBeTrue()
        ->and(abs((float) $tb['totals']['closing_diff']))->toBeLessThan(0.001)
        ->and(abs((float) $tb['totals']['period_diff']))->toBeLessThan(0.001);

    // D. P&L Net Profit == Balance Sheet Current Year Profit, and Balance Sheet difference == 0.000
    $pl = $statements->profitAndLoss('2026-01-01', '2026-12-31');
    $bs = $statements->balanceSheet('2026-12-31');
    expect($bs['totals']['is_balanced'])->toBeTrue()
        ->and(abs((float) $bs['totals']['difference']))->toBeLessThan(0.001)
        ->and(round((float) $pl['totals']['net_profit'], 3))->toBe(round((float) $bs['totals']['current_year_profit'], 3));

    // E. Control Account Summary (AR 1130 & AP 2110) difference == 0.000
    $ctrl = $statements->controlAccountSummary('2026-12-31');
    expect($ctrl['all_reconciled'])->toBeTrue();
    foreach ($ctrl['rows'] as $row) {
        expect($row['is_reconciled'])->toBeTrue()
            ->and(abs((float) $row['difference']))->toBeLessThan(0.001);
    }
    $arOpen = app(ArLedgerService::class)->ageing('2026-12-31')['totals']['total'];
    $apOpen = app(ApLedgerService::class)->ageing('2026-12-31')['totals']['total'];
    expect(round((float) $arOpen, 3))->toBe(55.000)
        ->and(round((float) $apOpen, 3))->toBe(331.000); // 100.000 local + (385.000 - 154.000) USD = 331.000

    // F. VAT Return equals GL 2120 (Output VAT = 6.000) & GL 1150 (Input VAT = 10.000)
    $vatReturn = app(VatReturnService::class)->build('2026-12-01', '2026-12-31');
    expect(round((float) $vatReturn['totals']['output_vat'], 3))->toBe(6.000)
        ->and(round((float) $vatReturn['totals']['input_vat'], 3))->toBe(10.000)
        ->and(abs((float) $vatReturn['reconciliation']['output_diff']))->toBeLessThan(0.001)
        ->and(abs((float) $vatReturn['reconciliation']['input_diff']))->toBeLessThan(0.001);

    // G. Cash & Bank Book Summary matches GL closing balances
    $cb = app(CashBankDayBookService::class)->cashBankSummary('2026-12-01', '2026-12-31');
    $cbByCode = collect($cb['rows'])->keyBy('account_code');
    $glCash = round((float) $statements->glEnquiry($this->accounts['1110'], '2026-12-01', '2026-12-31')['totals']['closing_balance'], 3);
    $glBank = round((float) $statements->glEnquiry($this->accounts['1120'], '2026-12-01', '2026-12-31')['totals']['closing_balance'], 3);
    expect(round((float) $cbByCode['1110']['closing'], 3))->toBe($glCash)
        ->and(round((float) $cbByCode['1120']['closing'], 3))->toBe($glBank);

    // H. Day Book excluding cancelled omits the voided 10.000 voucher
    $dayBookActive = app(CashBankDayBookService::class)->dayBook('2026-12-01', '2026-12-31', '', '', false);
    $activeIds = collect($dayBookActive['days'])->flatMap(fn ($d) => collect($d['entries'])->pluck('journal_id'))->all();
    expect($activeIds)->not->toContain($toCancel->journal_id);
});

test('opening balance screen enforces control exclusions, duplicate date lock, closed period guard, CSV preview validation, and APPROVE cancel', function () {
    // 1. AR & AP control accounts excluded & guidance note rendered
    $component = Livewire::actingAs($this->admin)->test(OpeningBalanceEntry::class);
    $component->assertSee('Customer and supplier opening balances are loaded with outstanding invoices and bills in the data migration step')
        ->assertDontSee('1130')
        ->assertDontSee('2110');

    // 2. CSV upload validation catches unknown code, control account 1130, both debit/credit, negative
    $badCsv = "account_code,debit,credit\n9999,10.000,0.000\n1130,50.000,0.000\n1110,10.000,5.000\n1120,-5.000,0.000\n";
    $badFile = UploadedFile::fake()->createWithContent('bad_ob.csv', $badCsv);

    Livewire::actingAs($this->admin)
        ->test(OpeningBalanceEntry::class)
        ->set('csvFile', $badFile)
        ->assertSet('previewHasErrors', true)
        ->call('applyCsvPreview')
        ->assertSet('formError', 'Fix the validation errors in the CSV preview before applying to the grid.');

    // 3. Valid CSV upload -> preview -> apply -> blocked in closed month -> succeeds in open month -> blocks duplicate date
    $goodCsv = "account_code,debit,credit\n1110,750.000,0.000\n3110,0.000,750.000\n";
    $goodFile = UploadedFile::fake()->createWithContent('good_ob.csv', $goodCsv);

    $cmp = Livewire::actingAs($this->admin)
        ->test(OpeningBalanceEntry::class)
        ->set('csvFile', $goodFile)
        ->assertSet('previewHasErrors', false)
        ->call('applyCsvPreview')
        ->set('as_of_date', '2026-10-15') // CLOSED October period
        ->set('branch_id', $this->branch->branch_id)
        ->call('postOpeningBalances')
        ->assertHasErrors(['as_of_date']);

    expect(JournalEntry::where('source_type', 'OPENING_BALANCE')->count())->toBe(0);

    $cmp->set('as_of_date', '2026-12-01')
        ->call('postOpeningBalances')
        ->assertHasNoErrors();

    $postedOb = JournalEntry::where('source_type', 'OPENING_BALANCE')->where('status', 'POSTED')->firstOrFail();
    expect($postedOb->journal_number)->toStartWith('OPB-');

    // Second posted opening voucher for same date is blocked
    Livewire::actingAs($this->admin)
        ->test(OpeningBalanceEntry::class)
        ->set('as_of_date', '2026-12-01')
        ->set('branch_id', $this->branch->branch_id)
        ->set('amounts.' . $this->accounts['1110'] . '.debit', '100.000')
        ->set('amounts.' . $this->accounts['3110'] . '.credit', '100.000')
        ->call('postOpeningBalances')
        ->assertHasErrors(['as_of_date']);

    // 4. Cancel requires APPROVE permission; user with VIEW/CREATE only is forbidden
    $clerkRole = Role::create(['role_name' => 'OB Clerk']);
    $clerkPermIds = Permission::where('module_name', 'Finance — Core Accounting')
        ->whereIn('action_code', ['VIEW', 'CREATE'])
        ->pluck('permission_id')
        ->all();
    $clerkRole->permissions()->sync($clerkPermIds);
    $clerk = User::create([
        'username' => 'ob_clerk',
        'full_name' => 'OB Clerk',
        'email' => 'ob_clerk@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $clerk->roles()->attach($clerkRole->role_id);

    Livewire::actingAs($clerk)
        ->test(OpeningBalanceEntry::class)
        ->call('openCancelModal', $postedOb->journal_id)
        ->assertForbidden();

    // Admin (with APPROVE) cancels with reason -> reverses via JournalService
    Livewire::actingAs($this->admin)
        ->test(OpeningBalanceEntry::class)
        ->call('openCancelModal', $postedOb->journal_id)
        ->set('cancelReason', 'Re-entering audited balances')
        ->call('cancelOpeningVoucher')
        ->assertHasNoErrors();

    expect($postedOb->fresh()->status)->toBe('REVERSED');
});
