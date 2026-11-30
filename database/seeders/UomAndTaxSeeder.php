<?php

namespace Database\Seeders;

use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\UomConversion;
use Illuminate\Database\Seeder;

class UomAndTaxSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Standard Units of Measure (UOM)
        $uoms = [
            ['uom_code' => 'PCS', 'uom_name' => 'Pieces', 'uom_type' => 'COUNT', 'description' => 'Individual unit count'],
            ['uom_code' => 'BTL', 'uom_name' => 'Bottle', 'uom_type' => 'COUNT', 'description' => 'Standard bottle container'],
            ['uom_code' => 'CAN', 'uom_name' => 'Can', 'uom_type' => 'COUNT', 'description' => 'Standard beverage can'],
            ['uom_code' => 'CSE', 'uom_name' => 'Case', 'uom_type' => 'COUNT', 'description' => 'Packaging case'],
            ['uom_code' => 'CTN', 'uom_name' => 'Carton', 'uom_type' => 'COUNT', 'description' => 'Standard shipping carton'],
            ['uom_code' => 'KEG', 'uom_name' => 'Keg', 'uom_type' => 'COUNT', 'description' => 'Draught beer keg'],
            ['uom_code' => 'KG',  'uom_name' => 'Kilogram', 'uom_type' => 'WEIGHT', 'description' => 'Standard metric weight'],
            ['uom_code' => 'LTR', 'uom_name' => 'Litre', 'uom_type' => 'VOLUME', 'description' => 'Standard metric liquid volume'],
            ['uom_code' => 'NOS', 'uom_name' => 'Numbers', 'uom_type' => 'COUNT', 'description' => 'Single unit / piece count'],
        ];

        foreach ($uoms as $u) {
            Uom::updateOrCreate(
                ['uom_code' => $u['uom_code']],
                [
                    'uom_name' => $u['uom_name'],
                    'uom_type' => $u['uom_type'],
                    'description' => $u['description'],
                    'is_active' => true,
                ]
            );
        }

        // 2. Standard Oman VAT & Statutory Tax Rates
        TaxVatRate::updateOrCreate(
            ['tax_name' => 'Standard VAT 5%'],
            [
                'tax_code' => 'VAT-STD',
                'tax_type' => 'STANDARD',
                'rate_percent' => 5.000,
                'effective_from' => '2021-04-16',
                'effective_to' => null,
                'is_default' => true,
                'is_active' => true,
                'description' => 'Oman Standard Value Added Tax 5%',
            ]
        );

        TaxVatRate::updateOrCreate(
            ['tax_name' => 'Zero-Rated VAT'],
            [
                'tax_code' => 'VAT-ZERO',
                'tax_type' => 'ZERO_RATED',
                'rate_percent' => 0.000,
                'effective_from' => '2021-04-16',
                'effective_to' => null,
                'is_default' => false,
                'is_active' => true,
                'description' => 'Oman Zero-Rated VAT (0%) for qualifying exports and supplies',
            ]
        );

        TaxVatRate::updateOrCreate(
            ['tax_name' => 'Exempt'],
            [
                'tax_code' => 'VAT-EXEMPT',
                'tax_type' => 'EXEMPT',
                'rate_percent' => 0.000,
                'effective_from' => '2021-04-16',
                'effective_to' => null,
                'is_default' => false,
                'is_active' => true,
                'description' => 'Exempt financial/statutory supplies under Oman VAT Law',
            ]
        );

        TaxVatRate::updateOrCreate(
            ['tax_name' => 'Alcohol Excise Tax 100%'],
            [
                'tax_code' => 'EXCISE-100',
                'tax_type' => 'EXCISE',
                'rate_percent' => 100.000,
                'effective_from' => '2019-06-15',
                'effective_to' => null,
                'is_default' => false,
                'is_active' => true,
                'description' => 'Special Excise Tax on Alcoholic Beverages (100%)',
            ]
        );

        TaxVatRate::updateOrCreate(
            ['tax_name' => 'Liquor Customs Duty 100%'],
            [
                'tax_code' => 'CUSTOMS-100',
                'tax_type' => 'CUSTOMS_DUTY',
                'rate_percent' => 100.000,
                'effective_from' => '2020-01-01',
                'effective_to' => null,
                'is_default' => false,
                'is_active' => true,
                'description' => 'Royal Oman Police Bayan Customs Tariff Duty (100%)',
            ]
        );

        // 3. Sample Carton Conversions
        $ctn = Uom::where('uom_code', 'CTN')->first();
        $can = Uom::where('uom_code', 'CAN')->first();
        $btl = Uom::where('uom_code', 'BTL')->first();
        $nos = Uom::where('uom_code', 'NOS')->first();

        if ($ctn && $can) {
            UomConversion::updateOrCreate(
                ['product_id' => null, 'from_uom_id' => $ctn->uom_id, 'to_uom_id' => $can->uom_id],
                ['conversion_factor' => 24.0, 'is_active' => true]
            );
        }

        if ($ctn && $btl) {
            UomConversion::updateOrCreate(
                ['product_id' => null, 'from_uom_id' => $ctn->uom_id, 'to_uom_id' => $btl->uom_id],
                ['conversion_factor' => 24.0, 'is_active' => true]
            );
        }

        if ($ctn && $nos) {
            UomConversion::updateOrCreate(
                ['product_id' => null, 'from_uom_id' => $ctn->uom_id, 'to_uom_id' => $nos->uom_id],
                ['conversion_factor' => 24.0, 'is_active' => true]
            );
        }
    }
}
