<?php

declare(strict_types=1);

use App\Livewire\Finance\AccVouchersReport;
use App\Livewire\Finance\CashBankBook;
use App\Livewire\Finance\DayBook;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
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
use App\Services\InvoiceService;
use App\Services\JournalService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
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

    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->first()
        ?? Warehouse::create([
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_code' => 'WH-CB-DOM',
            'warehouse_name' => 'Muscat Report Domestic Warehouse',
            'warehouse_type' => 'DISTRIBUTION_CENTER',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

test('permissions block unauthorized users and allow finance VIEW user on CashBankBook, DayBook, and AccVouchersReport', function () {
    $unauthorized = User::create([
        'username' => 'rpt_no_perm',
        'full_name' => 'No Report Access',
        'email' => 'rpt_noperm@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);

    foreach ([
        'finance.reports.cash-bank-book',
        'finance.reports.cash-bank-book.pdf',
        'finance.reports.cash-bank-book.excel',
        'finance.reports.day-book',
        'finance.reports.day-book.pdf',
        'finance.reports.day-book.excel',
        'finance.reports.acc-vouchers',
        'finance.reports.acc-vouchers.pdf',
        'finance.reports.acc-vouchers.excel',
    ] as $routeName) {
        $this->actingAs($unauthorized)
            ->getJson(route($routeName))
            ->assertForbidden();
    }

    foreach ([CashBankBook::class, DayBook::class, AccVouchersReport::class] as $componentClass) {
        Livewire::actingAs($unauthorized)
            ->test($componentClass)
            ->assertForbidden();
    }

    $viewRole = Role::create(['role_name' => 'Finance Reports Viewer']);
    $viewPerm = Permission::where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->firstOrFail();
    $viewRole->permissions()->sync([$viewPerm->permission_id]);

    $viewer = User::create([
        'username' => 'rpt_viewer_ok',
        'full_name' => 'Finance Report Viewer',
        'email' => 'rpt_viewer@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $viewer->roles()->attach($viewRole->role_id);
    $viewer->load('roles.permissions');

    $this->actingAs($viewer)->get(route('finance.reports.cash-bank-book'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.cash-bank-book.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($viewer)->get(route('finance.reports.cash-bank-book.excel'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.day-book'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.day-book.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($viewer)->get(route('finance.reports.day-book.excel'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.acc-vouchers'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.reports.acc-vouchers.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($viewer)->get(route('finance.reports.acc-vouchers.excel'))->assertOk();
});

test('CashBankBook computes opening balance before range, running & closing arithmetic, summary matches books, and exports PDF & Excel', function () {
    $journalService = app(JournalService::class);
    $cashId = $this->accounts['1110'];
    $bankId = $this->accounts['1120'];
    $equityId = $this->accounts['3110'];
    $expenseId = $this->accounts['5210'];

    // Opening (Nov 2026): Cash +500.000, Bank +1000.000
    $openJv = $journalService->createDraft([
        'journal_date' => '2026-11-25',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Opening Cash & Bank Float',
    ], [
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 500.000, 'credit' => 0.0, 'narration' => 'Cash float'],
        ['account_id' => $bankId, 'currency_code' => 'OMR', 'debit' => 1000.000, 'credit' => 0.0, 'narration' => 'Bank float'],
        ['account_id' => $equityId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 1500.000, 'narration' => 'Capital'],
    ], $this->admin->user_id);
    $journalService->post($openJv, $this->admin->user_id);

    // Period Dec 01..Dec 03: Cash receipt +120.000 from Customer via InvoiceService
    $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $cat = ProductCategory::firstOrCreate(['category_code' => 'CAT-CB'], ['category_name' => 'CB Beverages', 'is_active' => true]);
    $vatZero = TaxVatRate::where('tax_code', 'VAT-ZERO')->firstOrFail();
    $product = Product::create([
        'sku_code' => 'SKU-CB-1',
        'product_name' => 'CB Item',
        'category_id' => $cat->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vatZero->tax_rate_id,
        'selling_price' => 60.000,
        'is_permit_required' => false,
        'is_stock_item' => true,
        'is_active' => true,
    ]);
    ProductPricingTier::create(['product_id' => $product->product_id, 'price_tier' => 'WHOLESALE', 'min_quantity' => 1, 'unit_price' => 60.000, 'effective_from' => '2026-01-01']);
    $batch = StockBatch::create(['batch_number' => 'CB-B1', 'product_id' => $product->product_id, 'duty_status' => 'DUTY_PAID', 'expiry_date' => '2028-12-31']);
    app(StockLedgerService::class)->recordIntake($this->warehouse->warehouse_id, $product->product_id, $batch->batch_id, 50);

    $customer = Customer::create([
        'customer_code' => 'CUST-CB-01',
        'customer_name' => 'Dhofar Trading LLC',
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
    ], [['product_id' => $product->product_id, 'quantity' => 2, 'unit_price' => 60.000, 'vat_rate' => 0.00]], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [['order_item_id' => $so->items->first()->item_id, 'quantity' => 2]], ['vehicle_no' => 'OM-CB1', 'driver_name' => 'Salim'], $this->admin);
    $inv = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin, ['invoice_date' => '2026-12-01']);
    app(InvoiceService::class)->recordPayment($inv, [
        'amount' => 120.000,
        'method' => 'CASH',
        'reference' => 'RCPT-CB-1',
        'received_at' => '2026-12-02 11:00:00',
    ], $this->admin);

    // Cash payment -45.000 on Dec 03
    $cashPay = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Petty Courier Paid in Cash',
    ], [
        ['account_id' => $expenseId, 'currency_code' => 'OMR', 'debit' => 45.000, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 45.000, 'narration' => 'Cash paid'],
    ], $this->admin->user_id);
    $journalService->post($cashPay, $this->admin->user_id);

    // Bank payment -200.000 on Dec 03
    $bankPay = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Bank Transfer Office Rent',
    ], [
        ['account_id' => $expenseId, 'currency_code' => 'OMR', 'debit' => 200.000, 'credit' => 0.0],
        ['account_id' => $bankId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 200.000, 'narration' => 'Bank wire'],
    ], $this->admin->user_id);
    $journalService->post($bankPay, $this->admin->user_id);

    expect(method_exists(CashBankBook::class, 'exportCsv'))->toBeFalse()
        ->and(Route::has('finance.reports.cash-bank-book.print'))->toBeFalse();

    // 1. Cash Book verification: opening 500, +120 => 620, -45 => closing 575
    Livewire::actingAs($this->admin)
        ->test(CashBankBook::class)
        ->set('tab', 'cash')
        ->set('account_id', (string) $cashId)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->assertSee('Dhofar Trading LLC')
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV')
        ->assertViewHas('book', function (array $book) {
            return abs((float) $book['opening_balance'] - 500.000) < 0.001
                && abs((float) $book['total_receipts'] - 120.000) < 0.001
                && abs((float) $book['total_payments'] - 45.000) < 0.001
                && abs((float) $book['closing_balance'] - 575.000) < 0.001
                && count($book['rows']) === 2
                && abs((float) $book['rows'][0]['running_balance'] - 620.000) < 0.001
                && abs((float) $book['rows'][1]['running_balance'] - 575.000) < 0.001;
        });

    $cashPdf = $this->actingAs($this->admin)->get(route('finance.reports.cash-bank-book.pdf', [
        'tab' => 'cash',
        'account_id' => $cashId,
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
    ]));
    $cashPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($cashPdf->getContent())->toStartWith('%PDF-');

    $cashExcel = $this->actingAs($this->admin)->get(route('finance.reports.cash-bank-book.excel', [
        'tab' => 'cash',
        'account_id' => $cashId,
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
    ]));
    $cashExcel->assertOk();
    expect((string) $cashExcel->headers->get('content-disposition'))->toContain('cash_book_1110_20261201_20261203.xlsx');

    // 2. Bank Book verification: opening 1000, -200 => closing 800
    Livewire::actingAs($this->admin)
        ->test(CashBankBook::class)
        ->set('tab', 'bank')
        ->set('account_id', (string) $bankId)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->assertViewHas('book', function (array $book) {
            return abs((float) $book['opening_balance'] - 1000.000) < 0.001
                && abs((float) $book['total_payments'] - 200.000) < 0.001
                && abs((float) $book['closing_balance'] - 800.000) < 0.001;
        });

    // 3. Summary verification: grouped row values match Cash Book & Bank Book totals exactly
    Livewire::actingAs($this->admin)
        ->test(CashBankBook::class)
        ->set('tab', 'summary')
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->assertViewHas('summary', function (array $summary) use ($cashId, $bankId) {
            $cashRow = collect($summary['rows'])->firstWhere('account_id', $cashId);
            $bankRow = collect($summary['rows'])->firstWhere('account_id', $bankId);

            return $cashRow !== null
                && $bankRow !== null
                && abs((float) $cashRow['opening'] - 500.000) < 0.001
                && abs((float) $cashRow['receipts'] - 120.000) < 0.001
                && abs((float) $cashRow['payments'] - 45.000) < 0.001
                && abs((float) $cashRow['closing'] - 575.000) < 0.001
                && abs((float) $bankRow['opening'] - 1000.000) < 0.001
                && abs((float) $bankRow['payments'] - 200.000) < 0.001
                && abs((float) $bankRow['closing'] - 800.000) < 0.001
                && abs((float) $summary['totals']['opening'] - 1500.000) < 0.001
                && abs((float) $summary['totals']['receipts'] - 120.000) < 0.001
                && abs((float) $summary['totals']['payments'] - 245.000) < 0.001
                && abs((float) $summary['totals']['closing'] - 1375.000) < 0.001;
        });

    $sumPdf = $this->actingAs($this->admin)->get(route('finance.reports.cash-bank-book.pdf', [
        'tab' => 'summary',
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
    ]));
    $sumPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($sumPdf->getContent())->toStartWith('%PDF-');

    $sumExcel = $this->actingAs($this->admin)->get(route('finance.reports.cash-bank-book.excel', [
        'tab' => 'summary',
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
    ]));
    $sumExcel->assertOk();
    expect((string) $sumExcel->headers->get('content-disposition'))->toContain('cash_bank_summary_20261201_20261203.xlsx');
});

test('DayBook shows day subtotals & grand totals, excludes reversed vouchers by default, includes when ticked, filters & exports PDF & Excel', function () {
    expect(method_exists(DayBook::class, 'exportCsv'))->toBeFalse();
    $journalService = app(JournalService::class);
    $cashId = $this->accounts['1110'];
    $expId = $this->accounts['5210'];

    // Dec 01 manual voucher: 100.000
    $jv1 = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Day1 Utility Payment',
    ], [
        ['account_id' => $expId, 'currency_code' => 'OMR', 'debit' => 100.000, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 100.000],
    ], $this->admin->user_id);
    $jv1 = $journalService->post($jv1, $this->admin->user_id);

    // Dec 02 active auto-post style entry + reversed voucher (status = REVERSED)
    $jv2 = $journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'SALES_INVOICE',
        'narration' => 'Day2 Invoice Auto Post',
    ], [
        ['account_id' => $this->accounts['1130'], 'currency_code' => 'OMR', 'debit' => 250.000, 'credit' => 0.0],
        ['account_id' => $this->accounts['4110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 250.000],
    ], $this->admin->user_id);
    $jv2 = $journalService->post($jv2, $this->admin->user_id);

    $jvRev = $journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Cancelled Duplicate Entry',
    ], [
        ['account_id' => $expId, 'currency_code' => 'OMR', 'debit' => 999.000, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 999.000],
    ], $this->admin->user_id);
    $jvRev = $journalService->post($jvRev, $this->admin->user_id);
    $journalService->reverse($jvRev, $this->admin->user_id, '2026-12-05', 'Reversal posted outside range');
    $jvRev->refresh();

    // Default (include_cancelled = false): only jv1 (100) on Dec 01 & jv2 (250) on Dec 02 => Grand Total 350.000
    $comp = Livewire::actingAs($this->admin)
        ->test(DayBook::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->assertSee($jv1->journal_number)
        ->assertSee($jv2->journal_number)
        ->assertDontSee($jvRev->journal_number)
        ->assertViewHas('report', function (array $report) {
            $day1 = collect($report['days'])->firstWhere('date', '2026-12-01');
            $day2 = collect($report['days'])->firstWhere('date', '2026-12-02');

            return $day1 !== null
                && $day2 !== null
                && abs((float) $day1['subtotal_debit'] - 100.000) < 0.001
                && abs((float) $day2['subtotal_debit'] - 250.000) < 0.001
                && abs((float) $report['grand']['total_debit'] - 350.000) < 0.001
                && abs((float) $report['grand']['total_credit'] - 350.000) < 0.001;
        });

    // Ticking include_cancelled includes jvRev (999.000) -> Grand Total 1349.000
    $comp->set('include_cancelled', true)
        ->assertSee($jvRev->journal_number)
        ->assertSee('REVERSED')
        ->assertViewHas('report', function (array $report) {
            return abs((float) $report['grand']['total_debit'] - 1349.000) < 0.001;
        });

    // Source filter narrows to SALES_INVOICE only (250.000) and UI shows Export PDF & Export Excel buttons
    $comp->set('include_cancelled', false)
        ->set('source_filter', 'SALES_INVOICE')
        ->assertSee($jv2->journal_number)
        ->assertDontSee($jv1->journal_number)
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV');

    $dbPdf = $this->actingAs($this->admin)->get(route('finance.reports.day-book.pdf', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
    ]));
    $dbPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($dbPdf->getContent())->toStartWith('%PDF-');

    $dbExcel = $this->actingAs($this->admin)->get(route('finance.reports.day-book.excel', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-03',
    ]));
    $dbExcel->assertOk();
    expect((string) $dbExcel->headers->get('content-disposition'))->toContain('day_book_20261201_20261203.xlsx');

    // Same-day reversal: when include_cancelled = false BOTH REVERSED original and REVERSAL entry are hidden;
    // when include_cancelled = true BOTH appear with flags.
    $sameDayOrig = $journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Same-Day Mistakes Entry',
    ], [
        ['account_id' => $expId, 'currency_code' => 'OMR', 'debit' => 500.000, 'credit' => 0.0],
        ['account_id' => $cashId, 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 500.000],
    ], $this->admin->user_id);
    $sameDayOrig = $journalService->post($sameDayOrig, $this->admin->user_id);
    $sameDayReversal = $journalService->reverse($sameDayOrig, $this->admin->user_id, '2026-12-02', 'Same day correction');

    // include_cancelled = false: neither sameDayOrig nor sameDayReversal appears; grand total remains 350.000
    Livewire::actingAs($this->admin)
        ->test(DayBook::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->set('include_cancelled', false)
        ->assertDontSee($sameDayOrig->journal_number)
        ->assertDontSee($sameDayReversal->journal_number)
        ->assertViewHas('report', function (array $report) {
            $day2 = collect($report['days'])->firstWhere('date', '2026-12-02');

            return $day2 !== null
                && (int) $day2['count'] === 1
                && abs((float) $day2['subtotal_debit'] - 250.000) < 0.001
                && abs((float) $report['grand']['total_debit'] - 350.000) < 0.001;
        });

    // include_cancelled = true: BOTH sameDayOrig (REVERSED) and sameDayReversal (REVERSAL flag) appear
    Livewire::actingAs($this->admin)
        ->test(DayBook::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->set('include_cancelled', true)
        ->assertSee($sameDayOrig->journal_number)
        ->assertSee($sameDayReversal->journal_number)
        ->assertSee('REVERSAL')
        ->assertViewHas('report', function (array $report) use ($sameDayOrig, $sameDayReversal) {
            $day2 = collect($report['days'])->firstWhere('date', '2026-12-02');
            $entries = $day2 ? collect($day2['entries']) : collect();
            $origRow = $entries->firstWhere('journal_id', $sameDayOrig->journal_id);
            $revRow = $entries->firstWhere('journal_id', $sameDayReversal->journal_id);

            return $origRow !== null
                && $origRow['is_cancelled'] === true
                && $revRow !== null
                && $revRow['is_reversal'] === true
                && abs((float) $report['grand']['total_debit'] - 2349.000) < 0.001;
        });

    // SQL grand aggregate over full range & truncation limit notice
    $limitedReport = app(\App\Services\CashBankDayBookService::class)->dayBook('2026-12-01', '2026-12-03', '', '', false, 1);
    expect($limitedReport['is_truncated'])->toBeTrue()
        ->and($limitedReport['shown_count'])->toBe(1)
        ->and($limitedReport['total_count'])->toBe(2)
        ->and(abs((float) $limitedReport['grand']['total_debit'] - 350.000) < 0.001)->toBeTrue();
});

