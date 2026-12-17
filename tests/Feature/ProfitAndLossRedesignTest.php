<?php

declare(strict_types=1);

use App\Livewire\Finance\ChartOfAccountsManagement;
use App\Livewire\Finance\ControlAccountSummaryReport;
use App\Livewire\Finance\ProfitAndLossReport;
use App\Models\AccountGroup;
use App\Models\AccountType;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\ArLedgerService;
use App\Services\CreditService;
use App\Services\FinancialStatementsService;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-03 10:00:00');
    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');

    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

test('cost_nature in Chart of Accounts overrides parent/group without hard-coded codes and reconciles P&L T-format', function () {
    $expenseType = AccountType::where('type_code', 'EXPENSE')->firstOrFail();
    $directHeader = ChartOfAccount::where('account_code', '5100')->firstOrFail();
    $opexHeader = ChartOfAccount::where('account_code', '5200')->firstOrFail();
    $cogsGroup = AccountGroup::where('account_type_id', $expenseType->account_type_id)
        ->where('group_name', 'Cost of Goods Sold')
        ->first();
    $opexGroup = AccountGroup::where('account_type_id', $expenseType->account_type_id)
        ->where('group_name', 'Operating Expenses')
        ->first();

    // Create 5910 under 5200 Operating Expenses, explicitly marked DIRECT
    Livewire::actingAs($this->admin)
        ->test(ChartOfAccountsManagement::class)
        ->call('openCreateModal')
        ->set('account_code', '5910')
        ->set('account_name', 'Freight Inward')
        ->set('account_type_id', $expenseType->account_type_id)
        ->set('account_group_id', $opexGroup?->account_group_id)
        ->set('parent_account_id', $opexHeader->account_id)
        ->set('is_group', false)
        ->set('cost_nature', 'DIRECT')
        ->call('save')
        ->assertHasNoErrors();

    // Create 5920 under 5100 Direct Costs, explicitly marked INDIRECT
    Livewire::actingAs($this->admin)
        ->test(ChartOfAccountsManagement::class)
        ->call('openCreateModal')
        ->set('account_code', '5920')
        ->set('account_name', 'Warehouse Admin Fee')
        ->set('account_type_id', $expenseType->account_type_id)
        ->set('account_group_id', $cogsGroup?->account_group_id)
        ->set('parent_account_id', $directHeader->account_id)
        ->set('is_group', false)
        ->set('cost_nature', 'INDIRECT')
        ->call('save')
        ->assertHasNoErrors();

    $freightId = ChartOfAccount::where('account_code', '5910')->value('account_id');
    $adminFeeId = ChartOfAccount::where('account_code', '5920')->value('account_id');
    expect(ChartOfAccount::find($freightId)?->cost_nature)->toBe('DIRECT')
        ->and(ChartOfAccount::find($adminFeeId)?->cost_nature)->toBe('INDIRECT');

    $cashId = $this->accounts['1110'];
    $salesId = $this->accounts['4110'];
    $fxId = $this->accounts['4210'];
    $cogsId = $this->accounts['5110'];
    $opexId = $this->accounts['5210'];

    $journalService = app(JournalService::class);
    $jv = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Direct and Indirect Cost P&L Test',
    ], [
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 1050.000, 'credit' => 0.0],
        ['account_id' => $salesId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 1000.000],
        ['account_id' => $fxId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 50.000],

        ['account_id' => $cogsId, 'currency_code' => 'OMR', 'debit' => 400.000, 'credit' => 0.0],
        ['account_id' => $freightId, 'currency_code' => 'OMR', 'debit' => 100.000, 'credit' => 0.0],
        ['account_id' => $opexId, 'currency_code' => 'OMR', 'debit' => 120.000, 'credit' => 0.0],
        ['account_id' => $adminFeeId, 'currency_code' => 'OMR', 'debit' => 80.000, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 700.000],
    ], $this->admin->user_id);
    $journalService->post($jv, $this->admin->user_id);

    $statements = app(FinancialStatementsService::class);
    $pl = $statements->profitAndLoss('2026-12-01', '2026-12-03', [$this->branch->branch_id]);
    $bs = $statements->balanceSheet('2026-12-03', [$this->branch->branch_id]);

    $directCodes = collect($pl['direct_costs']['accounts'])->pluck('account_code')->all();
    $indirectCodes = collect($pl['indirect_costs']['accounts'])->pluck('account_code')->all();

    expect($directCodes)->toContain('5110', '5910')
        ->and($directCodes)->not->toContain('5920')
        ->and($indirectCodes)->toContain('5210', '5920')
        ->and($indirectCodes)->not->toContain('5910');

    // Old net profit: Sales 1000 - COGS 500 = GP 500; GP 500 - OPEX 200 + Other 50 = 350.000
    expect(round((float) $pl['income']['operating_total'], 3))->toBe(1000.000)
        ->and(round((float) $pl['income']['other_total'], 3))->toBe(50.000)
        ->and(round((float) $pl['income']['total'], 3))->toBe(1050.000)
        ->and(round((float) $pl['direct_costs']['total'], 3))->toBe(500.000)
        ->and(round((float) $pl['gross_profit']['amount'], 3))->toBe(500.000)
        ->and(round((float) $pl['indirect_costs']['total'], 3))->toBe(200.000)
        ->and(round((float) $pl['net_profit']['amount'], 3))->toBe(350.000)
        ->and(round((float) $pl['totals']['net_profit'], 3))->toBe(round((float) $bs['totals']['current_year_profit'], 3))
        ->and($pl['totals']['t_is_balanced'])->toBeTrue()
        ->and(round((float) $pl['totals']['trading_side_total'], 3))->toBe(1000.000)
        ->and(round((float) $pl['totals']['pnl_side_total'], 3))->toBe(550.000)
        ->and(round((float) $pl['totals']['t_left_total'], 3))->toBe(1050.000)
        ->and(round((float) $pl['totals']['t_right_total'], 3))->toBe(1050.000);

    Livewire::actingAs($this->admin)
        ->test(ProfitAndLossReport::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id)
        ->assertSee('EXPENSES (Debit)')
        ->assertSee('INCOME (Credit)')
        ->assertSee('Freight Inward')
        ->assertSee('Warehouse Admin Fee')
        ->assertSee('Gross Profit c/d')
        ->assertSee('Net Profit')
        ->assertSee('1,050.000');

    $this->actingAs($this->admin)
        ->get(route('finance.reports.profit-loss.print', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-03',
            'branch_filter' => $this->branch->branch_id,
        ]))
        ->assertOk()
        ->assertSee('EXPENSES (Debit)')
        ->assertSee('INCOME (Credit)')
        ->assertSee('Gross Profit c/d')
        ->assertSee('1,050.000')
        ->assertSee('350.000');
});

