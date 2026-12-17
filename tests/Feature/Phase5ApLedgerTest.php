<?php

declare(strict_types=1);

use App\Exports\Finance\ApAgeingExport;
use App\Livewire\Finance\ApAgeingReport;
use App\Livewire\Finance\SupplierBillManagement;
use App\Livewire\Finance\SupplierLedger;
use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\ExchangeRate;
use App\Models\GoodsReceiptNote;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ApLedgerService;
use App\Services\FinancePostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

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

    $this->branchA = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->branchB = Branch::where('branch_code', '!=', $this->branchA->branch_code)->first()
        ?? Branch::create([
            'company_id' => $this->branchA->company_id,
            'branch_code' => 'BR-APL-B',
            'branch_name' => 'Salalah AP Test Branch',
            'branch_type' => 'MIXED',
            'is_active' => true,
        ]);

    $this->warehouseA = Warehouse::where('branch_id', $this->branchA->branch_id)
        ->where('is_active', true)
        ->orderBy('warehouse_id')
        ->first()
        ?? Warehouse::create([
            'company_id' => $this->branchA->company_id,
            'branch_id' => $this->branchA->branch_id,
            'warehouse_code' => 'WH-APL-A',
            'warehouse_name' => 'AP Test Receiving WH',
            'warehouse_type' => 'DUTY_FREE_BONDED',
            'is_active' => true,
        ]);

    $this->supplierUsd = Supplier::firstOrCreate(['supplier_code' => 'SUP-APL-USD'], [
        'supplier_name' => 'Caledonia Spirits Ltd',
        'country' => 'United Kingdom',
        'currency_code' => 'USD',
        'payment_terms_days' => 30,
        'is_active' => true,
    ]);

    $this->supplierOmr = Supplier::firstOrCreate(['supplier_code' => 'SUP-APL-OMR'], [
        'supplier_name' => 'Oman Packaging Co',
        'country' => 'Oman',
        'currency_code' => 'OMR',
        'payment_terms_days' => 15,
        'is_active' => true,
    ]);

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
        ['rate_to_base' => 0.385000, 'source' => 'TEST', 'is_active' => true]
    );

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

function createBillForApLedger(
    Supplier $supplier,
    Branch $branch,
    User $user,
    array $overrides = []
): SupplierBill {
    static $seq = 1;
    $currency = $overrides['currency_code'] ?? $supplier->currency_code ?? 'OMR';
    $rate = (float) ($overrides['exchange_rate'] ?? ($currency === 'OMR' ? 1.0 : 0.385000));
    $foreign = (float) ($overrides['foreign_amount'] ?? 100.000);
    $base = (float) ($overrides['base_amount'] ?? round($foreign * $rate, 3));

    $bill = SupplierBill::create(array_merge([
        'bill_no' => 'SB-APL-' . str_pad((string) $seq++, 4, '0', STR_PAD_LEFT),
        'supplier_bill_ref' => 'EXT-' . $seq,
        'supplier_id' => $supplier->supplier_id,
        'po_id' => null,
        'grn_id' => null,
        'branch_id' => $branch->branch_id,
        'bill_date' => '2026-10-01',
        'due_date' => '2026-12-10',
        'currency_code' => $currency,
        'exchange_rate' => $rate,
        'foreign_amount' => $foreign,
        'base_amount' => $base,
        'paid_amount' => 0.0,
        'paid_foreign_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $user->user_id,
    ], $overrides));

    if (! in_array($bill->status, ['DRAFT', 'VOID'], true)) {
        app(FinancePostingService::class)->postSupplierBill($bill);
    }

    return $bill->fresh();
}

