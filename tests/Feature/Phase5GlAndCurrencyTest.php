<?php

use App\Livewire\Finance\ChartOfAccountsManagement;
use App\Livewire\Finance\ExchangeRateManagement;
use App\Models\AccountType;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\ExchangeRate;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\User;
use App\Services\CurrencyService;
use App\Services\JournalService;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->superAdmin = User::where('username', 'admin')->firstOrFail();

    $this->branch = Branch::where('branch_code', 'BR-MCT')->first()
        ?? Branch::firstOrFail();

    $this->noFinanceUser = User::firstOrCreate(['username' => 'no_finance_user'], [
        'full_name' => 'Branch Cashier User',
        'email' => 'nofinance@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $cashierRole = Role::where('role_name', 'Cashier')->firstOrFail();
    $this->noFinanceUser->roles()->syncWithoutDetaching([$cashierRole->role_id]);
    $this->noFinanceUser->load('roles.permissions');

    $this->cashAccount = ChartOfAccount::where('account_code', '1110')->firstOrFail();
    $this->salesAccount = ChartOfAccount::where('account_code', '4110')->firstOrFail();
    $this->headerAccount = ChartOfAccount::where('account_code', '1000')->firstOrFail();
});

test('1. chart of accounts creates account, rejects duplicate code, and blocks header account on journal line', function () {
    $assetType = AccountType::where('type_code', 'ASSET')->firstOrFail();

    // Create posting account
    Livewire::actingAs($this->superAdmin)
        ->test(ChartOfAccountsManagement::class)
        ->call('openCreateModal')
        ->set('account_code', '1188')
        ->set('account_name', 'Phase 5 Clearing Account')
        ->set('account_type_id', $assetType->account_type_id)
        ->set('is_group', false)
        ->set('is_active', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(ChartOfAccount::where('account_code', '1188')->exists())->toBeTrue();

    // Duplicate account_code rejected
    Livewire::actingAs($this->superAdmin)
        ->test(ChartOfAccountsManagement::class)
        ->call('openCreateModal')
        ->set('account_code', '1188')
        ->set('account_name', 'Duplicate Clearing')
        ->set('account_type_id', $assetType->account_type_id)
        ->call('save')
        ->assertHasErrors(['account_code']);

    // Header account cannot be used on a journal line
    $journalService = app(JournalService::class);
    expect(fn () => $journalService->createDraft([
        'journal_date' => '2026-07-10',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Header line attempt',
    ], [
        ['account_id' => $this->headerAccount->account_id, 'debit' => 50.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 50.000],
    ], $this->superAdmin->user_id))
        ->toThrow(DomainException::class, 'header group account');
});

test('2. balanced journal posts, gets journal number and status POSTED', function () {
    $journalService = app(JournalService::class);

    $draft = $journalService->createDraft([
        'journal_date' => '2026-07-15',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Balanced posting test',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 250.500, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 250.500],
    ], $this->superAdmin->user_id);

    $posted = $journalService->post($draft, $this->superAdmin->user_id);

    expect($posted->status)->toBe('POSTED');
    expect($posted->journal_number)->not->toBeNull();
    expect($posted->journal_number)->toStartWith('JV-');
});

test('3. unbalanced journal is blocked and nothing is saved', function () {
    $journalService = app(JournalService::class);
    $beforeCount = JournalEntry::count();
    $beforeLines = JournalLine::count();

    expect(fn () => $journalService->createDraft([
        'journal_date' => '2026-07-15',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Unbalanced test entry',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 100.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 90.000],
    ], $this->superAdmin->user_id))
        ->toThrow(DomainException::class, 'not balanced');

    expect(JournalEntry::count())->toBe($beforeCount);
    expect(JournalLine::count())->toBe($beforeLines);
});

test('4. posted journal cannot be edited or deleted', function () {
    $journalService = app(JournalService::class);

    $draft = $journalService->createDraft([
        'journal_date' => '2026-07-16',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Immutable posted entry',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 75.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 75.000],
    ], $this->superAdmin->user_id);

    $posted = $journalService->post($draft, $this->superAdmin->user_id);

    expect(fn () => $journalService->updateDraft($posted, [
        'journal_date' => '2026-07-17',
        'narration' => 'Tampered',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 75.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 75.000],
    ]))->toThrow(DomainException::class, 'Only draft journal entries can be edited');

    expect(fn () => $journalService->deleteDraft($posted))
        ->toThrow(DomainException::class, 'Only draft journal entries can be deleted');

    expect(JournalEntry::find($posted->journal_id))->not->toBeNull();
});

