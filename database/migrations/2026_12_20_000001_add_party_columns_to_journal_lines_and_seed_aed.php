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
            if (! Schema::hasColumn('journal_lines', 'supplier_id')) {
                $table->unsignedInteger('supplier_id')->nullable()->after('account_id');
                $table->index('supplier_id', 'idx_journal_lines_supplier_id');
                $table->foreign('supplier_id')
                    ->references('supplier_id')
                    ->on('suppliers')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('journal_lines', 'customer_id')) {
                $table->unsignedInteger('customer_id')->nullable()->after('supplier_id');
                $table->index('customer_id', 'idx_journal_lines_customer_id');
                $table->foreign('customer_id')
                    ->references('customer_id')
                    ->on('customers')
                    ->nullOnDelete();
            }
        });

        DB::table('currencies')->updateOrInsert(
            ['currency_code' => 'AED'],
            [
                'currency_name' => 'UAE Dirham',
                'symbol' => 'AED',
                'decimal_places' => 2,
                'is_base' => false,
                'is_active' => true,
            ]
        );
    }

    public function down(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            if (Schema::hasColumn('journal_lines', 'customer_id')) {
                $table->dropForeign(['customer_id']);
                $table->dropIndex('idx_journal_lines_customer_id');
                $table->dropColumn('customer_id');
            }

            if (Schema::hasColumn('journal_lines', 'supplier_id')) {
                $table->dropForeign(['supplier_id']);
                $table->dropIndex('idx_journal_lines_supplier_id');
                $table->dropColumn('supplier_id');
            }
        });
    }
};
