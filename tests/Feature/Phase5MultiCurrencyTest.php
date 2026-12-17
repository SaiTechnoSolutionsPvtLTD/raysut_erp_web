<?php

declare(strict_types=1);

use App\Livewire\Finance\GeneralLedgerReport;
use App\Livewire\Finance\JournalEntryManagement;
use App\Livewire\Finance\RevaluationManagement;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use App\Services\ExchangeGainLossService;
use App\Services\JournalService;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->superAdmin = User::where('username', 'admin')->firstOrFail();

    $this->branch = Branch::where('branch_code', 'BR-MCT')->first()
        ?? Branch::firstOrFail();

    $this->noFinanceUser = User::firstOrCreate(['username' => 'no_finance_mc_user'], [
        'full_name' => 'Branch Cashier MC',
        'email' => 'nofinance.mc@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $cashierRole = Role::where('role_name', 'Cashier')->firstOrFail();
    $this->noFinanceUser->roles()->syncWithoutDetaching([$cashierRole->role_id]);
    $this->noFinanceUser->load('roles.permissions');

    $this->cashAccount = ChartOfAccount::where('account_code', '1110')->firstOrFail();
    $this->bankAccount = ChartOfAccount::where('account_code', '1120')->firstOrFail();
    $this->arAccount = ChartOfAccount::where('account_code', '1130')->firstOrFail();
    $this->inventoryAccount = ChartOfAccount::where('account_code', '1140')->firstOrFail();
    $this->apAccount = ChartOfAccount::where('account_code', '2110')->firstOrFail();
    $this->salesAccount = ChartOfAccount::where('account_code', '4110')->firstOrFail();
    $this->fxAccount = ChartOfAccount::where('account_code', '4210')->firstOrFail();
});

test('USD 100 debit vs OMR 38.500 credit balances and stores rate 0.385000', function () {
    $journalService = app(JournalService::class);

    $draft = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'USD 100 vs OMR 38.500',
    ], [
        ['account_id' => $this->arAccount->account_id, 'currency_code' => 'USD', 'foreign_debit' => 100.000],
        ['account_id' => $this->salesAccount->account_id, 'currency_code' => 'OMR', 'credit' => 38.500],
    ], $this->superAdmin->user_id);

    expect((float) $draft->total_debit)->toBe(38.500);
    expect((float) $draft->total_credit)->toBe(38.500);

    $usdLine = $draft->lines->firstWhere('account_id', $this->arAccount->account_id);
    $omrLine = $draft->lines->firstWhere('account_id', $this->salesAccount->account_id);

    expect($usdLine->currency_code)->toBe('USD');
    expect((float) $usdLine->exchange_rate)->toBe(0.385000);
    expect((float) $usdLine->foreign_debit)->toBe(100.000);
    expect($usdLine->foreign_credit)->toBeNull();
    expect((float) $usdLine->debit)->toBe(38.500);

    expect($omrLine->currency_code)->toBe('OMR');
    expect((float) $omrLine->exchange_rate)->toBe(1.000000);
    expect($omrLine->foreign_debit)->toBeNull();
    expect($omrLine->foreign_credit)->toBeNull();
    expect((float) $omrLine->credit)->toBe(38.500);
});

test('unbalanced after conversion, missing rate, and inactive currency are rejected', function () {
    $journalService = app(JournalService::class);

    // Unbalanced after conversion (USD 100 * 0.385 = 38.500 vs OMR 40.000)
    expect(fn () => $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Unbalanced FX',
    ], [
        ['account_id' => $this->arAccount->account_id, 'currency_code' => 'USD', 'foreign_debit' => 100.000],
        ['account_id' => $this->salesAccount->account_id, 'currency_code' => 'OMR', 'credit' => 40.000],
    ], $this->superAdmin->user_id))
        ->toThrow(DomainException::class, 'not balanced');

    // Missing rate rejected (2026-06-15 is before seeded 2026-12-01 USD rate)
    expect(fn () => $journalService->createDraft([
        'journal_date' => '2026-06-15',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Missing rate FX',
    ], [
        ['account_id' => $this->arAccount->account_id, 'currency_code' => 'USD', 'foreign_debit' => 100.000],
        ['account_id' => $this->salesAccount->account_id, 'currency_code' => 'OMR', 'credit' => 38.500],
    ], $this->superAdmin->user_id))
        ->toThrow(DomainException::class, 'No active exchange rate for USD on or before 2026-06-15');

    // Inactive currency rejected even if rate override provided
    Currency::updateOrCreate([
        'currency_code' => 'AED',
    ], [
        'currency_name' => 'UAE Dirham',
        'symbol' => 'AED',
        'decimal_places' => 2,
        'is_base' => false,
        'is_active' => false,
    ]);

    expect(fn () => $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Inactive currency FX',
    ], [
        ['account_id' => $this->arAccount->account_id, 'currency_code' => 'AED', 'foreign_debit' => 100.000, 'exchange_rate' => 0.105000],
        ['account_id' => $this->salesAccount->account_id, 'currency_code' => 'OMR', 'credit' => 10.500],
    ], $this->superAdmin->user_id))
        ->toThrow(DomainException::class, 'inactive');
});

