<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheques', function (Blueprint $table) {
            $table->id('cheque_id');
            $table->string('direction', 20);
            $table->string('cheque_no', 50);
            $table->date('cheque_date');
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->string('bank_name', 150)->nullable();
            $table->string('party_name', 150);
            $table->decimal('amount', 15, 3);
            $table->string('status', 20)->default('PENDING');
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->date('deposited_on')->nullable();
            $table->date('cleared_on')->nullable();
            $table->date('bounced_on')->nullable();
            $table->string('reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('bank_account_id')
                ->references('bank_account_id')
                ->on('bank_accounts');

            $table->foreign('voucher_id')
                ->references('journal_id')
                ->on('journal_entries');

            $table->foreign('created_by')
                ->references('user_id')
                ->on('users');

            $table->unique(['direction', 'bank_account_id', 'cheque_no'], 'cheques_direction_bank_no_unique');
            $table->index(['direction', 'status', 'cheque_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cheques');
    }
};
