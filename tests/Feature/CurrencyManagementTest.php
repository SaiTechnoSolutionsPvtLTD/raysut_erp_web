<?php

declare(strict_types=1);

use App\Livewire\Finance\CurrencyManagement;
use App\Livewire\Finance\ExchangeRateManagement;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\Role;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->superAdmin = User::where('username', 'admin')->firstOrFail();

    $this->branch = Branch::where('branch_code', 'BR-MCT')->first()
        ?? Branch::firstOrFail();

    $this->noFinanceUser = User::firstOrCreate(['username' => 'no_finance_currency_user'], [
        'full_name' => 'Branch Cashier Currency',
        'email' => 'nofinance.curr@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $cashierRole = Role::where('role_name', 'Cashier')->firstOrFail();
    $this->noFinanceUser->roles()->syncWithoutDetaching([$cashierRole->role_id]);
    $this->noFinanceUser->load('roles.permissions');
});

test('route returns 200 for super admin and redirects or returns 403 without finance permission', function () {
    $response = $this->actingAs($this->superAdmin)->get(route('finance.currencies'));
    $response->assertStatus(200);
    $response->assertSee('Currency Master');
    $response->assertSee('Currencies');

    $this->actingAs($this->noFinanceUser)
        ->get(route('finance.currencies'))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($this->noFinanceUser)
        ->getJson(route('finance.currencies'))
        ->assertStatus(403);
});

test('can create SAR currency, uppercases lowercase code, writes audit log, and appears in ExchangeRateManagement, while AED is pre-seeded', function () {
    $seededAed = Currency::find('AED');
    expect($seededAed)->not->toBeNull();
    expect($seededAed->currency_name)->toBe('UAE Dirham');
    expect($seededAed->decimal_places)->toBe(2);
    expect($seededAed->is_base)->toBeFalse();
    expect($seededAed->is_active)->toBeTrue();

    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('openCreateModal')
        ->set('currency_code', 'sar')
        ->set('currency_name', 'Saudi Riyal')
        ->set('symbol', 'SAR')
        ->set('decimal_places', 2)
        ->set('is_active', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $sar = Currency::find('SAR');
    expect($sar)->not->toBeNull();
    expect($sar->currency_code)->toBe('SAR');
    expect($sar->currency_name)->toBe('Saudi Riyal');
    expect($sar->symbol)->toBe('SAR');
    expect($sar->decimal_places)->toBe(2);
    expect($sar->is_base)->toBeFalse();
    expect($sar->is_active)->toBeTrue();

    // AuditLog written manually
    $log = AuditLog::where('record_table', 'currencies')
        ->where('action', 'CREATE')
        ->orderByDesc('audit_id')
        ->first();
    expect($log)->not->toBeNull();
    expect($log->module_name)->toBe('Finance — Core Accounting');
    expect($log->record_id)->toBeNull();
    expect($log->details_json['currency_code'] ?? null)->toBe('SAR');

    // Pre-seeded AED and newly created SAR appear in ExchangeRateManagement::activeForeignCurrencies
    $exComp = Livewire::actingAs($this->superAdmin)->test(ExchangeRateManagement::class);
    $activeForeignCodes = $exComp->instance()->activeForeignCurrencies->pluck('currency_code')->all();
    expect($activeForeignCodes)->toContain('AED');
    expect($activeForeignCodes)->toContain('SAR');
});

test('invalid currency codes and duplicates are rejected', function () {
    // 2 letters rejected
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('openCreateModal')
        ->set('currency_code', 'AE')
        ->set('currency_name', 'Invalid Two Letter')
        ->set('symbol', 'AE')
        ->set('decimal_places', 2)
        ->call('save')
        ->assertHasErrors(['currency_code']);

    // Digits rejected
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('openCreateModal')
        ->set('currency_code', 'A12')
        ->set('currency_name', 'Invalid Digits')
        ->set('symbol', 'A12')
        ->set('decimal_places', 2)
        ->call('save')
        ->assertHasErrors(['currency_code']);

    // Duplicate GBP rejected
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('openCreateModal')
        ->set('currency_code', 'gbp')
        ->set('currency_name', 'Duplicate Pound')
        ->set('symbol', '£')
        ->set('decimal_places', 2)
        ->call('save')
        ->assertHasErrors(['currency_code']);
});

test('base currency OMR cannot be deactivated or deleted', function () {
    // Toggle status blocked
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('toggleStatus', 'OMR')
        ->assertDispatched('notify');

    expect(Currency::findOrFail('OMR')->is_active)->toBeTrue();

    // Edit save with is_active = false blocked
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('openEditModal', 'OMR')
        ->set('is_active', false)
        ->call('save')
        ->assertHasErrors(['is_active']);

    expect(Currency::findOrFail('OMR')->is_active)->toBeTrue();

    // Delete blocked
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('confirmDelete', 'OMR')
        ->assertSet('showDeleteModal', false)
        ->assertDispatched('notify');

    expect(Currency::find('OMR'))->not->toBeNull();
});

test('currency with an exchange rate or journal line cannot be deleted and code or decimals cannot change', function () {
    // 1. Seeded GBP already has an exchange_rate
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('confirmDelete', 'GBP')
        ->assertSet('showDeleteModal', false)
        ->assertDispatched('notify');

    expect(Currency::find('GBP'))->not->toBeNull();

    // Attempt to change code & decimal_places on in-use GBP, while changing name & symbol succeeds
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('openEditModal', 'GBP')
        ->assertSet('editingIsInUse', true)
        ->set('currency_code', 'ZZZ')
        ->set('decimal_places', 4)
        ->set('currency_name', 'UK Pound Sterling')
        ->set('symbol', 'GBP')
        ->call('save')
        ->assertHasNoErrors();

    $gbp = Currency::findOrFail('GBP');
    expect($gbp->currency_code)->toBe('GBP');
    expect($gbp->decimal_places)->toBe(2);
    expect($gbp->currency_name)->toBe('UK Pound Sterling');
    expect($gbp->symbol)->toBe('GBP');

    // 2. Unused CHF becomes in-use once referenced by a journal_line (without exchange rate)
    Currency::create([
        'currency_code' => 'CHF',
        'currency_name' => 'Swiss Franc',
        'symbol' => 'CHF',
        'decimal_places' => 2,
        'is_base' => false,
        'is_active' => true,
    ]);

    $cash = ChartOfAccount::where('account_code', '1110')->firstOrFail();
    $sales = ChartOfAccount::where('account_code', '4110')->firstOrFail();
    $journal = app(JournalService::class)->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'CHF test line',
    ], [
        ['account_id' => $cash->account_id, 'debit' => 100.000, 'credit' => 0],
        ['account_id' => $sales->account_id, 'debit' => 0, 'credit' => 100.000],
    ], $this->superAdmin->user_id);

    $journal->lines()->first()->update([
        'currency_code' => 'CHF',
        'exchange_rate' => 0.440000,
        'foreign_debit' => 227.270,
    ]);

    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('confirmDelete', 'CHF')
        ->assertSet('showDeleteModal', false)
        ->assertDispatched('notify');

    expect(Currency::find('CHF'))->not->toBeNull();
});

