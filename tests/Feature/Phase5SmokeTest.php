<?php

declare(strict_types=1);

use App\Livewire\Finance\BankAccountManagement;
use App\Livewire\Finance\ChartOfAccountsManagement;
use App\Livewire\Finance\CurrencyManagement;
use App\Livewire\Finance\ExchangeRateManagement;
use App\Livewire\Finance\FiscalPeriodManagement;
use App\Livewire\Finance\JournalEntryManagement;
use App\Livewire\Finance\SupplierBillManagement;
use App\Livewire\Finance\VoucherManagement;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $driver = DB::connection()->getDriverName();
    $dbName = (string) DB::connection()->getDatabaseName();

    if ($driver !== 'sqlite' && ! str_ends_with(strtolower($dbName), '_test')) {
        throw new RuntimeException(
            "Refusing to run Phase5SmokeTest against non-test database [{$driver}:{$dbName}]. Use sqlite :memory: or a *_test MySQL database (e.g. rmsc_erp_test)."
        );
    }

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

    $fy = FiscalYear::firstOrCreate(
        ['year_name' => 'FY 2026'],
        ['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'OPEN']
    );
    FiscalPeriod::updateOrCreate(
        ['fiscal_year_id' => $fy->fiscal_year_id, 'period_name' => 'November 2026'],
        ['period_name' => 'November 2026', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => 'OPEN']
    );
    FiscalPeriod::updateOrCreate(
        ['fiscal_year_id' => $fy->fiscal_year_id, 'period_name' => 'December 2026'],
        ['period_name' => 'December 2026', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'OPEN']
    );

    $accounts = ChartOfAccount::pluck('account_id', 'account_code');

    BankAccount::firstOrCreate(
        ['account_no' => '0301-SMOKE-001'],
        [
            'bank_name' => 'Bank Muscat',
            'branch_name' => 'Ruwi Main',
            'iban' => 'OM110270301000000001',
            'currency_code' => 'OMR',
            'gl_account_id' => $accounts['1120'],
            'is_active' => true,
        ]
    );

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
        ['rate_to_base' => 0.385000, 'source' => 'SMOKE', 'is_active' => true]
    );

    $customer = Customer::firstOrCreate(
        ['customer_code' => 'CUST-SMOKE-01'],
        [
            'customer_name' => 'Smoke Test Hospitality LLC',
            'customer_segment' => 'WHOLESALE',
            'customer_type' => 'WHOLESALE',
            'credit_limit' => 5000.000,
            'payment_terms_days' => 30,
            'credit_status' => 'ACTIVE',
            'is_active' => true,
        ]
    );

    $supplier = Supplier::firstOrCreate(
        ['supplier_code' => 'SUP-SMOKE-01'],
        [
            'supplier_name' => 'Smoke Test Suppliers LLC',
            'country' => 'Oman',
            'currency_code' => 'OMR',
            'payment_terms_days' => 30,
            'is_active' => true,
        ]
    );

    $journalService = app(JournalService::class);
    $draft = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'OPENING_BALANCE',
        'narration' => 'Smoke Test Opening Balance',
    ], [
        ['account_id' => $accounts['1110'], 'debit' => 500.000, 'credit' => 0.0, 'narration' => 'Cash OB'],
        ['account_id' => $accounts['1120'], 'debit' => 2500.000, 'credit' => 0.0, 'narration' => 'Bank OB'],
        ['account_id' => $accounts['3110'], 'debit' => 0.0, 'credit' => 3000.000, 'narration' => 'Equity OB'],
    ], $this->admin->user_id);
    $journalService->post($draft, $this->admin->user_id);

    $payDraft = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'BANK_PAYMENT',
        'payee_name' => 'Smoke Vendor',
        'cheque_no' => 'CHQ-SMK-01',
        'narration' => 'Smoke Bank Payment',
    ], [
        ['account_id' => $accounts['5210'], 'debit' => 25.000, 'credit' => 0.0, 'narration' => 'Expense'],
        ['account_id' => $accounts['1120'], 'debit' => 0.0, 'credit' => 25.000, 'narration' => 'Bank'],
    ], $this->admin->user_id);
    $this->voucher = $journalService->post($payDraft, $this->admin->user_id);

    SupplierBill::create([
        'bill_no' => 'SB-SMOKE-0001',
        'supplier_bill_ref' => 'VND-SMK-01',
        'supplier_id' => $supplier->supplier_id,
        'branch_id' => $this->branch->branch_id,
        'bill_date' => '2026-12-02',
        'due_date' => '2027-01-01',
        'currency_code' => 'OMR',
        'exchange_rate' => 1.0,
        'foreign_amount' => 100.000,
        'base_amount' => 100.000,
        'paid_amount' => 0.0,
        'paid_foreign_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $this->admin->user_id,
    ]);

    $this->customer = $customer;
    $this->supplier = $supplier;
});

