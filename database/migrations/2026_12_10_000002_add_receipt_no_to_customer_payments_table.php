<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('customer_payments', 'receipt_no')) {
                $table->string('receipt_no', 50)->nullable()->unique()->after('payment_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customer_payments', function (Blueprint $table) {
            if (Schema::hasColumn('customer_payments', 'receipt_no')) {
                $table->dropUnique(['receipt_no']);
                $table->dropColumn('receipt_no');
            }
        });
    }
};
