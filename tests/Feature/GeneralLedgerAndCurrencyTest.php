<?php

namespace Tests\Feature;

use App\Livewire\Finance\ChartOfAccountsManagement;
use App\Livewire\Finance\GeneralLedgerReport;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\CurrencyService;
use App\Services\JournalService;
use App\Services\LedgerService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GeneralLedgerAndCurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $staffUser;
    protected ChartOfAccount $cashAccount;
    protected ChartOfAccount $salesAccount;
    protected ChartOfAccount $expenseAccount;
    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->superAdmin = User::where('username', 'admin')->first()
            ?? User::factory()->create(['full_name' => 'Super Admin', 'username' => 'admin']);

        $this->staffUser = User::factory()->create([
            'full_name' => 'Regular Staff',
            'username' => 'staff_user',
        ]);

        $this->branch = Branch::first() ?? Branch::create([
            'company_id' => 1,
            'branch_code' => 'BR-HQ',
            'branch_name' => 'Headquarters',
            'branch_type' => 'RETAIL',
            'city' => 'Muscat',
            'is_active' => true,
        ]);

        $this->cashAccount = ChartOfAccount::where('account_code', '101001')->first()
            ?? ChartOfAccount::create([
                'account_code' => '101001',
                'account_name' => 'Main Cash Till',
                'account_type_id' => 1,
                'is_group' => false,
                'is_active' => true,
            ]);

        $this->salesAccount = ChartOfAccount::where('account_code', '401001')->first()
            ?? ChartOfAccount::create([
                'account_code' => '401001',
                'account_name' => 'Retail Sales Revenue',
                'account_type_id' => 4,
                'is_group' => false,
                'is_active' => true,
            ]);

        $this->expenseAccount = ChartOfAccount::where('account_code', '501001')->first()
            ?? ChartOfAccount::create([
                'account_code' => '501001',
                'account_name' => 'Office Expenses',
                'account_type_id' => 5,
                'is_group' => false,
                'is_active' => true,
            ]);
    }

    public function test_chart_of_accounts_cannot_delete_account_with_journal_entries(): void
    {
        $leafAccount = ChartOfAccount::create([
            'account_code' => '109901',
            'account_name' => 'Temporary Clearing',
            'account_type_id' => 1,
            'is_group' => false,
            'is_active' => true,
            'is_system' => false,
        ]);

        $this->actingAs($this->superAdmin);

        // First open delete modal while account has no entries (tests executeDelete guard if entries appear later)
        $component = Livewire::test(ChartOfAccountsManagement::class)
            ->call('confirmDelete', $leafAccount->account_id)
            ->assertSet('showDeleteModal', true);

        $journalService = app(JournalService::class);
        $journalService->createDraft([
            'journal_date' => '2026-03-15',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Draft using leaf account',
        ], [
            ['account_id' => $leafAccount->account_id, 'debit' => 25.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 25.000],
        ], $this->superAdmin->user_id);

        // executeDelete must block
        $component
            ->call('executeDelete')
            ->assertSet('showDeleteModal', false)
            ->assertSee("Cannot delete account '109901' because it has journal entries. Deactivate it instead.");

        // confirmDelete must also block and not open modal
        Livewire::test(ChartOfAccountsManagement::class)
            ->call('confirmDelete', $leafAccount->account_id)
            ->assertSet('showDeleteModal', false)
            ->assertSee("Cannot delete account '109901' because it has journal entries. Deactivate it instead.");

        $this->assertDatabaseHas('chart_of_accounts', ['account_id' => $leafAccount->account_id]);
    }

    public function test_ledger_service_calculates_opening_running_closing_and_excludes_drafts(): void
    {
        $journalService = app(JournalService::class);
        $ledgerService = app(LedgerService::class);

        // Before period (2026-02-10): +100.000 Dr on cash, +100.000 Cr on sales
        $j1 = $journalService->createDraft([
            'journal_date' => '2026-02-10',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Opening cash sale',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 100.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 100.000],
        ], $this->superAdmin->user_id);
        $journalService->post($j1, $this->superAdmin->user_id);

        // In period (2026-03-05): +50.000 Dr on cash
        $j2 = $journalService->createDraft([
            'journal_date' => '2026-03-05',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'March cash sale',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 50.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 50.000],
        ], $this->superAdmin->user_id);
        $journalService->post($j2, $this->superAdmin->user_id);

        // In period (2026-03-10): -30.000 Cr on cash (expense paid)
        $j3 = $journalService->createDraft([
            'journal_date' => '2026-03-10',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Office expense paid',
        ], [
            ['account_id' => $this->expenseAccount->account_id, 'debit' => 30.000, 'credit' => 0],
            ['account_id' => $this->cashAccount->account_id, 'debit' => 0, 'credit' => 30.000],
        ], $this->superAdmin->user_id);
        $journalService->post($j3, $this->superAdmin->user_id);

        // DRAFT entry in period: must be excluded
        $journalService->createDraft([
            'journal_date' => '2026-03-12',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Unposted draft sale',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 999.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 999.000],
        ], $this->superAdmin->user_id);

        // Cash ledger (DEBIT-normal) for March 2026
        $cashLedger = $ledgerService->accountLedger($this->cashAccount->account_id, '2026-03-01', '2026-03-31');

        $this->assertEquals('DEBIT', $cashLedger['normal_balance']);
        $this->assertEquals(100.000, $cashLedger['opening_balance']);
        $this->assertEquals('Dr', $cashLedger['opening_side']);
        $this->assertCount(2, $cashLedger['lines']);
        $this->assertEquals(150.000, $cashLedger['lines'][0]['running_balance']);
        $this->assertEquals('Dr', $cashLedger['lines'][0]['running_side']);
        $this->assertEquals(120.000, $cashLedger['lines'][1]['running_balance']);
        $this->assertEquals('Dr', $cashLedger['lines'][1]['running_side']);
        $this->assertEquals(50.000, $cashLedger['period_debit']);
        $this->assertEquals(30.000, $cashLedger['period_credit']);
        $this->assertEquals(120.000, $cashLedger['closing_balance']);
        $this->assertEquals('Dr', $cashLedger['closing_side']);

        // Sales ledger (CREDIT-normal) for March 2026
        $salesLedger = $ledgerService->accountLedger($this->salesAccount->account_id, '2026-03-01', '2026-03-31');
        $this->assertEquals('CREDIT', $salesLedger['normal_balance']);
        $this->assertEquals(100.000, $salesLedger['opening_balance']);
        $this->assertEquals('Cr', $salesLedger['opening_side']);
        $this->assertCount(1, $salesLedger['lines']);
        $this->assertEquals(150.000, $salesLedger['closing_balance']);
        $this->assertEquals('Cr', $salesLedger['closing_side']);
    }

    public function test_ledger_shows_both_reversed_original_and_reversing_entry_netting_to_zero(): void
    {
        $journalService = app(JournalService::class);
        $ledgerService = app(LedgerService::class);

        $j = $journalService->createDraft([
            'journal_date' => '2026-04-01',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Original posted entry',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 75.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 75.000],
        ], $this->superAdmin->user_id);
        $posted = $journalService->post($j, $this->superAdmin->user_id);

        $journalService->reverse($posted, $this->superAdmin->user_id, '2026-04-02', 'Mistake');

        $ledger = $ledgerService->accountLedger($this->cashAccount->account_id, '2026-04-01', '2026-04-02');

        $this->assertCount(2, $ledger['lines']);
        $this->assertEquals(75.000, $ledger['lines'][0]['debit']);
        $this->assertEquals(75.000, $ledger['lines'][0]['running_balance']);
        $this->assertEquals(75.000, $ledger['lines'][1]['credit']);
        $this->assertEquals(0.0, $ledger['lines'][1]['running_balance']);
        $this->assertEquals(75.000, $ledger['period_debit']);
        $this->assertEquals(75.000, $ledger['period_credit']);
        $this->assertEquals(0.0, $ledger['closing_balance']);
    }

    public function test_general_ledger_report_screen_renders_and_shows_balances(): void
    {
        $journalService = app(JournalService::class);
        $j = $journalService->createDraft([
            'journal_date' => '2026-05-10',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'GL Screen Verification Entry',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 88.250, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 88.250],
        ], $this->superAdmin->user_id);
        $posted = $journalService->post($j, $this->superAdmin->user_id);

        // Unauthenticated redirects to login
        $this->get('/finance/general-ledger')->assertRedirect(route('login'));

        // Staff without permission redirects to dashboard
        $this->actingAs($this->staffUser);
        $this->get('/finance/general-ledger')->assertRedirect(route('dashboard'));

        // Super Admin can view
        $this->actingAs($this->superAdmin);
        $this->get('/finance/general-ledger')
            ->assertOk()
            ->assertSee('General Ledger');

        Livewire::test(GeneralLedgerReport::class)
            ->assertOk()
            ->call('generateReport')
            ->assertHasErrors(['account_id'])
            ->call('selectAccount', $this->cashAccount->account_id)
            ->set('date_from', '2026-05-01')
            ->set('date_to', '2026-05-31')
            ->assertSee($posted->journal_number)
            ->assertSee('GL Screen Verification Entry')
            ->assertSee('88.250')
            ->assertSee('Dr');
    }

    public function test_currencies_and_exchange_rates_seeded_correctly(): void
    {
        $omr = Currency::find('OMR');
        $this->assertNotNull($omr);
        $this->assertTrue($omr->is_base);
        $this->assertEquals(3, $omr->decimal_places);

        foreach (['GBP', 'EUR', 'USD'] as $code) {
            $curr = Currency::find($code);
            $this->assertNotNull($curr, "Currency {$code} missing");
            $this->assertFalse($curr->is_base);
            $this->assertEquals(2, $curr->decimal_places);
            $this->assertTrue($curr->exchangeRates()->exists());
        }
    }

    public function test_currency_service_get_rate_logic(): void
    {
        $currencyService = app(CurrencyService::class);

        // Base currency always returns 1.0
        $this->assertEquals(1.0, $currencyService->getRate('OMR', '2026-01-01'));
        $this->assertEquals(1.0, $currencyService->getRate('omr', '2026-12-01'));

        // Foreign currency returns seeded rate on 2026-12-01
        $this->assertEquals(0.385000, $currencyService->getRate('USD', '2026-12-01'));

        // Add newer active rate and inactive rate
        ExchangeRate::create([
            'currency_code' => 'USD',
            'rate_to_base' => 0.390000,
            'rate_date' => '2026-12-05',
            'source' => 'MANUAL',
            'is_active' => true,
        ]);
        ExchangeRate::create([
            'currency_code' => 'USD',
            'rate_to_base' => 0.500000,
            'rate_date' => '2026-12-10',
            'source' => 'MANUAL',
            'is_active' => false,
        ]);

        // On 2026-12-04 -> gets 2026-12-01 rate
        $this->assertEquals(0.385000, $currencyService->getRate('USD', '2026-12-04'));
        // On 2026-12-05 -> gets 2026-12-05 rate
        $this->assertEquals(0.390000, $currencyService->getRate('USD', '2026-12-05'));
        // On 2026-12-12 -> ignores inactive 2026-12-10 rate and gets 2026-12-05 rate
        $this->assertEquals(0.390000, $currencyService->getRate('USD', '2026-12-12'));

        // Before earliest rate -> throws DomainException
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage("No active exchange rate found for currency 'USD'");
        $currencyService->getRate('USD', '2026-11-30');
    }

    public function test_journal_lines_default_to_omr_and_existing_posting_works(): void
    {
        $journalService = app(JournalService::class);

        $draft = $journalService->createDraft([
            'journal_date' => '2026-06-01',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'OMR line defaults check',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 45.125, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 45.125],
        ], $this->superAdmin->user_id);

        $posted = $journalService->post($draft, $this->superAdmin->user_id);
        $line = $posted->lines->first();

        $this->assertEquals('OMR', $line->currency_code);
        $this->assertEquals(1.0, (float) $line->exchange_rate);
        $this->assertNull($line->foreign_debit);
        $this->assertNull($line->foreign_credit);
        $this->assertEquals(45.125, (float) $line->debit);
    }

    public function test_general_ledger_report_defaults_to_desc_and_toggles_asc_while_keeping_running_balance(): void
    {
        $journalService = app(JournalService::class);

        $d1 = $journalService->createDraft([
            'journal_date' => '2026-06-05',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'First GL entry',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 100.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 100.000],
        ], $this->superAdmin->user_id);
        $p1 = $journalService->post($d1, $this->superAdmin->user_id);

        $d2 = $journalService->createDraft([
            'journal_date' => '2026-06-10',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Second GL entry',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 50.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 50.000],
        ], $this->superAdmin->user_id);
        $p2 = $journalService->post($d2, $this->superAdmin->user_id);

        $this->actingAs($this->superAdmin);

        Livewire::test(GeneralLedgerReport::class)
            ->call('selectAccount', $this->cashAccount->account_id)
            ->set('date_from', '2026-06-01')
            ->set('date_to', '2026-06-30')
            ->assertSet('sortDirection', 'desc')
            ->assertViewHas('ledger', function ($ledger) use ($p1, $p2) {
                $lines = $ledger['lines'];
                return count($lines) === 2
                    && $lines[0]['journal_number'] === $p2->journal_number
                    && round((float) $lines[0]['running_balance'], 3) === 150.000
                    && $lines[1]['journal_number'] === $p1->journal_number
                    && round((float) $lines[1]['running_balance'], 3) === 100.000;
            })
            ->call('toggleSortDirection')
            ->assertSet('sortDirection', 'asc')
            ->assertViewHas('ledger', function ($ledger) use ($p1, $p2) {
                $lines = $ledger['lines'];
                return count($lines) === 2
                    && $lines[0]['journal_number'] === $p1->journal_number
                    && $lines[1]['journal_number'] === $p2->journal_number;
            });
    }
}
