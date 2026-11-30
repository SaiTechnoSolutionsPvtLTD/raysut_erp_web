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
        Schema::create('vessels', function (Blueprint $table) {
            $table->increments('vessel_id');
            $table->string('vessel_name', 150);
            $table->string('imo_number', 50)->nullable()->unique();
            $table->string('call_sign', 50)->nullable();
            $table->string('flag_country', 100)->nullable();
            $table->string('vessel_type', 30)->default('CARGO'); // CARGO | TANKER | CRUISE | FISHING | NAVAL | OTHER
            $table->unsignedInteger('agent_customer_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('agent_customer_id')->references('customer_id')->on('customers')->onDelete('set null');
        });

        Schema::create('harbor_requisitions', function (Blueprint $table) {
            $table->increments('requisition_id');
            $table->string('requisition_no', 50)->unique();
            $table->unsignedInteger('vessel_id');
            $table->unsignedInteger('agent_customer_id');
            $table->unsignedInteger('branch_id');
            $table->string('port_name', 100);
            $table->string('berth', 50)->nullable();
            $table->date('eta_date');
            $table->date('etd_date')->nullable();
            $table->string('delivery_location', 255)->nullable();
            $table->string('status', 30)->default('DRAFT'); // DRAFT | SUBMITTED | APPROVED | REJECTED | ISSUED | INVOICED | CANCELLED
            $table->unsignedInteger('requested_by');
            $table->unsignedInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('reject_reason')->nullable();
            $table->text('remarks')->nullable();
            $table->decimal('subtotal', 12, 3)->default(0);
            $table->decimal('vat_total', 12, 3)->default(0);
            $table->decimal('grand_total', 12, 3)->default(0);
            $table->unsignedInteger('sales_order_id')->nullable();
            $table->timestamps();

            $table->foreign('vessel_id')->references('vessel_id')->on('vessels')->onDelete('restrict');
            $table->foreign('agent_customer_id')->references('customer_id')->on('customers')->onDelete('restrict');
            $table->foreign('branch_id')->references('branch_id')->on('branches')->onDelete('restrict');
            $table->foreign('requested_by')->references('user_id')->on('users')->onDelete('restrict');
            $table->foreign('approved_by')->references('user_id')->on('users')->onDelete('set null');
            $table->foreign('sales_order_id')->references('order_id')->on('sales_orders')->onDelete('set null');
        });

        Schema::create('harbor_requisition_items', function (Blueprint $table) {
            $table->increments('item_id');
            $table->unsignedInteger('requisition_id');
            $table->unsignedInteger('product_id');
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 12, 3);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('line_total', 12, 3);
            $table->timestamps();

            $table->foreign('requisition_id')->references('requisition_id')->on('harbor_requisitions')->onDelete('cascade');
            $table->foreign('product_id')->references('product_id')->on('products')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('harbor_requisition_items');
        Schema::dropIfExists('harbor_requisitions');
        Schema::dropIfExists('vessels');
    }
};
