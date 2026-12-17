<?php

namespace Tests\Feature;

use App\Livewire\Finance\ChartOfAccountsManagement;
use App\Models\AccountGroup;
use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\User;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceFoundationAndChartOfAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->superAdmin = User::where('username', 'admin')->first()
            ?? User::factory()->create(['full_name' => 'Super Admin', 'username' => 'admin']);

        $this->staffUser = User::factory()->create([
            'full_name' => 'Regular Staff',
            'username' => 'staff_user',
        ]);
    }

    public function test_account_types_seeded_correctly(): void
    {
        $types = AccountType::orderBy('sort_order')->get();
        $this->assertCount(5, $types);

        $codes = $types->pluck('type_code')->toArray();
        $this->assertEquals(['ASSET', 'LIABILITY', 'EQUITY', 'INCOME', 'EXPENSE'], $codes);

        $asset = AccountType::where('type_code', 'ASSET')->first();
        $this->assertTrue($asset->isDebitNormal());
        $this->assertFalse($asset->isCreditNormal());

        $liability = AccountType::where('type_code', 'LIABILITY')->first();
        $this->assertTrue($liability->isCreditNormal());
        $this->assertFalse($liability->isDebitNormal());
    }

    public function test_fiscal_years_and_periods_seeded_correctly(): void
    {
        $fy = FiscalYear::where('year_name', 'FY 2026')->first();
        $this->assertNotNull($fy);
        $this->assertEquals('OPEN', $fy->status);
        $this->assertEquals('2026-01-01', $fy->start_date->format('Y-m-d'));
        $this->assertEquals('2026-12-31', $fy->end_date->format('Y-m-d'));

        $periods = $fy->periods;
        $this->assertCount(12, $periods);
        $this->assertEquals('January 2026', $periods->first()->period_name);
        $this->assertEquals('December 2026', $periods->last()->period_name);
        $this->assertEquals('OPEN', $periods->first()->status);
    }

    public function test_starter_chart_of_accounts_contains_all_required_accounts(): void
    {
        $requiredPostingCodes = [
            '1110' => 'Cash on Hand',
            '1120' => 'Bank Accounts',
            '1130' => 'Accounts Receivable',
            '1140' => 'Inventory Asset',
            '1150' => 'Input VAT (Tax Paid on Purchases)',
            '2110' => 'Accounts Payable',
            '2120' => 'Output VAT (Tax Collected on Sales)',
            '3110' => 'Retained Earnings',
            '4110' => 'Sales Revenue',
            '4210' => 'Exchange Gain/Loss',
            '5110' => 'Cost of Goods Sold',
            '5210' => 'Cash Over/Short',
        ];

        foreach ($requiredPostingCodes as $code => $name) {
            $account = ChartOfAccount::where('account_code', $code)->first();
            $this->assertNotNull($account, "Expected account code {$code} to exist in starter chart of accounts.");
            $this->assertFalse((bool) $account->is_group, "Account {$code} should be a posting account.");
        }

        // Header accounts for 5 types
        $headerCodes = ['1000', '2000', '3000', '4000', '5000', '5200'];
        foreach ($headerCodes as $code) {
            $header = ChartOfAccount::where('account_code', $code)->first();
            $this->assertNotNull($header, "Expected root header account {$code} to exist.");
            $this->assertTrue((bool) $header->is_group, "Account {$code} should be a header account.");
        }
    }

    public function test_route_accessible_by_super_admin_and_shows_sidebar(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('finance.chart-of-accounts'));
        $response->assertOk();
        $response->assertSee('Chart of Accounts');
        $response->assertSee('General Ledger');
    }

    public function test_route_denied_for_user_without_permission(): void
    {
        // Standard browser request redirects to dashboard with access restricted warning
        $response = $this->actingAs($this->staffUser)->get(route('finance.chart-of-accounts'));
        $response->assertRedirect(route('dashboard'));

        // JSON / API request receives 403 Forbidden
        $jsonResponse = $this->actingAs($this->staffUser)->getJson(route('finance.chart-of-accounts'));
        $jsonResponse->assertForbidden();
    }

    public function test_create_account_via_livewire(): void
    {
        $assetType = AccountType::where('type_code', 'ASSET')->first();
        $parentHeader = ChartOfAccount::where('account_code', '1100')->first();

        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('openCreateModal')
            ->set('account_code', '1199')
            ->set('account_name', 'Petty Cash Testing')
            ->set('account_type_id', $assetType->account_type_id)
            ->set('parent_account_id', $parentHeader?->account_id)
            ->set('is_group', false)
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showModal', false);

        $this->assertDatabaseHas('chart_of_accounts', [
            'account_code' => '1199',
            'account_name' => 'Petty Cash Testing',
            'is_group' => false,
            'is_system' => false,
        ]);
    }

    public function test_validation_rejects_duplicate_account_code(): void
    {
        $assetType = AccountType::where('type_code', 'ASSET')->first();

        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('openCreateModal')
            ->set('account_code', '1110') // Already exists
            ->set('account_name', 'Duplicate Cash')
            ->set('account_type_id', $assetType->account_type_id)
            ->call('save')
            ->assertHasErrors(['account_code']);
    }

    public function test_validation_rejects_parent_account_from_different_type(): void
    {
        $liabilityType = AccountType::where('type_code', 'LIABILITY')->first();
        $assetHeader = ChartOfAccount::where('account_code', '1000')->first(); // ASSET

        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('openCreateModal')
            ->set('account_code', '2999')
            ->set('account_name', 'Invalid Cross Type')
            ->set('account_type_id', $liabilityType->account_type_id)
            ->set('parent_account_id', $assetHeader->account_id) // Different type!
            ->call('save')
            ->assertHasErrors(['parent_account_id']);
    }

    public function test_system_account_code_cannot_be_changed_on_edit(): void
    {
        $cash = ChartOfAccount::where('account_code', '1110')->first();
        $this->assertTrue((bool) $cash->is_system);

        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('openEditModal', $cash->account_id)
            ->set('account_code', '9999') // Attempt to change
            ->set('account_name', 'Main Petty Cash Renamed')
            ->call('save')
            ->assertHasNoErrors();

        $cash->refresh();
        $this->assertEquals('1110', $cash->account_code, 'System account code must remain 1110.');
        $this->assertEquals('Main Petty Cash Renamed', $cash->account_name);
    }

    public function test_system_account_cannot_be_deleted(): void
    {
        $cash = ChartOfAccount::where('account_code', '1110')->first();

        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('confirmDelete', $cash->account_id)
            ->assertSet('showDeleteModal', false);

        $this->assertDatabaseHas('chart_of_accounts', ['account_code' => '1110']);
    }

    public function test_parent_account_with_children_cannot_be_deleted(): void
    {
        $header = ChartOfAccount::where('account_code', '1100')->first();
        $this->assertTrue($header->children()->count() > 0);

        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('confirmDelete', $header->account_id)
            ->assertSet('showDeleteModal', false);

        $this->assertDatabaseHas('chart_of_accounts', ['account_code' => '1100']);
    }

    public function test_non_system_leaf_account_can_be_deleted(): void
    {
        $assetType = AccountType::where('type_code', 'ASSET')->first();
        $tempAccount = ChartOfAccount::create([
            'account_code' => '1999',
            'account_name' => 'Temporary Asset',
            'account_type_id' => $assetType->account_type_id,
            'is_group' => false,
            'is_active' => true,
            'is_system' => false,
        ]);

        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('confirmDelete', $tempAccount->account_id)
            ->assertSet('showDeleteModal', true)
            ->call('executeDelete')
            ->assertSet('showDeleteModal', false);

        $this->assertDatabaseMissing('chart_of_accounts', ['account_code' => '1999']);
    }

    public function test_toggle_status_activates_and_deactivates_account(): void
    {
        $cash = ChartOfAccount::where('account_code', '1110')->first();
        $this->assertTrue((bool) $cash->is_active);

        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('toggleStatus', $cash->account_id);

        $cash->refresh();
        $this->assertFalse((bool) $cash->is_active);

        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('toggleStatus', $cash->account_id);

        $cash->refresh();
        $this->assertTrue((bool) $cash->is_active);
    }

    public function test_add_new_account_auto_generates_account_code_and_updates_by_type_parent_and_header(): void
    {
        $expenseType = AccountType::where('type_code', 'EXPENSE')->firstOrFail();
        $assetType = AccountType::where('type_code', 'ASSET')->firstOrFail();
        $assetRoot = ChartOfAccount::where('account_code', '1000')->firstOrFail();
        $currentAssets = ChartOfAccount::where('account_code', '1100')->firstOrFail();

        $component = Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('openCreateModal')
            ->assertSet('account_code', '1160')
            ->assertSee('Generated by the system.')
            ->set('account_type_id', $expenseType->account_type_id)
            ->assertSet('account_code', '5220')
            ->set('account_type_id', $assetType->account_type_id)
            ->assertSet('account_code', '1160')
            ->set('parent_account_id', $assetRoot->account_id)
            ->set('is_group', true)
            ->assertSet('account_code', '1200')
            ->set('is_group', false)
            ->set('parent_account_id', $currentAssets->account_id)
            ->assertSet('account_code', '1160')
            ->set('account_name', 'Auto Generated Petty Cash')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showModal', false);

        $this->assertDatabaseHas('chart_of_accounts', [
            'account_code' => '1160',
            'account_name' => 'Auto Generated Petty Cash',
            'is_group' => false,
        ]);

        // Opening again advances to next available code (1170)
        Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('openCreateModal')
            ->assertSet('account_code', '1170');
    }

    public function test_account_modal_uses_alpine_wire_set_for_type_and_kind_buttons_and_stays_open(): void
    {
        $expenseType = AccountType::where('type_code', 'EXPENSE')->firstOrFail();

        $component = Livewire::actingAs($this->superAdmin)
            ->test(ChartOfAccountsManagement::class)
            ->call('openCreateModal')
            ->assertSet('showModal', true);

        $html = $component->html();
        $modalStart = strpos($html, 'class="coa-dialog"');
        $this->assertNotFalse($modalStart);
        $modalHtml = substr($html, (int) $modalStart);

        $this->assertStringContainsString('@click="$wire.set(\'account_type_id\', ' . $expenseType->account_type_id . ')"', $modalHtml);
        $this->assertStringContainsString('@click="$wire.set(\'is_group\', false)"', $modalHtml);
        $this->assertStringContainsString('@click="$wire.set(\'is_group\', true)"', $modalHtml);
        $this->assertStringNotContainsString('wire:click="$set(', $modalHtml);

        $component
            ->set('account_type_id', $expenseType->account_type_id)
            ->assertSet('showModal', true)
            ->set('is_group', true)
            ->assertSet('showModal', true);
    }
}
