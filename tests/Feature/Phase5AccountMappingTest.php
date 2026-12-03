<?php

declare(strict_types=1);

use App\Livewire\Finance\AccountMappingSettings;
use App\Models\AccountMapping;
use App\Models\AccountType;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TaxAccountMapping;
use App\Models\TaxVatRate;
use App\Models\User;
use App\Services\AccountMappingService;
use App\Services\ExchangeGainLossService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->superAdmin = User::where('username', 'admin')->firstOrFail();
    $this->branch = Branch::where('branch_code', 'BR-MCT')->first() ?? Branch::firstOrFail();

    $this->noFinanceUser = User::firstOrCreate(['username' => 'no_finance_map_user'], [
        'full_name' => 'Branch Cashier Map',
        'email' => 'nofinance.map@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $cashierRole = Role::where('role_name', 'Cashier')->firstOrFail();
    $this->noFinanceUser->roles()->syncWithoutDetaching([$cashierRole->role_id]);
    $this->noFinanceUser->load('roles.permissions');
});

test('seeded Cash Over/Short account 5210 and all module mappings exist and resolve correctly', function () {
    $cashOverShort = ChartOfAccount::where('account_code', '5210')->first();
    expect($cashOverShort)->not->toBeNull();
    expect($cashOverShort->account_name)->toBe('Cash Over/Short');
    expect($cashOverShort->is_group)->toBeFalse();
    expect($cashOverShort->is_system)->toBeTrue();
    expect($cashOverShort->parent?->account_code)->toBe('5200');
    expect($cashOverShort->accountType?->type_code)->toBe('EXPENSE');

    $service = app(AccountMappingService::class);

    expect($service->account('RETAIL', 'SALES')->account_code)->toBe('4110');
    expect($service->account('RETAIL', 'CASH')->account_code)->toBe('1110');
    expect($service->account('RETAIL', 'BANK')->account_code)->toBe('1120');

    expect($service->account('GROCERY', 'SALES')->account_code)->toBe('4110');
    expect($service->account('GROCERY', 'RECEIVABLE')->account_code)->toBe('1130');
    expect($service->account('GROCERY', 'CASH')->account_code)->toBe('1110');
    expect($service->account('GROCERY', 'BANK')->account_code)->toBe('1120');

    expect(AccountMappingService::MODULES)->not->toHaveKey('HARBOR');
    expect(AccountMappingService::MODULES)->not->toHaveKey('ECOMMERCE');
    expect(AccountMappingService::MODULES['GROCERY']['keys'])->toBe(['SALES', 'RECEIVABLE', 'CASH', 'BANK']);
    expect(AccountMapping::where('module_code', 'HARBOR')->count())->toBe(0);
    expect(AccountMapping::where('module_code', 'ECOMMERCE')->count())->toBe(0);

    expect($service->normalizeModule('HARBOR'))->toBe('WHOLESALE');
    expect($service->normalizeModule('harbor'))->toBe('WHOLESALE');
    expect($service->normalizeModule('ECOMMERCE'))->toBe('GROCERY');
    expect($service->normalizeModule('ecommerce'))->toBe('GROCERY');
    expect($service->normalizeModule('WHOLESALE'))->toBe('WHOLESALE');

    expect($service->account('WHOLESALE', 'RECEIVABLE')->account_code)->toBe('1130');
    expect($service->account('HARBOR', 'RECEIVABLE')->account_code)->toBe('1130');
    expect($service->account('ECOMMERCE', 'RECEIVABLE')->account_code)->toBe('1130');

    expect($service->account('PURCHASE', 'INVENTORY')->account_code)->toBe('1140');
    expect($service->account('PURCHASE', 'PAYABLE')->account_code)->toBe('2110');
    expect($service->account('PURCHASE', 'IMPORT_CHARGES_PAYABLE')->account_code)->toBe('2130');
    expect($service->account('PURCHASE', 'CASH')->account_code)->toBe('1110');
    expect($service->account('PURCHASE', 'BANK')->account_code)->toBe('1120');

    expect($service->account('GENERAL', 'EXCHANGE_GAIN_LOSS')->account_code)->toBe('4210');
    expect($service->account('GENERAL', 'CASH_OVER_SHORT')->account_code)->toBe('5210');
});

