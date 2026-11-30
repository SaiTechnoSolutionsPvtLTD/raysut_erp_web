<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'packing_charge_per_carton')) {
            // 1. Backfill all NULL values to 0.000
            DB::table('products')
                ->whereNull('packing_charge_per_carton')
                ->update(['packing_charge_per_carton' => 0.000]);

            // 2. Make column NOT NULL default 0.000
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('packing_charge_per_carton', 12, 3)->default(0.000)->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'packing_charge_per_carton')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('packing_charge_per_carton', 12, 3)->default(0.000)->nullable()->change();
            });
        }
    }
};
