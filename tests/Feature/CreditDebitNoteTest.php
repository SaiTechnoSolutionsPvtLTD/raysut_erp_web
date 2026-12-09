<?php

declare(strict_types=1);

use App\Livewire\Finance\CreditNoteManagement;
use App\Livewire\Finance\DebitNoteManagement;
use App\Livewire\Finance\SupplierBillManagement;
use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\CustomerCreditNote;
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
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierDebitNote;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ApLedgerService;
use App\Services\ArLedgerService;
use App\Services\CreditService;
use App\Services\DeliveryNoteService;
use App\Services\FinancialStatementsService;
use App\Services\InvoiceService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use App\Services\VatReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeCnDnUser(Branch $branch, string $username, array $actionCodes): User
{
    $role = Role::create(['role_name' => 'CNDN ' . $username]);
    $permIds = Permission::where('module_name', 'Finance — Core Accounting')
        ->whereIn('action_code', $actionCodes)
        ->pluck('permission_id')
        ->all();
    $role->permissions()->sync($permIds);

    $user = User::create([
        'username' => $username,
        'full_name' => 'Test ' . $username,
        'email' => $username . '@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $branch->branch_id,
        'is_active' => true,
    ]);
    $user->roles()->attach($role->role_id);
    $user->load('roles.permissions');

    return $user;
}

