<?php

namespace Database\Seeders;

use App\Models\AccountGroup;
use App\Models\AccountType;
use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BankAccountSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            if (isset($this->command)) {
                $this->command->warn('Refusing to run BankAccountSeeder in production.');
            }

            return;
        }

        DB::transaction(function () {
            if (ChartOfAccount::count() === 0) {
                $this->call(ChartOfAccountsSeeder::class);
            }

            $assetType = AccountType::where('type_code', 'ASSET')->firstOrFail();
            $currentAssetsHeader = ChartOfAccount::where('account_code', '1100')->first();
            $currentAssetsGroup = AccountGroup::where('account_type_id', $assetType->account_type_id)
                ->where('group_name', 'Current Assets')
                ->first();

            $ensureAssetGl = function (string $code, string $name) use ($assetType, $currentAssetsHeader, $currentAssetsGroup): ChartOfAccount {
                return ChartOfAccount::firstOrCreate(
                    ['account_code' => $code],
                    [
                        'account_name' => $name,
                        'account_type_id' => $assetType->account_type_id,
                        'account_group_id' => $currentAssetsGroup?->account_group_id,
                        'parent_account_id' => $currentAssetsHeader?->account_id,
                        'is_group' => false,
                        'is_active' => true,
                        'is_system' => false,
                    ]
                );
            };

            $glMain = $ensureAssetGl('1120', 'Bank Accounts');
            $glCorp = $ensureAssetGl('1170', 'Bank Muscat Corporate Account');
            $glNbo = $ensureAssetGl('1121', 'National Bank of Oman — Salalah');
            $glDhofarUsd = $ensureAssetGl('1122', 'Bank Dhofar — USD Clearing');

            $activeCurrencies = Currency::where('is_active', true)->pluck('currency_code')->all();
            $usdOrOmr = in_array('USD', $activeCurrencies, true) ? 'USD' : 'OMR';

            $rows = [
                [
                    'gl_account_id' => $glMain->account_id,
                    'bank_name' => 'Bank Muscat',
                    'branch_name' => 'Ruwi Main Branch',
                    'account_no' => '0301-01984210-001',
                    'iban' => 'OM23027030101984210001',
                    'currency_code' => 'OMR',
                    'is_active' => true,
                ],
                [
                    'gl_account_id' => $glCorp->account_id,
                    'bank_name' => 'Bank Muscat',
                    'branch_name' => 'Muscat Corporate HQ',
                    'account_no' => '0301-04551290-002',
                    'iban' => 'OM44027030104551290002',
                    'currency_code' => 'OMR',
                    'is_active' => true,
                ],
                [
                    'gl_account_id' => $glNbo->account_id,
                    'bank_name' => 'National Bank of Oman',
                    'branch_name' => 'Salalah Commercial Branch',
                    'account_no' => '1028-774011-001',
                    'iban' => 'OM190221028774011001',
                    'currency_code' => 'OMR',
                    'is_active' => true,
                ],
                [
                    'gl_account_id' => $glDhofarUsd->account_id,
                    'bank_name' => 'Bank Dhofar',
                    'branch_name' => 'Sohar Port Trade Finance',
                    'account_no' => '2004-889120-008',
                    'iban' => 'OM870212004889120008',
                    'currency_code' => $usdOrOmr,
                    'is_active' => true,
                ],
            ];

            foreach ($rows as $row) {
                BankAccount::firstOrCreate(
                    ['gl_account_id' => $row['gl_account_id']],
                    $row
                );
            }
        });
    }
}
