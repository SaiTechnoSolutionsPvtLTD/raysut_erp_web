<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('chart_of_accounts', 'cost_nature')) {
            Schema::table('chart_of_accounts', function (Blueprint $table) {
                $table->string('cost_nature', 20)->nullable()->after('is_group');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('chart_of_accounts', 'cost_nature')) {
            Schema::table('chart_of_accounts', function (Blueprint $table) {
                $table->dropColumn('cost_nature');
            });
        }
    }
};