test('AccVouchersReport renders balanced voucher lines with foreign currency details, filters, and exports PDF & Excel', function () {
    expect(method_exists(AccVouchersReport::class, 'exportCsv'))->toBeFalse()
        ->and(Route::has('finance.reports.acc-vouchers.print'))->toBeFalse();

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-03'],
        ['rate_to_base' => 0.385000, 'source' => 'MANUAL', 'is_active' => true]
    );

    $otherUser = User::create([
        'username' => 'voucher_maker',
        'full_name' => 'Fatma Accountant',
        'email' => 'fatma_acc@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);

    $journalService = app(JournalService::class);
    $jvUsd = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'USD Freight Settlement',
    ], [
        ['account_id' => $this->accounts['5210'], 'currency_code' => 'USD', 'exchange_rate' => 0.385, 'foreign_debit' => 100.000, 'foreign_credit' => 0.0, 'narration' => 'Freight USD'],
        ['account_id' => $this->accounts['1120'], 'currency_code' => 'USD', 'exchange_rate' => 0.385, 'foreign_debit' => 0.0, 'foreign_credit' => 100.000, 'narration' => 'Wire USD'],
    ], $otherUser->user_id);
    $jvUsd = $journalService->post($jvUsd, $otherUser->user_id);

    $jvDraft = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Unposted Accrual Draft',
    ], [
        ['account_id' => $this->accounts['5210'], 'currency_code' => 'OMR', 'debit' => 25.000, 'credit' => 0.0],
        ['account_id' => $this->accounts['2110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 25.000],
    ], $this->admin->user_id);

    $comp = Livewire::actingAs($this->admin)
        ->test(AccVouchersReport::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-31')
        ->assertSee($jvUsd->journal_number)
        ->assertSee('USD')
        ->assertSee('100.000')
        ->assertSee('0.385000')
        ->assertSee('38.500')
        ->assertViewHas('vouchers', function ($paginator) use ($jvUsd) {
            $v = collect($paginator->items())->firstWhere('journal_id', $jvUsd->journal_id);
            if (! $v) {
                return false;
            }
            $sumDr = round((float) $v->lines->sum('debit'), 3);
            $sumCr = round((float) $v->lines->sum('credit'), 3);
            return abs($sumDr - $sumCr) < 0.001 && abs($sumDr - 38.500) < 0.001;
        });

    // Filter by status = DRAFT
    $comp->set('status_filter', 'DRAFT')
        ->assertSee('Unposted Accrual Draft')
        ->assertDontSee($jvUsd->journal_number);

    // Filter by created_by + search and check Export PDF & Export Excel buttons
    $comp->set('status_filter', '')
        ->set('created_by', (string) $otherUser->user_id)
        ->set('search', 'Freight')
        ->assertSee($jvUsd->journal_number)
        ->assertDontSee('Unposted Accrual Draft')
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV')
        ->assertDontSee('A4 Print View');

    $avPdf = $this->actingAs($this->admin)->get(route('finance.reports.acc-vouchers.pdf', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-31',
        'search' => 'Freight',
    ]));
    $avPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($avPdf->getContent())->toStartWith('%PDF-');

    $avExcel = $this->actingAs($this->admin)->get(route('finance.reports.acc-vouchers.excel', [
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-31',
        'search' => 'Freight',
    ]));
    $avExcel->assertOk();
    expect((string) $avExcel->headers->get('content-disposition'))->toContain('acc_vouchers_20261201_20261231.xlsx');
});
