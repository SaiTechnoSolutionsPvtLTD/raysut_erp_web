<?php

declare(strict_types=1);

use App\Models\ChartOfAccount;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
use App\Models\User;
use Database\Seeders\AccountsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->superAdmin = User::where('username', 'admin')->firstOrFail();
});

test('accounts demo seeder is idempotent and populates balanced december 01 accounts data', function () {
    Artisan::call('db:seed', ['--class' => AccountsDemoSeeder::class]);
    $firstJournalCount = JournalEntry::count();
    $firstAccountCount = ChartOfAccount::count();
    $firstRateCount = ExchangeRate::count();

    expect($firstJournalCount)->toBe(12); // 10 posted/draft + 1 reversed + 1 reversal
    expect($firstAccountCount)->toBeGreaterThanOrEqual(35);
    expect($firstRateCount)->toBe(9);

    // Re-running must remain idempotent
    Artisan::call('db:seed', ['--class' => AccountsDemoSeeder::class]);
    expect(JournalEntry::count())->toBe($firstJournalCount);
    expect(ChartOfAccount::count())->toBe($firstAccountCount);
    expect(ExchangeRate::count())->toBe($firstRateCount);

    // Posted + Reversed ledger lines must balance to OMR 0.000 difference
    $totals = DB::table('journal_lines')
        ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
        ->whereIn('journal_entries.status', ['POSTED', 'REVERSED'])
        ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as total_debit, COALESCE(SUM(journal_lines.credit), 0) as total_credit')
        ->first();

    expect(round((float) $totals->total_debit, 3))->toBe(round((float) $totals->total_credit, 3));

    // Accounts Dashboard & General Ledger & Journal Entries & Exchange Rates render cleanly
    $dashboard = $this->actingAs($this->superAdmin)->get(route('finance.dashboard'));
    $dashboard->assertOk();
    $dashboard->assertSee('Balanced');
    $dashboard->assertSee('December 2026');
    $dashboard->assertSee('Open for posting');
    $dashboard->assertSee('Seed: Muscat Retail POS Daily Sales');

    $this->actingAs($this->superAdmin)->get(route('finance.chart-of-accounts'))->assertOk()->assertSee('Bank Muscat Corporate Account');
    $this->actingAs($this->superAdmin)->get(route('finance.journal-entries'))->assertOk()->assertSee('Seed: December Cold Storage');
    $this->actingAs($this->superAdmin)->get(route('finance.general-ledger'))->assertOk();
    $this->actingAs($this->superAdmin)->get(route('finance.exchange-rates'))->assertOk()->assertSee('0.488000');
});
