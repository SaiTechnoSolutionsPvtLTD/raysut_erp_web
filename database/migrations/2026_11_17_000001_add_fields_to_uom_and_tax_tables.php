<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Alter uom table
        Schema::table('uom', function (Blueprint $table) {
            if (! Schema::hasColumn('uom', 'uom_type')) {
                $table->string('uom_type', 30)->default('COUNT')->after('uom_name');
            }
            if (! Schema::hasColumn('uom', 'description')) {
                $table->string('description', 255)->nullable()->after('uom_type');
            }
            if (! Schema::hasColumn('uom', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('description');
            }
        });

        // 2. Alter uom_conversions table
        Schema::table('uom_conversions', function (Blueprint $table) {
            $table->unsignedInteger('product_id')->nullable()->change();
            if (! Schema::hasColumn('uom_conversions', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
        });

        // 3. Alter tax_vat_rates table
        Schema::table('tax_vat_rates', function (Blueprint $table) {
            if (! Schema::hasColumn('tax_vat_rates', 'tax_code')) {
                $table->string('tax_code', 30)->nullable()->after('tax_name');
            }
            $table->string('tax_type', 50)->default('STANDARD')->change();
            if (! Schema::hasColumn('tax_vat_rates', 'description')) {
                $table->string('description', 255)->nullable()->after('tax_type');
            }
            if (! Schema::hasColumn('tax_vat_rates', 'effective_to')) {
                $table->date('effective_to')->nullable()->after('effective_from');
            }
            if (! Schema::hasColumn('tax_vat_rates', 'is_default')) {
                $table->boolean('is_default')->default(false)->after('effective_to');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tax_vat_rates', function (Blueprint $table) {
            $colsToDrop = [];
            foreach (['tax_code', 'description', 'effective_to', 'is_default'] as $col) {
                if (Schema::hasColumn('tax_vat_rates', $col)) {
                    $colsToDrop[] = $col;
                }
            }
            if (! empty($colsToDrop)) {
                $table->dropColumn($colsToDrop);
            }
        });

        Schema::table('uom_conversions', function (Blueprint $table) {
            if (Schema::hasColumn('uom_conversions', 'is_active')) {
                $table->dropColumn('is_active');
            }
        });

        Schema::table('uom', function (Blueprint $table) {
            $colsToDrop = [];
            foreach (['uom_type', 'description', 'is_active'] as $col) {
                if (Schema::hasColumn('uom', $col)) {
                    $colsToDrop[] = $col;
                }
            }
            if (! empty($colsToDrop)) {
                $table->dropColumn($colsToDrop);
            }
        });
    }
};
