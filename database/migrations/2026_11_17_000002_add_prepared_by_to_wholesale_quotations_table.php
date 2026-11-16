<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wholesale_quotations', function (Blueprint $table) {
            $table->unsignedInteger('prepared_by')->nullable()->after('created_by');
            if (DB::getDriverName() !== 'sqlite') {
                $table->foreign('prepared_by')->references('user_id')->on('users')->onDelete('set null');
            }
        });
    }

    public function down(): void
    {
        Schema::table('wholesale_quotations', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['prepared_by']);
            }
            $table->dropColumn('prepared_by');
        });
    }
};
