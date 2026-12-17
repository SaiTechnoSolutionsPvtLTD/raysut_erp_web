<?php

namespace Database\Seeders;

use App\Models\AccountMapping;
use App\Models\ChartOfAccount;
use App\Models\TaxAccountMapping;
use App\Models\TaxVatRate;
use Illuminate\Database\Seeder;

class AccountMappingSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = ChartOfAccount::whereIn('account_code', [
            '1110',
            '1120',
            '1130',
            '1140',
            '1150',
            '2110',
            '2120',
            '2130',
            '4110',
            '4210',
            '5210',
        ])->pluck('account_id', 'account_code');

        if ($accounts->isEmpty()) {
            return;
        }

        // 1. Module Account Mappings (Idempotent by module_code + mapping_key)
        $mappings = [
            'RETAIL' => [
                'SALES' => '4110',
                'RECEIVABLE' => '1130',
                'CASH' => '1110',
                'BANK' => '1120',
            ],
            'GROCERY' => [
                'SALES' => '4110',
                'RECEIVABLE' => '1130',
                'CASH' => '1110',
                'BANK' => '1120',
            ],
            'WHOLESALE' => [
                'SALES' => '4110',
                'RECEIVABLE' => '1130',
                'CASH' => '1110',
                'BANK' => '1120',
            ],
            'PURCHASE' => [
                'INVENTORY' => '1140',
                'PAYABLE' => '2110',
                'IMPORT_CHARGES_PAYABLE' => '2130',
                'CASH' => '1110',
                'BANK' => '1120',
            ],
            'GENERAL' => [
                'EXCHANGE_GAIN_LOSS' => '4210',
                'CASH_OVER_SHORT' => '5210',
            ],
        ];

        foreach ($mappings as $moduleCode => $keys) {
            foreach ($keys as $mappingKey => $accountCode) {
                $accountId = $accounts->get($accountCode);
                if (! $accountId) {
                    continue;
                }

                AccountMapping::updateOrCreate(
                    [
                        'module_code' => $moduleCode,
                        'mapping_key' => $mappingKey,
                    ],
                    [
                        'account_id' => $accountId,
                    ]
                );
            }
        }

        // 2. Tax / VAT Account Mappings
        $vatStd = TaxVatRate::where('tax_code', 'VAT-STD')->first();
        if ($vatStd) {
            TaxAccountMapping::updateOrCreate(
                ['tax_rate_id' => $vatStd->tax_rate_id],
                [
                    'output_account_id' => $accounts->get('2120'),
                    'input_account_id' => $accounts->get('1150'),
                ]
            );
        }

        $vatZero = TaxVatRate::where('tax_code', 'VAT-ZERO')->first();
        if ($vatZero) {
            TaxAccountMapping::updateOrCreate(
                ['tax_rate_id' => $vatZero->tax_rate_id],
                [
                    'output_account_id' => null,
                    'input_account_id' => null,
                ]
            );
        }
    }
}
