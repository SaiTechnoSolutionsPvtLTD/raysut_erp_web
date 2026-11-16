<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_prices', function (Blueprint $table) {
            $table->increments('customer_price_id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('product_id');
            $table->decimal('unit_price', 12, 3);
            $table->decimal('min_quantity', 12, 2)->default(1);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('customer_id')->references('customer_id')->on('customers')->onDelete('restrict');
            $table->foreign('product_id')->references('product_id')->on('products')->onDelete('restrict');
            $table->index(['customer_id', 'product_id']);
        });

        Schema::create('supplier_prices', function (Blueprint $table) {
            $table->increments('supplier_price_id');
            $table->unsignedInteger('supplier_id');
            $table->unsignedInteger('product_id');
            $table->decimal('unit_price', 12, 3);
            $table->string('currency_code', 3);
            $table->decimal('min_quantity', 12, 2)->default(1);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('supplier_id')->references('supplier_id')->on('suppliers')->onDelete('restrict');
            $table->foreign('product_id')->references('product_id')->on('products')->onDelete('restrict');
            $table->index(['supplier_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_prices');
        Schema::dropIfExists('customer_prices');
    }
};