test('P&L T-format balances on BOTH sides when gross loss and net loss occur', function () {
    $journalService = app(JournalService::class);
    $cashId = $this->accounts['1110'];
    $salesId = $this->accounts['4110'];
    $fxId = $this->accounts['4210'];
    $cogsId = $this->accounts['5110'];
    $opexId = $this->accounts['5210'];

    $jv = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Net Loss T-Format Test',
    ], [
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 110.000, 'credit' => 0.0],
        ['account_id' => $salesId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 100.000],
        ['account_id' => $fxId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 10.000],

        ['account_id' => $cogsId, 'currency_code' => 'OMR', 'debit' => 140.000, 'credit' => 0.0],
        ['account_id' => $opexId, 'currency_code' => 'OMR', 'debit' => 60.000, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 200.000],
    ], $this->admin->user_id);
    $journalService->post($jv, $this->admin->user_id);

    $pl = app(FinancialStatementsService::class)->profitAndLoss('2026-12-01', '2026-12-03', [$this->branch->branch_id]);

    // Sales 100 - Direct 140 = GP -40 (Gross Loss 40); Net = -40 - 60 + 10 = -90 (Net Loss 90)
    expect($pl['gross_profit']['is_loss'])->toBeTrue()
        ->and(round((float) $pl['gross_profit']['amount'], 3))->toBe(-40.000)
        ->and($pl['net_profit']['is_loss'])->toBeTrue()
        ->and(round((float) $pl['net_profit']['amount'], 3))->toBe(-90.000)
        ->and(round((float) $pl['totals']['trading_side_total'], 3))->toBe(140.000)
        ->and(round((float) $pl['totals']['pnl_side_total'], 3))->toBe(100.000)
        ->and($pl['totals']['t_is_balanced'])->toBeTrue()
        ->and(round((float) $pl['totals']['t_left_total'], 3))->toBe(200.000)
        ->and(round((float) $pl['totals']['t_right_total'], 3))->toBe(200.000);

    $this->actingAs($this->admin)
        ->get(route('finance.reports.profit-loss.print', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-03',
            'branch_filter' => $this->branch->branch_id,
        ]))
        ->assertOk()
        ->assertSee('Gross Loss c/d')
        ->assertSee('Net Loss')
        ->assertSee('200.000');
});