test('5. reversing a posted journal creates opposite entry, marks original REVERSED, and rejects second reversal', function () {
    $journalService = app(JournalService::class);

    $draft = $journalService->createDraft([
        'journal_date' => '2026-07-18',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Original entry to reverse',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 140.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 140.000],
    ], $this->superAdmin->user_id);

    $posted = $journalService->post($draft, $this->superAdmin->user_id);
    $reversal = $journalService->reverse($posted, $this->superAdmin->user_id, '2026-07-19', 'Mistaken entry');

    $posted->refresh();
    expect($posted->status)->toBe('REVERSED');
    expect($reversal->status)->toBe('POSTED');
    expect($reversal->reversed_of_journal_id)->toBe($posted->journal_id);

    $cashRevLine = $reversal->lines->firstWhere('account_id', $this->cashAccount->account_id);
    $salesRevLine = $reversal->lines->firstWhere('account_id', $this->salesAccount->account_id);
    expect((float) $cashRevLine->debit)->toBe(0.0);
    expect((float) $cashRevLine->credit)->toBe(140.000);
    expect((float) $salesRevLine->debit)->toBe(140.000);
    expect((float) $salesRevLine->credit)->toBe(0.0);

    // Second reversal rejected
    expect(fn () => $journalService->reverse($posted, $this->superAdmin->user_id))
        ->toThrow(DomainException::class);
});

test('6. journal dated in a CLOSED fiscal period is rejected', function () {
    $augustPeriod = FiscalPeriod::where('period_name', 'August 2026')->firstOrFail();
    $augustPeriod->update(['status' => 'CLOSED']);

    $journalService = app(JournalService::class);

    expect(fn () => $journalService->createDraft([
        'journal_date' => '2026-08-15',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Closed period entry',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 60.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 60.000],
    ], $this->superAdmin->user_id))
        ->toThrow(DomainException::class, 'No open fiscal period found');
});

test('7. general ledger calculates opening, running, and closing balances for DEBIT and CREDIT normal accounts and excludes DRAFT entries', function () {
    $journalService = app(JournalService::class);
    $ledgerService = app(LedgerService::class);

    // Before period (Sep)
    $j1 = $journalService->createDraft([
        'journal_date' => '2026-09-10',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Opening sale',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 200.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 200.000],
    ], $this->superAdmin->user_id);
    $journalService->post($j1, $this->superAdmin->user_id);

    // In period (Oct)
    $j2 = $journalService->createDraft([
        'journal_date' => '2026-10-05',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Oct receipt',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 80.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 80.000],
    ], $this->superAdmin->user_id);
    $journalService->post($j2, $this->superAdmin->user_id);

    $j3 = $journalService->createDraft([
        'journal_date' => '2026-10-12',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Oct refund',
    ], [
        ['account_id' => $this->salesAccount->account_id, 'debit' => 30.000, 'credit' => 0],
        ['account_id' => $this->cashAccount->account_id, 'debit' => 0, 'credit' => 30.000],
    ], $this->superAdmin->user_id);
    $journalService->post($j3, $this->superAdmin->user_id);

    // DRAFT in Oct (must be ignored)
    $journalService->createDraft([
        'journal_date' => '2026-10-20',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Draft ignored in GL',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 500.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 500.000],
    ], $this->superAdmin->user_id);

    // DEBIT-normal (Cash)
    $cashGl = $ledgerService->accountLedger($this->cashAccount->account_id, '2026-10-01', '2026-10-31');
    expect($cashGl['opening_balance'])->toBe(200.000);
    expect($cashGl['opening_side'])->toBe('Dr');
    expect($cashGl['lines'])->toHaveCount(2);
    expect($cashGl['lines'][0]['running_balance'])->toBe(280.000);
    expect($cashGl['lines'][1]['running_balance'])->toBe(250.000);
    expect($cashGl['closing_balance'])->toBe(250.000);
    expect($cashGl['closing_side'])->toBe('Dr');

    // CREDIT-normal (Sales)
    $salesGl = $ledgerService->accountLedger($this->salesAccount->account_id, '2026-10-01', '2026-10-31');
    expect($salesGl['opening_balance'])->toBe(200.000);
    expect($salesGl['opening_side'])->toBe('Cr');
    expect($salesGl['lines'])->toHaveCount(2);
    expect($salesGl['lines'][0]['running_balance'])->toBe(280.000);
    expect($salesGl['lines'][1]['running_balance'])->toBe(250.000);
    expect($salesGl['closing_balance'])->toBe(250.000);
    expect($salesGl['closing_side'])->toBe('Cr');
});

