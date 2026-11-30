<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'goods_receipt_items' => ['pk' => 'grn_item_id', 'qty_col' => 'quantity_received', 'has_prod' => true],
            'wholesale_quotation_items' => ['pk' => 'item_id', 'qty_col' => 'quantity', 'has_prod' => true],
            'sales_order_items' => ['pk' => 'item_id', 'qty_col' => 'quantity', 'has_prod' => true],
            'delivery_note_items' => ['pk' => 'item_id', 'qty_col' => 'quantity_dispatched', 'has_prod' => true],
            'sales_invoice_items' => ['pk' => 'item_id', 'qty_col' => 'quantity', 'has_prod' => true],
            'harbor_requisition_items' => ['pk' => 'item_id', 'qty_col' => 'quantity', 'has_prod' => true],
            'duty_paid_conversion_items' => ['pk' => 'conversion_item_id', 'qty_col' => 'quantity_converted', 'has_prod' => false],
            'stock_adjustment_items' => ['pk' => 'adjustment_item_id', 'qty_col' => 'variance_quantity', 'has_prod' => false],
            'stock_transfer_items' => ['pk' => 'transfer_item_id', 'qty_col' => 'quantity', 'has_prod' => false],
            'retail_sale_items' => ['pk' => 'id', 'qty_col' => 'quantity', 'has_prod' => true],
        ];

        foreach ($tables as $tableName => $meta) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    if (!Schema::hasColumn($tableName, 'entered_uom_id')) {
                        $table->unsignedInteger('entered_uom_id')->nullable();
                        $table->foreign('entered_uom_id')->references('uom_id')->on('uom')->nullOnDelete();
                    }
                    if (!Schema::hasColumn($tableName, 'entered_quantity')) {
                        $table->decimal('entered_quantity', 12, 2)->nullable();
                    }
                    if (!Schema::hasColumn($tableName, 'conversion_factor')) {
                        $table->decimal('conversion_factor', 12, 6)->default(1.000000);
                    }
                });

                // Backfill existing rows
                $rows = DB::table($tableName)->get();
                foreach ($rows as $row) {
                    $pkVal = $row->{$meta['pk']};
                    $qty = (float)($row->{$meta['qty_col']} ?? 0);
                    $baseUomId = null;

                    if ($meta['has_prod'] && !empty($row->product_id)) {
                        $baseUomId = DB::table('products')->where('product_id', $row->product_id)->value('base_uom_id');
                    } elseif (!empty($row->batch_id)) {
                        $prodId = DB::table('stock_batches')->where('batch_id', $row->batch_id)->value('product_id');
                        if ($prodId) {
                            $baseUomId = DB::table('products')->where('product_id', $prodId)->value('base_uom_id');
                        }
                    }

                    if (!$baseUomId && isset($row->uom_id) && $row->uom_id) {
                        $baseUomId = $row->uom_id;
                    }

                    DB::table($tableName)->where($meta['pk'], $pkVal)->update([
                        'entered_uom_id' => $row->entered_uom_id ?: $baseUomId,
                        'entered_quantity' => $row->entered_quantity !== null ? $row->entered_quantity : $qty,
                        'conversion_factor' => $row->conversion_factor ?: 1.000000,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $tables = [
            'goods_receipt_items',
            'wholesale_quotation_items',
            'sales_order_items',
            'delivery_note_items',
            'sales_invoice_items',
            'harbor_requisition_items',
            'duty_paid_conversion_items',
            'stock_adjustment_items',
            'stock_transfer_items',
            'retail_sale_items',
        ];

        foreach ($tables as $t) {
            if (Schema::hasTable($t)) {
                Schema::table($t, function (Blueprint $table) use ($t) {
                    if (Schema::hasColumn($t, 'entered_uom_id')) {
                        $table->dropForeign(['entered_uom_id']);
                        $table->dropColumn('entered_uom_id');
                    }
                    if (Schema::hasColumn($t, 'entered_quantity')) {
                        $table->dropColumn('entered_quantity');
                    }
                    if (Schema::hasColumn($t, 'conversion_factor')) {
                        $table->dropColumn('conversion_factor');
                    }
                });
            }
        }
    }
};