test('rate override honoured, post keeps stored rate after newer rate added, and reverse preserves currency and swaps foreign amounts', function () {
    $journalService = app(JournalService::class);

    $draft = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Override rate journal',
    ], [
        ['account_id' => $this->arAccount->account_id, 'currency_code' => 'USD', 'foreign_debit' => 100.000, 'exchange_rate' => 0.400000],
        ['account_id' => $this->salesAccount->account_id, 'currency_code' => 'OMR', 'credit' => 40.000],
    ], $this->superAdmin->user_id);

    // Add a newer exchange rate on the same/later date before post()
    ExchangeRate::create([
        'currency_code' => 'USD',
        'rate_date' => '2026-12-02',
        'rate_to_base' => 0.450000,
        'source' => 'MANUAL',
        'is_active' => true,
    ]);

    $posted = $journalService->post($draft, $this->superAdmin->user_id);
    $postedUsdLine = $posted->lines->firstWhere('account_id', $this->arAccount->account_id);

    expect($posted->status)->toBe('POSTED');
    expect((float) $postedUsdLine->exchange_rate)->toBe(0.400000);
    expect((float) $postedUsdLine->debit)->toBe(40.000);

    // Reverse keeps currency/rate and swaps foreign amounts
    $reversal = $journalService->reverse($posted, $this->superAdmin->user_id, '2026-12-02', 'Cancel FX invoice');
    $revUsdLine = $reversal->lines->firstWhere('account_id', $this->arAccount->account_id);
    $revOmrLine = $reversal->lines->firstWhere('account_id', $this->salesAccount->account_id);

    expect($revUsdLine->currency_code)->toBe('USD');
    expect((float) $revUsdLine->exchange_rate)->toBe(0.400000);
    expect($revUsdLine->foreign_debit)->toBeNull();
    expect((float) $revUsdLine->foreign_credit)->toBe(100.000);
    expect((float) $revUsdLine->credit)->toBe(40.000);

    expect($revOmrLine->currency_code)->toBe('OMR');
    expect($revOmrLine->foreign_debit)->toBeNull();
    expect($revOmrLine->foreign_credit)->toBeNull();
    expect((float) $revOmrLine->debit)->toBe(40.000);
});

test('adjustment_only line is accepted by JournalService', function () {
    $journalService = app(JournalService::class);

    $draft = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'REVALUATION',
        'narration' => 'Adjustment only validation',
    ], [
        [
            'account_id' => $this->arAccount->account_id,
            'currency_code' => 'USD',
            'exchange_rate' => 0.390000,
            'foreign_debit' => 0.0,
            'foreign_credit' => 0.0,
            'debit' => 0.500,
            'credit' => 0.0,
            'adjustment_only' => true,
        ],
        [
            'account_id' => $this->fxAccount->account_id,
            'currency_code' => 'OMR',
            'debit' => 0.0,
            'credit' => 0.500,
        ],
    ], $this->superAdmin->user_id);

    $posted = $journalService->post($draft, $this->superAdmin->user_id);
    expect($posted->status)->toBe('POSTED');

    $adjLine = $posted->lines->firstWhere('account_id', $this->arAccount->account_id);
    expect($adjLine->currency_code)->toBe('USD');
    expect((float) $adjLine->foreign_debit)->toBe(0.0);
    expect((float) $adjLine->debit)->toBe(0.500);
});

