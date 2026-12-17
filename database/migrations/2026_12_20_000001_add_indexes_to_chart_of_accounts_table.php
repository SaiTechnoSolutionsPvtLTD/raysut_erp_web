<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->index(['account_type_id', 'account_code'], 'coa_type_code_idx');
            $table->index('is_active', 'coa_active_idx');
        });
    }

    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropIndex('coa_type_code_idx');
            $table->dropIndex('coa_active_idx');
        });
    }
};
