<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id('journal_id');
            $table->string('journal_number', 50)->nullable()->unique();
            $table->date('journal_date');
            $table->unsignedBigInteger('fiscal_period_id');
            $table->unsignedInteger('branch_id')->nullable();
            $table->string('source_type', 50)->nullable()->default('MANUAL');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->text('narration')->nullable();
            $table->string('status', 20)->default('DRAFT'); // DRAFT, POSTED, REVERSED
            $table->decimal('total_debit', 15, 3)->default(0);
            $table->decimal('total_credit', 15, 3)->default(0);
            $table->unsignedBigInteger('reversed_of_journal_id')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->foreign('fiscal_period_id')
                ->references('fiscal_period_id')
                ->on('fiscal_periods');

            $table->foreign('branch_id')
                ->references('branch_id')
                ->on('branches')
                ->nullOnDelete();

            $table->foreign('reversed_of_journal_id')
                ->references('journal_id')
                ->on('journal_entries')
                ->nullOnDelete();

            $table->foreign('created_by')
                ->references('user_id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('posted_by')
                ->references('user_id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