test('8. exchange rates: CurrencyService lookup, duplicate rejection, and ExchangeRateManagement CRUD & delete guard', function () {
    $currencyService = app(CurrencyService::class);

    // Base OMR always 1
    expect($currencyService->getRate('OMR', '2026-11-01'))->toBe(1.0);

    // Exact date (seeded 2026-12-01)
    expect($currencyService->getRate('USD', '2026-12-01'))->toBe(0.385);

    // Latest earlier rate when target date has no row
    expect($currencyService->getRate('USD', '2026-12-10'))->toBe(0.385);

    // Throws when no rate exists before date
    expect(fn () => $currencyService->getRate('USD', '2026-11-30'))
        ->toThrow(DomainException::class, 'No active exchange rate found');

    // Base OMR cannot be created via ExchangeRateManagement
    Livewire::actingAs($this->superAdmin)
        ->test(ExchangeRateManagement::class)
        ->call('openCreateModal')
        ->set('currency_code', 'OMR')
        ->set('rate_date', '2026-12-02')
        ->set('rate_to_base', '1.000000')
        ->call('save')
        ->assertHasErrors(['currency_code']);

    // Duplicate rate for same currency & date rejected with toast and validation error
    Livewire::actingAs($this->superAdmin)
        ->test(ExchangeRateManagement::class)
        ->call('openCreateModal')
        ->set('currency_code', 'USD')
        ->set('rate_date', '2026-12-01')
        ->set('rate_to_base', '0.386000')
        ->call('save')
        ->assertHasErrors(['rate_date'])
        ->assertDispatched('notify');

    // Create new rate on 2026-12-02
    Livewire::actingAs($this->superAdmin)
        ->test(ExchangeRateManagement::class)
        ->call('openCreateModal')
        ->set('currency_code', 'GBP')
        ->set('rate_date', '2026-12-02')
        ->set('rate_to_base', '0.495000')
        ->set('is_active', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('notify');

    $gbpRate = ExchangeRate::where('currency_code', 'GBP')
        ->whereDate('rate_date', '2026-12-02')
        ->firstOrFail();

    expect($currencyService->getRate('GBP', '2026-12-02'))->toBe(0.495);

    // Toggle status (deactivate -> getRate falls back to 2026-12-01 rate 0.490)
    Livewire::actingAs($this->superAdmin)
        ->test(ExchangeRateManagement::class)
        ->call('toggleStatus', $gbpRate->exchange_rate_id)
        ->assertDispatched('notify');

    expect($gbpRate->fresh()->is_active)->toBeFalse();
    expect($currencyService->getRate('GBP', '2026-12-02'))->toBe(0.490);

    // Delete guard: block when journal line exists with same currency_code + journal_date
    $period = FiscalPeriod::where('status', 'OPEN')
        ->whereDate('start_date', '<=', '2026-12-02')
        ->whereDate('end_date', '>=', '2026-12-02')
        ->firstOrFail();

    $entry = JournalEntry::create([
        'journal_number' => null,
        'journal_date' => '2026-12-02',
        'fiscal_period_id' => $period->fiscal_period_id,
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'GBP rate usage entry',
        'status' => 'DRAFT',
        'total_debit' => 49.500,
        'total_credit' => 49.500,
        'created_by' => $this->superAdmin->user_id,
    ]);

    JournalLine::create([
        'journal_id' => $entry->journal_id,
        'account_id' => $this->cashAccount->account_id,
        'currency_code' => 'GBP',
        'exchange_rate' => 0.495000,
        'foreign_debit' => 100.000,
        'debit' => 49.500,
        'credit' => 0,
    ]);

    Livewire::actingAs($this->superAdmin)
        ->test(ExchangeRateManagement::class)
        ->call('confirmDelete', $gbpRate->exchange_rate_id)
        ->assertSet('showDeleteModal', false)
        ->assertDispatched('notify');

    expect(ExchangeRate::find($gbpRate->exchange_rate_id))->not->toBeNull();

    // Unused rate (e.g. new EUR rate on 2026-12-03) CAN be deleted
    $unusedRate = ExchangeRate::create([
        'currency_code' => 'EUR',
        'rate_to_base' => 0.420000,
        'rate_date' => '2026-12-03',
        'source' => 'MANUAL',
        'is_active' => true,
    ]);

    Livewire::actingAs($this->superAdmin)
        ->test(ExchangeRateManagement::class)
        ->call('confirmDelete', $unusedRate->exchange_rate_id)
        ->assertSet('showDeleteModal', true)
        ->call('executeDelete')
        ->assertSet('showDeleteModal', false)
        ->assertDispatched('notify');

    expect(ExchangeRate::find($unusedRate->exchange_rate_id))->toBeNull();
});

test('9. smoke: all finance routes return 200 for Super Admin and 403/redirect without Finance permission', function () {
    $routes = [
        route('finance.chart-of-accounts'),
        route('finance.journal-entries'),
        route('finance.general-ledger'),
        route('finance.exchange-rates'),
    ];

    foreach ($routes as $url) {
        // Super Admin gets 200
        $this->actingAs($this->superAdmin)->get($url)->assertOk();

        // User without Finance — Core Accounting VIEW gets redirected on web and 403 on JSON
        $this->actingAs($this->noFinanceUser)->get($url)->assertRedirect(route('dashboard'));
        $this->actingAs($this->noFinanceUser)->getJson($url)->assertStatus(403);
    }
});
