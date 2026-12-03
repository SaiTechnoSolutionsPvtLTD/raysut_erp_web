<?php

namespace Tests\Feature;

use App\Livewire\Finance\JournalEntryManagement;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\JournalService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class JournalEntryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $staffUser;
    protected ChartOfAccount $cashAccount;
    protected ChartOfAccount $salesAccount;
    protected ChartOfAccount $groupAccount;
    protected ChartOfAccount $inactiveAccount;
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

        // Posting accounts
        $this->cashAccount = ChartOfAccount::where('account_code', '101001')->first()
            ?? ChartOfAccount::create([
                'account_code' => '101001',
                'account_name' => 'Main Cash Till',
                'account_type_id' => 1, // Asset
                'is_group' => false,
                'is_active' => true,
            ]);

        $this->salesAccount = ChartOfAccount::where('account_code', '401001')->first()
            ?? ChartOfAccount::create([
                'account_code' => '401001',
                'account_name' => 'Retail Sales Revenue',
                'account_type_id' => 4, // Income
                'is_group' => false,
                'is_active' => true,
            ]);

        // Header / Group account
        $this->groupAccount = ChartOfAccount::where('account_code', '100000')->first()
            ?? ChartOfAccount::create([
                'account_code' => '100000',
                'account_name' => 'Current Assets Header',
                'account_type_id' => 1,
                'is_group' => true,
                'is_active' => true,
            ]);

        // Inactive account
        $this->inactiveAccount = ChartOfAccount::create([
            'account_code' => '999999',
            'account_name' => 'Inactive Test Account',
            'account_type_id' => 1,
            'is_group' => false,
            'is_active' => false,
        ]);
    }

    public function test_cannot_create_draft_with_unbalanced_lines(): void
    {
        $service = app(JournalService::class);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Journal entry is not balanced');

        $service->createDraft([
            'journal_date' => '2026-03-15',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Unbalanced entry test',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 100.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 95.000],
        ], $this->superAdmin->user_id);
    }

    public function test_cannot_create_draft_with_inactive_or_group_account(): void
    {
        $service = app(JournalService::class);

        // Group account test
        try {
            $service->createDraft([
                'journal_date' => '2026-03-15',
                'branch_id' => $this->branch->branch_id,
                'narration' => 'Group account test',
            ], [
                ['account_id' => $this->groupAccount->account_id, 'debit' => 50.000, 'credit' => 0],
                ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 50.000],
            ], $this->superAdmin->user_id);
            $this->fail('Expected exception for group account');
        } catch (DomainException $e) {
            $this->assertStringContainsString('header group account', $e->getMessage());
        }

        // Inactive account test
        try {
            $service->createDraft([
                'journal_date' => '2026-03-15',
                'branch_id' => $this->branch->branch_id,
                'narration' => 'Inactive account test',
            ], [
                ['account_id' => $this->inactiveAccount->account_id, 'debit' => 50.000, 'credit' => 0],
                ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 50.000],
            ], $this->superAdmin->user_id);
            $this->fail('Expected exception for inactive account');
        } catch (DomainException $e) {
            $this->assertStringContainsString('inactive', $e->getMessage());
        }
    }

    public function test_cannot_create_draft_with_both_debit_and_credit_on_same_line(): void
    {
        $service = app(JournalService::class);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('either a positive debit OR credit');

        $service->createDraft([
            'journal_date' => '2026-03-15',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Both debit and credit line test',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 50.000, 'credit' => 20.000],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 30.000],
        ], $this->superAdmin->user_id);
    }

    public function test_cannot_create_draft_outside_open_fiscal_period(): void
    {
        $service = app(JournalService::class);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('No open fiscal period found');

        $service->createDraft([
            'journal_date' => '2030-01-01',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Future date outside period',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 50.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 50.000],
        ], $this->superAdmin->user_id);
    }

    public function test_can_create_valid_draft_journal_entry(): void
    {
        $service = app(JournalService::class);

        $journal = $service->createDraft([
            'journal_date' => '2026-03-15',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Valid manual entry test',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 125.500, 'credit' => 0, 'narration' => 'Cash in'],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 125.500, 'narration' => 'Sales revenue'],
        ], $this->superAdmin->user_id);

        $this->assertEquals('DRAFT', $journal->status);
        $this->assertNull($journal->journal_number);
        $this->assertEquals(125.500, (float) $journal->total_debit);
        $this->assertEquals(125.500, (float) $journal->total_credit);
        $this->assertCount(2, $journal->lines);
        $this->assertEquals($this->branch->branch_id, $journal->branch_id);
    }

    public function test_can_update_draft_journal_entry(): void
    {
        $service = app(JournalService::class);

        $journal = $service->createDraft([
            'journal_date' => '2026-03-15',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Initial draft',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 50.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 50.000],
        ], $this->superAdmin->user_id);

        $updated = $service->updateDraft($journal, [
            'journal_date' => '2026-03-20',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Updated draft narration',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 75.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 75.000],
        ], $this->superAdmin->user_id);

        $this->assertEquals('Updated draft narration', $updated->narration);
        $this->assertEquals(75.000, (float) $updated->total_debit);
        $this->assertEquals('2026-03-20', $updated->journal_date->format('Y-m-d'));
    }

    public function test_can_post_balanced_draft_journal_entry_and_receives_journal_number(): void
    {
        $service = app(JournalService::class);

        $journal = $service->createDraft([
            'journal_date' => '2026-03-15',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Entry to be posted',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 200.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 200.000],
        ], $this->superAdmin->user_id);

        $this->assertNull($journal->journal_number);

        $posted = $service->post($journal, $this->superAdmin->user_id);

        $this->assertEquals('POSTED', $posted->status);
        $this->assertNotNull($posted->journal_number);
        $this->assertStringStartsWith('JV-', $posted->journal_number);
        $this->assertEquals($this->superAdmin->user_id, $posted->posted_by);
        $this->assertNotNull($posted->posted_at);
    }

    public function test_posted_journal_entry_cannot_be_edited_or_deleted(): void
    {
        $service = app(JournalService::class);

        $journal = $service->createDraft([
            'journal_date' => '2026-03-15',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Locked entry test',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 100.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 100.000],
        ], $this->superAdmin->user_id);

        $posted = $service->post($journal, $this->superAdmin->user_id);

        // Edit attempt
        try {
            $service->updateDraft($posted, [
                'journal_date' => '2026-03-16',
                'narration' => 'Attempted edit',
            ], [
                ['account_id' => $this->cashAccount->account_id, 'debit' => 100.000, 'credit' => 0],
                ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 100.000],
            ]);
            $this->fail('Expected exception when editing posted entry');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Only draft journal entries can be edited', $e->getMessage());
        }

        // Delete attempt
        try {
            $service->deleteDraft($posted);
            $this->fail('Expected exception when deleting posted entry');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Only draft journal entries can be deleted', $e->getMessage());
        }
    }

    public function test_can_reverse_posted_journal_entry_and_marks_original_reversed(): void
    {
        $service = app(JournalService::class);

        $journal = $service->createDraft([
            'journal_date' => '2026-03-15',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Entry to be reversed',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 300.000, 'credit' => 0, 'narration' => 'Debit Cash'],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 300.000, 'narration' => 'Credit Sales'],
        ], $this->superAdmin->user_id);

        $posted = $service->post($journal, $this->superAdmin->user_id);

        $reversing = $service->reverse(
            $posted,
            userId: $this->superAdmin->user_id,
            reversalDate: '2026-03-16',
            reason: 'Correction of error'
        );

        // Check original entry
        $posted->refresh();
        $this->assertEquals('REVERSED', $posted->status);

        // Check reversing entry
        $this->assertEquals('POSTED', $reversing->status);
        $this->assertEquals($posted->journal_id, $reversing->reversed_of_journal_id);
        $this->assertStringStartsWith('JV-', $reversing->journal_number);
        $this->assertStringContainsString('Reversal of', $reversing->narration);
        $this->assertEquals(300.000, (float) $reversing->total_debit);
        $this->assertEquals(300.000, (float) $reversing->total_credit);

        // Check swapped lines
        $reversingLines = $reversing->lines;
        $cashLine = $reversingLines->firstWhere('account_id', $this->cashAccount->account_id);
        $salesLine = $reversingLines->firstWhere('account_id', $this->salesAccount->account_id);

        $this->assertEquals(0, (float) $cashLine->debit);
        $this->assertEquals(300.000, (float) $cashLine->credit);

        $this->assertEquals(300.000, (float) $salesLine->debit);
        $this->assertEquals(0, (float) $salesLine->credit);
    }

    public function test_cannot_reverse_already_reversed_entry(): void
    {
        $service = app(JournalService::class);

        $journal = $service->createDraft([
            'journal_date' => '2026-03-15',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Double reversal test',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 50.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 50.000],
        ], $this->superAdmin->user_id);

        $posted = $service->post($journal, $this->superAdmin->user_id);

        $service->reverse($posted, userId: $this->superAdmin->user_id);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Only posted journal entries can be reversed');

        $service->reverse($posted, userId: $this->superAdmin->user_id);
    }

    public function test_livewire_journal_entry_management_renders_and_filters(): void
    {
        $service = app(JournalService::class);

        $draft = $service->createDraft([
            'journal_date' => '2026-03-10',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Special March Journal Alpha',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 10.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 10.000],
        ], $this->superAdmin->user_id);

        $posted = $service->createDraft([
            'journal_date' => '2026-03-12',
            'branch_id' => $this->branch->branch_id,
            'narration' => 'Special March Journal Beta',
        ], [
            ['account_id' => $this->cashAccount->account_id, 'debit' => 20.000, 'credit' => 0],
            ['account_id' => $this->salesAccount->account_id, 'debit' => 0, 'credit' => 20.000],
        ], $this->superAdmin->user_id);
        $posted = $service->post($posted, $this->superAdmin->user_id);

        $this->actingAs($this->superAdmin);

        Livewire::test(JournalEntryManagement::class)
            ->assertOk()
            ->assertSee('Manual Journal Entries')
            ->assertSee('Special March Journal Alpha')
            ->assertSee('Special March Journal Beta')
            ->set('status_filter', 'POSTED')
            ->assertSee('Special March Journal Beta')
            ->assertDontSee('Special March Journal Alpha')
            ->set('status_filter', '')
            ->set('search', 'Alpha')
            ->assertSee('Special March Journal Alpha')
            ->assertDontSee('Special March Journal Beta');
    }

    public function test_livewire_can_save_draft_and_post(): void
    {
        $this->actingAs($this->superAdmin);

        Livewire::test(JournalEntryManagement::class)
            ->call('openCreateModal')
            ->set('journal_date', '2026-03-15')
            ->set('branch_id', $this->branch->branch_id)
            ->set('narration', 'Livewire Created Entry')
            ->set('lines.0.account_id', $this->cashAccount->account_id)
            ->set('lines.0.debit', '150.000')
            ->set('lines.0.credit', '')
            ->set('lines.1.account_id', $this->salesAccount->account_id)
            ->set('lines.1.debit', '')
            ->set('lines.1.credit', '150.000')
            ->assertSet('isBalanced', true)
            ->call('saveAndPost')
            ->assertDispatched('notify');

        $journal = JournalEntry::where('narration', 'Livewire Created Entry')->first();
        $this->assertNotNull($journal);
        $this->assertEquals('POSTED', $journal->status);
        $this->assertNotNull($journal->journal_number);
        $this->assertEquals(150.000, (float) $journal->total_debit);
    }

    public function test_permission_checks_for_journal_entries(): void
    {
        // Unauthenticated access redirects to login
        $this->get('/finance/journal-entries')
            ->assertRedirect(route('login'));

        // Staff without 'Finance — Core Accounting' permission gets redirected
        $this->actingAs($this->staffUser);
        $this->get('/finance/journal-entries')
            ->assertRedirect(route('dashboard'));

        // Super Admin gets access
        $this->actingAs($this->superAdmin);
        $this->get('/finance/journal-entries')
            ->assertOk();
    }
}