test('ledger line exposes foreign caption data and renders grey caption on general ledger report', function () {
    $journalService = app(JournalService::class);

    $draft = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'USD AR Invoice',
    ], [
        ['account_id' => $this->arAccount->account_id, 'currency_code' => 'USD', 'foreign_debit' => 100.000],
        ['account_id' => $this->salesAccount->account_id, 'currency_code' => 'OMR', 'credit' => 38.500],
    ], $this->superAdmin->user_id);
    $journalService->post($draft, $this->superAdmin->user_id);

    $ledger = app(LedgerService::class)->accountLedger($this->arAccount->account_id, '2026-12-01', '2026-12-31');
    expect($ledger['lines'])->toHaveCount(1);
    expect($ledger['lines'][0]['currency_code'])->toBe('USD');
    expect($ledger['lines'][0]['foreign_amount'])->toBe(100.0);
    expect($ledger['lines'][0]['exchange_rate'])->toBe(0.385);

    Livewire::actingAs($this->superAdmin)
        ->test(GeneralLedgerReport::class)
        ->set('account_id', $this->arAccount->account_id)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-31')
        ->assertSee('USD 100.000 @ 0.385000');
});

test('Livewire JournalEntryManagement shows OMR equivalent for USD and blocks save when no rate', function () {
    $comp = Livewire::actingAs($this->superAdmin)
        ->test(JournalEntryManagement::class)
        ->call('openCreateModal')
        ->set('journal_date', '2026-12-01')
        ->set('narration', 'Livewire FX test')
        ->set('lines.0.account_id', $this->arAccount->account_id)
        ->set('lines.0.currency_code', 'USD')
        ->set('lines.0.debit', '100')
        ->set('lines.1.account_id', $this->salesAccount->account_id)
        ->set('lines.1.currency_code', 'OMR')
        ->set('lines.1.credit', '38.500')
        ->assertSee('38.500 OMR')
        ->assertSet('isBalanced', true);

    // Date with no USD rate shows inline "No rate" and blocks save
    $comp->set('journal_date', '2026-06-15')
        ->assertSee('No rate')
        ->assertSet('isBalanced', false)
        ->call('saveDraft')
        ->assertHasErrors(['lines.0.currency_code']);

    expect(JournalEntry::count())->toBe(0);

    // Restore valid date and save
    $comp->set('journal_date', '2026-12-01')
        ->assertSet('isBalanced', true)
        ->call('saveDraft')
        ->assertHasNoErrors();

    expect(JournalEntry::count())->toBe(1);
});

test('ExchangeGainLossService realized and realizedLine calculations for receivable and payable', function () {
    $fxService = app(ExchangeGainLossService::class);

    // Receivable gain: USD 100 from 0.385 -> 0.390 = +0.500 gain
    $recGain = $fxService->realized('RECEIVABLE', 'USD', 100.0, 0.385, 0.390);
    expect($recGain['original_base'])->toBe(38.5);
    expect($recGain['settlement_base'])->toBe(39.0);
    expect($recGain['gain_loss'])->toBe(0.5);
    expect($recGain['is_gain'])->toBeTrue();

    // Receivable loss: USD 100 from 0.385 -> 0.380 = -0.500 loss
    $recLoss = $fxService->realized('RECEIVABLE', 'USD', 100.0, 0.385, 0.380);
    expect($recLoss['gain_loss'])->toBe(-0.5);
    expect($recLoss['is_gain'])->toBeFalse();

    // Payable loss: USD 100 from 0.385 -> 0.390 = -0.500 loss
    $payLoss = $fxService->realized('PAYABLE', 'USD', 100.0, 0.385, 0.390);
    expect($payLoss['original_base'])->toBe(38.5);
    expect($payLoss['settlement_base'])->toBe(39.0);
    expect($payLoss['gain_loss'])->toBe(-0.5);
    expect($payLoss['is_gain'])->toBeFalse();

    // Payable gain: USD 100 from 0.385 -> 0.380 = +0.500 gain
    $payGain = $fxService->realized('PAYABLE', 'USD', 100.0, 0.385, 0.380);
    expect($payGain['gain_loss'])->toBe(0.5);
    expect($payGain['is_gain'])->toBeTrue();

    // realizedLine sides and null threshold
    $gainLine = $fxService->realizedLine(0.500);
    expect($gainLine['account_id'])->toBe($this->fxAccount->account_id);
    expect($gainLine['debit'])->toBe(0.0);
    expect($gainLine['credit'])->toBe(0.5);

    $lossLine = $fxService->realizedLine(-0.500);
    expect($lossLine['account_id'])->toBe($this->fxAccount->account_id);
    expect($lossLine['debit'])->toBe(0.5);
    expect($lossLine['credit'])->toBe(0.0);

    expect($fxService->realizedLine(0.0004))->toBeNull();
    expect($fxService->realizedLine(-0.0004))->toBeNull();
});

