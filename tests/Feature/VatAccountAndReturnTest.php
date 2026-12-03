<?php

declare(strict_types=1);

use App\Livewire\Finance\VatReturnReport;
use App\Livewire\MasterData\TaxVatManagement;
use App\Models\AccountType;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\TaxAccountMapping;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DeliveryNoteService;
use App\Services\FinancePostingService;
use App\Services\InvoiceService;
use App\Services\JournalService;
use App\Services\PosCheckoutService;
use App\Services\SalesOrderService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use App\Services\TaxPostingService;
use App\Services\VatAccountResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-03 10:00:00');
    config(['finance.auto_post' => true]);

    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    $cashierRole = Role::firstOrCreate(['role_name' => 'Cashier']);
    foreach ([$superAdminRole, $cashierRole] as $role) {
        if (! $this->admin->hasRole($role->role_name)) {
            $this->admin->roles()->attach($role->role_id);
        }
    }
    $this->admin->load('roles.permissions');

    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->branch->update(['branch_type' => 'MIXED', 'is_active' => true]);

    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->first()
        ?? Warehouse::create([
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_code' => 'WH-VAT-DOM',
            'warehouse_name' => 'Muscat VAT Domestic Warehouse',
            'warehouse_type' => 'DISTRIBUTION_CENTER',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $this->retailCounter = Counter::where('branch_id', $this->branch->branch_id)
        ->where('sales_channel', 'RETAIL')
        ->where('is_active', true)
        ->firstOrFail();

    $this->uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $this->category = ProductCategory::firstOrCreate(
        ['category_code' => 'CAT-VAT-TEST'],
        ['category_name' => 'VAT Test Beverages', 'is_active' => true]
    );

    $this->vatStd = TaxVatRate::where('tax_code', 'VAT-STD')->firstOrFail();
    $this->vatZero = TaxVatRate::where('tax_code', 'VAT-ZERO')->firstOrFail();

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

test('TaxVatManagement validates active posting accounts and VatAccountResolver resolves rate-specific, default, and null for zero-rated', function () {
    $liabilityType = AccountType::where('type_code', 'LIABILITY')->firstOrFail();
    $assetType = AccountType::where('type_code', 'ASSET')->firstOrFail();
    $liabilityHeader = ChartOfAccount::where('account_code', '2100')->firstOrFail();
    $assetHeader = ChartOfAccount::where('account_code', '1100')->firstOrFail();

    $customOutputVat = ChartOfAccount::create([
        'account_code' => '2125',
        'account_name' => 'Special Rate Output VAT',
        'account_type_id' => $liabilityType->account_type_id,
        'parent_account_id' => $liabilityHeader->account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    $customInputVat = ChartOfAccount::create([
        'account_code' => '1155',
        'account_name' => 'Special Rate Input VAT',
        'account_type_id' => $assetType->account_type_id,
        'parent_account_id' => $assetHeader->account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    $inactiveAcc = ChartOfAccount::create([
        'account_code' => '2129',
        'account_name' => 'Inactive VAT Account',
        'account_type_id' => $liabilityType->account_type_id,
        'parent_account_id' => $liabilityHeader->account_id,
        'is_group' => false,
        'is_active' => false,
        'is_system' => false,
    ]);

    // Group/header account and inactive account must fail validation in TaxVatManagement
    Livewire::actingAs($this->admin)
        ->test(TaxVatManagement::class)
        ->call('openCreateModal')
        ->set('tax_name', 'Bad VAT 10%')
        ->set('tax_code', 'VAT10-BAD')
        ->set('tax_type', 'STANDARD')
        ->set('rate_percent', 10)
        ->set('output_account_id', (string) $liabilityHeader->account_id)
        ->set('input_account_id', (string) $inactiveAcc->account_id)
        ->call('saveTax')
        ->assertHasErrors(['output_account_id', 'input_account_id']);

    // Saving a new rate with custom active posting accounts persists and renders in the table list
    Livewire::actingAs($this->admin)
        ->test(TaxVatManagement::class)
        ->call('openCreateModal')
        ->set('tax_name', 'Luxury VAT 10%')
        ->set('tax_code', 'VAT10')
        ->set('tax_type', 'STANDARD')
        ->set('rate_percent', 10)
        ->set('output_account_id', (string) $customOutputVat->account_id)
        ->set('input_account_id', (string) $customInputVat->account_id)
        ->call('saveTax')
        ->assertHasNoErrors()
        ->assertSee('2125')
        ->assertSee('1155');

    // Rate without specific accounts falls back to default VAT mapping (2120 Output / 1150 Input)
    Livewire::actingAs($this->admin)
        ->test(TaxVatManagement::class)
        ->call('openCreateModal')
        ->set('tax_name', 'Fallback VAT 8%')
        ->set('tax_code', 'VAT8')
        ->set('tax_type', 'STANDARD')
        ->set('rate_percent', 8)
        ->call('saveTax')
        ->assertHasNoErrors();

    $customRate = TaxVatRate::where('tax_code', 'VAT10')->firstOrFail();
    $fallbackRate = TaxVatRate::where('tax_code', 'VAT8')->firstOrFail();
    $resolver = app(VatAccountResolver::class);

    expect($resolver->output($customRate)?->account_id)->toBe($customOutputVat->account_id)
        ->and($resolver->input($customRate)?->account_id)->toBe($customInputVat->account_id)
        ->and($resolver->output($fallbackRate)?->account_id)->toBe($this->accounts['2120'])
        ->and($resolver->input($fallbackRate)?->account_id)->toBe($this->accounts['1150'])
        ->and($resolver->output($this->vatStd)?->account_id)->toBe($this->accounts['2120'])
        ->and($resolver->input($this->vatStd)?->account_id)->toBe($this->accounts['1150'])
        ->and($resolver->output($this->vatZero))->toBeNull()
        ->and($resolver->input($this->vatZero))->toBeNull();
});

test('auto-posting uses rate-specific VAT account when set, default when not, and no VAT line for zero-rated', function () {
    $liabilityType = AccountType::where('type_code', 'LIABILITY')->firstOrFail();
    $liabilityHeader = ChartOfAccount::where('account_code', '2100')->firstOrFail();
    $customOutputVat = ChartOfAccount::create([
        'account_code' => '2126',
        'account_name' => 'Wholesale Special VAT 10%',
        'account_type_id' => $liabilityType->account_type_id,
        'parent_account_id' => $liabilityHeader->account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    $vat10 = TaxVatRate::create([
        'tax_name' => 'Special VAT 10%',
        'tax_code' => 'VAT-SPEC-10',
        'tax_type' => 'STANDARD',
        'rate_percent' => 10.000,
        'output_account_id' => $customOutputVat->account_id,
        'effective_from' => '2026-01-01',
        'is_active' => true,
    ]);

    $productStd = Product::create([
        'sku_code' => 'SKU-VAT-STD',
        'product_name' => 'Standard Taxable Item',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->vatStd->tax_rate_id,
        'selling_price' => 20.000,
        'is_permit_required' => false,
        'is_stock_item' => true,
        'is_active' => true,
    ]);
    $productCustom = Product::create([
        'sku_code' => 'SKU-VAT-10',
        'product_name' => 'Custom VAT 10% Item',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $vat10->tax_rate_id,
        'selling_price' => 100.000,
        'is_permit_required' => false,
        'is_stock_item' => true,
        'is_active' => true,
    ]);
    $productZero = Product::create([
        'sku_code' => 'SKU-VAT-ZERO',
        'product_name' => 'Zero Rated Water',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->vatZero->tax_rate_id,
        'selling_price' => 10.000,
        'is_permit_required' => false,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    ProductPricingTier::create(['product_id' => $productStd->product_id, 'price_tier' => 'WHOLESALE', 'min_quantity' => 1, 'unit_price' => 20.000, 'effective_from' => '2026-01-01']);
    ProductPricingTier::create(['product_id' => $productCustom->product_id, 'price_tier' => 'WHOLESALE', 'min_quantity' => 1, 'unit_price' => 100.000, 'effective_from' => '2026-01-01']);
    ProductPricingTier::create(['product_id' => $productZero->product_id, 'price_tier' => 'WHOLESALE', 'min_quantity' => 1, 'unit_price' => 10.000, 'effective_from' => '2026-01-01']);

    $stockLedger = app(StockLedgerService::class);
    foreach ([$productStd, $productCustom, $productZero] as $idx => $p) {
        $batch = StockBatch::create([
            'batch_number' => 'VAT-BATCH-' . ($idx + 1),
            'product_id' => $p->product_id,
            'duty_status' => 'DUTY_PAID',
            'expiry_date' => '2028-12-31',
        ]);
        $stockLedger->recordIntake($this->warehouse->warehouse_id, $p->product_id, $batch->batch_id, 100);
    }

    $customer = Customer::create([
        'customer_code' => 'CUST-VAT-TEST',
        'customer_name' => 'Oman VAT Customer LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invService = app(InvoiceService::class);

    // 1. Default 5% invoice -> credits default Output VAT 2120 (unchanged behavior)
    $soStd = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [
        ['product_id' => $productStd->product_id, 'quantity' => 5, 'unit_price' => 20.000, 'vat_rate' => 5.00],
    ], $this->admin);
    $soService->confirm($soStd, $this->admin);
    $dnStd = $dnService->createAndDispatch($soStd->fresh(), [
        ['order_item_id' => $soStd->items->first()->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-V1', 'driver_name' => 'Ali'], $this->admin);
    $invStd = $invService->postFromDeliveryNote($dnStd, $this->admin);

    $jvStd = JournalEntry::with('lines')->where('source_type', 'SALES_INVOICE')->where('source_id', $invStd->invoice_id)->where('status', 'POSTED')->firstOrFail();
    expect((float) $jvStd->lines->firstWhere('account_id', $this->accounts['2120'])?->credit)->toBe(5.000)
        ->and($jvStd->lines->firstWhere('account_id', $customOutputVat->account_id))->toBeNull();

    // 2. Rate-specific 10% invoice -> credits custom 2126 Output VAT
    $so10 = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [
        ['product_id' => $productCustom->product_id, 'quantity' => 1, 'unit_price' => 100.000, 'vat_rate' => 10.00],
    ], $this->admin);
    $soService->confirm($so10, $this->admin);
    $dn10 = $dnService->createAndDispatch($so10->fresh(), [
        ['order_item_id' => $so10->items->first()->item_id, 'quantity' => 1],
    ], ['vehicle_no' => 'OM-V2', 'driver_name' => 'Ali'], $this->admin);
    $inv10 = $invService->postFromDeliveryNote($dn10, $this->admin);

    $jv10 = JournalEntry::with('lines')->where('source_type', 'SALES_INVOICE')->where('source_id', $inv10->invoice_id)->where('status', 'POSTED')->firstOrFail();
    expect((float) $jv10->lines->firstWhere('account_id', $customOutputVat->account_id)?->credit)->toBe(10.000)
        ->and($jv10->lines->firstWhere('account_id', $this->accounts['2120']))->toBeNull();

    // 3. Zero-rated invoice -> no VAT ledger line posted (credits 4110 Sales only)
    $soZero = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [
        ['product_id' => $productZero->product_id, 'quantity' => 3, 'unit_price' => 10.000, 'vat_rate' => 0.00],
    ], $this->admin);
    $soService->confirm($soZero, $this->admin);
    $dnZero = $dnService->createAndDispatch($soZero->fresh(), [
        ['order_item_id' => $soZero->items->first()->item_id, 'quantity' => 3],
    ], ['vehicle_no' => 'OM-V3', 'driver_name' => 'Ali'], $this->admin);
    $invZero = $invService->postFromDeliveryNote($dnZero, $this->admin);

    $jvZero = JournalEntry::with('lines')->where('source_type', 'SALES_INVOICE')->where('source_id', $invZero->invoice_id)->where('status', 'POSTED')->firstOrFail();
    expect($jvZero->lines->firstWhere('account_id', $this->accounts['2120']))->toBeNull()
        ->and((float) $jvZero->lines->firstWhere('account_id', $this->accounts['4110'])?->credit)->toBe(30.000)
        ->and((float) $jvZero->lines->firstWhere('account_id', $this->accounts['4110'])?->tax_amount)->toBe(0.000);
});

test('vat return permissions block unauthorized access and allow finance VIEW user', function () {
    $unauthorized = User::create([
        'username' => 'vat_no_perm',
        'full_name' => 'No VAT Access',
        'email' => 'vat_noperms@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);

    $this->actingAs($unauthorized)
        ->getJson(route('finance.reports.vat-return'))
        ->assertForbidden();

    $this->actingAs($unauthorized)
        ->getJson(route('finance.reports.vat-return.print'))
        ->assertForbidden();

    Livewire::actingAs($unauthorized)
        ->test(VatReturnReport::class)
        ->assertForbidden();

    $viewRole = Role::create(['role_name' => 'VAT Return Viewer']);
    $viewPerm = Permission::where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->firstOrFail();
    $viewRole->permissions()->sync([$viewPerm->permission_id]);

    $viewer = User::create([
        'username' => 'vat_viewer_ok',
        'full_name' => 'VAT Viewer',
        'email' => 'vat_viewer@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $viewer->roles()->attach($viewRole->role_id);
    $viewer->load('roles.permissions');

    $this->actingAs($viewer)
        ->get(route('finance.reports.vat-return'))
        ->assertOk()
        ->assertSee('VAT Return');

    $this->actingAs($viewer)
        ->get(route('finance.reports.vat-return.print'))
        ->assertOk()
        ->assertSee('VAT RETURN REPORT');
});

test('vat return aggregates 5% & 0% invoices, POS sale, credit note (negative), excludes voided invoice, matches GL, and exports CSV', function () {
    $prod5 = Product::create([
        'sku_code' => 'SKU-VR-5',
        'product_name' => 'VAT Return 5% Item',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->vatStd->tax_rate_id,
        'cost_price' => 5.000,
        'selling_price' => 10.000,
        'is_permit_required' => false,
        'is_stock_item' => true,
        'is_active' => true,
    ]);
    $prod0 = Product::create([
        'sku_code' => 'SKU-VR-0',
        'product_name' => 'VAT Return 0% Item',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'tax_rate_id' => $this->vatZero->tax_rate_id,
        'cost_price' => 4.000,
        'selling_price' => 8.000,
        'is_permit_required' => false,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    ProductPricingTier::create(['product_id' => $prod5->product_id, 'price_tier' => 'WHOLESALE', 'min_quantity' => 1, 'unit_price' => 10.000, 'effective_from' => '2026-01-01']);
    ProductPricingTier::create(['product_id' => $prod0->product_id, 'price_tier' => 'WHOLESALE', 'min_quantity' => 1, 'unit_price' => 8.000, 'effective_from' => '2026-01-01']);

    $stockLedger = app(StockLedgerService::class);
    $b5 = StockBatch::create(['batch_number' => 'VR-B5', 'product_id' => $prod5->product_id, 'duty_status' => 'DUTY_PAID', 'expiry_date' => '2028-12-31']);
    $b0 = StockBatch::create(['batch_number' => 'VR-B0', 'product_id' => $prod0->product_id, 'duty_status' => 'DUTY_PAID', 'expiry_date' => '2028-12-31']);
    $stockLedger->recordIntake($this->warehouse->warehouse_id, $prod5->product_id, $b5->batch_id, 200);
    $stockLedger->recordIntake($this->warehouse->warehouse_id, $prod0->product_id, $b0->batch_id, 200);

    $customer = Customer::create([
        'customer_code' => 'CUST-VR-01',
        'customer_name' => 'Muscat Hospitality Group',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 10000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invService = app(InvoiceService::class);

    // 1. 5% Wholesale Invoice: 10 x 10.000 = 100.000 taxable + 5.000 VAT = 105.000
    $so5 = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [['product_id' => $prod5->product_id, 'quantity' => 10, 'unit_price' => 10.000, 'vat_rate' => 5.00]], $this->admin);
    $soService->confirm($so5, $this->admin);
    $dn5 = $dnService->createAndDispatch($so5->fresh(), [['order_item_id' => $so5->items->first()->item_id, 'quantity' => 10]], ['vehicle_no' => 'OM-VR1', 'driver_name' => 'Said'], $this->admin);
    $invService->postFromDeliveryNote($dn5, $this->admin, ['invoice_date' => '2026-12-03']);

    // 2. Voided 5% Wholesale Invoice: 20 x 10.000 = 200.000 + 10.000 VAT -> VOIDED (must be excluded & net to 0)
    $soVoid = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [['product_id' => $prod5->product_id, 'quantity' => 20, 'unit_price' => 10.000, 'vat_rate' => 5.00]], $this->admin);
    $soService->confirm($soVoid, $this->admin);
    $dnVoid = $dnService->createAndDispatch($soVoid->fresh(), [['order_item_id' => $soVoid->items->first()->item_id, 'quantity' => 20]], ['vehicle_no' => 'OM-VR2', 'driver_name' => 'Said'], $this->admin);
    $invVoid = $invService->postFromDeliveryNote($dnVoid, $this->admin, ['invoice_date' => '2026-12-03']);
    $invService->void($invVoid->fresh(), $this->admin, 'Cancelled by customer');

    // 3. 0% Zero-Rated Invoice: 5 x 8.000 = 40.000 taxable + 0.000 VAT
    $so0 = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [['product_id' => $prod0->product_id, 'quantity' => 5, 'unit_price' => 8.000, 'vat_rate' => 0.00]], $this->admin);
    $soService->confirm($so0, $this->admin);
    $dn0 = $dnService->createAndDispatch($so0->fresh(), [['order_item_id' => $so0->items->first()->item_id, 'quantity' => 5]], ['vehicle_no' => 'OM-VR3', 'driver_name' => 'Said'], $this->admin);
    $invService->postFromDeliveryNote($dn0, $this->admin, ['invoice_date' => '2026-12-03']);

    // 4. POS Sale (5% item)
    $shift = app(ShiftService::class)->open($this->admin, $this->retailCounter->counter_id, 50.000);
    $posSale = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $prod5->product_id, 'quantity' => 2, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 30.000],
        null,
        null,
        $this->warehouse->warehouse_id
    );
    app(ShiftService::class)->close($shift->fresh(), round(50.000 + (float) $posSale->grand_total, 3), 0.000, 'Close VAT test shift', 5.000, $this->admin);

    $posTaxable = round((float) $posSale->subtotal, 3);
    $posVat = round((float) $posSale->vat_total, 3);

    // 5. Credit Note (negative 5% adjustment): -20.000 taxable, -1.000 Output VAT
    $journalService = app(JournalService::class);
    $taxService = app(TaxPostingService::class);
    $cnDraft = $journalService->createDraft([
        'journal_date' => '2026-12-03',
        'branch_id' => $this->branch->branch_id,
        'source_type' => 'CREDIT_NOTE',
        'source_id' => 9001,
        'narration' => 'Sales Credit Note CN-001',
    ], [
        ['account_id' => $this->accounts['4110'], 'currency_code' => 'OMR', 'debit' => 20.000, 'credit' => 0.0],
        $taxService->vatLine($this->vatStd, 'OUTPUT', 20.000, 1.000, 'DEBIT'),
        ['account_id' => $this->accounts['1130'], 'currency_code' => 'OMR', 'debit' => 0.0, 'credit' => 21.000],
    ], $this->admin->user_id);
    $journalService->post($cnDraft, $this->admin->user_id);

    // Expected 5% totals: Invoice (100.000 / 5.000) + POS ($posTaxable / $posVat) + CreditNote (-20.000 / -1.000)
    $expected5Taxable = round(100.000 + $posTaxable - 20.000, 3);
    $expected5Vat = round(5.000 + $posVat - 1.000, 3);

    // Expected 0% totals: 40.000 / 0.000
    // Totals must equal Output VAT ledger account (diff = 0.000)
    $component = Livewire::actingAs($this->admin)
        ->test(VatReturnReport::class)
        ->set('date_from', '2026-12-01')
        ->set('date_to', '2026-12-31')
        ->assertViewHas('report', function (array $report) use ($expected5Taxable, $expected5Vat) {
            $sales5 = collect($report['sales_rows'])->first(fn ($r) => abs((float) $r['rate_percent'] - 5.0) < 0.01);
            $sales0 = collect($report['sales_rows'])->first(fn ($r) => abs((float) $r['rate_percent']) < 0.01);

            return $sales5 !== null
                && (int) $sales5['doc_count'] === 3 // 1 active 5% invoice + 1 POS sale + 1 credit note (voided excluded)
                && abs((float) $sales5['taxable_value'] - $expected5Taxable) < 0.001
                && abs((float) $sales5['vat_amount'] - $expected5Vat) < 0.001
                && $sales0 !== null
                && (int) $sales0['doc_count'] === 1
                && abs((float) $sales0['taxable_value'] - 40.000) < 0.001
                && abs((float) $sales0['vat_amount'] - 0.000) < 0.001
                && abs((float) $report['totals']['output_vat'] - $expected5Vat) < 0.001
                && abs((float) $report['reconciliation']['ledger_output_vat'] - $expected5Vat) < 0.001
                && (bool) $report['reconciliation']['is_reconciled'] === true;
        })
        ->assertSee('Standard VAT 5%')
        ->assertSee('Zero-Rated VAT')
        ->assertSee('Goods receipt lines carry no VAT')
        ->assertSee('Balanced (0.000 diff)');

    // Verify CSV download content
    $csvResponse = $component->call('exportCsv');
    $csvResponse->assertFileDownloaded('vat_return_2026-12-01_to_2026-12-31.csv');

    $csvContent = $csvResponse->effects['download']['content'] ?? '';
    if ($csvContent !== '') {
        $decoded = base64_decode($csvContent, true) ?: $csvContent;
        expect($decoded)->toContain('SALES (OUTPUT VAT)')
            ->and($decoded)->toContain('PURCHASES (INPUT VAT)')
            ->and($decoded)->toContain('LEDGER RECONCILIATION')
            ->and($decoded)->toContain(number_format($expected5Vat, 3, '.', ''));
    }
});

test('VatAccountResolver falls through empty tax_account_mappings row to default VAT account and FinancePostingService throws DomainException when positive VAT has no output account', function () {
    $unmappedRate = TaxVatRate::create([
        'tax_name' => 'Custom VAT 15%',
        'tax_code' => 'VAT15-EMPTY',
        'tax_type' => 'STANDARD',
        'rate_percent' => 15.000,
        'effective_from' => '2026-01-01',
        'is_active' => true,
    ]);

    // Mapping row exists with NULL output/input accounts: resolver must fall through to default 2120 / 1150, NOT return null
    TaxAccountMapping::create([
        'tax_rate_id' => $unmappedRate->tax_rate_id,
        'output_account_id' => null,
        'input_account_id' => null,
    ]);

    $resolver = app(VatAccountResolver::class);
    expect($resolver->output($unmappedRate)?->account_id)->toBe($this->accounts['2120'])
        ->and($resolver->input($unmappedRate)?->account_id)->toBe($this->accounts['1150']);

    // When a group has VAT > 0 and VatAccountResolver resolves no output account, FinancePostingService throws DomainException
    $nullOutputResolver = new class extends VatAccountResolver {
        public function output(TaxVatRate $rate): ?ChartOfAccount
        {
            return null;
        }
    };
    $this->app->instance(VatAccountResolver::class, $nullOutputResolver);

    $postingService = app(FinancePostingService::class);
    $method = new ReflectionMethod($postingService, 'buildSalesAndVatCreditLines');
    $method->setAccessible(true);

    expect(fn () => $method->invoke(
        $postingService,
        ['5.000' => ['rate' => 5.0, 'net' => 100.000, 'vat' => 5.000]],
        'WHOLESALE',
        '2026-12-03',
        105.000,
        'Invoice TEST-GUARD'
    ))->toThrow(DomainException::class, 'No output VAT account mapped for rate 5%');

    // Zero-rated and exempt groups keep their existing zeroRatedLine behaviour without throwing
    $zeroLines = $method->invoke(
        $postingService,
        ['0.000' => ['rate' => 0.0, 'net' => 100.000, 'vat' => 0.000]],
        'WHOLESALE',
        '2026-12-03',
        100.000,
        'Invoice TEST-ZERO'
    );

    expect($zeroLines)->toHaveCount(1)
        ->and($zeroLines[0]['account_id'])->toBe($this->accounts['4110'])
        ->and((float) $zeroLines[0]['credit'])->toBe(100.000);
});
