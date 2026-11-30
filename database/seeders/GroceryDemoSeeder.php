<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Company;
use App\Models\Counter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Promotion;
use App\Models\PromotionItem;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\PosCheckoutService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GroceryDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            if (isset($this->command)) {
                $this->command->error('Refusing to run demo seeder in production.');
            }
            return;
        }

        if (Product::count() > 300 && env('DEMO_SEED_FORCE') != 1) {
            if (isset($this->command)) {
                $this->command->warn('Refusing to run demo seeder: products table already has ' . Product::count() . ' rows. Set DEMO_SEED_FORCE=1 to override.');
            }
            return;
        }

        DB::transaction(function () {
            // 0. Base Company and Super Admin
            $company = Company::first() ?? Company::create([
                'company_name' => 'Raysut Marketing & Supply Co LLC',
                'base_currency_code' => 'OMR',
                'is_active' => true,
            ]);
            $companyId = $company->company_id;

            $superAdmin = User::where('username', 'admin')->first()
                ?? User::where('email', 'admin@rmsc.om')->first()
                ?? User::first();

            if (! $superAdmin) {
                $superAdmin = User::create([
                    'username' => 'admin',
                    'full_name' => 'System Administrator',
                    'email' => 'admin@rmsc.om',
                    'password' => 'password',
                    'is_active' => true,
                ]);
            }

            $superRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
            if (! $superAdmin->hasRole('Super Admin')) {
                $superAdmin->roles()->syncWithoutDetaching([$superRole->role_id]);
            }

            // 1. Branch BR-GRC: Muscat Grocery Mart
            $groceryBranch = Branch::updateOrCreate(
                ['branch_code' => 'BR-GRC'],
                [
                    'company_id' => $companyId,
                    'branch_name' => 'Muscat Grocery Mart',
                    'branch_type' => 'GROCERY',
                    'city' => 'Muscat',
                    'address' => 'Al Ghubrah North, Muscat',
                    'is_active' => true,
                ]
            );

            // 2. Warehouse WH-GRC-MAIN: sales_channel GROCERY, duty-paid MAIN type
            $groceryWarehouse = Warehouse::updateOrCreate(
                ['warehouse_code' => 'WH-GRC-MAIN'],
                [
                    'company_id' => $companyId,
                    'branch_id' => $groceryBranch->branch_id,
                    'warehouse_name' => 'Muscat Grocery Central Warehouse',
                    'warehouse_type' => 'MAIN',
                    'sales_channel' => 'GROCERY',
                    'is_active' => true,
                ]
            );

            // Determine stock location (liquor warehouse or fallback to WH-GRC-MAIN)
            $liquorWarehouseCode = env('GROCERY_STOCK_WAREHOUSE');
            $targetWarehouse = null;
            if ($liquorWarehouseCode) {
                $targetWarehouse = Warehouse::where('warehouse_code', $liquorWarehouseCode)
                    ->where('is_active', true)
                    ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                    ->first();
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
                $targetWarehouse = $groceryWarehouse;
            }

            // Allow shared channel 'ALL' if warehouse holds both liquor and grocery stock
            if ($targetWarehouse->warehouse_id !== $groceryWarehouse->warehouse_id) {
                if ($targetWarehouse->sales_channel !== 'ALL') {
                    $targetWarehouse->update(['sales_channel' => 'ALL']);
                }
            }

            // 3. Counter CNT-GRC-01: sales_channel GROCERY mapped to target warehouse
            $groceryCounter = Counter::updateOrCreate(
                ['counter_code' => 'CNT-GRC-01'],
                [
                    'branch_id' => $groceryBranch->branch_id,
                    'warehouse_id' => $targetWarehouse->warehouse_id,
                    'counter_name' => 'Grocery Checkout 1',
                    'terminal_id' => 'POS-GRC-01',
                    'sales_channel' => 'GROCERY',
                    'is_active' => true,
                ]
            );

            // 4. Cashier User cashier_grc
            $cashierUser = User::where('username', 'cashier_grc')->first();
            if (! $cashierUser) {
                $cashierUser = User::create([
                    'username' => 'cashier_grc',
                    'full_name' => 'Grocery Cashier',
                    'email' => 'cashier_grc@rmsc.om',
                    'password' => 'password',
                    'default_branch_id' => $groceryBranch->branch_id,
                    'is_active' => true,
                ]);
            } else {
                $cashierUser->update([
                    'full_name' => 'Grocery Cashier',
                    'email' => 'cashier_grc@rmsc.om',
                    'default_branch_id' => $groceryBranch->branch_id,
                    'is_active' => true,
                ]);
            }

            $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
            if (! $cashierUser->hasRole('Cashier')) {
                $cashierUser->roles()->syncWithoutDetaching([$cashierRole->role_id]);
            }
            $cashierUser->branches()->syncWithoutDetaching([$groceryBranch->branch_id]);

            // Open Shift for cashier_grc on CNT-GRC-01
            $shiftService = app(ShiftService::class);
            $openShift = CashierShift::where('user_id', $cashierUser->user_id)
                ->where('counter_id', $groceryCounter->counter_id)
                ->where('status', 'OPEN')
                ->first();

            if (! $openShift) {
                // Safely close any orphaned shifts to avoid unique constraint / shift collisions
                CashierShift::where('user_id', $cashierUser->user_id)
                    ->where('status', 'OPEN')
                    ->update(['status' => 'CLOSED', 'closed_at' => now(), 'counted_cash' => 50.000]);

                CashierShift::where('counter_id', $groceryCounter->counter_id)
                    ->where('status', 'OPEN')
                    ->update(['status' => 'CLOSED', 'closed_at' => now(), 'counted_cash' => 50.000]);

                $openShift = $shiftService->open($cashierUser, $groceryCounter->counter_id, 50.000, 'Morning Grocery Shift');
            }

            // 5. Category channel flags (firstOrCreate to protect existing master rows)
            $catStaples = ProductCategory::firstOrCreate(
                ['category_code' => 'CAT-GRC-STAPLES'],
                ['category_name' => 'Grocery Staples', 'grocery_allowed' => true, 'ecommerce_allowed' => true, 'is_active' => true]
            );
            $catDairy = ProductCategory::firstOrCreate(
                ['category_code' => 'CAT-GRC-DAIRY'],
                ['category_name' => 'Dairy & Eggs', 'grocery_allowed' => true, 'ecommerce_allowed' => true, 'is_active' => true]
            );
            $catSnacks = ProductCategory::firstOrCreate(
                ['category_code' => 'CAT-GRC-SNACKS'],
                ['category_name' => 'Snacks & Confectionery', 'grocery_allowed' => true, 'ecommerce_allowed' => true, 'is_active' => true]
            );
            $catBeverages = ProductCategory::firstOrCreate(
                ['category_code' => 'CAT-GRC-BEV'],
                ['category_name' => 'Non-Alcoholic Beverages', 'grocery_allowed' => true, 'ecommerce_allowed' => true, 'is_active' => true]
            );
            $catHousehold = ProductCategory::firstOrCreate(
                ['category_code' => 'CAT-GRC-HOUSEHOLD'],
                ['category_name' => 'Household', 'grocery_allowed' => true, 'ecommerce_allowed' => true, 'is_active' => true]
            );

            // 6. Units of Measure
            $uomPcs = Uom::firstOrCreate(
                ['uom_code' => 'PCS'],
                ['uom_name' => 'Pieces', 'uom_type' => 'COUNT', 'is_active' => true]
            );
            $uomKg = Uom::firstOrCreate(
                ['uom_code' => 'KG'],
                ['uom_name' => 'Kilogram', 'uom_type' => 'WEIGHT', 'is_active' => true]
            );
            $uomCtn = Uom::firstOrCreate(
                ['uom_code' => 'CTN'],
                ['uom_name' => 'Carton', 'uom_type' => 'COUNT', 'is_active' => true]
            );

            // 7. VAT Rates: 0% and 5%
            $vatZero = TaxVatRate::where('tax_code', 'VAT-ZERO')->first()
                ?? TaxVatRate::where('rate_percent', 0.00)->first()
                ?? TaxVatRate::firstOrCreate(
                    ['tax_code' => 'VAT-ZERO'],
                    [
                        'tax_name' => 'Zero-Rated VAT',
                        'tax_type' => 'ZERO_RATED',
                        'rate_percent' => 0.000,
                        'is_active' => true,
                    ]
                );

            $vatStandard = TaxVatRate::where('tax_code', 'VAT-STD')->first()
                ?? TaxVatRate::where('rate_percent', 5.00)->first()
                ?? TaxVatRate::firstOrCreate(
                    ['tax_code' => 'VAT-STD'],
                    [
                        'tax_name' => 'Standard VAT 5%',
                        'tax_type' => 'STANDARD',
                        'rate_percent' => 5.000,
                        'is_active' => true,
                    ]
                );

            // 8. 25 Grocery Products Definition
            $ledger = app(StockLedgerService::class);
            $productsDef = [
                // Category: Staples (Zero-Rated 0%)
                [
                    'sku' => 'SKU-GRC-RICE-5KG', 'barcode' => '6291000000001', 'name' => 'Basmati Rice Premium 5kg',
                    'category' => $catStaples, 'uom' => $uomPcs, 'vat' => $vatZero, 'price' => 4.500, 'cost' => 3.200,
                    'expiry_days' => 365, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-FLOUR-2KG', 'barcode' => '6291000000002', 'name' => 'All-Purpose Wheat Flour 2kg',
                    'category' => $catStaples, 'uom' => $uomPcs, 'vat' => $vatZero, 'price' => 0.900, 'cost' => 0.600,
                    'expiry_days' => 180, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-SUGAR-2KG', 'barcode' => '6291000000003', 'name' => 'White Refined Sugar 2kg',
                    'category' => $catStaples, 'uom' => $uomPcs, 'vat' => $vatZero, 'price' => 0.850, 'cost' => 0.550,
                    'expiry_days' => 365, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-OIL-15L', 'barcode' => '6291000000004', 'name' => 'Pure Sunflower Cooking Oil 1.5L',
                    'category' => $catStaples, 'uom' => $uomPcs, 'vat' => $vatZero, 'price' => 1.800, 'cost' => 1.300,
                    'expiry_days' => 300, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-BREAD-WHT', 'barcode' => '6291000000005', 'name' => 'Fresh White Sliced Bread 400g',
                    'category' => $catStaples, 'uom' => $uomPcs, 'vat' => $vatZero, 'price' => 0.450, 'cost' => 0.250,
                    'expiry_days' => 35, 'near_expiry' => true,
                ],
                [
                    'sku' => 'SKU-GRC-LENTILS-1KG', 'barcode' => '6291000000006', 'name' => 'Red Split Lentils 1kg',
                    'category' => $catStaples, 'uom' => $uomKg, 'vat' => $vatZero, 'price' => 0.950, 'cost' => 0.650,
                    'expiry_days' => 240, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-SALT-750G', 'barcode' => '6291000000007', 'name' => 'Iodized Table Salt 750g',
                    'category' => $catStaples, 'uom' => $uomPcs, 'vat' => $vatZero, 'price' => 0.250, 'cost' => 0.120,
                    'expiry_days' => 730, 'near_expiry' => false,
                ],

                // Category: Dairy & Eggs (Milk & Eggs Zero-Rated, others 5%)
                [
                    'sku' => 'SKU-GRC-MILK-1L', 'barcode' => '6291000000008', 'name' => 'Fresh Full Cream Milk 1L',
                    'category' => $catDairy, 'uom' => $uomPcs, 'vat' => $vatZero, 'price' => 0.600, 'cost' => 0.400,
                    'expiry_days' => 45, 'near_expiry' => true,
                ],
                [
                    'sku' => 'SKU-GRC-EGGS-30', 'barcode' => '6291000000009', 'name' => 'Fresh Farm Table Eggs Tray of 30',
                    'category' => $catDairy, 'uom' => $uomPcs, 'vat' => $vatZero, 'price' => 1.950, 'cost' => 1.400,
                    'expiry_days' => 40, 'near_expiry' => true,
                ],
                [
                    'sku' => 'SKU-GRC-YOGURT-1KG', 'barcode' => '6291000000010', 'name' => 'Fresh Natural Set Yogurt 1kg',
                    'category' => $catDairy, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 0.800, 'cost' => 0.500,
                    'expiry_days' => 50, 'near_expiry' => true,
                ],
                [
                    'sku' => 'SKU-GRC-CHEESE-500G', 'barcode' => '6291000000011', 'name' => 'Cheddar Cheese Block 500g',
                    'category' => $catDairy, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 2.100, 'cost' => 1.500,
                    'expiry_days' => 90, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-BUTTER-200G', 'barcode' => '6291000000012', 'name' => 'Pure Creamery Butter 200g',
                    'category' => $catDairy, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 1.100, 'cost' => 0.750,
                    'expiry_days' => 120, 'near_expiry' => false,
                ],

                // Category: Non-Alcoholic Beverages (5% VAT)
                [
                    'sku' => 'SKU-GRC-ORANGE-1L', 'barcode' => '6291000000013', 'name' => 'Pure Orange Juice 1L',
                    'category' => $catBeverages, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 1.250, 'cost' => 0.800,
                    'expiry_days' => 55, 'near_expiry' => true,
                ],
                [
                    'sku' => 'SKU-GRC-WATER-12X', 'barcode' => '6291000000014', 'name' => 'Natural Mineral Water 1.5L x 12 Pack',
                    'category' => $catBeverages, 'uom' => $uomCtn, 'vat' => $vatStandard, 'price' => 1.500, 'cost' => 1.000,
                    'expiry_days' => 365, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-COLA-CAN', 'barcode' => '6291000000015', 'name' => 'Sparkling Cola Can 330ml',
                    'category' => $catBeverages, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 0.300, 'cost' => 0.180,
                    'expiry_days' => 180, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-TEA-100BAG', 'barcode' => '6291000000016', 'name' => 'Pure Ceylon Black Tea 100 Bags',
                    'category' => $catBeverages, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 1.750, 'cost' => 1.100,
                    'expiry_days' => 500, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-COFFEE-200G', 'barcode' => '6291000000017', 'name' => 'Classic Instant Coffee Jar 200g',
                    'category' => $catBeverages, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 2.800, 'cost' => 1.900,
                    'expiry_days' => 400, 'near_expiry' => false,
                ],

                // Category: Snacks & Confectionery (5% VAT)
                [
                    'sku' => 'SKU-GRC-CHIPS-150G', 'barcode' => '6291000000018', 'name' => 'Salted Potato Crisps 150g',
                    'category' => $catSnacks, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 0.750, 'cost' => 0.450,
                    'expiry_days' => 90, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-CHOC-BAR', 'barcode' => '6291000000019', 'name' => 'Milk Chocolate Bar 100g',
                    'category' => $catSnacks, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 0.950, 'cost' => 0.600,
                    'expiry_days' => 200, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-BISCUIT-400G', 'barcode' => '6291000000020', 'name' => 'Digestive Biscuits 400g',
                    'category' => $catSnacks, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 1.200, 'cost' => 0.800,
                    'expiry_days' => 150, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-NUTS-250G', 'barcode' => '6291000000021', 'name' => 'Roasted Mixed Nuts 250g',
                    'category' => $catSnacks, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 2.400, 'cost' => 1.600,
                    'expiry_days' => 180, 'near_expiry' => false,
                ],

                // Category: Household & Personal Care (5% VAT)
                [
                    'sku' => 'SKU-GRC-DISHWASH-1L', 'barcode' => '6291000000022', 'name' => 'Lemon Dishwashing Liquid 1L',
                    'category' => $catHousehold, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 1.150, 'cost' => 0.700,
                    'expiry_days' => 730, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-DETERGENT-3KG', 'barcode' => '6291000000023', 'name' => 'Automatic Washing Powder 3kg',
                    'category' => $catHousehold, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 3.900, 'cost' => 2.600,
                    'expiry_days' => 730, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-TISSUE-5PK', 'barcode' => '6291000000024', 'name' => 'Facial Tissues 200 Sheets x 5 Boxes',
                    'category' => $catHousehold, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 1.600, 'cost' => 1.050,
                    'expiry_days' => 1095, 'near_expiry' => false,
                ],
                [
                    'sku' => 'SKU-GRC-HANDSOAP-500ML', 'barcode' => '6291000000025', 'name' => 'Antibacterial Hand Wash 500ml',
                    'category' => $catHousehold, 'uom' => $uomPcs, 'vat' => $vatStandard, 'price' => 0.850, 'cost' => 0.500,
                    'expiry_days' => 730, 'near_expiry' => false,
                ],
            ];

            $productModels = [];

            foreach ($productsDef as $pDef) {
                $product = Product::firstOrCreate(
                    ['sku_code' => $pDef['sku']],
                    [
                        'barcode' => $pDef['barcode'],
                        'product_name' => $pDef['name'],
                        'category_id' => $pDef['category']->category_id,
                        'base_uom_id' => $pDef['uom']->uom_id,
                        'tax_rate_id' => $pDef['vat']->tax_rate_id,
                        'is_active' => true,
                        'is_stock_item' => true,
                        'is_permit_required' => false,
                    ]
                );

                $productModels[$pDef['sku']] = $product;

                // RETAIL Pricing Tier
                ProductPricingTier::updateOrCreate(
                    [
                        'product_id' => $product->product_id,
                        'price_tier' => 'RETAIL',
                    ],
                    [
                        'min_quantity' => 1,
                        'unit_price' => $pDef['price'],
                        'effective_from' => '2026-01-01',
                    ]
                );

                // Stock Batch & FEFO Stock Intake in WH-GRC-MAIN
                $batchCode = 'BATCH-GRC-' . substr(md5($pDef['sku']), 0, 8);
                $expiryDate = Carbon::now()->addDays($pDef['expiry_days']);

                $batch = StockBatch::updateOrCreate(
                    [
                        'product_id' => $product->product_id,
                        'batch_number' => $batchCode,
                    ],
                    [
                        'duty_status' => 'DUTY_PAID',
                        'expiry_date' => $expiryDate,
                    ]
                );

                $targetStockQty = (float) env('GROCERY_DEMO_STOCK', 10.0);

                // Check if warehouse stock already exists in target warehouse
                $existingStock = WarehouseStock::where('warehouse_id', $targetWarehouse->warehouse_id)
                    ->where('product_id', $product->product_id)
                    ->where('batch_id', $batch->batch_id)
                    ->first();

                if (! $existingStock) {
                    $ledger->recordIntake(
                        $targetWarehouse->warehouse_id,
                        $product->product_id,
                        $batch->batch_id,
                        $targetStockQty,
                        [
                            'movement_type' => 'INTAKE_GRN',
                            'reference_type' => 'goods_receipt',
                            'reference_no' => 'GRN-DEMO-GRC-001',
                            'branch_id' => $targetWarehouse->branch_id ?? $groceryBranch->branch_id,
                            'user_id' => $superAdmin->user_id,
                            'notes' => 'Seeded inventory for grocery demonstration',
                        ]
                    );
                } elseif (abs((float) $existingStock->quantity_on_hand - $targetStockQty) > 0.0001) {
                    $ledger->adjustStock(
                        $targetWarehouse->warehouse_id,
                        $product->product_id,
                        $batch->batch_id,
                        $targetStockQty,
                        [
                            'reference_type' => 'stock_adjustment',
                            'branch_id' => $targetWarehouse->branch_id ?? $groceryBranch->branch_id,
                            'user_id' => $superAdmin->user_id,
                            'notes' => 'Adjusted demo stock to exactly ' . $targetStockQty,
                        ]
                    );
                }
            }

            // 9. Buy 3 Get 1 Free Promotion on Sparkling Cola Can (SKU-GRC-COLA-CAN)
            $colaProd = $productModels['SKU-GRC-COLA-CAN'];
            $promo = Promotion::updateOrCreate(
                ['promo_code' => 'PROMO-BUY3GET1'],
                [
                    'promo_name' => 'Buy 3 Get 1 Free Sparkling Cola',
                    'promo_type' => 'BUY_X_GET_Y',
                    'starts_on' => Carbon::now()->subDays(5)->toDateString(),
                    'ends_on' => Carbon::now()->addDays(60)->toDateString(),
                    'is_active' => true,
                    'priority' => 10,
                ]
            );

            // Sync promotion items
            PromotionItem::updateOrCreate(
                [
                    'promotion_id' => $promo->promotion_id,
                    'role' => 'BUY',
                    'product_id' => $colaProd->product_id,
                ],
                ['quantity' => 3.00]
            );

            PromotionItem::updateOrCreate(
                [
                    'promotion_id' => $promo->promotion_id,
                    'role' => 'GET',
                    'product_id' => $colaProd->product_id,
                ],
                ['quantity' => 1.00]
            );

            $promo->branches()->syncWithoutDetaching([$groceryBranch->branch_id]);

            // 10. Grocery Sales: 3 Completed + 1 Voided Sale
            $existingGrocerySales = RetailSale::where('counter_id', $groceryCounter->counter_id)
                ->where('sale_channel', 'GROCERY')
                ->count();

            if ($existingGrocerySales < 4) {
                $checkoutService = app(PosCheckoutService::class);

                // Sale 1: Zero-rated Staples Basket
                $checkoutService->checkout(
                    $cashierUser,
                    $groceryCounter,
                    [
                        ['product_id' => $productModels['SKU-GRC-RICE-5KG']->product_id, 'quantity' => 1, 'unit_price' => 4.500],
                        ['product_id' => $productModels['SKU-GRC-FLOUR-2KG']->product_id, 'quantity' => 2, 'unit_price' => 0.900],
                        ['product_id' => $productModels['SKU-GRC-BREAD-WHT']->product_id, 'quantity' => 2, 'unit_price' => 0.450],
                    ],
                    ['method' => 'CASH', 'cash_amount' => 10.000],
                    null,
                    null,
                    $targetWarehouse->warehouse_id
                );

                // Sale 2: Buy 3 Get 1 Free Promo Basket (Customer buys 4 colas, 1 chips)
                $checkoutService->checkout(
                    $cashierUser,
                    $groceryCounter,
                    [
                        ['product_id' => $colaProd->product_id, 'quantity' => 4, 'unit_price' => 0.300],
                        ['product_id' => $productModels['SKU-GRC-CHIPS-150G']->product_id, 'quantity' => 1, 'unit_price' => 0.750],
                    ],
                    ['method' => 'CASH', 'cash_amount' => 5.000],
                    null,
                    null,
                    $targetWarehouse->warehouse_id
                );

                // Sale 3: B2B Sale with buyer_name and buyer_vat_no
                $checkoutService->checkout(
                    $cashierUser,
                    $groceryCounter,
                    [
                        ['product_id' => $productModels['SKU-GRC-OIL-15L']->product_id, 'quantity' => 3, 'unit_price' => 1.800],
                        ['product_id' => $productModels['SKU-GRC-SUGAR-2KG']->product_id, 'quantity' => 2, 'unit_price' => 0.850],
                    ],
                    ['method' => 'CASH', 'cash_amount' => 10.000],
                    null,
                    null,
                    $targetWarehouse->warehouse_id,
                    null,
                    'Muscat Food & Catering Services LLC',
                    'OM119988776'
                );

                // Sale 4: Voided Grocery Sale (milk + yogurt, immediately voided)
                $voidSale = $checkoutService->checkout(
                    $cashierUser,
                    $groceryCounter,
                    [
                        ['product_id' => $productModels['SKU-GRC-MILK-1L']->product_id, 'quantity' => 1, 'unit_price' => 0.600],
                        ['product_id' => $productModels['SKU-GRC-YOGURT-1KG']->product_id, 'quantity' => 1, 'unit_price' => 0.800],
                    ],
                    ['method' => 'CASH', 'cash_amount' => 5.000],
                    null,
                    null,
                    $targetWarehouse->warehouse_id
                );
                $checkoutService->void($voidSale, 'Customer cancelled transaction at counter', $superAdmin);
            }

            // Print short summary
            if (isset($this->command)) {
                $catCount = ProductCategory::where('grocery_allowed', true)->count();
                $productCount = count($productsDef);
                $zeroVatCount = collect($productsDef)->filter(fn ($p) => (float) $p['vat']->rate_percent == 0.0)->count();
                $stdVatCount = collect($productsDef)->filter(fn ($p) => (float) $p['vat']->rate_percent > 0.0)->count();
                $completedSalesCount = RetailSale::where('sale_channel', 'GROCERY')->where('status', 'COMPLETED')->count();
                $voidedSalesCount = RetailSale::where('sale_channel', 'GROCERY')->where('status', 'VOIDED')->count();

                $this->command->info('================================================================');
                $this->command->info('RMSC ERP – Offline Grocery Demo Data Seeded');
                $this->command->info('================================================================');
                $this->command->info('Branch:            BR-GRC (Muscat Grocery Mart, type: GROCERY)');
                $this->command->info("Warehouse:         {$targetWarehouse->warehouse_code} (sales_channel: {$targetWarehouse->sales_channel})");
                $this->command->info('Counter:           CNT-GRC-01 (sales_channel: GROCERY)');
                $this->command->info('Cashier User:      cashier_grc (password: password)');
                $this->command->info('Cashier Shift:     OPEN on CNT-GRC-01 (Opening Float: 50.000 OMR)');
                $this->command->info("Categories:        {$catCount} Grocery-enabled Categories");
                $this->command->info("Products:          {$productCount} Grocery items ({$zeroVatCount} Zero-Rated, {$stdVatCount} Standard 5% VAT)");
                $this->command->info('Batches & Stock:   FEFO inventory seeded with near-expiry items (30-60d)');
                $this->command->info('Promotion:         PROMO-BUY3GET1 (Buy 3 Get 1 Free on Sparkling Cola)');
                $this->command->info("Retail Sales:      {$completedSalesCount} Completed checkouts, {$voidedSalesCount} Voided sale");
                $this->command->info('================================================================');
            }
        });
    }
}
