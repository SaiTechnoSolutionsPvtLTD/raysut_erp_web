<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bank_account_id');
            $table->date('statement_date');
            $table->decimal('statement_balance', 15, 3)->default(0);
            $table->decimal('book_balance', 15, 3)->default(0);
            $table->decimal('cleared_balance', 15, 3)->default(0);
            $table->decimal('difference', 15, 3)->default(0);
            $table->string('status', 20)->default('DRAFT');
            $table->text('notes')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('finalised_by')->nullable();
            $table->timestamp('finalised_at')->nullable();
            $table->timestamps();

            $table->foreign('bank_account_id')
                ->references('bank_account_id')
                ->on('bank_accounts');

            $table->foreign('created_by')
                ->references('user_id')
                ->on('users');

            $table->foreign('finalised_by')
                ->references('user_id')
                ->on('users');

            $table->index(['bank_account_id', 'status', 'statement_date']);
        });

        Schema::create('bank_reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reconciliation_id');
            $table->unsignedBigInteger('journal_line_id');
            // Non-null only when parent reconciliation is FINAL, enforcing DB-level uniqueness
            // across FINAL reconciliations on both SQLite and MySQL while allowing DRAFT overlaps.
            $table->unsignedBigInteger('finalised_journal_line_id')->nullable()->unique();
            $table->decimal('amount', 15, 3);
            $table->timestamps();

            $table->foreign('reconciliation_id')
                ->references('id')
                ->on('bank_reconciliations')
                ->cascadeOnDelete();

            $table->foreign('journal_line_id')
                ->references('journal_line_id')
                ->on('journal_lines');

            $table->unique(['reconciliation_id', 'journal_line_id'], 'bank_rec_items_rec_line_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_items');
        Schema::dropIfExists('bank_reconciliations');
    }
};