beforeEach(function () {
    $this->travelTo('2026-12-03 10:00:00');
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

    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->orderBy('warehouse_id')
        ->firstOrFail();

    $fy = FiscalYear::firstOrCreate(
        ['year_name' => 'FY 2026'],
        ['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'OPEN']
    );
    FiscalPeriod::updateOrCreate(
        ['fiscal_year_id' => $fy->fiscal_year_id, 'period_name' => 'October 2026'],
        ['period_name' => 'October 2026', 'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'status' => 'CLOSED']
    );
    FiscalPeriod::updateOrCreate(
        ['fiscal_year_id' => $fy->fiscal_year_id, 'period_name' => 'December 2026'],
        ['period_name' => 'December 2026', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'OPEN']
    );

    $this->vatStandard = TaxVatRate::firstOrCreate(
        ['rate_percent' => 5.00],
        ['tax_name' => 'Standard VAT 5%', 'tax_type' => 'VAT', 'effective_from' => '2021-04-16', 'is_active' => true]
    );
    $this->uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $this->category = ProductCategory::firstOrCreate(['category_code' => 'CAT-CNDN'], ['category_name' => 'CN DN Goods', 'is_active' => true]);
    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');

    $this->product = Product::create([
        'sku_code' => 'SKU-CNDN-01',
        'product_name' => 'Reserve Malt',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
        'cost_price' => 5.000,
        'selling_price' => 10.000,
        'is_stock_item' => true,
        'is_active' => true,
    ]);
    ProductPricingTier::create([
        'product_id' => $this->product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);
    $batch = StockBatch::create([
        'batch_number' => 'BATCH-CNDN-01',
        'product_id' => $this->product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-12-31',
    ]);
    app(StockLedgerService::class)->recordIntake($this->warehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 100);
});

test('customer credit note adjusts AR balances, VAT return, control reconciliation, over-credit/closed guards, print, and cancel reversal', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-CN-01',
        'customer_name' => 'Horizon Hotels LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    // 10 * 10.000 + 5% VAT = 105.000; pay 45.000 -> open balance = 60.000
    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [
        ['product_id' => $this->product->product_id, 'quantity' => 10, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 10],
    ], ['vehicle_no' => 'OM-101', 'driver_name' => 'Ali'], $this->admin);

    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin);
    app(InvoiceService::class)->recordPayment($invoice->fresh(), [
        'amount' => 45.000,
        'method' => 'CASH',
        'reference' => 'PMT-CN-01',
    ], $this->admin);

    // Over-credit > 60.000 is rejected
    Livewire::actingAs($this->admin)
        ->test(CreditNoteManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', (string) $customer->customer_id)
        ->set('invoice_id', (string) $invoice->invoice_id)
        ->set('note_date', '2026-12-03')
        ->set('taxable_amount', '60.000')
        ->set('tax_rate_id', (string) $this->vatStandard->tax_rate_id) // total 63.000 > 60.000
        ->set('reason', 'Over-credit check')
        ->call('saveCreditNote')
        ->assertHasErrors(['creditNote']);
    expect(CustomerCreditNote::count())->toBe(0);

    // Closed month October 2026 is blocked
    Livewire::actingAs($this->admin)
        ->test(CreditNoteManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', (string) $customer->customer_id)
        ->set('invoice_id', (string) $invoice->invoice_id)
        ->set('note_date', '2026-10-15')
        ->set('taxable_amount', '20.000')
        ->set('tax_rate_id', (string) $this->vatStandard->tax_rate_id)
        ->set('reason', 'Closed month check')
        ->call('saveCreditNote')
        ->assertHasErrors(['creditNote']);
    expect(CustomerCreditNote::count())->toBe(0);

    // Post valid Credit Note: 20.000 + 1.000 VAT = 21.000 -> remaining AR = 39.000
    Livewire::actingAs($this->admin)
        ->test(CreditNoteManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', (string) $customer->customer_id)
        ->set('invoice_id', (string) $invoice->invoice_id)
        ->set('note_date', '2026-12-03')
        ->set('taxable_amount', '20.000')
        ->set('tax_rate_id', (string) $this->vatStandard->tax_rate_id)
        ->set('reason', 'Agreed price rebate')
        ->call('saveCreditNote')
        ->assertHasNoErrors();

    $cn = CustomerCreditNote::with('journal.lines')->firstOrFail();
    expect($cn->note_no)->toStartWith('CN-')
        ->and($cn->status)->toBe('POSTED')
        ->and((float) $cn->vat_amount)->toBe(1.000)
        ->and((float) $cn->total_amount)->toBe(21.000)
        ->and($cn->journal->source_type)->toBe('CREDIT_NOTE')
        ->and((float) $cn->journal->total_debit)->toBe(21.000)
        ->and((float) $cn->journal->total_credit)->toBe(21.000);

    $invoice = $invoice->fresh();
    expect((float) $invoice->credited_amount)->toBe(21.000)
        ->and((float) $invoice->balance_due)->toBe(39.000)
        ->and($invoice->status)->toBe('PARTIALLY_PAID');

    // VAT Return output VAT drops from 5.000 to 4.000 with 0.000 diff
    $vat = app(VatReturnService::class)->build('2026-12-01', '2026-12-31');
    expect(round((float) $vat['totals']['output_vat'], 3))->toBe(4.000)
        ->and(abs((float) $vat['reconciliation']['output_diff']))->toBeLessThan(0.001);

    // ArLedgerService, CreditService, ControlAccountSummary all show 39.000
    $ar = app(ArLedgerService::class);
    $stmt = $ar->statement($customer->customer_id);
    $ageing = $ar->ageing('2026-12-03', $customer->customer_id);
    $outstanding = $ar->outstandingInvoices($customer->customer_id);
    $ctrl = app(FinancialStatementsService::class)->controlAccountSummary('2026-12-03');
    $arRow = collect($ctrl['rows'])->firstWhere('key', 'RECEIVABLE');

    expect($ar->customerBalance($customer->customer_id))->toBe(39.000)
        ->and(round((float) $outstanding->first()['balance'], 3))->toBe(39.000)
        ->and(round((float) $stmt['closing_balance'], 3))->toBe(39.000)
        ->and(collect($stmt['rows'])->contains(fn ($r) => $r['type'] === 'CREDIT_NOTE' && abs((float) $r['credit'] - 21.000) < 0.001))->toBeTrue()
        ->and(round((float) $ageing['totals']['total'], 3))->toBe(39.000)
        ->and(app(CreditService::class)->getOutstandingBalance($customer))->toBe(39.000)
        ->and(round((float) $arRow['gl_balance'], 3))->toBe(39.000)
        ->and(round((float) $arRow['subledger_total'], 3))->toBe(39.000)
        ->and(abs((float) $arRow['difference']))->toBeLessThan(0.001);

    // Print route renders 200 with VAT ID, words, signature
    $this->actingAs($this->admin)
        ->get(route('finance.credit-notes.print', $cn->note_id))
        ->assertOk()
        ->assertSee('VAT ID:')
        ->assertSee($cn->note_no)
        ->assertSee('Twenty One');

    // Cancel Credit Note restores balance to 60.000 & VAT output to 5.000
    Livewire::actingAs($this->admin)
        ->test(CreditNoteManagement::class)
        ->call('openCancelModal', $cn->note_id)
        ->set('cancelReason', 'Issued against wrong period')
        ->call('confirmCancel')
        ->assertHasNoErrors();

    expect($cn->fresh()->status)->toBe('CANCELLED')
        ->and($cn->journal->fresh()->status)->toBe('REVERSED')
        ->and((float) $invoice->fresh()->credited_amount)->toBe(0.000)
        ->and((float) $invoice->fresh()->balance_due)->toBe(60.000)
        ->and($ar->customerBalance($customer->customer_id))->toBe(60.000)
        ->and(round((float) app(VatReturnService::class)->build('2026-12-01', '2026-12-31')['totals']['output_vat'], 3))->toBe(5.000);

    $ctrlAfter = app(FinancialStatementsService::class)->controlAccountSummary('2026-12-03');
    expect(collect($ctrlAfter['rows'])->firstWhere('key', 'RECEIVABLE')['difference'])->toBe(0.0);

    // Issue full remaining credit (60.000) to confirm invoice transitions to PAID, and payment cannot exceed new balance
    Livewire::actingAs($this->admin)
        ->test(CreditNoteManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', (string) $customer->customer_id)
        ->set('invoice_id', (string) $invoice->invoice_id)
        ->set('note_date', '2026-12-03')
        ->set('taxable_amount', '60.000')
        ->set('tax_rate_id', '')
        ->set('reason', 'Full settlement write-off')
        ->call('saveCreditNote')
        ->assertHasNoErrors();

    expect($invoice->fresh()->status)->toBe('PAID')
        ->and((float) $invoice->fresh()->balance_due)->toBe(0.000);
});

test('supplier debit note adjusts AP balances, VAT return, control reconciliation, and cancel reversal', function () {
    $supplier = Supplier::create([
        'supplier_code' => 'SUP-DN-01',
        'supplier_name' => 'Oman Supply House',
        'country' => 'Oman',
        'currency_code' => 'OMR',
        'payment_terms_days' => 30,
        'is_active' => true,
    ]);

    // PO -> GRN -> GRN-linked Supplier Bill for 200.000 OMR; pay 50.000 -> open 150.000
    $po = PurchaseOrder::create([
        'po_number' => 'PO-DN-01',
        'supplier_id' => $supplier->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-02',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->product->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 40,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 40,
        'quantity_received' => 0,
        'unit_cost' => 5.000,
    ]);
    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-DN-01')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-DN-01')->firstOrFail();
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openCreateModal')
        ->set('supplier_id', (string) $supplier->supplier_id)
        ->set('po_id', (string) $po->po_id)
        ->set('grn_id', (string) $grn->grn_id)
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('supplier_bill_ref', 'VND-DN-101')
        ->set('bill_date', '2026-12-02')
        ->set('due_date', '2027-01-01')
        ->set('currency_code', 'OMR')
        ->set('exchange_rate', '1.000000')
        ->set('foreign_amount', '200.000')
        ->call('save')
        ->assertHasNoErrors();

    $bill = SupplierBill::where('supplier_id', $supplier->supplier_id)->firstOrFail();
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->set('pay_payment_date', '2026-12-02')
        ->set('pay_method', 'CASH')
        ->set('pay_foreign_amount', '50.000')
        ->call('recordPayment')
        ->assertHasNoErrors();

    // Post Debit Note: 40.000 + 2.000 5% Input VAT = 42.000 -> open balance = 108.000
    Livewire::actingAs($this->admin)
        ->test(DebitNoteManagement::class)
        ->call('openCreateModal')
        ->set('supplier_id', (string) $supplier->supplier_id)
        ->set('bill_id', (string) $bill->bill_id)
        ->set('note_date', '2026-12-03')
        ->set('taxable_amount', '40.000')
        ->set('tax_rate_id', (string) $this->vatStandard->tax_rate_id)
        ->set('reason', 'Shortage claim allowance')
        ->call('saveDebitNote')
        ->assertHasNoErrors();

    $dn = SupplierDebitNote::with('journal')->firstOrFail();
    expect($dn->note_no)->toStartWith('DN-')
        ->and($dn->status)->toBe('POSTED')
        ->and((float) $dn->vat_amount)->toBe(2.000)
        ->and((float) $dn->total_amount)->toBe(42.000)
        ->and($dn->journal->source_type)->toBe('DEBIT_NOTE');

    $bill = $bill->fresh();
    expect((float) $bill->debited_amount)->toBe(42.000)
        ->and((float) $bill->balance_amount)->toBe(108.000)
        ->and($bill->status)->toBe('PARTIALLY_PAID');

    // ApLedgerService, VatReturnService, and ControlAccountSummary reconcile cleanly
    $ap = app(ApLedgerService::class);
    $stmt = $ap->statement($supplier->supplier_id);
    $ctrl = app(FinancialStatementsService::class)->controlAccountSummary('2026-12-03');
    $apRow = collect($ctrl['rows'])->firstWhere('key', 'PAYABLE');
    $vat = app(VatReturnService::class)->build('2026-12-01', '2026-12-31');

    expect($ap->supplierBalance($supplier->supplier_id))->toBe(108.000)
        ->and(round((float) $ap->outstandingBills($supplier->supplier_id)->first()['balance'], 3))->toBe(108.000)
        ->and(round((float) $stmt['closing_balance'], 3))->toBe(108.000)
        ->and(collect($stmt['rows'])->contains(fn ($r) => $r['type'] === 'DEBIT_NOTE' && abs((float) $r['debit'] - 42.000) < 0.001))->toBeTrue()
        ->and(round((float) $ap->ageing('2026-12-03', $supplier->supplier_id)['totals']['total'], 3))->toBe(108.000)
        ->and(round((float) $ap->ageingDetail('2026-12-03', $supplier->supplier_id)['totals']['total'], 3))->toBe(108.000)
        ->and(round((float) $ap->balanceSummary(null, '2026-12-03')['totals']['balance'], 3))->toBe(108.000)
        ->and(round((float) $vat['totals']['input_vat'], 3))->toBe(-2.000)
        ->and(abs((float) $vat['reconciliation']['input_diff']))->toBeLessThan(0.001)
        ->and(round((float) $apRow['gl_balance'], 3))->toBe(108.000)
        ->and(round((float) $apRow['subledger_total'], 3))->toBe(108.000)
        ->and(abs((float) $apRow['difference']))->toBeLessThan(0.001);

    // Print route renders 200
    $this->actingAs($this->admin)
        ->get(route('finance.debit-notes.print', $dn->note_id))
        ->assertOk()
        ->assertSee('VAT ID:')
        ->assertSee($dn->note_no)
        ->assertSee('Forty Two');

    // Cancel Debit Note restores bill & control reconciliation
    Livewire::actingAs($this->admin)
        ->test(DebitNoteManagement::class)
        ->call('openCancelModal', $dn->note_id)
        ->set('cancelReason', 'Supplier rejected claim')
        ->call('confirmCancel')
        ->assertHasNoErrors();

    expect($dn->fresh()->status)->toBe('CANCELLED')
        ->and($dn->journal->fresh()->status)->toBe('REVERSED')
        ->and((float) $bill->fresh()->debited_amount)->toBe(0.000)
        ->and((float) $bill->fresh()->balance_amount)->toBe(150.000)
        ->and($ap->supplierBalance($supplier->supplier_id))->toBe(150.000);
});

test('permissions enforce VIEW, CREATE, and APPROVE on CreditNoteManagement and DebitNoteManagement', function () {
    $noPerm = User::create([
        'username' => 'cndn_none',
        'full_name' => 'No Perm',
        'email' => 'cndn_none@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $this->actingAs($noPerm)->getJson(route('finance.credit-notes'))->assertForbidden();
    $this->actingAs($noPerm)->getJson(route('finance.debit-notes'))->assertForbidden();

    $viewer = makeCnDnUser($this->branch, 'cndn_view', ['VIEW']);
    $this->actingAs($viewer)->get(route('finance.credit-notes'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.debit-notes'))->assertOk();

    Livewire::actingAs($viewer)->test(CreditNoteManagement::class)->call('openCreateModal')->assertForbidden();
    Livewire::actingAs($viewer)->test(DebitNoteManagement::class)->call('openCreateModal')->assertForbidden();

    $creator = makeCnDnUser($this->branch, 'cndn_create', ['VIEW', 'CREATE']);
    $supplier = Supplier::create([
        'supplier_code' => 'SUP-CNDN-PERM',
        'supplier_name' => 'Perm Supplier',
        'currency_code' => 'OMR',
        'is_active' => true,
    ]);
    $bill = SupplierBill::create([
        'bill_no' => 'SB-PERM-01',
        'supplier_bill_ref' => 'REF-P-01',
        'supplier_id' => $supplier->supplier_id,
        'branch_id' => $this->branch->branch_id,
        'bill_date' => '2026-12-03',
        'due_date' => '2026-12-15',
        'currency_code' => 'OMR',
        'exchange_rate' => 1.0,
        'foreign_amount' => 100.000,
        'base_amount' => 100.000,
        'paid_amount' => 0.0,
        'paid_foreign_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $this->admin->user_id,
    ]);

    Livewire::actingAs($creator)
        ->test(DebitNoteManagement::class)
        ->call('openCreateModal')
        ->set('supplier_id', (string) $supplier->supplier_id)
        ->set('bill_id', (string) $bill->bill_id)
        ->set('note_date', '2026-12-03')
        ->set('taxable_amount', '20.000')
        ->set('reason', 'Perm create')
        ->call('saveDebitNote')
        ->assertHasNoErrors();

    $dn = SupplierDebitNote::firstOrFail();
    Livewire::actingAs($creator)
        ->test(DebitNoteManagement::class)
        ->call('openCancelModal', $dn->note_id)
        ->assertForbidden();
});
