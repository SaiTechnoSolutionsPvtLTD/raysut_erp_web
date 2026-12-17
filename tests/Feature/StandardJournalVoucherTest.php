<?php

declare(strict_types=1);

use App\Livewire\Finance\StandardJournalVoucherManagement;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StandardJournalTemplate;
use App\Models\User;
use App\Services\StandardJournalTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-09 10:00:00');
    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');

    $this->branch = Branch::where('branch_code', 'BR-MCT')->first() ?? Branch::firstOrFail();
    $this->debitAccount = ChartOfAccount::where('is_group', false)
        ->where('is_active', true)
        ->orderBy('account_id')
        ->firstOrFail();
    $this->creditAccount = ChartOfAccount::where('is_group', false)
        ->where('is_active', true)
        ->where('account_id', '!=', $this->debitAccount->account_id)
        ->orderBy('account_id')
        ->firstOrFail();
});

test('standard journal vouchers screen enforces permissions and displays sidebar link', function () {
    $unauthorized = User::create([
        'username' => 'sjv_no_perm',
        'full_name' => 'Unauthorized User',
        'email' => 'sjv_unauth@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);

    $this->actingAs($unauthorized)
        ->getJson(route('finance.standard-journal-vouchers'))
        ->assertForbidden();

    $viewerRole = Role::firstOrCreate(['role_name' => 'SJV Viewer Only']);
    $viewPerm = Permission::where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->firstOrFail();
    $viewerRole->permissions()->sync([$viewPerm->permission_id]);

    $viewer = User::create([
        'username' => 'sjv_viewer',
        'full_name' => 'SJV Viewer',
        'email' => 'sjv_viewer@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $viewer->roles()->attach($viewerRole->role_id);
    $viewer->load('roles.permissions');

    $this->actingAs($viewer)
        ->get(route('finance.standard-journal-vouchers'))
        ->assertOk()
        ->assertSee('Standard Journal Vouchers');

    expect($viewer->can('viewAny', StandardJournalTemplate::class))->toBeTrue()
        ->and($viewer->can('create', StandardJournalTemplate::class))->toBeFalse();
});

test('template creation allows empty defaults, enforces balance when amounts are given, and records audit logs', function () {
    // 1. Create template without default amounts (valid)
    Livewire::actingAs($this->admin)
        ->test(StandardJournalVoucherManagement::class)
        ->call('openCreateTemplateModal')
        ->set('template_code', 'SJV-RENT')
        ->set('template_name', 'Monthly Rent Accrual')
        ->set('template_branch_id', (string) $this->branch->branch_id)
        ->set('template_narration', 'Accrue monthly office rent')
        ->set('templateLines', [
            [
                'account_id' => (string) $this->debitAccount->account_id,
                'side' => 'DEBIT',
                'currency_code' => 'OMR',
                'default_amount' => '',
                'narration' => 'Rent debit',
            ],
            [
                'account_id' => (string) $this->creditAccount->account_id,
                'side' => 'CREDIT',
                'currency_code' => 'OMR',
                'default_amount' => '',
                'narration' => 'Rent credit',
            ],
        ])
        ->call('saveTemplate')
        ->assertDispatched('notify', type: 'success');

    $template = StandardJournalTemplate::where('template_code', 'SJV-RENT')->first();
    expect($template)->not->toBeNull()
        ->and($template->lines()->count())->toBe(2)
        ->and($template->is_active)->toBeTrue();

    expect(
        AuditLog::where('record_table', 'standard_journal_templates')
            ->where('record_id', $template->template_id)
            ->where('action', 'CREATE')
            ->exists()
    )->toBeTrue();

    // 2. Reject template creation when default amounts are provided and unbalanced
    Livewire::actingAs($this->admin)
        ->test(StandardJournalVoucherManagement::class)
        ->call('openCreateTemplateModal')
        ->set('template_code', 'SJV-UNBAL')
        ->set('template_name', 'Unbalanced Default Template')
        ->set('templateLines', [
            [
                'account_id' => (string) $this->debitAccount->account_id,
                'side' => 'DEBIT',
                'currency_code' => 'OMR',
                'default_amount' => '150.000',
                'narration' => 'Debit 150',
            ],
            [
                'account_id' => (string) $this->creditAccount->account_id,
                'side' => 'CREDIT',
                'currency_code' => 'OMR',
                'default_amount' => '100.000',
                'narration' => 'Credit 100',
            ],
        ])
        ->call('saveTemplate')
        ->assertDispatched('notify', type: 'error');

    expect(StandardJournalTemplate::where('template_code', 'SJV-UNBAL')->exists())->toBeFalse();
});

test('posting from template creates balanced posted journal with SJV number linking back to template', function () {
    $service = app(StandardJournalTemplateService::class);
    $template = $service->saveTemplate(null, [
        'template_code' => 'SJV-UTIL',
        'template_name' => 'Utilities Monthly Accrual',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Monthly utilities accrual',
        'is_active' => true,
    ], [
        [
            'account_id' => $this->debitAccount->account_id,
            'side' => 'DEBIT',
            'currency_code' => 'OMR',
            'default_amount' => 250.000,
            'narration' => 'Utilities expense',
        ],
        [
            'account_id' => $this->creditAccount->account_id,
            'side' => 'CREDIT',
            'currency_code' => 'OMR',
            'default_amount' => 250.000,
            'narration' => 'Accrued payables',
        ],
    ], $this->admin->user_id);

    Livewire::actingAs($this->admin)
        ->test(StandardJournalVoucherManagement::class)
        ->call('openPostModal', $template->template_id)
        ->set('post_date', '2026-12-09')
        ->set('postLines.0.amount', '325.500')
        ->set('postLines.1.amount', '325.500')
        ->call('postFromTemplate')
        ->assertDispatched('notify', type: 'success');

    $journal = JournalEntry::where('source_type', 'SJV')
        ->where('source_id', $template->template_id)
        ->first();

    expect($journal)->not->toBeNull()
        ->and($journal->status)->toBe('POSTED')
        ->and($journal->journal_number)->toStartWith('SJV-')
        ->and((float) $journal->total_debit)->toBe(325.5)
        ->and((float) $journal->total_credit)->toBe(325.5)
        ->and($journal->lines()->count())->toBe(2);
});

test('posting unbalanced amounts from template is rejected and leaves no journal entry', function () {
    $service = app(StandardJournalTemplateService::class);
    $template = $service->saveTemplate(null, [
        'template_code' => 'SJV-CHK',
        'template_name' => 'Balance Check Template',
        'branch_id' => $this->branch->branch_id,
    ], [
        ['account_id' => $this->debitAccount->account_id, 'side' => 'DEBIT', 'currency_code' => 'OMR'],
        ['account_id' => $this->creditAccount->account_id, 'side' => 'CREDIT', 'currency_code' => 'OMR'],
    ], $this->admin->user_id);

    $beforeCount = JournalEntry::count();

    Livewire::actingAs($this->admin)
        ->test(StandardJournalVoucherManagement::class)
        ->call('openPostModal', $template->template_id)
        ->set('post_date', '2026-12-09')
        ->set('postLines.0.amount', '500.000')
        ->set('postLines.1.amount', '450.000')
        ->call('postFromTemplate')
        ->assertDispatched('notify', type: 'error');

    expect(JournalEntry::count())->toBe($beforeCount);
});

test('posting from template into a closed fiscal period is rejected', function () {
    $closedPeriod = FiscalPeriod::whereDate('start_date', '<=', '2026-11-15')
        ->whereDate('end_date', '>=', '2026-11-15')
        ->firstOrFail();
    $closedPeriod->update(['status' => 'CLOSED']);

    $service = app(StandardJournalTemplateService::class);
    $template = $service->saveTemplate(null, [
        'template_code' => 'SJV-CLSD',
        'template_name' => 'Closed Period Check',
        'branch_id' => $this->branch->branch_id,
    ], [
        ['account_id' => $this->debitAccount->account_id, 'side' => 'DEBIT', 'currency_code' => 'OMR'],
        ['account_id' => $this->creditAccount->account_id, 'side' => 'CREDIT', 'currency_code' => 'OMR'],
    ], $this->admin->user_id);

    $beforeCount = JournalEntry::count();

    expect(fn () => $service->postFromTemplate($template, [
        'journal_date' => '2026-11-15',
        'branch_id' => $this->branch->branch_id,
    ], [
        ['account_id' => $this->debitAccount->account_id, 'side' => 'DEBIT', 'currency_code' => 'OMR', 'amount' => 100.000],
        ['account_id' => $this->creditAccount->account_id, 'side' => 'CREDIT', 'currency_code' => 'OMR', 'amount' => 100.000],
    ], $this->admin->user_id))->toThrow(DomainException::class);

    expect(JournalEntry::count())->toBe($beforeCount);
});

test('used template cannot be deleted and must be deactivated instead while unused template can be deleted', function () {
    $service = app(StandardJournalTemplateService::class);

    $unused = $service->saveTemplate(null, [
        'template_code' => 'SJV-UNUSED',
        'template_name' => 'Unused Template',
        'branch_id' => $this->branch->branch_id,
    ], [
        ['account_id' => $this->debitAccount->account_id, 'side' => 'DEBIT', 'currency_code' => 'OMR'],
        ['account_id' => $this->creditAccount->account_id, 'side' => 'CREDIT', 'currency_code' => 'OMR'],
    ], $this->admin->user_id);

    $used = $service->saveTemplate(null, [
        'template_code' => 'SJV-USED',
        'template_name' => 'Used Template',
        'branch_id' => $this->branch->branch_id,
    ], [
        ['account_id' => $this->debitAccount->account_id, 'side' => 'DEBIT', 'currency_code' => 'OMR'],
        ['account_id' => $this->creditAccount->account_id, 'side' => 'CREDIT', 'currency_code' => 'OMR'],
    ], $this->admin->user_id);

    $service->postFromTemplate($used, [
        'journal_date' => '2026-12-09',
        'branch_id' => $this->branch->branch_id,
    ], [
        ['account_id' => $this->debitAccount->account_id, 'side' => 'DEBIT', 'currency_code' => 'OMR', 'amount' => 75.000],
        ['account_id' => $this->creditAccount->account_id, 'side' => 'CREDIT', 'currency_code' => 'OMR', 'amount' => 75.000],
    ], $this->admin->user_id);

    // Policy & service block deleting used template
    expect($this->admin->can('delete', $used))->toBeFalse()
        ->and($this->admin->can('delete', $unused))->toBeTrue();

    expect(fn () => $service->deleteTemplate($used))->toThrow(DomainException::class);
    expect(StandardJournalTemplate::find($used->template_id))->not->toBeNull();

    // Livewire notifies error and keeps used template
    Livewire::actingAs($this->admin)
        ->test(StandardJournalVoucherManagement::class)
        ->call('openDeleteModal', $used->template_id)
        ->assertSet('showDeleteModal', false)
        ->assertDispatched('notify', type: 'error');

    // Deactivate used template instead
    Livewire::actingAs($this->admin)
        ->test(StandardJournalVoucherManagement::class)
        ->call('openToggleModal', $used->template_id)
        ->call('confirmToggleActive')
        ->assertDispatched('notify', type: 'success');

    expect($used->fresh()->is_active)->toBeFalse();

    // Unused template deletes cleanly
    Livewire::actingAs($this->admin)
        ->test(StandardJournalVoucherManagement::class)
        ->call('openDeleteModal', $unused->template_id)
        ->assertSet('showDeleteModal', true)
        ->call('deleteTemplate')
        ->assertDispatched('notify', type: 'success');

    expect(StandardJournalTemplate::find($unused->template_id))->toBeNull();
});
