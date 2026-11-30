<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('counters', function (Blueprint $table) {
            if (! Schema::hasColumn('counters', 'warehouse_id')) {
                $table->unsignedInteger('warehouse_id')->nullable()->after('branch_id');
            } else {
                $table->unsignedInteger('warehouse_id')->nullable()->change();
            }
        });

        Schema::table('counters', function (Blueprint $table) {
            $table->foreign('warehouse_id')
                ->references('warehouse_id')
                ->on('warehouses')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('counters', function (Blueprint $table) {
            if (Schema::hasColumn('counters', 'warehouse_id')) {
                $table->dropForeign(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            }
        });
    }
};