test('permissions enforce VIEW access on supplier ledger and AP ageing routes and screens', function () {
    $unauthorized = User::create([
        'username' => 'ap_no_perm',
        'full_name' => 'Unauthorized User',
        'email' => 'ap_unauth@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branchA->branch_id,
        'is_active' => true,
    ]);

    $this->actingAs($unauthorized)
        ->getJson(route('finance.supplier-ledger'))
        ->assertForbidden();

    $this->actingAs($unauthorized)
        ->getJson(route('finance.ap-ageing'))
        ->assertForbidden();

    $this->actingAs($unauthorized)
        ->getJson(route('finance.ap-ageing.pdf'))
        ->assertForbidden();

    $this->actingAs($unauthorized)
        ->getJson(route('finance.ap-ageing.excel'))
        ->assertForbidden();

    Livewire::actingAs($unauthorized)
        ->test(SupplierLedger::class)
        ->assertForbidden();

    Livewire::actingAs($unauthorized)
        ->test(ApAgeingReport::class)
        ->assertForbidden();

    $viewOnlyRole = Role::create(['role_name' => 'AP Ledger Viewer']);
    $viewPerm = Permission::where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->firstOrFail();
    $viewOnlyRole->permissions()->sync([$viewPerm->permission_id]);

    $viewer = User::create([
        'username' => 'ap_viewer_ok',
        'full_name' => 'AP Viewer',
        'email' => 'ap_viewer_ok@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branchA->branch_id,
        'is_active' => true,
    ]);
    $viewer->roles()->attach($viewOnlyRole->role_id);
    $viewer->load('roles.permissions');

    $this->actingAs($viewer)
        ->get(route('finance.supplier-ledger'))
        ->assertOk()
        ->assertSee('Supplier ledger (AP)');

    $this->actingAs($viewer)
        ->get(route('finance.ap-ageing'))
        ->assertOk()
        ->assertSee('AP ageing report');
});

