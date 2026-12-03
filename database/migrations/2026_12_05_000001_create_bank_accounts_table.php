<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id('bank_account_id');
            $table->string('bank_name', 150);
            $table->string('branch_name', 150)->nullable();
            $table->string('account_no', 100);
            $table->string('iban', 50)->nullable();
            $table->char('currency_code', 3)->default('OMR');
            $table->unsignedBigInteger('gl_account_id')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('gl_account_id')
                ->references('account_id')
                ->on('chart_of_accounts');

            $table->foreign('currency_code')
                ->references('currency_code')
                ->on('currencies');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
    }
};
