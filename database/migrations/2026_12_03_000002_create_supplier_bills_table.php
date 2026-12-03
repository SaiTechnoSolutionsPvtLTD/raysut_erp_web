<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_bills', function (Blueprint $table) {
            $table->increments('bill_id');
            $table->string('bill_no', 35)->unique();
            $table->string('supplier_bill_ref', 80);
            $table->unsignedInteger('supplier_id');
            $table->unsignedInteger('po_id')->nullable();
            $table->unsignedInteger('grn_id')->nullable();
            $table->unsignedInteger('branch_id')->nullable();
            $table->date('bill_date');
            $table->date('due_date');
            $table->char('currency_code', 3)->default('OMR');
            $table->decimal('exchange_rate', 14, 6)->default(1);
            $table->decimal('foreign_amount', 18, 3);
            $table->decimal('base_amount', 18, 3);
            $table->decimal('paid_amount', 18, 3)->default(0);
            $table->string('status', 20)->default('OPEN');
            $table->string('void_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'status'], 'idx_supplier_bills_supplier_status');
            $table->index(['branch_id', 'bill_date'], 'idx_supplier_bills_branch_date');
            $table->index(['grn_id', 'status'], 'idx_supplier_bills_grn_status');

            $table->foreign('supplier_id')->references('supplier_id')->on('suppliers')->onDelete('restrict');
            $table->foreign('po_id')->references('po_id')->on('purchase_orders')->onDelete('set null');
            $table->foreign('grn_id')->references('grn_id')->on('goods_receipt_notes')->onDelete('set null');
            $table->foreign('branch_id')->references('branch_id')->on('branches')->onDelete('restrict');
            $table->foreign('currency_code')->references('currency_code')->on('currencies')->onDelete('restrict');
            $table->foreign('created_by')->references('user_id')->on('users')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_bills');
    }
};
