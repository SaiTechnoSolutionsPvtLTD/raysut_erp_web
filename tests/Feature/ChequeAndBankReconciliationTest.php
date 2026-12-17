<?php

declare(strict_types=1);

use App\Livewire\Finance\BankAccountManagement;
use App\Livewire\Finance\BankReconciliation as BankReconciliationComponent;
use App\Livewire\Finance\ChequeManagement;
use App\Livewire\Finance\VoucherManagement;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationItem;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Cheque;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeFinanceRoleUser(Branch $branch, string $username, array $actionCodes): User
{
    $role = Role::create(['role_name' => 'CheqRec ' . $username]);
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
    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');

    $fy = FiscalYear::firstOrCreate(
        ['year_name' => 'FY 2026'],
        ['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'OPEN']
    );
    FiscalPeriod::updateOrCreate(
        ['fiscal_year_id' => $fy->fiscal_year_id, 'period_name' => 'October 2026'],
        ['period_name' => 'October 2026', 'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'status' => 'CLOSED']
    );
    FiscalPeriod::updateOrCreate(
        ['fiscal_year_id' => $fy->fiscal_year_id, 'period_name' => 'December 2026'],
        ['period_name' => 'December 2026', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'OPEN']
    );

    $this->bankAccount = BankAccount::firstOrCreate(
        ['gl_account_id' => $this->accounts['1120']],
        [
            'bank_name' => 'Bank Muscat',
            'branch_name' => 'Ruwi Main',
            'account_no' => '0301-TEST-001',
            'iban' => 'OM230270301000000001',
            'currency_code' => 'OMR',
            'is_active' => true,
        ]
    );
});

test('bank payment voucher creates ISSUED PENDING cheque and rejects duplicate cheque number for same bank', function () {
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'BANK_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('payee_name', 'Muscat Logistics LLC')
        ->set('credit_account_id', (string) $this->accounts['1120'])
        ->set('cheque_no', 'CHQ-1001')
        ->set('cheque_date', '2026-12-05')
        ->set('lines', [['account_id' => (string) $this->accounts['5210'], 'amount' => '150.000', 'narration' => 'Freight charges']])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $voucher = JournalEntry::where('source_type', 'BANK_PAYMENT')->where('cheque_no', 'CHQ-1001')->firstOrFail();
    $cheque = Cheque::where('voucher_id', $voucher->journal_id)->firstOrFail();

    expect($cheque->direction)->toBe('ISSUED')
        ->and($cheque->status)->toBe('PENDING')
        ->and($cheque->cheque_no)->toBe('CHQ-1001')
        ->and($cheque->cheque_date->format('Y-m-d'))->toBe('2026-12-05')
        ->and($cheque->bank_account_id)->toBe($this->bankAccount->bank_account_id)
        ->and($cheque->party_name)->toBe('Muscat Logistics LLC')
        ->and((float) $cheque->amount)->toBe(150.000);

    // Second BANK_PAYMENT with duplicate cheque number on same bank is rejected and posts no voucher
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'BANK_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('payee_name', 'Another Payee')
        ->set('credit_account_id', (string) $this->accounts['1120'])
        ->set('cheque_no', 'CHQ-1001')
        ->set('cheque_date', '2026-12-06')
        ->set('lines', [['account_id' => (string) $this->accounts['5210'], 'amount' => '75.000', 'narration' => 'Duplicate attempt']])
        ->call('saveVoucher')
        ->assertHasErrors(['cheque_no']);

    expect(JournalEntry::where('cheque_no', 'CHQ-1001')->count())->toBe(1)
        ->and(Cheque::where('cheque_no', 'CHQ-1001')->count())->toBe(1);
});

test('ChequeManagement supports RECEIVED register, transition table, bounce/cancel reversal, and closed-month block', function () {
    // 1. Register RECEIVED cheque (no GL impact)
    $cmp = Livewire::actingAs($this->admin)
        ->test(ChequeManagement::class)
        ->assertSee('Received cheques are a register only; receipts by cheque are recorded through customer payments')
        ->call('openCreateModal')
        ->set('cheque_no', 'RCV-201')
        ->set('cheque_date', '2026-12-03')
        ->set('bank_name', 'NBO')
        ->set('party_name', 'Al Bustan Hotel')
        ->set('amount', '320.500')
        ->call('saveCheque')
        ->assertHasNoErrors();

    $rcv = Cheque::where('cheque_no', 'RCV-201')->firstOrFail();
    expect($rcv->direction)->toBe('RECEIVED')
        ->and($rcv->status)->toBe('PENDING')
        ->and(JournalEntry::count())->toBe(0);

    // Edit while PENDING succeeds
    $cmp->call('openEditModal', $rcv->cheque_id)
        ->set('amount', '325.000')
        ->call('saveCheque')
        ->assertHasNoErrors();
    expect((float) $rcv->fresh()->amount)->toBe(325.000);

    // Invalid transition: CLEAR a RECEIVED PENDING cheque before DEPOSIT fails
    $cmp->call('openTransitionModal', $rcv->cheque_id, 'CLEAR')
        ->assertHasErrors(['chequeAction']);
    expect($rcv->fresh()->status)->toBe('PENDING');

    // DEPOSIT RECEIVED cheque -> DEPOSITED, then edit is blocked
    $cmp->call('openTransitionModal', $rcv->cheque_id, 'DEPOSIT')
        ->set('transition_bank_account_id', (string) $this->bankAccount->bank_account_id)
        ->set('transition_date', '2026-12-04')
        ->call('executeTransition')
        ->assertHasNoErrors();
    expect($rcv->fresh()->status)->toBe('DEPOSITED')
        ->and($rcv->fresh()->deposited_on->format('Y-m-d'))->toBe('2026-12-04');

    $cmp->call('openEditModal', $rcv->cheque_id)
        ->assertHasErrors(['chequeAction']);

    // CLEAR DEPOSITED RECEIVED cheque -> CLEARED
    $cmp->call('openTransitionModal', $rcv->cheque_id, 'CLEAR')
        ->set('transition_date', '2026-12-06')
        ->call('executeTransition')
        ->assertHasNoErrors();
    expect($rcv->fresh()->status)->toBe('CLEARED')
        ->and($rcv->fresh()->cleared_on->format('Y-m-d'))->toBe('2026-12-06');

    // Re-bouncing a CLEARED cheque is rejected
    $cmp->call('openTransitionModal', $rcv->cheque_id, 'BOUNCE')
        ->assertHasErrors(['chequeAction']);

    // Create two ISSUED cheques via VoucherManagement to test BOUNCE & CANCEL & closed period guard
    foreach (['ISS-301', 'ISS-302'] as $no) {
        Livewire::actingAs($this->admin)
            ->test(VoucherManagement::class)
            ->call('openCreateModal', 'BANK_PAYMENT')
            ->set('voucher_date', '2026-12-03')
            ->set('branch_id', (string) $this->branch->branch_id)
            ->set('payee_name', 'Supplier ' . $no)
            ->set('credit_account_id', (string) $this->accounts['1120'])
            ->set('cheque_no', $no)
            ->set('lines', [['account_id' => (string) $this->accounts['5210'], 'amount' => '100.000', 'narration' => 'Expense ' . $no]])
            ->call('saveVoucher')
            ->assertHasNoErrors();
    }

    $issBounce = Cheque::where('cheque_no', 'ISS-301')->firstOrFail();
    $issCancel = Cheque::where('cheque_no', 'ISS-302')->firstOrFail();

    // DEPOSIT on ISSUED cheque is rejected
    $cmp->call('openTransitionModal', $issBounce->cheque_id, 'DEPOSIT')
        ->assertHasErrors(['chequeAction']);

    // BOUNCE into CLOSED October period is rejected and leaves both cheque & voucher untouched
    $cmp->call('openTransitionModal', $issBounce->cheque_id, 'BOUNCE')
        ->set('transition_date', '2026-10-15')
        ->set('transition_reason', 'Closed month test')
        ->call('executeTransition')
        ->assertHasErrors(['chequeAction']);

    expect($issBounce->fresh()->status)->toBe('PENDING')
        ->and($issBounce->voucher->fresh()->status)->toBe('POSTED');

    // BOUNCE into OPEN period reverses voucher and marks cheque BOUNCED
    $cmp->call('openTransitionModal', $issBounce->cheque_id, 'BOUNCE')
        ->set('transition_date', '2026-12-05')
        ->set('transition_reason', 'Insufficient funds on issuer account')
        ->call('executeTransition')
        ->assertHasNoErrors();

    expect($issBounce->fresh()->status)->toBe('BOUNCED')
        ->and($issBounce->voucher->fresh()->status)->toBe('REVERSED')
        ->and(JournalEntry::where('reversed_of_journal_id', $issBounce->voucher_id)->exists())->toBeTrue();

    // CANCEL ISSUED PENDING cheque reverses its voucher too
    $cmp->call('openTransitionModal', $issCancel->cheque_id, 'CANCEL')
        ->set('transition_reason', 'Replaced by bank transfer')
        ->call('executeTransition')
        ->assertHasNoErrors();

    expect($issCancel->fresh()->status)->toBe('CANCELLED')
        ->and($issCancel->voucher->fresh()->status)->toBe('REVERSED')
        ->and(AuditLog::where('action', 'CHEQUE_BOUNCE')->where('record_id', $issBounce->cheque_id)->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'CHEQUE_CANCEL')->where('record_id', $issCancel->cheque_id)->exists())->toBeTrue();
});

