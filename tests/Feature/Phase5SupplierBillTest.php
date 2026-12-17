<?php

use App\Livewire\Finance\SupplierBillManagement;
use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Models\AccountMapping;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\ExchangeRate;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptNote;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountMappingService;
use App\Services\DocumentSequenceService;
use App\Services\FinancePostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-03 10:00:00');
    config(['finance.auto_post' => true]);

    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');

    $this->branchMain = Branch::where('branch_code', 'BR-MCT')->first()
        ?? Branch::firstOrFail();
    $this->branchOther = Branch::where('branch_code', '!=', $this->branchMain->branch_code)->first()
        ?? Branch::create([
            'company_id' => $this->branchMain->company_id,
            'branch_code' => 'BR-P5-SB2',
            'branch_name' => 'Second Branch SB',
            'branch_type' => 'MIXED',
            'is_active' => true,
        ]);

    $this->warehouse = Warehouse::create([
        'company_id' => $this->branchMain->company_id,
        'branch_id' => $this->branchMain->branch_id,
        'warehouse_code' => 'WH-P5-SB-01',
        'warehouse_name' => 'Supplier Bill Test Warehouse',
        'warehouse_type' => 'MAIN_WAREHOUSE',
        'is_active' => true,
    ]);

    $this->uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $this->category = ProductCategory::firstOrCreate(['category_code' => 'CAT-P5-SB'], ['category_name' => 'Spirits SB', 'is_active' => true]);
    $this->product = Product::create([
        'sku_code' => 'SKU-P5-SB-01',
        'product_name' => 'Malt Beverage SB',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'is_duty_free_eligible' => false,
        'customs_duty_rate_percent' => 0,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    $this->supplierOmr = Supplier::firstOrCreate(['supplier_code' => 'SUP-SB-OMR'], [
        'supplier_name' => 'Oman Local Distributors',
        'currency_code' => 'OMR',
        'payment_terms_days' => 30,
        'country' => 'Oman',
        'is_active' => true,
    ]);

    $this->supplierUsd = Supplier::firstOrCreate(['supplier_code' => 'SUP-SB-USD'], [
        'supplier_name' => 'Global Spirits US',
        'currency_code' => 'USD',
        'payment_terms_days' => 45,
        'country' => 'USA',
        'is_active' => true,
    ]);

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
        ['rate_to_base' => 0.385000, 'source' => 'TEST', 'is_active' => true]
    );

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

function createGrnFixtureForBill(
    Supplier $supplier,
    Warehouse $warehouse,
    Product $product,
    Uom $uom,
    User $user,
    float $qty,
    float $unitCost,
    string $receivedDate = '2026-12-01'
): GoodsReceiptNote {
    static $seq = 1;
    $po = PurchaseOrder::create([
        'po_number' => 'PO-SB-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
        'supplier_id' => $supplier->supplier_id,
        'warehouse_id' => $warehouse->warehouse_id,
        'order_date' => $receivedDate,
        'currency_code' => $supplier->currency_code,
        'status' => 'APPROVED',
        'created_by' => $user->user_id,
    ]);

    $poItem = PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $product->product_id,
        'entered_uom_id' => $uom->uom_id,
        'entered_quantity' => $qty,
        'conversion_factor' => 1.0,
        'quantity_ordered' => $qty,
        'quantity_received' => $qty,
        'unit_cost' => $unitCost,
    ]);

    $grn = GoodsReceiptNote::create([
        'grn_number' => 'GRN-SB-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
        'po_id' => $po->po_id,
        'warehouse_id' => $warehouse->warehouse_id,
        'received_date' => $receivedDate,
        'received_by' => $user->user_id,
        'has_discrepancy' => false,
    ]);

    GoodsReceiptItem::create([
        'grn_id' => $grn->grn_id,
        'po_item_id' => $poItem->po_item_id,
        'product_id' => $product->product_id,
        'entered_uom_id' => $uom->uom_id,
        'entered_quantity' => $qty,
        'conversion_factor' => 1.0,
        'quantity_ordered' => $qty,
        'quantity_received' => $qty,
        'warehouse_id' => $warehouse->warehouse_id,
    ]);

    $seq++;

    return $grn;
}

