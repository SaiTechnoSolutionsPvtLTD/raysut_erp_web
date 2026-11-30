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
            $table->unsignedInteger('entered_uom_id')->nullable()->after('product_id');
            $table->decimal('entered_quantity', 12, 2)->nullable()->after('entered_uom_id');
            $table->decimal('conversion_factor', 12, 6)->default(1.000000)->after('entered_quantity');

            $table->foreign('entered_uom_id')->references('uom_id')->on('uom')->nullOnDelete();
        });

        // Backfill existing rows: entered_uom_id = product base_uom_id, entered_quantity = quantity_ordered, conversion_factor = 1
        $items = DB::table('purchase_order_items')->get();
        foreach ($items as $item) {
            $baseUomId = DB::table('products')->where('product_id', $item->product_id)->value('base_uom_id');
            DB::table('purchase_order_items')->where('po_item_id', $item->po_item_id)->update([
                'entered_uom_id' => $baseUomId,
                'entered_quantity' => $item->quantity_ordered,
                'conversion_factor' => 1.000000,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropForeign(['entered_uom_id']);
            $table->dropColumn(['entered_uom_id', 'entered_quantity', 'conversion_factor']);
        });
    }
};
