<?php

declare(strict_types=1);

use App\Livewire\Finance\SupplierBillManagement;
use App\Models\AccountMapping;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\AccountMappingService;
use App\Services\FinancePostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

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

    $this->branchMain = Branch::where('branch_code', 'BR-MCT')->first()
        ?? Branch::firstOrFail();
    $this->branchOther = Branch::where('branch_code', '!=', $this->branchMain->branch_code)->first()
        ?? Branch::create([
            'company_id' => $this->branchMain->company_id,
            'branch_code' => 'BR-SP-OTH',
            'branch_name' => 'Second Payment Branch',
            'branch_type' => 'MIXED',
            'is_active' => true,
        ]);

    $this->supplierOmr = Supplier::firstOrCreate(['supplier_code' => 'SUP-SP-OMR'], [
        'supplier_name' => 'Muscat Local Supplier',
        'currency_code' => 'OMR',
        'payment_terms_days' => 30,
        'country' => 'Oman',
        'is_active' => true,
    ]);

    $this->supplierUsd = Supplier::firstOrCreate(['supplier_code' => 'SUP-SP-USD'], [
        'supplier_name' => 'Global Imports Inc',
        'currency_code' => 'USD',
        'payment_terms_days' => 30,
        'country' => 'USA',
        'is_active' => true,
    ]);

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
        ['rate_to_base' => 0.385000, 'source' => 'TEST', 'is_active' => true]
    );

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

function createPostedSupplierBillForPayTest(
    Supplier $supplier,
    Branch $branch,
    User $user,
    string $currency,
    float $foreignAmount,
    float $rate,
    float $baseAmount,
    string $billDate = '2026-12-01'
): SupplierBill {
    static $seq = 1;
    $bill = SupplierBill::create([
        'bill_no' => 'SB-PAY-' . str_pad((string) $seq++, 4, '0', STR_PAD_LEFT),
        'supplier_bill_ref' => 'VND-PAY-' . $seq,
        'supplier_id' => $supplier->supplier_id,
        'branch_id' => $branch->branch_id,
        'bill_date' => $billDate,
        'due_date' => '2026-12-31',
        'currency_code' => $currency,
        'exchange_rate' => $rate,
        'foreign_amount' => $foreignAmount,
        'base_amount' => $baseAmount,
        'paid_amount' => 0.0,
        'paid_foreign_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $user->user_id,
    ]);

    app(FinancePostingService::class)->postSupplierBill($bill);

    return $bill->fresh();
}

test('permissions enforce CREATE to pay, EDIT/DELETE to void payment, and branch scoping blocks cross-branch access', function () {
    $billMain = createPostedSupplierBillForPayTest($this->supplierOmr, $this->branchMain, $this->admin, 'OMR', 100.000, 1.0, 100.000);
    $billOther = createPostedSupplierBillForPayTest($this->supplierOmr, $this->branchOther, $this->admin, 'OMR', 100.000, 1.0, 100.000);

    $viewOnlyRole = Role::create(['role_name' => 'AP View Only']);
    $viewPerm = Permission::where('module_name', 'Finance — Core Accounting')->where('action_code', 'VIEW')->firstOrFail();
    $createPerm = Permission::where('module_name', 'Finance — Core Accounting')->where('action_code', 'CREATE')->firstOrFail();
    $viewOnlyRole->permissions()->sync([$viewPerm->permission_id]);

    $payOnlyRole = Role::create(['role_name' => 'AP Pay Only']);
    $payOnlyRole->permissions()->sync([$viewPerm->permission_id, $createPerm->permission_id]);

    $viewer = User::create([
        'username' => 'ap_viewer_only',
        'full_name' => 'AP Viewer',
        'email' => 'apviewer@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branchMain->branch_id,
        'is_active' => true,
    ]);
    $viewer->roles()->attach($viewOnlyRole->role_id);
    $viewer->branches()->attach($this->branchMain->branch_id);
    $viewer->load('roles.permissions', 'branches');

    $payer = User::create([
        'username' => 'ap_payer_only',
        'full_name' => 'AP Payer',
        'email' => 'appayer@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branchMain->branch_id,
        'is_active' => true,
    ]);
    $payer->roles()->attach($payOnlyRole->role_id);
    $payer->branches()->attach($this->branchMain->branch_id);
    $payer->load('roles.permissions', 'branches');

    // View-only user can open View modal, cannot record payment, cannot access other branch
    Livewire::actingAs($viewer)
        ->test(SupplierBillManagement::class)
        ->call('openViewModal', $billMain->bill_id)
        ->assertSet('showViewModal', true)
        ->call('openPayModal', $billMain->bill_id)
        ->assertForbidden();

    Livewire::actingAs($viewer)
        ->test(SupplierBillManagement::class)
        ->call('openViewModal', $billOther->bill_id)
        ->assertForbidden();

    // Payer (VIEW + CREATE, no EDIT/DELETE) can pay main branch bill, cannot pay other branch, cannot void payment
    Livewire::actingAs($payer)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $billOther->bill_id)
        ->assertForbidden();

    Livewire::actingAs($payer)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $billMain->bill_id)
        ->set('pay_payment_date', '2026-12-03')
        ->set('pay_method', 'CASH')
        ->set('pay_foreign_amount', '40.000')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', type: 'success');

    $payment = SupplierPayment::where('bill_id', $billMain->bill_id)->firstOrFail();

    Livewire::actingAs($payer)
        ->test(SupplierBillManagement::class)
        ->call('openVoidPaymentModal', $payment->payment_id)
        ->assertForbidden();
});