test('supplier bills route and accounts sidebar entry render for authorized finance users', function () {
    $response = $this->actingAs($this->admin)
        ->get(route('finance.supplier-bills'));

    $response->assertStatus(200)
        ->assertSee('Supplier bills (AP)')
        ->assertSee('Payables (AP)')
        ->assertSee('Supplier Bills');

    $unauthorized = User::create([
        'username' => 'no_finance_perm_user',
        'full_name' => 'No Perm',
        'email' => 'noperm.sb@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branchMain->branch_id,
        'is_active' => true,
    ]);

    $this->actingAs($unauthorized)
        ->get(route('finance.supplier-bills'))
        ->assertRedirect(route('dashboard'));

    $this->actingAs($unauthorized)
        ->getJson(route('finance.supplier-bills'))
        ->assertForbidden();
});

test('posting OMR GRN auto-creates supplier bill with currency, due date, SB number, GRN accrual journal, and audit log', function () {
    $po = PurchaseOrder::create([
        'po_number' => 'PO-AUTO-OMR-01',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-03',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);

    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->product->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 10,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 10,
        'quantity_received' => 0,
        'unit_cost' => 25.050,
    ]);

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-AUTO-OMR-01')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-03')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-AUTO-OMR-01')->firstOrFail();
    $bill = SupplierBill::where('grn_id', $grn->grn_id)->firstOrFail();

    expect($bill->bill_no)->toStartWith('SB-')
        ->and($bill->status)->toBe('OPEN')
        ->and($bill->due_date->toDateString())->toBe('2027-01-02') // 2026-12-03 + 30 days
        ->and((float) $bill->base_amount)->toBe(250.500)
        ->and((float) $bill->paid_amount)->toBe(0.0);

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'GOODS_RECEIPT')
        ->where('source_id', $grn->grn_id)
        ->where('status', 'POSTED')
        ->first();

    expect($journal)->not->toBeNull()
        ->and((int) $journal->branch_id)->toBe((int) $this->branchMain->branch_id)
        ->and((float) $journal->total_debit)->toBe(250.500)
        ->and((float) $journal->total_credit)->toBe(250.500);

    $invLine = $journal->lines->firstWhere('account_id', $this->accounts['1140']);
    $apLine = $journal->lines->firstWhere('account_id', $this->accounts['2110']);

    expect((float) $invLine->debit)->toBe(250.500)
        ->and((float) $apLine->credit)->toBe(250.500);

    expect(AuditLog::where('record_table', 'supplier_bills')->where('record_id', $bill->bill_id)->exists())->toBeTrue();
});

test('posting foreign currency GRN auto-creates bill with exchange rate, foreign amounts, and foreign journal lines', function () {
    $po = PurchaseOrder::create([
        'po_number' => 'PO-AUTO-USD-01',
        'supplier_id' => $this->supplierUsd->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-03',
        'currency_code' => 'USD',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);

    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->product->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 100,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 100,
        'quantity_received' => 0,
        'unit_cost' => 10.000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-AUTO-USD-01')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-03')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-AUTO-USD-01')->firstOrFail();
    $bill = SupplierBill::where('grn_id', $grn->grn_id)->firstOrFail();

    expect($bill->due_date->toDateString())->toBe('2027-01-17') // 2026-12-03 + 45 days
        ->and((float) $bill->foreign_amount)->toBe(1000.000)
        ->and((float) $bill->exchange_rate)->toBe(0.385000)
        ->and((float) $bill->base_amount)->toBe(385.000);

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'GOODS_RECEIPT')
        ->where('source_id', $grn->grn_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    $invLine = $journal->lines->firstWhere('account_id', $this->accounts['1140']);
    $apLine = $journal->lines->firstWhere('account_id', $this->accounts['2110']);

    expect($invLine->currency_code)->toBe('USD')
        ->and((float) $invLine->exchange_rate)->toBe(0.385000)
        ->and((float) $invLine->foreign_debit)->toBe(1000.000)
        ->and((float) $invLine->debit)->toBe(385.000)
        ->and($apLine->currency_code)->toBe('USD')
        ->and((float) $apLine->foreign_credit)->toBe(1000.000)
        ->and((float) $apLine->credit)->toBe(385.000);
});

