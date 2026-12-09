<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_invoices', 'credited_amount')) {
                $table->decimal('credited_amount', 15, 3)->default(0)->after('amount_paid');
            }
        });

        Schema::table('supplier_bills', function (Blueprint $table) {
            if (! Schema::hasColumn('supplier_bills', 'debited_amount')) {
                $table->decimal('debited_amount', 15, 3)->default(0)->after('paid_amount');
            }
        });

        Schema::create('customer_credit_notes', function (Blueprint $table) {
            $table->id('note_id');
            $table->string('note_no', 50)->unique();
            $table->date('note_date');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('invoice_id');
            $table->string('reason', 500);
            $table->decimal('taxable_amount', 15, 3);
            $table->unsignedInteger('tax_rate_id')->nullable();
            $table->decimal('vat_amount', 15, 3)->default(0);
            $table->decimal('total_amount', 15, 3);
            $table->string('status', 20)->default('POSTED');
            $table->unsignedBigInteger('journal_id')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('customer_id')->references('customer_id')->on('customers');
            $table->foreign('invoice_id')->references('invoice_id')->on('sales_invoices');
            $table->foreign('tax_rate_id')->references('tax_rate_id')->on('tax_vat_rates');
            $table->foreign('journal_id')->references('journal_id')->on('journal_entries');
            $table->foreign('created_by')->references('user_id')->on('users');

            $table->index(['customer_id', 'status', 'note_date'], 'idx_cust_cn_cust_status_date');
        });

        Schema::create('supplier_debit_notes', function (Blueprint $table) {
            $table->id('note_id');
            $table->string('note_no', 50)->unique();
            $table->date('note_date');
            $table->unsignedInteger('supplier_id');
            $table->unsignedInteger('bill_id');
            $table->string('reason', 500);
            $table->decimal('taxable_amount', 15, 3);
            $table->unsignedInteger('tax_rate_id')->nullable();
            $table->decimal('vat_amount', 15, 3)->default(0);
            $table->decimal('total_amount', 15, 3);
            $table->string('status', 20)->default('POSTED');
            $table->unsignedBigInteger('journal_id')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('supplier_id')->references('supplier_id')->on('suppliers');
            $table->foreign('bill_id')->references('bill_id')->on('supplier_bills');
            $table->foreign('tax_rate_id')->references('tax_rate_id')->on('tax_vat_rates');
            $table->foreign('journal_id')->references('journal_id')->on('journal_entries');
            $table->foreign('created_by')->references('user_id')->on('users');

            $table->index(['supplier_id', 'status', 'note_date'], 'idx_supp_dn_supp_status_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_debit_notes');
        Schema::dropIfExists('customer_credit_notes');

        Schema::table('supplier_bills', function (Blueprint $table) {
            if (Schema::hasColumn('supplier_bills', 'debited_amount')) {
                $table->dropColumn('debited_amount');
            }
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            if (Schema::hasColumn('sales_invoices', 'credited_amount')) {
                $table->dropColumn('credited_amount');
            }
        });
    }
};
