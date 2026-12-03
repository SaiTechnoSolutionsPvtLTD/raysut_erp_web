<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('journal_lines', 'currency_code')) {
                $table->char('currency_code', 3)->default('OMR')->after('account_id');
            }
            if (! Schema::hasColumn('journal_lines', 'exchange_rate')) {
                $table->decimal('exchange_rate', 18, 6)->default(1)->after('currency_code');
            }
            if (! Schema::hasColumn('journal_lines', 'foreign_debit')) {
                $table->decimal('foreign_debit', 15, 3)->nullable()->after('exchange_rate');
            }
            if (! Schema::hasColumn('journal_lines', 'foreign_credit')) {
                $table->decimal('foreign_credit', 15, 3)->nullable()->after('foreign_debit');
            }
        });

        Schema::table('journal_lines', function (Blueprint $table) {
            $table->foreign('currency_code')
                ->references('currency_code')
                ->on('currencies');
        });
    }

    public function down(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['currency_code']);
            }
            $table->dropColumn(['currency_code', 'exchange_rate', 'foreign_debit', 'foreign_credit']);
        });
    }
};
