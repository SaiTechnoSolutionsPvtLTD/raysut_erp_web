<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_account_mappings', function (Blueprint $table) {
            $table->id('tax_account_mapping_id');
            $table->unsignedInteger('tax_rate_id')->unique();
            $table->unsignedBigInteger('output_account_id')->nullable();
            $table->unsignedBigInteger('input_account_id')->nullable();
            $table->timestamps();

            $table->foreign('tax_rate_id')
                ->references('tax_rate_id')
                ->on('tax_vat_rates')
                ->cascadeOnDelete();

            $table->foreign('output_account_id')
                ->references('account_id')
                ->on('chart_of_accounts')
                ->nullOnDelete();

            $table->foreign('input_account_id')
                ->references('account_id')
                ->on('chart_of_accounts')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_account_mappings');
    }
};
