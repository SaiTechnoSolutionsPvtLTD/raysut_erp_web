<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('warehouses', 'sales_channel')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->string('sales_channel', 20)->default('RETAIL')->index()->after('warehouse_type');
            });
        }

        if (! Schema::hasColumn('counters', 'sales_channel')) {
            Schema::table('counters', function (Blueprint $table) {
                $table->string('sales_channel', 20)->default('RETAIL')->index()->after('counter_name');
            });
        }

        // Backfill existing counters to RETAIL
        DB::table('counters')->update(['sales_channel' => 'RETAIL']);

        // Default all existing warehouses to RETAIL
        DB::table('warehouses')->update(['sales_channel' => 'RETAIL']);

        // 1. Warehouses with no branch become WHOLESALE
        DB::table('warehouses')
            ->whereNull('branch_id')
            ->update(['sales_channel' => 'WHOLESALE']);

        // 2. MAIN and DUTY_PAID warehouses of WHOLESALE branches become WHOLESALE
        $wholesaleBranchIds = DB::table('branches')
            ->where('branch_type', 'WHOLESALE')
            ->pluck('branch_id');

        if ($wholesaleBranchIds->isNotEmpty()) {
            DB::table('warehouses')
                ->whereIn('branch_id', $wholesaleBranchIds)
                ->whereIn('warehouse_type', ['MAIN', 'DUTY_PAID'])
                ->update(['sales_channel' => 'WHOLESALE']);
        }

        // 3. Any warehouse whose branch has at least one counter, or whose branch_type is RETAIL or MIXED, becomes RETAIL
        $retailOrMixedBranchIds = DB::table('branches')
            ->whereIn('branch_type', ['RETAIL', 'MIXED'])
            ->pluck('branch_id');

        $branchIdsWithCounters = DB::table('counters')
            ->whereNotNull('branch_id')
            ->pluck('branch_id');

        $retailTargetBranchIds = $retailOrMixedBranchIds->merge($branchIdsWithCounters)->unique();

        if ($retailTargetBranchIds->isNotEmpty()) {
            DB::table('warehouses')
                ->whereIn('branch_id', $retailTargetBranchIds)
                ->update(['sales_channel' => 'RETAIL']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('warehouses', 'sales_channel')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->dropIndex(['sales_channel']);
                $table->dropColumn('sales_channel');
            });
        }

        if (Schema::hasColumn('counters', 'sales_channel')) {
            Schema::table('counters', function (Blueprint $table) {
                $table->dropIndex(['sales_channel']);
                $table->dropColumn('sales_channel');
            });
        }
    }
};