test('bill linked to GRN with matching currency, foreign amount, and exchange rate posts nothing to avoid double counting', function () {
    $grn = createGrnFixtureForBill($this->supplierUsd, $this->warehouse, $this->product, $this->uom, $this->admin, 100, 10.000, '2026-12-01');

    $res = app(FinancePostingService::class)->syncAutoSupplierBillForGrn($grn, $this->admin->user_id);
    $bill = $res['bill'];

    expect($bill->grn_id)->toBe($grn->grn_id)
        ->and(JournalEntry::where('source_type', 'SUPPLIER_BILL')->where('source_id', $bill->bill_id)->count())->toBe(0);
});

test('bill linked to GRN where only exchange rate differs posts OMR difference to Exchange Gain/Loss vs Payable', function () {
    // GRN = 1000 USD @ 0.385 = 385.000 OMR
    $grn = createGrnFixtureForBill($this->supplierUsd, $this->warehouse, $this->product, $this->uom, $this->admin, 100, 10.000, '2026-12-01');

    // Rate increased to 0.390 -> bill is 390.000 OMR (FX loss of 5.000 OMR)
    $bill = SupplierBill::create([
        'bill_no' => app(DocumentSequenceService::class)->generateNumber($this->branchMain->branch_id, 'SB'),
        'supplier_bill_ref' => 'VND-FX-LOSS',
        'supplier_id' => $this->supplierUsd->supplier_id,
        'po_id' => $grn->po_id,
        'grn_id' => $grn->grn_id,
        'branch_id' => $this->branchMain->branch_id,
        'bill_date' => '2026-12-03',
        'due_date' => '2027-01-17',
        'currency_code' => 'USD',
        'exchange_rate' => 0.390000,
        'foreign_amount' => 1000.000,
        'base_amount' => 390.000,
        'paid_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $this->admin->user_id,
    ]);
    app(FinancePostingService::class)->postSupplierBill($bill);

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'SUPPLIER_BILL')
        ->where('source_id', $bill->bill_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    expect((float) $journal->total_debit)->toBe(5.000)
        ->and((float) $journal->total_credit)->toBe(5.000);

    $fxLine = $journal->lines->firstWhere('account_id', $this->accounts['4210']);
    $apLine = $journal->lines->firstWhere('account_id', $this->accounts['2110']);

    expect((float) $fxLine->debit)->toBe(5.000)
        ->and((float) $apLine->credit)->toBe(5.000)
        ->and($journal->lines->firstWhere('account_id', $this->accounts['1140']))->toBeNull();
});

test('bill linked to GRN where foreign amount differs posts OMR difference between Inventory and Payable', function () {
    // GRN = 1000 USD @ 0.385 = 385.000 OMR; bill = 1100 USD @ 0.385 = 423.500 OMR (+38.500 OMR)
    $grn = createGrnFixtureForBill($this->supplierUsd, $this->warehouse, $this->product, $this->uom, $this->admin, 100, 10.000, '2026-12-01');

    $bill = SupplierBill::create([
        'bill_no' => app(DocumentSequenceService::class)->generateNumber($this->branchMain->branch_id, 'SB'),
        'supplier_bill_ref' => 'VND-AMT-DIFF',
        'supplier_id' => $this->supplierUsd->supplier_id,
        'po_id' => $grn->po_id,
        'grn_id' => $grn->grn_id,
        'branch_id' => $this->branchMain->branch_id,
        'bill_date' => '2026-12-03',
        'due_date' => '2027-01-17',
        'currency_code' => 'USD',
        'exchange_rate' => 0.385000,
        'foreign_amount' => 1100.000,
        'base_amount' => 423.500,
        'paid_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $this->admin->user_id,
    ]);
    app(FinancePostingService::class)->postSupplierBill($bill);

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'SUPPLIER_BILL')
        ->where('source_id', $bill->bill_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    expect((float) $journal->total_debit)->toBe(38.500)
        ->and((float) $journal->total_credit)->toBe(38.500);

    $invLine = $journal->lines->firstWhere('account_id', $this->accounts['1140']);
    $apLine = $journal->lines->firstWhere('account_id', $this->accounts['2110']);

    expect((float) $invLine->debit)->toBe(38.500)
        ->and((float) $invLine->foreign_debit)->toBe(100.000)
        ->and((float) $apLine->credit)->toBe(38.500)
        ->and((float) $apLine->foreign_credit)->toBe(100.000);
});

