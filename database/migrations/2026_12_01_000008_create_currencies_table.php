<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->char('currency_code', 3)->primary();
            $table->string('currency_name', 100);
            $table->string('symbol', 10);
            $table->unsignedTinyInteger('decimal_places')->default(3);
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(true);
        });

        $companyBase = DB::table('companies')
            ->where('is_active', true)
            ->value('base_currency_code')
            ?? DB::table('companies')->value('base_currency_code')
            ?? 'OMR';

        $baseCode = strtoupper(trim((string) $companyBase)) ?: 'OMR';

        $currencies = [
            $baseCode => [
                'currency_name' => $baseCode === 'OMR' ? 'Omani Rial' : $baseCode,
                'symbol' => $baseCode,
                'decimal_places' => 3,
                'is_base' => true,
                'is_active' => true,
            ],
            'OMR' => [
                'currency_name' => 'Omani Rial',
                'symbol' => 'OMR',
                'decimal_places' => 3,
                'is_base' => $baseCode === 'OMR',
                'is_active' => true,
            ],
            'GBP' => [
                'currency_name' => 'British Pound',
                'symbol' => '£',
                'decimal_places' => 2,
                'is_base' => $baseCode === 'GBP',
                'is_active' => true,
            ],
            'EUR' => [
                'currency_name' => 'Euro',
                'symbol' => '€',
                'decimal_places' => 2,
                'is_base' => $baseCode === 'EUR',
                'is_active' => true,
            ],
            'USD' => [
                'currency_name' => 'US Dollar',
                'symbol' => '$',
                'decimal_places' => 2,
                'is_base' => $baseCode === 'USD',
                'is_active' => true,
            ],
        ];

        foreach ($currencies as $code => $data) {
            DB::table('currencies')->updateOrInsert(
                ['currency_code' => $code],
                $data
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('currencies');
    }
};
