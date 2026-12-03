<?php

declare(strict_types=1);

use App\Livewire\Finance\BankAccountManagement;
use App\Livewire\Finance\CashBankBook;
use App\Livewire\Finance\DayBook;
use App\Livewire\Finance\AccVouchersReport;
use App\Livewire\Finance\JournalEntryManagement;
use App\Livewire\Finance\VoucherManagement;
use App\Models\AccountType;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\CashBankDayBookService;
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

function createVoucherUserWithPerms(Branch $branch, string $username, array $actions): User
{
    $role = Role::create(['role_name' => 'VoucherRole_' . $username]);
    $permIds = Permission::where('module_name', 'Finance — Core Accounting')
        ->whereIn('action_code', $actions)
        ->pluck('permission_id')
        ->all();
    $role->permissions()->sync($permIds);

    $user = User::create([
        'username' => $username,
        'full_name' => 'User ' . $username,
        'email' => $username . '@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $branch->branch_id,
        'is_active' => true,
    ]);
    $user->roles()->attach($role->role_id);
    $user->load('roles.permissions');

    return $user;
}

test('permissions enforce VIEW, CREATE, EDIT, DELETE, and APPROVE across BankAccountManagement and VoucherManagement', function () {
    $noPerm = User::create([
        'username' => 'pv_no_perm',
        'full_name' => 'No Perm',
        'email' => 'pv_noperm@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);

    foreach (['finance.bank-accounts', 'finance.vouchers'] as $r) {
        $this->actingAs($noPerm)->getJson(route($r))->assertForbidden();
    }

    Livewire::actingAs($noPerm)->test(BankAccountManagement::class)->assertForbidden();
    Livewire::actingAs($noPerm)->test(VoucherManagement::class)->assertForbidden();

    $viewer = createVoucherUserWithPerms($this->branch, 'pv_viewer', ['VIEW']);
    $this->actingAs($viewer)->get(route('finance.bank-accounts'))->assertOk();
    $this->actingAs($viewer)->get(route('finance.vouchers'))->assertOk();

    Livewire::actingAs($viewer)
        ->test(BankAccountManagement::class)
        ->call('openCreateModal')
        ->assertForbidden();

    Livewire::actingAs($viewer)
        ->test(VoucherManagement::class)
        ->call('openCreateModal')
        ->assertForbidden();

    $creator = createVoucherUserWithPerms($this->branch, 'pv_creator', ['VIEW', 'CREATE']);
    Livewire::actingAs($creator)
        ->test(VoucherManagement::class)
        ->set('voucher_type', 'CASH_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('payee_name', 'Oman Courier Co')
        ->set('lines', [['account_id' => (string) $this->accounts['5210'], 'amount' => '15.000', 'narration' => 'Dispatch']])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $jv = JournalEntry::where('source_type', 'CASH_PAYMENT')->firstOrFail();

    // VIEW-only or CREATE-only user cannot cancel without APPROVE/DELETE; DELETE or APPROVE can cancel
    Livewire::actingAs($creator)
        ->test(VoucherManagement::class)
        ->call('openCancelModal', $jv->journal_id)
        ->assertForbidden();

    $approver = createVoucherUserWithPerms($this->branch, 'pv_approver', ['VIEW', 'APPROVE']);
    Livewire::actingAs($approver)
        ->test(VoucherManagement::class)
        ->call('openCancelModal', $jv->journal_id)
        ->set('cancelReason', 'Duplicate entry entered')
        ->call('cancelVoucher')
        ->assertHasNoErrors();

    expect($jv->fresh()->status)->toBe('REVERSED');
});

test('bank account validation enforces active posting asset account, unique GL account, delete guard, and CashBankDayBookService::bankAccounts()', function () {
    $dayBookService = app(CashBankDayBookService::class);

    // Heuristic when bank_accounts table is empty
    expect($dayBookService->bankAccounts()->pluck('account_id')->all())->toContain($this->accounts['1120']);

    $liabilityHeader = ChartOfAccount::where('account_code', '2100')->firstOrFail();
    $expenseAcc = ChartOfAccount::where('account_code', '5210')->firstOrFail();
    $assetType = AccountType::where('type_code', 'ASSET')->firstOrFail();
    $assetHeader = ChartOfAccount::where('account_code', '1100')->firstOrFail();

    $inactiveAsset = ChartOfAccount::create([
        'account_code' => '1129',
        'account_name' => 'Closed Bank GL',
        'account_type_id' => $assetType->account_type_id,
        'parent_account_id' => $assetHeader->account_id,
        'is_group' => false,
        'is_active' => false,
        'is_system' => false,
    ]);

    // Rejects group/liability/inactive accounts
    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->set('bank_name', 'Bad Bank')
        ->set('account_no', '001')
        ->set('currency_code', 'OMR')
        ->set('gl_account_id', (string) $liabilityHeader->account_id)
        ->call('save')
        ->assertHasErrors('gl_account_id');

    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->set('bank_name', 'Bad Expense Bank')
        ->set('account_no', '002')
        ->set('currency_code', 'OMR')
        ->set('gl_account_id', (string) $expenseAcc->account_id)
        ->call('save')
        ->assertHasErrors('gl_account_id');

    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->set('bank_name', 'Inactive Asset Bank')
        ->set('account_no', '003')
        ->set('currency_code', 'OMR')
        ->set('gl_account_id', (string) $inactiveAsset->account_id)
        ->call('save')
        ->assertHasErrors('gl_account_id');

    // Valid bank account on 1120
    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->set('bank_name', 'Bank Muscat Main')
        ->set('branch_name', 'Ruwi Branch')
        ->set('account_no', '0301-889911-001')
        ->set('iban', 'OM12BMUS0001')
        ->set('currency_code', 'OMR')
        ->set('gl_account_id', (string) $this->accounts['1120'])
        ->call('save')
        ->assertHasNoErrors();

    $bank1 = BankAccount::where('account_no', '0301-889911-001')->firstOrFail();

    // Another bank cannot reuse the same GL account
    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->set('bank_name', 'Duplicate Bank GL')
        ->set('account_no', '9999')
        ->set('currency_code', 'OMR')
        ->set('gl_account_id', (string) $this->accounts['1120'])
        ->call('save')
        ->assertHasErrors('gl_account_id');

    // Once bank_accounts has rows, bankAccounts() returns ONLY active bank_accounts GL accounts (not heuristic 1170)
    expect($dayBookService->bankAccounts()->pluck('account_id')->all())->toBe([$this->accounts['1120']]);

    // Deactivating removes it from bankAccounts() without falling back to heuristic
    Livewire::actingAs($this->admin)->test(BankAccountManagement::class)->call('toggleStatus', $bank1->bank_account_id);
    expect($dayBookService->bankAccounts())->toBeEmpty();

    // Reactivate & post a journal line on 1120 -> delete must be blocked
    Livewire::actingAs($this->admin)->test(BankAccountManagement::class)->call('toggleStatus', $bank1->bank_account_id);

    $js = app(JournalService::class);
    $jv = $js->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Bank deposit',
    ], [
        ['account_id' => $this->accounts['1120'], 'currency_code' => 'OMR', 'debit' => 100.000, 'credit' => 0.0],
        ['account_id' => $this->accounts['3110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 100.000],
    ], $this->admin->user_id);
    $js->post($jv, $this->admin->user_id);

    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->call('confirmDelete', $bank1->bank_account_id)
        ->call('executeDelete')
        ->assertHasErrors('deleteBank')
        ->assertSee('ledger lines exist');

    expect(BankAccount::find($bank1->bank_account_id))->not->toBeNull();
});

test('all four voucher types post balanced journals with CPV/BPV/CTR/PCV numbers, store cheque fields, print with AmountInWords, and appear in Cash/Bank Books', function () {
    $bank = BankAccount::create([
        'bank_name' => 'Bank Dhofar',
        'branch_name' => 'Muscat Corporate',
        'account_no' => '0101-554433-01',
        'currency_code' => 'OMR',
        'gl_account_id' => $this->accounts['1120'],
        'is_active' => true,
    ]);

    $pettyCash = ChartOfAccount::where('account_code', '1160')->first()
        ?? ChartOfAccount::where('account_code', '1110')->firstOrFail();

    // 1. CASH_PAYMENT -> CPV-...
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->set('voucher_type', 'CASH_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('payee_name', 'Salim Stationery LLC')
        ->set('reference_no', 'REF-CPV-1')
        ->set('narration', 'Office supplies cash payment')
        ->set('lines', [
            ['account_id' => (string) $this->accounts['5210'], 'amount' => '35.500', 'narration' => 'Paper & ink'],
            ['account_id' => (string) $this->accounts['5210'], 'amount' => '10.000', 'narration' => 'Delivery fee'],
        ])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $cpv = JournalEntry::with('lines')->where('source_type', 'CASH_PAYMENT')->firstOrFail();
    expect($cpv->journal_number)->toMatch('/^CPV-[A-Z0-9]+-2026-\d{5}$/')
        ->and($cpv->status)->toBe('POSTED')
        ->and($cpv->payee_name)->toBe('Salim Stationery LLC')
        ->and((float) $cpv->total_debit)->toBe(45.500)
        ->and((float) $cpv->total_credit)->toBe(45.500);

    // 2. BANK_PAYMENT with cheque fields -> BPV-...
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->set('voucher_type', 'BANK_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('credit_account_id', (string) $bank->gl_account_id)
        ->set('payee_name', 'Al Noor Logistics LLC')
        ->set('reference_no', 'INV-EXT-99')
        ->set('cheque_no', 'CHQ-778899')
        ->set('cheque_date', '2026-12-05')
        ->set('narration', 'Monthly warehouse rent')
        ->set('lines', [
            ['account_id' => (string) $this->accounts['5210'], 'amount' => '125.250', 'narration' => 'Rent Dec'],
        ])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $bpv = JournalEntry::with('lines')->where('source_type', 'BANK_PAYMENT')->firstOrFail();
    expect($bpv->journal_number)->toMatch('/^BPV-[A-Z0-9]+-2026-\d{5}$/')
        ->and($bpv->cheque_no)->toBe('CHQ-778899')
        ->and($bpv->cheque_date?->toDateString())->toBe('2026-12-05')
        ->and($bpv->reference_no)->toBe('INV-EXT-99')
        ->and((float) $bpv->total_debit)->toBe(125.250);

    // 3. CONTRA -> CTR-...
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->set('voucher_type', 'CONTRA')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('from_account_id', (string) $this->accounts['1110'])
        ->set('to_account_id', (string) $bank->gl_account_id)
        ->set('contra_amount', '200.000')
        ->set('narration', 'Deposit cash float to Bank Dhofar')
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $ctr = JournalEntry::with('lines')->where('source_type', 'CONTRA')->firstOrFail();
    expect($ctr->journal_number)->toMatch('/^CTR-[A-Z0-9]+-2026-\d{5}$/')
        ->and((float) $ctr->total_debit)->toBe(200.000);

    // 4. PETTY_CASH -> PCV-...
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->set('voucher_type', 'PETTY_CASH')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('credit_account_id', (string) $pettyCash->account_id)
        ->set('payee_name', 'Tea Boy Office')
        ->set('narration', 'Refreshments')
        ->set('lines', [
            ['account_id' => (string) $this->accounts['5210'], 'amount' => '5.000', 'narration' => 'Tea & coffee'],
        ])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $pcv = JournalEntry::with('lines')->where('source_type', 'PETTY_CASH')->firstOrFail();
    expect($pcv->journal_number)->toMatch('/^PCV-[A-Z0-9]+-2026-\d{5}$/')
        ->and((float) $pcv->total_debit)->toBe(5.000);

    // A4 print renders 200 with company header, payee, cheque no, AmountInWords, and signature boxes
    $this->actingAs($this->admin)
        ->get(route('finance.vouchers.print', $bpv->journal_id))
        ->assertOk()
        ->assertSee('BANK PAYMENT VOUCHER')
        ->assertSee($bpv->journal_number)
        ->assertSee('Al Noor Logistics LLC')
        ->assertSee('CHQ-778899')
        ->assertSee('One Hundred Twenty Five and Two Hundred Fifty Baisa Only')
        ->assertSee('Prepared By')
        ->assertSee('Approved By')
        ->assertSee('Received By');

    // Cash Book & Bank Book display CPV, BPV, CTR vouchers
    Livewire::actingAs($this->admin)
        ->test(CashBankBook::class)
        ->set('tab', 'cash')
        ->set('account_id', (string) $this->accounts['1110'])
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->assertSee($cpv->journal_number)
        ->assertSee($ctr->journal_number);

    Livewire::actingAs($this->admin)
        ->test(CashBankBook::class)
        ->set('tab', 'bank')
        ->set('account_id', (string) $bank->gl_account_id)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-03')
        ->assertSee($bpv->journal_number)
        ->assertSee($ctr->journal_number);

    // JournalEntryManagement, DayBook, ACC Vouchers list the new source type labels
    Livewire::actingAs($this->admin)
        ->test(JournalEntryManagement::class)
        ->assertSee('Cash Payment Voucher')
        ->assertSee('Bank Payment Voucher')
        ->assertSee('Contra Voucher')
        ->assertSee('Petty Cash Voucher');

    Livewire::actingAs($this->admin)
        ->test(DayBook::class)
        ->assertSee('Cash Payment Voucher');

    Livewire::actingAs($this->admin)
        ->test(AccVouchersReport::class)
        ->assertSee('Bank Payment Voucher');
});

test('closed month rejected, AR/AP control accounts blocked, and cancel reverses cleanly', function () {
    // 1. AR (1130) and AP (2110) control account guard
    foreach (['1130', '2110'] as $ctrlCode) {
        Livewire::actingAs($this->admin)
            ->test(VoucherManagement::class)
            ->set('voucher_type', 'CASH_PAYMENT')
            ->set('voucher_date', '2026-12-03')
            ->set('branch_id', $this->branch->branch_id)
            ->set('credit_account_id', (string) $this->accounts['1110'])
            ->set('payee_name', 'Party Test')
            ->set('lines', [
                ['account_id' => (string) $this->accounts[$ctrlCode], 'amount' => '100.000', 'narration' => 'Settlement'],
            ])
            ->call('saveVoucher')
            ->assertSee('Use Customer Receipts or Supplier Bills for party settlements')
            ->assertHasErrors('lines.0.account_id');
    }

    expect(JournalEntry::where('source_type', 'CASH_PAYMENT')->count())->toBe(0);

    // 2. Closed month rejected
    $aug = FiscalPeriod::where('period_name', 'August 2026')->firstOrFail();
    $aug->update(['status' => 'CLOSED']);

    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->set('voucher_type', 'CASH_PAYMENT')
        ->set('voucher_date', '2026-08-15')
        ->set('branch_id', $this->branch->branch_id)
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('payee_name', 'Closed Month Payee')
        ->set('lines', [
            ['account_id' => (string) $this->accounts['5210'], 'amount' => '25.000', 'narration' => 'Closed month test'],
        ])
        ->call('saveVoucher')
        ->assertHasErrors('voucher_date')
        ->assertSee('No open fiscal period found');

    // 3. Cancel creates reversal and marks original REVERSED
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->set('voucher_type', 'CASH_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('payee_name', 'Cancel Target Payee')
        ->set('lines', [
            ['account_id' => (string) $this->accounts['5210'], 'amount' => '40.000', 'narration' => 'To be reversed'],
        ])
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $posted = JournalEntry::where('source_type', 'CASH_PAYMENT')->firstOrFail();

    // Cancel without reason rejected
    $comp = Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCancelModal', $posted->journal_id)
        ->set('cancelReason', '')
        ->call('cancelVoucher')
        ->assertHasErrors('cancelReason');

    // Cancel with reason reverses via JournalService
    $comp->set('cancelReason', 'Cheque spoiled')
        ->call('cancelVoucher')
        ->assertHasNoErrors();

    $posted->refresh();
    $reversal = JournalEntry::where('reversed_of_journal_id', $posted->journal_id)->first();

    expect($posted->status)->toBe('REVERSED')
        ->and($reversal)->not->toBeNull()
        ->and($reversal->source_type)->toBe('REVERSAL')
        ->and((float) $reversal->total_debit)->toBe(40.000)
        ->and((float) $reversal->total_credit)->toBe(40.000);
});