test('enforces one active bill per GRN, allows edit of due date and notes only, and handles void guards', function () {
    $grn = createGrnFixtureForBill($this->supplierOmr, $this->warehouse, $this->product, $this->uom, $this->admin, 10, 10.000, '2026-12-01');

    $postingService = app(FinancePostingService::class);
    $firstSync = $postingService->syncAutoSupplierBillForGrn($grn, $this->admin->user_id);
    $secondSync = $postingService->syncAutoSupplierBillForGrn($grn, $this->admin->user_id);

    $bill = $firstSync['bill'];
    expect($firstSync['action'])->toBe('created')
        ->and($secondSync['action'])->toBe('existing')
        ->and(SupplierBill::where('grn_id', $grn->grn_id)->where('status', '!=', 'VOID')->count())->toBe(1);

    // Edit bill allows updating due_date and notes only (amount unchanged)
    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openEditModal', $bill->bill_id)
        ->set('due_date', '2027-02-01')
        ->set('notes', 'Updated payment terms per supplier agreement')
        ->set('foreign_amount', '999.000')
        ->call('save')
        ->assertHasNoErrors();

    $bill->refresh();
    expect($bill->due_date->toDateString())->toBe('2027-02-01')
        ->and($bill->notes)->toBe('Updated payment terms per supplier agreement')
        ->and((float) $bill->foreign_amount)->toBe(100.000);

    // Simulate partial payment -> edit & void are blocked
    $bill->update(['paid_amount' => 50.000, 'status' => 'PARTIALLY_PAID']);

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openEditModal', $bill->bill_id)
        ->assertSet('showModal', false)
        ->call('openVoidModal', $bill->bill_id)
        ->assertSet('showVoidModal', false);

    // Reset payment & void with empty reason -> rejected; void with valid reason -> succeeds
    $bill->update(['paid_amount' => 0.000, 'status' => 'OPEN']);

    Livewire::actingAs($this->admin)
        ->test(SupplierBillManagement::class)
        ->call('openVoidModal', $bill->bill_id)
        ->set('void_reason', '')
        ->call('confirmVoid')
        ->assertHasErrors(['void_reason'])
        ->set('void_reason', 'Duplicate supplier reference entered')
        ->call('confirmVoid')
        ->assertHasNoErrors();

    $bill->refresh();
    expect($bill->status)->toBe('VOID')
        ->and($bill->void_reason)->toBe('Duplicate supplier reference entered');

    // After void, re-syncing the GRN recreates a fresh bill
    $recreated = $postingService->syncAutoSupplierBillForGrn($grn, $this->admin->user_id);
    expect($recreated['action'])->toBe('created')
        ->and($recreated['bill']->bill_id)->not->toBe($bill->bill_id);
});

test('missing account mapping logs FINANCE_POST_FAILED without blocking GRN or auto-created bill', function () {
    AccountMapping::where('module_code', 'PURCHASE')->where('mapping_key', 'PAYABLE')->delete();
    app(AccountMappingService::class)->clearCache();

    $po = PurchaseOrder::create([
        'po_number' => 'PO-NOMAP-SB',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-03',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);

    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->product->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 5,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 5,
        'quantity_received' => 0,
        'unit_cost' => 19.000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-NOMAP-SB')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-03')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-NOMAP-SB')->firstOrFail();
    $bill = SupplierBill::where('grn_id', $grn->grn_id)->firstOrFail();

    expect((float) $bill->base_amount)->toBe(95.000)
        ->and(JournalEntry::where('source_type', 'GOODS_RECEIPT')->where('source_id', $grn->grn_id)->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'FINANCE_POST_FAILED')->where('record_table', 'goods_receipt_notes')->where('record_id', $grn->grn_id)->exists())->toBeTrue();
});

