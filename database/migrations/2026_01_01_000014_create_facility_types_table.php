<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_types', function (Blueprint $table) {
            $table->increments('facility_type_id');
            $table->string('type_code', 50)->unique();
            $table->string('type_name', 100);
            $table->string('applies_to', 20)->default('BRANCH'); // BRANCH, WAREHOUSE, BOTH
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
        });

        // Seed initial default types
        $defaultTypes = [
            // Branch facility types
            [
                'type_code' => 'RETAIL',
                'type_name' => 'Retail Branch',
                'applies_to' => 'BRANCH',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'type_code' => 'WHOLESALE',
                'type_name' => 'Wholesale Facility',
                'applies_to' => 'BRANCH',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'type_code' => 'HARBOR',
                'type_name' => 'Harbor Terminal',
                'applies_to' => 'BRANCH',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'type_code' => 'GROCERY',
                'type_name' => 'Grocery / Depot',
                'applies_to' => 'BRANCH',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 4,
            ],
            [
                'type_code' => 'MIXED',
                'type_name' => 'Mixed Facility',
                'applies_to' => 'BRANCH',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 5,
            ],
            [
                'type_code' => 'LOGISTICS',
                'type_name' => 'Logistics Center',
                'applies_to' => 'BRANCH',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 6,
            ],

            // Warehouse facility types (system-critical codes marked is_system = true)
            [
                'type_code' => 'DUTY_FREE_BONDED',
                'type_name' => 'Duty-Free Bonded Warehouse',
                'applies_to' => 'WAREHOUSE',
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 10,
            ],
            [
                'type_code' => 'DUTY_PAID',
                'type_name' => 'Duty-Paid Warehouse',
                'applies_to' => 'WAREHOUSE',
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 11,
            ],
            [
                'type_code' => 'MAIN',
                'type_name' => 'Main Central Warehouse',
                'applies_to' => 'WAREHOUSE',
                'is_system' => true,
                'is_active' => true,
                'sort_order' => 12,
            ],
            [
                'type_code' => 'BRANCH_STORE',
                'type_name' => 'Branch Storage Area',
                'applies_to' => 'WAREHOUSE',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 13,
            ],
            [
                'type_code' => 'TRANSIT',
                'type_name' => 'Transit Holding Area',
                'applies_to' => 'WAREHOUSE',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 14,
            ],
            [
                'type_code' => 'COLD_STORAGE',
                'type_name' => 'Cold Storage Facility',
                'applies_to' => 'WAREHOUSE',
                'is_system' => false,
                'is_active' => true,
                'sort_order' => 15,
            ],
        ];

        foreach ($defaultTypes as $data) {
            DB::table('facility_types')->insert($data);
        }

        // Capture any distinct values already present in branches table
        if (Schema::hasTable('branches')) {
            $existingBranchTypes = DB::table('branches')->distinct()->pluck('branch_type')->filter();
            foreach ($existingBranchTypes as $code) {
                $cleanCode = strtoupper(trim((string) $code));
                if ($cleanCode !== '' && ! DB::table('facility_types')->where('type_code', $cleanCode)->exists()) {
                    DB::table('facility_types')->insert([
                        'type_code' => $cleanCode,
                        'type_name' => ucwords(strtolower(str_replace('_', ' ', $cleanCode))),
                        'applies_to' => 'BRANCH',
                        'is_system' => false,
                        'is_active' => true,
                        'sort_order' => 30,
                    ]);
                }
            }
        }

        // Capture any distinct values already present in warehouses table
        if (Schema::hasTable('warehouses')) {
            $existingWarehouseTypes = DB::table('warehouses')->distinct()->pluck('warehouse_type')->filter();
            foreach ($existingWarehouseTypes as $code) {
                $cleanCode = strtoupper(trim((string) $code));
                if ($cleanCode !== '' && ! DB::table('facility_types')->where('type_code', $cleanCode)->exists()) {
                    DB::table('facility_types')->insert([
                        'type_code' => $cleanCode,
                        'type_name' => ucwords(strtolower(str_replace('_', ' ', $cleanCode))),
                        'applies_to' => 'WAREHOUSE',
                        'is_system' => false,
                        'is_active' => true,
                        'sort_order' => 30,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_types');
    }
};

