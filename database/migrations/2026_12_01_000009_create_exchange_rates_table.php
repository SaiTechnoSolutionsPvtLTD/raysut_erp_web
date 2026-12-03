<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id('exchange_rate_id');
            $table->char('currency_code', 3);
            $table->decimal('rate_to_base', 18, 6);
            $table->date('rate_date');
            $table->string('source', 30)->default('MANUAL');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['currency_code', 'rate_date'], 'exchange_rates_currency_date_unique');

            $table->foreign('currency_code')
                ->references('currency_code')
                ->on('currencies')
                ->cascadeOnDelete();
        });

        $baseCode = strtoupper((string) (DB::table('currencies')->where('is_base', true)->value('currency_code') ?: 'OMR'));
        $now = now();

        $sampleRates = [
            'GBP' => 0.490000,
            'EUR' => 0.415000,
            'USD' => 0.385000,
        ];

        foreach ($sampleRates as $code => $rate) {
            if ($code === $baseCode) {
                continue;
            }

            if (! DB::table('currencies')->where('currency_code', $code)->exists()) {
                continue;
            }

            DB::table('exchange_rates')->updateOrInsert(
                [
                    'currency_code' => $code,
                    'rate_date' => '2026-12-01',
                ],
                [
                    'rate_to_base' => $rate,
                    'source' => 'MANUAL',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
