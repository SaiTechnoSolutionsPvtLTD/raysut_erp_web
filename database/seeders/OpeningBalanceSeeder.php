<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\AccountMappingService;
use App\Services\CurrencyService;
use App\Services\JournalService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OpeningBalanceSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Refusing to run OpeningBalanceSeeder in production.');

            return;
        }

        if (ChartOfAccount::count() === 0) {
            $this->call(ChartOfAccountsSeeder::class);
        }
        if (DB::table('account_mappings')->count() === 0) {
            $this->call(AccountMappingSeeder::class);
        }

        $openPeriod = FiscalPeriod::query()
            ->where('status', 'OPEN')
            ->orderBy('start_date')
            ->first();

        if (! $openPeriod) {
            $this->command?->warn('No OPEN fiscal period found. Open a fiscal period first before seeding opening balances.');

            return;
        }

        $asOfDate = $openPeriod->start_date->toDateString();

        if (
            JournalEntry::where('reference_no', 'SEED-OB-001')->exists()
            || JournalEntry::where('source_type', 'OPENING_BALANCE')
                ->where('status', 'POSTED')
                ->whereDate('journal_date', $asOfDate)
                ->exists()
        ) {
            $this->command?->info("Opening balance seed already exists for {$asOfDate}.");

            return;
        }

        $userId = User::where('username', 'admin')->value('user_id') ?? User::value('user_id');
        $branch = Branch::where('branch_code', 'BR-MCT')->first() ?? Branch::first();
        if (! $branch || ! $userId) {
            $this->command?->warn('Missing branch or user record. Seed master data first.');

            return;
        }

        $controlIds = app(AccountMappingService::class)->accountIdsForKeys(['RECEIVABLE', 'PAYABLE']);
        $accountsByCode = ChartOfAccount::query()
            ->active()
            ->posting()
            ->when(! empty($controlIds), fn ($q) => $q->whereNotIn('account_id', $controlIds))
            ->whereIn('account_code', ['1110', '1120', '1140', '2130', '3110'])
            ->get()
            ->keyBy('account_code');

        $seedRows = [
            ['code' => '1110', 'debit' => 2500.000, 'credit' => 0.0],
            ['code' => '1120', 'debit' => 45000.000, 'credit' => 0.0],
            ['code' => '1140', 'debit' => 18500.000, 'credit' => 0.0],
            ['code' => '2130', 'debit' => 0.0, 'credit' => 3500.000],
            ['code' => '3110', 'debit' => 0.0, 'credit' => 62500.000],
        ];

        $baseCode = app(CurrencyService::class)->getBaseCurrencyCode();
        $lines = [];
        foreach ($seedRows as $row) {
            $acc = $accountsByCode->get($row['code']);
            if (! $acc) {
                $this->command?->warn("Account {$row['code']} missing or mapped as AR/AP control; aborting OpeningBalanceSeeder.");

                return;
            }
            $lines[] = [
                'account_id' => $acc->account_id,
                'currency_code' => $baseCode,
                'debit' => $row['debit'],
                'credit' => $row['credit'],
                'narration' => "Opening balance — {$acc->account_code} {$acc->account_name}",
            ];
        }

        /** @var JournalService $journalService */
        $journalService = app(JournalService::class);

        $posted = DB::transaction(function () use ($journalService, $asOfDate, $branch, $lines, $userId) {
            $draft = $journalService->createDraft([
                'journal_date' => $asOfDate,
                'branch_id' => $branch->branch_id,
                'source_type' => 'OPENING_BALANCE',
                'reference_no' => 'SEED-OB-001',
                'narration' => "Seed: Opening Balances as of {$asOfDate}",
            ], $lines, $userId);

            return $journalService->post($draft, $userId);
        });

        $this->command?->info("Seeded Opening Balance voucher {$posted->journal_number} ({$asOfDate}) totaling 66,000.000 {$baseCode}.");
    }
}
