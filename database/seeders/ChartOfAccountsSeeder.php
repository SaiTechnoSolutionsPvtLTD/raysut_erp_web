<?php

namespace Database\Seeders;

use App\Models\AccountGroup;
use App\Models\AccountType;
use App\Models\ChartOfAccount;
use Illuminate\Database\Seeder;

class ChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $types = AccountType::all()->keyBy('type_code');

        if ($types->isEmpty()) {
            return;
        }

        // 1. Seed Groups
        $groupsData = [
            'ASSET' => [
                ['group_name' => 'Current Assets', 'sort_order' => 1],
                ['group_name' => 'Non-Current Assets', 'sort_order' => 2],
            ],
            'LIABILITY' => [
                ['group_name' => 'Current Liabilities', 'sort_order' => 1],
                ['group_name' => 'Non-Current Liabilities', 'sort_order' => 2],
            ],
            'EQUITY' => [
                ['group_name' => 'Share Capital & Reserves', 'sort_order' => 1],
            ],
            'INCOME' => [
                ['group_name' => 'Operating Revenue', 'sort_order' => 1],
                ['group_name' => 'Other Gains & Income', 'sort_order' => 2],
            ],
            'EXPENSE' => [
                ['group_name' => 'Cost of Goods Sold', 'sort_order' => 1],
                ['group_name' => 'Operating Expenses', 'sort_order' => 2],
            ],
        ];

        $groups = [];
        foreach ($groupsData as $typeCode => $groupList) {
            $typeId = $types[$typeCode]->account_type_id ?? null;
            if (! $typeId) continue;

            foreach ($groupList as $g) {
                $group = AccountGroup::firstOrCreate(
                    [
                        'account_type_id' => $typeId,
                        'group_name' => $g['group_name'],
                    ],
                    [
                        'sort_order' => $g['sort_order'],
                        'is_active' => true,
                    ]
                );
                $groups[$typeCode . '_' . $g['group_name']] = $group->account_group_id;
            }
        }

        // 2. Seed Accounts (Idempotent by account_code)
        // Level 1: Root Header Accounts (1000, 2000, 3000, 4000, 5000)
        $rootHeaders = [
            ['code' => '1000', 'name' => 'Assets', 'type' => 'ASSET'],
            ['code' => '2000', 'name' => 'Liabilities', 'type' => 'LIABILITY'],
            ['code' => '3000', 'name' => 'Equity', 'type' => 'EQUITY'],
            ['code' => '4000', 'name' => 'Income', 'type' => 'INCOME'],
            ['code' => '5000', 'name' => 'Expenses', 'type' => 'EXPENSE'],
        ];

        $accountIds = [];
        foreach ($rootHeaders as $h) {
            $type = $types[$h['type']];
            $acc = ChartOfAccount::updateOrCreate(
                ['account_code' => $h['code']],
                [
                    'account_name' => $h['name'],
                    'account_type_id' => $type->account_type_id,
                    'account_group_id' => null,
                    'parent_account_id' => null,
                    'is_group' => true,
                    'is_active' => true,
                    'is_system' => true,
                ]
            );
            $accountIds[$h['code']] = $acc->account_id;
        }

        // Level 2: Sub-Header Accounts
        $subHeaders = [
            ['code' => '1100', 'name' => 'Current Assets', 'type' => 'ASSET', 'group' => 'ASSET_Current Assets', 'parent' => '1000'],
            ['code' => '2100', 'name' => 'Current Liabilities', 'type' => 'LIABILITY', 'group' => 'LIABILITY_Current Liabilities', 'parent' => '2000'],
            ['code' => '3100', 'name' => 'Equity & Reserves', 'type' => 'EQUITY', 'group' => 'EQUITY_Share Capital & Reserves', 'parent' => '3000'],
            ['code' => '4100', 'name' => 'Operating Revenue', 'type' => 'INCOME', 'group' => 'INCOME_Operating Revenue', 'parent' => '4000'],
            ['code' => '4200', 'name' => 'Other Gains & Losses', 'type' => 'INCOME', 'group' => 'INCOME_Other Gains & Income', 'parent' => '4000'],
            ['code' => '5100', 'name' => 'Direct Costs', 'type' => 'EXPENSE', 'group' => 'EXPENSE_Cost of Goods Sold', 'parent' => '5000'],
            ['code' => '5200', 'name' => 'Operating Expenses', 'type' => 'EXPENSE', 'group' => 'EXPENSE_Operating Expenses', 'parent' => '5000'],
        ];

        foreach ($subHeaders as $sh) {
            $type = $types[$sh['type']];
            $parentId = $accountIds[$sh['parent']] ?? null;
            $groupId = $groups[$sh['group']] ?? null;

            $acc = ChartOfAccount::updateOrCreate(
                ['account_code' => $sh['code']],
                [
                    'account_name' => $sh['name'],
                    'account_type_id' => $type->account_type_id,
                    'account_group_id' => $groupId,
                    'parent_account_id' => $parentId,
                    'is_group' => true,
                    'is_active' => true,
                    'is_system' => true,
                ]
            );
            $accountIds[$sh['code']] = $acc->account_id;
        }

        // Level 3: Posting Accounts (Core system accounts)
        $postingAccounts = [
            // ASSETS
            ['code' => '1110', 'name' => 'Cash on Hand', 'type' => 'ASSET', 'group' => 'ASSET_Current Assets', 'parent' => '1100'],
            ['code' => '1120', 'name' => 'Bank Accounts', 'type' => 'ASSET', 'group' => 'ASSET_Current Assets', 'parent' => '1100'],
            ['code' => '1130', 'name' => 'Accounts Receivable', 'type' => 'ASSET', 'group' => 'ASSET_Current Assets', 'parent' => '1100'],
            ['code' => '1140', 'name' => 'Inventory Asset', 'type' => 'ASSET', 'group' => 'ASSET_Current Assets', 'parent' => '1100'],
            ['code' => '1150', 'name' => 'Input VAT (Tax Paid on Purchases)', 'type' => 'ASSET', 'group' => 'ASSET_Current Assets', 'parent' => '1100'],

            // LIABILITIES
            ['code' => '2110', 'name' => 'Accounts Payable', 'type' => 'LIABILITY', 'group' => 'LIABILITY_Current Liabilities', 'parent' => '2100'],
            ['code' => '2120', 'name' => 'Output VAT (Tax Collected on Sales)', 'type' => 'LIABILITY', 'group' => 'LIABILITY_Current Liabilities', 'parent' => '2100'],
            ['code' => '2130', 'name' => 'Import Charges Payable', 'type' => 'LIABILITY', 'group' => 'LIABILITY_Current Liabilities', 'parent' => '2100'],

            // EQUITY
            ['code' => '3110', 'name' => 'Retained Earnings', 'type' => 'EQUITY', 'group' => 'EQUITY_Share Capital & Reserves', 'parent' => '3100'],

            // INCOME
            ['code' => '4110', 'name' => 'Sales Revenue', 'type' => 'INCOME', 'group' => 'INCOME_Operating Revenue', 'parent' => '4100'],
            ['code' => '4210', 'name' => 'Exchange Gain/Loss', 'type' => 'INCOME', 'group' => 'INCOME_Other Gains & Income', 'parent' => '4200'],

            // EXPENSES
            ['code' => '5110', 'name' => 'Cost of Goods Sold', 'type' => 'EXPENSE', 'group' => 'EXPENSE_Cost of Goods Sold', 'parent' => '5100'],
            ['code' => '5210', 'name' => 'Cash Over/Short', 'type' => 'EXPENSE', 'group' => 'EXPENSE_Operating Expenses', 'parent' => '5200'],
        ];

        foreach ($postingAccounts as $pa) {
            $type = $types[$pa['type']];
            $parentId = $accountIds[$pa['parent']] ?? null;
            $groupId = $groups[$pa['group']] ?? null;

            ChartOfAccount::updateOrCreate(
                ['account_code' => $pa['code']],
                [
                    'account_name' => $pa['name'],
                    'account_type_id' => $type->account_type_id,
                    'account_group_id' => $groupId,
                    'parent_account_id' => $parentId,
                    'is_group' => false,
                    'is_active' => true,
                    'is_system' => true,
                ]
            );
        }
    }
}
