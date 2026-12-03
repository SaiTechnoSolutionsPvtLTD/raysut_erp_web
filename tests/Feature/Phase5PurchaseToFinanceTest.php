<?php

use App\Livewire\PurchaseImport\DutyAssessmentManagement;
use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Models\AccountMapping;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\DutyAssessment;
use App\Models\ExchangeRate;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptNote;
use App\Models\ImportShipment;
use App\Models\JournalEntry;
use App\Models\LandedCostComponent;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountMappingService;
use App\Services\FinancePostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-02 10:00:00');
    config(['finance.auto_post' => true]);

    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');

    $this->branch = Branch::where('branch_code', 'BR-SLL')->first()
        ?? Branch::create([
            'company_id' => Branch::firstOrFail()->company_id,
            'branch_code' => 'BR-P5-PUR',
            'branch_name' => 'Salalah Purchase Branch',
            'branch_type' => 'MIXED',
            'is_active' => true,
        ]);

    $this->warehouse = Warehouse::create([
        'company_id' => $this->branch->company_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_code' => 'WH-P5-PUR-01',
        'warehouse_name' => 'Phase 5 Receiving Warehouse',
        'warehouse_type' => 'DUTY_FREE_BONDED',
        'is_active' => true,
    ]);

    $this->uom = Uom::firstOrCreate(['uom_code' => 'BTL'], ['uom_name' => 'Bottle', 'is_active' => true]);
    $this->category = ProductCategory::firstOrCreate(['category_code' => 'CAT-P5-PUR'], ['category_name' => 'Spirits', 'is_active' => true]);

    $this->productA = Product::create([
        'sku_code' => 'SKU-P5-PUR-A',
        'product_name' => 'Single Malt 18YO',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'is_duty_free_eligible' => false,
        'customs_duty_rate_percent' => 100.0,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    $this->productB = Product::create([
        'sku_code' => 'SKU-P5-PUR-B',
        'product_name' => 'Premium Vodka 1L',
        'category_id' => $this->category->category_id,
        'base_uom_id' => $this->uom->uom_id,
        'is_duty_free_eligible' => false,
        'customs_duty_rate_percent' => 50.0,
        'is_stock_item' => true,
        'is_active' => true,
    ]);

    $this->supplierOmr = Supplier::firstOrCreate(['supplier_code' => 'SUP-P5-OMR'], [
        'supplier_name' => 'Muscat Beverage Supply',
        'currency_code' => 'OMR',
        'country' => 'Oman',
        'is_active' => true,
    ]);

    $this->supplierUsd = Supplier::firstOrCreate(['supplier_code' => 'SUP-P5-USD'], [
        'supplier_name' => 'Global Spirits Exports',
        'currency_code' => 'USD',
        'country' => 'United Kingdom',
        'is_active' => true,
    ]);

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

test('OMR GRN posts balanced journal to Inventory and Payable with warehouse branch and edit reverses and reposts', function () {
    $po = PurchaseOrder::create([
        'po_number' => 'PO-P5-OMR-01',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);

    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->productA->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 10,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 10,
        'quantity_received' => 0,
        'unit_cost' => 12.500,
    ]);

    // 10 * 12.500 = 125.000 OMR
    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-P5-OMR-01')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-P5-OMR-01')->firstOrFail();

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'GOODS_RECEIPT')
        ->where('source_id', $grn->grn_id)
        ->where('status', 'POSTED')
        ->first();

    expect($journal)->not->toBeNull()
        ->and((int) $journal->branch_id)->toBe((int) $this->branch->branch_id)
        ->and($journal->journal_date->toDateString())->toBe('2026-12-02')
        ->and((float) $journal->total_debit)->toBe(125.000)
        ->and((float) $journal->total_credit)->toBe(125.000);

    $invLine = $journal->lines->firstWhere('account_id', $this->accounts['1140']);
    $apLine = $journal->lines->firstWhere('account_id', $this->accounts['2110']);

    expect((float) $invLine->debit)->toBe(125.000)
        ->and($invLine->currency_code)->toBe('OMR')
        ->and($invLine->foreign_debit)->toBeNull()
        ->and((float) $apLine->credit)->toBe(125.000)
        ->and($apLine->currency_code)->toBe('OMR')
        ->and($apLine->foreign_credit)->toBeNull();

    // Edit GRN quantity to 6 -> old journal REVERSED, new journal POSTED for 75.000 OMR
    $component = Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openEditModal', $grn->grn_id);

    $items = $component->get('items');
    $items[0]['entered_quantity'] = 6;
    $items[0]['quantity_received'] = 6;

    $component->set('items', $items)
        ->call('saveGrn')
        ->assertHasNoErrors();

    $oldJournal = $journal->fresh();
    $reversal = JournalEntry::where('reversed_of_journal_id', $oldJournal->journal_id)->first();
    $newJournal = JournalEntry::with('lines')
        ->where('source_type', 'GOODS_RECEIPT')
        ->where('source_id', $grn->grn_id)
        ->where('status', 'POSTED')
        ->first();

    expect($oldJournal->status)->toBe('REVERSED')
        ->and($reversal)->not->toBeNull()
        ->and($reversal->status)->toBe('POSTED')
        ->and($newJournal)->not->toBeNull()
        ->and($newJournal->journal_id)->not->toBe($oldJournal->journal_id)
        ->and((float) $newJournal->total_debit)->toBe(75.000)
        ->and((float) $newJournal->lines->firstWhere('account_id', $this->accounts['1140'])->debit)->toBe(75.000)
        ->and((float) $newJournal->lines->firstWhere('account_id', $this->accounts['2110'])->credit)->toBe(75.000);
});

