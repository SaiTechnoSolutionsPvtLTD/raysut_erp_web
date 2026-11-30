<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->string('order_channel', 20)->default('WHOLESALE')->after('so_no');
            $table->unsignedInteger('requisition_id')->nullable()->after('quotation_id');

            $table->foreign('requisition_id')->references('requisition_id')->on('harbor_requisitions')->onDelete('set null');
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->string('order_channel', 20)->default('WHOLESALE')->after('invoice_no');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn('order_channel');
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['requisition_id']);
            }
            $table->dropColumn(['order_channel', 'requisition_id']);
        });
    }
};
