<?php

declare(strict_types=1);

use App\Livewire\Finance\BankAccountManagement;
use App\Livewire\Finance\CashBankBook;
use App\Livewire\Finance\CurrencyManagement;
use App\Livewire\Finance\CustomerLedger;
use App\Livewire\Finance\DayBook;
use App\Livewire\Finance\ExchangeRateManagement;
use App\Livewire\Finance\AccVouchersReport;
use App\Livewire\Finance\JournalEntryManagement;
use App\Livewire\Finance\SupplierLedger;
use App\Livewire\Finance\VoucherManagement;
use App\Models\AccountType;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ApLedgerService;
use App\Services\ArLedgerService;
use App\Services\CashBankDayBookService;
use App\Services\DeliveryNoteService;
use App\Services\FinancePostingService;
use App\Services\FinancialStatementsService;
use App\Services\InvoiceService;
use App\Services\JournalService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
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
        ->set('account_no', '10001')
        ->set('currency_code', 'OMR')
        ->set('gl_account_id', (string) $liabilityHeader->account_id)
        ->call('save')
        ->assertHasErrors('gl_account_id');

    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->set('bank_name', 'Bad Expense Bank')
        ->set('account_no', '10002')
        ->set('currency_code', 'OMR')
        ->set('gl_account_id', (string) $expenseAcc->account_id)
        ->call('save')
        ->assertHasErrors('gl_account_id');

    Livewire::actingAs($this->admin)
        ->test(BankAccountManagement::class)
        ->set('bank_name', 'Inactive Asset Bank')
        ->set('account_no', '10003')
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
        ->set('account_no', '99999')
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

test('payment voucher with supplier posts to AP control with supplier_id, supports open bill settlement without duplicate posting, appears in Supplier Ledger & AP Ageing, and reconciles GL', function () {
    $supplier = Supplier::create([
        'supplier_code' => 'SUP-PV-01',
        'supplier_name' => 'Muscat Beverages Trading LLC',
        'country' => 'Oman',
        'currency_code' => 'OMR',
        'payment_terms_days' => 30,
        'is_active' => true,
    ]);

    $bill = SupplierBill::create([
        'bill_no' => 'SB-PV-0001',
        'supplier_bill_ref' => 'INV-SUP-99',
        'supplier_id' => $supplier->supplier_id,
        'branch_id' => $this->branch->branch_id,
        'bill_date' => '2026-12-01',
        'due_date' => '2026-12-31',
        'currency_code' => 'OMR',
        'exchange_rate' => 1.0,
        'foreign_amount' => 200.000,
        'base_amount' => 200.000,
        'paid_amount' => 0.0,
        'paid_foreign_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $this->admin->user_id,
    ]);
    app(FinancePostingService::class)->postSupplierBill($bill);

    // 1. Settle 120.000 against the open bill using CASH_PAYMENT
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'CASH_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('supplier_id', (string) $supplier->supplier_id)
        ->set('supplier_bill_id', (string) $bill->bill_id)
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('lines.0.amount', '120.000')
        ->set('narration', 'Partial settlement via CPV')
        ->call('saveVoucher')
        ->assertHasNoErrors();

    // Must reuse SupplierPayment without creating a second SUPPLIER_PAYMENT journal
    expect(SupplierPayment::where('bill_id', $bill->bill_id)->count())->toBe(1);
    expect(JournalEntry::where('source_type', 'CASH_PAYMENT')->count())->toBe(1);
    expect(JournalEntry::where('source_type', 'SUPPLIER_PAYMENT')->count())->toBe(0);

    $billCpv = JournalEntry::with('lines')->where('source_type', 'CASH_PAYMENT')->firstOrFail();
    $apLine = $billCpv->lines->firstWhere('account_id', $this->accounts['2110']);
    expect($apLine)->not->toBeNull()
        ->and((int) $apLine->supplier_id)->toBe($supplier->supplier_id)
        ->and((float) $apLine->debit)->toBe(120.000)
        ->and($bill->fresh()->status)->toBe('PARTIALLY_PAID')
        ->and((float) $bill->fresh()->balance_amount)->toBe(80.000);

    // 2. Post an unlinked on-account advance CASH_PAYMENT of 30.000 for the same supplier
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'CASH_PAYMENT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('supplier_id', (string) $supplier->supplier_id)
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('lines.0.amount', '30.000')
        ->set('narration', 'Advance payment on account')
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $advanceCpv = JournalEntry::with('lines')
        ->where('source_type', 'CASH_PAYMENT')
        ->whereNull('source_id')
        ->firstOrFail();
    expect((int) $advanceCpv->lines->firstWhere('account_id', $this->accounts['2110'])->supplier_id)
        ->toBe($supplier->supplier_id);

    // Supplier balance (200 - 120 - 30 = 50.000) agrees across AP service, statement, AP ageing, and GL control reconciliation
    $apService = app(ApLedgerService::class);
    expect($apService->supplierBalance($supplier->supplier_id))->toBe(50.000);

    $statement = $apService->statement($supplier->supplier_id);
    expect($statement['closing_balance'])->toBe(50.000)
        ->and($statement['rows']->pluck('reference')->all())->toContain($advanceCpv->journal_number);

    $ageing = $apService->ageing('2026-12-03', $supplier->supplier_id);
    expect((float) $ageing['totals']['total'])->toBe(50.000);

    Livewire::actingAs($this->admin)
        ->test(SupplierLedger::class)
        ->call('selectSupplier', $supplier->supplier_id)
        ->assertSee($advanceCpv->journal_number)
        ->assertSee('50.000');

    $summary = collect(app(FinancialStatementsService::class)->controlAccountSummary('2026-12-03')['rows'])->keyBy('key');
    expect($summary['PAYABLE']['is_reconciled'])->toBeTrue()
        ->and((float) $summary['PAYABLE']['gl_balance'])->toBe(50.000)
        ->and((float) $summary['PAYABLE']['subledger_total'])->toBe(50.000);
});