test('BankReconciliation computes live arithmetic and proof, blocks non-zero finalise, clears ISSUED cheques, locks items, and renders print', function () {
    $journalService = app(JournalService::class);
    $bankGlId = $this->accounts['1120'];
    $salesId = $this->accounts['4110'];
    $expId = $this->accounts['5210'];

    // Deposit A: +1000.000 (2026-12-01) -> will be ticked
    $depA = $journalService->post($journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Deposit A Customer Transfer',
    ], [
        ['account_id' => $bankGlId, 'debit' => 1000.000, 'credit' => 0.0],
        ['account_id' => $salesId, 'debit' => 0.0, 'credit' => 1000.000],
    ], $this->admin->user_id), $this->admin->user_id);

    // Deposit B: +400.000 (2026-12-02) -> unticked (Outstanding Deposit)
    $depB = $journalService->post($journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Deposit B Late Cheque',
    ], [
        ['account_id' => $bankGlId, 'debit' => 400.000, 'credit' => 0.0],
        ['account_id' => $salesId, 'debit' => 0.0, 'credit' => 400.000],
    ], $this->admin->user_id), $this->admin->user_id);

    // Issued Cheque Payment CHQ-2001: -250.000 -> will be ticked & cleared
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'BANK_PAYMENT')
        ->set('voucher_date', '2026-12-02')
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('payee_name', 'Supplier Cleared')
        ->set('credit_account_id', (string) $bankGlId)
        ->set('cheque_no', 'CHQ-2001')
        ->set('lines', [['account_id' => (string) $expId, 'amount' => '250.000', 'narration' => 'Rent']])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    // Issued Cheque Payment CHQ-2002: -150.000 -> unticked (Unpresented Payment)
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'BANK_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', (string) $this->branch->branch_id)
        ->set('payee_name', 'Supplier Unpresented')
        ->set('credit_account_id', (string) $bankGlId)
        ->set('cheque_no', 'CHQ-2002')
        ->set('lines', [['account_id' => (string) $expId, 'amount' => '150.000', 'narration' => 'Maintenance']])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $chq2001 = Cheque::where('cheque_no', 'CHQ-2001')->firstOrFail();
    $chq2002 = Cheque::where('cheque_no', 'CHQ-2002')->firstOrFail();

    $depALineId = $depA->lines()->where('account_id', $bankGlId)->value('journal_line_id');
    $chq2001LineId = JournalEntry::findOrFail($chq2001->voucher_id)->lines()->where('account_id', $bankGlId)->value('journal_line_id');
    $depBLineId = $depB->lines()->where('account_id', $bankGlId)->value('journal_line_id');
    $chq2002LineId = JournalEntry::findOrFail($chq2002->voucher_id)->lines()->where('account_id', $bankGlId)->value('journal_line_id');

    // Save DRAFT with wrong statement balance (800.000) -> difference = +50.000 -> finalise blocked
    $recCmp = Livewire::actingAs($this->admin)
        ->test(BankReconciliationComponent::class)
        ->set('bank_account_id', (string) $this->bankAccount->bank_account_id)
        ->set('statement_date', '2026-12-03')
        ->set('statement_balance', '800.000')
        ->set('selectedLineIds', [$depALineId, $chq2001LineId])
        ->call('saveDraft')
        ->assertHasNoErrors()
        ->call('finalise')
        ->assertHasErrors(['reconciliation']);

    $draft = BankReconciliation::firstOrFail();
    expect($draft->status)->toBe('DRAFT')
        ->and((float) $draft->book_balance)->toBe(1000.000)
        ->and((float) $draft->cleared_balance)->toBe(750.000)
        ->and((float) $draft->difference)->toBe(50.000);

    // Correct statement_balance = 750.000 => difference = 0.000; adjusted = 750 + 400 - 150 = 1000 === book
    $recCmp->set('statement_balance', '750.000')
        ->assertViewHas('snapshot', function (array $s) {
            return abs((float) $s['book_balance'] - 1000.000) < 0.001
                && abs((float) $s['cleared_balance'] - 750.000) < 0.001
                && abs((float) $s['difference']) < 0.001
                && abs((float) $s['outstanding_deposits'] - 400.000) < 0.001
                && abs((float) $s['unpresented_payments'] - 150.000) < 0.001
                && abs((float) $s['adjusted_bank_balance'] - 1000.000) < 0.001;
        })
        ->call('finalise')
        ->assertHasNoErrors();

    expect($draft->fresh()->status)->toBe('FINAL')
        ->and((float) $draft->fresh()->difference)->toBe(0.000)
        ->and($chq2001->fresh()->status)->toBe('CLEARED')
        ->and($chq2001->fresh()->cleared_on->format('Y-m-d'))->toBe('2026-12-03')
        ->and($chq2002->fresh()->status)->toBe('PENDING');

    // Finalised reconciliation cannot be edited or deleted
    $recCmp->call('loadDraft', $draft->id)->assertHasErrors(['reconciliation']);
    $recCmp->call('deleteReconciliation', $draft->id)->assertHasErrors(['reconciliation']);
    expect(BankReconciliation::find($draft->id)->status)->toBe('FINAL');

    // Subsequent reconciliation excludes already-finalised lines and carries forward prior cleared = 750.000
    Livewire::actingAs($this->admin)
        ->test(BankReconciliationComponent::class)
        ->set('bank_account_id', (string) $this->bankAccount->bank_account_id)
        ->set('statement_date', '2026-12-05')
        ->set('statement_balance', '750.000')
        ->assertViewHas('snapshot', function (array $s) use ($depALineId, $chq2001LineId, $depBLineId, $chq2002LineId) {
            $ids = $s['unreconciled_lines']->pluck('journal_line_id')->all();

            return abs((float) $s['prior_cleared_balance'] - 750.000) < 0.001
                && ! in_array($depALineId, $ids, true)
                && ! in_array($chq2001LineId, $ids, true)
                && in_array($depBLineId, $ids, true)
                && in_array($chq2002LineId, $ids, true);
        });

    // DB unique constraint blocks duplicating a finalised journal_line_id in items
    $secondRec = BankReconciliation::create([
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'statement_date' => '2026-12-06',
        'statement_balance' => 750.000,
        'status' => 'DRAFT',
    ]);
    expect(fn () => BankReconciliationItem::create([
        'reconciliation_id' => $secondRec->id,
        'journal_line_id' => $depALineId,
        'finalised_journal_line_id' => $depALineId,
        'amount' => 1000.000,
    ]))->toThrow(QueryException::class);

    // Print statement renders HTTP 200 with header & proof amounts
    $this->actingAs($this->admin)
        ->get(route('finance.bank-reconciliation.print', $draft->id))
        ->assertOk()
        ->assertSee('VAT ID:')
        ->assertSee('1,000.000')
        ->assertSee('750.000')
        ->assertSee('400.000')
        ->assertSee('150.000');
});

