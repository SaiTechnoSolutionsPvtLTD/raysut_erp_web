<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('suppliers')) {
            return;
        }

        // Normalize blank license strings to NULL so multiple suppliers without a license do not collide on unique index.
        DB::table('suppliers')
            ->where('import_license_no', '')
            ->update(['import_license_no' => null]);

        $indexes = collect(Schema::getIndexes('suppliers'));
        $hasUnique = $indexes->contains(fn (array $idx) => in_array('import_license_no', $idx['columns'] ?? [], true) && ! empty($idx['unique']));

        if (! $hasUnique) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->unique('import_license_no', 'suppliers_import_license_no_unique');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('suppliers')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('suppliers'));
        $hasNamed = $indexes->contains(fn (array $idx) => ($idx['name'] ?? '') === 'suppliers_import_license_no_unique');

        if ($hasNamed) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->dropUnique('suppliers_import_license_no_unique');
            });
        }
    }
};
