<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Role;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-01 10:00:00');
    $this->seed();
    $this->superAdmin = User::where('username', 'admin')->firstOrFail();
});

test('super admin sees accounts dashboard header, open period badge, kpis, rates strip and recent journals', function () {
    $branch = Branch::firstOrFail();
    $cashAccount = ChartOfAccount::where('account_code', '1110')->firstOrFail();
    $salesAccount = ChartOfAccount::where('account_code', '4110')->firstOrFail();

    $journalService = app(JournalService::class);

    $postedJournal = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $branch->branch_id,
        'narration' => 'Daily counter sales posting',
    ], [
        ['account_id' => $cashAccount->account_id, 'debit' => 125.500, 'credit' => 0],
        ['account_id' => $salesAccount->account_id, 'debit' => 0, 'credit' => 125.500],
    ], $this->superAdmin->user_id);

    $postedJournal = $journalService->post($postedJournal, $this->superAdmin->user_id);

    $draftJournal = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $branch->branch_id,
        'narration' => 'Pending adjustment accrual',
    ], [
        ['account_id' => $cashAccount->account_id, 'debit' => 50.000, 'credit' => 0],
        ['account_id' => $salesAccount->account_id, 'debit' => 0, 'credit' => 50.000],
    ], $this->superAdmin->user_id);

    expect($postedJournal->journal_number)->not->toBeEmpty();

    $response = $this->actingAs($this->superAdmin)
        ->get(route('finance.dashboard'));

    $response->assertStatus(200);
    $response->assertSee('Accounts Dashboard');
    $response->assertSee('General ledger overview in OMR');
    $response->assertSee('December 2026');
    $response->assertSee('Open for posting');
    $response->assertSee('Balanced');

    // Recent journals table entries
    $response->assertSee($postedJournal->journal_number);
    $response->assertSee('Daily counter sales posting');
    $response->assertSee('125.500');
    $response->assertSee('Draft #' . $draftJournal->journal_id);
    $response->assertSee('Pending adjustment accrual');
    $response->assertSee('50.000');

    // Exchange rates strip (seeded 01 Dec 2026 rates)
    $response->assertSee('GBP');
    $response->assertSee('0.490000');
    $response->assertSee('EUR');
    $response->assertSee('0.415000');
    $response->assertSee('USD');
    $response->assertSee('0.385000');
    $response->assertSee('01 Dec 2026');
});

test('accounts dashboard shows empty journal state when no journals exist', function () {
    $response = $this->actingAs($this->superAdmin)
        ->get(route('finance.dashboard'));

    $response->assertStatus(200);
    $response->assertSee('No journal entries yet');
    $response->assertSee('Balanced');
});

test('user without finance core accounting permission is forbidden from accounts dashboard', function () {
    $branch = Branch::firstOrFail();
    $branchAdminRole = Role::where('role_name', 'Branch Admin')->firstOrFail();

    $salesOnlyUser = User::firstOrCreate(['username' => 'sales_only_dashboard_user'], [
        'full_name' => 'Muscat Branch Administrator',
        'email' => 'salesonly.dash@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $branch->branch_id,
        'is_active' => true,
    ]);
    $salesOnlyUser->roles()->syncWithoutDetaching([$branchAdminRole->role_id]);
    $salesOnlyUser->branches()->syncWithoutDetaching([$branch->branch_id]);
    $salesOnlyUser->load('roles.permissions', 'branches');

    $this->actingAs($salesOnlyUser)
        ->get(route('finance.dashboard'))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($salesOnlyUser)
        ->getJson(route('finance.dashboard'))
        ->assertStatus(403);
});

test('accounts dashboard refresh action reloads data and dispatches success toast', function () {
    \Livewire\Livewire::actingAs($this->superAdmin)
        ->test(\App\Livewire\Finance\AccountsDashboard::class)
        ->assertSee('wire:click="refreshDashboard"', false)
        ->call('refreshDashboard')
        ->assertOk()
        ->assertDispatched('notify', type: 'success');
});
