<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cheque_templates')) {
            Schema::create('cheque_templates', function (Blueprint $table) {
                $table->increments('template_id');
                $table->string('template_name', 150);
                $table->string('bank_name', 150);
                $table->string('branch_name', 150)->nullable();
                $table->string('image_path', 500)->nullable();
                $table->unsignedInteger('image_width_px')->nullable();
                $table->unsignedInteger('image_height_px')->nullable();
                $table->decimal('width_mm', 8, 2)->default(188.00);
                $table->decimal('height_mm', 8, 2)->default(80.00);
                $table->string('amount_mode', 16)->default('SPLIT');
                $table->string('date_format', 32)->default('d/m/Y');
                $table->json('fields')->nullable();
                $table->decimal('nudge_x_mm', 6, 2)->default(0);
                $table->decimal('nudge_y_mm', 6, 2)->default(0);
                $table->string('default_print_mode', 16)->default('LEAF');
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('created_by')->nullable();
                $table->foreign('created_by')->references('user_id')->on('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('bank_accounts') && ! Schema::hasColumn('bank_accounts', 'cheque_template_id')) {
            Schema::table('bank_accounts', function (Blueprint $table) {
                $table->unsignedInteger('cheque_template_id')->nullable()->after('gl_account_id');
                $table->foreign('cheque_template_id')->references('template_id')->on('cheque_templates')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bank_accounts') && Schema::hasColumn('bank_accounts', 'cheque_template_id')) {
            Schema::table('bank_accounts', function (Blueprint $table) {
                $table->dropForeign(['cheque_template_id']);
                $table->dropColumn('cheque_template_id');
            });
        }

        Schema::dropIfExists('cheque_templates');
    }
};
