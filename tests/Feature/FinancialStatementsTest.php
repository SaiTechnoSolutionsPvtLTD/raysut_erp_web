<?php

declare(strict_types=1);

use App\Livewire\Finance\BalanceSheetReport;
use App\Livewire\Finance\GlEnquiryReport;
use App\Livewire\Finance\ProfitAndLossReport;
use App\Livewire\Finance\TrialBalanceReport;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DeliveryNoteService;
use App\Services\FinancialStatementsService;
use App\Services\InvoiceService;
use App\Services\JournalService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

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

    $this->secondBranch = Branch::where('branch_id', '!=', $this->branch->branch_id)->first()
        ?? Branch::create([
            'company_id' => $this->branch->company_id,
            'branch_code' => 'BR-SLL',
            'branch_name' => 'Salalah Branch',
            'branch_type' => 'MIXED',
            'is_active' => true,
        ]);

    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->first()
        ?? Warehouse::create([
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_code' => 'WH-FS-DOM',
            'warehouse_name' => 'Muscat Financial Test Warehouse',
            'warehouse_type' => 'DISTRIBUTION_CENTER',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

test('permissions enforce VIEW on all 4 Financial Statement reports and print routes', function () {
    $unauthorized = User::create([
        'username' => 'fs_no_perm',
        'full_name' => 'No Statement Access',
        'email' => 'fs_noperm@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);

    $cashId = $this->accounts['1110'];

    foreach ([
        ['finance.reports.trial-balance', []],
        ['finance.reports.trial-balance.print', []],
        ['finance.reports.trial-balance.pdf', []],
        ['finance.reports.trial-balance.excel', []],
        ['finance.reports.gl-enquiry', []],
        ['finance.reports.gl-enquiry.print', ['account_id' => $cashId]],
        ['finance.reports.gl-enquiry.pdf', ['account_id' => $cashId]],
        ['finance.reports.gl-enquiry.excel', ['account_id' => $cashId]],
        ['finance.reports.profit-loss', []],
        ['finance.reports.profit-loss.print', []],
        ['finance.reports.profit-loss.pdf', []],
        ['finance.reports.profit-loss.excel', []],
        ['finance.reports.balance-sheet', []],
        ['finance.reports.balance-sheet.print', []],
        ['finance.reports.balance-sheet.pdf', []],
        ['finance.reports.balance-sheet.excel', []],
    ] as [$routeName, $params]) {
        $this->actingAs($unauthorized)
            ->getJson(route($routeName, $params))
            ->assertForbidden();
    }

    foreach ([
        TrialBalanceReport::class,
        GlEnquiryReport::class,
        ProfitAndLossReport::class,
        BalanceSheetReport::class,
    ] as $componentClass) {
        Livewire::actingAs($unauthorized)
            ->test($componentClass)
            ->assertForbidden();
    }

    $viewRole = Role::create(['role_name' => 'Financial Statements Viewer']);
    $viewPerm = Permission::where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->firstOrFail();
    $viewRole->permissions()->sync([$viewPerm->permission_id]);

    $viewer = User::create([
        'username' => 'fs_viewer_ok',
        'full_name' => 'Statement Viewer',
        'email' => 'fs_viewer@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $viewer->roles()->attach($viewRole->role_id);
    $viewer->load('roles.permissions');

    $this->actingAs($viewer)->get(route('finance.reports.trial-balance'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.trial-balance.print'))->assertOk()->assertSee('VAT ID:');
    $this->actingAs($viewer)->get(route('finance.reports.trial-balance.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($viewer)->get(route('finance.reports.trial-balance.excel'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.gl-enquiry'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.gl-enquiry.print', ['account_id' => $cashId]))->assertOk()->assertSee('VAT ID:');
    $this->actingAs($viewer)->get(route('finance.reports.gl-enquiry.pdf', ['account_id' => $cashId]))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($viewer)->get(route('finance.reports.gl-enquiry.excel', ['account_id' => $cashId]))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.profit-loss'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.profit-loss.print'))->assertOk()->assertSee('VAT ID:');
    $this->actingAs($viewer)->get(route('finance.reports.balance-sheet'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.balance-sheet.print'))->assertOk()->assertSee('VAT ID:');
    $this->actingAs($viewer)->get(route('finance.reports.balance-sheet.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($viewer)->get(route('finance.reports.balance-sheet.excel'))->assertOk();
});

test('multi-transaction scenario produces exact Trial Balance, GL Enquiry (posting + group + source links), Profit & Loss, Balance Sheet, branch isolation, CSV & A4 print', function () {
    $journalService = app(JournalService::class);
    $cashId = $this->accounts['1110'];
    $bankId = $this->accounts['1120'];
    $arId = $this->accounts['1130'];
    $invId = $this->accounts['1140'];
    $inVatId = $this->accounts['1150'];
    $apId = $this->accounts['2110'];
    $eqId = $this->accounts['3110'];
    $salesId = $this->accounts['4110'];
    $fxId = $this->accounts['4210'];
    $cogsId = $this->accounts['5110'];
    $opexId = $this->accounts['5210'];
    $currentAssetsGroupId = $this->accounts['1100'];

    // 1. Prior-month Capital JV (2026-11-15): Bank +5000.000 / Equity +5000.000
    $capJv = $journalService->createDraft([
        'journal_date' => '2026-11-15',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Initial Capital Contribution',
    ], [
        ['account_id' => $bankId, 'currency_code' => 'OMR', 'debit' => 5000.000, 'credit' => 0.0],
        ['account_id' => $eqId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 5000.000],
    ], $this->admin->user_id);
    $journalService->post($capJv, $this->admin->user_id);

    // 2. Prior-month Sales JV (2026-11-20): Cash +200.000 / Sales Revenue +200.000
    $novSaleJv = $journalService->createDraft([
        'journal_date' => '2026-11-20',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'November Cash Sale',
    ], [
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 200.000, 'credit' => 0.0],
        ['account_id' => $salesId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 200.000],
    ], $this->admin->user_id);
    $journalService->post($novSaleJv, $this->admin->user_id);

    // 3. Dec Purchase GRN (2026-12-01): Inventory +1000.000, Input VAT +50.000, AP +1050.000
    $grnJv = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'GOODS_RECEIPT',
        'source_id' => 101,
        'narration' => 'GRN Stock Intake',
    ], [
        ['account_id' => $invId, 'currency_code' => 'OMR', 'debit' => 1000.000, 'credit' => 0.0],
        ['account_id' => $inVatId, 'currency_code' => 'OMR', 'debit' => 50.000, 'credit' => 0.0],
        ['account_id' => $apId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 1050.000],
    ], $this->admin->user_id);
    $journalService->post($grnJv, $this->admin->user_id);

    // 4. Dec Real Wholesale 5% VAT Invoice (2026-12-02): qty 2 @ 100.000 + 5% VAT (10.000) => AR 210.000, Sales 200.000, Output VAT 10.000
    $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $cat = ProductCategory::firstOrCreate(['category_code' => 'CAT-FS'], ['category_name' => 'FS Beverages', 'is_active' => true]);
    $vatStd = TaxVatRate::where('rate_percent', 5)->firstOrFail();
    $product = Product::create([
        'sku_code' => 'SKU-FS-1',
        'product_name' => 'FS Sparkling 24pk',
        'category_id' => $cat->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vatStd->tax_rate_id,
        'selling_price' => 100.000,
        'is_permit_required' => false,
        'is_stock_item' => true,
        'is_active' => true,
    ]);
    ProductPricingTier::create([
        'product_id' => $product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 100.000,
        'effective_from' => '2026-01-01',
    ]);
    $batch = StockBatch::create([
        'batch_number' => 'FS-B1',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-12-31',
    ]);
    app(StockLedgerService::class)->recordIntake($this->warehouse->warehouse_id, $product->product_id, $batch->batch_id, 50);

    $customer = Customer::create([
        'customer_code' => 'CUST-FS-01',
        'customer_name' => 'Sohar Horizon LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [['product_id' => $product->product_id, 'quantity' => 2, 'unit_price' => 100.000, 'vat_rate' => 5.00]], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);
    $dn = app(DeliveryNoteService::class)->createAndDispatch(
        $so->fresh(),
        [['order_item_id' => $so->items->first()->item_id, 'quantity' => 2]],
        ['vehicle_no' => 'OM-FS1', 'driver_name' => 'Ali'],
        $this->admin
    );
    $inv = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin, ['invoice_date' => '2026-12-02']);

    // Record COGS 80.000 for the December sales (Dr COGS 5110, Cr Inventory 1140)
    $cogsJv = $journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Cost of Goods Sold Allocation',
    ], [
        ['account_id' => $cogsId, 'currency_code' => 'OMR', 'debit' => 80.000, 'credit' => 0.0],
        ['account_id' => $invId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 80.000],
    ], $this->admin->user_id);
    $journalService->post($cogsJv, $this->admin->user_id);

    // 5. Dec POS Sale (2026-12-02): Cash +100.000 / Sales Revenue +100.000
    $posJv = $journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'RETAIL_SALE',
        'source_id' => 555,
        'narration' => 'POS Counter Retail Sale',
    ], [
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 100.000, 'credit' => 0.0],
        ['account_id' => $salesId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 100.000],
    ], $this->admin->user_id);
    $journalService->post($posJv, $this->admin->user_id);

    // 6. Dec Expense Voucher + FX Gain + Reversed Voucher (nets to 0) on 2026-12-03
    $expJv = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'CUSTOM_LEGACY_IMPORT',
        'source_id' => 999,
        'narration' => 'Operating Petty Expense',
    ], [
        ['account_id' => $opexId, 'currency_code' => 'OMR', 'debit' => 35.000, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 35.000],
    ], $this->admin->user_id);
    $journalService->post($expJv, $this->admin->user_id);

    $fxJv = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Realized FX Gain',
    ], [
        ['account_id' => $bankId, 'currency_code' => 'OMR', 'debit' => 15.000, 'credit' => 0.0],
        ['account_id' => $fxId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 15.000],
    ], $this->admin->user_id);
    $journalService->post($fxJv, $this->admin->user_id);

    $toReverse = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Mistaken Duplicate Expense',
    ], [
        ['account_id' => $opexId, 'currency_code' => 'OMR', 'debit' => 500.000, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 500.000],
    ], $this->admin->user_id);
    $toReverse = $journalService->post($toReverse, $this->admin->user_id);
    $journalService->reverse($toReverse, $this->admin->user_id, '2026-12-03', 'Duplicate entry cancelled');

    // 7. Noise in secondBranch (BR-SLL) — must be excluded when filtering by BR-MCT
    $otherBranchJv = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->secondBranch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Salalah Branch Isolated Sale',
    ], [
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 900.000, 'credit' => 0.0],
        ['account_id' => $salesId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 900.000],
    ], $this->admin->user_id);
    $journalService->post($otherBranchJv, $this->admin->user_id);

    // A. Trial Balance Detailed & Summary (BR-MCT filtered)
    $tbDetailed = Livewire::actingAs($this->admin)
        ->test(TrialBalanceReport::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id)
        ->set('level', 'detailed')
        ->assertViewHas('report', function (array $report) use ($cashId, $opexId, $arId) {
            $cashRow = $report['rows']->firstWhere('account_id', $cashId);
            $opexRow = $report['rows']->firstWhere('account_id', $opexId);
            $arRow = $report['rows']->firstWhere('account_id', $arId);

            // Cash: Nov open 200 Dr; Dec +100 -35 (+500/-500 reversed) => closing 265.000 Dr
            // Opex: Nov open 0; Dec 535 Dr / 500 Cr => closing 35.000 Dr
            // AR: Wholesale invoice 210.000 Dr
            return $report['totals']['is_balanced'] === true
                && abs($report['totals']['closing_debit'] - $report['totals']['closing_credit']) < 0.001
                && abs($report['totals']['closing_diff']) < 0.001
                && abs((float) $cashRow['opening_debit'] - 200.000) < 0.001
                && abs((float) $cashRow['closing_debit'] - 265.000) < 0.001
                && abs((float) $opexRow['closing_debit'] - 35.000) < 0.001
                && abs((float) $arRow['closing_debit'] - 210.000) < 0.001;
        });

    $tbSummary = Livewire::actingAs($this->admin)
        ->test(TrialBalanceReport::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id)
        ->set('level', 'summary')
        ->assertViewHas('report', function (array $report) use ($currentAssetsGroupId) {
            $curAssets = $report['rows']->firstWhere('account_id', $currentAssetsGroupId);
            // Current Assets (1100): Cash 265 + Bank 5015 + AR 210 + Inv 920 + InputVAT 50 = 6460.000
            return $report['totals']['is_balanced'] === true
                && $report['rows']->every(fn ($r) => $r['is_group'] === true)
                && abs((float) $curAssets['closing_debit'] - 6460.000) < 0.001;
        });

    // B. GL Enquiry: Posting Account (Cash 1110) with month filter + Source links + Group Account (1100)
    $glCash = Livewire::actingAs($this->admin)
        ->test(GlEnquiryReport::class)
        ->set('account_id', (string) $cashId)
        ->set('date_from', '2026-11-01')
        ->set('date_to', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id)
        ->assertViewHas('enquiry', function (array $enquiry) {
            $nov = $enquiry['months']->firstWhere('ym', '2026-11');
            $dec = $enquiry['months']->firstWhere('ym', '2026-12');
            $unknownRow = $enquiry['entries']->firstWhere('source_type', 'CUSTOM_LEGACY_IMPORT');

            return $nov !== null && $dec !== null
                && abs((float) $nov['closing_balance'] - 200.000) < 0.001
                && abs((float) $dec['closing_balance'] - 265.000) < 0.001
                && abs((float) $enquiry['totals']['closing_balance'] - 265.000) < 0.001
                && $unknownRow !== null
                && str_contains((string) $unknownRow['source_url'], '/finance/journal-entries');
        })
        ->call('selectMonth', '2026-12')
        ->assertViewHas('enquiry', function (array $enquiry) {
            return $enquiry['selected_month'] === '2026-12'
                && abs((float) $enquiry['month_opening'] - 200.000) < 0.001
                && $enquiry['entries']->every(fn ($e) => str_starts_with($e['date'], '2026-12'));
        });

    Livewire::actingAs($this->admin)
        ->test(GlEnquiryReport::class)
        ->set('account_id', (string) $currentAssetsGroupId)
        ->set('date_from', '2026-11-01')
        ->set('date_to', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id)
        ->assertViewHas('enquiry', function (array $enquiry) {
            return $enquiry['is_group_account'] === true
                && abs((float) $enquiry['totals']['closing_balance'] - 6460.000) < 0.001;
        });

    // Safe source links check across known + unknown source types
    $service = app(FinancialStatementsService::class);
    expect($service->resolveSourceLink('SALES_INVOICE', $inv->invoice_id))
        ->toContain((string) $inv->invoice_id)
        ->and($service->resolveSourceLink('GOODS_RECEIPT', 101))
        ->toBe(route('purchase-import.grns'))
        ->and($service->resolveSourceLink('UNKNOWN_TYPE', 999, 'JV-TEST', 1))
        ->toBe(route('finance.journal-entries', ['search' => 'JV-TEST']));

    // C. Profit & Loss (Dec 01..Dec 03, BR-MCT only)
    // Income: Wholesale 200 + POS 100 = 300.000
    // COGS: 80.000 => Gross Profit = 220.000
    // OPEX: 35.000
    // Other (4210 FX Gain): +15.000
    // Net Profit: 220 - 35 + 15 = 200.000
    Livewire::actingAs($this->admin)
        ->test(ProfitAndLossReport::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id)
        ->assertViewHas('report', function (array $report) {
            $t = $report['totals'];

            return abs((float) $t['income'] - 300.000) < 0.001
                && abs((float) $t['cogs'] - 80.000) < 0.001
                && abs((float) $t['gross_profit'] - 220.000) < 0.001
                && abs((float) $t['opex'] - 35.000) < 0.001
                && abs((float) $t['other'] - 15.000) < 0.001
                && abs((float) $t['net_profit'] - 200.000) < 0.001
                && abs((float) $t['income_pct'] - 100.00) < 0.01;
        });

    // D. Balance Sheet (As of 2026-12-03, BR-MCT only)
    // Assets = 6460.000; Liabilities = AP 1050 + OutputVAT 10 = 1060.000
    // Equity accounts (3110) = 5000.000; Current Year Profit (Nov 200 + Dec 200) = 400.000 => Equity Total = 5400.000
    // L + E = 1060 + 5400 = 6460.000 == Assets (Difference 0.000)
    Livewire::actingAs($this->admin)
        ->test(BalanceSheetReport::class)
        ->set('as_of', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id)
        ->assertViewHas('report', function (array $report) {
            $t = $report['totals'];

            return $t['is_balanced'] === true
                && abs((float) $t['assets'] - 6460.000) < 0.001
                && abs((float) $t['liabilities'] - 1060.000) < 0.001
                && abs((float) $t['current_year_profit'] - 400.000) < 0.001
                && abs((float) $t['equity_total'] - 5400.000) < 0.001
                && abs((float) $t['liabilities_and_equity'] - 6460.000) < 0.001
                && abs((float) $t['difference']) < 0.001;
        });

    // E. Trial Balance uses PDF & Excel exports (no CSV); other statements support CSV + PDF Print
    expect(method_exists(TrialBalanceReport::class, 'exportCsv'))->toBeFalse();
    $tbDetailed->assertSee('Export PDF')->assertSee('Export Excel')->assertDontSee('Export CSV');

    $tbPdf = $this->actingAs($this->admin)->get(route('finance.reports.trial-balance.pdf', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $tbPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($tbPdf->getContent())->toStartWith('%PDF-');

    $tbExcel = $this->actingAs($this->admin)->get(route('finance.reports.trial-balance.excel', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $tbExcel->assertOk();
    expect((string) $tbExcel->headers->get('content-disposition'))->toContain('trial_balance_20261201_20261203.xlsx');

    expect(method_exists(GlEnquiryReport::class, 'exportCsv'))->toBeFalse();
    $glCash->assertSee('Export PDF')->assertSee('Export Excel')->assertDontSee('Export CSV');

    $glPdf = $this->actingAs($this->admin)->get(route('finance.reports.gl-enquiry.pdf', [
        'account_id' => $cashId,
        'date_from' => '2026-11-01',
        'date_to' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $glPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($glPdf->getContent())->toStartWith('%PDF-');

    $glExcel = $this->actingAs($this->admin)->get(route('finance.reports.gl-enquiry.excel', [
        'account_id' => $cashId,
        'date_from' => '2026-11-01',
        'date_to' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $glExcel->assertOk();
    expect((string) $glExcel->headers->get('content-disposition'))->toContain('gl_enquiry_1110_20261101_20261203.xlsx');
    expect(method_exists(ProfitAndLossReport::class, 'exportCsv'))->toBeFalse();
    Livewire::actingAs($this->admin)
        ->test(ProfitAndLossReport::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV')
        ->assertDontSee('Print (A4)');

    $pnlPdf = $this->actingAs($this->admin)->get(route('finance.reports.profit-loss.pdf', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $pnlPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($pnlPdf->getContent())->toStartWith('%PDF-');

    $pnlExcel = $this->actingAs($this->admin)->get(route('finance.reports.profit-loss.excel', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $pnlExcel->assertOk();
    expect((string) $pnlExcel->headers->get('content-disposition'))->toContain('profit_and_loss_20261201_to_20261203.xlsx');

    expect(method_exists(BalanceSheetReport::class, 'exportCsv'))->toBeFalse();
    Livewire::actingAs($this->admin)
        ->test(BalanceSheetReport::class)
        ->set('as_of', '2026-12-03')
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV');

    $bsPdf = $this->actingAs($this->admin)->get(route('finance.reports.balance-sheet.pdf', [
        'as_of' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $bsPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($bsPdf->getContent())->toStartWith('%PDF-');

    $bsExcel = $this->actingAs($this->admin)->get(route('finance.reports.balance-sheet.excel', [
        'as_of' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $bsExcel->assertOk();
    expect((string) $bsExcel->headers->get('content-disposition'))->toContain('balance_sheet_20261203.xlsx');

    // F. A4 Print Views include company header, VAT ID & exact amounts
    $this->actingAs($this->admin)
        ->get(route('finance.reports.trial-balance.print', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-03',
            'branch_filter' => $this->branch->branch_id,
        ]))
        ->assertOk()
        ->assertSee('VAT ID:')
        ->assertSee('TRIAL BALANCE')
        ->assertSee('6,575.000');

    $this->actingAs($this->admin)
        ->get(route('finance.reports.gl-enquiry.print', [
            'account_id' => $cashId,
            'date_from' => '2026-11-01',
            'date_to' => '2026-12-03',
            'branch_filter' => $this->branch->branch_id,
        ]))
        ->assertOk()
        ->assertSee('VAT ID:')
        ->assertSee('265.000');

    $this->actingAs($this->admin)
        ->get(route('finance.reports.profit-loss.print', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-03',
            'branch_filter' => $this->branch->branch_id,
        ]))
        ->assertOk()
        ->assertSee('VAT ID:')
        ->assertSee('200.000');

    $this->actingAs($this->admin)
        ->get(route('finance.reports.balance-sheet.print', [
            'as_of' => '2026-12-03',
            'branch_filter' => $this->branch->branch_id,
        ]))
        ->assertOk()
        ->assertSee('VAT ID:')
        ->assertSee('6,460.000');
});

test('unbalanced ledger shows visible red warning alert in Trial Balance and Balance Sheet', function () {
    $journalService = app(JournalService::class);
    $cashId = $this->accounts['1110'];
    $eqId = $this->accounts['3110'];

    $jv = $journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Balanced before corruption test',
    ], [
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 100.000, 'credit' => 0.0],
        ['account_id' => $eqId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 100.000],
    ], $this->admin->user_id);
    $jv = $journalService->post($jv, $this->admin->user_id);

    // Simulate one-sided line imbalance directly in test fixture
    JournalLine::where('journal_id', $jv->journal_id)
        ->where('account_id', $cashId)
        ->update(['debit' => 125.000]);

    Livewire::actingAs($this->admin)
        ->test(TrialBalanceReport::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->assertSee('UNBALANCED TRIAL BALANCE ALERT: Closing Debits (125.000 OMR) do not equal Closing Credits (100.000 OMR). Difference: 25.000 OMR.')
        ->assertViewHas('report', fn (array $r) => $r['totals']['is_balanced'] === false);

    Livewire::actingAs($this->admin)
        ->test(BalanceSheetReport::class)
        ->set('as_of', '2026-12-03')
        ->assertSee('Unbalanced balance sheet: Total assets (125.000 OMR) do not equal total liabilities & equity (100.000 OMR). Difference: 25.000 OMR.')
        ->assertViewHas('report', fn (array $r) => $r['totals']['is_balanced'] === false);
});
