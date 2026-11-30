<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Products table
        Schema::table('products', function (Blueprint $table) {
            $this->addIndexSafely($table, 'products', ['is_active'], 'products_is_active_idx');
            $this->addIndexSafely($table, 'products', ['barcode'], 'products_barcode_idx');
            $this->addIndexSafely($table, 'products', ['sku_code'], 'products_sku_code_idx');
            $this->addIndexSafely($table, 'products', ['product_name'], 'products_product_name_idx');
            $this->addIndexSafely($table, 'products', ['category_id'], 'products_category_id_idx');
        });

        // 2. Warehouse Stock table
        Schema::table('warehouse_stock', function (Blueprint $table) {
            $this->addIndexSafely($table, 'warehouse_stock', ['product_id', 'warehouse_id'], 'wh_stock_prod_wh_idx');
            $this->addIndexSafely($table, 'warehouse_stock', ['warehouse_id', 'product_id', 'batch_id'], 'wh_stock_wh_prod_batch_idx');
        });

        // 3. Stock Batches table
        Schema::table('stock_batches', function (Blueprint $table) {
            $this->addIndexSafely($table, 'stock_batches', ['batch_id', 'duty_status', 'expiry_date'], 'batches_id_duty_exp_idx');
            $this->addIndexSafely($table, 'stock_batches', ['product_id', 'duty_status', 'expiry_date'], 'batches_prod_duty_exp_idx');
        });

        // 4. Product Pricing Tiers table
        if (Schema::hasTable('product_pricing_tiers')) {
            Schema::table('product_pricing_tiers', function (Blueprint $table) {
                $this->addIndexSafely($table, 'product_pricing_tiers', ['product_id', 'price_tier'], 'pricing_tiers_prod_tier_idx');
            });
        }

        // 5. Warehouses table
        Schema::table('warehouses', function (Blueprint $table) {
            $this->addIndexSafely($table, 'warehouses', ['branch_id', 'sales_channel', 'is_active'], 'wh_branch_channel_active_idx');
        });

        // 6. Cashier Shifts table
        if (Schema::hasTable('cashier_shifts')) {
            Schema::table('cashier_shifts', function (Blueprint $table) {
                $this->addIndexSafely($table, 'cashier_shifts', ['user_id', 'status'], 'shifts_user_status_idx');
                $this->addIndexSafely($table, 'cashier_shifts', ['counter_id', 'status'], 'shifts_counter_status_idx');
            });
        }

        // 7. Counters table
        Schema::table('counters', function (Blueprint $table) {
            $this->addIndexSafely($table, 'counters', ['branch_id', 'is_active'], 'counters_branch_active_idx');
        });
    }

    public function down(): void
    {
        // Safe rollback ignoring missing indexes
        $tables = [
            'products' => ['products_is_active_idx', 'products_barcode_idx', 'products_sku_code_idx', 'products_product_name_idx', 'products_category_id_idx'],
            'warehouse_stock' => ['wh_stock_prod_wh_idx', 'wh_stock_wh_prod_batch_idx'],
            'stock_batches' => ['batches_id_duty_exp_idx', 'batches_prod_duty_exp_idx'],
            'product_pricing_tiers' => ['pricing_tiers_prod_tier_idx'],
            'warehouses' => ['wh_branch_channel_active_idx'],
            'cashier_shifts' => ['shifts_user_status_idx', 'shifts_counter_status_idx'],
            'counters' => ['counters_branch_active_idx'],
        ];

        foreach ($tables as $table => $indexes) {
            if (Schema::hasTable($table)) {
                Schema::table($table, function (Blueprint $blueprint) use ($table, $indexes) {
                    foreach ($indexes as $index) {
                        try {
                            if (Schema::hasIndex($table, $index)) {
                                $blueprint->dropIndex($index);
                            }
                        } catch (\Throwable $e) {
                            // Ignored during down
                        }
                    }
                });
            }
        }
    }

    protected function addIndexSafely(Blueprint $table, string $tableName, array $columns, string $indexName): void
    {
        try {
            if (! Schema::hasIndex($tableName, $indexName)) {
                $table->index($columns, $indexName);
            }
        } catch (\Throwable $e) {
            // Already exists or unsupported
        }
    }
};
