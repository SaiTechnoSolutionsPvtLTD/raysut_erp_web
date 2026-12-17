<?php

declare(strict_types=1);

use App\Http\Controllers\Finance\ApLedgerPrintController;
use App\Livewire\Finance\SupplierLedger;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\ApLedgerService;
use App\Services\FinancePostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-08 10:00:00');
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
            'branch_code' => 'BR-APX-B',
            'branch_name' => 'AP Export Branch B',
            'branch_type' => 'MIXED',
            'is_active' => true,
        ]);

    $this->supplierUsd = Supplier::firstOrCreate(['supplier_code' => 'SUP-APX-USD'], [
        'supplier_name' => 'Export Test Spirits Ltd',
        'country' => 'United Kingdom',
        'currency_code' => 'USD',
        'payment_terms_days' => 30,
        'is_active' => true,
    ]);

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
        ['rate_to_base' => 0.385000, 'source' => 'TEST', 'is_active' => true]
    );

    $financeView = Permission::where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->firstOrFail();

    $viewerRole = Role::firstOrCreate(['role_name' => 'AP Export Viewer']);
    if ($financeView) {
        $viewerRole->permissions()->syncWithoutDetaching([$financeView->permission_id]);
    }

    $this->scopedUser = User::create([
        'username' => 'ap_export_scoped',
        'full_name' => 'AP Export Scoped User',
        'email' => 'ap_export_scoped@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branchA->branch_id,
        'is_active' => true,
    ]);
    $this->scopedUser->roles()->attach($viewerRole->role_id);
    $this->scopedUser->branches()->attach($this->branchA->branch_id);
    $this->scopedUser->load('roles.permissions', 'branches');
});

function createPostedSupplierBillForExport(
    Supplier $supplier,
    Branch $branch,
    User $user,
    string $billNo = 'SB-APX-0001'
): SupplierBill {
    $bill = SupplierBill::create([
        'bill_no' => $billNo,
        'supplier_bill_ref' => 'EXT-APX-01',
        'supplier_id' => $supplier->supplier_id,
        'po_id' => null,
        'grn_id' => null,
        'branch_id' => $branch->branch_id,
        'bill_date' => '2026-11-20',
        'due_date' => '2026-12-20',
        'currency_code' => 'USD',
        'exchange_rate' => 0.385000,
        'foreign_amount' => 100.000,
        'base_amount' => 38.500,
        'paid_amount' => 0.0,
        'paid_foreign_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $user->user_id,
    ]);

    app(FinancePostingService::class)->postSupplierBill($bill);

    return $bill->fresh();
}

test('supplier ledger screen renders pdf and excel export actions for summary, bills, and statement and removes print and export csv', function () {
    createPostedSupplierBillForExport($this->supplierUsd, $this->branchA, $this->admin);

    expect(Route::has('finance.supplier-ledger.csv'))->toBeFalse()
        ->and(Route::has('finance.supplier-ledger.print'))->toBeFalse()
        ->and(method_exists(ApLedgerPrintController::class, 'supplierLedgerCsv'))->toBeFalse()
        ->and(method_exists(ApLedgerPrintController::class, 'supplierLedger'))->toBeFalse();

    $esc = fn (string $url): string => str_replace('&', '&amp;', $url);

    Livewire::actingAs($this->admin)
        ->test(SupplierLedger::class)
        ->set('tab', 'summary')
        ->assertSee('View PDF')
        ->assertSee('Download PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Print')
        ->assertDontSee('Export CSV')
        ->assertSee($esc(route('finance.supplier-ledger.pdf', ['type' => 'balance-summary'])), false)
        ->assertSee($esc(route('finance.supplier-ledger.pdf', ['type' => 'balance-summary', 'download' => 1])), false)
        ->assertSee($esc(route('finance.supplier-ledger.excel', ['type' => 'balance-summary'])), false);

    Livewire::actingAs($this->admin)
        ->test(SupplierLedger::class)
        ->set('tab', 'ledger')
        ->set('supplier_id', $this->supplierUsd->supplier_id)
        ->assertSee('View PDF')
        ->assertSee('Download PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Print')
        ->assertDontSee('Export CSV')
        ->assertSee($esc(route('finance.supplier-ledger.pdf', ['supplier_id' => $this->supplierUsd->supplier_id, 'type' => 'bills'])), false)
        ->assertSee($esc(route('finance.supplier-ledger.pdf', ['supplier_id' => $this->supplierUsd->supplier_id, 'type' => 'bills', 'download' => 1])), false)
        ->assertSee($esc(route('finance.supplier-ledger.excel', ['supplier_id' => $this->supplierUsd->supplier_id, 'type' => 'bills'])), false)
        ->assertSee($esc(route('finance.supplier-ledger.pdf', ['supplier_id' => $this->supplierUsd->supplier_id, 'type' => 'statement'])), false)
        ->assertSee($esc(route('finance.supplier-ledger.pdf', ['supplier_id' => $this->supplierUsd->supplier_id, 'type' => 'statement', 'download' => 1])), false)
        ->assertSee($esc(route('finance.supplier-ledger.excel', ['supplier_id' => $this->supplierUsd->supplier_id, 'type' => 'statement'])), false);
});

