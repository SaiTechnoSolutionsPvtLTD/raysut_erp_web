<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_vat_rates', function (Blueprint $table) {
            if (! Schema::hasColumn('tax_vat_rates', 'output_account_id')) {
                $table->unsignedBigInteger('output_account_id')->nullable()->after('rate_percent');
                $table->foreign('output_account_id')
                    ->references('account_id')
                    ->on('chart_of_accounts')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('tax_vat_rates', 'input_account_id')) {
                $table->unsignedBigInteger('input_account_id')->nullable()->after('output_account_id');
                $table->foreign('input_account_id')
                    ->references('account_id')
                    ->on('chart_of_accounts')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('tax_vat_rates', function (Blueprint $table) {
            if (Schema::hasColumn('tax_vat_rates', 'input_account_id')) {
                $table->dropForeign(['input_account_id']);
                $table->dropColumn('input_account_id');
            }

            if (Schema::hasColumn('tax_vat_rates', 'output_account_id')) {
                $table->dropForeign(['output_account_id']);
                $table->dropColumn('output_account_id');
            }
        });
    }
};