test('OMR cash and bank payments post balanced journals to Cash 1110 and Bank 1120 vs Payable 2110', function () {
    $cashBill = createPostedSupplierBillForPayTest($this->supplierOmr, $this->branchMain, $this->admin, 'OMR', 120.000, 1.0, 120.000);
    $bankBill = createPostedSupplierBillForPayTest($this->supplierOmr, $this->branchMain, $this->admin, 'OMR', 200.000, 1.0, 200.000);

    // 1. OMR Cash payment
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $cashBill->bill_id)
        ->set('pay_payment_date', '2026-12-03')
        ->set('pay_method', 'CASH')
        ->set('pay_reference', 'CSH-001')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', type: 'success');

    $cashBill->refresh();
    $cashPmt = SupplierPayment::where('bill_id', $cashBill->bill_id)->firstOrFail();
    expect($cashBill->status)->toBe('PAID')
        ->and((float) $cashBill->paid_amount)->toBe(120.000)
        ->and((float) $cashBill->paid_foreign_amount)->toBe(120.000)
        ->and($cashBill->balance_amount)->toBe(0.0)
        ->and($cashPmt->payment_no)->toStartWith('SP-');

    $cashJv = JournalEntry::with('lines')
        ->where('source_type', 'SUPPLIER_PAYMENT')
        ->where('source_id', $cashPmt->payment_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    expect((float) $cashJv->total_debit)->toBe(120.000)
        ->and((float) $cashJv->total_credit)->toBe(120.000)
        ->and((float) $cashJv->lines->firstWhere('account_id', $this->accounts['2110'])->debit)->toBe(120.000)
        ->and((float) $cashJv->lines->firstWhere('account_id', $this->accounts['1110'])->credit)->toBe(120.000);

    // 2. OMR Bank payment
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bankBill->bill_id)
        ->set('pay_payment_date', '2026-12-03')
        ->set('pay_method', 'BANK_TRANSFER')
        ->set('pay_reference', 'WIRE-900')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', type: 'success');

    $bankPmt = SupplierPayment::where('bill_id', $bankBill->bill_id)->firstOrFail();
    $bankJv = JournalEntry::with('lines')
        ->where('source_type', 'SUPPLIER_PAYMENT')
        ->where('source_id', $bankPmt->payment_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    expect((float) $bankJv->total_debit)->toBe(200.000)
        ->and((float) $bankJv->lines->firstWhere('account_id', $this->accounts['2110'])->debit)->toBe(200.000)
        ->and((float) $bankJv->lines->firstWhere('account_id', $this->accounts['1120'])->credit)->toBe(200.000);
});

