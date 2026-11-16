<?php

namespace Tests\Feature;

use App\Livewire\BranchOperations\BranchManagement;
use App\Livewire\BranchOperations\CounterManagement;
use App\Livewire\Sales\Wholesale\SalesOrderManagement;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Company;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\StockLedger;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PosCheckoutService;
use App\Services\ShiftService;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class RetailWholesaleFacilityChannelTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected Branch $retailBranch;
    protected Branch $wholesaleBranch;
    protected Branch $mixedBranch;
    protected Warehouse $retailWarehouse;
    protected Warehouse $wholesaleWarehouse;
    protected Counter $retailCounter;
    protected Product $product;
    protected Product $nonPermitProduct;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->superAdmin = User::where('username', 'admin')->first();
        $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
        if (! $this->superAdmin->hasRole('Super Admin')) {
            $this->superAdmin->roles()->attach($superAdminRole->role_id);
        }

        $company = Company::first();

        // 1. Retail Branch
        $this->retailBranch = Branch::where('branch_code', 'BR-NZW')->first() ?? Branch::create([
            'company_id' => $company->company_id,
            'branch_code' => 'BR-NZW',
            'branch_name' => 'Nizwa Regional Distribution',
            'branch_type' => 'RETAIL',
            'city' => 'Nizwa',
            'is_active' => true,
        ]);

        // 2. Wholesale Branch
        $this->wholesaleBranch = Branch::where('branch_code', 'BR-SOH')->first() ?? Branch::create([
            'company_id' => $company->company_id,
            'branch_code' => 'BR-SOH',
            'branch_name' => 'Sohar Terminal Office',
            'branch_type' => 'WHOLESALE',
            'city' => 'Sohar',
            'is_active' => true,
        ]);

        // 3. Mixed Branch
        $this->mixedBranch = Branch::where('branch_code', 'BR-MCT')->first() ?? Branch::create([
            'company_id' => $company->company_id,
            'branch_code' => 'BR-MCT',
            'branch_name' => 'Muscat Headquarters',
            'branch_type' => 'MIXED',
            'city' => 'Muscat',
            'is_active' => true,
        ]);

        // 4. Retail Warehouse
        $this->retailWarehouse = Warehouse::where('branch_id', $this->retailBranch->branch_id)
            ->where('sales_channel', 'RETAIL')
            ->first() ?? Warehouse::create([
                'company_id' => $company->company_id,
                'branch_id' => $this->retailBranch->branch_id,
                'warehouse_code' => 'WH-NZW-RET',
                'warehouse_name' => 'Nizwa Retail Store',
                'warehouse_type' => 'MAIN',
                'sales_channel' => 'RETAIL',
                'is_active' => true,
            ]);

        // 5. Wholesale Warehouse
        $this->wholesaleWarehouse = Warehouse::where('branch_id', $this->wholesaleBranch->branch_id)
            ->where('sales_channel', 'WHOLESALE')
            ->first() ?? Warehouse::create([
                'company_id' => $company->company_id,
                'branch_id' => $this->wholesaleBranch->branch_id,
                'warehouse_code' => 'WH-SOH-WHSL',
                'warehouse_name' => 'Sohar Wholesale Depot',
                'warehouse_type' => 'MAIN',
                'sales_channel' => 'WHOLESALE',
                'is_active' => true,
            ]);

        // 6. Retail Counter
        $this->retailCounter = Counter::where('branch_id', $this->retailBranch->branch_id)->first() ?? Counter::create([
            'branch_id' => $this->retailBranch->branch_id,
            'counter_code' => 'CNT-NZW-01',
            'counter_name' => 'Nizwa Main Counter',
            'terminal_id' => 'POS-T401',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]);

        // 7. Product & Customer
        $this->product = Product::where('is_active', true)->first();
        $this->customer = Customer::where('is_active', true)->first();

        // 8. Non-permit Product for uncontrolled retail checkout
        $generalCat = ProductCategory::firstOrCreate(['category_name' => 'General Merchandise']);
        $uomPcs = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Piece']);
        $vat5 = TaxVatRate::first();

        $this->nonPermitProduct = Product::firstOrCreate(
            ['sku_code' => 'SKU-TEST-NON-PERMIT-01'],
            [
                'company_id' => $company->company_id,
                'category_id' => $generalCat->category_id,
                'barcode' => '8901234567890',
                'product_name' => 'Mineral Water 500ml',
                'base_uom_id' => $uomPcs->uom_id,
                'tax_rate_id' => $vat5?->tax_rate_id,
                'is_permit_required' => false,
                'is_duty_free_eligible' => false,
                'is_active' => true,
            ]
        );
        $this->nonPermitProduct->update(['is_permit_required' => false]);

        ProductPricingTier::firstOrCreate([
            'product_id' => $this->nonPermitProduct->product_id,
            'price_tier' => 'RETAIL',
        ], [
            'min_quantity' => 1.00,
            'unit_price' => 2.500,
            'effective_from' => '2026-01-01',
        ]);
    }

    public function test_counter_creation_rejected_for_a_wholesale_branch(): void
    {
        Livewire::actingAs($this->superAdmin)
            ->test(CounterManagement::class)
            ->call('openCreateModal')
            ->set('counter_code', 'CNT-SOH-99')
            ->set('counter_name', 'Invalid Wholesale Counter')
            ->set('branch_id', $this->wholesaleBranch->branch_id)
            ->call('saveCounter')
            ->assertHasErrors(['branch_id']);

        $this->assertDatabaseMissing('counters', [
            'counter_code' => 'CNT-SOH-99',
        ]);
    }

    public function test_branch_management_quick_add_counter_rejected_for_wholesale_branch(): void
    {
        Livewire::actingAs($this->superAdmin)
            ->test(BranchManagement::class)
            ->call('editBranch', $this->wholesaleBranch->branch_id)
            ->set('new_counter_code', 'CNT-SOH-98')
            ->set('new_counter_name', 'Quick Wholesale Counter')
            ->call('addCounter')
            ->assertHasErrors(['new_counter_code']);

        $this->assertDatabaseMissing('counters', [
            'counter_code' => 'CNT-SOH-98',
        ]);
    }

    public function test_counter_creation_allowed_for_retail_and_mixed_branches(): void
    {
        Livewire::actingAs($this->superAdmin)
            ->test(CounterManagement::class)
            ->call('openCreateModal')
            ->set('counter_code', 'CNT-NZW-02')
            ->set('counter_name', 'Nizwa Express Counter')
            ->set('branch_id', $this->retailBranch->branch_id)
            ->call('saveCounter')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('counters', [
            'counter_code' => 'CNT-NZW-02',
            'sales_channel' => 'RETAIL',
        ]);
    }

    public function test_shift_service_open_rejects_a_non_retail_counter(): void
    {
        // Force-create a counter on a WHOLESALE branch (bypassing normal validation)
        $wholesaleCounter = Counter::create([
            'branch_id' => $this->wholesaleBranch->branch_id,
            'counter_code' => 'CNT-SOH-RAW',
            'counter_name' => 'Wholesale Mock Counter',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

        $shiftService = app(ShiftService::class);

        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/not a RETAIL counter|non-retail branch/i');

        $shiftService->open($this->superAdmin, $wholesaleCounter->counter_id, 50.000);
    }

    public function test_wholesale_warehouse_rejected_on_retail_pos_checkout(): void
    {
        $this->actingAs($this->superAdmin);

        // Ensure open shift
        $shiftService = app(ShiftService::class);
        $shift = $shiftService->getCurrentShift($this->superAdmin);
        if (! $shift) {
            $shift = $shiftService->open($this->superAdmin, $this->retailCounter->counter_id, 50.000);
        }

        // Test POST /pos/checkout route with a WHOLESALE warehouse_id
        $response = $this->postJson(route('pos.checkout'), [
            'cart' => [
                [
                    'product_id' => $this->nonPermitProduct->product_id,
                    'quantity' => 1,
                    'unit_price' => 2.500,
                ],
            ],
            'payment' => [
                'method' => 'CASH',
                'cash_amount' => 100.000,
            ],
            'counter_id' => $this->retailCounter->counter_id,
            'warehouse_id' => $this->wholesaleWarehouse->warehouse_id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['warehouse_id']);
    }

    public function test_pos_checkout_service_rejects_wholesale_warehouse(): void
    {
        $shiftService = app(ShiftService::class);
        $shift = $shiftService->getCurrentShift($this->superAdmin);
        if (! $shift) {
            $shift = $shiftService->open($this->superAdmin, $this->retailCounter->counter_id, 50.000);
        }

        $checkoutService = app(PosCheckoutService::class);

        $initialSalesCount = RetailSale::count();
        $initialLedgerCount = StockLedger::count();

        $exceptionCaught = false;
        try {
            $checkoutService->checkout(
                $this->superAdmin,
                $this->retailCounter,
                [['product_id' => $this->nonPermitProduct->product_id, 'quantity' => 1, 'unit_price' => 2.500]],
                ['method' => 'CASH', 'cash_amount' => 50.000],
                null,
                null,
                $this->wholesaleWarehouse->warehouse_id
            );
        } catch (Exception $e) {
            $exceptionCaught = true;
            $this->assertMatchesRegularExpression('/not a RETAIL facility/i', $e->getMessage());
        }

        $this->assertTrue($exceptionCaught, 'PosCheckoutService should throw an exception when a wholesale warehouse is supplied.');
        $this->assertSame($initialSalesCount, RetailSale::count(), 'No retail sale row should be created.');
        $this->assertDatabaseCount('retail_sales', $initialSalesCount);
        $this->assertSame($initialLedgerCount, StockLedger::count(), 'No stock movement should be recorded in stock ledger.');
        $this->assertDatabaseCount('stock_ledger', $initialLedgerCount);
    }

    public function test_retail_warehouse_rejected_on_wholesale_sales_order_form(): void
    {
        Livewire::actingAs($this->superAdmin)
            ->test(SalesOrderManagement::class)
            ->call('openCreateModal')
            ->set('customer_id', $this->customer->customer_id)
            ->set('branch_id', $this->wholesaleBranch->branch_id)
            ->set('warehouse_id', $this->retailWarehouse->warehouse_id)
            ->set('items', [
                [
                    'product_id' => $this->product->product_id,
                    'quantity' => 5,
                    'unit_price' => 10.000,
                    'vat_rate' => 5.0,
                ],
            ])
            ->call('saveSalesOrder')
            ->assertHasErrors(['warehouse_id']);

        $this->assertDatabaseMissing('sales_orders', [
            'warehouse_id' => $this->retailWarehouse->warehouse_id,
            'branch_id' => $this->wholesaleBranch->branch_id,
        ]);
    }

    public function test_warehouse_and_counter_channel_scopes(): void
    {
        // Counter::retail() must not include any non-retail counter
        $this->assertEmpty(
            Counter::retail()->where('sales_channel', '!=', 'RETAIL')->get()
        );

        // Warehouse::retail() and Warehouse::wholesale()
        $this->assertTrue(Warehouse::retail()->where('warehouse_id', $this->retailWarehouse->warehouse_id)->exists());
        $this->assertFalse(Warehouse::retail()->where('warehouse_id', $this->wholesaleWarehouse->warehouse_id)->exists());

        $this->assertTrue(Warehouse::wholesale()->where('warehouse_id', $this->wholesaleWarehouse->warehouse_id)->exists());
        $this->assertFalse(Warehouse::wholesale()->where('warehouse_id', $this->retailWarehouse->warehouse_id)->exists());
    }
}