test('USD GRN converts using CurrencyService rate at received_date and stores foreign columns', function () {
    Currency::firstOrCreate(
        ['currency_code' => 'USD'],
        ['currency_name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2, 'is_base' => false, 'is_active' => true]
    );

    ExchangeRate::updateOrCreate(
        ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
        ['rate_to_base' => 0.385000, 'is_active' => true, 'created_by' => $this->admin->user_id]
    );

    $po = PurchaseOrder::create([
        'po_number' => 'PO-P5-USD-01',
        'supplier_id' => $this->supplierUsd->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'USD',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);

    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->productA->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 20,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 20,
        'quantity_received' => 0,
        'unit_cost' => 10.000, // 20 * 10 USD = 200.000 USD -> 200 * 0.385 = 77.000 OMR
    ]);

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-P5-USD-01')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-P5-USD-01')->firstOrFail();

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'GOODS_RECEIPT')
        ->where('source_id', $grn->grn_id)
        ->where('status', 'POSTED')
        ->firstOrFail();

    expect((float) $journal->total_debit)->toBe(77.000)
        ->and((float) $journal->total_credit)->toBe(77.000);

    $invLine = $journal->lines->firstWhere('account_id', $this->accounts['1140']);
    $apLine = $journal->lines->firstWhere('account_id', $this->accounts['2110']);

    expect($invLine->currency_code)->toBe('USD')
        ->and((float) $invLine->exchange_rate)->toBe(0.385)
        ->and((float) $invLine->foreign_debit)->toBe(200.000)
        ->and($invLine->foreign_credit)->toBeNull()
        ->and((float) $invLine->debit)->toBe(77.000)
        ->and($apLine->currency_code)->toBe('USD')
        ->and((float) $apLine->exchange_rate)->toBe(0.385)
        ->and($apLine->foreign_debit)->toBeNull()
        ->and((float) $apLine->foreign_credit)->toBe(200.000)
        ->and((float) $apLine->credit)->toBe(77.000);
});

test('deleting a posted GRN reverses its GL journal and keeps GRN deletion unblocked', function () {
    $po = PurchaseOrder::create([
        'po_number' => 'PO-P5-DEL-01',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);

    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->productA->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 5,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 5,
        'quantity_received' => 0,
        'unit_cost' => 10.000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-P5-DEL-01')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-P5-DEL-01')->firstOrFail();
    $origJournal = JournalEntry::where('source_type', 'GOODS_RECEIPT')
        ->where('source_id', $grn->grn_id)
        ->firstOrFail();

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('confirmDelete', $grn->grn_id)
        ->call('executeDeleteItem')
        ->assertHasNoErrors();

    expect(GoodsReceiptNote::find($grn->grn_id))->toBeNull();

    $origJournal->refresh();
    $rev = JournalEntry::where('reversed_of_journal_id', $origJournal->journal_id)->first();
    expect($origJournal->status)->toBe('REVERSED')
        ->and($rev)->not->toBeNull()
        ->and($rev->status)->toBe('POSTED')
        ->and((float) $rev->total_debit)->toBe(50.000);
});

