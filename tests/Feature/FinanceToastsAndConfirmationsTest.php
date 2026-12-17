<?php

declare(strict_types=1);

use App\Livewire\Finance\AccountMappingSettings;
use App\Livewire\Finance\BankAccountManagement;
use App\Livewire\Finance\BankReconciliation;
use App\Livewire\Finance\ChartOfAccountsManagement;
use App\Livewire\Finance\CurrencyManagement;
use App\Livewire\Finance\ExchangeRateManagement;
use App\Livewire\Finance\FiscalPeriodManagement;
use App\Livewire\Finance\JournalEntryManagement;
use App\Livewire\Finance\OpeningBalanceEntry;
use App\Livewire\Finance\VoucherManagement;
use App\Models\BankAccount;
use App\Models\BankReconciliation as BankReconciliationModel;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\FiscalPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->superAdmin = User::where('username', 'admin')->firstOrFail();
});

test('chart of accounts dispatches notify toast on submit, validation failure, and confirmed status toggle', function () {
    $cash = ChartOfAccount::where('account_code', '1110')->firstOrFail();

    Livewire::actingAs($this->superAdmin)
        ->test(ChartOfAccountsManagement::class)
        ->call('openCreateModal')
        ->set('account_name', '')
        ->call('save')
        ->assertHasErrors(['account_name'])
        ->assertDispatched('notify', type: 'error');

    Livewire::actingAs($this->superAdmin)
        ->test(ChartOfAccountsManagement::class)
        ->call('confirmToggleStatus', $cash->account_id)
        ->assertSet('showToggleStatusModal', true)
        ->call('executeToggleStatus')
        ->assertSet('showToggleStatusModal', false)
        ->assertDispatched('notify', type: 'success');

    $cash->refresh();
    expect((bool) $cash->is_active)->toBeFalse();
});

test('currency, exchange rate, and bank account modules use confirmation modals for status toggle and toast on validation error', function () {
    $usd = Currency::firstOrCreate(['currency_code' => 'USD'], [
        'currency_name' => 'US Dollar',
        'symbol' => '$',
        'decimal_places' => 2,
        'is_base' => false,
        'is_active' => true,
    ]);

    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('openCreateModal')
        ->set('currency_code', '')
        ->call('save')
        ->assertHasErrors(['currency_code'])
        ->assertDispatched('notify', type: 'error');

    Livewire::actingAs($this->superAdmin)
        ->test(CurrencyManagement::class)
        ->call('confirmToggleStatus', 'USD')
        ->assertSet('showToggleStatusModal', true)
        ->call('executeToggleStatus')
        ->assertSet('showToggleStatusModal', false)
        ->assertDispatched('notify', type: 'success');

    expect((bool) $usd->fresh()->is_active)->toBeFalse();

    $rate = ExchangeRate::create([
        'currency_code' => 'USD',
        'rate_date' => now()->format('Y-m-d'),
        'rate_to_base' => 0.385000,
        'source' => 'MANUAL',
        'is_active' => true,
    ]);

    Livewire::actingAs($this->superAdmin)
        ->test(ExchangeRateManagement::class)
        ->call('confirmToggleStatus', $rate->exchange_rate_id)
        ->assertSet('showToggleStatusModal', true)
        ->call('executeToggleStatus')
        ->assertSet('showToggleStatusModal', false)
        ->assertDispatched('notify', type: 'success');

    expect((bool) $rate->fresh()->is_active)->toBeFalse();

    $bankAsset = ChartOfAccount::where('account_code', '1120')->firstOrFail();
    $bank = BankAccount::create([
        'bank_name' => 'Test Confirm Bank',
        'account_no' => '9988776655',
        'currency_code' => 'OMR',
        'gl_account_id' => $bankAsset->account_id,
        'is_active' => true,
    ]);

    Livewire::actingAs($this->superAdmin)
        ->test(BankAccountManagement::class)
        ->call('confirmToggleStatus', $bank->bank_account_id)
        ->assertSet('showToggleStatusModal', true)
        ->call('executeToggleStatus')
        ->assertSet('showToggleStatusModal', false)
        ->assertDispatched('notify', type: 'success');

    expect((bool) $bank->fresh()->is_active)->toBeFalse();
});

test('voucher, opening balance, fiscal period, and bank reconciliation dispatch error toast on failed submits and render confirmations', function () {
    Livewire::actingAs($this->superAdmin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'CASH_PAYMENT')
        ->set('payee_name', '')
        ->call('saveVoucher')
        ->assertHasErrors(['payee_name'])
        ->assertDispatched('notify', type: 'error');

    Livewire::actingAs($this->superAdmin)
        ->test(OpeningBalanceEntry::class)
        ->call('postOpeningBalances')
        ->assertDispatched('notify', type: 'error')
        ->assertSee('ask(', false);

    $period = FiscalPeriod::where('status', 'OPEN')->first();
    if ($period) {
        Livewire::actingAs($this->superAdmin)
            ->test(FiscalPeriodManagement::class)
            ->call('openReopenModal', $period->fiscal_period_id)
            ->set('reopenReason', '')
            ->call('reopenPeriod')
            ->assertHasErrors(['reopenReason'])
            ->assertDispatched('notify', type: 'error');
    }

    $bankAsset = ChartOfAccount::where('account_code', '1120')->firstOrFail();
    $reconBank = BankAccount::first() ?? BankAccount::create([
        'bank_name' => 'Test Recon Bank',
        'account_no' => '1122334455',
        'currency_code' => 'OMR',
        'gl_account_id' => $bankAsset->account_id,
        'is_active' => true,
    ]);
    BankReconciliationModel::create([
        'bank_account_id' => $reconBank->bank_account_id,
        'statement_date' => now()->format('Y-m-d'),
        'statement_balance' => 0.000,
        'book_balance' => 0.000,
        'cleared_balance' => 0.000,
        'difference' => 0.000,
        'status' => 'DRAFT',
        'created_by' => $this->superAdmin->user_id,
    ]);

    Livewire::actingAs($this->superAdmin)
        ->test(BankReconciliation::class)
        ->assertSee('confirmDeleteDraft', false)
        ->set('bank_account_id', '')
        ->call('saveDraft')
        ->assertDispatched('notify', type: 'error');

    Livewire::actingAs($this->superAdmin)
        ->test(AccountMappingSettings::class)
        ->assertSee('Save Mappings', false)
        ->assertSee('Save VAT Mappings', false);

    Livewire::actingAs($this->superAdmin)
        ->test(JournalEntryManagement::class)
        ->call('openCreateModal')
        ->assertSee('Save draft journal entry?', false);
});
