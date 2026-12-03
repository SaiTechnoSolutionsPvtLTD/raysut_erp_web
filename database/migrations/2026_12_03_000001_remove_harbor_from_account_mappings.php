<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('account_mappings')
            ->where('module_code', 'HARBOR')
            ->delete();
    }

    public function down(): void
    {
        // Intentionally a no-op: HARBOR is not a separate accounting module.
    }
};
