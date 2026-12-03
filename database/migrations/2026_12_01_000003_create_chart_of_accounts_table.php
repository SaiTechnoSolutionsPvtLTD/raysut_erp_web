<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->id('account_id');
            $table->string('account_code', 20)->unique();
            $table->string('account_name', 150);
            $table->unsignedBigInteger('account_type_id');
            $table->unsignedBigInteger('account_group_id')->nullable();
            $table->unsignedBigInteger('parent_account_id')->nullable();
            $table->boolean('is_group')->default(false); // true = header account that cannot take journal lines
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->foreign('account_type_id')
                ->references('account_type_id')
                ->on('account_types');

            $table->foreign('account_group_id')
                ->references('account_group_id')
                ->on('account_groups')
                ->nullOnDelete();

            $table->foreign('parent_account_id')
                ->references('account_id')
                ->on('chart_of_accounts')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_of_accounts');
    }
};