test('revaluation of USD receivable and payable, delta second revaluation, duplicate refusal, and redo after reversal', function () {
    $journalService = app(JournalService::class);
    $fxService = app(ExchangeGainLossService::class);

    // Book USD 200 Receivable and USD 100 Payable on 2026-12-01 at 0.385 (net USD +100 asset exposure)
    $j1 = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'USD Receivable 200',
    ], [
        ['account_id' => $this->arAccount->account_id, 'currency_code' => 'USD', 'foreign_debit' => 200.000],
        ['account_id' => $this->salesAccount->account_id, 'currency_code' => 'OMR', 'credit' => 77.000],
    ], $this->superAdmin->user_id);
    $journalService->post($j1, $this->superAdmin->user_id);

    $j2 = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'USD Payable 100',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'currency_code' => 'OMR', 'debit' => 38.500],
        ['account_id' => $this->apAccount->account_id, 'currency_code' => 'USD', 'foreign_credit' => 100.000],
    ], $this->superAdmin->user_id);
    $journalService->post($j2, $this->superAdmin->user_id);

    // On 2026-12-10, USD rate rises to 0.390
    ExchangeRate::create([
        'currency_code' => 'USD',
        'rate_date' => '2026-12-10',
        'rate_to_base' => 0.390000,
        'source' => 'MANUAL',
        'is_active' => true,
    ]);

    $preview1 = $fxService->revaluationPreview('2026-12-10');
    expect($preview1)->toHaveCount(2);

    $arPrev = collect($preview1)->firstWhere('account_id', $this->arAccount->account_id);
    $apPrev = collect($preview1)->firstWhere('account_id', $this->apAccount->account_id);

    // Receivable +200 USD: 77.000 -> 78.000 => +1.000 (Debit AR)
    expect($arPrev['adjustment'])->toBe(1.0);
    // Payable -100 USD: -38.500 -> -39.000 => -0.500 (Credit AP)
    expect($apPrev['adjustment'])->toBe(-0.5);

    $reval1 = $fxService->postRevaluation('2026-12-10', $this->superAdmin->user_id, $this->branch->branch_id);
    expect($reval1)->not->toBeNull();
    expect($reval1->status)->toBe('POSTED');
    expect($reval1->source_type)->toBe('REVALUATION');
    expect((float) $reval1->total_debit)->toBe(1.000);
    expect((float) $reval1->total_credit)->toBe(1.000);

    $revalArLine = $reval1->lines->firstWhere('account_id', $this->arAccount->account_id);
    $revalApLine = $reval1->lines->firstWhere('account_id', $this->apAccount->account_id);
    $revalFxLine = $reval1->lines->firstWhere('account_id', $this->fxAccount->account_id);

    expect($revalArLine->currency_code)->toBe('USD');
    expect((float) $revalArLine->debit)->toBe(1.000);
    expect($revalApLine->currency_code)->toBe('USD');
    expect((float) $revalApLine->credit)->toBe(0.500);
    // Net gain = +0.500 -> credit 4210
    expect((float) $revalFxLine->credit)->toBe(0.500);

    // Duplicate revaluation for same date refused
    expect(fn () => $fxService->postRevaluation('2026-12-10', $this->superAdmin->user_id))
        ->toThrow(DomainException::class, 'already exists');

    // Second revaluation on 2026-12-20 when USD rate moves to 0.395 adjusts ONLY the delta (+1.000 AR, -0.500 AP)
    ExchangeRate::create([
        'currency_code' => 'USD',
        'rate_date' => '2026-12-20',
        'rate_to_base' => 0.395000,
        'source' => 'MANUAL',
        'is_active' => true,
    ]);

    $reval2 = $fxService->postRevaluation('2026-12-20', $this->superAdmin->user_id, $this->branch->branch_id);
    expect($reval2)->not->toBeNull();
    $reval2Ar = $reval2->lines->firstWhere('account_id', $this->arAccount->account_id);
    $reval2Ap = $reval2->lines->firstWhere('account_id', $this->apAccount->account_id);
    expect($reval2Ar->currency_code)->toBe('USD');
    expect((float) $reval2Ar->debit)->toBe(1.000); // 79.000 - 78.000 (not 2.000)
    expect($reval2Ap->currency_code)->toBe('USD');
    expect((float) $reval2Ap->credit)->toBe(0.500); // 39.500 - 39.000 (not 1.000)

    // Reversed revaluation can be redone on the same date
    $journalService->reverse($reval2, $this->superAdmin->user_id, '2026-12-20', 'Redo revaluation');
    $reval2Redo = $fxService->postRevaluation('2026-12-20', $this->superAdmin->user_id, $this->branch->branch_id);
    expect($reval2Redo)->not->toBeNull();
    expect($reval2Redo->status)->toBe('POSTED');
    expect((float) $reval2Redo->lines->firstWhere('account_id', $this->arAccount->account_id)->debit)->toBe(1.000);
});

