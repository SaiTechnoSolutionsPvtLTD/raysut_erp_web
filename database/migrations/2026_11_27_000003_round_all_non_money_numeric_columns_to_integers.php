<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BACKUP REQUIRED: This migration rounds existing non-money quantity and count columns
 * to whole numbers directly in the database. Ensure a full backup is taken before execution.
 */
return new class extends Migration
{
    /**
     * One-time data migration rounding existing non-money numeric data to whole numbers.
     * Conversion factors, money, percentages, weights, and rates are strictly excluded.
     */
    public function up(): void
    {
        // Table -> Columns to round
        $targets = [
            'products' => ['reorder_level'],
            'customers' => ['payment_terms_days'],
            'customer_prices' => ['min_quantity'],
            'supplier_prices' => ['min_quantity'],
            'purchase_order_items' => ['entered_quantity', 'quantity_ordered', 'quantity_received'],
            'purchase_order_item_locations' => ['entered_quantity', 'quantity_base'],
            'goods_receipt_items' => ['entered_quantity', 'quantity_received', 'quantity_ordered'],
            'retail_sale_items' => ['entered_quantity', 'quantity'],
            'wholesale_quotation_items' => ['entered_quantity', 'quantity'],
            'sales_order_items' => ['entered_quantity', 'quantity', 'quantity_reserved', 'quantity_dispatched'],
            'delivery_note_items' => ['entered_quantity', 'quantity_dispatched'],
            'sales_invoice_items' => ['entered_quantity', 'quantity'],
            'harbor_requisition_items' => ['entered_quantity', 'quantity'],
            'duty_paid_conversion_items' => ['entered_quantity', 'quantity_converted'],
            'stock_adjustment_items' => ['entered_quantity', 'system_quantity', 'counted_quantity', 'variance_quantity'],
            'stock_transfer_items' => ['entered_quantity', 'quantity'],
            'warehouse_stock' => ['quantity_on_hand', 'quantity_reserved', 'quantity_available'],
        ];

        foreach ($targets as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    try {
                        DB::statement("UPDATE `{$table}` SET `{$column}` = ROUND(`{$column}`) WHERE `{$column}` IS NOT NULL");
                    } catch (\Throwable $e) {
                        // SQLite syntax fallback (no backticks needed, ROUND is identical)
                        try {
                            DB::statement("UPDATE {$table} SET {$column} = ROUND({$column}) WHERE {$column} IS NOT NULL");
                        } catch (\Throwable $ignored) {
                            // Non-fatal if driver differs
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // BACKUP REQUIRED: Rounding is irreversible without a database backup.
        // No-op rollback with warning.
        if (app()->runningInConsole()) {
            echo "WARNING: Cannot roll back whole-number rounding migration. Restoring previous fractional values requires a database backup.\n";
        }
    }
};