test('branch scoped finance user only views and manages supplier bills in their accessible branch', function () {
    $role = Role::firstOrCreate(['role_name' => 'Branch Finance Bill User']);
    $permIds = Permission::where('module_name', 'Finance — Core Accounting')
        ->whereIn('action_code', ['VIEW', 'CREATE', 'EDIT'])
        ->pluck('permission_id');
    $role->permissions()->syncWithoutDetaching($permIds);

    $branchUser = User::create([
        'username' => 'sb_branch_user',
        'full_name' => 'Branch Bill Accountant',
        'email' => 'sbbu@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branchMain->branch_id,
        'is_active' => true,
    ]);
    $branchUser->roles()->attach($role->role_id);
    $branchUser->branches()->syncWithoutDetaching([$this->branchMain->branch_id]);
    $branchUser->load('roles.permissions', 'branches');

    $visibleBill = SupplierBill::create([
        'bill_no' => 'SB-MAIN-2026-00001',
        'supplier_bill_ref' => 'REF-MAIN-01',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'branch_id' => $this->branchMain->branch_id,
        'bill_date' => '2026-12-03',
        'due_date' => '2027-01-02',
        'currency_code' => 'OMR',
        'exchange_rate' => 1.0,
        'foreign_amount' => 100.0,
        'base_amount' => 100.0,
        'paid_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $this->admin->user_id,
    ]);

    $hiddenBill = SupplierBill::create([
        'bill_no' => 'SB-OTH-2026-00001',
        'supplier_bill_ref' => 'REF-OTHER-99',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'branch_id' => $this->branchOther->branch_id,
        'bill_date' => '2026-12-03',
        'due_date' => '2027-01-02',
        'currency_code' => 'OMR',
        'exchange_rate' => 1.0,
        'foreign_amount' => 200.0,
        'base_amount' => 200.0,
        'paid_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $this->admin->user_id,
    ]);

    Livewire::actingAs($branchUser)
        ->test(SupplierBillManagement::class)
        ->assertSee('SB-MAIN-2026-00001')
        ->assertDontSee('SB-OTH-2026-00001')
        ->call('openEditModal', $hiddenBill->bill_id)
        ->assertForbidden();
});

test('finance:post-pending supports supplier bills in dry-run and posting modes', function () {
    config(['finance.auto_post' => false]);

    $grn = createGrnFixtureForBill($this->supplierOmr, $this->warehouse, $this->product, $this->uom, $this->admin, 10, 10.000, '2026-12-01');

    // Unlinked pending bill (150.000 OMR) -> should be pending then posted
    $unlinked = SupplierBill::create([
        'bill_no' => 'SB-PEND-001',
        'supplier_bill_ref' => 'REF-PEND-001',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'branch_id' => $this->branchMain->branch_id,
        'bill_date' => '2026-12-03',
        'due_date' => '2027-01-02',
        'currency_code' => 'OMR',
        'exchange_rate' => 1.0,
        'foreign_amount' => 150.0,
        'base_amount' => 150.0,
        'paid_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $this->admin->user_id,
    ]);

    // Matching GRN bill (100.000 OMR) -> zero variance -> skipped cleanly
    SupplierBill::create([
        'bill_no' => 'SB-MATCH-002',
        'supplier_bill_ref' => 'REF-MATCH-002',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'po_id' => $grn->po_id,
        'grn_id' => $grn->grn_id,
        'branch_id' => $this->branchMain->branch_id,
        'bill_date' => '2026-12-03',
        'due_date' => '2027-01-02',
        'currency_code' => 'OMR',
        'exchange_rate' => 1.0,
        'foreign_amount' => 100.0,
        'base_amount' => 100.0,
        'paid_amount' => 0.0,
        'status' => 'OPEN',
        'created_by' => $this->admin->user_id,
    ]);

    config(['finance.auto_post' => true]);

    $this->artisan('finance:post-pending', [
        '--from' => '2026-12-03',
        '--to' => '2026-12-03',
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('Supplier Bills: pending 1, already posted 0, zero-amount 1')
        ->assertExitCode(0);

    expect(JournalEntry::where('source_type', 'SUPPLIER_BILL')->count())->toBe(0);

    $this->artisan('finance:post-pending', [
        '--from' => '2026-12-03',
        '--to' => '2026-12-03',
    ])
        ->expectsOutputToContain('Supplier Bills: posted 1, already posted 0, failed 0, zero-amount 1')
        ->assertExitCode(0);

    expect(JournalEntry::where('source_type', 'SUPPLIER_BILL')->where('source_id', $unlinked->bill_id)->where('status', 'POSTED')->exists())->toBeTrue();
});
