<?php

declare(strict_types=1);

use App\Livewire\MasterData\LookupMasterManagement;
use App\Livewire\MasterData\ProductManagement;
use App\Livewire\MasterData\SupplierManagement;
use App\Livewire\Sales\Wholesale\QuotationManagement;
use App\Livewire\System\FacilityTypeManagement;
use App\Livewire\System\UserManagement;
use App\Livewire\WarehouseInventory\DutyPaidConversionManagement;
use App\Livewire\WarehouseInventory\StockBatches;
use App\Livewire\WarehouseInventory\StockOnHand;
use App\Models\Branch;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\FacilityType;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WholesaleQuotation;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $this->actingAs($this->admin);
});

test('product categories edit saves without timestamp error (#12)', function () {
    $category = ProductCategory::firstOrFail();

    Livewire::actingAs($this->admin)
        ->test(LookupMasterManagement::class)
        ->set('activeMasterType', 'categories')
        ->call('openEditModal', $category->category_id)
        ->set('form.name', 'Updated Category QA')
        ->call('save')
        ->assertHasNoErrors();

    expect($category->fresh()->category_name)->toBe('Updated Category QA');
});

test('stock on hand page loads with 200 (#29)', function () {
    $this->get(route('warehouse-inventory.stock'))
        ->assertStatus(200);

    Livewire::actingAs($this->admin)
        ->test(StockOnHand::class)
        ->assertStatus(200);
});

