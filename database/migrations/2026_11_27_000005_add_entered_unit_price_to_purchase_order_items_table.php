<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->decimal('entered_unit_price', 14, 3)->nullable()->after('unit_cost');
            $table->unsignedInteger('entered_price_uom_id')->nullable()->after('entered_unit_price');

            $table->foreign('entered_price_uom_id')->references('uom_id')->on('uom')->nullOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE purchase_order_items MODIFY unit_cost DECIMAL(14,6) NOT NULL DEFAULT 0.000000");
        }

        // Backfill existing rows
        $items = DB::table('purchase_order_items')->get();
        foreach ($items as $item) {
            $baseUomId = DB::table('products')->where('product_id', $item->product_id)->value('base_uom_id');
            $priceUomId = $item->entered_uom_id ?: $baseUomId;
            DB::table('purchase_order_items')->where('po_item_id', $item->po_item_id)->update([
                'entered_unit_price' => $item->unit_cost,
                'entered_price_uom_id' => $priceUomId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropForeign(['entered_price_uom_id']);
            $table->dropColumn(['entered_unit_price', 'entered_price_uom_id']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE purchase_order_items MODIFY unit_cost DECIMAL(12,3) NOT NULL DEFAULT 0.000");
        }
    }
};
