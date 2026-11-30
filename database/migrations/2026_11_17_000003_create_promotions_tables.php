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
        Schema::create('promotions', function (Blueprint $table) {
            $table->increments('promotion_id');
            $table->string('promo_code', 50)->unique();
            $table->string('promo_name', 150);
            $table->string('promo_type', 30); // PERCENT_OFF, AMOUNT_OFF, BUY_X_GET_Y, BUNDLE_PRICE
            $table->decimal('discount_value', 12, 3)->nullable(); // percent for PERCENT_OFF, OMR per unit for AMOUNT_OFF
            $table->decimal('bundle_price', 12, 3)->nullable();
            $table->decimal('min_quantity', 12, 2)->default(1);
            $table->boolean('repeatable')->default(true);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('priority')->default(100);
            $table->boolean('is_stackable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('promotion_items', function (Blueprint $table) {
            $table->increments('promotion_item_id');
            $table->unsignedInteger('promotion_id');
            $table->string('role', 30); // TARGET, BUY, GET, BUNDLE_ITEM
            $table->unsignedInteger('product_id')->nullable();
            $table->unsignedInteger('category_id')->nullable();
            $table->unsignedInteger('brand_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->timestamps();

            $table->foreign('promotion_id')->references('promotion_id')->on('promotions')->onDelete('cascade');
            $table->foreign('product_id')->references('product_id')->on('products')->onDelete('cascade');
            $table->foreign('category_id')->references('category_id')->on('product_categories')->onDelete('cascade');
            $table->foreign('brand_id')->references('brand_id')->on('brands')->onDelete('cascade');
        });

        Schema::create('promotion_branches', function (Blueprint $table) {
            $table->unsignedInteger('promotion_id');
            $table->unsignedInteger('branch_id');
            $table->primary(['promotion_id', 'branch_id']);

            $table->foreign('promotion_id')->references('promotion_id')->on('promotions')->onDelete('cascade');
            $table->foreign('branch_id')->references('branch_id')->on('branches')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promotion_branches');
        Schema::dropIfExists('promotion_items');
        Schema::dropIfExists('promotions');
    }
};