test('duty paid conversions lists bonded batches with details (#30)', function () {
    $bondedWh = Warehouse::where('warehouse_type', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->firstOrFail();

    $product = Product::firstOrFail();
    $batch = StockBatch::create([
        'batch_number' => 'BATCH-QA-BOND-30',
        'product_id' => $product->product_id,
        'expiry_date' => '2029-06-30',
        'duty_status' => 'DUTY_FREE_BONDED',
    ]);

    app(StockLedgerService::class)->recordIntake(
        warehouseId: (int) $bondedWh->warehouse_id,
        productId: (int) $product->product_id,
        batchId: (int) $batch->batch_id,
        quantity: 25
    );

    Livewire::actingAs($this->admin)
        ->test(DutyPaidConversionManagement::class)
        ->call('openCreateModal')
        ->set('bonded_warehouse_id', (string) $bondedWh->warehouse_id)
        ->assertViewHas('availableBatches', function ($batches) use ($batch) {
            return collect($batches)->contains('batch_id', $batch->batch_id);
        })
        ->assertSee('BATCH-QA-BOND-30')
        ->assertSee($product->product_name);
});

test('facility types list is ordered by sort order ascending with name tie-break (#17)', function () {
    FacilityType::create([
        'type_code' => 'QA_Z_SECOND',
        'type_name' => 'Zeta Second',
        'applies_to' => 'BRANCH',
        'is_system' => false,
        'is_active' => true,
        'sort_order' => 2,
    ]);

    FacilityType::create([
        'type_code' => 'QA_A_FIRST',
        'type_name' => 'Alpha First',
        'applies_to' => 'BRANCH',
        'is_system' => false,
        'is_active' => true,
        'sort_order' => 1,
    ]);

    FacilityType::create([
        'type_code' => 'QA_B_FIRST',
        'type_name' => 'Beta First',
        'applies_to' => 'BRANCH',
        'is_system' => false,
        'is_active' => true,
        'sort_order' => 1,
    ]);

    Livewire::actingAs($this->admin)
        ->test(FacilityTypeManagement::class)
        ->set('search', 'First')
        ->assertViewHas('facilityTypes', function ($types) {
            $codes = $types->pluck('type_code')->values()->all();
            return $codes === ['QA_A_FIRST', 'QA_B_FIRST'];
        })
        ->set('search', 'QA_')
        ->assertViewHas('facilityTypes', function ($types) {
            $codes = $types->pluck('type_code')->values()->all();
            return $codes === ['QA_A_FIRST', 'QA_B_FIRST', 'QA_Z_SECOND'];
        });
});

test('retail and grocery terminal new sale reset controls render without error (#22)', function () {
    $branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $branch->update(['branch_type' => 'MIXED']);

    $retailWarehouse = Warehouse::where('branch_id', $branch->branch_id)
        ->where('is_active', true)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->whereIn('sales_channel', ['RETAIL', 'ALL'])
        ->firstOrFail();

    $groceryWarehouse = Warehouse::where('branch_id', $branch->branch_id)
        ->where('is_active', true)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->whereIn('sales_channel', ['GROCERY', 'ALL'])
        ->first() ?? Warehouse::create([
            'company_id' => $branch->company_id,
            'branch_id' => $branch->branch_id,
            'warehouse_code' => 'WH-QA-GROC',
            'warehouse_name' => 'QA Grocery Warehouse',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'GROCERY',
            'is_active' => true,
        ]);

    $retailCounter = Counter::create([
        'branch_id' => $branch->branch_id,
        'warehouse_id' => $retailWarehouse->warehouse_id,
        'counter_code' => 'CTR-QA-RET',
        'counter_name' => 'QA Retail Counter',
        'sales_channel' => 'RETAIL',
        'is_active' => true,
    ]);

    $groceryCounter = Counter::create([
        'branch_id' => $branch->branch_id,
        'warehouse_id' => $groceryWarehouse->warehouse_id,
        'counter_code' => 'CTR-QA-GRC',
        'counter_name' => 'QA Grocery Counter',
        'sales_channel' => 'GROCERY',
        'is_active' => true,
    ]);

    $shiftService = app(ShiftService::class);
    $shiftService->open($this->admin, (int) $retailCounter->counter_id, 50.000);

    $this->actingAs($this->admin)
        ->get(route('pos.terminal'))
        ->assertStatus(200)
        ->assertSee('clearCart()', false);

    $superRole = Role::where('role_name', 'Super Admin')->firstOrFail();
    $groceryCashier = User::create([
        'username' => 'qa_grocery_cashier',
        'full_name' => 'QA Grocery Cashier',
        'email' => 'qa.grocery@rmsc.om',
        'password_hash' => Hash::make('password123'),
        'default_branch_id' => $branch->branch_id,
        'preferred_language' => 'EN',
        'is_active' => true,
    ]);
    $groceryCashier->roles()->sync([$superRole->role_id]);
    $groceryCashier->load('roles.permissions');

    $shiftService->open($groceryCashier, (int) $groceryCounter->counter_id, 50.000);

    $this->actingAs($groceryCashier)
        ->get(route('grocery.terminal'))
        ->assertStatus(200)
        ->assertSee('clearCart()', false);
});

test('supplier duplicate license number and invalid currency code are rejected (#25, #27)', function () {
    $existing = Supplier::create([
        'supplier_code' => 'SUP-QA-01',
        'supplier_name' => 'QA Existing Supplier',
        'country' => 'Oman',
        'currency_code' => 'OMR',
        'payment_terms_days' => 30,
        'import_license_no' => 'LIC-QA-UNIQUE-01',
        'is_active' => true,
    ]);

    // Duplicate license rejected on create
    Livewire::actingAs($this->admin)
        ->test(SupplierManagement::class)
        ->call('openCreateModal')
        ->set('supplier_name', 'QA Duplicate License Co')
        ->set('country', 'Oman')
        ->set('currency_code', 'OMR')
        ->set('import_license_no', 'LIC-QA-UNIQUE-01')
        ->call('saveSupplier')
        ->assertHasErrors(['import_license_no']);

    // Editing same supplier with its own license succeeds
    Livewire::actingAs($this->admin)
        ->test(SupplierManagement::class)
        ->call('editSupplier', $existing->supplier_id)
        ->set('supplier_name', 'QA Existing Supplier Updated')
        ->call('saveSupplier')
        ->assertHasNoErrors();

    // Manually typed invalid currency code rejected
    Livewire::actingAs($this->admin)
        ->test(SupplierManagement::class)
        ->call('openCreateModal')
        ->set('supplier_name', 'QA Invalid Currency Co')
        ->set('country', 'Oman')
        ->set('currency_code', 'XYZ')
        ->set('import_license_no', '')
        ->call('saveSupplier')
        ->assertHasErrors(['currency_code']);

    // Multiple suppliers with empty/null license succeed
    Livewire::actingAs($this->admin)
        ->test(SupplierManagement::class)
        ->call('openCreateModal')
        ->set('supplier_name', 'QA No License One')
        ->set('country', 'Oman')
        ->set('currency_code', 'OMR')
        ->set('import_license_no', '')
        ->call('saveSupplier')
        ->assertHasNoErrors();

    Livewire::actingAs($this->admin)
        ->test(SupplierManagement::class)
        ->call('openCreateModal')
        ->set('supplier_name', 'QA No License Two')
        ->set('country', 'Oman')
        ->set('currency_code', 'OMR')
        ->set('import_license_no', '')
        ->call('saveSupplier')
        ->assertHasNoErrors();
});

test('quotation line quantity above available stock is rejected (#24)', function () {
    $branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $warehouse = Warehouse::where('branch_id', $branch->branch_id)
        ->where('is_active', true)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->firstOrFail();

    $uom = Uom::where('uom_code', 'PCS')->firstOrFail();
    $category = ProductCategory::firstOrFail();

    $product = Product::create([
        'sku_code' => 'SKU-QA-STOCK-CAP',
        'product_name' => 'QA Limited Stock Product',
        'category_id' => $category->category_id,
        'base_uom_id' => $uom->uom_id,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    ProductPricingTier::create([
        'product_id' => $product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 5.000,
        'effective_from' => '2026-01-01',
    ]);

    $batch = StockBatch::create([
        'batch_number' => 'BATCH-QA-CAP-10',
        'product_id' => $product->product_id,
        'expiry_date' => '2029-01-01',
        'duty_status' => 'DUTY_PAID',
    ]);

    app(StockLedgerService::class)->recordIntake(
        warehouseId: (int) $warehouse->warehouse_id,
        productId: (int) $product->product_id,
        batchId: (int) $batch->batch_id,
        quantity: 10
    );

    $customer = Customer::create([
        'customer_code' => 'CUST-QA-CAP',
        'customer_name' => 'QA Wholesale Buyer',
        'customer_segment' => 'HORECA',
        'is_active' => true,
    ]);

    $beforeCount = WholesaleQuotation::count();

    $comp = Livewire::actingAs($this->admin)
        ->test(QuotationManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', $customer->customer_id)
        ->set('branch_id', $branch->branch_id)
        ->set('items.0.product_id', $product->product_id)
        ->assertSet('items.0.available_stock', 10.0)
        ->set('items.0.entered_quantity', 11)
        ->assertHasErrors(['items.0.entered_quantity'])
        ->call('saveQuotation')
        ->assertHasErrors(['items.0.entered_quantity']);

    expect(WholesaleQuotation::count())->toBe($beforeCount);

    $comp->set('items.0.entered_quantity', 10)
        ->call('saveQuotation')
        ->assertHasNoErrors();

    expect(WholesaleQuotation::count())->toBe($beforeCount + 1);
});

test('product add with opening stock validates and saves through stock batch and ledger (#28)', function () {
    $category = ProductCategory::firstOrFail();
    $uom = Uom::where('uom_code', 'PCS')->firstOrFail();

    // Negative opening stock is rejected
    Livewire::actingAs($this->admin)
        ->test(ProductManagement::class)
        ->call('openCreateModal')
        ->set('sku_code', 'SKU-QA-OPEN-NEG')
        ->set('product_name', 'QA Invalid Opening Stock')
        ->set('cat_id', (string) $category->category_id)
        ->set('base_uom_id', (string) $uom->uom_id)
        ->set('opening_stock', -5)
        ->call('saveProduct')
        ->assertHasErrors(['opening_stock']);

    // Valid opening stock saves batch, warehouse_stock, and stock_ledger
    Livewire::actingAs($this->admin)
        ->test(ProductManagement::class)
        ->call('openCreateModal')
        ->set('sku_code', 'SKU-QA-OPEN-25')
        ->set('product_name', 'QA Valid Opening Stock')
        ->set('cat_id', (string) $category->category_id)
        ->set('base_uom_id', (string) $uom->uom_id)
        ->set('opening_stock', 25)
        ->call('saveProduct')
        ->assertHasNoErrors();

    $product = Product::where('sku_code', 'SKU-QA-OPEN-25')->firstOrFail();
    $batch = StockBatch::where('product_id', $product->product_id)
        ->where('batch_number', 'OPEN-SKU-QA-OPEN-25')
        ->firstOrFail();

    expect((float) WarehouseStock::where('batch_id', $batch->batch_id)->value('quantity_on_hand'))->toBe(25.0);
    expect(StockLedger::where('batch_id', $batch->batch_id)->where('movement_type', 'OPENING_BALANCE')->exists())->toBeTrue();
});

test('users and staff enforces single role selection (#8)', function () {
    $role = Role::firstOrFail();

    // Missing role is rejected
    Livewire::actingAs($this->admin)
        ->test(UserManagement::class)
        ->call('create')
        ->set('username', 'qa_no_role_user')
        ->set('full_name', 'QA No Role User')
        ->set('password', 'secret123')
        ->set('selectedRoleId', null)
        ->call('save')
        ->assertHasErrors(['selectedRoleId']);

    // Valid single role saves cleanly
    Livewire::actingAs($this->admin)
        ->test(UserManagement::class)
        ->call('create')
        ->set('username', 'qa_single_role_user')
        ->set('full_name', 'QA Single Role User')
        ->set('password', 'secret123')
        ->set('selectedRoleId', $role->role_id)
        ->call('save')
        ->assertHasNoErrors();

    $created = User::where('username', 'qa_single_role_user')->with('roles')->firstOrFail();
    expect($created->roles)->toHaveCount(1)
        ->and($created->roles->first()->role_id)->toBe($role->role_id);
});

test('batches delete is blocked when batch has movements and allowed otherwise (#16)', function () {
    $product = Product::firstOrFail();
    $warehouse = Warehouse::where('is_active', true)->firstOrFail();

    $batchWithMovement = StockBatch::create([
        'batch_number' => 'BATCH-QA-MOV-16',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
    ]);

    app(StockLedgerService::class)->recordIntake(
        warehouseId: (int) $warehouse->warehouse_id,
        productId: (int) $product->product_id,
        batchId: (int) $batchWithMovement->batch_id,
        quantity: 5
    );

    Livewire::actingAs($this->admin)
        ->test(StockBatches::class)
        ->call('confirmDeleteBatch', $batchWithMovement->batch_id)
        ->call('executeDeleteBatch')
        ->assertDispatched('notify', type: 'error');

    expect(StockBatch::where('batch_id', $batchWithMovement->batch_id)->exists())->toBeTrue();

    $emptyBatch = StockBatch::create([
        'batch_number' => 'BATCH-QA-FREE-16',
        'product_id' => $product->product_id,
        'duty_status' => 'DUTY_PAID',
    ]);

    Livewire::actingAs($this->admin)
        ->test(StockBatches::class)
        ->call('confirmDeleteBatch', $emptyBatch->batch_id)
        ->call('executeDeleteBatch')
        ->assertDispatched('notify', type: 'success');

    expect(StockBatch::where('batch_id', $emptyBatch->batch_id)->exists())->toBeFalse();
});