test('P&L PDF and Excel exports include T-format direct and indirect sections with totals matching the screen', function () {
    $journalService = app(JournalService::class);
    $cashId = $this->accounts['1110'];
    $salesId = $this->accounts['4110'];
    $cogsId = $this->accounts['5110'];
    $opexId = $this->accounts['5210'];

    $jv = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Export parity fixture',
    ], [
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 1000.000, 'credit' => 0.0],
        ['account_id' => $salesId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 1000.000],
        ['account_id' => $cogsId, 'currency_code' => 'OMR', 'debit' => 450.000, 'credit' => 0.0],
        ['account_id' => $opexId, 'currency_code' => 'OMR', 'debit' => 150.000, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 600.000],
    ], $this->admin->user_id);
    $journalService->post($jv, $this->admin->user_id);

    $screenReport = app(FinancialStatementsService::class)->profitAndLoss('2026-12-01', '2026-12-03', [$this->branch->branch_id]);

    Livewire::actingAs($this->admin)
        ->test(ProfitAndLossReport::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id)
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV')
        ->assertDontSee('Print (A4)');

    // PDF view contains direct/indirect structure and exact totals matching screen
    $pdfHtml = view('finance.pdf.profit-loss', [
        'title' => 'Profit & Loss Statement (T-Format)',
        'companyName' => 'RAYSUT MARKETING & SUPPLY CO LLC.',
        'companyAddress' => 'Way 3508, Muscat',
        'logoDataUri' => null,
        'asOfDate' => '2026-12-01 to 2026-12-03',
        'report' => $screenReport,
        'branchLabel' => 'BR-MCT',
        'baseCode' => 'OMR',
        'generatedBy' => 'Tester',
        'generatedAt' => '2026-12-03 10:00:00',
        'orientation' => 'landscape',
    ])->render();

    expect($pdfHtml)->toContain('EXPENSES (Debit)')
        ->and($pdfHtml)->toContain('INCOME (Credit)')
        ->and($pdfHtml)->toContain('Direct Costs')
        ->and($pdfHtml)->toContain('Indirect Costs')
        ->and($pdfHtml)->toContain('450.000')
        ->and($pdfHtml)->toContain('150.000')
        ->and($pdfHtml)->toContain('400.000')
        ->and($pdfHtml)->toContain('1,000.000');

    $pdfResp = $this->actingAs($this->admin)->get(route('finance.reports.profit-loss.pdf', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $pdfResp->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($pdfResp->getContent())->toStartWith('%PDF-');

    $excelResp = $this->actingAs($this->admin)->get(route('finance.reports.profit-loss.excel', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $excelResp->assertOk();
    expect((string) $excelResp->headers->get('content-disposition'))->toContain('profit_and_loss_20261201_to_20261203.xlsx');

    $spreadsheet = IOFactory::load($excelResp->getFile()->getPathname());
    $rows = $spreadsheet->getActiveSheet()->toArray();
    $flatText = collect($rows)->flatten()->filter(fn ($v) => $v !== null && $v !== '')->implode(' | ');
    expect($flatText)->toContain('DIRECT COSTS')
        ->and($flatText)->toContain('INDIRECT COSTS')
        ->and($flatText)->toContain('450')
        ->and($flatText)->toContain('150')
        ->and($flatText)->toContain('400')
        ->and($flatText)->toContain('1000');
});

test('shared quotation header partial is included across Trial Balance, Balance Sheet, Control Account Summary, Customer Ledger, and AR Ageing PDFs', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-HDR-01',
        'customer_name' => 'Header Check LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $statements = app(FinancialStatementsService::class);
    $arLedger = app(ArLedgerService::class);
    $creditSummary = app(CreditService::class)->check($customer, 0.0);

    $common = [
        'companyName' => 'RAYSUT MARKETING & SUPPLY CO LLC.',
        'companyAddress' => 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman',
        'logoDataUri' => null,
        'branchLabel' => 'All Accessible Branches',
        'baseCode' => 'OMR',
        'generatedBy' => 'Tester',
        'generatedAt' => '2026-12-03 10:00:00',
    ];

    $views = [
        view('finance.pdf.trial-balance', array_merge($common, [
            'title' => 'Trial Balance',
            'asOfDate' => '2026-12-01 to 2026-12-03',
            'report' => $statements->trialBalance('2026-12-01', '2026-12-03'),
            'orientation' => 'landscape',
        ]))->render(),
        view('finance.pdf.balance-sheet', array_merge($common, [
            'title' => 'Balance Sheet',
            'asOfDate' => '2026-12-03',
            'report' => $statements->balanceSheet('2026-12-03'),
            'orientation' => 'landscape',
        ]))->render(),
        view('finance.pdf.control-account-summary', array_merge($common, [
            'title' => 'Control Account Summary',
            'asOfDate' => '2026-12-03',
            'report' => $statements->controlAccountSummary('2026-12-03'),
            'orientation' => 'portrait',
        ]))->render(),
        view('finance.pdf.customer-statement', array_merge($common, [
            'title' => 'Customer Statement',
            'asOfDate' => '2026-12-03',
            'customer' => $customer,
            'creditSummary' => $creditSummary,
            'ledgerBalance' => 0.0,
            'paymentTermsLabel' => '30 days',
            'statement' => $arLedger->statement($customer->customer_id),
            'orientation' => 'portrait',
        ]))->render(),
        view('finance.pdf.customer-invoices', array_merge($common, [
            'title' => 'Outstanding Invoices',
            'asOfDate' => '2026-12-03',
            'customer' => $customer,
            'creditSummary' => $creditSummary,
            'ledgerBalance' => 0.0,
            'paymentTermsLabel' => '30 days',
            'invoices' => collect(),
            'totals' => ['grand_total' => 0.0, 'amount_paid' => 0.0, 'credited_amount' => 0.0, 'balance' => 0.0],
            'orientation' => 'portrait',
        ]))->render(),
        view('finance.pdf.ar-ageing', array_merge($common, [
            'title' => 'AR Ageing Report',
            'asOfDate' => '2026-12-03',
            'report' => $arLedger->ageing('2026-12-03'),
            'filtersSummary' => 'All Channels | All Customers',
            'customerLabel' => 'All Customers',
            'channel' => 'ALL',
            'channelLabel' => 'All Channels (Wholesale & Retail)',
            'orientation' => 'landscape',
        ]))->render(),
    ];

    foreach ($views as $html) {
        expect($html)->toContain('doc-hdr-box')
            ->and($html)->toContain('RAYSUT MARKETING &amp; SUPPLY CO LLC.')
            ->and($html)->toContain('VAT No:');
    }

    // Confirm raw quotation print view includes the shared header partial as well
    $quotationSrc = file_get_contents(resource_path('views/sales/wholesale/quotations/print.blade.php'));
    expect($quotationSrc)->toContain("@include('partials.pdf-document-header'");
});

test('Control Account Summary variance filter and reconciled tolerance within 0.001 work accurately', function () {
    $journalService = app(JournalService::class);
    $cashId = $this->accounts['1110'];
    $arId = $this->accounts['1130'];
    $apId = $this->accounts['2110'];

    // Create a reconciled AR balance = 0.000 AND an unreconciled manual AP GL posting of 50.000 (variance)
    $jv = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Direct AP manual posting creating variance',
    ], [
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 50.000, 'credit' => 0.0],
        ['account_id' => $apId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 50.000],
    ], $this->admin->user_id);
    $journalService->post($jv, $this->admin->user_id);

    // Add a 0.001 rounding diff on AR GL directly -> must be reconciled (within 0.001 tolerance)
    $jvAr = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => '1 baisa rounding check',
    ], [
        ['account_id' => $arId, 'currency_code' => 'OMR', 'debit' => 0.001, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 0.001],
    ], $this->admin->user_id);
    $journalService->post($jvAr, $this->admin->user_id);

    $summary = collect(app(FinancialStatementsService::class)->controlAccountSummary('2026-12-03')['rows'])->keyBy('key');
    expect((float) $summary['RECEIVABLE']['difference'])->toBe(0.001)
        ->and($summary['RECEIVABLE']['is_reconciled'])->toBeTrue()
        ->and((float) $summary['PAYABLE']['difference'])->toBe(50.000)
        ->and($summary['PAYABLE']['is_reconciled'])->toBeFalse();

    // All filter shows both AR (Reconciled) and AP (Variance)
    $comp = Livewire::actingAs($this->admin)
        ->test(ControlAccountSummaryReport::class)
        ->set('as_of', '2026-12-03')
        ->assertViewHas('filteredRows', fn (array $rows) => count($rows) === 2);

    // Variance filter shows ONLY AP (non-zero difference > 0.001)
    $comp->call('setStatusFilter', 'variance')
        ->assertViewHas('filteredRows', function (array $rows) {
            return count($rows) === 1
                && $rows[0]['key'] === 'PAYABLE'
                && $rows[0]['is_reconciled'] === false;
        });

    // Reconciled filter shows ONLY AR
    $comp->call('setStatusFilter', 'reconciled')
        ->assertViewHas('filteredRows', function (array $rows) {
            return count($rows) === 1
                && $rows[0]['key'] === 'RECEIVABLE'
                && $rows[0]['is_reconciled'] === true;
        });
});

test('all Finance PDF templates inherit the shared quotation header layout', function () {
    $layoutSrc = file_get_contents(resource_path('views/finance/pdf/layout.blade.php'));
    expect($layoutSrc)->toContain("@include('partials.pdf-document-header'")
        ->and($layoutSrc)->not->toContain('<table class="header-tbl">');

    $expiryPdfSrc = file_get_contents(resource_path('views/promotions/pdf/expiry-report.blade.php'));
    expect($expiryPdfSrc)->toContain("@include('partials.pdf-document-header'")
        ->and($expiryPdfSrc)->not->toContain('<table class="header-tbl">');
});
