<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('retail_sales', function (Blueprint $table) {
            if (! Schema::hasColumn('retail_sales', 'customer_id')) {
                $table->unsignedInteger('customer_id')
                    ->nullable()
                    ->after('user_id');
                $table->foreign('customer_id', 'retail_sales_customer_id_foreign')
                    ->references('customer_id')
                    ->on('customers')
                    ->nullOnDelete();
                $table->index('customer_id', 'retail_sales_customer_id_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('retail_sales', function (Blueprint $table) {
            if (Schema::hasColumn('retail_sales', 'customer_id')) {
                $table->dropForeign('retail_sales_customer_id_foreign');
                $table->dropColumn('customer_id');
            }
        });
    }
};
