<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\TaxAccountMapping;
use App\Models\TaxVatRate;
use App\Models\User;
use App\Services\JournalService;
use App\Services\TaxPostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();

    $this->superAdmin = User::where('username', 'admin')->firstOrFail();
    $this->branch = Branch::where('branch_code', 'BR-MCT')->first() ?? Branch::firstOrFail();

    $this->cashAccount = ChartOfAccount::where('account_code', '1110')->firstOrFail();
    $this->salesAccount = ChartOfAccount::where('account_code', '4110')->firstOrFail();
    $this->inventoryAccount = ChartOfAccount::where('account_code', '1140')->firstOrFail();
    $this->apAccount = ChartOfAccount::where('account_code', '2110')->firstOrFail();
    $this->inputVatAccount = ChartOfAccount::where('account_code', '1150')->firstOrFail();
    $this->outputVatAccount = ChartOfAccount::where('account_code', '2120')->firstOrFail();
});

test('seeded VAT account mappings exist for VAT-STD and VAT-ZERO', function () {
    $vatStd = TaxVatRate::where('tax_code', 'VAT-STD')->firstOrFail();
    $vatZero = TaxVatRate::where('tax_code', 'VAT-ZERO')->firstOrFail();

    $stdMapping = TaxAccountMapping::where('tax_rate_id', $vatStd->tax_rate_id)->first();
    expect($stdMapping)->not->toBeNull();
    expect($stdMapping->output_account_id)->toBe($this->outputVatAccount->account_id);
    expect($stdMapping->input_account_id)->toBe($this->inputVatAccount->account_id);

    $zeroMapping = TaxAccountMapping::where('tax_rate_id', $vatZero->tax_rate_id)->first();
    expect($zeroMapping)->not->toBeNull();
    expect($zeroMapping->output_account_id)->toBeNull();
    expect($zeroMapping->input_account_id)->toBeNull();
});

test('TaxPostingService resolveTaxRate resolves 5% and 0% and throws for unknown rate', function () {
    $taxService = app(TaxPostingService::class);

    $std = $taxService->resolveTaxRate(5.0, '2026-12-01');
    expect($std->tax_code)->toBe('VAT-STD');
    expect((float) $std->rate_percent)->toBe(5.0);

    $zero = $taxService->resolveTaxRate(0.0, '2026-12-01');
    expect($zero->tax_code)->toBe('VAT-ZERO');
    expect((float) $zero->rate_percent)->toBe(0.0);

    expect(fn () => $taxService->resolveTaxRate(12.0, '2026-12-01'))
        ->toThrow(DomainException::class, 'No VAT rate configured for 12%');
});

test('TaxPostingService vatLine uses 2120 for OUTPUT, 1150 for INPUT, and zeroRatedLine works where VAT-ZERO vatLine throws', function () {
    $taxService = app(TaxPostingService::class);

    $vatStd = $taxService->resolveTaxRate(5.0, '2026-12-01');
    $vatZero = $taxService->resolveTaxRate(0.0, '2026-12-01');

    $outLine = $taxService->vatLine($vatStd, 'OUTPUT', 100.000, 5.000, 'CREDIT');
    expect($outLine['account_id'])->toBe($this->outputVatAccount->account_id);
    expect($outLine['debit'])->toBe(0.0);
    expect($outLine['credit'])->toBe(5.0);
    expect($outLine['tax_rate_id'])->toBe($vatStd->tax_rate_id);
    expect($outLine['tax_base'])->toBe(100.0);
    expect($outLine['tax_amount'])->toBe(5.0);
    expect($outLine['vat_type'])->toBe('OUTPUT');

    $inLine = $taxService->vatLine($vatStd, 'INPUT', 200.000, 10.000, 'DEBIT');
    expect($inLine['account_id'])->toBe($this->inputVatAccount->account_id);
    expect($inLine['debit'])->toBe(10.0);
    expect($inLine['credit'])->toBe(0.0);
    expect($inLine['tax_rate_id'])->toBe($vatStd->tax_rate_id);
    expect($inLine['tax_base'])->toBe(200.0);
    expect($inLine['tax_amount'])->toBe(10.0);
    expect($inLine['vat_type'])->toBe('INPUT');

    expect(fn () => $taxService->vatLine($vatZero, 'OUTPUT', 100.000, 0.000, 'CREDIT'))
        ->toThrow(DomainException::class, 'No OUTPUT VAT account mapped');

    $zeroLine = $taxService->zeroRatedLine(
        $vatZero,
        'OUTPUT',
        $this->salesAccount->account_id,
        150.000,
        'CREDIT',
        'Harbor zero-rated sale'
    );
    expect($zeroLine['account_id'])->toBe($this->salesAccount->account_id);
    expect($zeroLine['credit'])->toBe(150.0);
    expect($zeroLine['tax_rate_id'])->toBe($vatZero->tax_rate_id);
    expect($zeroLine['tax_base'])->toBe(150.0);
    expect($zeroLine['tax_amount'])->toBe(0.0);
    expect($zeroLine['vat_type'])->toBe('OUTPUT');
    expect($zeroLine['narration'])->toBe('Harbor zero-rated sale');
});

test('JournalService stores tax fields on post and preserves them on reverse while rejecting invalid vat_type', function () {
    $journalService = app(JournalService::class);
    $taxService = app(TaxPostingService::class);

    $vatStd = $taxService->resolveTaxRate(5.0, '2026-12-01');
    $vatLine = $taxService->vatLine($vatStd, 'OUTPUT', 100.000, 5.000, 'CREDIT');

    // Invalid vat_type is rejected
    $invalidVatLine = array_merge($vatLine, ['vat_type' => 'INVALID']);
    expect(fn () => $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Invalid VAT type',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 105.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 100.000],
        $invalidVatLine,
    ], $this->superAdmin->user_id))
        ->toThrow(DomainException::class, 'VAT type');

    // Valid VAT draft -> post -> reverse
    $draft = $journalService->createDraft([
        'journal_date' => '2026-12-01',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Taxable sale with 5% VAT',
    ], [
        ['account_id' => $this->cashAccount->account_id, 'debit' => 105.000, 'credit' => 0],
        ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 100.000],
        $vatLine,
    ], $this->superAdmin->user_id);

    $posted = $journalService->post($draft, $this->superAdmin->user_id);
    $postedVatLine = $posted->lines->firstWhere('account_id', $this->outputVatAccount->account_id);

    expect($postedVatLine->tax_rate_id)->toBe($vatStd->tax_rate_id);
    expect((float) $postedVatLine->tax_base)->toBe(100.000);
    expect((float) $postedVatLine->tax_amount)->toBe(5.000);
    expect($postedVatLine->vat_type)->toBe('OUTPUT');

    $reversal = $journalService->reverse($posted, $this->superAdmin->user_id, '2026-12-02', 'Void sale');
    $revVatLine = $reversal->lines->firstWhere('account_id', $this->outputVatAccount->account_id);

    // Magnitudes kept unchanged while debit/credit swapped
    expect((float) $revVatLine->debit)->toBe(5.000);
    expect((float) $revVatLine->credit)->toBe(0.000);
    expect($revVatLine->tax_rate_id)->toBe($vatStd->tax_rate_id);
    expect((float) $revVatLine->tax_base)->toBe(100.000);
    expect((float) $revVatLine->tax_amount)->toBe(5.000);
    expect($revVatLine->vat_type)->toBe('OUTPUT');
});
