<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_groups', function (Blueprint $table) {
            $table->id('account_group_id');
            $table->unsignedBigInteger('account_type_id');
            $table->string('group_name', 100);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);

            $table->foreign('account_type_id')
                ->references('account_type_id')
                ->on('account_types')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_groups');
    }
};
