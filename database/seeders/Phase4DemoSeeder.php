<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\HarborRequisition;
use App\Models\HarborRequisitionItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Promotion;
use App\Models\PromotionItem;
use App\Models\StockBatch;
use App\Models\Uom;
use App\Models\User;
use App\Models\Vessel;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Phase4DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Product::count() > 300 && env('DEMO_SEED_FORCE') != 1) {
            if (isset($this->command)) {
                $this->command->warn('Refusing to run demo seeder: products table already has ' . Product::count() . ' rows. Set DEMO_SEED_FORCE=1 to override.');
            }
            return;
        }

        DB::transaction(function () {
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
                    'password_hash' => bcrypt('password'),
                    'is_active' => true,
                ]);
            }

            // 1. Ensure Harbor Branch and Bonded Warehouse exist
            $harborBranch = Branch::where('branch_code', 'BR-SLH')->first();
            if (! $harborBranch) {
                $harborBranch = Branch::where('branch_type', 'HARBOR')->first()
                    ?? Branch::updateOrCreate(
                        ['branch_code' => 'BR-SLH'],
                        [
                            'company_id' => $companyId,
                            'branch_name' => 'Salalah Port Terminal',
                            'branch_type' => 'HARBOR',
                            'city' => 'Salalah',
                            'is_active' => true,
                        ]
                    );
            }

            $bondedWarehouse = Warehouse::where('warehouse_code', 'WH-SLH-BOND')->first();
            if (! $bondedWarehouse) {
                $bondedWarehouse = Warehouse::where('branch_id', $harborBranch->branch_id)
                    ->where('warehouse_type', 'DUTY_FREE_BONDED')
                    ->first()
                    ?? Warehouse::updateOrCreate(
                        ['warehouse_code' => 'WH-SLH-BOND'],
                        [
                            'company_id' => $companyId,
                            'branch_id' => $harborBranch->branch_id,
                            'warehouse_name' => 'Salalah Port Bonded Store',
                            'warehouse_type' => 'DUTY_FREE_BONDED',
                            'is_active' => true,
                        ]
                    );
            }

            // Ensure a domestic/duty-paid warehouse exists for duty-paid stock
            $domesticWarehouse = Warehouse::where('warehouse_code', 'WH-MCT-MAIN')->first();
            if (! $domesticWarehouse) {
                $domesticWarehouse = Warehouse::where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                    ->where('is_active', true)
                    ->first();
            }

            if (! $domesticWarehouse) {
                $mainBranch = Branch::where('branch_type', '!=', 'HARBOR')->first() ?? $harborBranch;
                $domesticWarehouse = Warehouse::updateOrCreate(
                    ['warehouse_code' => 'WH-MCT-MAIN'],
                    [
                        'company_id' => $companyId,
                        'branch_id' => $mainBranch->branch_id,
                        'warehouse_name' => 'Central Distribution Warehouse',
                        'warehouse_type' => 'MAIN',
                        'is_active' => true,
                    ]
                );
            }

            // 2. Categories & Products
            $spiritsCategory = ProductCategory::where('category_name', 'Spirits')->first()
                ?? ProductCategory::where('category_name', 'LIKE', '%Spirit%')->first()
                ?? ProductCategory::firstOrCreate(
                    ['category_code' => 'SPIRITS'],
                    ['category_name' => 'Spirits', 'is_active' => true]
                );

            $beerCategory = ProductCategory::where('category_name', 'Beer')->first()
                ?? ProductCategory::where('category_name', 'LIKE', '%Beer%')->first()
                ?? ProductCategory::firstOrCreate(
                    ['category_code' => 'BEER'],
                    ['category_name' => 'Beer', 'is_active' => true]
                );

            // UOM
            $defaultUom = Uom::where('uom_code', 'PCS')->first()
                ?? Uom::first()
                ?? Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);

            // Product 1: Spirits product
            $spiritsProduct = Product::where('sku_code', 'SKU-JW-BLK-750')->first();
            if ($spiritsProduct) {
                $spiritsProduct->category_id = $spiritsCategory->category_id;
                $spiritsProduct->save();
            } else {
                $spiritsProduct = Product::firstOrCreate(
                    ['sku_code' => 'SKU-JW-BLK-750'],
                    [
                        'barcode' => '5000267014005',
                        'product_name' => 'Johnnie Walker Black Label 12YO 750ml',
                        'category_id' => $spiritsCategory->category_id,
                        'base_uom_id' => $defaultUom->uom_id,
                        'is_active' => true,
                    ]
                );
            }
            ProductPricingTier::updateOrCreate(
                ['product_id' => $spiritsProduct->product_id, 'price_tier' => 'RETAIL'],
                ['min_quantity' => 1, 'unit_price' => 25.000, 'effective_from' => '2026-01-01']
            );

            // Product 2: Beer product
            $beerProduct = Product::where('sku_code', 'SKU-HEIN-CAN-330')->first()
                ?? Product::where('category_id', $beerCategory->category_id)->first();
            if (! $beerProduct) {
                $beerProduct = Product::firstOrCreate(
                    ['sku_code' => 'SKU-HEIN-CAN-330'],
                    [
                        'barcode' => '8712000023456',
                        'product_name' => 'Heineken Lager Can 330ml 24-Pack',
                        'category_id' => $beerCategory->category_id,
                        'base_uom_id' => $defaultUom->uom_id,
                        'is_active' => true,
                    ]
                );
            }
            ProductPricingTier::updateOrCreate(
                ['product_id' => $beerProduct->product_id, 'price_tier' => 'RETAIL'],
                ['min_quantity' => 1, 'unit_price' => 2.000, 'effective_from' => '2026-01-01']
            );

            // Product 3: Bundle third product (e.g. Tonic / Wine / Snack)
            $bundleProduct3 = Product::where('sku_code', 'SKU-TONIC-CAN-250')->first()
                ?? Product::whereNotIn('product_id', [$spiritsProduct->product_id, $beerProduct->product_id])->first();
            if (! $bundleProduct3) {
                $bundleProduct3 = Product::firstOrCreate(
                    ['sku_code' => 'SKU-TONIC-CAN-250'],
                    [
                        'barcode' => '5449000000999',
                        'product_name' => 'Schweppes Indian Tonic Water 250ml Can',
                        'category_id' => $beerCategory->category_id,
                        'base_uom_id' => $defaultUom->uom_id,
                        'is_active' => true,
                    ]
                );
            }
            ProductPricingTier::updateOrCreate(
                ['product_id' => $bundleProduct3->product_id, 'price_tier' => 'RETAIL'],
                ['min_quantity' => 1, 'unit_price' => 1.000, 'effective_from' => '2026-01-01']
            );

            // Provision Product for Ship Supply
            $shipSupplyProduct = Product::where('sku_code', 'SHIP-PROV-WATER-500')->first();
            if (! $shipSupplyProduct) {
                $shipSupplyProduct = Product::firstOrCreate(
                    ['sku_code' => 'SHIP-PROV-WATER-500'],
                    [
                        'barcode' => '6281001001010',
                        'product_name' => 'Mineral Drinking Water 500ml Case (24)',
                        'category_id' => $beerCategory->category_id,
                        'base_uom_id' => $defaultUom->uom_id,
                        'is_duty_free_eligible' => true,
                        'is_active' => true,
                    ]
                );
            }
            ProductPricingTier::updateOrCreate(
                ['product_id' => $shipSupplyProduct->product_id, 'price_tier' => 'WHOLESALE'],
                ['min_quantity' => 1, 'unit_price' => 3.500, 'effective_from' => '2026-01-01']
            );

            // 3. Three Promotions
            // Promo 1: 10% off a spirits category
            $promo1 = Promotion::updateOrCreate(
                ['promo_code' => 'PROMO-SPIRITS-10'],
                [
                    'promo_name' => '10% Off Spirits Category',
                    'promo_type' => 'PERCENT_OFF',
                    'discount_value' => 10.000,
                    'bundle_price' => null,
                    'min_quantity' => 1,
                    'repeatable' => true,
                    'starts_on' => now()->subDays(5)->toDateString(),
                    'ends_on' => now()->addDays(60)->toDateString(),
                    'priority' => 100,
                    'is_stackable' => true,
                    'is_active' => true,
                    'description' => '10% promotional discount on all spirits selections',
                ]
            );
            PromotionItem::updateOrCreate(
                ['promotion_id' => $promo1->promotion_id, 'role' => 'TARGET'],
                [
                    'category_id' => $spiritsCategory->category_id,
                    'product_id' => null,
                    'brand_id' => null,
                    'quantity' => 1,
                ]
            );

            // Promo 2: Buy 6 get 1 free on a beer product
            $promo2 = Promotion::updateOrCreate(
                ['promo_code' => 'PROMO-BEER-B6G1'],
                [
                    'promo_name' => 'Buy 6 Beer Get 1 Free',
                    'promo_type' => 'BUY_X_GET_Y',
                    'discount_value' => null,
                    'bundle_price' => null,
                    'min_quantity' => 6,
                    'repeatable' => true,
                    'starts_on' => now()->subDays(5)->toDateString(),
                    'ends_on' => now()->addDays(60)->toDateString(),
                    'priority' => 90,
                    'is_stackable' => true,
                    'is_active' => true,
                    'description' => 'Buy 6 cans of Heineken, get 1 can free',
                ]
            );
            PromotionItem::updateOrCreate(
                ['promotion_id' => $promo2->promotion_id, 'role' => 'BUY'],
                [
                    'product_id' => $beerProduct->product_id,
                    'category_id' => null,
                    'brand_id' => null,
                    'quantity' => 6,
                ]
            );
            PromotionItem::updateOrCreate(
                ['promotion_id' => $promo2->promotion_id, 'role' => 'GET'],
                [
                    'product_id' => $beerProduct->product_id,
                    'category_id' => null,
                    'brand_id' => null,
                    'quantity' => 1,
                ]
            );

            // Promo 3: Bundle of 3 products
            $promo3 = Promotion::updateOrCreate(
                ['promo_code' => 'PROMO-BUNDLE-3'],
                [
                    'promo_name' => 'Weekend Party Trio Bundle',
                    'promo_type' => 'BUNDLE_PRICE',
                    'discount_value' => null,
                    'bundle_price' => 25.000,
                    'min_quantity' => 1,
                    'repeatable' => true,
                    'starts_on' => now()->subDays(5)->toDateString(),
                    'ends_on' => now()->addDays(60)->toDateString(),
                    'priority' => 80,
                    'is_stackable' => false,
                    'is_active' => true,
                    'description' => 'Spirits + Beer + Tonic 3-item party bundle for 25 OMR',
                ]
            );
            $bundleProducts = [$spiritsProduct, $beerProduct, $bundleProduct3];
            foreach ($bundleProducts as $bp) {
                PromotionItem::updateOrCreate(
                    [
                        'promotion_id' => $promo3->promotion_id,
                        'role' => 'BUNDLE_ITEM',
                        'product_id' => $bp->product_id,
                    ],
                    [
                        'category_id' => null,
                        'brand_id' => null,
                        'quantity' => 1,
                    ]
                );
            }

            // 4. Six Stock Batches expiring in -5, 10, 25, 60, 85, 200 days with stock in duty-paid warehouse
            $batchDays = [
                ['days' => -5, 'code' => 'BATCH-EXP-M05', 'cost' => 5.000, 'qty' => 30.0],
                ['days' => 10, 'code' => 'BATCH-EXP-P10', 'cost' => 6.000, 'qty' => 40.0],
                ['days' => 25, 'code' => 'BATCH-EXP-P25', 'cost' => 7.000, 'qty' => 50.0],
                ['days' => 60, 'code' => 'BATCH-EXP-P60', 'cost' => 8.000, 'qty' => 60.0],
                ['days' => 85, 'code' => 'BATCH-EXP-P85', 'cost' => 9.000, 'qty' => 70.0],
                ['days' => 200, 'code' => 'BATCH-EXP-P200', 'cost' => 10.000, 'qty' => 80.0],
            ];

            foreach ($batchDays as $bInfo) {
                $expDate = Carbon::now()->addDays($bInfo['days'])->toDateString();
                $batch = StockBatch::updateOrCreate(
                    ['batch_number' => $bInfo['code']],
                    [
                        'product_id' => $beerProduct->product_id,
                        'manufacture_date' => Carbon::now()->subMonths(6)->toDateString(),
                        'expiry_date' => $expDate,
                        'cost_per_unit' => $bInfo['cost'],
                        'duty_status' => 'DUTY_PAID',
                    ]
                );

                WarehouseStock::updateOrCreate(
                    [
                        'warehouse_id' => $domesticWarehouse->warehouse_id,
                        'batch_id' => $batch->batch_id,
                    ],
                    [
                        'product_id' => $beerProduct->product_id,
                        'quantity_on_hand' => $bInfo['qty'],
                        'quantity_reserved' => 0.0,
                        'quantity_available' => $bInfo['qty'],
                    ]
                );
            }

            // Stock for spirits and bundle items in domestic warehouse
            $spiritsBatch = StockBatch::updateOrCreate(
                ['batch_number' => 'BATCH-SPIRITS-UNEXP'],
                [
                    'product_id' => $spiritsProduct->product_id,
                    'manufacture_date' => Carbon::now()->subMonths(3)->toDateString(),
                    'expiry_date' => Carbon::now()->addYear()->toDateString(),
                    'cost_per_unit' => 12.000,
                    'duty_status' => 'DUTY_PAID',
                ]
            );
            WarehouseStock::updateOrCreate(
                ['warehouse_id' => $domesticWarehouse->warehouse_id, 'batch_id' => $spiritsBatch->batch_id],
                [
                    'product_id' => $spiritsProduct->product_id,
                    'quantity_on_hand' => 100.0,
                    'quantity_reserved' => 0.0,
                    'quantity_available' => 100.0,
                ]
            );

            // 5. Bonded Stock in Harbor Branch's Bonded Warehouse
            $bondedBatch = StockBatch::updateOrCreate(
                ['batch_number' => 'BATCH-BOND-DEMO-01'],
                [
                    'product_id' => $shipSupplyProduct->product_id,
                    'manufacture_date' => Carbon::now()->subMonths(2)->toDateString(),
                    'expiry_date' => Carbon::now()->addMonths(18)->toDateString(),
                    'cost_per_unit' => 1.500,
                    'duty_status' => 'DUTY_FREE_BONDED',
                ]
            );
            WarehouseStock::updateOrCreate(
                [
                    'warehouse_id' => $bondedWarehouse->warehouse_id,
                    'batch_id' => $bondedBatch->batch_id,
                ],
                [
                    'product_id' => $shipSupplyProduct->product_id,
                    'quantity_on_hand' => 500.0,
                    'quantity_reserved' => 0.0,
                    'quantity_available' => 500.0,
                ]
            );

            // 6. Two Shipping Agent Customers
            $agentCustomer1 = Customer::updateOrCreate(
                ['customer_code' => 'CUST-AG-DEMO1'],
                [
                    'customer_name' => 'Gulf Maritime Shipping Agency LLC',
                    'customer_type' => 'CORPORATE',
                    'customer_segment' => 'HARBOR',
                    'credit_limit' => 15000.000,
                    'payment_terms_days' => 30,
                    'credit_status' => 'ACTIVE',
                    'vat_number' => 'OM9900112201',
                    'phone' => '+968 23200101',
                    'email' => 'ops@gulfmaritime.om',
                    'is_active' => true,
                ]
            );

            $agentCustomer2 = Customer::updateOrCreate(
                ['customer_code' => 'CUST-AG-DEMO2'],
                [
                    'customer_name' => 'Red Sea Marine Logistics SAOC',
                    'customer_type' => 'CORPORATE',
                    'customer_segment' => 'HARBOR',
                    'credit_limit' => 20000.000,
                    'payment_terms_days' => 45,
                    'credit_status' => 'ACTIVE',
                    'vat_number' => 'OM9900112202',
                    'phone' => '+968 23200102',
                    'email' => 'logistics@redseamarine.om',
                    'is_active' => true,
                ]
            );

            // 7. Two Vessels
            $vessel1 = Vessel::updateOrCreate(
                ['imo_number' => 'IMO9910001'],
                [
                    'vessel_name' => 'MV Raysut Glory',
                    'call_sign' => 'A4GL1',
                    'flag_country' => 'Oman',
                    'vessel_type' => 'CARGO',
                    'agent_customer_id' => $agentCustomer1->customer_id,
                    'is_active' => true,
                ]
            );

            $vessel2 = Vessel::updateOrCreate(
                ['imo_number' => 'IMO9920002'],
                [
                    'vessel_name' => 'MT Salalah Pioneer',
                    'call_sign' => 'A4SP2',
                    'flag_country' => 'Panama',
                    'vessel_type' => 'TANKER',
                    'agent_customer_id' => $agentCustomer2->customer_id,
                    'is_active' => true,
                ]
            );

            // 8. Two Harbor Requisitions (one APPROVED ready to issue, one DRAFT)
            $req1 = HarborRequisition::updateOrCreate(
                ['requisition_no' => 'HRQ-SLH-DEMO-001'],
                [
                    'vessel_id' => $vessel1->vessel_id,
                    'agent_customer_id' => $agentCustomer1->customer_id,
                    'branch_id' => $harborBranch->branch_id,
                    'port_name' => 'Port of Salalah',
                    'berth' => 'Berth 04',
                    'eta_date' => Carbon::now()->addDays(2)->toDateString(),
                    'etd_date' => Carbon::now()->addDays(5)->toDateString(),
                    'delivery_location' => 'Salalah Port Quay 4',
                    'status' => 'APPROVED',
                    'requested_by' => $superAdmin->user_id,
                    'approved_by' => $superAdmin->user_id,
                    'approved_at' => Carbon::now(),
                    'subtotal' => 70.000,
                    'vat_total' => 0.000,
                    'grand_total' => 70.000,
                    'sales_order_id' => null,
                ]
            );
            HarborRequisitionItem::updateOrCreate(
                ['requisition_id' => $req1->requisition_id, 'product_id' => $shipSupplyProduct->product_id],
                [
                    'quantity' => 20.00,
                    'unit_price' => 3.500,
                    'vat_rate' => 0.00,
                    'line_total' => 70.000,
                ]
            );

            $req2 = HarborRequisition::updateOrCreate(
                ['requisition_no' => 'HRQ-SLH-DEMO-002'],
                [
                    'vessel_id' => $vessel2->vessel_id,
                    'agent_customer_id' => $agentCustomer2->customer_id,
                    'branch_id' => $harborBranch->branch_id,
                    'port_name' => 'Port of Salalah',
                    'berth' => 'Oil Pier 2',
                    'eta_date' => Carbon::now()->addDays(4)->toDateString(),
                    'etd_date' => Carbon::now()->addDays(7)->toDateString(),
                    'delivery_location' => 'Salalah Port Oil Pier 2',
                    'status' => 'DRAFT',
                    'requested_by' => $superAdmin->user_id,
                    'approved_by' => null,
                    'approved_at' => null,
                    'subtotal' => 52.500,
                    'vat_total' => 0.000,
                    'grand_total' => 52.500,
                    'sales_order_id' => null,
                ]
            );
            HarborRequisitionItem::updateOrCreate(
                ['requisition_id' => $req2->requisition_id, 'product_id' => $shipSupplyProduct->product_id],
                [
                    'quantity' => 15.00,
                    'unit_price' => 3.500,
                    'vat_rate' => 0.00,
                    'line_total' => 52.500,
                ]
            );

            if ($this->command) {
                $this->command->info('Phase 4 Demo Seeder completed successfully.');
                $this->command->info('Branch: BR-SLH');
                $this->command->info("Warehouses: WH-SLH-BOND, {$domesticWarehouse->warehouse_code}");
                $this->command->info('Customers: CUST-AG-DEMO1, CUST-AG-DEMO2');
                $this->command->info('Vessels: IMO9910001 (MV Raysut Glory), IMO9920002 (MT Salalah Pioneer)');
                $this->command->info('Requisitions: HRQ-SLH-DEMO-001 (APPROVED), HRQ-SLH-DEMO-002 (DRAFT)');
                $this->command->info('Promotions: PROMO-SPIRITS-10, PROMO-BEER-B6G1, PROMO-BUNDLE-3');
                $this->command->info('Batches: BATCH-EXP-M05, BATCH-EXP-P10, BATCH-EXP-P25, BATCH-EXP-P60, BATCH-EXP-P85, BATCH-EXP-P200');
            }
        });
    }
}
