<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('bank_accounts', 'cheque_width_mm')) {
                $table->decimal('cheque_width_mm', 6, 2)->nullable()->after('is_active');
            }
            if (! Schema::hasColumn('bank_accounts', 'cheque_height_mm')) {
                $table->decimal('cheque_height_mm', 6, 2)->nullable()->after('cheque_width_mm');
            }
            if (! Schema::hasColumn('bank_accounts', 'cheque_layout')) {
                $table->json('cheque_layout')->nullable()->after('cheque_height_mm');
            }
        });

        Schema::table('cheques', function (Blueprint $table) {
            if (! Schema::hasColumn('cheques', 'printed_at')) {
                $table->timestamp('printed_at')->nullable()->after('created_by');
            }
            if (! Schema::hasColumn('cheques', 'printed_by')) {
                $table->unsignedInteger('printed_by')->nullable()->after('printed_at');
                $table->foreign('printed_by')
                    ->references('user_id')
                    ->on('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('cheques', 'print_count')) {
                $table->unsignedInteger('print_count')->default(0)->after('printed_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cheques', function (Blueprint $table) {
            if (Schema::hasColumn('cheques', 'printed_by')) {
                $table->dropForeign(['printed_by']);
            }
            $drops = array_values(array_filter(
                ['printed_at', 'printed_by', 'print_count'],
                fn (string $col) => Schema::hasColumn('cheques', $col)
            ));
            if (! empty($drops)) {
                $table->dropColumn($drops);
            }
        });

        Schema::table('bank_accounts', function (Blueprint $table) {
            $drops = array_values(array_filter(
                ['cheque_width_mm', 'cheque_height_mm', 'cheque_layout'],
                fn (string $col) => Schema::hasColumn('bank_accounts', $col)
            ));
            if (! empty($drops)) {
                $table->dropColumn($drops);
            }
        });
    }
};
