<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('standard_journal_templates', function (Blueprint $table) {
            $table->id('template_id');
            $table->string('template_code', 30)->unique();
            $table->string('template_name', 150);
            $table->text('narration')->nullable();
            $table->unsignedInteger('branch_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign('branch_id')
                ->references('branch_id')
                ->on('branches')
                ->nullOnDelete();

            $table->foreign('created_by')
                ->references('user_id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('updated_by')
                ->references('user_id')
                ->on('users')
                ->nullOnDelete();

            $table->index(['is_active', 'template_code']);
        });

        Schema::create('standard_journal_template_lines', function (Blueprint $table) {
            $table->id('template_line_id');
            $table->unsignedBigInteger('template_id');
            $table->unsignedSmallInteger('line_order')->default(1);
            $table->unsignedBigInteger('account_id');
            $table->string('side', 10); // DEBIT or CREDIT
            $table->char('currency_code', 3)->default('OMR');
            $table->decimal('default_amount', 15, 3)->nullable();
            $table->text('narration')->nullable();

            $table->foreign('template_id')
                ->references('template_id')
                ->on('standard_journal_templates')
                ->cascadeOnDelete();

            $table->foreign('account_id')
                ->references('account_id')
                ->on('chart_of_accounts');

            $table->foreign('currency_code')
                ->references('currency_code')
                ->on('currencies');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('standard_journal_template_lines');
        Schema::dropIfExists('standard_journal_templates');
    }
};
