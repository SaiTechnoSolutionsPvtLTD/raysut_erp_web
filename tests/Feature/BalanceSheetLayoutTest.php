<?php

declare(strict_types=1);

use App\Exports\Finance\BalanceSheetExport;
use App\Livewire\Finance\BalanceSheetReport;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\User;
use App\Services\FinancialStatementsService;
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

    $journalService = app(JournalService::class);
    $jv = $journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'MANUAL',
        'narration' => 'Balance Sheet Layout Fixture',
    ], [
        ['account_id' => $this->accounts['1110'], 'currency_code' => 'OMR', 'debit' => 500.000, 'credit' => 0.0],
        ['account_id' => $this->accounts['2110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 150.000],
        ['account_id' => $this->accounts['3110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 250.000],
        ['account_id' => $this->accounts['4110'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 100.000],
    ], $this->admin->user_id);
    $this->jv = $journalService->post($jv, $this->admin->user_id);
});

test('Balance Sheet places Liabilities & Equity on the LEFT and Assets on the RIGHT in Livewire, Print, PDF, and Excel', function () {
    expect(config('finance.balance_sheet_liabilities_first'))->toBeTrue();

    // 1. Livewire Web View
    $component = Livewire::actingAs($this->admin)
        ->test(BalanceSheetReport::class)
        ->set('as_of', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id);

    $html = $component->html();
    $leftPos = strpos($html, 'data-bs-side="left" data-bs-section="liabilities-equity"');
    $rightPos = strpos($html, 'data-bs-side="right" data-bs-section="assets"');

    expect($leftPos)->not->toBeFalse()
        ->and($rightPos)->not->toBeFalse()
        ->and($leftPos)->toBeLessThan($rightPos);

    // Left chunk contains Liabilities & Equity + Profit + Subtotals; Right chunk contains Assets + Cash on Hand
    $leftChunk = substr($html, (int) $leftPos, (int) $rightPos - (int) $leftPos);
    $rightChunk = substr($html, (int) $rightPos);

    expect($leftChunk)->toContain('Liabilities')
        ->and($leftChunk)->toContain('Equity')
        ->and($leftChunk)->toContain('Current year profit / (loss)')
        ->and($leftChunk)->toContain('Total liabilities &amp; equity')
        ->and($rightChunk)->toContain('Assets')
        ->and($rightChunk)->toContain('Cash on Hand')
        ->and($rightChunk)->toContain('Total assets');

    // 2. A4 Print View
    $printResp = $this->actingAs($this->admin)->get(route('finance.reports.balance-sheet.print', [
        'as_of' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $printResp->assertOk();
    $printHtml = $printResp->getContent();
    $pLeft = strpos($printHtml, 'data-bs-side="left" data-bs-section="liabilities-equity"');
    $pRight = strpos($printHtml, 'data-bs-side="right" data-bs-section="assets"');

    expect($pLeft)->not->toBeFalse()
        ->and($pRight)->not->toBeFalse()
        ->and($pLeft)->toBeLessThan($pRight)
        ->and($printHtml)->toContain('TOTAL LIABILITIES &amp; EQUITY')
        ->and($printHtml)->toContain('TOTAL ASSETS');

    // 3. PDF Export
    $pdfResp = $this->actingAs($this->admin)->get(route('finance.reports.balance-sheet.pdf', [
        'as_of' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]));
    $pdfResp->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($pdfResp->getContent())->toStartWith('%PDF-');

    // 4. Excel Export
    $report = app(FinancialStatementsService::class)->balanceSheet('2026-12-03', [$this->branch->branch_id]);
    $exportRows = iterator_to_array((new BalanceSheetExport($report, 'Muscat', 'OMR'))->generator());

    expect($exportRows[0][0])->toContain('LIABILITIES & EQUITY | ASSETS')
        ->and($exportRows[4][0])->toBe('LIABILITIES')
        ->and($exportRows[4][5])->toBe('ASSETS');

    $grandRow = collect($exportRows)->first(fn ($r) => ($r[0] ?? '') === 'TOTAL LIABILITIES & EQUITY');
    expect($grandRow)->not->toBeNull()
        ->and($grandRow[5])->toBe('TOTAL ASSETS')
        ->and((float) $grandRow[3])->toBe(500.0)
        ->and((float) $grandRow[8])->toBe(500.0);

    $this->actingAs($this->admin)->get(route('finance.reports.balance-sheet.excel', [
        'as_of' => '2026-12-03',
        'branch_filter' => $this->branch->branch_id,
    ]))->assertOk();
});

test('Balance Sheet layout order can be flipped back via single config flag and keeps unbalanced warning', function () {
    config(['finance.balance_sheet_liabilities_first' => false]);

    JournalLine::where('journal_id', $this->jv->journal_id)
        ->where('account_id', $this->accounts['1110'])
        ->update(['debit' => 540.000]);

    $component = Livewire::actingAs($this->admin)
        ->test(BalanceSheetReport::class)
        ->set('as_of', '2026-12-03')
        ->set('branch_filter', (string) $this->branch->branch_id)
        ->assertSee('Unbalanced balance sheet: Total assets (540.000 OMR) do not equal total liabilities & equity (500.000 OMR). Difference: 40.000 OMR.');

    $html = $component->html();
    $leftAssets = strpos($html, 'data-bs-side="left" data-bs-section="assets"');
    $rightLiab = strpos($html, 'data-bs-side="right" data-bs-section="liabilities-equity"');

    expect($leftAssets)->not->toBeFalse()
        ->and($rightLiab)->not->toBeFalse()
        ->and($leftAssets)->toBeLessThan($rightLiab);
});
