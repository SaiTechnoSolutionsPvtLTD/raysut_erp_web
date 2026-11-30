<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('retail_sales', function (Blueprint $table) {
            $table->decimal('discount_total', 12, 3)->default(0.000)->after('subtotal');
        });

        Schema::table('retail_sale_items', function (Blueprint $table) {
            $table->decimal('discount_amount', 12, 3)->default(0.000)->after('unit_price');
            $table->boolean('is_free')->default(false)->after('line_total');
            $table->unsignedInteger('promotion_id')->nullable()->after('is_free');

            $table->foreign('promotion_id')->references('promotion_id')->on('promotions')->onDelete('set null');
        });

        Schema::create('promotion_usages', function (Blueprint $table) {
            $table->increments('promotion_usage_id');
            $table->unsignedInteger('promotion_id');
            $table->string('source_type', 20); // RETAIL_SALE
            $table->unsignedInteger('source_id');
            $table->decimal('discount_amount', 12, 3)->default(0.000);
            $table->decimal('free_quantity', 12, 2)->default(0.00);
            $table->timestamp('used_at');
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();

            $table->foreign('promotion_id')->references('promotion_id')->on('promotions')->onDelete('cascade');
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_usages');

        Schema::table('retail_sale_items', function (Blueprint $table) {
            $table->dropForeign(['promotion_id']);
            $table->dropColumn(['discount_amount', 'is_free', 'promotion_id']);
        });

        Schema::table('retail_sales', function (Blueprint $table) {
            $table->dropColumn(['discount_total']);
        });
    }
};