test('AccountMappingService throws for missing, inactive, or header accounts', function () {
    $service = app(AccountMappingService::class);

    // 1. Missing mapping
    AccountMapping::where('module_code', 'RETAIL')->where('mapping_key', 'SALES')->delete();
    $service->clearCache();

    expect(fn () => $service->account('RETAIL', 'SALES'))
        ->toThrow(DomainException::class, 'Account mapping missing for RETAIL / SALES');

    // 2. Inactive account
    $cash = ChartOfAccount::where('account_code', '1110')->firstOrFail();
    $cash->update(['is_active' => false]);
    $service->clearCache();

    expect(fn () => $service->account('RETAIL', 'CASH'))
        ->toThrow(DomainException::class, 'is inactive');

    $cash->update(['is_active' => true]);
    $service->clearCache();

    // 3. Header account
    $headerIncome = ChartOfAccount::where('account_code', '4100')->firstOrFail();
    AccountMapping::updateOrCreate(
        ['module_code' => 'RETAIL', 'mapping_key' => 'SALES'],
        ['account_id' => $headerIncome->account_id]
    );
    $service->clearCache();

    expect(fn () => $service->account('RETAIL', 'SALES'))
        ->toThrow(DomainException::class, 'header account');
});

test('AccountMappingSettings saves updated module mapping, clears cache, updates ExchangeGainLossService, and audits', function () {
    $expenseType = AccountType::where('type_code', 'EXPENSE')->firstOrFail();
    $expenseHeader = ChartOfAccount::where('account_code', '5200')->firstOrFail();

    $customFxAccount = ChartOfAccount::create([
        'account_code' => '5290',
        'account_name' => 'FX Differences Account',
        'account_type_id' => $expenseType->account_type_id,
        'parent_account_id' => $expenseHeader->account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    // Prime cache before update
    $mappingService = app(AccountMappingService::class);
    expect($mappingService->account('GENERAL', 'EXCHANGE_GAIN_LOSS')->account_code)->toBe('4210');

    Livewire::actingAs($this->superAdmin)
        ->test(AccountMappingSettings::class)
        ->set('moduleMappings.GENERAL.EXCHANGE_GAIN_LOSS', (string) $customFxAccount->account_id)
        ->call('saveModule', 'GENERAL')
        ->assertHasNoErrors()
        ->assertDispatched('notify', type: 'success');

    // Cache was cleared and resolved account changed
    expect($mappingService->account('GENERAL', 'EXCHANGE_GAIN_LOSS')->account_id)
        ->toBe($customFxAccount->account_id);

    // ExchangeGainLossService follows the updated mapping
    $fxLine = app(ExchangeGainLossService::class)->realizedLine(1.500);
    expect($fxLine['account_id'])->toBe($customFxAccount->account_id);

    // Audited via Auditable trait
    $audit = AuditLog::where('record_table', 'account_mappings')
        ->where('action', 'UPDATE')
        ->orderByDesc('audit_id')
        ->first();
    expect($audit)->not->toBeNull();
});

test('AccountMappingSettings rejects wrong account type and updates VAT rate mapping', function () {
    $cashAsset = ChartOfAccount::where('account_code', '1110')->firstOrFail();
    $salesIncome = ChartOfAccount::where('account_code', '4110')->firstOrFail();
    $liabilityType = AccountType::where('type_code', 'LIABILITY')->firstOrFail();
    $liabilityHeader = ChartOfAccount::where('account_code', '2100')->firstOrFail();

    $altVatLiability = ChartOfAccount::create([
        'account_code' => '2190',
        'account_name' => 'Alternative Output VAT Payable',
        'account_type_id' => $liabilityType->account_type_id,
        'parent_account_id' => $liabilityHeader->account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    // Assigning an ASSET account to SALES (must be INCOME) fails validation and does not overwrite 4110
    Livewire::actingAs($this->superAdmin)
        ->test(AccountMappingSettings::class)
        ->set('moduleMappings.RETAIL.SALES', (string) $cashAsset->account_id)
        ->call('saveModule', 'RETAIL')
        ->assertHasErrors(['moduleMappings.RETAIL.SALES'])
        ->assertDispatched('notify', type: 'error');

    expect(app(AccountMappingService::class)->account('RETAIL', 'SALES')->account_id)
        ->toBe($salesIncome->account_id);

    // Updating Output VAT account on VAT-STD succeeds
    $vatStd = TaxVatRate::where('tax_code', 'VAT-STD')->firstOrFail();

    Livewire::actingAs($this->superAdmin)
        ->test(AccountMappingSettings::class)
        ->set("taxMappings.{$vatStd->tax_rate_id}.output_account_id", (string) $altVatLiability->account_id)
        ->call('saveTaxMappings')
        ->assertHasNoErrors()
        ->assertDispatched('notify');

    $updatedTaxMap = TaxAccountMapping::where('tax_rate_id', $vatStd->tax_rate_id)->firstOrFail();
    expect($updatedTaxMap->output_account_id)->toBe($altVatLiability->account_id);
});

test('route returns 200 with sidebar link, blocks unauthorized users, and requires EDIT permission to save', function () {
    $response = $this->actingAs($this->superAdmin)->get(route('finance.account-mappings'));
    $response->assertOk();
    $response->assertSee('Account Mapping');
    $response->assertSee('Finance Setup');
    $response->assertSee('VAT rates');
    $response->assertDontSee('Harbor &amp; Vessel Supply', false);
    $response->assertDontSee('Harbor & Vessel Supply', false);
    $response->assertSee('Grocery &amp; E-Commerce', false);
    $response->assertSee('Grocery counter sales and e-commerce orders, customer receivables, cash and bank receipts');
    $response->assertDontSee('gateway bank clearing');
    $response->assertSee('Import Charges Payable');
    $response->assertSee('IMPORT_CHARGES_PAYABLE');

    $html = $response->getContent();
    expect($html)->not->toMatch('/<h2[^>]*>\s*E-Commerce\s*<\/h2>/')
        ->and($html)->not->toMatch('/<span[^>]*>\s*ECOMMERCE\s*<\/span>/');

    $this->actingAs($this->noFinanceUser)
        ->get(route('finance.account-mappings'))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($this->noFinanceUser)
        ->getJson(route('finance.account-mappings'))
        ->assertStatus(403);

    // User with VIEW only (no EDIT) can view page but gets 403 when trying to save
    $viewOnlyUser = User::firstOrCreate(['username' => 'finance_view_only_user'], [
        'full_name' => 'Finance Viewer',
        'email' => 'viewer.fin@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $viewerRole = Role::create([
        'role_name' => 'Finance Viewer Role',
        'description' => 'Read-only finance access',
    ]);
    $viewPerm = Permission::where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->firstOrFail();
    $viewerRole->permissions()->sync([$viewPerm->permission_id]);
    $viewOnlyUser->roles()->sync([$viewerRole->role_id]);
    $viewOnlyUser->load('roles.permissions');

    $this->actingAs($viewOnlyUser)
        ->get(route('finance.account-mappings'))
        ->assertOk();

    Livewire::actingAs($viewOnlyUser)
        ->test(AccountMappingSettings::class)
        ->call('saveModule', 'RETAIL')
        ->assertForbidden();
});

test('remove_harbor_from_account_mappings migration removes legacy HARBOR rows without affecting WHOLESALE', function () {
    $salesId = ChartOfAccount::where('account_code', '4110')->firstOrFail()->account_id;

    AccountMapping::create([
        'module_code' => 'HARBOR',
        'mapping_key' => 'SALES',
        'account_id' => $salesId,
    ]);

    expect(AccountMapping::where('module_code', 'HARBOR')->count())->toBe(1);

    $migration = require database_path('migrations/2026_12_03_000001_remove_harbor_from_account_mappings.php');
    $migration->up();

    expect(AccountMapping::where('module_code', 'HARBOR')->count())->toBe(0)
        ->and(AccountMapping::where('module_code', 'WHOLESALE')->count())->toBe(4);
});

test('merge_ecommerce_into_grocery_mappings migration copies ECOMMERCE receivable and deletes all ECOMMERCE rows', function () {
    $arBase = ChartOfAccount::where('account_code', '1130')->firstOrFail();
    $salesId = ChartOfAccount::where('account_code', '4110')->firstOrFail()->account_id;

    $customAr = ChartOfAccount::create([
        'account_code' => '1137',
        'account_name' => 'Legacy E-Commerce AR',
        'account_type_id' => $arBase->account_type_id,
        'account_group_id' => $arBase->account_group_id,
        'parent_account_id' => $arBase->parent_account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    AccountMapping::where('module_code', 'GROCERY')->where('mapping_key', 'RECEIVABLE')->delete();

    AccountMapping::create([
        'module_code' => 'ECOMMERCE',
        'mapping_key' => 'RECEIVABLE',
        'account_id' => $customAr->account_id,
    ]);
    AccountMapping::create([
        'module_code' => 'ECOMMERCE',
        'mapping_key' => 'SALES',
        'account_id' => $salesId,
    ]);

    $migration = require database_path('migrations/2026_12_03_000003_merge_ecommerce_into_grocery_mappings.php');
    $migration->up();

    $groceryReceivable = AccountMapping::where('module_code', 'GROCERY')
        ->where('mapping_key', 'RECEIVABLE')
        ->first();

    expect($groceryReceivable)->not->toBeNull()
        ->and((int) $groceryReceivable->account_id)->toBe((int) $customAr->account_id)
        ->and(AccountMapping::where('module_code', 'ECOMMERCE')->count())->toBe(0)
        ->and(AccountMapping::where('module_code', 'GROCERY')->count())->toBe(4);
});
