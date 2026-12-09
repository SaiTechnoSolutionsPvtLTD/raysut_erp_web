<?php

declare(strict_types=1);

use App\Livewire\Finance\FiscalPeriodManagement;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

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

function createFinanceUserWithPermissions(Branch $branch, string $username, array $actionCodes): User
{
    $role = Role::create(['role_name' => 'FP Role ' . $username]);
    $permIds = Permission::where('module_name', 'Finance — Core Accounting')
        ->whereIn('action_code', $actionCodes)
        ->pluck('permission_id')
        ->all();
    $role->permissions()->sync($permIds);

    $user = User::create([
        'username' => $username,
        'full_name' => 'Test ' . $username,
        'email' => $username . '@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $branch->branch_id,
        'is_active' => true,
    ]);
    $user->roles()->attach($role->role_id);
    $user->load('roles.permissions');

    return $user;
}

test('permissions enforce VIEW to open, EDIT to close, APPROVE to reopen, and CREATE to create fiscal year', function () {
    $noPerm = User::create([
        'username' => 'fp_no_perm',
        'full_name' => 'No Perm',
        'email' => 'fp_noperm@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);

    $this->actingAs($noPerm)
        ->getJson(route('finance.fiscal-periods'))
        ->assertForbidden();

    Livewire::actingAs($noPerm)
        ->test(FiscalPeriodManagement::class)
        ->assertForbidden();

    $viewer = createFinanceUserWithPermissions($this->branch, 'fp_viewer', ['VIEW']);
    $decPeriod = FiscalPeriod::where('period_name', 'December 2026')->firstOrFail();

    $this->actingAs($viewer)
        ->get(route('finance.fiscal-periods'))
        ->assertOk()
        ->assertSee('Fiscal Periods')
        ->assertSee('December 2026');

    Livewire::actingAs($viewer)
        ->test(FiscalPeriodManagement::class)
        ->call('closePeriod', $decPeriod->fiscal_period_id)
        ->assertForbidden();

    Livewire::actingAs($viewer)
        ->test(FiscalPeriodManagement::class)
        ->call('openCreateYearModal')
        ->assertForbidden();

    $editor = createFinanceUserWithPermissions($this->branch, 'fp_editor', ['VIEW', 'EDIT']);
    Livewire::actingAs($editor)
        ->test(FiscalPeriodManagement::class)
        ->call('closePeriod', $decPeriod->fiscal_period_id)
        ->assertHasNoErrors();

    expect($decPeriod->fresh()->status)->toBe('CLOSED');

    // EDIT without APPROVE cannot reopen
    Livewire::actingAs($editor)
        ->test(FiscalPeriodManagement::class)
        ->call('openReopenModal', $decPeriod->fiscal_period_id)
        ->assertForbidden();

    // EDIT without CREATE cannot create fiscal year
    Livewire::actingAs($editor)
        ->test(FiscalPeriodManagement::class)
        ->set('newYear', '2029')
        ->call('createFiscalYear')
        ->assertForbidden();

    $approver = createFinanceUserWithPermissions($this->branch, 'fp_approver', ['VIEW', 'APPROVE']);
    Livewire::actingAs($approver)
        ->test(FiscalPeriodManagement::class)
        ->call('openReopenModal', $decPeriod->fiscal_period_id)
        ->set('reopenReason', 'Approved month-end adjustment')
        ->call('reopenPeriod')
        ->assertHasNoErrors();

    expect($decPeriod->fresh()->status)->toBe('OPEN');
});

test('close period is blocked with count when DRAFT journals exist in that period and succeeds once resolved', function () {
    $decPeriod = FiscalPeriod::where('period_name', 'December 2026')->firstOrFail();
    $journalService = app(JournalService::class);

    $draft = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Pending draft accrual',
    ], [
        ['account_id' => $this->accounts['5210'], 'currency_code' => 'OMR', 'debit' => 50.000, 'credit' => 0.0],
        ['account_id' => $this->accounts['1110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 50.000],
    ], $this->admin->user_id);

    Livewire::actingAs($this->admin)
        ->test(FiscalPeriodManagement::class)
        ->call('closePeriod', $decPeriod->fiscal_period_id)
        ->assertSee('Cannot close December 2026: 1 draft journal dated in this period must be posted or deleted first.')
        ->assertSet('actionError', 'Cannot close December 2026: 1 draft journal dated in this period must be posted or deleted first.');

    expect($decPeriod->fresh()->status)->toBe('OPEN');

    // Post the draft so zero drafts remain
    $journalService->post($draft, $this->admin->user_id);

    Livewire::actingAs($this->admin)
        ->test(FiscalPeriodManagement::class)
        ->call('closePeriod', $decPeriod->fiscal_period_id)
        ->assertHasNoErrors();

    expect($decPeriod->fresh()->status)->toBe('CLOSED');

    $audit = AuditLog::where('action', 'CLOSE_PERIOD')
        ->where('record_table', 'fiscal_periods')
        ->where('record_id', $decPeriod->fiscal_period_id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->module_name)->toBe('Finance — Core Accounting');
});

test('reopening a closed period requires a reason, writes an AuditLog, and allows posting again while closed blocks draft and post', function () {
    $decPeriod = FiscalPeriod::where('period_name', 'December 2026')->firstOrFail();
    $journalService = app(JournalService::class);

    // Create a draft while OPEN so we can also test post() against a closed period
    $preExistingDraft = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Pre-close draft',
    ], [
        ['account_id' => $this->accounts['5210'], 'currency_code' => 'OMR', 'debit' => 20.000, 'credit' => 0.0],
        ['account_id' => $this->accounts['1110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 20.000],
    ], $this->admin->user_id);

    $decPeriod->update(['status' => 'CLOSED']);

    // Both draft creation and posting in CLOSED period are rejected
    expect(fn () => $journalService->createDraft([
        'journal_date' => '2026-12-10',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Closed month attempt',
    ], [
        ['account_id' => $this->accounts['5210'], 'currency_code' => 'OMR', 'debit' => 10.000, 'credit' => 0.0],
        ['account_id' => $this->accounts['1110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 10.000],
    ], $this->admin->user_id))->toThrow(DomainException::class, 'CLOSED');

    expect(fn () => $journalService->post($preExistingDraft->fresh(), $this->admin->user_id))
        ->toThrow(DomainException::class, 'CLOSED');

    // Date outside all configured periods is also rejected
    expect(fn () => $journalService->createDraft([
        'journal_date' => '2035-06-15',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Unconfigured year',
    ], [
        ['account_id' => $this->accounts['5210'], 'currency_code' => 'OMR', 'debit' => 10.000, 'credit' => 0.0],
        ['account_id' => $this->accounts['1110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 10.000],
    ], $this->admin->user_id))->toThrow(DomainException::class, 'No open fiscal period found');

    // Reopen without reason fails validation
    $comp = Livewire::actingAs($this->admin)
        ->test(FiscalPeriodManagement::class)
        ->call('openReopenModal', $decPeriod->fiscal_period_id)
        ->set('reopenReason', '   ')
        ->call('reopenPeriod')
        ->assertHasErrors(['reopenReason']);

    expect($decPeriod->fresh()->status)->toBe('CLOSED');

    // Reopen with reason succeeds and writes AuditLog with reason
    $comp->set('reopenReason', 'Need to post late customs invoice')
        ->call('reopenPeriod')
        ->assertHasNoErrors();

    expect($decPeriod->fresh()->status)->toBe('OPEN');

    $reopenAudit = AuditLog::where('action', 'REOPEN_PERIOD')
        ->where('record_table', 'fiscal_periods')
        ->where('record_id', $decPeriod->fiscal_period_id)
        ->first();

    expect($reopenAudit)->not->toBeNull()
        ->and($reopenAudit->details_json['reason'] ?? null)->toBe('Need to post late customs invoice');

    // Posting now succeeds after reopen
    $posted = $journalService->post($preExistingDraft->fresh(), $this->admin->user_id);
    expect($posted->status)->toBe('POSTED');
});

test('create fiscal year generates 12 monthly periods with first month OPEN, blocks duplicate year, and writes AuditLog', function () {
    Livewire::actingAs($this->admin)
        ->test(FiscalPeriodManagement::class)
        ->call('openCreateYearModal')
        ->set('newYear', '2028')
        ->call('createFiscalYear')
        ->assertHasNoErrors()
        ->assertSee('FY 2028')
        ->assertSee('January 2028')
        ->assertSee('December 2028');

    $fy2028 = FiscalYear::with('periods')->where('year_name', 'FY 2028')->firstOrFail();

    expect($fy2028->status)->toBe('OPEN')
        ->and($fy2028->periods)->toHaveCount(12)
        ->and($fy2028->periods->first()->period_name)->toBe('January 2028')
        ->and($fy2028->periods->first()->status)->toBe('OPEN')
        ->and($fy2028->periods->get(1)->period_name)->toBe('February 2028')
        ->and($fy2028->periods->get(1)->end_date->toDateString())->toBe('2028-02-29')
        ->and($fy2028->periods->slice(1)->every(fn (FiscalPeriod $p) => $p->status === 'CLOSED'))->toBeTrue();

    $createAudit = AuditLog::where('action', 'CREATE_FISCAL_YEAR')
        ->where('record_table', 'fiscal_years')
        ->where('record_id', $fy2028->fiscal_year_id)
        ->first();
    expect($createAudit)->not->toBeNull();

    // Duplicate fiscal year rejected
    Livewire::actingAs($this->admin)
        ->test(FiscalPeriodManagement::class)
        ->set('newYear', '2028')
        ->call('createFiscalYear')
        ->assertHasErrors(['newYear'])
        ->assertSee('already exists');
});

test('close period modal prompts confirmation before closing and allows canceling cleanly', function () {
    $decPeriod = FiscalPeriod::where('period_name', 'December 2026')->firstOrFail();

    $viewer = createFinanceUserWithPermissions($this->branch, 'fp_modal_viewer', ['VIEW']);
    Livewire::actingAs($viewer)
        ->test(FiscalPeriodManagement::class)
        ->call('openCloseModal', $decPeriod->fiscal_period_id)
        ->assertForbidden();

    // Open modal -> cancel leaves period OPEN
    Livewire::actingAs($this->admin)
        ->test(FiscalPeriodManagement::class)
        ->call('openCloseModal', $decPeriod->fiscal_period_id)
        ->assertSet('showCloseModal', true)
        ->assertSet('closingPeriodName', 'December 2026')
        ->call('closeCloseModal')
        ->assertSet('showCloseModal', false);

    expect($decPeriod->fresh()->status)->toBe('OPEN');

    // Open modal -> confirm closes period and closes modal
    Livewire::actingAs($this->admin)
        ->test(FiscalPeriodManagement::class)
        ->call('openCloseModal', $decPeriod->fiscal_period_id)
        ->call('closePeriod')
        ->assertSet('showCloseModal', false)
        ->assertHasNoErrors();

    expect($decPeriod->fresh()->status)->toBe('CLOSED');
});
