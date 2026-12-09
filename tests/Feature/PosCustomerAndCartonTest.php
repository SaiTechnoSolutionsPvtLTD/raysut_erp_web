<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\Product;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\PosCheckoutService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCustomerAndCartonTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;
    protected Branch $branch;
    protected Counter $counter;
    protected Warehouse $warehouse;
    protected Product $product;
    protected Uom $canUom;
    protected Uom $cartonUom;
    protected StockBatch $batch;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
        $this->counter = Counter::where('branch_id', $this->branch->branch_id)->firstOrFail();

        $this->cashier = User::where('email', 'admin@rmsc.om')->firstOrFail();
        $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
        if (! $this->cashier->hasRole('Cashier')) {
            $this->cashier->roles()->attach($cashierRole->role_id);
        }

        $shiftService = app(ShiftService::class);
        $shiftService->open($this->cashier, $this->counter->counter_id, 50.000);

        $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
            ->where('sales_channel', 'RETAIL')
            ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->firstOrFail();

        $this->counter->warehouse_id = $this->warehouse->warehouse_id;
        $this->counter->save();

        $this->canUom = Uom::firstOrCreate(['uom_code' => 'CAN'], ['uom_name' => 'Can', 'is_active' => true]);
        $this->cartonUom = Uom::firstOrCreate(['uom_code' => 'CTN'], ['uom_name' => 'Carton', 'is_active' => true]);

        $tax = TaxVatRate::first() ?? TaxVatRate::create(['tax_name' => 'VAT 5%', 'rate_percent' => 5.0, 'is_active' => true]);

        $genCat = \App\Models\ProductCategory::firstOrCreate(['category_name' => 'General Merchandise']);

        $this->product = Product::create([
            'sku_code' => 'SKU-CARTON-TEST',
            'product_name' => 'Lager Beer Can 330ml',
            'category_id' => $genCat->category_id,
            'base_uom_id' => $this->canUom->uom_id,
            'tax_rate_id' => $tax->tax_rate_id,
            'packing_charge_per_carton' => 0.200,
            'is_stock_item' => true,
            'is_permit_required' => false,
            'is_active' => true,
        ]);

        UomConversion::create([
            'product_id' => $this->product->product_id,
            'from_uom_id' => $this->cartonUom->uom_id,
            'to_uom_id' => $this->canUom->uom_id,
            'conversion_factor' => 24.0,
            'is_active' => true,
        ]);

        $this->batch = StockBatch::create([
            'batch_number' => 'BATCH-CTN-01',
            'product_id' => $this->product->product_id,
            'duty_status' => 'DUTY_PAID',
            'expiry_date' => now()->addYear(),
        ]);

        app(StockLedgerService::class)->recordIntake(
            warehouseId: $this->warehouse->warehouse_id,
            productId: $this->product->product_id,
            batchId: $this->batch->batch_id,
            quantity: 120, // 5 cartons
            meta: ['movement_type' => 'INTAKE_GRN', 'user_id' => $this->cashier->user_id]
        );

        $this->customer = Customer::create([
            'customer_code' => 'CUST-RETAIL-01',
            'customer_name' => 'Ahmed Al Harthy',
            'phone' => '+968 91234567',
            'customer_type' => 'RETAIL',
            'is_active' => true,
        ]);
    }

    public function test_pos_checkout_attaches_customer_id_and_displays_on_receipt(): void
    {
        $payload = [
            'counter_id' => $this->counter->counter_id,
            'customer_id' => $this->customer->customer_id,
            'cart' => [
                [
                    'product_id' => $this->product->product_id,
                    'quantity' => 2,
                    'entered_quantity' => 2,
                    'unit' => 'BASE',
                    'unit_price' => 1.500,
                ]
            ],
            'payment' => [
                'method' => 'CASH',
                'cash_amount' => 3.150,
                'card_amount' => 0,
            ],
        ];

        $response = $this->actingAs($this->cashier)->postJson(route('pos.checkout'), $payload);
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $saleId = $response->json('sale_id');
        $sale = RetailSale::findOrFail($saleId);

        $this->assertEquals($this->customer->customer_id, $sale->customer_id);

        // Verify receipt shows customer name
        $receipt = $this->actingAs($this->cashier)->get(route('pos.receipt', ['sale' => $saleId]));
        $receipt->assertStatus(200);
        $receipt->assertSee('Ahmed Al Harthy');
    }

    public function test_pos_checkout_with_cartons_deducts_base_quantity_and_formats_receipt(): void
    {
        // 2 Cartons = 48 cans
        $payload = [
            'counter_id' => $this->counter->counter_id,
            'customer_id' => null,
            'cart' => [
                [
                    'product_id' => $this->product->product_id,
                    'quantity' => 48,
                    'entered_quantity' => 2,
                    'entered_uom_id' => $this->cartonUom->uom_id,
                    'conversion_factor' => 24,
                    'unit' => 'CARTON',
                    'unit_price' => 36.000, // 24 * 1.500
                ]
            ],
            'payment' => [
                'method' => 'CASH',
                'cash_amount' => 75.600,
                'card_amount' => 0,
            ],
        ];

        $response = $this->actingAs($this->cashier)->postJson(route('pos.checkout'), $payload);
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $saleId = $response->json('sale_id');
        $sale = RetailSale::with('items')->findOrFail($saleId);

        $line = $sale->items->first();
        $this->assertEquals(48, (int) round($line->quantity));
        $this->assertEquals(2, (int) round($line->entered_quantity));

        // Warehouse stock deducted: was 120, now 120 - 48 = 72
        $stock = WarehouseStock::where('warehouse_id', $this->warehouse->warehouse_id)
            ->where('product_id', $this->product->product_id)
            ->first();
        $this->assertEquals(72, (int) round($stock->quantity_on_hand));

        // Receipt renders "2 CTN (48 CAN)"
        $receipt = $this->actingAs($this->cashier)->get(route('pos.receipt', ['sale' => $saleId]));
        $receipt->assertStatus(200);
        $receipt->assertSee('2 CTN (48 CAN)');
        $receipt->assertSee(route('pos.terminal'));
        $receipt->assertSee('&larr; POS Terminal', false);
    }

    public function test_receipt_navigates_to_grocery_terminal_for_grocery_sale(): void
    {
        $currentShift = app(ShiftService::class)->getCurrentShift($this->cashier);

        $groceryCounter = Counter::where('sales_channel', 'GROCERY')->first();
        if (! $groceryCounter) {
            $groceryCounter = Counter::create([
                'counter_code' => 'CNT-GRC-TEST',
                'counter_name' => 'Grocery Counter Test',
                'branch_id' => $this->branch->branch_id,
                'sales_channel' => 'GROCERY',
                'is_active' => true,
            ]);
        }

        $sale = RetailSale::create([
            'receipt_no' => 'GRC-REC-999',
            'branch_id' => $this->branch->branch_id,
            'counter_id' => $groceryCounter->counter_id,
            'user_id' => $this->cashier->user_id,
            'cashier_shift_id' => $currentShift?->shift_id ?? 1,
            'sale_channel' => 'GROCERY',
            'subtotal' => 10.000,
            'vat_total' => 0.500,
            'grand_total' => 10.500,
            'paid_amount' => 10.500,
            'change_given' => 0.000,
            'payment_status' => 'PAID',
            'payment_method' => 'CASH',
        ]);

        $receipt = $this->actingAs($this->cashier)->get(route('grocery.receipt', ['sale' => $sale->id]));
        $receipt->assertStatus(200);
        $receipt->assertSee(route('grocery.terminal'));
        $receipt->assertSee('&larr; Grocery Terminal', false);
        $receipt->assertSee(route('grocery.sales.invoice', $sale->id));
    }

    public function test_pos_product_search_payload_includes_carton_display_code(): void
    {
        $response = $this->actingAs($this->cashier)->getJson(route('pos.products.search', ['q' => 'Lager']));
        $response->assertStatus(200);

        $data = $response->json();
        $this->assertNotEmpty($data);
        $item = collect($data)->firstWhere('sku', 'SKU-CARTON-TEST');
        $this->assertNotNull($item);
        $this->assertTrue($item['has_carton']);
        $this->assertEquals(24, $item['carton_factor']);
        $this->assertArrayHasKey('carton_display_code', $item);
        // Base UOM is CAN (beverage), so POS deliberately shows the carton as CAS.
        $this->assertEquals('CAS', $item['carton_display_code']);
    }
}
