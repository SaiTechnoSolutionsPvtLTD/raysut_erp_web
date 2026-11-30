<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockBatch;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\StockLedgerService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixGroceryDemoStockCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stock:fix-grocery-demo
                            {--dry-run : Preview changes without persisting to the database}
                            {--qty=10 : Target on-hand quantity per product in target warehouse}
                            {--warehouse= : Target warehouse code or ID}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Relocate and adjust grocery demo product inventory to the shared warehouse with balanced ledger entries';

    /**
     * Execute the console command.
     */
    public function handle(StockLedgerService $stockLedgerService): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        $targetQty = (float) $this->option('qty');
        $warehouseOption = $this->option('warehouse');

        if ($targetQty < 0) {
            $this->error('Target quantity must be zero or positive.');
            return 1;
        }

        // 1. Resolve Target Warehouse
        $targetWarehouse = null;
        if ($warehouseOption) {
            $targetWarehouse = Warehouse::where('warehouse_id', $warehouseOption)
                ->orWhere('warehouse_code', $warehouseOption)
                ->where('is_active', true)
                ->first();

            if (! $targetWarehouse) {
                $this->error("Specified target warehouse '{$warehouseOption}' not found or inactive.");
                return 1;
            }

            if ($targetWarehouse->warehouse_type === 'DUTY_FREE_BONDED') {
                $this->error("Target warehouse '{$targetWarehouse->warehouse_code}' is DUTY_FREE_BONDED. Duty-paid grocery stock cannot sit in bonded storage.");
                return 1;
            }
        }

        if (! $targetWarehouse) {
            $liquorWarehouseCode = env('GROCERY_STOCK_WAREHOUSE');
            if ($liquorWarehouseCode) {
                $targetWarehouse = Warehouse::where('warehouse_code', $liquorWarehouseCode)
                    ->where('is_active', true)
                    ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                    ->first();
            }
        }

        if (! $targetWarehouse) {
            // Find active non-bonded warehouse with most stock rows for non-grocery products
            $nonGroceryCatIds = ProductCategory::where('grocery_allowed', false)
                ->orWhereNull('grocery_allowed')
                ->pluck('category_id')
                ->toArray();

            $topWhId = DB::table('warehouse_stock')
                ->join('warehouses', 'warehouse_stock.warehouse_id', '=', 'warehouses.warehouse_id')
                ->join('products', 'warehouse_stock.product_id', '=', 'products.product_id')
                ->where('warehouses.is_active', true)
                ->where('warehouses.warehouse_type', '!=', 'DUTY_FREE_BONDED')
                ->whereIn('products.category_id', $nonGroceryCatIds)
                ->select('warehouses.warehouse_id', DB::raw('COUNT(DISTINCT warehouse_stock.product_id) as prod_count'))
                ->groupBy('warehouses.warehouse_id')
                ->orderByDesc('prod_count')
                ->value('warehouses.warehouse_id');

            if ($topWhId) {
                $targetWarehouse = Warehouse::find($topWhId);
            }
        }

        if (! $targetWarehouse) {
            $targetWarehouse = Warehouse::where('warehouse_code', 'WH-GRC-MAIN')->first();
        }

        if (! $targetWarehouse) {
            $this->error('Could not automatically determine target warehouse and WH-GRC-MAIN was not found.');
            return 1;
        }

        $this->info("Target Warehouse: {$targetWarehouse->warehouse_code} ({$targetWarehouse->warehouse_name}) [Channel: {$targetWarehouse->sales_channel}]");
        $this->info("Target Qty per SKU: {$targetQty}");
        if ($isDryRun) {
            $this->warn('DRY RUN MODE: No database changes will be committed.');
        }

        // 2. Resolve Admin User for Ledger Audit
        $user = User::where('username', 'admin')->first()
            ?? User::where('email', 'admin@rmsc.om')->first()
            ?? User::first();

        if (! $user) {
            $this->error('No administrative user found to record stock ledger audit.');
            return 1;
        }

        // 3. Find Grocery Demo Products (SKU-GRC-*)
        $products = Product::where('sku_code', 'like', 'SKU-GRC-%')
            ->orderBy('sku_code')
            ->get();

        if ($products->isEmpty()) {
            $this->warn('No grocery demo products found with SKU pattern SKU-GRC-*.');
            return 0;
        }

        $tableRows = [];
        $warnings = [];

        // Wrap execution in a database transaction
        DB::beginTransaction();
        try {
            foreach ($products as $product) {
                // Find or create default batch for product
                $batch = StockBatch::where('product_id', $product->product_id)
                    ->where('duty_status', 'DUTY_PAID')
                    ->orderBy('batch_id', 'desc')
                    ->first();

                if (! $batch) {
                    $batch = StockBatch::create([
                        'product_id' => $product->product_id,
                        'batch_number' => 'BATCH-GRC-' . substr(md5($product->sku_code), 0, 8),
                        'duty_status' => 'DUTY_PAID',
                        'expiry_date' => Carbon::now()->addDays(180),
                    ]);
                }

                // Check stock in other warehouses
                $otherStocks = WarehouseStock::with('warehouse')
                    ->where('product_id', $product->product_id)
                    ->where('warehouse_id', '!=', $targetWarehouse->warehouse_id)
                    ->where('quantity_on_hand', '>', 0)
                    ->get();

                $prevSummaryParts = [];
                foreach ($otherStocks as $otherStock) {
                    $whCode = $otherStock->warehouse?->warehouse_code ?? "WH-{$otherStock->warehouse_id}";
                    $onHand = (float) $otherStock->quantity_on_hand;
                    $reserved = (float) $otherStock->quantity_reserved;
                    $prevSummaryParts[] = "{$whCode}: {$onHand}";

                    if ($reserved > 0) {
                        $warnings[] = "Warning: Product {$product->sku_code} in {$whCode} has {$reserved} reserved units. Only available units will be relocated.";
                    }

                    $relocateQty = max(0, $onHand - $reserved);
                    if ($relocateQty > 0) {
                        $stockLedgerService->transferStock(
                            $otherStock->warehouse_id,
                            $targetWarehouse->warehouse_id,
                            $product->product_id,
                            $otherStock->batch_id,
                            $relocateQty,
                            [
                                'movement_type' => 'TRANSFER_OUT',
                                'reference_type' => 'stock_relocation',
                                'reference_no' => 'DEMO-RELOCATE-' . $product->sku_code,
                                'branch_id' => $targetWarehouse->branch_id ?? 1,
                                'user_id' => $user->user_id,
                                'notes' => "Relocated grocery demo stock from {$whCode} to {$targetWarehouse->warehouse_code}",
                            ]
                        );
                    }
                }

                // Check target warehouse stock
                $targetStock = WarehouseStock::where('warehouse_id', $targetWarehouse->warehouse_id)
                    ->where('product_id', $product->product_id)
                    ->where('batch_id', $batch->batch_id)
                    ->first();

                $currentOnHand = $targetStock ? (float) $targetStock->quantity_on_hand : 0.0;
                $currentReserved = $targetStock ? (float) $targetStock->quantity_reserved : 0.0;

                if (empty($prevSummaryParts)) {
                    $prevSummary = "{$targetWarehouse->warehouse_code}: {$currentOnHand}";
                } else {
                    $prevSummary = implode(', ', $prevSummaryParts);
                    if ($currentOnHand > 0) {
                        $prevSummary .= ", {$targetWarehouse->warehouse_code}: {$currentOnHand}";
                    }
                }

                $status = 'OK';

                if ($currentReserved > $targetQty) {
                    $warnings[] = "Product {$product->sku_code} in {$targetWarehouse->warehouse_code} has {$currentReserved} reserved units, which exceeds target qty of {$targetQty}. Refusing to adjust below reserved.";
                    $status = 'SKIPPED (Reserved > Qty)';
                    $newSummary = "{$targetWarehouse->warehouse_code}: {$currentOnHand}";
                } else {
                    if (! $targetStock) {
                        $stockLedgerService->recordIntake(
                            $targetWarehouse->warehouse_id,
                            $product->product_id,
                            $batch->batch_id,
                            $targetQty,
                            [
                                'movement_type' => 'INTAKE_GRN',
                                'reference_type' => 'stock_adjustment',
                                'reference_no' => 'DEMO-FIX-' . $product->sku_code,
                                'branch_id' => $targetWarehouse->branch_id ?? 1,
                                'user_id' => $user->user_id,
                                'notes' => "Initialized demo grocery stock to {$targetQty}",
                            ]
                        );
                        $status = 'Created (Intake)';
                    } elseif (abs($currentOnHand - $targetQty) > 0.0001) {
                        $stockLedgerService->adjustStock(
                            $targetWarehouse->warehouse_id,
                            $product->product_id,
                            $batch->batch_id,
                            $targetQty,
                            [
                                'reference_type' => 'stock_adjustment',
                                'reference_no' => 'DEMO-FIX-' . $product->sku_code,
                                'branch_id' => $targetWarehouse->branch_id ?? 1,
                                'user_id' => $user->user_id,
                                'notes' => "Adjusted demo grocery stock to {$targetQty}",
                            ]
                        );
                        $status = 'Adjusted';
                    } else {
                        $status = 'Already Exact';
                    }
                    $newSummary = "{$targetWarehouse->warehouse_code}: {$targetQty}";
                }

                $tableRows[] = [
                    $product->sku_code,
                    $product->product_name,
                    $prevSummary,
                    $newSummary,
                    $status,
                ];
            }

            if ($isDryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            $this->error('Failed to adjust grocery demo stock: ' . $e->getMessage());
            return 1;
        }

        // 4. Output Results Table
        $this->table(
            ['SKU', 'Product Name', 'Previous WH & Qty', 'New WH & Qty', 'Status'],
            $tableRows
        );

        if (! empty($warnings)) {
            $this->newLine();
            foreach ($warnings as $w) {
                $this->warn($w);
            }
        }

        if ($isDryRun) {
            $this->newLine();
            $this->info('Dry-run completed successfully. No database modifications were made.');
            return 0;
        }

        $this->newLine();
        $this->info("Stock adjustments completed successfully for {$products->count()} grocery products.");

        // 5. Run ReconcileStockCommand to prove ledger balance
        $this->newLine();
        $this->info('Running stock reconciliation verification on target warehouse...');
        $this->call('stock:reconcile', [
            '--warehouse' => $targetWarehouse->warehouse_id,
        ]);

        return 0;
    }
}