test('ageing calculates Current, 1-30, 31-60, and 60+ buckets, nets partial payments, excludes VOID/DRAFT, filters supplier, and exports PDF and Excel', function () {
    // As of 2026-12-02:
    createBillForApLedger($this->supplierOmr, $this->branchA, $this->admin, [
        'bill_no' => 'SB-AGE-CUR',
        'bill_date' => '2026-11-25',
        'due_date' => '2026-12-10', // Current
        'foreign_amount' => 100.000,
    ]);

    $partBill = createBillForApLedger($this->supplierOmr, $this->branchA, $this->admin, [
        'bill_no' => 'SB-AGE-1_30',
        'bill_date' => '2026-11-01',
        'due_date' => '2026-11-17', // 15 days overdue
        'foreign_amount' => 200.000,
    ]);
    // Net partial payment of 50.000 OMR => remaining 150.000 in 1-30
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $partBill->bill_id)
        ->set('pay_payment_date', '2026-11-20')
        ->set('pay_method', 'CASH')
        ->set('pay_foreign_amount', '50.000')
        ->call('recordPayment')
        ->assertHasNoErrors();

    createBillForApLedger($this->supplierOmr, $this->branchA, $this->admin, [
        'bill_no' => 'SB-AGE-31_60',
        'bill_date' => '2026-10-01',
        'due_date' => '2026-10-18', // 45 days overdue
        'foreign_amount' => 300.000,
    ]);

    createBillForApLedger($this->supplierOmr, $this->branchA, $this->admin, [
        'bill_no' => 'SB-AGE-60P',
        'bill_date' => '2026-08-25',
        'due_date' => '2026-09-10', // 83 days overdue
        'foreign_amount' => 400.000,
    ]);

    // Void and draft bills must be excluded
    createBillForApLedger($this->supplierOmr, $this->branchA, $this->admin, [
        'bill_no' => 'SB-AGE-VOID',
        'due_date' => '2026-09-01',
        'foreign_amount' => 999.000,
        'status' => 'VOID',
    ]);
    createBillForApLedger($this->supplierOmr, $this->branchA, $this->admin, [
        'bill_no' => 'SB-AGE-DRAFT',
        'due_date' => '2026-09-01',
        'foreign_amount' => 888.000,
        'status' => 'DRAFT',
    ]);

    // Second supplier bill for supplier filter verification
    createBillForApLedger($this->supplierUsd, $this->branchA, $this->admin, [
        'bill_no' => 'SB-AGE-USD',
        'bill_date' => '2026-11-20',
        'due_date' => '2026-12-20', // Current
        'currency_code' => 'USD',
        'exchange_rate' => 0.385000,
        'foreign_amount' => 500.000,
        'base_amount' => 192.500,
    ]);

    $apLedger = app(ApLedgerService::class);
    $report = $apLedger->ageing('2026-12-02');

    $omrRow = collect($report['rows'])->firstWhere('supplier_id', $this->supplierOmr->supplier_id);
    $usdRow = collect($report['rows'])->firstWhere('supplier_id', $this->supplierUsd->supplier_id);

    expect($omrRow)->not->toBeNull()
        ->and((float) $omrRow['current'])->toBe(100.000)
        ->and((float) $omrRow['days_1_30'])->toBe(150.000)
        ->and((float) $omrRow['days_31_60'])->toBe(300.000)
        ->and((float) $omrRow['days_60_plus'])->toBe(400.000)
        ->and((float) $omrRow['total'])->toBe(950.000)
        ->and($usdRow)->not->toBeNull()
        ->and((float) $usdRow['current'])->toBe(192.500)
        ->and((float) $report['totals']['current'])->toBe(292.500)
        ->and((float) $report['totals']['days_1_30'])->toBe(150.000)
        ->and((float) $report['totals']['days_31_60'])->toBe(300.000)
        ->and((float) $report['totals']['days_60_plus'])->toBe(400.000)
        ->and((float) $report['totals']['total'])->toBe(1142.500);

    // Supplier filter & Export PDF / Export Excel buttons in Livewire ApAgeingReport
    Livewire::actingAs($this->admin)
        ->test(ApAgeingReport::class)
        ->set('as_of_date', '2026-12-02')
        ->call('selectSupplier', $this->supplierOmr->supplier_id)
        ->assertSee('Oman Packaging Co')
        ->assertSee('Totals (1 suppliers)')
        ->assertDontSee('192.500')
        ->assertSee('950.000')
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV');

    // PDF export streams valid %PDF- file
    $pdfRes = $this->actingAs($this->admin)
        ->get(route('finance.ap-ageing.pdf', ['as_of_date' => '2026-12-02']));
    $pdfRes->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect($pdfRes->getContent())->toStartWith('%PDF-');

    // Excel export streams valid PhpSpreadsheet workbook matching totals
    $excelRes = $this->actingAs($this->admin)
        ->get(route('finance.ap-ageing.excel', ['as_of_date' => '2026-12-02']));
    $excelRes->assertOk()
        ->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

    $tmpFile = tempnam(sys_get_temp_dir(), 'ap_ageing_');
    file_put_contents($tmpFile, $excelRes->getFile() ? file_get_contents($excelRes->getFile()->getPathname()) : $excelRes->getContent());
    $spreadsheet = IOFactory::load($tmpFile);
    @unlink($tmpFile);

    expect($spreadsheet->getSheetCount())->toBe(1);
    $sheet = $spreadsheet->getSheet(0);
    $totalsRowIndex = 6 + count($report['rows']);

    expect($sheet->getTitle())->toBe('AP Ageing')
        ->and($sheet->getFreezePane())->toBe('A6')
        ->and($sheet->getCell('D6')->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.000')
        ->and($sheet->getCell("A{$totalsRowIndex}")->getValue())->toBe('Totals')
        ->and((int) $sheet->getCell("C{$totalsRowIndex}")->getValue())->toBe((int) $report['totals']['bill_count'])
        ->and(round((float) $sheet->getCell("D{$totalsRowIndex}")->getValue(), 3))->toBe(292.500)
        ->and(round((float) $sheet->getCell("E{$totalsRowIndex}")->getValue(), 3))->toBe(150.000)
        ->and(round((float) $sheet->getCell("F{$totalsRowIndex}")->getValue(), 3))->toBe(300.000)
        ->and(round((float) $sheet->getCell("G{$totalsRowIndex}")->getValue(), 3))->toBe(400.000)
        ->and(round((float) $sheet->getCell("H{$totalsRowIndex}")->getValue(), 3))->toBe(1142.500);

    // Filtered Excel export for single supplier
    Excel::fake();
    $this->actingAs($this->admin)
        ->get(route('finance.ap-ageing.excel', [
            'as_of_date' => '2026-12-02',
            'supplier_id' => $this->supplierUsd->supplier_id,
        ]))
        ->assertOk();

    Excel::assertDownloaded('ap_ageing_report_20261202.xlsx', function (ApAgeingExport $export) {
        $rows = $export->array();
        $dataRow = $rows[5];
        $totalRow = $rows[6];

        return count($rows) === 7
            && $dataRow[0] === 'SUP-APL-USD'
            && (float) $dataRow[3] === 192.500
            && (float) $totalRow[7] === 192.500;
    });
});

