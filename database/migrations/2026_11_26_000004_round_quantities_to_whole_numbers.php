<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableColumns = [
            'purchase_order_items' => ['entered_quantity', 'quantity_ordered', 'quantity_received'],
            'purchase_order_item_locations' => ['entered_quantity', 'quantity_base'],
            'goods_receipt_items' => ['entered_quantity', 'quantity_received', 'quantity_ordered'],
            'duty_paid_conversion_items' => ['entered_quantity', 'quantity_converted'],
            'stock_adjustment_items' => ['entered_quantity', 'system_quantity', 'counted_quantity', 'variance_quantity'],
            'stock_transfer_items' => ['entered_quantity', 'quantity'],
            'wholesale_quotation_items' => ['entered_quantity', 'quantity'],
            'sales_order_items' => ['entered_quantity', 'quantity', 'quantity_reserved', 'quantity_dispatched'],
            'delivery_note_items' => ['entered_quantity', 'quantity_dispatched'],
            'sales_invoice_items' => ['entered_quantity', 'quantity'],
            'harbor_requisition_items' => ['entered_quantity', 'quantity'],
            'retail_sale_items' => ['entered_quantity', 'quantity'],
            'warehouse_stock' => ['quantity_on_hand', 'quantity_reserved', 'quantity_available'],
            'stock_batches' => ['initial_quantity', 'quantity_on_hand', 'quantity_reserved', 'quantity_available'],
            'stock_ledger' => ['quantity', 'balance_after'],
            'products' => ['reorder_level'],
        ];

        foreach ($tableColumns as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $updates = [];
            foreach ($columns as $col) {
                if (Schema::hasColumn($table, $col)) {
                    $updates[$col] = DB::raw("ROUND({$col})");
                }
            }

            if (! empty($updates)) {
                DB::table($table)->update($updates);
            }
        }
    }

    public function down(): void
    {
        // Normalization of fractional historical quantities is non-destructive and irreversible.
    }
};
