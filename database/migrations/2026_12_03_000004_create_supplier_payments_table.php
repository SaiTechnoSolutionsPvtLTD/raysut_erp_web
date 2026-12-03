<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('supplier_bills', 'paid_foreign_amount')) {
            Schema::table('supplier_bills', function (Blueprint $table) {
                $table->decimal('paid_foreign_amount', 18, 3)->default(0)->after('paid_amount');
            });
        }

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->increments('payment_id');
            $table->string('payment_no', 35)->unique();
            $table->unsignedInteger('bill_id');
            $table->unsignedInteger('supplier_id');
            $table->unsignedInteger('branch_id')->nullable();
            $table->date('payment_date');
            $table->string('method', 30)->default('CASH');
            $table->char('currency_code', 3)->default('OMR');
            $table->decimal('foreign_amount', 18, 3);
            $table->decimal('exchange_rate', 14, 6)->default(1);
            $table->decimal('base_amount', 18, 3);
            $table->decimal('settled_base_amount', 18, 3);
            $table->decimal('fx_gain_loss', 18, 3)->default(0);
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('POSTED');
            $table->string('void_reason', 255)->nullable();
            $table->unsignedInteger('paid_by')->nullable();
            $table->timestamps();

            $table->index(['bill_id', 'status'], 'idx_supplier_payments_bill_status');
            $table->index(['supplier_id', 'payment_date'], 'idx_supplier_payments_supplier_date');
            $table->index(['branch_id', 'payment_date'], 'idx_supplier_payments_branch_date');

            $table->foreign('bill_id')->references('bill_id')->on('supplier_bills')->onDelete('restrict');
            $table->foreign('supplier_id')->references('supplier_id')->on('suppliers')->onDelete('restrict');
            $table->foreign('branch_id')->references('branch_id')->on('branches')->onDelete('restrict');
            $table->foreign('currency_code')->references('currency_code')->on('currencies')->onDelete('restrict');
            $table->foreign('paid_by')->references('user_id')->on('users')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');

        if (Schema::hasColumn('supplier_bills', 'paid_foreign_amount')) {
            Schema::table('supplier_bills', function (Blueprint $table) {
                $table->dropColumn('paid_foreign_amount');
            });
        }
    }
};