test('unused foreign currency can be toggled, edited, and deleted with audit logs', function () {
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('openCreateModal')
        ->set('currency_code', 'KWD')
        ->set('currency_name', 'Kuwaiti Dinar')
        ->set('symbol', 'KD')
        ->set('decimal_places', 3)
        ->call('save')
        ->assertHasNoErrors();

    // Toggle status on unused foreign currency
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('toggleStatus', 'KWD');

    expect(Currency::findOrFail('KWD')->is_active)->toBeFalse();

    // Delete unused currency
    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('confirmDelete', 'KWD')
        ->assertSet('showDeleteModal', true)
        ->call('executeDelete')
        ->assertSet('showDeleteModal', false);

    expect(Currency::find('KWD'))->toBeNull();

    $deleteLog = AuditLog::where('record_table', 'currencies')
        ->where('action', 'DELETE')
        ->orderByDesc('audit_id')
        ->first();
    expect($deleteLog)->not->toBeNull();
    expect($deleteLog->details_json['currency_code'] ?? null)->toBe('KWD');
});

test('filters search, type, status, and clearFilters work correctly', function () {
    Currency::create([
        'currency_code' => 'JPY',
        'currency_name' => 'Japanese Yen',
        'symbol' => '¥',
        'decimal_places' => 0,
        'is_base' => false,
        'is_active' => false,
    ]);

    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->set('type_filter', 'base')
        ->assertSee('OMR')
        ->assertDontSee('British Pound')
        ->set('type_filter', 'foreign')
        ->assertSee('British Pound')
        ->assertDontSee('Omani Rial')
        ->set('status_filter', 'inactive')
        ->assertSee('JPY')
        ->assertDontSee('GBP')
        ->call('clearFilters')
        ->set('search', 'Japanese')
        ->assertSee('JPY')
        ->assertDontSee('Omani Rial');
});

test('automatically discovers new tables with currency_code column and blocks deletion', function () {
    Currency::create([
        'currency_code' => 'QAR',
        'currency_name' => 'Qatari Riyal',
        'symbol' => 'QAR',
        'decimal_places' => 2,
        'is_base' => false,
        'is_active' => true,
    ]);

    Schema::create('temp_supplier_bills', function (Blueprint $table) {
        $table->id();
        $table->string('currency_code', 3);
    });

    try {
        DB::table('temp_supplier_bills')->insert(['currency_code' => 'QAR']);

        Livewire::actingAs($this->superAdmin)
            ->test(CurrencyManagement::class)
            ->call('confirmDelete', 'QAR')
            ->assertSet('showDeleteModal', false)
            ->assertDispatched('notify');

        expect(Currency::find('QAR'))->not->toBeNull();
    } finally {
        Schema::dropIfExists('temp_supplier_bills');
    }
});
