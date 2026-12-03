<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            if (! Schema::hasColumn('journal_entries', 'reference_no')) {
                $table->string('reference_no', 100)->nullable()->after('narration');
            }
            if (! Schema::hasColumn('journal_entries', 'payee_name')) {
                $table->string('payee_name', 150)->nullable()->after('reference_no');
            }
            if (! Schema::hasColumn('journal_entries', 'cheque_no')) {
                $table->string('cheque_no', 50)->nullable()->after('payee_name');
            }
            if (! Schema::hasColumn('journal_entries', 'cheque_date')) {
                $table->date('cheque_date')->nullable()->after('cheque_no');
            }
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            foreach (['cheque_date', 'cheque_no', 'payee_name', 'reference_no'] as $col) {
                if (Schema::hasColumn('journal_entries', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