test('revaluation route authorization and Livewire screen posting work', function () {
    $this->actingAs($this->superAdmin)
        ->get(route('finance.revaluation'))
        ->assertOk()
        ->assertSee('Currency Revaluation')
        ->assertSee('Revaluation');

    $this->actingAs($this->noFinanceUser)
        ->get(route('finance.revaluation'))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($this->noFinanceUser)
        ->getJson(route('finance.revaluation'))
        ->assertStatus(403);

    $journalService = app(JournalService::class);
    $j = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Livewire Reval USD 100',
    ], [
        ['account_id' => $this->arAccount->account_id, 'currency_code' => 'USD', 'foreign_debit' => 100.000],
        ['account_id' => $this->salesAccount->account_id, 'currency_code' => 'OMR', 'credit' => 38.500],
    ], $this->superAdmin->user_id);
    $journalService->post($j, $this->superAdmin->user_id);

    ExchangeRate::create([
        'currency_code' => 'USD',
        'rate_date' => '2026-12-15',
        'rate_to_base' => 0.390000,
        'source' => 'MANUAL',
        'is_active' => true,
    ]);

    Livewire::actingAs($this->superAdmin)
        ->test(RevaluationManagement::class)
        ->set('as_of_date', '2026-12-15')
        ->assertSee('+0.500')
        ->call('openConfirmModal')
        ->assertSet('showConfirmModal', true)
        ->call('postRevaluation')
        ->assertSet('showConfirmModal', false)
        ->assertDispatched('notify');

    expect(JournalEntry::where('source_type', 'REVALUATION')->count())->toBe(1);
});

test('revaluation excludes Sales and Inventory foreign lines and includes mapped Bank account', function () {
    $journalService = app(JournalService::class);
    $fxService = app(ExchangeGainLossService::class);

    // USD line on Inventory (1140) and Sales (4110), plus USD line on Bank (1120)
    $j1 = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'USD Bank vs USD Sales',
    ], [
        ['account_id' => $this->bankAccount->account_id, 'currency_code' => 'USD', 'foreign_debit' => 100.000],
        ['account_id' => $this->salesAccount->account_id, 'currency_code' => 'USD', 'foreign_credit' => 100.000],
    ], $this->superAdmin->user_id);
    $journalService->post($j1, $this->superAdmin->user_id);

    $j2 = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'USD Inventory purchase against OMR cash',
    ], [
        ['account_id' => $this->inventoryAccount->account_id, 'currency_code' => 'USD', 'foreign_debit' => 100.000],
        ['account_id' => $this->cashAccount->account_id, 'currency_code' => 'OMR', 'credit' => 38.500],
    ], $this->superAdmin->user_id);
    $journalService->post($j2, $this->superAdmin->user_id);

    ExchangeRate::create([
        'currency_code' => 'USD',
        'rate_date' => '2026-12-10',
        'rate_to_base' => 0.390000,
        'source' => 'MANUAL',
        'is_active' => true,
    ]);

    $preview = $fxService->revaluationPreview('2026-12-10');
    $accountIds = collect($preview)->pluck('account_id')->all();

    expect($accountIds)->toContain($this->bankAccount->account_id);
    expect($accountIds)->not->toContain($this->salesAccount->account_id);
    expect($accountIds)->not->toContain($this->inventoryAccount->account_id);
    expect($preview)->toHaveCount(1);
    expect($preview[0]['adjustment'])->toBe(0.5);
});
