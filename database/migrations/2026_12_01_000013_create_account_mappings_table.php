<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_mappings', function (Blueprint $table) {
            $table->id('account_mapping_id');
            $table->string('module_code', 20);
            $table->string('mapping_key', 30);
            $table->unsignedBigInteger('account_id');
            $table->timestamps();

            $table->unique(['module_code', 'mapping_key']);

            $table->foreign('account_id')
                ->references('account_id')
                ->on('chart_of_accounts');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_mappings');
    }
};
