<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('retail_sales', function (Blueprint $table) {
            if (! Schema::hasColumn('retail_sales', 'sale_channel')) {
                $table->string('sale_channel', 20)->default('RETAIL')->after('status');
            }
            if (! Schema::hasColumn('retail_sales', 'buyer_name')) {
                $table->string('buyer_name', 150)->nullable()->after('sale_channel');
            }
            if (! Schema::hasColumn('retail_sales', 'buyer_vat_no')) {
                $table->string('buyer_vat_no', 30)->nullable()->after('buyer_name');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('retail_sales', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('retail_sales', 'sale_channel')) {
                $columns[] = 'sale_channel';
            }
            if (Schema::hasColumn('retail_sales', 'buyer_name')) {
                $columns[] = 'buyer_name';
            }
            if (Schema::hasColumn('retail_sales', 'buyer_vat_no')) {
                $columns[] = 'buyer_vat_no';
            }
            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
