<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stock_batches', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_batches', 'cost_per_unit')) {
                $table->decimal('cost_per_unit', 12, 3)->nullable()->after('duty_status');
            }
            if (!Schema::hasColumn('stock_batches', 'expiry_action')) {
                $table->string('expiry_action', 20)->nullable()->after('cost_per_unit');
            }
            if (!Schema::hasColumn('stock_batches', 'expiry_action_note')) {
                $table->text('expiry_action_note')->nullable()->after('expiry_action');
            }
            if (!Schema::hasColumn('stock_batches', 'expiry_action_by')) {
                $table->unsignedInteger('expiry_action_by')->nullable()->after('expiry_action_note');
                $table->foreign('expiry_action_by')->references('user_id')->on('users')->onDelete('set null');
            }
            if (!Schema::hasColumn('stock_batches', 'expiry_action_at')) {
                $table->timestamp('expiry_action_at')->nullable()->after('expiry_action_by');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_batches', function (Blueprint $table) {
            if (Schema::hasColumn('stock_batches', 'expiry_action_by')) {
                $table->dropForeign(['expiry_action_by']);
                $table->dropColumn('expiry_action_by');
            }
            $columns = ['expiry_action_at', 'expiry_action_note', 'expiry_action', 'cost_per_unit'];
            foreach ($columns as $column) {
                if (Schema::hasColumn('stock_batches', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
