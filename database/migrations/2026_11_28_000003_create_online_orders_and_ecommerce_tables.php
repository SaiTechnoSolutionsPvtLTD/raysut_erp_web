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
        Schema::create('ecommerce_api_keys', function (Blueprint $table) {
            $table->increments('api_key_id');
            $table->string('key_name', 100);
            $table->string('key_prefix', 12);
            $table->string('key_hash', 64)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('online_orders', function (Blueprint $table) {
            $table->increments('online_order_id');
            $table->string('order_no', 50)->unique();
            $table->string('source', 30); // WEB, APP, MARKETPLACE, PHONE, WHATSAPP
            $table->string('external_ref', 100)->nullable();
            $table->string('customer_name', 150);
            $table->string('customer_phone', 50);
            $table->string('customer_email', 150)->nullable();
            $table->unsignedInteger('customer_id')->nullable();
            $table->string('delivery_method', 30); // DELIVERY, PICKUP
            $table->text('delivery_address')->nullable();
            $table->string('city', 100)->nullable();
            $table->text('delivery_notes')->nullable();
            $table->unsignedInteger('fulfilment_branch_id')->nullable();
            $table->unsignedInteger('fulfilment_warehouse_id')->nullable();
            $table->string('status', 30)->default('NEW'); // NEW, CONFIRMED, PACKED, OUT_FOR_DELIVERY, DELIVERED, COLLECTED, CANCELLED
            $table->string('payment_method', 30); // COD, PREPAID, CARD_ON_DELIVERY
            $table->string('payment_status', 30)->default('PENDING'); // PENDING, PAID, FAILED, REFUNDED
            $table->decimal('subtotal', 12, 3)->default(0);
            $table->decimal('delivery_fee', 12, 3)->default(0);
            $table->decimal('vat_total', 12, 3)->default(0);
            $table->decimal('grand_total', 12, 3)->default(0);
            $table->unsignedInteger('sales_order_id')->nullable();
            $table->unsignedInteger('invoice_id')->nullable();
            $table->timestamp('placed_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('api_key_id')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_ref'], 'online_orders_source_ext_ref_unique');
            $table->index('status');
            $table->index('placed_at');
        });

        Schema::create('online_order_items', function (Blueprint $table) {
            $table->increments('item_id');
            $table->unsignedInteger('online_order_id');
            $table->unsignedInteger('product_id');
            $table->string('sku_code', 50);
            $table->string('product_name', 200);
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 12, 3);
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('vat_amount', 12, 3);
            $table->decimal('line_total', 12, 3);
            $table->timestamps();

            $table->foreign('online_order_id')->references('online_order_id')->on('online_orders')->onDelete('cascade');
            $table->index('product_id');
        });

        Schema::create('online_order_status_logs', function (Blueprint $table) {
            $table->increments('log_id');
            $table->unsignedInteger('online_order_id');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->unsignedInteger('user_id')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('online_order_id')->references('online_order_id')->on('online_orders')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('online_order_status_logs');
        Schema::dropIfExists('online_order_items');
        Schema::dropIfExists('online_orders');
        Schema::dropIfExists('ecommerce_api_keys');
    }
};