test('USD bill paid at lower rate posts FX gain and paid at higher rate posts FX loss with balanced journals', function () {
    // 1. Lower settlement rate = FX GAIN (Bill: 1000 USD @ 0.385 = 385.000 OMR; Paid @ 0.380 = 380.000 OMR => Gain 5.000 OMR)
    $gainBill = createPostedSupplierBillForPayTest($this->supplierUsd, $this->branchMain, $this->admin, 'USD', 1000.000, 0.385000, 385.000);

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $gainBill->bill_id)
        ->set('pay_payment_date', '2026-12-03')
        ->set('pay_method', 'BANK_TRANSFER')
        ->set('pay_exchange_rate', '0.380000')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', type: 'success');

    $gainPmt = SupplierPayment::where('bill_id', $gainBill->bill_id)->firstOrFail();
    expect((float) $gainPmt->base_amount)->toBe(380.000)
        ->and((float) $gainPmt->settled_base_amount)->toBe(385.000)
        ->and((float) $gainPmt->fx_gain_loss)->toBe(5.000);

    $gainJv = JournalEntry::with('lines')
        ->where('source_type', 'SUPPLIER_PAYMENT')
        ->where('source_id', $gainPmt->payment_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    $apGainLine = $gainJv->lines->firstWhere('account_id', $this->accounts['2110']);
    $bankGainLine = $gainJv->lines->firstWhere('account_id', $this->accounts['1120']);
    $fxGainLine = $gainJv->lines->firstWhere('account_id', $this->accounts['4210']);

    expect((float) $gainJv->total_debit)->toBe(385.000)
        ->and((float) $gainJv->total_credit)->toBe(385.000)
        ->and((float) $apGainLine->debit)->toBe(385.000)
        ->and((float) $apGainLine->foreign_debit)->toBe(1000.000)
        ->and((float) $apGainLine->exchange_rate)->toBe(0.385000)
        ->and((float) $bankGainLine->credit)->toBe(380.000)
        ->and((float) $bankGainLine->foreign_credit)->toBe(1000.000)
        ->and((float) $bankGainLine->exchange_rate)->toBe(0.380000)
        ->and((float) $fxGainLine->credit)->toBe(5.000)
        ->and((float) $fxGainLine->debit)->toBe(0.0);

    // 2. Higher settlement rate = FX LOSS (Bill: 1000 USD @ 0.385 = 385.000 OMR; Paid @ 0.395 = 395.000 OMR => Loss -10.000 OMR)
    $lossBill = createPostedSupplierBillForPayTest($this->supplierUsd, $this->branchMain, $this->admin, 'USD', 1000.000, 0.385000, 385.000);

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $lossBill->bill_id)
        ->set('pay_payment_date', '2026-12-03')
        ->set('pay_method', 'CHEQUE')
        ->set('pay_exchange_rate', '0.395000')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', type: 'success');

    $lossPmt = SupplierPayment::where('bill_id', $lossBill->bill_id)->firstOrFail();
    expect((float) $lossPmt->base_amount)->toBe(395.000)
        ->and((float) $lossPmt->settled_base_amount)->toBe(385.000)
        ->and((float) $lossPmt->fx_gain_loss)->toBe(-10.000);

    $lossJv = JournalEntry::with('lines')
        ->where('source_type', 'SUPPLIER_PAYMENT')
        ->where('source_id', $lossPmt->payment_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    $apLossLine = $lossJv->lines->firstWhere('account_id', $this->accounts['2110']);
    $bankLossLine = $lossJv->lines->firstWhere('account_id', $this->accounts['1120']);
    $fxLossLine = $lossJv->lines->firstWhere('account_id', $this->accounts['4210']);

    expect((float) $lossJv->total_debit)->toBe(395.000)
        ->and((float) $lossJv->total_credit)->toBe(395.000)
        ->and((float) $apLossLine->debit)->toBe(385.000)
        ->and((float) $bankLossLine->credit)->toBe(395.000)
        ->and((float) $fxLossLine->debit)->toBe(10.000)
        ->and((float) $fxLossLine->credit)->toBe(0.0);
});

