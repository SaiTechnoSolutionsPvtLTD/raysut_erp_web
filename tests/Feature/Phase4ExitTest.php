<?php

namespace Tests\Feature;

use App\Livewire\Promotions\PromotionManagement;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\HarborRequisition;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Promotion;
use App\Models\PromotionItem;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StockBatch;
use App\Models\StockLedger;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Vessel;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DeliveryNoteService;
use App\Services\ExpiryService;
use App\Services\HarborRequisitionService;
use App\Services\InvoiceService;
use App\Services\PosCheckoutService;
use App\Services\QuotationService;
use App\Services\SalesOrderService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Carbon\Carbon;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class Phase4ExitTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $cashier;
    protected User $supervisor;
    protected Branch $retailBranch;
    protected Branch $harborBranch;
    protected Counter $counter;
    protected Warehouse $retailWarehouse;
    protected Warehouse $bondedWarehouse;
    protected Customer $agentCustomer;
    protected Customer $wholesaleCustomer;
    protected Product $spiritsProduct;
    protected Product $beerProduct;
    protected Product $shipSupplyProduct;
    protected Promotion $percentPromo;
    protected Promotion $buyXGetYPromo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Artisan::call('db:seed', ['--class' => 'Phase4DemoSeeder']);

        // Users
        $this->superAdmin = User::where('username', 'admin')->firstOrFail();
        $superRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->superAdmin->hasRole('Super Admin')) {
            $this->superAdmin->roles()->attach($superRole->role_id);
        }

        $this->supervisor = User::firstOrCreate(['username' => 'supervisor_mct'], [
            'full_name' => 'Muscat Branch Supervisor',
            'email' => 'supervisor.mct@rmsc.om',
            'password_hash' => bcrypt('password'),
            'is_active' => true,
        ]);
        $supervisorRole = Role::firstOrCreate(['role_name' => 'Supervisor']);
        if (! $this->supervisor->hasRole('Supervisor')) {
            $this->supervisor->roles()->attach($supervisorRole->role_id);
        }
        $this->supervisor->load('roles.permissions');

        $this->cashier = User::firstOrCreate(['username' => 'cashier01'], [
            'full_name' => 'Cashier One',
            'email' => 'cashier01@rmsc.om',
            'password_hash' => bcrypt('password'),
            'is_active' => true,
        ]);
        $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
        if (! $this->cashier->hasRole('Cashier')) {
            $this->cashier->roles()->attach($cashierRole->role_id);
        }
        $this->cashier->load('roles.permissions');

        // Branches & Counters
        $this->retailBranch = Branch::where('branch_code', 'BR-MCT')->first()
            ?? Branch::where('branch_type', '!=', 'HARBOR')->firstOrFail();

        $this->harborBranch = Branch::where('branch_type', 'HARBOR')->firstOrFail();

        $this->counter = Counter::where('branch_id', $this->retailBranch->branch_id)->first()
            ?? Counter::firstOrCreate([
                'counter_code' => 'CNT-MCT-01',
            ], [
                'branch_id' => $this->retailBranch->branch_id,
                'counter_name' => 'Main POS Counter 01',
                'terminal_id' => 'POS-T101',
                'sales_channel' => 'RETAIL',
                'is_active' => true,
            ]);

        // Warehouses
        $this->retailWarehouse = Warehouse::where('branch_id', $this->retailBranch->branch_id)
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->first() ?? Warehouse::where('warehouse_type', '!=', 'DUTY_FREE_BONDED')->firstOrFail();

        $this->bondedWarehouse = Warehouse::where('branch_id', $this->harborBranch->branch_id)
            ->where('warehouse_type', 'DUTY_FREE_BONDED')
            ->firstOrFail();

        // Products from Seeder
        $this->spiritsProduct = Product::where('sku_code', 'SKU-JW-BLK-750')->firstOrFail();
        $this->beerProduct = Product::where('sku_code', 'SKU-HEIN-CAN-330')->firstOrFail();
        $this->shipSupplyProduct = Product::where('sku_code', 'SHIP-PROV-WATER-500')->firstOrFail();

        // Ensure Tax Rate 5% on retail products
        $vat5 = TaxVatRate::firstOrCreate(['rate_percent' => 5.000], [
            'tax_name' => 'Standard VAT 5%',
            'tax_type' => 'VAT',
            'effective_from' => '2021-04-16',
            'is_active' => true,
        ]);
        $spiritsCat = ProductCategory::where('category_name', 'Spirits')->first();
        if ($spiritsCat) {
            $this->spiritsProduct->category_id = $spiritsCat->category_id;
        }
        $this->spiritsProduct->tax_rate_id = $vat5->tax_rate_id;
        $this->spiritsProduct->is_permit_required = false;
        $this->spiritsProduct->save();

        $this->beerProduct->tax_rate_id = $vat5->tax_rate_id;
        $this->beerProduct->is_permit_required = false;
        $this->beerProduct->save();

        // Seed unexpired stock in retail warehouse
        $stockService = app(StockLedgerService::class);
        $beerUnexpBatch = StockBatch::firstOrCreate(['batch_number' => 'BATCH-BEER-UNEXP-RETAIL'], [
            'product_id' => $this->beerProduct->product_id,
            'manufacture_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addYear()->toDateString(),
            'duty_status' => 'DUTY_PAID',
            'cost_per_unit' => 1.500,
        ]);
        $stockService->recordIntake($this->retailWarehouse->warehouse_id, $this->beerProduct->product_id, $beerUnexpBatch->batch_id, 100);

        $spiritsUnexpBatch = StockBatch::firstOrCreate(['batch_number' => 'BATCH-SPIRITS-UNEXP-RETAIL'], [
            'product_id' => $this->spiritsProduct->product_id,
            'manufacture_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addYear()->toDateString(),
            'duty_status' => 'DUTY_PAID',
            'cost_per_unit' => 12.000,
        ]);
        $stockService->recordIntake($this->retailWarehouse->warehouse_id, $this->spiritsProduct->product_id, $spiritsUnexpBatch->batch_id, 100);

        // Promotions from Seeder
        $this->percentPromo = Promotion::where('promo_code', 'PROMO-SPIRITS-10')->firstOrFail();
        $this->buyXGetYPromo = Promotion::where('promo_code', 'PROMO-BEER-B6G1')->firstOrFail();

        // Customers
        $this->agentCustomer = Customer::where('customer_code', 'CUST-AG-DEMO1')->firstOrFail();
        $this->wholesaleCustomer = Customer::firstOrCreate(['customer_code' => 'CUST-WS-EXIT4'], [
            'customer_name' => 'Grand Hyatt Muscat LLC',
            'customer_segment' => 'WHOLESALE',
            'customer_type' => 'CORPORATE',
            'credit_limit' => 20000.000,
            'payment_terms_days' => 30,
            'credit_status' => 'ACTIVE',
            'is_active' => true,
        ]);
    }

    #[Test]
    public function pos_sale_with_percent_and_buy_x_get_y_promotions_full_lifecycle(): void
    {
        $shiftService = app(ShiftService::class);
        $posService = app(PosCheckoutService::class);

        // 1. Open Shift
        $shift = $shiftService->open($this->cashier, $this->counter->counter_id, 50.000, 'Phase 4 Exit POS Test Shift');
        $this->assertNotNull($shift);
        $this->assertEquals('OPEN', $shift->status);

        // Record stock before sale
        $beerStockBefore = (float) WarehouseStock::where('warehouse_id', $this->retailWarehouse->warehouse_id)
            ->where('product_id', $this->beerProduct->product_id)
            ->sum('quantity_on_hand');
        $spiritsStockBefore = (float) WarehouseStock::where('warehouse_id', $this->retailWarehouse->warehouse_id)
            ->where('product_id', $this->spiritsProduct->product_id)
            ->sum('quantity_on_hand');

        // Cart:
        // - 1 unit Spirits @ 20.000 OMR (10% promo -> discount 2.000, taxable 18.000, 5% VAT = 0.900)
        // - 6 units Beer @ 2.000 OMR (subtotal 12.000, no percent discount, 5% VAT = 0.600, BUY 6 triggers 1 GET free beer!)
        $cart = [
            [
                'product_id' => $this->spiritsProduct->product_id,
                'quantity' => 1.0,
                'unit_price' => 20.000,
            ],
            [
                'product_id' => $this->beerProduct->product_id,
                'quantity' => 6.0,
                'unit_price' => 2.000,
            ],
        ];

        // Expected totals:
        // Subtotal = 20.000 + 12.000 = 32.000 OMR
        // Discount total = 2.000 OMR
        // Net taxable = 18.000 + 12.000 = 30.000 OMR
        // Total VAT (5%) = 0.900 + 0.600 = 1.500 OMR
        // Grand Total = 31.500 OMR
        $permitPayload = [
            'civil_id' => '10293847',
            'holder_name' => 'Tariq Al-Balushi',
            'permit_no' => 'PERM-2026-0991',
            'annual_limit' => 500.000,
            'used_amount' => 100.000,
            'remaining_amount' => 150.000,
            'valid_from' => now()->startOfYear()->toDateString(),
            'valid_to' => now()->endOfYear()->toDateString(),
            'verified_at' => now()->toDateTimeString(),
            'entry_method' => 'MANUAL',
            'attestation' => true,
        ];

        $sale = $posService->checkout(
            $this->cashier,
            $this->counter,
            $cart,
            ['method' => 'CASH', 'cash_amount' => 50.000],
            $permitPayload,
            null,
            $this->retailWarehouse->warehouse_id
        );

        $this->assertNotNull($sale);
        $this->assertEquals(32.000, (float) $sale->subtotal);
        $this->assertEquals(2.000, (float) $sale->discount_total);
        $this->assertEquals(1.500, (float) $sale->vat_total);
        $this->assertEquals(31.500, (float) $sale->grand_total);

        // Free items check: 1 free beer line added
        $freeItems = $sale->items->where('is_free', true);
        $this->assertCount(1, $freeItems);
        $freeBeer = $freeItems->first();
        $this->assertEquals($this->beerProduct->product_id, $freeBeer->product_id);
        $this->assertEquals(1.0, (float) $freeBeer->quantity);
        $this->assertEquals(0.000, (float) $freeBeer->line_total);

        // Stock deduction check:
        // Spirits: 1 unit deducted
        // Beer: 6 paid units + 1 free unit = 7 units deducted
        $beerStockAfter = (float) WarehouseStock::where('warehouse_id', $this->retailWarehouse->warehouse_id)
            ->where('product_id', $this->beerProduct->product_id)
            ->sum('quantity_on_hand');
        $spiritsStockAfter = (float) WarehouseStock::where('warehouse_id', $this->retailWarehouse->warehouse_id)
            ->where('product_id', $this->spiritsProduct->product_id)
            ->sum('quantity_on_hand');

        $this->assertEquals($spiritsStockBefore - 1.0, $spiritsStockAfter);
        $this->assertEquals($beerStockBefore - 7.0, $beerStockAfter);

        // 2. Receipt View Check: shows savings
        $response = $this->actingAs($this->cashier)->get(route('pos.receipt', $sale->id));
        $response->assertStatus(200)
            ->assertSee('Promotion Savings:')
            ->assertSee('-OMR 2.000');

        // 3. Shift Report Check: records discount
        $report = $shiftService->buildReport($shift);
        $this->assertEquals(2.000, (float) $report['sales_summary']['discount']);
        $this->assertEquals(31.500, (float) $report['sales_summary']['gross_sales']);
        $this->assertEquals(1.500, (float) $report['sales_summary']['vat']);

        // 4. Void Sale Check: restores stock
        $voidedSale = $posService->void($sale, 'Customer changed order items', $this->supervisor);
        $this->assertEquals('VOIDED', $voidedSale->status);

        $beerStockRestored = (float) WarehouseStock::where('warehouse_id', $this->retailWarehouse->warehouse_id)
            ->where('product_id', $this->beerProduct->product_id)
            ->sum('quantity_on_hand');
        $spiritsStockRestored = (float) WarehouseStock::where('warehouse_id', $this->retailWarehouse->warehouse_id)
            ->where('product_id', $this->spiritsProduct->product_id)
            ->sum('quantity_on_hand');

        $this->assertEquals($spiritsStockBefore, $spiritsStockRestored);
        $this->assertEquals($beerStockBefore, $beerStockRestored);
    }

    #[Test]
    public function expiry_dashboard_metrics_block_expired_pos_sale_and_prefill_discount_promo(): void
    {
        $expiryService = app(ExpiryService::class);
        $posService = app(PosCheckoutService::class);
        $shiftService = app(ShiftService::class);

        // 1. Expiry Dashboard metrics match demo batches
        $summary = $expiryService->summary();
        $this->assertGreaterThanOrEqual(1, $summary['expired_count']);
        $this->assertGreaterThanOrEqual(2, $summary['critical_count']);
        $this->assertGreaterThanOrEqual(2, $summary['warning_count']);
        $this->assertGreaterThan(0.0, $summary['value_at_risk']);

        // 2. An expired batch CANNOT be sold at the POS
        // Setup isolated product with only an expired batch
        $groceryCat = ProductCategory::firstOrCreate(
            ['category_code' => 'CAT-GROC-TEST'],
            ['category_name' => 'Groceries & Soft Drinks', 'is_active' => true]
        );
        $defaultUom = Uom::first() ?? Uom::create(['uom_code' => 'PCS', 'uom_name' => 'Pieces', 'is_active' => true]);
        $expiredProduct = Product::create([
            'sku_code' => 'EXP-TEST-PROD-999',
            'barcode' => '9990001112223',
            'product_name' => 'Expired Cider Test Drink',
            'category_id' => $groceryCat->category_id,
            'base_uom_id' => $defaultUom->uom_id,
            'is_permit_required' => false,
            'is_active' => true,
        ]);

        $expiredBatch = StockBatch::create([
            'batch_number' => 'BATCH-EXP-ONLY-999',
            'product_id' => $expiredProduct->product_id,
            'manufacture_date' => now()->subYear()->toDateString(),
            'expiry_date' => now()->subDays(5)->toDateString(),
            'duty_status' => 'DUTY_PAID',
            'cost_per_unit' => 2.000,
        ]);

        $stockService = app(StockLedgerService::class);
        $stockService->recordIntake($this->retailWarehouse->warehouse_id, $expiredProduct->product_id, $expiredBatch->batch_id, 20);

        // Open shift for cashier
        $shift = $shiftService->open($this->cashier, $this->counter->counter_id, 50.000);

        // Attempting to sell expired stock must fail with exact message
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/Only expired stock is available/');

        $posService->checkout(
            $this->cashier,
            $this->counter,
            [
                ['product_id' => $expiredProduct->product_id, 'quantity' => 2, 'unit_price' => 3.000],
            ],
            ['method' => 'CASH', 'cash_amount' => 10.000],
            null,
            null,
            $this->retailWarehouse->warehouse_id
        );
    }

    #[Test]
    public function expiry_action_create_discount_promotion_prefill(): void
    {
        $this->actingAs($this->superAdmin);

        // "Create discount promotion" prefill route/query params test
        $res = $this->get(route('promotions.index', [
            'create' => 1,
            'product_id' => $this->beerProduct->product_id,
            'type' => 'PERCENT_OFF',
            'ends_on' => now()->addDays(15)->toDateString(),
        ]));
        $res->assertStatus(200);

        // Component test verifying prefilled modal fields
        Livewire::actingAs($this->superAdmin)
            ->withQueryParams([
                'create' => '1',
                'product_id' => (string) $this->beerProduct->product_id,
                'type' => 'PERCENT_OFF',
                'ends_on' => now()->addDays(15)->toDateString(),
            ])
            ->test(PromotionManagement::class)
            ->assertSet('showModal', true)
            ->assertSet('promo_type', 'PERCENT_OFF')
            ->assertSet('ends_on', now()->addDays(15)->toDateString())
            ->assertCount('target_items', 1);
    }

    #[Test]
    public function harbor_flow_end_to_end_vessel_to_requisition_to_invoice(): void
    {
        $this->actingAs($this->superAdmin);

        $harborService = app(HarborRequisitionService::class);
        $dnService = app(DeliveryNoteService::class);
        $invoiceService = app(InvoiceService::class);

        // 1. Vessel
        $vessel = Vessel::create([
            'vessel_name' => 'MV Exit EndToEnd',
            'imo_number' => 'IMO9933001',
            'call_sign' => 'A4EX1',
            'flag_country' => 'Oman',
            'vessel_type' => 'CARGO',
            'agent_customer_id' => $this->agentCustomer->customer_id,
            'is_active' => true,
        ]);

        // 2. Requisition (Zero-rated VAT for ship supply)
        $req = $harborService->create([
            'vessel_id' => $vessel->vessel_id,
            'agent_customer_id' => $this->agentCustomer->customer_id,
            'branch_id' => $this->harborBranch->branch_id,
            'port_name' => 'Port of Salalah',
            'berth' => 'Berth 02',
            'eta_date' => now()->addDays(2)->toDateString(),
        ], [
            [
                'product_id' => $this->shipSupplyProduct->product_id,
                'quantity' => 10.0,
                'unit_price' => 3.500,
                'vat_rate' => 0.0,
            ],
        ], $this->superAdmin);

        $this->assertEquals('DRAFT', $req->status);
        $this->assertEquals(35.000, (float) $req->subtotal);
        $this->assertEquals(0.000, (float) $req->vat_total);
        $this->assertEquals(35.000, (float) $req->grand_total);

        // 3. Submit Requisition
        $harborService->submit($req, $this->superAdmin);
        $req->refresh();
        $this->assertEquals('SUBMITTED', $req->status);

        // 4. Approve Requisition
        $harborService->approve($req, $this->superAdmin);
        $req->refresh();
        $this->assertEquals('APPROVED', $req->status);

        // 5. Issue Requisition -> creates SalesOrder with HARBOR channel and reserves bonded stock
        $issuedReq = $harborService->issue($req, $this->superAdmin);
        $this->assertEquals('ISSUED', $issuedReq->status);
        $this->assertNotNull($issuedReq->sales_order_id);

        $so = SalesOrder::find($issuedReq->sales_order_id);
        $this->assertNotNull($so);
        $this->assertEquals('HARBOR', $so->order_channel);
        $this->assertEquals($this->bondedWarehouse->warehouse_id, $so->warehouse_id);
        $this->assertEquals('CONFIRMED', $so->status);
        $this->assertEquals(0.000, (float) $so->vat_total);
        $this->assertEquals(35.000, (float) $so->grand_total);

        // 6. Delivery Note: Dispatch from bonded warehouse
        $orderItem = $so->items->first();
        $dn = $dnService->createAndDispatch($so, [
            [
                'order_item_id' => $orderItem->item_id,
                'quantity' => 10.0,
            ],
        ], [
            'vehicle_no' => 'OM-HARBOR-TRK-01',
            'driver_name' => 'Khalfan Al-Rawahi',
        ], $this->superAdmin);

        $this->assertNotNull($dn);
        $this->assertEquals('DISPATCHED', $dn->status);

        $so->refresh();
        $this->assertEquals('DISPATCHED', $so->status);

        // 7. Post Sales Invoice from Delivery Note
        $invoice = $invoiceService->postFromDeliveryNote($dn, $this->superAdmin);
        $this->assertNotNull($invoice);
        $this->assertEquals('POSTED', $invoice->status);
        $this->assertEquals('HARBOR', $invoice->order_channel);
        $this->assertEquals(0.000, (float) $invoice->vat_total);
        $this->assertEquals(35.000, (float) $invoice->grand_total);
        $this->assertEquals(35.000, (float) $invoice->balance_due);

        // Verify stock ledger movement
        $ledger = StockLedger::where('reference_type', 'sales_invoice')
            ->where('reference_id', $invoice->invoice_id)
            ->first();
        $this->assertNotNull($ledger);
        $this->assertEquals('SALES_HARBOR', $ledger->movement_type);

        // Order & Requisition must transition to INVOICED
        $so->refresh();
        $req->refresh();
        $this->assertEquals('INVOICED', $so->status);
        $this->assertEquals('INVOICED', $req->status);
    }

    #[Test]
    public function regression_guard_phase3_wholesale_flow_and_duty_restrictions_remain_intact(): void
    {
        $this->actingAs($this->superAdmin);

        $quoteService = app(QuotationService::class);
        $soService = app(SalesOrderService::class);
        $dnService = app(DeliveryNoteService::class);
        $invoiceService = app(InvoiceService::class);

        // 1. Create and convert wholesale quotation
        $quote = $quoteService->create([
            'customer_id' => $this->wholesaleCustomer->customer_id,
            'branch_id' => $this->retailBranch->branch_id,
            'valid_until' => now()->addDays(14)->toDateString(),
            'payment_terms_days' => 30,
        ], [
            [
                'product_id' => $this->spiritsProduct->product_id,
                'quantity' => 5.0,
                'unit_price' => 18.000,
                'vat_rate' => 5.0,
            ],
        ], $this->superAdmin);

        $quoteService->send($quote, $this->superAdmin);
        $quoteService->accept($quote, $this->superAdmin);

        $so = $quoteService->convertToSalesOrder($quote, $this->retailWarehouse->warehouse_id, $this->superAdmin);
        $this->assertEquals('DRAFT', $so->status);
        $this->assertEquals('WHOLESALE', $so->order_channel);

        // 2. Confirm order
        $so = $soService->confirm($so, $this->superAdmin);
        $this->assertEquals('CONFIRMED', $so->status);

        // 3. Dispatch & Invoice
        $dn = $dnService->createAndDispatch($so, [
            [
                'order_item_id' => $so->items->first()->item_id,
                'quantity' => 5.0,
            ],
        ], ['driver_name' => 'Wholesale Driver'], $this->superAdmin);

        $invoice = $invoiceService->postFromDeliveryNote($dn, $this->superAdmin);
        $this->assertEquals('POSTED', $invoice->status);
        $this->assertEquals('WHOLESALE', $invoice->order_channel);
        $this->assertEquals(4.500, (float) $invoice->vat_total);
        $this->assertEquals(94.500, (float) $invoice->grand_total);

        // 4. Wholesale CANNOT take bonded stock
        $invalidWholesaleOrder = $soService->create([
            'order_channel' => 'WHOLESALE',
            'customer_id' => $this->wholesaleCustomer->customer_id,
            'branch_id' => $this->harborBranch->branch_id,
            'warehouse_id' => $this->bondedWarehouse->warehouse_id,
            'packing_charge' => 0.0,
            'packing_vat_rate' => 0.0,
        ], [
            [
                'product_id' => $this->shipSupplyProduct->product_id,
                'quantity' => 5.0,
                'unit_price' => 5.000,
                'vat_rate' => 5.0,
            ],
        ], $this->superAdmin);

        $this->expectException(Exception::class);
        $soService->confirm($invalidWholesaleOrder, $this->superAdmin);
    }
}