test('permissions enforce VIEW, CREATE, EDIT, and APPROVE across cheques and bank reconciliation', function () {
    $rec = BankReconciliation::create([
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'statement_date' => '2026-12-03',
        'statement_balance' => 0.000,
        'status' => 'DRAFT',
    ]);

    $cheque = Cheque::create([
        'direction' => 'RECEIVED',
        'cheque_no' => 'PERM-01',
        'cheque_date' => '2026-12-03',
        'party_name' => 'Permission Test Party',
        'amount' => 50.000,
        'status' => 'PENDING',
    ]);

    $noPerm = User::create([
        'username' => 'chq_none',
        'full_name' => 'No Perm',
        'email' => 'chq_none@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $this->actingAs($noPerm)->getJson(route('finance.cheques'))->assertForbidden();
    $this->actingAs($noPerm)->getJson(route('finance.bank-reconciliation'))->assertForbidden();
    $this->actingAs($noPerm)->getJson(route('finance.bank-reconciliation.print', $rec->id))->assertForbidden();

    $viewer = makeFinanceRoleUser($this->branch, 'chq_view', ['VIEW']);
    $this->actingAs($viewer)->get(route('finance.cheques'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.bank-reconciliation'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.bank-reconciliation.print', $rec->id))->assertOk();

    Livewire::actingAs($viewer)->test(ChequeManagement::class)->call('openCreateModal')->assertForbidden();
    Livewire::actingAs($viewer)->test(BankReconciliationComponent::class)->call('saveDraft')->assertForbidden();
    Livewire::actingAs($viewer)->test(BankReconciliationComponent::class)->call('finalise')->assertForbidden();

    $creator = makeFinanceRoleUser($this->branch, 'chq_create', ['VIEW', 'CREATE']);
    Livewire::actingAs($creator)
        ->test(ChequeManagement::class)
        ->call('openCreateModal')
        ->set('cheque_no', 'PERM-02')
        ->set('cheque_date', '2026-12-03')
        ->set('party_name', 'Creator Party')
        ->set('amount', '25.000')
        ->call('saveCheque')
        ->assertHasNoErrors();
    Livewire::actingAs($creator)->test(ChequeManagement::class)->call('openTransitionModal', $cheque->cheque_id, 'DEPOSIT')->assertForbidden();
    Livewire::actingAs($creator)->test(BankReconciliationComponent::class)
        ->set('bank_account_id', (string) $this->bankAccount->bank_account_id)
        ->set('statement_date', '2026-12-03')
        ->set('statement_balance', '0.000')
        ->call('saveDraft')
        ->assertHasNoErrors()
        ->call('finalise')
        ->assertForbidden();

    $editor = makeFinanceRoleUser($this->branch, 'chq_edit', ['VIEW', 'EDIT']);
    Livewire::actingAs($editor)->test(ChequeManagement::class)->call('openTransitionModal', $cheque->cheque_id, 'BOUNCE')->assertForbidden();
    Livewire::actingAs($editor)->test(ChequeManagement::class)
        ->call('openTransitionModal', $cheque->cheque_id, 'DEPOSIT')
        ->set('transition_bank_account_id', (string) $this->bankAccount->bank_account_id)
        ->set('transition_date', '2026-12-03')
        ->call('executeTransition')
        ->assertHasNoErrors();
    Livewire::actingAs($editor)->test(BankReconciliationComponent::class)
        ->set('bank_account_id', (string) $this->bankAccount->bank_account_id)
        ->set('statement_date', '2026-12-03')
        ->set('statement_balance', '0.000')
        ->call('finalise')
        ->assertHasNoErrors();
});

test('Cheque Register View modal opens and displays cheque details', function () {
    $cheque = Cheque::create([
        'direction' => 'ISSUED',
        'cheque_no' => 'VIEW-CHQ-901',
        'cheque_date' => '2026-12-08',
        'bank_account_id' => $this->bankAccount->bank_account_id,
        'bank_name' => $this->bankAccount->bank_name,
        'party_name' => 'Muscat Inspection Party',
        'amount' => 450.250,
        'status' => 'PENDING',
        'printed_at' => '2026-12-08 10:15:00',
        'printed_by' => $this->admin->user_id,
        'print_count' => 1,
        'reason' => 'Approved advance payment',
        'notes' => 'Handed to supplier courier',
        'created_by' => $this->admin->user_id,
    ]);

    $viewer = makeFinanceRoleUser($this->branch, 'chq_view_modal', ['VIEW']);

    Livewire::actingAs($viewer)
        ->test(ChequeManagement::class)
        ->assertSee("openViewModal({$cheque->cheque_id})", false)
        ->call('openViewModal', $cheque->cheque_id)
        ->assertSet('showViewModal', true)
        ->assertSee('Cheque Details')
        ->assertSee('VIEW-CHQ-901')
        ->assertSee('Muscat Inspection Party')
        ->assertSee('450.250')
        ->assertSee('Approved advance payment')
        ->assertSee('Handed to supplier courier')
        ->assertSee($this->admin->full_name);
});

test('BankAccountManagement accepts digits, hyphens, and spaces (length 5 to 34), ignores current record on edit, and rejects duplicates per bank', function () {
    $baseGl = ChartOfAccount::findOrFail($this->accounts['1120']);
    $gl2 = ChartOfAccount::create([
        'account_code' => '1127',
        'account_name' => 'Second Bank GL Test',
        'account_type_id' => $baseGl->account_type_id,
        'parent_account_id' => $baseGl->parent_account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    // Edit existing bank account to hyphenated format, re-save same number (self-ignore), digits-only format, and space-separated format
    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->call('openEditModal', $this->bankAccount->bank_account_id)
        ->set('account_no', '0301-04551290-002')
        ->call('save')
        ->assertHasNoErrors()
        ->call('openEditModal', $this->bankAccount->bank_account_id)
        ->call('save')
        ->assertHasNoErrors()
        ->call('openEditModal', $this->bankAccount->bank_account_id)
        ->set('account_no', '0104 0400 452001')
        ->call('save')
        ->assertHasNoErrors()
        ->call('openEditModal', $this->bankAccount->bank_account_id)
        ->set('account_no', '01040400452001')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->bankAccount->fresh()->account_no)->toBe('01040400452001');

    // Invalid lengths / characters are rejected
    foreach (['1234', 'ABC-12345', '-----', str_repeat('1', 35)] as $invalidNo) {
        Livewire::actingAs($this->admin)
            ->test(BankAccountManagement::class)
            ->call('openCreateModal')
            ->set('bank_name', 'Bank Muscat')
            ->set('account_no', $invalidNo)
            ->set('currency_code', 'OMR')
            ->set('gl_account_id', (string) $gl2->account_id)
            ->call('save')
            ->assertHasErrors('account_no');
    }

    // Duplicate account_no on the same bank is rejected
    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->call('openCreateModal')
        ->set('bank_name', $this->bankAccount->bank_name)
        ->set('account_no', '01040400452001')
        ->set('currency_code', 'OMR')
        ->set('gl_account_id', (string) $gl2->account_id)
        ->call('save')
        ->assertHasErrors('account_no');

    // Same account_no on a different bank is allowed
    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->call('openCreateModal')
        ->set('bank_name', 'Bank Dhofar')
        ->set('account_no', '01040400452001')
        ->set('currency_code', 'OMR')
        ->set('gl_account_id', (string) $gl2->account_id)
        ->call('save')
        ->assertHasNoErrors();
});