test('partial then final payment clears rounding residue and leaves payable GL balance for that bill at exactly zero', function () {
    // 100.000 USD @ 0.385330 = 38.533 OMR
    // Half payment 50 USD clears round(50 * 0.385330, 3) = 19.267 OMR => remaining OMR balance 19.266 OMR
    // Final payment 50 USD MUST settle exact 19.266 OMR (0.001 residue cleared cleanly, not 19.267)
    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-03'],
        ['rate_to_base' => 0.385330, 'source' => 'TEST', 'is_active' => true]
    );

    $bill = createPostedSupplierBillForPayTest($this->supplierUsd, $this->branchMain, $this->admin, 'USD', 100.000, 0.385330, 38.533, '2026-12-03');

    // Partial payment: 50.000 USD
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->set('pay_payment_date', '2026-12-03')
        ->set('pay_method', 'BANK_TRANSFER')
        ->set('pay_foreign_amount', '50.000')
        ->call('recordPayment')
        ->assertHasNoErrors();

    $bill->refresh();
    expect($bill->status)->toBe('PARTIALLY_PAID')
        ->and((float) $bill->paid_foreign_amount)->toBe(50.000)
        ->and((float) $bill->paid_amount)->toBe(19.267)
        ->and($bill->balance_amount)->toBe(19.266);

    // Final payment: remaining 50.000 USD
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->assertSet('pay_foreign_amount', '50.000')
        ->set('pay_method', 'BANK_TRANSFER')
        ->call('recordPayment')
        ->assertHasNoErrors();

    $bill->refresh();
    $pmts = SupplierPayment::where('bill_id', $bill->bill_id)->orderBy('payment_id')->get();
    expect($bill->status)->toBe('PAID')
        ->and((float) $bill->paid_foreign_amount)->toBe(100.000)
        ->and((float) $bill->paid_amount)->toBe(38.533)
        ->and($bill->balance_amount)->toBe(0.0)
        ->and($bill->foreign_balance_amount)->toBe(0.0)
        ->and((float) $pmts[1]->settled_base_amount)->toBe(19.266);

    // Verify AP GL balance (2110) across the bill journal and both payment journals is EXACTLY zero
    $pmtIds = $pmts->pluck('payment_id')->all();
    $apNetOmr = round((float) DB::table('journal_lines')
        ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
        ->where('journal_lines.account_id', $this->accounts['2110'])
        ->where('journal_entries.status', 'POSTED')
        ->where(function ($q) use ($bill, $pmtIds) {
            $q->where(fn ($b) => $b->where('journal_entries.source_type', 'SUPPLIER_BILL')->where('journal_entries.source_id', $bill->bill_id))
                ->orWhere(fn ($p) => $p->where('journal_entries.source_type', 'SUPPLIER_PAYMENT')->whereIn('journal_entries.source_id', $pmtIds));
        })
        ->selectRaw('COALESCE(SUM(journal_lines.credit - journal_lines.debit), 0) as net')
        ->value('net'), 3);

    expect($apNetOmr)->toBe(0.0);
});

test('overpayment is rejected with error toast and validation failures dispatch error toast', function () {
    $bill = createPostedSupplierBillForPayTest($this->supplierOmr, $this->branchMain, $this->admin, 'OMR', 100.000, 1.0, 100.000);

    // 1. Validation failure on Payment Modal dispatches 'Please fix the highlighted fields'
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->set('pay_payment_date', '')
        ->call('recordPayment')
        ->assertHasErrors(['pay_payment_date'])
        ->assertDispatched('notify', type: 'error');

    // 2. Overpayment blocked with error toast
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->set('pay_foreign_amount', '150.000')
        ->call('recordPayment')
        ->assertHasErrors(['pay_foreign_amount'])
        ->assertDispatched('notify', type: 'error');

    expect(SupplierPayment::where('bill_id', $bill->bill_id)->count())->toBe(0);
    expect($bill->fresh()->status)->toBe('OPEN');
});

test('void payment restores bill balance & status, reverses journal, and unblocks bill edit/void only after all payments are voided', function () {
    $bill = createPostedSupplierBillForPayTest($this->supplierOmr, $this->branchMain, $this->admin, 'OMR', 100.000, 1.0, 100.000);

    // Record 2 payments: 40.000 and 60.000
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->set('pay_foreign_amount', '40.000')
        ->call('recordPayment')
        ->assertHasNoErrors();

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->set('pay_foreign_amount', '60.000')
        ->call('recordPayment')
        ->assertHasNoErrors();

    $bill->refresh();
    expect($bill->status)->toBe('PAID')
        ->and($bill->isEditable())->toBeFalse()
        ->and($bill->isVoidable())->toBeFalse();

    // Edit & Void of the bill itself are blocked with error toast while payment exists
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openEditModal', $bill->bill_id)
        ->assertSet('showModal', false)
        ->assertDispatched('notify', type: 'error')
        ->call('openVoidModal', $bill->bill_id)
        ->assertSet('showVoidModal', false)
        ->assertDispatched('notify', type: 'error');

    $pmts = SupplierPayment::where('bill_id', $bill->bill_id)->orderBy('payment_id')->get();
    [$pmt1, $pmt2] = [$pmts[0], $pmts[1]];

    // Void second payment with empty reason -> validation error + error toast
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openVoidPaymentModal', $pmt2->payment_id)
        ->set('void_payment_reason', '')
        ->call('confirmVoidPayment')
        ->assertHasErrors(['void_payment_reason'])
        ->assertDispatched('notify', type: 'error');

    // Void second payment with valid reason -> bill becomes PARTIALLY_PAID (40 paid, 60 balance) and journal reversed
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openVoidPaymentModal', $pmt2->payment_id)
        ->set('void_payment_reason', 'Cheque bounced')
        ->call('confirmVoidPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', type: 'success');

    $bill->refresh();
    $pmt2->refresh();
    expect($pmt2->status)->toBe('VOID')
        ->and($pmt2->void_reason)->toBe('Cheque bounced')
        ->and($bill->status)->toBe('PARTIALLY_PAID')
        ->and((float) $bill->paid_amount)->toBe(40.000)
        ->and((float) $bill->paid_foreign_amount)->toBe(40.000)
        ->and($bill->balance_amount)->toBe(60.000)
        ->and(JournalEntry::where('source_type', 'SUPPLIER_PAYMENT')->where('source_id', $pmt2->payment_id)->where('status', 'REVERSED')->count())->toBe(1)
        ->and(JournalEntry::where('source_type', 'REVERSAL')->count())->toBe(1);

    // Still 1 non-void payment exists -> bill edit/void still blocked
    expect($bill->isEditable())->toBeFalse()
        ->and($bill->isVoidable())->toBeFalse();

    // Void first payment -> bill reverts to OPEN with 0 paid and becomes editable/voidable again
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openVoidPaymentModal', $pmt1->payment_id)
        ->set('void_payment_reason', 'Entered on wrong vendor')
        ->call('confirmVoidPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', type: 'success');

    $bill->refresh();
    expect($bill->status)->toBe('OPEN')
        ->and((float) $bill->paid_amount)->toBe(0.0)
        ->and((float) $bill->paid_foreign_amount)->toBe(0.0)
        ->and($bill->balance_amount)->toBe(100.000)
        ->and($bill->isEditable())->toBeTrue()
        ->and($bill->isVoidable())->toBeTrue();
});