test('zero-value GRN posts nothing while missing mapping or missing cost logs FINANCE_POST_FAILED without blocking GRN', function () {
    // 1. Zero-value GRN (quantity_received = 0) -> no journal, no failure audit log
    $poZero = PurchaseOrder::create([
        'po_number' => 'PO-P5-ZERO-01',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    $poZeroItem = PurchaseOrderItem::create([
        'po_id' => $poZero->po_id,
        'product_id' => $this->productA->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 5,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 5,
        'quantity_received' => 0,
        'unit_cost' => 10.000,
    ]);

    $zeroComponent = Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-P5-ZERO-01')
        ->set('po_id', (string) $poZero->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02');

    $zeroItems = $zeroComponent->get('items');
    $zeroItems[0]['entered_quantity'] = 0;
    $zeroItems[0]['quantity_received'] = 0;
    $zeroComponent->set('items', $zeroItems)->call('saveGrn')->assertHasNoErrors();

    $zeroGrn = GoodsReceiptNote::where('grn_number', 'GRN-P5-ZERO-01')->firstOrFail();
    expect(JournalEntry::where('source_type', 'GOODS_RECEIPT')->where('source_id', $zeroGrn->grn_id)->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'FINANCE_POST_FAILED')->where('record_id', $zeroGrn->grn_id)->exists())->toBeFalse();

    // 2. Missing unit cost -> GRN still saves, logs FINANCE_POST_FAILED
    $poNoCost = PurchaseOrder::create([
        'po_number' => 'PO-P5-NOCOST-01',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $poNoCost->po_id,
        'product_id' => $this->productA->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 4,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 4,
        'quantity_received' => 0,
        'unit_cost' => 0.000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-P5-NOCOST-01')
        ->set('po_id', (string) $poNoCost->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $noCostGrn = GoodsReceiptNote::where('grn_number', 'GRN-P5-NOCOST-01')->firstOrFail();
    expect(JournalEntry::where('source_type', 'GOODS_RECEIPT')->where('source_id', $noCostGrn->grn_id)->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'FINANCE_POST_FAILED')
            ->where('record_table', 'goods_receipt_notes')
            ->where('record_id', $noCostGrn->grn_id)
            ->exists())->toBeTrue();

    // 3. Missing PURCHASE/PAYABLE mapping -> GRN still saves, logs FINANCE_POST_FAILED
    AccountMapping::where('module_code', 'PURCHASE')->where('mapping_key', 'PAYABLE')->delete();
    app(AccountMappingService::class)->clearCache();

    $poValid = PurchaseOrder::create([
        'po_number' => 'PO-P5-NOMAP-01',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $poValid->po_id,
        'product_id' => $this->productA->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 3,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 3,
        'quantity_received' => 0,
        'unit_cost' => 10.000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-P5-NOMAP-01')
        ->set('po_id', (string) $poValid->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    $noMapGrn = GoodsReceiptNote::where('grn_number', 'GRN-P5-NOMAP-01')->firstOrFail();
    expect(JournalEntry::where('source_type', 'GOODS_RECEIPT')->where('source_id', $noMapGrn->grn_id)->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'FINANCE_POST_FAILED')
            ->where('record_table', 'goods_receipt_notes')
            ->where('record_id', $noMapGrn->grn_id)
            ->exists())->toBeTrue();
});

test('duty assessment posts landed cost capitalizing duty plus other charges, is idempotent, and reposts on edit', function () {
    $po = PurchaseOrder::create([
        'po_number' => 'PO-P5-LC-01',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->productA->product_id, // 100% duty
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 10,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 10,
        'quantity_received' => 0,
        'unit_cost' => 100.000, // CIF = 1000.000, Duty = 1000.000
    ]);

    $shipment = ImportShipment::create([
        'shipment_ref' => 'SHP-P5-LC-01',
        'po_id' => $po->po_id,
        'port_of_entry' => 'Port of Salalah',
        'stage' => 'CUSTOMS_CLEARANCE',
        'bayan_declaration_no' => 'BAYAN-P5-01',
    ]);

    // Duty = 1000.000 + Port Handling 250.000 = 1250.000 capitalized
    Livewire::actingAs($this->admin)
        ->test(DutyAssessmentManagement::class)
        ->call('openCreateModal')
        ->set('shipment_id', (string) $shipment->shipment_id)
        ->set('assessed_date', '2026-12-02')
        ->set('cost_components', [
            ['charge_type' => 'Bayan Port Handling & Demurrage', 'amount' => '250.000', 'allocation_method' => 'BY_VALUE', 'is_auto_packing' => false],
        ])
        ->call('saveAssessment')
        ->assertHasNoErrors();

    $assessment = DutyAssessment::where('shipment_id', $shipment->shipment_id)->latest('assessment_id')->firstOrFail();

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'LANDED_COST')
        ->where('source_id', $assessment->assessment_id)
        ->where('status', 'POSTED')
        ->first();

    expect($journal)->not->toBeNull()
        ->and((int) $journal->branch_id)->toBe((int) $this->branch->branch_id)
        ->and((float) $journal->total_debit)->toBe(1250.000)
        ->and((float) $journal->total_credit)->toBe(1250.000)
        ->and((float) $journal->lines->firstWhere('account_id', $this->accounts['1140'])?->debit)->toBe(1250.000)
        ->and((float) $journal->lines->firstWhere('account_id', $this->accounts['2130'])?->credit)->toBe(1250.000);

    // Idempotent second call
    $again = app(FinancePostingService::class)->postLandedCost($assessment);
    expect($again->journal_id)->toBe($journal->journal_id)
        ->and(JournalEntry::where('source_type', 'LANDED_COST')->where('source_id', $assessment->assessment_id)->count())->toBe(1);

    // Edit assessment: add 150 Freight -> total duty + charges = 1400.000
    Livewire::actingAs($this->admin)
        ->test(DutyAssessmentManagement::class)
        ->call('openEditModal', $assessment->assessment_id)
        ->set('cost_components', [
            ['charge_type' => 'Bayan Port Handling & Demurrage', 'amount' => '250.000', 'allocation_method' => 'BY_VALUE', 'is_auto_packing' => false],
            ['charge_type' => 'Freight & Marine Transport', 'amount' => '150.000', 'allocation_method' => 'BY_VALUE', 'is_auto_packing' => false],
        ])
        ->call('saveAssessment')
        ->assertHasNoErrors();

    $oldJournal = $journal->fresh();
    $rev = JournalEntry::where('reversed_of_journal_id', $oldJournal->journal_id)->first();
    $newJournal = JournalEntry::with('lines')
        ->where('source_type', 'LANDED_COST')
        ->where('source_id', $assessment->assessment_id)
        ->where('status', 'POSTED')
        ->first();

    expect($oldJournal->status)->toBe('REVERSED')
        ->and($rev)->not->toBeNull()
        ->and($rev->status)->toBe('POSTED')
        ->and($newJournal)->not->toBeNull()
        ->and($newJournal->journal_id)->not->toBe($oldJournal->journal_id)
        ->and((float) $newJournal->total_debit)->toBe(1400.000)
        ->and((float) $newJournal->lines->firstWhere('account_id', $this->accounts['1140'])?->debit)->toBe(1400.000)
        ->and((float) $newJournal->lines->firstWhere('account_id', $this->accounts['2130'])?->credit)->toBe(1400.000);
});

test('missing IMPORT_CHARGES_PAYABLE mapping logs FINANCE_POST_FAILED without blocking duty assessment save', function () {
    AccountMapping::where('module_code', 'PURCHASE')->where('mapping_key', 'IMPORT_CHARGES_PAYABLE')->delete();
    app(AccountMappingService::class)->clearCache();

    $po = PurchaseOrder::create([
        'po_number' => 'PO-P5-LC-NOMAP',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->productB->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 5,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 5,
        'quantity_received' => 0,
        'unit_cost' => 20.000,
    ]);
    $shipment = ImportShipment::create([
        'shipment_ref' => 'SHP-P5-LC-NOMAP',
        'po_id' => $po->po_id,
        'port_of_entry' => 'Port of Salalah',
        'stage' => 'CUSTOMS_CLEARANCE',
    ]);

    Livewire::actingAs($this->admin)
        ->test(DutyAssessmentManagement::class)
        ->call('openCreateModal')
        ->set('shipment_id', (string) $shipment->shipment_id)
        ->set('assessed_date', '2026-12-02')
        ->call('saveAssessment')
        ->assertHasNoErrors();

    $assessment = DutyAssessment::where('shipment_id', $shipment->shipment_id)->latest('assessment_id')->firstOrFail();

    expect(JournalEntry::where('source_type', 'LANDED_COST')->where('source_id', $assessment->assessment_id)->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'FINANCE_POST_FAILED')
            ->where('record_table', 'duty_assessments')
            ->where('record_id', $assessment->assessment_id)
            ->exists())->toBeTrue();
});

test('finance:post-pending posts backlog GRNs and duty assessments with dry-run counts and idempotency', function () {
    config(['finance.auto_post' => false]);

    $po = PurchaseOrder::create([
        'po_number' => 'PO-P5-BKLG-01',
        'supplier_id' => $this->supplierOmr->supplier_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
        'order_date' => '2026-12-01',
        'currency_code' => 'OMR',
        'status' => 'APPROVED',
        'created_by' => $this->admin->user_id,
    ]);
    PurchaseOrderItem::create([
        'po_id' => $po->po_id,
        'product_id' => $this->productB->product_id,
        'entered_uom_id' => $this->uom->uom_id,
        'entered_quantity' => 10,
        'conversion_factor' => 1.0,
        'quantity_ordered' => 10,
        'quantity_received' => 0,
        'unit_cost' => 10.000,
    ]);
    $shipment = ImportShipment::create([
        'shipment_ref' => 'SHP-P5-BKLG-01',
        'po_id' => $po->po_id,
        'port_of_entry' => 'Port of Salalah',
        'stage' => 'CUSTOMS_CLEARANCE',
    ]);

    Livewire::actingAs($this->admin)
        ->test(GoodsReceiptManagement::class)
        ->call('openCreateModal')
        ->set('grn_number', 'GRN-P5-BKLG-01')
        ->set('po_id', (string) $po->po_id)
        ->set('warehouse_id', (string) $this->warehouse->warehouse_id)
        ->set('received_date', '2026-12-02')
        ->call('saveGrn')
        ->assertHasNoErrors();

    Livewire::actingAs($this->admin)
        ->test(DutyAssessmentManagement::class)
        ->call('openCreateModal')
        ->set('shipment_id', (string) $shipment->shipment_id)
        ->set('assessed_date', '2026-12-02')
        ->set('cost_components', [
            ['charge_type' => 'Customs Clearance & Brokerage Fee', 'amount' => '80.000', 'allocation_method' => 'BY_VALUE', 'is_auto_packing' => false],
        ])
        ->call('saveAssessment')
        ->assertHasNoErrors();

    $grn = GoodsReceiptNote::where('grn_number', 'GRN-P5-BKLG-01')->firstOrFail();
    $assessment = DutyAssessment::where('shipment_id', $shipment->shipment_id)->latest('assessment_id')->firstOrFail();

    expect(JournalEntry::count())->toBe(0);

    config(['finance.auto_post' => true]);

    // Dry run reports Goods Receipts: pending 1 and Duty Assessments: pending 1 (total 2) without posting
    $this->artisan('finance:post-pending', ['--from' => '2026-12-01', '--to' => '2026-12-31', '--dry-run' => true])
        ->expectsOutputToContain('Goods Receipts: pending 1, already posted 0')
        ->expectsOutputToContain('Duty Assessments: pending 1, already posted 0')
        ->expectsOutputToContain('Totals: pending 2, posted 0, already posted 0, failed 0')
        ->assertExitCode(0);

    expect(JournalEntry::count())->toBe(0);

    // Real run posts both
    $this->artisan('finance:post-pending', ['--from' => '2026-12-01', '--to' => '2026-12-31'])
        ->expectsOutputToContain('Totals: posted 2, already posted 0, failed 0')
        ->assertExitCode(0);

    expect(JournalEntry::where('source_type', 'GOODS_RECEIPT')->where('source_id', $grn->grn_id)->where('status', 'POSTED')->count())->toBe(1)
        ->and(JournalEntry::where('source_type', 'LANDED_COST')->where('source_id', $assessment->assessment_id)->where('status', 'POSTED')->count())->toBe(1);

    // Idempotent second run
    $this->artisan('finance:post-pending', ['--from' => '2026-12-01', '--to' => '2026-12-31'])
        ->expectsOutputToContain('Totals: posted 0, already posted 2, failed 0')
        ->assertExitCode(0);
});