test('receipt vouchers CASH_RECEIPT and BANK_RECEIPT generate RCV numbers, link customer to AR control with optional invoice allocation, appear in Customer Ledger & AR Ageing, and reconcile GL', function () {
    $bank = BankAccount::create([
        'bank_name' => 'Bank Muscat Receipts',
        'branch_name' => 'Muscat Main',
        'account_no' => '0301-998877-01',
        'currency_code' => 'OMR',
        'gl_account_id' => $this->accounts['1120'],
        'is_active' => true,
    ]);

    $customer = Customer::create([
        'customer_code' => 'CUST-PV-01',
        'customer_name' => 'Gulf Horizon Hospitality LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'payment_terms_days' => 30,
        'credit_limit' => 5000.000,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->firstOrFail();

    $vat5 = TaxVatRate::where('rate_percent', 5.00)->firstOrFail();
    $uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $cat = ProductCategory::create(['category_code' => 'CAT-PV-RCV', 'category_name' => 'Beverages', 'is_active' => true]);
    $product = Product::create([
        'sku_code' => 'PV-RCV-001',
        'product_name' => 'Wholesale Beverage Case',
        'category_id' => $cat->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat5->tax_rate_id,
        'cost_price' => 5.000,
        'selling_price' => 10.000,
        'is_permit_required' => false,
        'is_active' => true,
        'is_stock_item' => true,
    ]);
    ProductPricingTier::create([
        'product_id' => $product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);
    $batch = StockBatch::create([
        'batch_number' => 'PV-BATCH-01',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-12-31',
    ]);
    app(StockLedgerService::class)->recordIntake($warehouse->warehouse_id, $product->product_id, $batch->batch_id, 100);

    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $warehouse->warehouse_id,
        'payment_terms_days' => 30,
    ], [
        ['product_id' => $product->product_id, 'quantity' => 10, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 10],
    ], ['vehicle_no' => 'OM-PV-1', 'driver_name' => 'Tariq'], $this->admin);
    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin, [
        'invoice_date' => '2026-12-03',
        'payment_terms_days' => 30,
    ]);
    // Invoice grand_total = 105.000

    // Without customer party, AR control 1130 is still blocked on receipt vouchers
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'CASH_RECEIPT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('payee_name', 'No Party Guard')
        ->set('lines', [['account_id' => (string) $this->accounts['1130'], 'amount' => '25.000', 'narration' => 'Blocked']])
        ->call('saveVoucher')
        ->assertHasErrors('lines.0.account_id');

    // 1. CASH_RECEIPT allocated to the open invoice (60.000) -> RCV-... number, reuses CustomerPayment
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'CASH_RECEIPT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('customer_id', (string) $customer->customer_id)
        ->set('invoice_id', (string) $invoice->invoice_id)
        ->set('credit_account_id', (string) $this->accounts['1110'])
        ->set('lines.0.amount', '60.000')
        ->set('narration', 'Cash receipt against invoice')
        ->call('saveVoucher')
        ->assertHasNoErrors();

    expect(CustomerPayment::where('invoice_id', $invoice->invoice_id)->count())->toBe(1);
    expect(JournalEntry::where('source_type', 'CUSTOMER_PAYMENT')->count())->toBe(0);

    $cashRcv = JournalEntry::with('lines')->where('source_type', 'CASH_RECEIPT')->firstOrFail();
    $arLine = $cashRcv->lines->firstWhere('account_id', $this->accounts['1130']);
    expect($cashRcv->journal_number)->toStartWith('RCV-')
        ->and($arLine)->not->toBeNull()
        ->and((int) $arLine->customer_id)->toBe($customer->customer_id)
        ->and((float) $arLine->credit)->toBe(60.000)
        ->and($invoice->fresh()->status)->toBe('PARTIALLY_PAID');

    // 2. BANK_RECEIPT unlinked on-account customer receipt (20.000) -> RCV-... number
    Livewire::actingAs($this->admin)
        ->test(VoucherManagement::class)
        ->call('openCreateModal', 'BANK_RECEIPT')
        ->set('voucher_date', '2026-12-03')
        ->set('branch_id', $this->branch->branch_id)
        ->set('customer_id', (string) $customer->customer_id)
        ->set('credit_account_id', (string) $bank->gl_account_id)
        ->set('lines.0.amount', '20.000')
        ->set('narration', 'On-account bank transfer')
        ->call('saveVoucher')
        ->assertHasNoErrors();

    $bankRcv = JournalEntry::with('lines')->where('source_type', 'BANK_RECEIPT')->firstOrFail();
    expect($bankRcv->journal_number)->toStartWith('RCV-')
        ->and((int) $bankRcv->lines->firstWhere('account_id', $this->accounts['1130'])->customer_id)->toBe($customer->customer_id);

    // Remaining customer AR = 105.000 - 60.000 - 20.000 = 25.000 across ArLedgerService, CustomerLedger UI, AR Ageing, and controlAccountSummary
    $arService = app(ArLedgerService::class);
    expect($arService->customerBalance($customer->customer_id))->toBe(25.000);

    $statement = $arService->statement($customer->customer_id);
    expect($statement['closing_balance'])->toBe(25.000)
        ->and(collect($statement['rows'])->pluck('reference')->all())->toContain($bankRcv->journal_number);

    $ageing = $arService->ageing('2026-12-03', $customer->customer_id);
    expect((float) $ageing['totals']['total'])->toBe(25.000);

    Livewire::actingAs($this->admin)
        ->test(CustomerLedger::class)
        ->call('selectCustomer', $customer->customer_id)
        ->assertSee($bankRcv->journal_number)
        ->assertSee('25.000');

    $summary = collect(app(FinancialStatementsService::class)->controlAccountSummary('2026-12-03')['rows'])->keyBy('key');
    expect($summary['RECEIVABLE']['is_reconciled'])->toBeTrue()
        ->and((float) $summary['RECEIVABLE']['gl_balance'])->toBe(25.000)
        ->and((float) $summary['RECEIVABLE']['subledger_total'])->toBe(25.000);
});

test('AED currency is seeded with 2 decimals and is selectable across CurrencyManagement and ExchangeRateManagement', function () {
    $aed = Currency::find('AED');
    expect($aed)->not->toBeNull()
        ->and($aed->currency_name)->toBe('UAE Dirham')
        ->and($aed->decimal_places)->toBe(2)
        ->and($aed->is_base)->toBeFalse()
        ->and($aed->is_active)->toBeTrue();

    Livewire::actingAs($this->admin)
        ->test(CurrencyManagement::class)
        ->assertSee('AED')
        ->assertSee('UAE Dirham');

    $exComp = Livewire::actingAs($this->admin)->test(ExchangeRateManagement::class);
    expect($exComp->instance()->activeForeignCurrencies->pluck('currency_code')->all())
        ->toContain('AED');
});