test('supplier ledger renders foreign and OMR columns, running balance, and enforces branch scoping', function () {
    $usdBillA = createBillForApLedger($this->supplierUsd, $this->branchA, $this->admin, [
        'bill_no' => 'SB-SL-A1',
        'supplier_bill_ref' => 'CAL-001',
        'bill_date' => '2026-11-15',
        'due_date' => '2026-12-15',
        'currency_code' => 'USD',
        'exchange_rate' => 0.385000,
        'foreign_amount' => 1000.000,
        'base_amount' => 385.000,
    ]);

    createBillForApLedger($this->supplierUsd, $this->branchB, $this->admin, [
        'bill_no' => 'SB-SL-B1',
        'supplier_bill_ref' => 'CAL-B-999',
        'bill_date' => '2026-11-18',
        'due_date' => '2026-12-18',
        'currency_code' => 'USD',
        'exchange_rate' => 0.385000,
        'foreign_amount' => 200.000,
        'base_amount' => 77.000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $usdBillA->bill_id)
        ->set('pay_payment_date', '2026-11-28')
        ->set('pay_method', 'BANK_TRANSFER')
        ->set('pay_foreign_amount', '400.000')
        ->set('pay_exchange_rate', '0.380000')
        ->call('recordPayment')
        ->assertHasNoErrors();

    $pmt = SupplierPayment::where('bill_id', $usdBillA->bill_id)->firstOrFail();

    // HQ user sees all branches (total balance: 385 + 77 - 154 = 308.000 OMR)
    Livewire::actingAs($this->admin)
        ->test(SupplierLedger::class)
        ->call('selectSupplier', $this->supplierUsd->supplier_id)
        ->assertSee('SB-SL-A1')
        ->assertSee('SB-SL-B1')
        ->assertSee($pmt->payment_no)
        ->assertSee('USD 1,000.000')
        ->assertSee('USD 400.000')
        ->assertSee('385.000')
        ->assertSee('154.000')
        ->assertSee('308.000');

    // Branch A-restricted viewer sees only Branch A (385 - 154 = 231.000 OMR)
    $viewOnlyRole = Role::create(['role_name' => 'Branch AP Viewer']);
    $viewPerm = Permission::where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->firstOrFail();
    $viewOnlyRole->permissions()->sync([$viewPerm->permission_id]);

    $branchUser = User::create([
        'username' => 'ap_branch_a_viewer',
        'full_name' => 'Branch A AP Viewer',
        'email' => 'ap_branch_a@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branchA->branch_id,
        'is_active' => true,
    ]);
    $branchUser->roles()->attach($viewOnlyRole->role_id);
    $branchUser->branches()->attach($this->branchA->branch_id);
    $branchUser->load('roles.permissions', 'branches');

    Livewire::actingAs($branchUser)
        ->test(SupplierLedger::class)
        ->call('selectSupplier', $this->supplierUsd->supplier_id)
        ->assertSee('SB-SL-A1')
        ->assertDontSee('SB-SL-B1')
        ->assertSee('231.000');

    $this->actingAs($branchUser)
        ->getJson(route('finance.ap-ageing.pdf', ['branch_id' => $this->branchB->branch_id]))
        ->assertForbidden();

    $this->actingAs($branchUser)
        ->getJson(route('finance.ap-ageing.excel', ['branch_id' => $this->branchB->branch_id]))
        ->assertForbidden();
});

test('supplier ledger OMR balance equals PURCHASE PAYABLE GL balance for supplier-sourced journals', function () {
    $uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $category = ProductCategory::firstOrCreate(['category_code' => 'CAT-APL-GL'], ['category_name' => 'GL Test Goods', 'is_active' => true]);
    $product = Product::create([
        'sku_code' => 'SKU-APL-GL-01',
        'product_name' => 'GL Malt 12YO',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    // 1. Approved USD PO + GRN: 50 * $20 = $1,000 USD @ 0.385 = 385.000 OMR (posts GOODS_RECEIPT)
    $po = PurchaseOrder::create([
        'po_number' => 'PO-APL-GL-01',
        'supplier_id' => $this->supplierUsd->supplier_id,
        'warehouse_id' => $this->warehouseA->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'USD',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $product->product_id,
        'entered_uom_id' => $uom->uom_id,
        'entered_quantity' => 50,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 50,
        'quantity_received' => 0,
        'unit_cost' => 20.000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-APL-GL-01')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouseA->warehouse_id)
        ->set('received_date', '2026-12-01')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-APL-GL-01')->firstOrFail();

    // 2. Auto-created GRN-linked Supplier Bill for $1,000 adjusted to higher invoice rate 0.390 => 390.000 OMR (variance +5.000 posted to 2110)
    $grnBill = SupplierBill::where('grn_id', $grn->grn_id)
        ->where('status', '!=', 'VOID')
        ->firstOrFail();
    $grnBill->update([
        'exchange_rate' => 0.390000,
        'base_amount' => 390.000,
    ]);
    $grnBill = $grnBill->fresh();
    app(FinancePostingService::class)->postSupplierBill($grnBill);

    // 3. Standalone USD Supplier Bill ($500 @ 0.385 = 192.500 OMR)
    createBillForApLedger($this->supplierUsd, $this->branchA, $this->admin, [
        'bill_no' => 'SB-APL-STD-02',
        'bill_date' => '2026-12-02',
        'due_date' => '2026-12-31',
        'currency_code' => 'USD',
        'exchange_rate' => 0.385000,
        'foreign_amount' => 500.000,
        'base_amount' => 192.500,
    ]);

    // 4. Partial USD Payment of $400 on GRN bill at 0.380 (settled_base_amount = 400 * 0.390 = 156.000 OMR)
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $grnBill->bill_id)
        ->set('pay_payment_date', '2026-12-02')
        ->set('pay_method', 'BANK_TRANSFER')
        ->set('pay_foreign_amount', '400.000')
        ->set('pay_exchange_rate', '0.380000')
        ->call('recordPayment')
        ->assertHasNoErrors();

    // 5. Voided second payment (reversal keeps GL and subledger in sync)
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $grnBill->bill_id)
        ->set('pay_payment_date', '2026-12-02')
        ->set('pay_method', 'CASH')
        ->set('pay_foreign_amount', '100.000')
        ->set('pay_exchange_rate', '0.390000')
        ->call('recordPayment')
        ->assertHasNoErrors();

    $voidTarget = SupplierPayment::where('bill_id', $grnBill->bill_id)
        ->where('method', 'CASH')
        ->firstOrFail();

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openVoidPaymentModal', $voidTarget->payment_id)
        ->set('void_payment_reason', 'Entered by mistake')
        ->call('confirmVoidPayment')
        ->assertHasNoErrors();

    // Subledger balance: 390.000 + 192.500 - 156.000 = 426.500 OMR
    $apLedger = app(ApLedgerService::class);
    $subledgerBalance = $apLedger->supplierBalance($this->supplierUsd->supplier_id);
    $statement = $apLedger->statement($this->supplierUsd->supplier_id);

    // GL balance on PURCHASE PAYABLE (2110) across supplier-sourced journals (SUPPLIER_BILL, SUPPLIER_PAYMENT, billed GOODS_RECEIPT + REVERSALs)
    $billIds = SupplierBill::where('supplier_id', $this->supplierUsd->supplier_id)->pluck('bill_id')->all();
    $pmtIds = SupplierPayment::where('supplier_id', $this->supplierUsd->supplier_id)->pluck('payment_id')->all();
    $billedGrnIds = SupplierBill::where('supplier_id', $this->supplierUsd->supplier_id)
        ->whereNotNull('grn_id')
        ->pluck('grn_id')
        ->all();

    $primaryJournalIds = JournalEntry::where(function ($q) use ($billIds, $pmtIds, $billedGrnIds) {
        $q->where(fn ($sub) => $sub->where('source_type', 'SUPPLIER_BILL')->whereIn('source_id', $billIds))
          ->orWhere(fn ($sub) => $sub->where('source_type', 'SUPPLIER_PAYMENT')->whereIn('source_id', $pmtIds))
          ->orWhere(fn ($sub) => $sub->where('source_type', 'GOODS_RECEIPT')->whereIn('source_id', $billedGrnIds));
    })->pluck('journal_id')->all();

    $allSupplierJournalIds = JournalEntry::whereIn('status', ['POSTED', 'REVERSED'])
        ->where(function ($q) use ($primaryJournalIds) {
            $q->whereIn('journal_id', $primaryJournalIds)
              ->orWhereIn('reversed_of_journal_id', $primaryJournalIds);
        })
        ->pluck('journal_id')
        ->all();

    $glPayable = DB::table('journal_lines')
        ->whereIn('journal_id', $allSupplierJournalIds)
        ->where('account_id', $this->accounts['2110'])
        ->selectRaw('COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) as balance')
        ->value('balance');

    expect($subledgerBalance)->toBe(426.500)
        ->and($statement['closing_balance'])->toBe(426.500)
        ->and(round((float) $glPayable, 3))->toBe($subledgerBalance);
});

test('AP Ageing Detail tab replaces Export CSV with PDF and Excel exports matching detail bills', function () {
    $b1 = createBillForApLedger($this->supplierOmr, $this->branchA, $this->admin, [
        'bill_date' => '2026-11-01',
        'due_date' => '2026-11-20',
        'foreign_amount' => 120.000,
        'base_amount' => 120.000,
    ]);
    $b2 = createBillForApLedger($this->supplierUsd, $this->branchA, $this->admin, [
        'bill_date' => '2026-12-01',
        'due_date' => '2026-12-31',
        'foreign_amount' => 500.000,
        'exchange_rate' => 0.385000,
        'base_amount' => 192.500,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ApAgeingReport::class)
        ->call('setTab', 'detail')
        ->set('as_of_date', '2026-12-02')
        ->assertSee($b1->bill_no)
        ->assertSee($b2->bill_no)
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV');

    $pdfRes = $this->actingAs($this->admin)
        ->get(route('finance.ap-ageing.pdf', ['tab' => 'detail', 'as_of_date' => '2026-12-02']));
    $pdfRes->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($pdfRes->getContent())->toStartWith('%PDF-');

    $excelRes = $this->actingAs($this->admin)
        ->get(route('finance.ap-ageing.excel', ['tab' => 'detail', 'as_of_date' => '2026-12-02']));
    $excelRes->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tmp = tempnam(sys_get_temp_dir(), 'ap_ageing_det_');
    file_put_contents($tmp, $excelRes->getFile() ? file_get_contents($excelRes->getFile()->getPathname()) : $excelRes->getContent());
    $wb = IOFactory::load($tmp);
    @unlink($tmp);

    $sheet = $wb->getSheet(0);
    expect($sheet->getTitle())->toBe('AP Ageing Detail')
        ->and($sheet->getCell('A6')->getValue())->toBe($b1->bill_no)
        ->and($sheet->getCell('A7')->getValue())->toBe($b2->bill_no)
        ->and($sheet->getCell('A8')->getValue())->toBe('Totals')
        ->and(round((float) $sheet->getCell('L8')->getValue(), 3))->toBe(312.500);
});

test('SupplierLedger defaults to DESC order and toggles ASC/DESC while preserving running balance', function () {
    $bOld = createBillForApLedger($this->supplierOmr, $this->branchA, $this->admin, [
        'bill_date' => '2026-12-01',
        'due_date' => '2026-12-31',
        'foreign_amount' => 100.000,
        'base_amount' => 100.000,
    ]);
    $bNew = createBillForApLedger($this->supplierOmr, $this->branchA, $this->admin, [
        'bill_date' => '2026-12-02',
        'due_date' => '2027-01-01',
        'foreign_amount' => 50.000,
        'base_amount' => 50.000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(SupplierLedger::class)
        ->call('selectSupplier', $this->supplierOmr->supplier_id)
        ->assertSet('sortDirection', 'desc')
        ->assertViewHas('statement', function ($stmt) use ($bOld, $bNew) {
            $rows = $stmt['rows']->values();
            return $rows->count() === 2
                && $rows[0]['reference'] === $bNew->bill_no
                && round((float) $rows[0]['running_balance'], 3) === 150.000
                && $rows[1]['reference'] === $bOld->bill_no
                && round((float) $rows[1]['running_balance'], 3) === 100.000;
        })
        ->call('setSortDirection', 'asc')
        ->assertSet('sortDirection', 'asc')
        ->assertViewHas('statement', function ($stmt) use ($bOld, $bNew) {
            $rows = $stmt['rows']->values();
            return $rows->count() === 2
                && $rows[0]['reference'] === $bOld->bill_no
                && $rows[1]['reference'] === $bNew->bill_no;
        });
});
