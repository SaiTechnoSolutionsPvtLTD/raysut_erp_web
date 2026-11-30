<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\HarborRequisition;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Promotion;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Vessel;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DeliveryNoteService;
use App\Services\HarborRequisitionService;
use App\Services\InvoiceService;
use App\Services\PosCheckoutService;
use App\Services\QuotationService;
use App\Services\SalesOrderService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Database\Seeders\GroceryDemoSeeder;
use Database\Seeders\Phase4DemoSeeder;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GroceryExitTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $cashierUser;
    protected Branch $groceryBranch;
    protected Warehouse $groceryWarehouse;
    protected Counter $groceryCounter;
    protected Product $zeroRatedProduct;
    protected Product $standardVatProduct;
    protected Product $liquorProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Artisan::call('db:seed', ['--class' => 'GroceryDemoSeeder']);

        $this->superAdmin = User::where('username', 'admin')->first()
            ?? User::where('email', 'admin@rmsc.om')->firstOrFail();

        $superRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->superAdmin->hasRole('Super Admin')) {
            $this->superAdmin->roles()->syncWithoutDetaching([$superRole->role_id]);
        }
        $this->superAdmin->load('roles.permissions');

        $this->cashierUser = User::where('username', 'cashier_grc')->firstOrFail();
        $this->groceryBranch = Branch::where('branch_code', 'BR-GRC')->firstOrFail();
        $this->groceryCounter = Counter::where('counter_code', 'CNT-GRC-01')->firstOrFail();
        $this->groceryWarehouse = Warehouse::find($this->groceryCounter->warehouse_id)
            ?? Warehouse::where('warehouse_code', 'WH-GRC-MAIN')->firstOrFail();

        $this->zeroRatedProduct = Product::where('sku_code', 'SKU-GRC-RICE-5KG')->firstOrFail();
        $this->standardVatProduct = Product::where('sku_code', 'SKU-GRC-ORANGE-1L')->firstOrFail();

        // Liquor product (permit-required)
        $spiritsCat = ProductCategory::where('category_name', 'LIKE', '%Spirit%')->first()
            ?? ProductCategory::create(['category_code' => 'TEST-SPIRIT', 'category_name' => 'Spirits', 'grocery_allowed' => false, 'ecommerce_allowed' => false, 'is_active' => true]);

        $uomPcs = Uom::where('uom_code', 'PCS')->firstOrFail();
        $vatStd = TaxVatRate::where('rate_percent', 5.0)->firstOrFail();

        $this->liquorProduct = Product::firstOrCreate(
            ['sku_code' => 'SKU-TEST-LIQUOR-01'],
            [
                'product_name' => 'Restricted Scotch Whisky 750ml',
                'category_id' => $spiritsCat->category_id,
                'base_uom_id' => $uomPcs->uom_id,
                'tax_rate_id' => $vatStd->tax_rate_id,
                'is_permit_required' => true,
                'is_stock_item' => true,
                'is_active' => true,
            ]
        );
    }

    #[Test]
    public function test_grocery_pos_checkout_flow_with_zero_rated_and_standard_vat_items_and_a4_invoice(): void
    {
        $shiftService = app(ShiftService::class);
        $shift = $shiftService->getCurrentShift($this->cashierUser);
        $this->assertNotNull($shift);
        $this->assertEquals('OPEN', $shift->status);
        $this->assertEquals($this->groceryCounter->counter_id, $shift->counter_id);

        $checkoutService = app(PosCheckoutService::class);

        // 1. Grocery POS checkout with zero-rated (Rice @ 4.500) and 5% VAT (Orange Juice @ 1.250)
        // Subtotal = 1 * 4.500 + 2 * 1.250 = 7.000 OMR
        // VAT = (4.500 * 0%) + (2.500 * 5%) = 0.125 OMR
        // Grand Total = 7.125 OMR
        $sale = $checkoutService->checkout(
            $this->cashierUser,
            $this->groceryCounter,
            [
                ['product_id' => $this->zeroRatedProduct->product_id, 'quantity' => 1, 'unit_price' => 4.500],
                ['product_id' => $this->standardVatProduct->product_id, 'quantity' => 2, 'unit_price' => 1.250],
            ],
            ['method' => 'CASH', 'cash_amount' => 10.000],
            null,
            null,
            $this->groceryWarehouse->warehouse_id,
            null,
            'Oman Catering Solutions LLC',
            'OM987654321'
        );

        $this->assertInstanceOf(RetailSale::class, $sale);
        $this->assertEquals('GROCERY', $sale->sale_channel);
        $this->assertEquals('COMPLETED', $sale->status);
        $this->assertEquals('Oman Catering Solutions LLC', $sale->buyer_name);
        $this->assertEquals('OM987654321', $sale->buyer_vat_no);
        $this->assertEquals(7.000, (float) $sale->subtotal);
        $this->assertEquals(0.125, (float) $sale->vat_total);
        $this->assertEquals(7.125, (float) $sale->grand_total);
        $this->assertEquals(2.875, (float) $sale->change_given);

        // 2. Liquor product must be rejected on grocery counter
        $this->expectException(Exception::class);
        $checkoutService->checkout(
            $this->cashierUser,
            $this->groceryCounter,
            [
                ['product_id' => $this->liquorProduct->product_id, 'quantity' => 1, 'unit_price' => 25.000],
            ],
            ['method' => 'CASH', 'cash_amount' => 30.000],
            null,
            null,
            $this->groceryWarehouse->warehouse_id
        );
    }

    #[Test]
    public function test_grocery_a4_invoice_renders_successfully(): void
    {
        $sale = RetailSale::where('sale_channel', 'GROCERY')->whereNotNull('buyer_name')->firstOrFail();

        $response = $this->actingAs($this->superAdmin)->get(route('pos.sales.invoice', $sale->id));
        $response->assertStatus(200);
        $response->assertSee($sale->receipt_no);
        $response->assertSee($sale->buyer_name);
        $response->assertSee('TAX INVOICE');
    }

    #[Test]
    public function test_grocery_demo_seeder_can_run_twice_without_exceptions_or_duplicates(): void
    {
        // First run was executed in setUp(); execute second run now to test idempotency
        Artisan::call('db:seed', ['--class' => 'GroceryDemoSeeder']);

        // Assert single branch, warehouse, counter, cashier
        $branches = Branch::where('branch_code', 'BR-GRC')->get();
        $this->assertCount(1, $branches);

        $warehouses = Warehouse::where('warehouse_code', 'WH-GRC-MAIN')->get();
        $this->assertCount(1, $warehouses);

        $counters = Counter::where('counter_code', 'CNT-GRC-01')->get();
        $this->assertCount(1, $counters);

        $cashiers = User::where('username', 'cashier_grc')->get();
        $this->assertCount(1, $cashiers);

        $openShifts = CashierShift::where('counter_id', $this->groceryCounter->counter_id)->where('status', 'OPEN')->get();
        $this->assertCount(1, $openShifts);

        // Assert 25 grocery products
        $groceryProducts = Product::where('sku_code', 'LIKE', 'SKU-GRC-%')->get();
        $this->assertCount(25, $groceryProducts);

        // Assert 1 demo promo
        $promotions = Promotion::where('promo_code', 'PROMO-BUY3GET1')->get();
        $this->assertCount(1, $promotions);

        // Assert 4 retail sales (3 completed + 1 voided)
        $sales = RetailSale::where('counter_id', $this->groceryCounter->counter_id)->where('sale_channel', 'GROCERY')->get();
        $this->assertCount(4, $sales);
        $this->assertEquals(3, $sales->where('status', 'COMPLETED')->count());
        $this->assertEquals(1, $sales->where('status', 'VOIDED')->count());
    }

    #[Test]
    public function test_regression_guard_phase3_and_phase4_flows_remain_intact(): void
    {
        // Seed Phase 4 demo data for regression assertions
        Artisan::call('db:seed', ['--class' => 'Phase4DemoSeeder']);

        $retailBranch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
        $retailCounter = Counter::where('branch_id', $retailBranch->branch_id)->where('sales_channel', 'RETAIL')->firstOrFail();
        $retailWarehouse = Warehouse::where('warehouse_code', 'WH-MCT-MAIN')->firstOrFail();

        $harborBranch = Branch::where('branch_code', 'BR-SLH')->firstOrFail();
        $bondedWarehouse = Warehouse::where('warehouse_code', 'WH-SLH-BOND')->firstOrFail();

        $wholesaleCustomer = Customer::where('customer_type', 'WHOLESALE')->first()
            ?? Customer::firstOrCreate(['customer_code' => 'CUST-REG-WHOLESALE'], [
                'customer_name' => 'Wholesale Regress Client',
                'customer_type' => 'WHOLESALE',
                'credit_limit' => 10000.000,
                'payment_terms_days' => 30,
                'is_active' => true,
            ]);

        $agentCustomer = Customer::where('customer_type', 'HARBOR_AGENT')->first()
            ?? Customer::firstOrCreate(['customer_code' => 'CUST-REG-AGENT'], [
                'customer_name' => 'Salalah Shipping Agency',
                'customer_type' => 'HARBOR_AGENT',
                'credit_limit' => 50000.000,
                'payment_terms_days' => 60,
                'is_active' => true,
            ]);

        $shipSupplyProduct = Product::where('sku_code', 'SHIP-PROV-WATER-500')->firstOrFail();

        // 1. Retail POS Checkout with permit validation
        $posService = app(PosCheckoutService::class);
        $shiftService = app(ShiftService::class);

        $shift = $shiftService->getCurrentShift($this->superAdmin);
        if (! $shift) {
            $shift = $shiftService->open($this->superAdmin, $retailCounter->counter_id, 20.000, 'Regression POS Shift');
        }

        $permitPayload = [
            'civil_id' => '10293847',
            'holder_name' => 'Tariq Al-Balushi',
            'permit_no' => 'PERM-2026-REG',
            'annual_limit' => 500.000,
            'used_amount' => 100.000,
            'remaining_amount' => 150.000,
            'valid_from' => now()->startOfYear()->toDateString(),
            'valid_to' => now()->endOfYear()->toDateString(),
            'verified_at' => now()->toDateTimeString(),
            'entry_method' => 'MANUAL',
            'attestation' => true,
        ];

        $liquorProduct = Product::where('sku_code', 'SKU-JW-BLK-750')->first()
            ?? $this->liquorProduct;

        $retailSale = $posService->checkout(
            $this->superAdmin,
            $retailCounter,
            [
                ['product_id' => $liquorProduct->product_id, 'quantity' => 1, 'unit_price' => 25.000],
            ],
            ['method' => 'CASH', 'cash_amount' => 30.000],
            '10293847',
            $permitPayload,
            $retailWarehouse->warehouse_id
        );
        $this->assertEquals('RETAIL', $retailSale->sale_channel);
        $this->assertEquals('COMPLETED', $retailSale->status);

        // 2. Wholesale Quotation -> Sales Order -> Delivery Note -> Invoicing
        $quoteService = app(QuotationService::class);
        $quote = $quoteService->create([
            'customer_id' => $wholesaleCustomer->customer_id,
            'branch_id' => $retailBranch->branch_id,
            'valid_until' => now()->addDays(14)->toDateString(),
            'payment_terms_days' => 30,
        ], [
            [
                'product_id' => $liquorProduct->product_id,
                'quantity' => 5.0,
                'unit_price' => 18.000,
                'vat_rate' => 5.0,
            ],
        ], $this->superAdmin);

        $quoteService->send($quote, $this->superAdmin);
        $quoteService->accept($quote, $this->superAdmin);

        $so = $quoteService->convertToSalesOrder($quote, $retailWarehouse->warehouse_id, $this->superAdmin);
        $this->assertEquals('DRAFT', $so->status);
        $this->assertEquals('WHOLESALE', $so->order_channel);

        $soService = app(SalesOrderService::class);
        $so = $soService->confirm($so, $this->superAdmin);
        $this->assertEquals('CONFIRMED', $so->status);

        $dnService = app(DeliveryNoteService::class);
        $dn = $dnService->createAndDispatch($so, [
            [
                'order_item_id' => $so->items->first()->item_id,
                'quantity' => 5.0,
            ],
        ], ['driver_name' => 'Wholesale Driver'], $this->superAdmin);

        $invService = app(InvoiceService::class);
        $invoice = $invService->postFromDeliveryNote($dn, $this->superAdmin);
        $this->assertNotNull($invoice);
        $this->assertEquals('POSTED', $invoice->status);
        $this->assertEquals('WHOLESALE', $invoice->order_channel);

        // 3. Harbor Requisition -> Issue
        $vessel = Vessel::first() ?? Vessel::create([
            'vessel_name' => 'MV Raysut Trader',
            'imo_number' => 'IMO9988771',
            'flag_state' => 'Oman',
            'call_sign' => 'A4XYZ',
            'is_active' => true,
        ]);

        $harborService = app(HarborRequisitionService::class);
        $harborReq = $harborService->create([
            'branch_id' => $harborBranch->branch_id,
            'vessel_id' => $vessel->vessel_id,
            'agent_customer_id' => $agentCustomer->customer_id,
            'port_name' => 'Port of Salalah',
            'berth' => 'Berth 04',
            'eta_date' => now()->addDays(2)->toDateString(),
        ], [
            [
                'product_id' => $shipSupplyProduct->product_id,
                'quantity' => 5.0,
                'unit_price' => 3.500,
                'vat_rate' => 0.0,
            ],
        ], $this->superAdmin);
        $this->assertNotNull($harborReq);

        $harborService->submit($harborReq, $this->superAdmin);
        $harborService->approve($harborReq, $this->superAdmin);
        $harborReq->refresh();
        $this->assertEquals('APPROVED', $harborReq->status);

        $issuedReq = $harborService->issue($harborReq, $this->superAdmin, $bondedWarehouse->warehouse_id);
        $this->assertEquals('ISSUED', $issuedReq->status);
        $this->assertNotNull($issuedReq->sales_order_id);

        $harborSo = $issuedReq->salesOrder;
        $harborItem = $harborSo->items->first();
        $dnHarbor = $dnService->createAndDispatch($harborSo, [
            [
                'order_item_id' => $harborItem->item_id,
                'quantity' => 5,
            ],
        ], ['driver_name' => 'Harbor Port Driver'], $this->superAdmin);

        $invHarbor = $invService->postFromDeliveryNote($dnHarbor, $this->superAdmin);
        $this->assertEquals('POSTED', $invHarbor->status);
        $this->assertEquals('HARBOR', $invHarbor->order_channel);
    }
}