test('supplier ledger pdf and excel exports return valid files for balance-summary, bills, and statement', function () {
    createPostedSupplierBillForExport($this->supplierUsd, $this->branchA, $this->admin);

    // 1. Balance Summary PDF (inline + download)
    $summaryPdf = $this->actingAs($this->admin)
        ->get(route('finance.supplier-ledger.pdf', ['type' => 'balance-summary']));
    $summaryPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($summaryPdf->getContent())->toStartWith('%PDF-');

    $summaryDownload = $this->actingAs($this->admin)
        ->get(route('finance.supplier-ledger.pdf', ['type' => 'balance-summary', 'download' => 1]));
    $summaryDownload->assertOk()->assertHeader('content-type', 'application/pdf');
    expect((string) $summaryDownload->headers->get('content-disposition'))->toContain('attachment;');

    // 2. Outstanding Bills & Statement PDFs
    $billsPdf = $this->actingAs($this->admin)
        ->get(route('finance.supplier-ledger.pdf', [
            'type' => 'bills',
            'supplier_id' => $this->supplierUsd->supplier_id,
        ]));
    $billsPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($billsPdf->getContent())->toStartWith('%PDF-');

    $statementPdf = $this->actingAs($this->admin)
        ->get(route('finance.supplier-ledger.pdf', [
            'type' => 'statement',
            'supplier_id' => $this->supplierUsd->supplier_id,
        ]));
    $statementPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($statementPdf->getContent())->toStartWith('%PDF-');

    // 3. Balance Summary Excel
    $summaryExcel = $this->actingAs($this->admin)
        ->get(route('finance.supplier-ledger.excel', ['type' => 'balance-summary']));
    $summaryExcel->assertOk()->assertHeader(
        'content-type',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    );

    $tmpSummary = tempnam(sys_get_temp_dir(), 'ap_sum_');
    file_put_contents($tmpSummary, $summaryExcel->getFile() ? file_get_contents($summaryExcel->getFile()->getPathname()) : $summaryExcel->getContent());
    $summaryWorkbook = IOFactory::load($tmpSummary);
    @unlink($tmpSummary);

    $summarySheet = $summaryWorkbook->getSheet(0);
    $expectedSummary = app(ApLedgerService::class)->balanceSummary();
    $summaryTotalRow = 6 + count($expectedSummary['rows']);

    expect($summarySheet->getTitle())->toBe('Supplier Balance Summary')
        ->and($summarySheet->getFreezePane())->toBe('A6')
        ->and($summarySheet->getCell('H6')->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.000')
        ->and($summarySheet->getCell("A{$summaryTotalRow}")->getValue())->toBe('Totals')
        ->and(round((float) $summarySheet->getCell("H{$summaryTotalRow}")->getValue(), 3))->toBe(round((float) $expectedSummary['totals']['balance'], 3));

    // 4. Outstanding Bills Excel
    $billsExcel = $this->actingAs($this->admin)
        ->get(route('finance.supplier-ledger.excel', [
            'type' => 'bills',
            'supplier_id' => $this->supplierUsd->supplier_id,
        ]));
    $billsExcel->assertOk()->assertHeader(
        'content-type',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    );

    $tmpBills = tempnam(sys_get_temp_dir(), 'ap_bills_');
    file_put_contents($tmpBills, $billsExcel->getFile() ? file_get_contents($billsExcel->getFile()->getPathname()) : $billsExcel->getContent());
    $billsWorkbook = IOFactory::load($tmpBills);
    @unlink($tmpBills);

    $billsSheet = $billsWorkbook->getSheet(0);
    $billsCollection = app(ApLedgerService::class)->outstandingBills($this->supplierUsd->supplier_id);
    $billsTotalRow = 6 + $billsCollection->count();

    expect($billsSheet->getTitle())->toBe('Outstanding Bills')
        ->and($billsSheet->getFreezePane())->toBe('A6')
        ->and($billsSheet->getCell('K6')->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.000')
        ->and($billsSheet->getCell("A{$billsTotalRow}")->getValue())->toBe('Totals')
        ->and(round((float) $billsSheet->getCell("K{$billsTotalRow}")->getValue(), 3))->toBe(38.500);

    // 5. Statement Excel
    $statementExcel = $this->actingAs($this->admin)
        ->get(route('finance.supplier-ledger.excel', [
            'type' => 'statement',
            'supplier_id' => $this->supplierUsd->supplier_id,
        ]));
    $statementExcel->assertOk()->assertHeader(
        'content-type',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    );

    $tmpStmt = tempnam(sys_get_temp_dir(), 'ap_stmt_');
    file_put_contents($tmpStmt, $statementExcel->getFile() ? file_get_contents($statementExcel->getFile()->getPathname()) : $statementExcel->getContent());
    $stmtWorkbook = IOFactory::load($tmpStmt);
    @unlink($tmpStmt);

    $stmtSheet = $stmtWorkbook->getSheet(0);
    $expectedStatement = app(ApLedgerService::class)->statement($this->supplierUsd->supplier_id);
    $stmtTotalRow = 6 + count($expectedStatement['rows']);

    expect($stmtSheet->getTitle())->toBe('Supplier Statement')
        ->and($stmtSheet->getFreezePane())->toBe('A6')
        ->and($stmtSheet->getCell('I6')->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.000')
        ->and($stmtSheet->getCell("A{$stmtTotalRow}")->getValue())->toBe('Statement Totals')
        ->and(round((float) $stmtSheet->getCell("I{$stmtTotalRow}")->getValue(), 3))->toBe(round((float) $expectedStatement['closing_balance'], 3));
});

test('supplier ledger pdf and excel exports enforce permissions and branch access scope', function () {
    $unauthorized = User::create([
        'username' => 'ap_export_unauth',
        'full_name' => 'AP Export Unauthorized',
        'email' => 'ap_export_unauth@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branchA->branch_id,
        'is_active' => true,
    ]);

    $this->actingAs($unauthorized)
        ->getJson(route('finance.supplier-ledger.pdf', ['type' => 'balance-summary']))
        ->assertForbidden();

    $this->actingAs($unauthorized)
        ->getJson(route('finance.supplier-ledger.excel', ['type' => 'balance-summary']))
        ->assertForbidden();

    $this->actingAs($this->scopedUser)
        ->get(route('finance.supplier-ledger.pdf', [
            'type' => 'balance-summary',
            'branch_filter' => $this->branchB->branch_id,
        ]))
        ->assertForbidden();

    $this->actingAs($this->scopedUser)
        ->get(route('finance.supplier-ledger.excel', [
            'type' => 'statement',
            'supplier_id' => $this->supplierUsd->supplier_id,
            'branch_id' => $this->branchB->branch_id,
        ]))
        ->assertForbidden();
});
