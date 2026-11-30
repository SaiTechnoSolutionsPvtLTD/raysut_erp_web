<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DeliveryNoteService;
use App\Services\InvoiceService;
use App\Services\QuotationService;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WholesalePrintLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Branch $branch;
    protected Warehouse $warehouse;
    protected Customer $customer;
    protected Product $product;
    protected StockBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::where('username', 'admin')->first()
            ?: User::factory()->create([
                'username' => 'admin',
                'email' => 'admin@rmsc.om',
                'is_active' => true,
            ]);

        $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->user->hasRole('Super Admin')) {
            $this->user->roles()->attach($superAdminRole->role_id);
            $this->user->load('roles.permissions');
        }

        $this->branch = Branch::where('branch_code', 'BR-MCT')->first()
            ?: Branch::create([
                'company_id' => 1,
                'branch_code' => 'BR-MCT',
                'branch_name' => 'Muscat Central Branch',
                'branch_type' => 'RETAIL',
                'city' => 'Muscat',
                'is_active' => true,
            ]);

        $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->first() ?? Warehouse::create([
                'company_id' => $this->branch->company_id,
                'branch_id' => $this->branch->branch_id,
                'warehouse_code' => 'WH-MCT-PRINT-TEST',
                'warehouse_name' => 'Muscat Print Test Warehouse',
                'warehouse_type' => 'DOMESTIC_DUTY_PAID',
                'is_active' => true,
            ]);

        $this->customer = Customer::firstOrCreate(['customer_code' => 'CUST-PRINT-TEST'], [
            'customer_name' => 'LNC Plasto Industries Client LLC',
            'customer_type' => 'WHOLESALE',
            'credit_limit' => 20000.000,
            'payment_terms_days' => 45,
            'credit_status' => 'ACTIVE',
            'vat_number' => 'OM1100088776',
            'address' => 'Plot 45, Muscat Industrial Estate',
            'city' => 'Muscat',
            'is_active' => true,
        ]);

        $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
        $tax = TaxVatRate::firstOrCreate(['tax_name' => 'Oman Standard VAT 5%'], [
            'tax_type' => 'VAT',
            'rate_percent' => 5.0,
            'effective_from' => '2021-04-16',
            'is_active' => true,
        ]);
        $cat = ProductCategory::firstOrCreate(['category_name' => 'General Merchandise']);

        $this->product = Product::firstOrCreate(['sku_code' => 'SKU-PLASTO-100'], [
            'product_name' => 'High Grade Industrial Container 50L',
            'hs_code' => '3923.10.00',
            'category_id' => $cat->category_id,
            'base_uom_id' => $uom->uom_id,
            'tax_rate_id' => $tax->tax_rate_id,
            'is_active' => true,
        ]);

        ProductPricingTier::firstOrCreate([
            'product_id' => $this->product->product_id,
            'price_tier' => 'WHOLESALE',
        ], [
            'min_quantity' => 1,
            'unit_price' => 15.500,
            'effective_from' => '2026-01-01',
        ]);

        $this->batch = StockBatch::firstOrCreate(['batch_number' => 'BATCH-PLASTO-01'], [
            'product_id' => $this->product->product_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'duty_status' => 'DUTY_PAID',
            'cost_per_unit' => 10.000,
            'expiry_date' => now()->addYears(2),
        ]);

        WarehouseStock::firstOrCreate([
            'warehouse_id' => $this->warehouse->warehouse_id,
            'batch_id' => $this->batch->batch_id,
        ], [
            'product_id' => $this->product->product_id,
            'quantity_on_hand' => 1000.0,
            'quantity_reserved' => 0.0,
            'quantity_available' => 1000.0,
        ]);
    }

    #[Test]
    public function quotation_print_renders_with_sample_markers(): void
    {
        $quotationService = app(QuotationService::class);
        $quotation = $quotationService->create([
            'customer_id' => $this->customer->customer_id,
            'branch_id' => $this->branch->branch_id,
            'valid_until' => now()->addDays(30)->toDateString(),
            'payment_terms_days' => 45,
            'notes' => 'Quotation sample test notes',
        ], [
            [
                'product_id' => $this->product->product_id,
                'quantity' => 10,
                'unit_price' => 15.500,
                'vat_rate' => 5.0,
            ]
        ], $this->user);

        $response = $this->actingAs($this->user)
            ->get(route('wholesale.quotations.print', $quotation));

        $response->assertStatus(200);
        $response->assertSee('WHOLESALE QUOTATION');
        $response->assertSee('Buyer (Bill to)');
        $response->assertSee('Amount Chargeable (in words)');
        $response->assertSee($quotation->quote_no);
        $response->assertSee('LNC Plasto Industries Client LLC');
    }

    #[Test]
    public function delivery_note_print_renders_with_sample_markers_and_omits_rates(): void
    {
        $soService = app(SalesOrderService::class);
        $dnService = app(DeliveryNoteService::class);

        $order = $soService->create([
            'customer_id' => $this->customer->customer_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'payment_terms_days' => 45,
        ], [
            [
                'product_id' => $this->product->product_id,
                'quantity' => 8,
                'unit_price' => 15.500,
                'vat_rate' => 5.0,
            ]
        ], $this->user);

        $order = $soService->confirm($order, $this->user);

        $deliveryNote = $dnService->createAndDispatch($order, [
            [
                'order_item_id' => $order->items->first()->item_id,
                'quantity' => 8,
                'batch_id' => $this->batch->batch_id,
            ]
        ], [
            'vehicle_no' => 'OM-8877-A',
            'driver_name' => 'Rashid Al-Maamari',
            'notes' => 'Sample delivery note remarks',
        ], $this->user);

        $response = $this->actingAs($this->user)
            ->get(route('wholesale.delivery-notes.print', $deliveryNote));

        $response->assertStatus(200);
        $response->assertSee('DELIVERY NOTE');
        $response->assertSee('Consignee (Ship to)');
        $response->assertSee('Buyer (Bill to)');
        $response->assertSee($deliveryNote->dn_no);
        $response->assertDontSee('Rate');
        $response->assertDontSee('Amount (excl. VAT)');
    }

    #[Test]
    public function tax_invoice_print_renders_with_sample_markers_and_words(): void
    {
        $soService = app(SalesOrderService::class);
        $dnService = app(DeliveryNoteService::class);
        $invService = app(InvoiceService::class);

        $order = $soService->create([
            'customer_id' => $this->customer->customer_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'payment_terms_days' => 45,
        ], [
            [
                'product_id' => $this->product->product_id,
                'quantity' => 5,
                'unit_price' => 15.500,
                'vat_rate' => 5.0,
            ]
        ], $this->user);

        $order = $soService->confirm($order, $this->user);

        $deliveryNote = $dnService->createAndDispatch($order, [
            [
                'order_item_id' => $order->items->first()->item_id,
                'quantity' => 5,
                'batch_id' => $this->batch->batch_id,
            ]
        ], [
            'vehicle_no' => 'OM-8877-A',
            'driver_name' => 'Rashid Al-Maamari',
        ], $this->user);

        $invoice = $invService->postFromDeliveryNote($deliveryNote, $this->user);

        $response = $this->actingAs($this->user)
            ->get(route('wholesale.invoices.print', $invoice));

        $response->assertStatus(200);
        $response->assertSee('TAX INVOICE');
        $response->assertSee('Buyer (Bill to)');
        $response->assertSee('Amount Chargeable (in words)');
        $response->assertSee('Authorised Signatory');
        $response->assertSee($invoice->invoice_no);
    }

    #[Test]
    public function sales_order_print_renders_with_sample_markers(): void
    {
        $soService = app(SalesOrderService::class);
        $order = $soService->create([
            'customer_id' => $this->customer->customer_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_id' => $this->warehouse->warehouse_id,
            'payment_terms_days' => 45,
            'notes' => 'Sales order print sample test notes',
        ], [
            [
                'product_id' => $this->product->product_id,
                'quantity' => 10,
                'unit_price' => 15.500,
                'vat_rate' => 5.0,
            ]
        ], $this->user);

        $response = $this->actingAs($this->user)
            ->get(route('wholesale.orders.print', $order));

        $response->assertStatus(200);
        $response->assertSee('SALES ORDER');
        $response->assertSee('Buyer (Customer)');
        $response->assertSee('Amount Chargeable (in words)');
        $response->assertSee($order->order_no);
        $response->assertSee('LNC Plasto Industries Client LLC');
    }

    #[Test]
    public function harbor_invoice_print_renders_with_sample_markers(): void
    {
        $soService = app(SalesOrderService::class);
        $invService = app(InvoiceService::class);
        $dnService = app(DeliveryNoteService::class);

        $bondedWarehouse = Warehouse::firstOrCreate([
            'warehouse_code' => 'WH-HARBOR-PRINT-BOND',
        ], [
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_name' => 'Harbor Print Bonded Store',
            'warehouse_type' => 'DUTY_FREE_BONDED',
            'is_active' => true,
        ]);

        $bondedBatch = StockBatch::firstOrCreate(['batch_number' => 'BATCH-HARBOR-BOND-01'], [
            'product_id' => $this->product->product_id,
            'duty_status' => 'DUTY_FREE_BONDED',
            'cost_per_unit' => 8.000,
            'expiry_date' => now()->addYear(),
        ]);

        WarehouseStock::firstOrCreate([
            'warehouse_id' => $bondedWarehouse->warehouse_id,
            'batch_id' => $bondedBatch->batch_id,
        ], [
            'product_id' => $this->product->product_id,
            'quantity_on_hand' => 500.0,
            'quantity_reserved' => 0.0,
            'quantity_available' => 500.0,
        ]);

        $order = $soService->create([
            'customer_id' => $this->customer->customer_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_id' => $bondedWarehouse->warehouse_id,
            'payment_terms_days' => 30,
            'order_channel' => 'HARBOR',
        ], [
            [
                'product_id' => $this->product->product_id,
                'quantity' => 5,
                'unit_price' => 20.000,
                'vat_rate' => 0.0,
            ]
        ], $this->user);

        $order = $soService->confirm($order, $this->user);

        $deliveryNote = $dnService->createAndDispatch($order, [
            [
                'order_item_id' => $order->items->first()->item_id,
                'quantity' => 5,
                'batch_id' => $bondedBatch->batch_id,
            ]
        ], [
            'vehicle_no' => 'OM-7788-H',
            'driver_name' => 'Salim Al-Busaidi',
        ], $this->user);

        $harborInvoice = $invService->postFromDeliveryNote($deliveryNote, $this->user);

        $response = $this->actingAs($this->user)
            ->get(route('wholesale.invoices.print', $harborInvoice));

        $response->assertStatus(200);
        $response->assertSee('TAX INVOICE');
        $response->assertSee('Buyer (Bill to)');
        $response->assertSee('Amount Chargeable (in words)');
        $response->assertSee('Authorised Signatory');
        $response->assertSee($harborInvoice->invoice_no);
    }
}