test('all 26 finance pages and print routes load cleanly with HTTP 200', function () {
    $routes = [
        ['finance.dashboard', []],
        ['finance.chart-of-accounts', []],
        ['finance.journal-entries', []],
        ['finance.general-ledger', []],
        ['finance.currencies', []],
        ['finance.exchange-rates', []],
        ['finance.revaluation', []],
        ['finance.account-mappings', []],
        ['finance.customer-ledger', []],
        ['finance.ar-ageing', []],
        ['finance.supplier-bills', []],
        ['finance.supplier-ledger', []],
        ['finance.ap-ageing', []],
        ['finance.reports.vat-return', []],
        ['finance.reports.cash-bank-book', []],
        ['finance.reports.day-book', []],
        ['finance.reports.acc-vouchers', []],
        ['finance.fiscal-periods', []],
        ['finance.bank-accounts', []],
        ['finance.vouchers', []],
        ['finance.reports.trial-balance', []],
        ['finance.reports.gl-enquiry', []],
        ['finance.reports.profit-loss', []],
        ['finance.reports.balance-sheet', []],
        ['finance.reports.control-account-summary', []],
        ['finance.opening-balances', []],
        ['finance.reports.vat-return.print', ['from' => '2026-12-01', 'to' => '2026-12-31']],
        ['finance.reports.trial-balance.print', ['from' => '2026-12-01', 'to' => '2026-12-31']],
        ['finance.reports.gl-enquiry.print', ['account_id' => ChartOfAccount::where('account_code', '1110')->value('account_id'), 'date_from' => '2026-12-01', 'date_to' => '2026-12-31']],
        ['finance.reports.profit-loss.print', ['from' => '2026-12-01', 'to' => '2026-12-31']],
        ['finance.reports.balance-sheet.print', ['as_of' => '2026-12-31']],
        ['finance.reports.control-account-summary.print', ['as_of' => '2026-12-31']],
        ['finance.supplier-ledger.pdf', ['type' => 'balance-summary']],
        ['finance.ap-ageing.print', ['as_of' => '2026-12-31']],
        ['finance.vouchers.print', ['journal' => $this->voucher->journal_id]],
    ];

    foreach ($routes as [$routeName, $params]) {
        $this->actingAs($this->admin)
            ->get(route($routeName, $params))
            ->assertOk();
    }
});

test('all finance create modals open cleanly without Livewire errors', function () {
    $modals = [
        [ChartOfAccountsManagement::class, 'openCreateModal', []],
        [JournalEntryManagement::class, 'openCreateModal', []],
        [CurrencyManagement::class, 'openCreateModal', []],
        [ExchangeRateManagement::class, 'openCreateModal', []],
        [SupplierBillManagement::class, 'openCreateModal', []],
        [BankAccountManagement::class, 'openCreateModal', []],
        [FiscalPeriodManagement::class, 'openCreateYearModal', []],
        [VoucherManagement::class, 'openCreateModal', ['CASH_PAYMENT']],
    ];

    foreach ($modals as [$componentClass, $method, $args]) {
        Livewire::actingAs($this->admin)
            ->test($componentClass)
            ->call($method, ...$args)
            ->assertHasNoErrors();
    }
});
