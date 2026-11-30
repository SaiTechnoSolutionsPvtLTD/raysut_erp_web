<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add nullable warehouse_id to purchase_order_items and backfill from PO header
        Schema::table('purchase_order_items', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_order_items', 'warehouse_id')) {
                $table->unsignedInteger('warehouse_id')->nullable()->after('product_id');
                $table->foreign('warehouse_id')->references('warehouse_id')->on('warehouses')->nullOnDelete();
            }
        });

        $validWarehouseIds = DB::table('warehouses')->pluck('warehouse_id')->flip()->all();

        $poItems = DB::table('purchase_order_items')->get();
        foreach ($poItems as $item) {
            if ($item->warehouse_id === null) {
                $poWarehouseId = DB::table('purchase_orders')->where('po_id', $item->po_id)->value('warehouse_id');
                if ($poWarehouseId !== null && isset($validWarehouseIds[$poWarehouseId])) {
                    DB::table('purchase_order_items')
                        ->where('po_item_id', $item->po_item_id)
                        ->update(['warehouse_id' => $poWarehouseId]);
                }
            }
        }

        // 2. Create purchase_order_item_locations table
        if (!Schema::hasTable('purchase_order_item_locations')) {
            Schema::create('purchase_order_item_locations', function (Blueprint $table) {
                $table->bigIncrements('po_item_location_id');
                $table->unsignedBigInteger('po_item_id');
                $table->unsignedInteger('warehouse_id');
                $table->decimal('entered_quantity', 12, 2);
                $table->unsignedInteger('entered_uom_id')->nullable();
                $table->decimal('conversion_factor', 12, 6)->default(1.000000);
                $table->decimal('quantity_base', 12, 2);
                $table->timestamps();

                $table->foreign('po_item_id')
                    ->references('po_item_id')
                    ->on('purchase_order_items')
                    ->cascadeOnDelete();
                $table->foreign('warehouse_id')
                    ->references('warehouse_id')
                    ->on('warehouses')
                    ->restrictOnDelete();
                $table->foreign('entered_uom_id')
                    ->references('uom_id')
                    ->on('uom')
                    ->nullOnDelete();
            });
        }

        // Backfill one default location row for each existing purchase_order_item
        $poItems = DB::table('purchase_order_items')->get();
        foreach ($poItems as $item) {
            $exists = DB::table('purchase_order_item_locations')->where('po_item_id', $item->po_item_id)->exists();
            if (!$exists && $item->warehouse_id !== null && isset($validWarehouseIds[$item->warehouse_id])) {
                DB::table('purchase_order_item_locations')->insert([
                    'po_item_id' => $item->po_item_id,
                    'warehouse_id' => $item->warehouse_id,
                    'entered_quantity' => $item->entered_quantity ?? $item->quantity_ordered,
                    'entered_uom_id' => $item->entered_uom_id,
                    'conversion_factor' => $item->conversion_factor ?? 1.000000,
                    'quantity_base' => $item->quantity_ordered,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 3. Add nullable warehouse_id to goods_receipt_items and backfill from GRN header
        Schema::table('goods_receipt_items', function (Blueprint $table) {
            if (!Schema::hasColumn('goods_receipt_items', 'warehouse_id')) {
                $table->unsignedInteger('warehouse_id')->nullable()->after('batch_id');
                $table->foreign('warehouse_id')->references('warehouse_id')->on('warehouses')->nullOnDelete();
            }
        });

        $grnItems = DB::table('goods_receipt_items')->get();
        foreach ($grnItems as $gItem) {
            if ($gItem->warehouse_id === null) {
                $grnWarehouseId = DB::table('goods_receipt_notes')->where('grn_id', $gItem->grn_id)->value('warehouse_id');
                if ($grnWarehouseId !== null && isset($validWarehouseIds[$grnWarehouseId])) {
                    DB::table('goods_receipt_items')
                        ->where('grn_item_id', $gItem->grn_item_id)
                        ->update(['warehouse_id' => $grnWarehouseId]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('goods_receipt_items', function (Blueprint $table) {
            if (Schema::hasColumn('goods_receipt_items', 'warehouse_id')) {
                $table->dropForeign(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            }
        });

        Schema::dropIfExists('purchase_order_item_locations');

        Schema::table('purchase_order_items', function (Blueprint $table) {
            if (Schema::hasColumn('purchase_order_items', 'warehouse_id')) {
                $table->dropForeign(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            }
        });
    }
};
