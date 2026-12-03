<?php

namespace Database\Seeders;

use App\Models\AccountGroup;
use App\Models\AccountType;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Company;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccountsDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            if (isset($this->command)) {
                $this->command->warn('Refusing to run AccountsDemoSeeder in production.');
            }
            return;
        }

        DB::transaction(function () {
            $company = Company::first() ?? Company::create([
                'company_name' => 'Raysut Marketing & Supply Co. LLC (RMSC)',
                'base_currency_code' => 'OMR',
                'is_active' => true,
            ]);

            if (ChartOfAccount::count() === 0) {
                $this->call(ChartOfAccountsSeeder::class);
            }

            $user = User::where('username', 'admin')->first() ?? User::first();
            $userId = $user?->user_id;

            $branchMct = Branch::where('branch_code', 'BR-MCT')->first() ?? Branch::first();
            $branchSll = Branch::where('branch_code', 'BR-SLL')->first() ?? $branchMct;
            $branchSoh = Branch::where('branch_code', 'BR-SOH')->first() ?? $branchMct;

            // 1. Ensure 2026-12 exchange rates + November rate history exist
            $this->seedExchangeRates();

            // 2. Extend starter Chart of Accounts with operational headers & posting accounts
            $accounts = $this->seedOperationalAccounts();

            // 3. Seed balanced sample journals (November + 01 Dec 2026), idempotently
            if (JournalEntry::where('narration', 'Seed: Opening Equity & Bank Capitalization')->exists()) {
                return;
            }

            // Ensure December 2026 fiscal period is OPEN before posting
            $decPeriod = FiscalPeriod::where('status', 'OPEN')
                ->whereDate('start_date', '<=', '2026-12-01')
                ->whereDate('end_date', '>=', '2026-12-01')
                ->first();

            if (! $decPeriod) {
                return;
            }

            /** @var JournalService $journalService */
            $journalService = app(JournalService::class);

            // Journal 1: Opening Equity & Bank Capitalization (Nov 05, POSTED)
            $j1 = $journalService->createDraft([
                'journal_date' => '2026-11-05',
                'branch_id' => $branchMct?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Opening Equity & Bank Capitalization',
            ], [
                ['account_id' => $accounts['1170']->account_id, 'debit' => 50000.000, 'credit' => 0, 'narration' => 'Corporate bank opening balance'],
                ['account_id' => $accounts['1110']->account_id, 'debit' => 2500.000, 'credit' => 0, 'narration' => 'Branch counter cash float'],
                ['account_id' => $accounts['3120']->account_id, 'debit' => 0, 'credit' => 52500.000, 'narration' => 'Paid-up share capital'],
            ], $userId);
            $journalService->post($j1, $userId);

            // Journal 2: Opening Inventory & Supplier Balances (Nov 12, POSTED)
            $j2 = $journalService->createDraft([
                'journal_date' => '2026-11-12',
                'branch_id' => $branchMct?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Opening Inventory Stock & Supplier Payables',
            ], [
                ['account_id' => $accounts['1140']->account_id, 'debit' => 18400.000, 'credit' => 0, 'narration' => 'Bonded & duty-paid stock opening valuation'],
                ['account_id' => $accounts['2110']->account_id, 'debit' => 0, 'credit' => 12000.000, 'narration' => 'Opening supplier payables'],
                ['account_id' => $accounts['3110']->account_id, 'debit' => 0, 'credit' => 6400.000, 'narration' => 'Opening retained earnings'],
            ], $userId);
            $journalService->post($j2, $userId);

            // Journal 3: Imported Stock Purchase in GBP (Nov 20, POSTED, Multi-Currency)
            $j3 = $journalService->createDraft([
                'journal_date' => '2026-11-20',
                'branch_id' => $branchMct?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Imported Spirits Supplier Shipment (GBP 10,000.00 @ 0.488000)',
            ], [
                ['account_id' => $accounts['1140']->account_id, 'debit' => 4880.000, 'credit' => 0, 'narration' => 'Stock receipt in bonded store (GBP 10,000)'],
                ['account_id' => $accounts['2110']->account_id, 'debit' => 0, 'credit' => 4880.000, 'narration' => 'UK supplier payable (GBP 10,000)'],
            ], $userId);
            foreach ($j3->lines as $line) {
                $line->update([
                    'currency_code' => 'GBP',
                    'exchange_rate' => 0.488000,
                    'foreign_debit' => (float) $line->debit > 0 ? 10000.000 : null,
                    'foreign_credit' => (float) $line->credit > 0 ? 10000.000 : null,
                ]);
            }
            $journalService->post($j3, $userId);

            // Journal 4: Accrued Utility Entry Reversed (Nov 25, REVERSED + Reversal)
            $j4 = $journalService->createDraft([
                'journal_date' => '2026-11-25',
                'branch_id' => $branchSll?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Duplicate Salalah Depot Utility Accrual',
            ], [
                ['account_id' => $accounts['5210']->account_id, 'debit' => 350.000, 'credit' => 0, 'narration' => 'Electricity accrual (duplicate)'],
                ['account_id' => $accounts['2130']->account_id, 'debit' => 0, 'credit' => 350.000, 'narration' => 'Accrued utility payable'],
            ], $userId);
            $j4 = $journalService->post($j4, $userId);
            $journalService->reverse($j4, $userId, '2026-11-26', 'Duplicate accrual entry');

            // Journal 5 (01 Dec): Muscat Retail POS Daily Sales & Output VAT (POSTED)
            $j5 = $journalService->createDraft([
                'journal_date' => '2026-12-01',
                'branch_id' => $branchMct?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Muscat Retail POS Daily Sales & 5% Output VAT',
            ], [
                ['account_id' => $accounts['1110']->account_id, 'debit' => 1890.000, 'credit' => 0, 'narration' => 'Cash counter collections'],
                ['account_id' => $accounts['1170']->account_id, 'debit' => 2310.000, 'credit' => 0, 'narration' => 'POS card & bank settlements'],
                ['account_id' => $accounts['4110']->account_id, 'debit' => 0, 'credit' => 4000.000, 'narration' => 'Retail liquor & general merchandise revenue'],
                ['account_id' => $accounts['2120']->account_id, 'debit' => 0, 'credit' => 200.000, 'narration' => 'Oman VAT 5% collected'],
            ], $userId);
            $journalService->post($j5, $userId);

            // Journal 6 (01 Dec): Wholesale & Harbor Supply Dispatch (POSTED)
            $j6 = $journalService->createDraft([
                'journal_date' => '2026-12-01',
                'branch_id' => $branchSll?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Wholesale & Harbor Vessel Dispatch B2B Invoices',
            ], [
                ['account_id' => $accounts['1130']->account_id, 'debit' => 3360.000, 'credit' => 0, 'narration' => 'Trade & ship chandler receivables'],
                ['account_id' => $accounts['4120']->account_id, 'debit' => 0, 'credit' => 3200.000, 'narration' => 'Wholesale & vessel supply revenue'],
                ['account_id' => $accounts['2120']->account_id, 'debit' => 0, 'credit' => 160.000, 'narration' => 'Output VAT 5% on taxable supply'],
            ], $userId);
            $journalService->post($j6, $userId);

            // Journal 7 (01 Dec): COGS Recognition (POSTED)
            $j7 = $journalService->createDraft([
                'journal_date' => '2026-12-01',
                'branch_id' => $branchMct?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Cost of Goods Sold — 01 Dec Dispatches',
            ], [
                ['account_id' => $accounts['5110']->account_id, 'debit' => 4650.000, 'credit' => 0, 'narration' => 'Cost of inventory sold across channels'],
                ['account_id' => $accounts['1140']->account_id, 'debit' => 0, 'credit' => 4650.000, 'narration' => 'Inventory reduction'],
            ], $userId);
            $journalService->post($j7, $userId);

            // Journal 8 (01 Dec): Grocery POS Counter Sales (POSTED)
            $j8 = $journalService->createDraft([
                'journal_date' => '2026-12-01',
                'branch_id' => $branchMct?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Grocery Counter Daily Sales (Zero-Rated & 5% VAT)',
            ], [
                ['account_id' => $accounts['1110']->account_id, 'debit' => 965.000, 'credit' => 0, 'narration' => 'Grocery counter receipts'],
                ['account_id' => $accounts['4130']->account_id, 'debit' => 0, 'credit' => 940.000, 'narration' => 'Grocery staples & beverages sales'],
                ['account_id' => $accounts['2120']->account_id, 'debit' => 0, 'credit' => 25.000, 'narration' => 'VAT 5% on taxable grocery items'],
            ], $userId);
            $journalService->post($j8, $userId);

            // Journal 9 (01 Dec): Freight & Customs Settlement in USD (POSTED, Multi-Currency)
            $j9 = $journalService->createDraft([
                'journal_date' => '2026-12-01',
                'branch_id' => $branchSoh?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Sohar Port Freight & Bayan Clearing Settlement (USD 2,000.00 @ 0.385000)',
            ], [
                ['account_id' => $accounts['5230']->account_id, 'debit' => 770.000, 'credit' => 0, 'narration' => 'Freight & Bayan clearing fees (USD 2,000)'],
                ['account_id' => $accounts['1170']->account_id, 'debit' => 0, 'credit' => 770.000, 'narration' => 'Bank wire transfer in USD equivalent'],
            ], $userId);
            foreach ($j9->lines as $line) {
                $line->update([
                    'currency_code' => 'USD',
                    'exchange_rate' => 0.385000,
                    'foreign_debit' => (float) $line->debit > 0 ? 2000.000 : null,
                    'foreign_credit' => (float) $line->credit > 0 ? 2000.000 : null,
                ]);
            }
            $journalService->post($j9, $userId);

            // Journal 10 (01 Dec): Draft Warehouse Rent & Input VAT Accrual (DRAFT)
            $journalService->createDraft([
                'journal_date' => '2026-12-01',
                'branch_id' => $branchMct?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: December Cold Storage & Warehouse Rent Accrual',
            ], [
                ['account_id' => $accounts['5210']->account_id, 'debit' => 1450.000, 'credit' => 0, 'narration' => 'December warehouse lease charge'],
                ['account_id' => $accounts['1150']->account_id, 'debit' => 72.500, 'credit' => 0, 'narration' => 'Recoverable 5% Input VAT'],
                ['account_id' => $accounts['2130']->account_id, 'debit' => 0, 'credit' => 1522.500, 'narration' => 'Payable to landlord'],
            ], $userId);

            // Journal 11 (01 Dec): Draft Petty Cash Replenishment (DRAFT)
            $journalService->createDraft([
                'journal_date' => '2026-12-01',
                'branch_id' => $branchSll?->branch_id,
                'source_type' => 'MANUAL',
                'narration' => 'Seed: Branch Petty Cash Replenishment — Salalah',
            ], [
                ['account_id' => $accounts['1160']->account_id, 'debit' => 250.000, 'credit' => 0, 'narration' => 'Salalah petty cash top-up'],
                ['account_id' => $accounts['1170']->account_id, 'debit' => 0, 'credit' => 250.000, 'narration' => 'Bank transfer to branch custodian'],
            ], $userId);

            unset($company);
        });
    }

    protected function seedExchangeRates(): void
    {
        $rates = [
            // Historical November 2026 rates
            ['currency_code' => 'GBP', 'rate_date' => '2026-11-01', 'rate_to_base' => 0.486500, 'source' => 'MANUAL'],
            ['currency_code' => 'EUR', 'rate_date' => '2026-11-01', 'rate_to_base' => 0.412000, 'source' => 'MANUAL'],
            ['currency_code' => 'USD', 'rate_date' => '2026-11-01', 'rate_to_base' => 0.385000, 'source' => 'MANUAL'],
            ['currency_code' => 'GBP', 'rate_date' => '2026-11-15', 'rate_to_base' => 0.488000, 'source' => 'MANUAL'],
            ['currency_code' => 'EUR', 'rate_date' => '2026-11-15', 'rate_to_base' => 0.413800, 'source' => 'MANUAL'],
            ['currency_code' => 'USD', 'rate_date' => '2026-11-15', 'rate_to_base' => 0.385000, 'source' => 'MANUAL'],
            // Current 01 Dec 2026 rates
            ['currency_code' => 'GBP', 'rate_date' => '2026-12-01', 'rate_to_base' => 0.490000, 'source' => 'MANUAL'],
            ['currency_code' => 'EUR', 'rate_date' => '2026-12-01', 'rate_to_base' => 0.415000, 'source' => 'MANUAL'],
            ['currency_code' => 'USD', 'rate_date' => '2026-12-01', 'rate_to_base' => 0.385000, 'source' => 'MANUAL'],
        ];

        $activeCodes = Currency::where('is_active', true)->pluck('currency_code')->all();

        foreach ($rates as $r) {
            if (! in_array($r['currency_code'], $activeCodes, true)) {
                continue;
            }
            $existing = ExchangeRate::where('currency_code', $r['currency_code'])
                ->whereDate('rate_date', $r['rate_date'])
                ->first();

            if ($existing) {
                $existing->update([
                    'rate_to_base' => $r['rate_to_base'],
                    'source' => $r['source'],
                    'is_active' => true,
                ]);
            } else {
                ExchangeRate::create([
                    'currency_code' => $r['currency_code'],
                    'rate_date' => $r['rate_date'],
                    'rate_to_base' => $r['rate_to_base'],
                    'source' => $r['source'],
                    'is_active' => true,
                ]);
            }
        }
    }

    protected function seedOperationalAccounts(): array
    {
        $types = AccountType::all()->keyBy('type_code');
        $groups = AccountGroup::all()->keyBy(fn ($g) => $g->account_type_id . '_' . $g->group_name);

        $getGroupId = function (string $typeCode, string $groupName) use ($types, $groups): ?int {
            $typeId = $types[$typeCode]->account_type_id ?? null;
            if (! $typeId) {
                return null;
            }
            return $groups[$typeId . '_' . $groupName]->account_group_id ?? null;
        };

        $accountsByCode = ChartOfAccount::all()->keyBy('account_code');

        // Additional headers
        $headers = [
            ['code' => '1200', 'name' => 'Fixed Assets', 'type' => 'ASSET', 'group' => 'Non-Current Assets', 'parent' => '1000'],
            ['code' => '5200', 'name' => 'Operating Expenses', 'type' => 'EXPENSE', 'group' => 'Operating Expenses', 'parent' => '5000'],
        ];

        foreach ($headers as $h) {
            $type = $types[$h['type']] ?? null;
            if (! $type) {
                continue;
            }
            $acc = ChartOfAccount::updateOrCreate(
                ['account_code' => $h['code']],
                [
                    'account_name' => $h['name'],
                    'account_type_id' => $type->account_type_id,
                    'account_group_id' => $getGroupId($h['type'], $h['group']),
                    'parent_account_id' => $accountsByCode[$h['parent']]->account_id ?? null,
                    'is_group' => true,
                    'is_active' => true,
                    'is_system' => false,
                ]
            );
            $accountsByCode[$h['code']] = $acc;
        }

        // Additional posting accounts
        $posting = [
            ['code' => '1160', 'name' => 'Petty Cash — Branches', 'type' => 'ASSET', 'group' => 'Current Assets', 'parent' => '1100'],
            ['code' => '1170', 'name' => 'Bank Muscat Corporate Account', 'type' => 'ASSET', 'group' => 'Current Assets', 'parent' => '1100'],
            ['code' => '1210', 'name' => 'Warehouse & POS Equipment', 'type' => 'ASSET', 'group' => 'Non-Current Assets', 'parent' => '1200'],
            ['code' => '2130', 'name' => 'Accrued Expenses & Payroll Payable', 'type' => 'LIABILITY', 'group' => 'Current Liabilities', 'parent' => '2100'],
            ['code' => '2140', 'name' => 'Customs Duty Payable', 'type' => 'LIABILITY', 'group' => 'Current Liabilities', 'parent' => '2100'],
            ['code' => '3120', 'name' => 'Share Capital', 'type' => 'EQUITY', 'group' => 'Share Capital & Reserves', 'parent' => '3100'],
            ['code' => '4120', 'name' => 'Wholesale & Ship Chandler Revenue', 'type' => 'INCOME', 'group' => 'Operating Revenue', 'parent' => '4100'],
            ['code' => '4130', 'name' => 'Grocery Retail Revenue', 'type' => 'INCOME', 'group' => 'Operating Revenue', 'parent' => '4100'],
            ['code' => '5210', 'name' => 'Warehouse Rent & Utilities', 'type' => 'EXPENSE', 'group' => 'Operating Expenses', 'parent' => '5200'],
            ['code' => '5220', 'name' => 'Staff Salaries & Allowances', 'type' => 'EXPENSE', 'group' => 'Operating Expenses', 'parent' => '5200'],
            ['code' => '5230', 'name' => 'Freight, Bayan & Customs Charges', 'type' => 'EXPENSE', 'group' => 'Operating Expenses', 'parent' => '5200'],
        ];

        foreach ($posting as $p) {
            $type = $types[$p['type']] ?? null;
            if (! $type) {
                continue;
            }
            $acc = ChartOfAccount::updateOrCreate(
                ['account_code' => $p['code']],
                [
                    'account_name' => $p['name'],
                    'account_type_id' => $type->account_type_id,
                    'account_group_id' => $getGroupId($p['type'], $p['group']),
                    'parent_account_id' => $accountsByCode[$p['parent']]->account_id ?? null,
                    'is_group' => false,
                    'is_active' => true,
                    'is_system' => false,
                ]
            );
            $accountsByCode[$p['code']] = $acc;
        }

        return $accountsByCode->all();
    }
}