test('missing mapping logs FINANCE_POST_FAILED, saves payment cleanly, shows warning toast, and View dialog displays payment history', function () {
    $bill = createPostedSupplierBillForPayTest($this->supplierOmr, $this->branchMain, $this->admin, 'OMR', 75.000, 1.0, 75.000);

    AccountMapping::where('module_code', 'PURCHASE')->where('mapping_key', 'CASH')->delete();
    app(AccountMappingService::class)->clearCache();

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openPayModal', $bill->bill_id)
        ->set('pay_payment_date', '2026-12-03')
        ->set('pay_method', 'CASH')
        ->set('pay_reference', 'MISSING-MAP-PMT')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', type: 'warning', title: 'GL Posting Failed', message: 'Payment saved, but GL posting failed — see Audit Trail');

    $pmt = SupplierPayment::where('bill_id', $bill->bill_id)->firstOrFail();
    expect($pmt->reference)->toBe('MISSING-MAP-PMT')
        ->and($bill->fresh()->status)->toBe('PAID')
        ->and(JournalEntry::where('source_type', 'SUPPLIER_PAYMENT')->where('source_id', $pmt->payment_id)->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'FINANCE_POST_FAILED')->where('record_table', 'supplier_payments')->where('record_id', $pmt->payment_id)->exists())->toBeTrue();

    // Restore CASH mapping and record a bank payment on a second bill, then inspect View dialog + finance:post-pending
    AccountMapping::create([
        'module_code' => 'PURCHASE',
        'mapping_key' => 'CASH',
        'account_id' => $this->accounts['1110'],
    ]);
    app(AccountMappingService::class)->clearCache();

    // finance:post-pending dry-run detects the unposted payment and then posts it
    $this->artisan('finance:post-pending', ['--from' => '2026-12-03', '--to' => '2026-12-03', '--dry-run' => true])
        ->expectsOutputToContain('Supplier Payments: pending 1, already posted 0')
        ->assertExitCode(0);

    $this->artisan('finance:post-pending', ['--from' => '2026-12-03', '--to' => '2026-12-03'])
        ->expectsOutputToContain('Supplier Payments: posted 1, already posted 0, failed 0')
        ->assertExitCode(0);

    $postedJv = JournalEntry::where('source_type', 'SUPPLIER_PAYMENT')
        ->where('source_id', $pmt->payment_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    $billJv = JournalEntry::where('source_type', 'SUPPLIER_BILL')
        ->where('source_id', $bill->bill_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openViewModal', $bill->bill_id)
        ->assertSet('showViewModal', true)
        ->assertSee($bill->bill_no)
        ->assertSee($billJv->journal_number)
        ->assertSee($pmt->payment_no)
        ->assertSee('MISSING-MAP-PMT')
        ->assertSee($postedJv->journal_number)
        ->assertSee('Void payment');
});
