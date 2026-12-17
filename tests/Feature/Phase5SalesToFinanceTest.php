<?php

use App\Livewire\Sales\Wholesale\CustomerCreditManagement;
use App\Models\AccountMapping;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Promotion;
use App\Models\PromotionItem;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Vessel;
use App\Models\Warehouse;
use App\Services\AccountMappingService;
use App\Services\DeliveryNoteService;
use App\Services\FinancePostingService;
use App\Services\HarborRequisitionService;
use App\Services\InvoiceService;
use App\Services\LedgerService;
use App\Services\OnlineOrderService;
use App\Services\PosCheckoutService;
use App\Services\SalesOrderService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-02 10:00:00');
    config(['finance.auto_post' => true, 'ecommerce.enabled' => true]);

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

    $this->vatZero = TaxVatRate::firstOrCreate(
        ['rate_percent' => 0.00],
        ['tax_name' => 'Zero Rated VAT', 'tax_type' => 'ZERO_RATED', 'effective_from' => '2021-04-16', 'is_active' => true]
    );
    $this->vatStandard = TaxVatRate::firstOrCreate(
        ['rate_percent' => 5.00],
        ['tax_name' => 'Standard VAT 5%', 'tax_type' => 'VAT', 'effective_from' => '2021-04-16', 'is_active' => true]
    );

    $this->uomPiece = Uom::firstOrCreate(
        ['uom_code' => 'PCS'],
        ['uom_name' => 'Pieces', 'is_active' => true]
    );

    $this->retailWarehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->orderBy('warehouse_id')
        ->first()
        ?? Warehouse::create([
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_code' => 'WH-P5-RET',
            'warehouse_name' => 'Muscat Phase5 Retail Warehouse',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]);

    $this->groceryWarehouse = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-P5-GROC'],
        [
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_name' => 'Muscat Phase5 Grocery Warehouse',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'GROCERY',
            'is_active' => true,
        ]
    );

    $this->retailCounter = Counter::firstOrCreate(
        ['counter_code' => 'CNT-P5-RET'],
        [
            'branch_id' => $this->branch->branch_id,
            'counter_name' => 'Phase5 Retail Counter',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]
    );

    $this->groceryCounter = Counter::firstOrCreate(
        ['counter_code' => 'CNT-P5-GROC'],
        [
            'branch_id' => $this->branch->branch_id,
            'counter_name' => 'Phase5 Grocery Counter',
            'sales_channel' => 'GROCERY',
            'is_active' => true,
        ]
    );

    $this->groceryCat = ProductCategory::create([
        'category_code' => 'CAT-P5-GROC',
        'category_name' => 'Phase5 Grocery',
        'is_active' => true,
        'grocery_allowed' => true,
        'ecommerce_allowed' => true,
    ]);

    $this->retailCat = ProductCategory::create([
        'category_code' => 'CAT-P5-RET',
        'category_name' => 'Phase5 General Retail',
        'is_active' => true,
        'grocery_allowed' => false,
        'ecommerce_allowed' => true,
    ]);

    $this->retailProduct = Product::create([
        'sku_code' => 'P5-RET-001',
        'product_name' => 'Crystal Tumbler Set',
        'category_id' => $this->retailCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
        'cost_price' => 5.000,
        'selling_price' => 10.000,
        'is_permit_required' => false,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    ProductPricingTier::create([
        'product_id' => $this->retailProduct->product_id,
        'price_tier' => 'RETAIL',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);
    ProductPricingTier::create([
        'product_id' => $this->retailProduct->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);

    $this->zeroProduct = Product::create([
        'sku_code' => 'P5-GROC-ZERO',
        'product_name' => 'Whole Wheat Bread',
        'category_id' => $this->groceryCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatZero->tax_rate_id,
        'cost_price' => 1.000,
        'selling_price' => 2.000,
        'is_permit_required' => false,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    $this->fiveGroceryProduct = Product::create([
        'sku_code' => 'P5-GROC-FIVE',
        'product_name' => 'Sparkling Apple Juice',
        'category_id' => $this->groceryCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
        'cost_price' => 1.500,
        'selling_price' => 4.000,
        'is_permit_required' => false,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    $ledger = app(StockLedgerService::class);

    $retailBatch = StockBatch::create([
        'batch_number' => 'P5-BATCH-RET-01',
        'product_id' => $this->retailProduct->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-06-01',
    ]);
    $ledger->recordIntake($this->retailWarehouse->warehouse_id, $this->retailProduct->product_id, $retailBatch->batch_id, 200);

    $breadBatch = StockBatch::create([
        'batch_number' => 'P5-BATCH-ZERO-01',
        'product_id' => $this->zeroProduct->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-06-01',
    ]);
    $ledger->recordIntake($this->groceryWarehouse->warehouse_id, $this->zeroProduct->product_id, $breadBatch->batch_id, 100);

    $juiceBatch = StockBatch::create([
        'batch_number' => 'P5-BATCH-FIVE-01',
        'product_id' => $this->fiveGroceryProduct->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-06-01',
    ]);
    $ledger->recordIntake($this->groceryWarehouse->warehouse_id, $this->fiveGroceryProduct->product_id, $juiceBatch->batch_id, 100);
    $ledger->recordIntake($this->retailWarehouse->warehouse_id, $this->fiveGroceryProduct->product_id, $juiceBatch->batch_id, 100);

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

test('retail CASH checkout posts balanced journal entry (Dr Cash / Cr Sales / Cr Output VAT)', function () {
    $shift = app(ShiftService::class)->open($this->admin, $this->retailCounter->counter_id, 50.000);

    $sale = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 2, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 25.000]
    );

    expect((float) $sale->subtotal)->toBe(20.000)
        ->and((float) $sale->vat_total)->toBe(1.000)
        ->and((float) $sale->grand_total)->toBe(21.000);

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'RETAIL_SALE')
        ->where('source_id', $sale->id)
        ->first();

    expect($journal)->not->toBeNull()
        ->and($journal->status)->toBe('POSTED')
        ->and($journal->branch_id)->toBe($this->branch->branch_id)
        ->and((float) $journal->total_debit)->toBe(21.000)
        ->and((float) $journal->total_credit)->toBe(21.000);

    $cashLine = $journal->lines->firstWhere('account_id', $this->accounts['1110']);
    $salesLine = $journal->lines->firstWhere('account_id', $this->accounts['4110']);
    $vatLine = $journal->lines->firstWhere('account_id', $this->accounts['2120']);

    expect((float) $cashLine->debit)->toBe(21.000)
        ->and((float) $cashLine->credit)->toBe(0.000)
        ->and((float) $salesLine->credit)->toBe(20.000)
        ->and((float) $vatLine->credit)->toBe(1.000)
        ->and($vatLine->vat_type)->toBe('OUTPUT')
        ->and((float) $vatLine->tax_base)->toBe(20.000)
        ->and((float) $vatLine->tax_amount)->toBe(1.000);

    expect((int) $shift->fresh()->shift_id)->toBe((int) $sale->cashier_shift_id);
});

test('retail CARD checkout posts debit to Bank account', function () {
    app(ShiftService::class)->open($this->admin, $this->retailCounter->counter_id, 10.000);

    $sale = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CARD', 'card_amount' => 10.500, 'card_reference' => 'TXN-8812']
    );

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'RETAIL_SALE')
        ->where('source_id', $sale->id)
        ->firstOrFail();

    $bankLine = $journal->lines->firstWhere('account_id', $this->accounts['1120']);
    $cashLine = $journal->lines->firstWhere('account_id', $this->accounts['1110']);

    expect($cashLine)->toBeNull()
        ->and($bankLine)->not->toBeNull()
        ->and((float) $bankLine->debit)->toBe(10.500);
});

test('retail SPLIT checkout debits Cash for grand_total minus card_amount and Bank for card_amount', function () {
    app(ShiftService::class)->open($this->admin, $this->retailCounter->counter_id, 20.000);

    // 2 x 10.000 + 5% VAT = 21.000 grand_total; pay 6.000 by CARD and tender 20.000 CASH (change = 5.000 -> net cash = 15.000)
    $sale = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 2, 'unit_price' => 10.000]],
        ['method' => 'SPLIT', 'cash_amount' => 20.000, 'card_amount' => 6.000, 'card_reference' => 'SPL-01']
    );

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'RETAIL_SALE')
        ->where('source_id', $sale->id)
        ->firstOrFail();

    $cashLine = $journal->lines->firstWhere('account_id', $this->accounts['1110']);
    $bankLine = $journal->lines->firstWhere('account_id', $this->accounts['1120']);

    expect((float) $cashLine->debit)->toBe(15.000)
        ->and((float) $bankLine->debit)->toBe(6.000)
        ->and((float) $journal->total_debit)->toBe(21.000)
        ->and((float) $journal->total_credit)->toBe(21.000);
});

test('grocery checkout with mixed 5% and 0% VAT items posts separate revenue lines and zero-rated metadata', function () {
    app(ShiftService::class)->open($this->admin, $this->groceryCounter->counter_id, 20.000);

    $sale = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->groceryCounter,
        [
            ['product_id' => $this->zeroProduct->product_id, 'quantity' => 2, 'unit_price' => 2.000],       // 4.000 net, 0.000 VAT
            ['product_id' => $this->fiveGroceryProduct->product_id, 'quantity' => 1, 'unit_price' => 4.000], // 4.000 net, 0.200 VAT
        ],
        ['method' => 'CASH', 'cash_amount' => 10.000]
    );

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'RETAIL_SALE')
        ->where('source_id', $sale->id)
        ->firstOrFail();

    $salesLines = $journal->lines->where('account_id', $this->accounts['4110'])->values();
    $vatLines = $journal->lines->where('account_id', $this->accounts['2120'])->values();

    expect($salesLines)->toHaveCount(2)
        ->and($vatLines)->toHaveCount(1);

    $zeroSalesLine = $salesLines->first(fn ($line) => $line->vat_type === 'OUTPUT');
    expect($zeroSalesLine)->not->toBeNull()
        ->and((float) $zeroSalesLine->credit)->toBe(4.000)
        ->and((float) $zeroSalesLine->tax_base)->toBe(4.000)
        ->and((float) $zeroSalesLine->tax_amount)->toBe(0.000)
        ->and((int) $zeroSalesLine->tax_rate_id)->toBe((int) $this->vatZero->tax_rate_id);

    $vatLine = $vatLines->first();
    expect((float) $vatLine->credit)->toBe(0.200)
        ->and((float) $vatLine->tax_base)->toBe(4.000)
        ->and((float) $vatLine->tax_amount)->toBe(0.200);
});

test('retail checkout with promotion discount posts net revenue and VAT after discount', function () {
    $promo = Promotion::create([
        'promo_code' => 'PROMO-P5-20',
        'promo_name' => '20% Off Tumbler',
        'promo_type' => 'PERCENT_OFF',
        'discount_value' => 20.000,
        'min_quantity' => 1,
        'repeatable' => true,
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-31',
        'priority' => 10,
        'is_stackable' => false,
        'is_active' => true,
    ]);
    PromotionItem::create([
        'promotion_id' => $promo->promotion_id,
        'role' => 'TARGET',
        'product_id' => $this->retailProduct->product_id,
        'quantity' => 1,
    ]);

    app(ShiftService::class)->open($this->admin, $this->retailCounter->counter_id, 10.000);

    // 1 x 10.000 less 20% = 8.000 net + 5% VAT (0.400) = 8.400 grand_total
    $sale = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 10.000]
    );

    expect((float) $sale->discount_total)->toBe(2.000)
        ->and((float) $sale->vat_total)->toBe(0.400)
        ->and((float) $sale->grand_total)->toBe(8.400);

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'RETAIL_SALE')
        ->where('source_id', $sale->id)
        ->firstOrFail();

    expect((float) $journal->total_debit)->toBe(8.400)
        ->and((float) $journal->total_credit)->toBe(8.400)
        ->and((float) $journal->lines->firstWhere('account_id', $this->accounts['4110'])->credit)->toBe(8.000)
        ->and((float) $journal->lines->firstWhere('account_id', $this->accounts['2120'])->credit)->toBe(0.400);
});

test('voiding a retail sale reverses its journal entry and LedgerService nets balances to zero', function () {
    app(ShiftService::class)->open($this->admin, $this->retailCounter->counter_id, 10.000);

    $checkout = app(PosCheckoutService::class);
    $sale = $checkout->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 15.000]
    );

    $original = JournalEntry::where('source_type', 'RETAIL_SALE')
        ->where('source_id', $sale->id)
        ->firstOrFail();

    $checkout->void($sale, 'Cashier input error', $this->admin);

    $original->refresh();
    $reversal = JournalEntry::where('reversed_of_journal_id', $original->journal_id)->first();

    expect($original->status)->toBe('REVERSED')
        ->and($reversal)->not->toBeNull()
        ->and($reversal->status)->toBe('POSTED')
        ->and((float) $reversal->total_debit)->toBe(10.500);

    $ledger = app(LedgerService::class);
    foreach (['1110', '4110', '2120'] as $code) {
        $result = $ledger->accountLedger($this->accounts[$code], '2026-12-01', '2026-12-31');
        expect((float) $result['closing_balance'])->toBe(0.000);
    }
});

test('cashier shift close posts SHORT and OVER variances within threshold and skips BALANCED', function () {
    $shiftService = app(ShiftService::class);

    // 1. BALANCED shift (opening 50.000, cash 50.000 -> variance 0)
    $balanced = $shiftService->open($this->admin, $this->retailCounter->counter_id, 50.000);
    $shiftService->close($balanced, 50.000, 0.000, 'Balanced close', 5.000, $this->admin);
    expect($balanced->fresh()->variance_status)->toBe('BALANCED')
        ->and(JournalEntry::where('source_type', 'SHIFT_VARIANCE')->where('source_id', $balanced->shift_id)->exists())->toBeFalse();

    // 2. SHORT shift (opening 50.000, counted 47.500 -> variance -2.500 -> Dr 5210, Cr 1110)
    $shortShift = $shiftService->open($this->admin, $this->retailCounter->counter_id, 50.000);
    $shiftService->close($shortShift, 47.500, 0.000, 'Short till', 5.000, $this->admin);
    $shortJournal = JournalEntry::with('lines')
        ->where('source_type', 'SHIFT_VARIANCE')
        ->where('source_id', $shortShift->shift_id)
        ->first();

    expect($shortShift->fresh()->variance_status)->toBe('SHORT')
        ->and($shortJournal)->not->toBeNull()
        ->and($shortJournal->status)->toBe('POSTED')
        ->and((float) $shortJournal->lines->firstWhere('account_id', $this->accounts['5210'])->debit)->toBe(2.500)
        ->and((float) $shortJournal->lines->firstWhere('account_id', $this->accounts['1110'])->credit)->toBe(2.500);

    // 3. OVER shift (opening 50.000, counted 52.000 -> variance +2.000 -> Dr 1110, Cr 5210)
    $overShift = $shiftService->open($this->admin, $this->retailCounter->counter_id, 50.000);
    $shiftService->close($overShift, 52.000, 0.000, 'Over till', 5.000, $this->admin);
    $overJournal = JournalEntry::with('lines')
        ->where('source_type', 'SHIFT_VARIANCE')
        ->where('source_id', $overShift->shift_id)
        ->first();

    expect($overShift->fresh()->variance_status)->toBe('OVER')
        ->and($overJournal)->not->toBeNull()
        ->and((float) $overJournal->lines->firstWhere('account_id', $this->accounts['1110'])->debit)->toBe(2.000)
        ->and((float) $overJournal->lines->firstWhere('account_id', $this->accounts['5210'])->credit)->toBe(2.000);
});

test('FLAGGED cashier shift posts variance only on approve() and never on reject()', function () {
    $shiftService = app(ShiftService::class);

    // Flagged then Approved
    $flaggedApprove = $shiftService->open($this->admin, $this->retailCounter->counter_id, 50.000);
    $shiftService->close($flaggedApprove, 38.000, 0.000, 'Large shortage', 5.000, $this->admin);

    expect($flaggedApprove->fresh()->variance_status)->toBe('FLAGGED')
        ->and(JournalEntry::where('source_type', 'SHIFT_VARIANCE')->where('source_id', $flaggedApprove->shift_id)->exists())->toBeFalse();

    $shiftService->approve($flaggedApprove->fresh(), $this->admin, 'Approved by manager');

    $approvedJournal = JournalEntry::with('lines')
        ->where('source_type', 'SHIFT_VARIANCE')
        ->where('source_id', $flaggedApprove->shift_id)
        ->first();

    expect($flaggedApprove->fresh()->variance_status)->toBe('APPROVED')
        ->and($flaggedApprove->fresh()->status)->toBe('RECONCILED')
        ->and($approvedJournal)->not->toBeNull()
        ->and((float) $approvedJournal->total_debit)->toBe(12.000)
        ->and((float) $approvedJournal->lines->firstWhere('account_id', $this->accounts['5210'])->debit)->toBe(12.000);

    // Flagged then Rejected -> must never post
    $flaggedReject = $shiftService->open($this->admin, $this->retailCounter->counter_id, 50.000);
    $shiftService->close($flaggedReject, 40.000, 0.000, 'Large shortage', 5.000, $this->admin);
    $shiftService->reject($flaggedReject->fresh(), $this->admin, 'Recount required');

    expect($flaggedReject->fresh()->variance_status)->toBe('REJECTED')
        ->and($flaggedReject->fresh()->status)->toBe('FLAGGED')
        ->and(JournalEntry::where('source_type', 'SHIFT_VARIANCE')->where('source_id', $flaggedReject->shift_id)->exists())->toBeFalse();
});

test('missing RETAIL SALES mapping does not block POS checkout and writes FINANCE_POST_FAILED audit log', function () {
    AccountMapping::where('module_code', 'RETAIL')->where('mapping_key', 'SALES')->delete();
    app(AccountMappingService::class)->clearCache();

    app(ShiftService::class)->open($this->admin, $this->retailCounter->counter_id, 10.000);

    $sale = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 15.000]
    );

    expect($sale->status)->toBe('COMPLETED')
        ->and(JournalEntry::where('source_type', 'RETAIL_SALE')->where('source_id', $sale->id)->exists())->toBeFalse();

    $audit = AuditLog::where('action', 'FINANCE_POST_FAILED')
        ->where('record_table', 'retail_sales')
        ->where('record_id', $sale->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->module_name)->toBe('Finance — Core Accounting');
});

test('finance.auto_post false skips posting and duplicate postRetailSale call is idempotent', function () {
    $shiftService = app(ShiftService::class);
    $checkout = app(PosCheckoutService::class);

    config(['finance.auto_post' => false]);

    $shift = $shiftService->open($this->admin, $this->retailCounter->counter_id, 50.000);
    $skippedSale = $checkout->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 15.000]
    );
    $shiftService->close($shift, 58.000, 0.000, 'Disabled auto post variance', 5.000, $this->admin);

    expect(JournalEntry::where('source_type', 'RETAIL_SALE')->where('source_id', $skippedSale->id)->exists())->toBeFalse()
        ->and(JournalEntry::where('source_type', 'SHIFT_VARIANCE')->where('source_id', $shift->shift_id)->exists())->toBeFalse();

    config(['finance.auto_post' => true]);

    $shiftService->open($this->admin, $this->retailCounter->counter_id, 20.000);
    $postedSale = $checkout->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 15.000]
    );

    $firstJournal = app(FinancePostingService::class)->postRetailSale($postedSale);
    $secondJournal = app(FinancePostingService::class)->postRetailSale($postedSale);

    expect($firstJournal)->not->toBeNull()
        ->and($secondJournal->journal_id)->toBe($firstJournal->journal_id)
        ->and(JournalEntry::where('source_type', 'RETAIL_SALE')->where('source_id', $postedSale->id)->count())->toBe(1);
});

test('wholesale invoice with 5% VAT and packing charge posts balanced journal entry', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-P5-WS',
        'customer_name' => 'Raysut Wholesale Co',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    // 5 x 10.000 = 50.000 items (VAT 2.500) + 10.000 packing (VAT 0.500) => subtotal 60.000, VAT 3.000, grand_total 63.000
    $so = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
        'packing_charge' => 10.000,
        'packing_vat_rate' => 5.00,
    ], [
        [
            'product_id' => $this->retailProduct->product_id,
            'quantity' => 5,
            'unit_price' => 10.000,
            'vat_rate' => 5.00,
        ],
    ], $this->admin);

    $soService->confirm($so, $this->admin);
    $dn = $dnService->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-5511', 'driver_name' => 'Salim'], $this->admin);

    $invoice = $invoiceService->postFromDeliveryNote($dn, $this->admin);

    expect((float) $invoice->grand_total)->toBe(63.000)
        ->and((float) $invoice->vat_total)->toBe(3.000);

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'SALES_INVOICE')
        ->where('source_id', $invoice->invoice_id)
        ->first();

    expect($journal)->not->toBeNull()
        ->and($journal->status)->toBe('POSTED')
        ->and((float) $journal->total_debit)->toBe(63.000)
        ->and((float) $journal->total_credit)->toBe(63.000)
        ->and((float) $journal->lines->firstWhere('account_id', $this->accounts['1130'])->debit)->toBe(63.000)
        ->and((float) $journal->lines->where('account_id', $this->accounts['4110'])->sum('credit'))->toBe(60.000)
        ->and((float) $journal->lines->firstWhere('account_id', $this->accounts['2120'])->credit)->toBe(3.000);
});

test('harbor invoice posts zero-rated sales revenue without Output VAT line', function () {
    $harborBranch = Branch::firstOrCreate(
        ['branch_code' => 'BR-P5-SLH'],
        [
            'company_id' => $this->branch->company_id,
            'branch_name' => 'Salalah Harbor P5',
            'branch_type' => 'HARBOR',
            'is_active' => true,
        ]
    );
    $bondedWh = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-P5-BOND'],
        [
            'company_id' => $this->branch->company_id,
            'branch_id' => $harborBranch->branch_id,
            'warehouse_name' => 'Salalah Bonded P5',
            'warehouse_type' => 'DUTY_FREE_BONDED',
            'is_active' => true,
        ]
    );
    $agent = Customer::create([
        'customer_code' => 'CUST-P5-HARB',
        'customer_name' => 'Arabian Sea Agents',
        'customer_type' => 'CORPORATE',
        'customer_segment' => 'HARBOR',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);
    $vessel = Vessel::create([
        'vessel_name' => 'MV Salalah Pearl',
        'imo_number' => 'IMO9876543',
        'call_sign' => 'A4SP1',
        'flag_country' => 'Oman',
        'vessel_type' => 'CARGO',
        'agent_customer_id' => $agent->customer_id,
        'is_active' => true,
    ]);

    $bondedBatch = StockBatch::create([
        'batch_number' => 'P5-BATCH-BOND-01',
        'product_id' => $this->retailProduct->product_id,
        'duty_status' => 'DUTY_FREE_BONDED',
        'expiry_date' => '2028-06-01',
    ]);
    app(StockLedgerService::class)->recordIntake(
        $bondedWh->warehouse_id,
        $this->retailProduct->product_id,
        $bondedBatch->batch_id,
        50
    );

    $harborService = app(HarborRequisitionService::class);
    $req = $harborService->create([
        'vessel_id' => $vessel->vessel_id,
        'agent_customer_id' => $agent->customer_id,
        'branch_id' => $harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => '2026-12-03',
    ], [
        [
            'product_id' => $this->retailProduct->product_id,
            'quantity' => 4,
            'unit_price' => 8.000,
            'vat_rate' => 0.00,
        ],
    ], $this->admin);

    $harborService->submit($req, $this->admin);
    $harborService->approve($req, $this->admin);
    $issued = $harborService->issue($req, $this->admin);
    $so = $issued->salesOrder;

    $dn = app(DeliveryNoteService::class)->createAndDispatch($so, [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 4],
    ], ['vehicle_no' => 'OM-PORT-5', 'driver_name' => 'Tariq'], $this->admin);

    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin);

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'SALES_INVOICE')
        ->where('source_id', $invoice->invoice_id)
        ->firstOrFail();

    $vatLine = $journal->lines->firstWhere('account_id', $this->accounts['2120']);
    $salesLine = $journal->lines->firstWhere('account_id', $this->accounts['4110']);

    expect($vatLine)->toBeNull()
        ->and((float) $journal->lines->firstWhere('account_id', $this->accounts['1130'])->debit)->toBe(32.000)
        ->and((float) $salesLine->credit)->toBe(32.000)
        ->and($salesLine->vat_type)->toBe('OUTPUT')
        ->and((float) $salesLine->tax_base)->toBe(32.000)
        ->and((float) $salesLine->tax_amount)->toBe(0.000)
        ->and((int) $salesLine->tax_rate_id)->toBe((int) $this->vatZero->tax_rate_id);
});

test('ecommerce online order dispatch invoice posts using GROCERY account mapping', function () {
    $arBase = ChartOfAccount::findOrFail($this->accounts['1130']);
    $ecomAr = ChartOfAccount::create([
        'account_code' => '1139',
        'account_name' => 'E-Commerce Receivable Test',
        'account_type_id' => $arBase->account_type_id,
        'account_group_id' => $arBase->account_group_id,
        'parent_account_id' => $arBase->parent_account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    AccountMapping::updateOrCreate(
        ['module_code' => 'GROCERY', 'mapping_key' => 'RECEIVABLE'],
        ['account_id' => $ecomAr->account_id]
    );
    app(AccountMappingService::class)->clearCache();

    $onlineService = app(OnlineOrderService::class);
    $order = $onlineService->create([
        'source' => 'WEB',
        'customer_name' => 'Amina Al-Zadjali',
        'customer_phone' => '96891112233',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Al Mouj',
        'payment_method' => 'COD',
        'delivery_fee' => 2.000,
        'items' => [
            ['sku_code' => $this->retailProduct->sku_code, 'quantity' => 1],
        ],
    ], $this->admin);

    $onlineService->confirm($order, $this->admin);
    $onlineService->pack($order, $this->admin);
    $dispatched = $onlineService->dispatch($order, 'Driver', 'OM-ECOM-1', $this->admin);

    $journal = JournalEntry::with('lines')
        ->where('source_type', 'SALES_INVOICE')
        ->where('source_id', $dispatched->invoice_id)
        ->first();

    expect($journal)->not->toBeNull()
        ->and($journal->lines->firstWhere('account_id', $ecomAr->account_id))->not->toBeNull()
        ->and($journal->lines->firstWhere('account_id', $this->accounts['1130']))->toBeNull();
});

test('voiding a posted invoice reverses its journal entry and blocks voiding when payment recorded', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-P5-VOID',
        'customer_name' => 'Muscat Distributors',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    // Invoice 1: void succeeds and reverses journal to 0 closing balance
    $so1 = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 2, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    $soService->confirm($so1, $this->admin);
    $dn1 = $dnService->createAndDispatch($so1->fresh(), [
        ['order_item_id' => $so1->items->first()->item_id, 'quantity' => 2],
    ], ['vehicle_no' => 'OM-10', 'driver_name' => 'A'], $this->admin);
    $inv1 = $invoiceService->postFromDeliveryNote($dn1, $this->admin);

    $orig = JournalEntry::where('source_type', 'SALES_INVOICE')->where('source_id', $inv1->invoice_id)->firstOrFail();
    $invoiceService->void($inv1->fresh(), $this->admin, 'Wrong customer billed');

    $orig->refresh();
    $rev = JournalEntry::where('reversed_of_journal_id', $orig->journal_id)->first();
    expect($orig->status)->toBe('REVERSED')
        ->and($rev)->not->toBeNull()
        ->and($rev->status)->toBe('POSTED');

    $ledger = app(LedgerService::class);
    foreach (['1130', '4110', '2120'] as $code) {
        expect((float) $ledger->accountLedger($this->accounts[$code], '2026-12-01', '2026-12-31')['closing_balance'])->toBe(0.000);
    }

    // Invoice 2: payment recorded -> void throws and journal stays POSTED
    $so2 = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    $soService->confirm($so2, $this->admin);
    $dn2 = $dnService->createAndDispatch($so2->fresh(), [
        ['order_item_id' => $so2->items->first()->item_id, 'quantity' => 1],
    ], ['vehicle_no' => 'OM-11', 'driver_name' => 'B'], $this->admin);
    $inv2 = $invoiceService->postFromDeliveryNote($dn2, $this->admin);

    $invoiceService->recordPayment($inv2->fresh(), [
        'amount' => 5.000,
        'payment_method' => 'CASH',
        'payment_date' => '2026-12-02',
    ], $this->admin);

    expect(fn () => $invoiceService->void($inv2->fresh(), $this->admin, 'Attempt after payment'))
        ->toThrow(Exception::class);

    $orig2 = JournalEntry::where('source_type', 'SALES_INVOICE')->where('source_id', $inv2->invoice_id)->firstOrFail();
    expect($orig2->status)->toBe('POSTED');
});

test('calling postSalesInvoice twice is idempotent and missing WHOLESALE RECEIVABLE does not block invoice posting', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-P5-IDEM',
        'customer_name' => 'Salalah Wholesalers',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    // 1. Idempotent postSalesInvoice
    $so1 = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    $soService->confirm($so1, $this->admin);
    $dn1 = $dnService->createAndDispatch($so1->fresh(), [
        ['order_item_id' => $so1->items->first()->item_id, 'quantity' => 1],
    ], ['vehicle_no' => 'OM-20', 'driver_name' => 'C'], $this->admin);
    $inv1 = $invoiceService->postFromDeliveryNote($dn1, $this->admin);

    $j1 = app(FinancePostingService::class)->postSalesInvoice($inv1);
    $j2 = app(FinancePostingService::class)->postSalesInvoice($inv1);
    expect($j2->journal_id)->toBe($j1->journal_id)
        ->and(JournalEntry::where('source_type', 'SALES_INVOICE')->where('source_id', $inv1->invoice_id)->count())->toBe(1);

    // 2. Missing WHOLESALE RECEIVABLE mapping -> invoice posts cleanly + FINANCE_POST_FAILED audit log
    AccountMapping::where('module_code', 'WHOLESALE')->where('mapping_key', 'RECEIVABLE')->delete();
    app(AccountMappingService::class)->clearCache();

    $so2 = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    $soService->confirm($so2, $this->admin);
    $dn2 = $dnService->createAndDispatch($so2->fresh(), [
        ['order_item_id' => $so2->items->first()->item_id, 'quantity' => 1],
    ], ['vehicle_no' => 'OM-21', 'driver_name' => 'D'], $this->admin);
    $inv2 = $invoiceService->postFromDeliveryNote($dn2, $this->admin);

    expect($inv2->status)->toBe('POSTED')
        ->and(JournalEntry::where('source_type', 'SALES_INVOICE')->where('source_id', $inv2->invoice_id)->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'FINANCE_POST_FAILED')
            ->where('record_table', 'sales_invoices')
            ->where('record_id', $inv2->invoice_id)
            ->exists())->toBeTrue();
});

test('FY 2027 fiscal year and 12 OPEN monthly periods exist and accept journal postings', function () {
    $fy2027 = FiscalYear::where('year_name', 'FY 2027')->first();

    expect($fy2027)->not->toBeNull()
        ->and($fy2027->status)->toBe('OPEN')
        ->and($fy2027->start_date->toDateString())->toBe('2027-01-01')
        ->and($fy2027->end_date->toDateString())->toBe('2027-12-31');

    $periods2027 = FiscalPeriod::where('fiscal_year_id', $fy2027->fiscal_year_id)
        ->orderBy('start_date')
        ->get();

    expect($periods2027)->toHaveCount(12)
        ->and($periods2027->every(fn ($p) => $p->status === 'OPEN'))->toBeTrue();

    // Travel to 2027-03-15 and checkout a POS sale
    $this->travelTo('2027-03-15 12:00:00');
    app(ShiftService::class)->open($this->admin, $this->retailCounter->counter_id, 10.000);
    $sale2027 = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 15.000]
    );

    $journal2027 = JournalEntry::where('source_type', 'RETAIL_SALE')
        ->where('source_id', $sale2027->id)
        ->first();

    expect($journal2027)->not->toBeNull()
        ->and($journal2027->journal_date->toDateString())->toBe('2027-03-15')
        ->and((int) $journal2027->fiscal_period_id)->toBe((int) $periods2027[2]->fiscal_period_id);
});

test('customer payment CASH posts Dr Cash Cr Receivable and BANK_TRANSFER and CHEQUE post Dr Bank Cr Receivable', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-P5-PAY',
        'customer_name' => 'Salalah Commercial Traders',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $soService = app(SalesOrderService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    // Invoice 1: 4 x 10.000 + 5% VAT = 42.000 -> pay 10.000 CASH, 12.000 BANK_TRANSFER, 20.000 CHEQUE
    $so = $soService->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 4, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    $soService->confirm($so, $this->admin);
    $dn = $dnService->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 4],
    ], ['vehicle_no' => 'OM-30', 'driver_name' => 'Khamis'], $this->admin);
    $invoice = $invoiceService->postFromDeliveryNote($dn, $this->admin);

    $cashPay = $invoiceService->recordPayment($invoice->fresh(), [
        'amount' => 10.000,
        'method' => 'CASH',
        'reference' => 'RCPT-001',
        'received_at' => '2026-12-03 09:00:00',
    ], $this->admin);

    $cashJournal = JournalEntry::with('lines')
        ->where('source_type', 'CUSTOMER_PAYMENT')
        ->where('source_id', $cashPay->payment_id)
        ->first();

    expect($cashJournal)->not->toBeNull()
        ->and($cashJournal->status)->toBe('POSTED')
        ->and($cashJournal->journal_date->toDateString())->toBe('2026-12-03')
        ->and($cashJournal->narration)->toStartWith('Payment Receipt RCT-')
        ->and($cashJournal->narration)->toEndWith("for invoice {$invoice->invoice_no}")
        ->and((float) $cashJournal->lines->firstWhere('account_id', $this->accounts['1110'])->debit)->toBe(10.000)
        ->and((float) $cashJournal->lines->firstWhere('account_id', $this->accounts['1130'])->credit)->toBe(10.000);

    $bankPay = $invoiceService->recordPayment($invoice->fresh(), [
        'amount' => 12.000,
        'method' => 'BANK_TRANSFER',
        'received_at' => '2026-12-04 11:00:00',
    ], $this->admin);

    $bankJournal = JournalEntry::with('lines')
        ->where('source_type', 'CUSTOMER_PAYMENT')
        ->where('source_id', $bankPay->payment_id)
        ->first();

    expect($bankJournal)->not->toBeNull()
        ->and($bankJournal->narration)->toStartWith('Payment Receipt RCT-')
        ->and($bankJournal->narration)->toEndWith("for invoice {$invoice->invoice_no}")
        ->and((float) $bankJournal->lines->firstWhere('account_id', $this->accounts['1120'])->debit)->toBe(12.000)
        ->and((float) $bankJournal->lines->firstWhere('account_id', $this->accounts['1130'])->credit)->toBe(12.000);

    $chequePay = $invoiceService->recordPayment($invoice->fresh(), [
        'amount' => 20.000,
        'method' => 'CHEQUE',
        'reference' => 'CHQ-771',
        'received_at' => '2026-12-05 14:00:00',
    ], $this->admin);

    $chequeJournal = JournalEntry::with('lines')
        ->where('source_type', 'CUSTOMER_PAYMENT')
        ->where('source_id', $chequePay->payment_id)
        ->first();

    expect($chequeJournal)->not->toBeNull()
        ->and((float) $chequeJournal->lines->firstWhere('account_id', $this->accounts['1120'])->debit)->toBe(20.000)
        ->and((float) $chequeJournal->lines->firstWhere('account_id', $this->accounts['1130'])->credit)->toBe(20.000);
});

test('partial then full customer payment posts two journals and nets receivable GL to zero', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-P5-PARTIAL',
        'customer_name' => 'Barka Trading LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 2, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 2],
    ], ['vehicle_no' => 'OM-31', 'driver_name' => 'Salim'], $this->admin);
    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin); // 21.000

    $p1 = app(InvoiceService::class)->recordPayment($invoice->fresh(), [
        'amount' => 8.000,
        'method' => 'CASH',
        'reference' => 'PART-1',
    ], $this->admin);

    $ledger = app(LedgerService::class);
    $midBalance = $ledger->accountLedger($this->accounts['1130'], '2026-12-01', '2026-12-31');
    expect((float) $midBalance['closing_balance'])->toBe(13.000); // 21.000 invoice - 8.000 payment

    $p2 = app(InvoiceService::class)->recordPayment($invoice->fresh(), [
        'amount' => 13.000,
        'method' => 'BANK_TRANSFER',
        'reference' => 'PART-2',
    ], $this->admin);

    expect(JournalEntry::where('source_type', 'CUSTOMER_PAYMENT')->whereIn('source_id', [$p1->payment_id, $p2->payment_id])->count())->toBe(2)
        ->and($invoice->fresh()->status)->toBe('PAID');

    $finalBalance = $ledger->accountLedger($this->accounts['1130'], '2026-12-01', '2026-12-31');
    expect((float) $finalBalance['closing_balance'])->toBe(0.000);
});

test('prepaid online order dispatch posts payment journal and clears GROCERY receivable', function () {
    $arBase = ChartOfAccount::findOrFail($this->accounts['1130']);
    $ecomAr = ChartOfAccount::create([
        'account_code' => '1138',
        'account_name' => 'E-Commerce Receivable Pay Test',
        'account_type_id' => $arBase->account_type_id,
        'account_group_id' => $arBase->account_group_id,
        'parent_account_id' => $arBase->parent_account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    AccountMapping::updateOrCreate(
        ['module_code' => 'GROCERY', 'mapping_key' => 'RECEIVABLE'],
        ['account_id' => $ecomAr->account_id]
    );
    app(AccountMappingService::class)->clearCache();

    $onlineService = app(OnlineOrderService::class);
    $order = $onlineService->create([
        'source' => 'WEB',
        'customer_name' => 'Huda Al-Hinai',
        'customer_phone' => '96892223344',
        'delivery_method' => 'DELIVERY',
        'delivery_address' => 'Shatti Al Qurum',
        'payment_method' => 'PREPAID',
        'payment_status' => 'PAID',
        'external_ref' => 'GW-9988',
        'delivery_fee' => 2.000,
        'items' => [
            ['sku_code' => $this->retailProduct->sku_code, 'quantity' => 1],
        ],
    ], $this->admin);

    $onlineService->confirm($order, $this->admin);
    $onlineService->pack($order, $this->admin);
    $dispatched = $onlineService->dispatch($order, 'Khalid', 'OM-PRE-1', $this->admin);

    $payment = CustomerPayment::where('invoice_id', $dispatched->invoice_id)->firstOrFail();
    $payJournal = JournalEntry::with('lines')
        ->where('source_type', 'CUSTOMER_PAYMENT')
        ->where('source_id', $payment->payment_id)
        ->first();

    expect($payJournal)->not->toBeNull()
        ->and($payJournal->status)->toBe('POSTED')
        ->and((float) $payJournal->lines->firstWhere('account_id', $this->accounts['1120'])->debit)->toBe((float) $payment->amount)
        ->and((float) $payJournal->lines->firstWhere('account_id', $ecomAr->account_id)->credit)->toBe((float) $payment->amount);

    $ecomBalance = app(LedgerService::class)->accountLedger($ecomAr->account_id, '2026-12-01', '2026-12-31');
    expect((float) $ecomBalance['closing_balance'])->toBe(0.000);
});

test('customer-credit screen payment posts GL journal and nets receivable ledger', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-P5-SCREEN',
        'customer_name' => 'Musandam Hospitality',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 2, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 2],
    ], ['vehicle_no' => 'OM-35', 'driver_name' => 'Majid'], $this->admin);
    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin); // 21.000

    Livewire::actingAs($this->admin)
        ->test(CustomerCreditManagement::class)
        ->call('openPaymentModal', $customer->customer_id)
        ->set('paymentInvoiceId', $invoice->invoice_id)
        ->set('paymentAmount', 11.000)
        ->set('paymentMethod', 'BANK_TRANSFER')
        ->set('paymentReference', 'CC-SCR-01')
        ->call('saveCustomerPayment')
        ->assertHasNoErrors();

    $payment = CustomerPayment::where('invoice_id', $invoice->invoice_id)->firstOrFail();
    $journal = JournalEntry::with('lines')
        ->where('source_type', 'CUSTOMER_PAYMENT')
        ->where('source_id', $payment->payment_id)
        ->first();

    expect($journal)->not->toBeNull()
        ->and($journal->narration)->toStartWith('Payment Receipt RCT-')
        ->and($journal->narration)->toEndWith("for invoice {$invoice->invoice_no}")
        ->and((float) $journal->lines->firstWhere('account_id', $this->accounts['1120'])->debit)->toBe(11.000)
        ->and((float) $journal->lines->firstWhere('account_id', $this->accounts['1130'])->credit)->toBe(11.000);

    $ledgerClosing = app(LedgerService::class)->accountLedger($this->accounts['1130'], '2026-12-01', '2026-12-31')['closing_balance'];
    expect((float) $ledgerClosing)->toBe(10.000); // 21.000 - 11.000
});

test('finance:post-pending posts backlog from when auto_post was false, supports dry-run and is idempotent', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-P5-BACKLOG',
        'customer_name' => 'Sohar Supply Co',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    // Missing options fail validation
    $this->artisan('finance:post-pending')->assertExitCode(1);

    config(['finance.auto_post' => false]);

    // 1. Pending POS retail sale
    app(ShiftService::class)->open($this->admin, $this->retailCounter->counter_id, 20.000);
    $sale = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 15.000]
    );

    // 2. Pending Wholesale invoice + payment
    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 2, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 2],
    ], ['vehicle_no' => 'OM-40', 'driver_name' => 'Nasser'], $this->admin);
    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin);
    $payment = app(InvoiceService::class)->recordPayment($invoice->fresh(), [
        'amount' => 10.000,
        'method' => 'BANK_TRANSFER',
        'reference' => 'BKLG-01',
    ], $this->admin);

    expect(JournalEntry::count())->toBe(0);

    config(['finance.auto_post' => true]);

    // Dry run posts nothing and reports pending = 3
    $this->artisan('finance:post-pending', ['--from' => '2026-12-01', '--to' => '2026-12-31', '--dry-run' => true])
        ->expectsOutputToContain('pending 3')
        ->assertExitCode(0);

    expect(JournalEntry::count())->toBe(0);

    // Real run posts all 3
    $this->artisan('finance:post-pending', ['--from' => '2026-12-01', '--to' => '2026-12-31'])
        ->expectsOutputToContain('posted 3, already posted 0, failed 0')
        ->assertExitCode(0);

    expect(JournalEntry::where('source_type', 'RETAIL_SALE')->where('source_id', $sale->id)->where('status', 'POSTED')->count())->toBe(1)
        ->and(JournalEntry::where('source_type', 'SALES_INVOICE')->where('source_id', $invoice->invoice_id)->where('status', 'POSTED')->count())->toBe(1)
        ->and(JournalEntry::where('source_type', 'CUSTOMER_PAYMENT')->where('source_id', $payment->payment_id)->where('status', 'POSTED')->count())->toBe(1);

    // Second run is idempotent: posted 0, already posted 3
    $this->artisan('finance:post-pending', ['--from' => '2026-12-01', '--to' => '2026-12-31'])
        ->expectsOutputToContain('posted 0, already posted 3, failed 0')
        ->assertExitCode(0);

    expect(JournalEntry::count())->toBe(3);

    // Failure during batch is counted and logged via FINANCE_POST_FAILED
    AccountMapping::where('module_code', 'RETAIL')->where('mapping_key', 'SALES')->delete();
    app(AccountMappingService::class)->clearCache();

    config(['finance.auto_post' => false]);
    $failedSale = app(PosCheckoutService::class)->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $this->retailProduct->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 15.000]
    );
    config(['finance.auto_post' => true]);

    $this->artisan('finance:post-pending', ['--from' => '2026-12-01', '--to' => '2026-12-31'])
        ->expectsOutputToContain('posted 0, already posted 3, failed 1')
        ->assertExitCode(0);

    expect(AuditLog::where('action', 'FINANCE_POST_FAILED')
        ->where('record_table', 'retail_sales')
        ->where('record_id', $failedSale->id)
        ->exists())->toBeTrue();
});

test('harbor invoice and customer payment use WHOLESALE mapping while remaining zero-rated and void reverses cleanly', function () {
    $arBase = ChartOfAccount::findOrFail($this->accounts['1130']);
    $salesBase = ChartOfAccount::findOrFail($this->accounts['4110']);
    $bankBase = ChartOfAccount::findOrFail($this->accounts['1120']);

    $wsAr = ChartOfAccount::create([
        'account_code' => '1138',
        'account_name' => 'Wholesale Receivable Test',
        'account_type_id' => $arBase->account_type_id,
        'account_group_id' => $arBase->account_group_id,
        'parent_account_id' => $arBase->parent_account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);
    $wsSales = ChartOfAccount::create([
        'account_code' => '4118',
        'account_name' => 'Wholesale Sales Test',
        'account_type_id' => $salesBase->account_type_id,
        'account_group_id' => $salesBase->account_group_id,
        'parent_account_id' => $salesBase->parent_account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);
    $wsBank = ChartOfAccount::create([
        'account_code' => '1128',
        'account_name' => 'Wholesale Bank Test',
        'account_type_id' => $bankBase->account_type_id,
        'account_group_id' => $bankBase->account_group_id,
        'parent_account_id' => $bankBase->parent_account_id,
        'is_group' => false,
        'is_active' => true,
        'is_system' => false,
    ]);

    AccountMapping::updateOrCreate(['module_code' => 'WHOLESALE', 'mapping_key' => 'RECEIVABLE'], ['account_id' => $wsAr->account_id]);
    AccountMapping::updateOrCreate(['module_code' => 'WHOLESALE', 'mapping_key' => 'SALES'], ['account_id' => $wsSales->account_id]);
    AccountMapping::updateOrCreate(['module_code' => 'WHOLESALE', 'mapping_key' => 'BANK'], ['account_id' => $wsBank->account_id]);
    app(AccountMappingService::class)->clearCache();

    $harborBranch = Branch::firstOrCreate(
        ['branch_code' => 'BR-P5-SLH-WS'],
        [
            'company_id' => $this->branch->company_id,
            'branch_name' => 'Salalah Harbor WS Map',
            'branch_type' => 'HARBOR',
            'is_active' => true,
        ]
    );
    $bondedWh = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-P5-BOND-WS'],
        [
            'company_id' => $this->branch->company_id,
            'branch_id' => $harborBranch->branch_id,
            'warehouse_name' => 'Salalah Bonded WS Map',
            'warehouse_type' => 'DUTY_FREE_BONDED',
            'is_active' => true,
        ]
    );
    $agent = Customer::create([
        'customer_code' => 'CUST-P5-HARB-WS',
        'customer_name' => 'Muscat Marine Services',
        'customer_type' => 'CORPORATE',
        'customer_segment' => 'HARBOR',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);
    $vessel = Vessel::create([
        'vessel_name' => 'MV Oman Horizon',
        'imo_number' => 'IMO9988776',
        'call_sign' => 'A4OH1',
        'flag_country' => 'Oman',
        'vessel_type' => 'CARGO',
        'agent_customer_id' => $agent->customer_id,
        'is_active' => true,
    ]);

    $bondedBatch = StockBatch::create([
        'batch_number' => 'P5-BATCH-BOND-WS-01',
        'product_id' => $this->retailProduct->product_id,
        'duty_status' => 'DUTY_FREE_BONDED',
        'expiry_date' => '2028-06-01',
    ]);
    app(StockLedgerService::class)->recordIntake(
        $bondedWh->warehouse_id,
        $this->retailProduct->product_id,
        $bondedBatch->batch_id,
        50
    );

    $harborService = app(HarborRequisitionService::class);
    $dnService = app(DeliveryNoteService::class);
    $invoiceService = app(InvoiceService::class);

    // 1. Harbor invoice + bank payment use WHOLESALE accounts, zero-rated (no 2120 VAT)
    $req1 = $harborService->create([
        'vessel_id' => $vessel->vessel_id,
        'agent_customer_id' => $agent->customer_id,
        'branch_id' => $harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => '2026-12-03',
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 5, 'unit_price' => 10.000, 'vat_rate' => 0.00],
    ], $this->admin);
    $harborService->submit($req1, $this->admin);
    $harborService->approve($req1, $this->admin);
    $issued1 = $harborService->issue($req1, $this->admin);
    $so1 = $issued1->salesOrder;

    $dn1 = $dnService->createAndDispatch($so1, [
        ['order_item_id' => $so1->items->first()->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-PORT-WS1', 'driver_name' => 'Salim'], $this->admin);

    $inv1 = $invoiceService->postFromDeliveryNote($dn1, $this->admin);

    $invJournal = JournalEntry::with('lines')
        ->where('source_type', 'SALES_INVOICE')
        ->where('source_id', $inv1->invoice_id)
        ->firstOrFail();

    expect($invJournal->lines->firstWhere('account_id', $this->accounts['2120']))->toBeNull()
        ->and((float) $invJournal->lines->firstWhere('account_id', $wsAr->account_id)?->debit)->toBe(50.000)
        ->and((float) $invJournal->lines->firstWhere('account_id', $wsSales->account_id)?->credit)->toBe(50.000)
        ->and($invJournal->lines->firstWhere('account_id', $this->accounts['1130']))->toBeNull()
        ->and($invJournal->lines->firstWhere('account_id', $this->accounts['4110']))->toBeNull();

    $payment = $invoiceService->recordPayment($inv1->fresh(), [
        'amount' => 50.000,
        'method' => 'BANK_TRANSFER',
        'reference' => 'HRB-WIRE-01',
    ], $this->admin);

    $payJournal = JournalEntry::with('lines')
        ->where('source_type', 'CUSTOMER_PAYMENT')
        ->where('source_id', $payment->payment_id)
        ->firstOrFail();

    expect((float) $payJournal->lines->firstWhere('account_id', $wsBank->account_id)?->debit)->toBe(50.000)
        ->and((float) $payJournal->lines->firstWhere('account_id', $wsAr->account_id)?->credit)->toBe(50.000);

    // 2. Second unpaid Harbor invoice voids and reverses its journal cleanly
    $req2 = $harborService->create([
        'vessel_id' => $vessel->vessel_id,
        'agent_customer_id' => $agent->customer_id,
        'branch_id' => $harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => '2026-12-03',
    ], [
        ['product_id' => $this->retailProduct->product_id, 'quantity' => 2, 'unit_price' => 10.000, 'vat_rate' => 0.00],
    ], $this->admin);
    $harborService->submit($req2, $this->admin);
    $harborService->approve($req2, $this->admin);
    $issued2 = $harborService->issue($req2, $this->admin);
    $so2 = $issued2->salesOrder;

    $dn2 = $dnService->createAndDispatch($so2, [
        ['order_item_id' => $so2->items->first()->item_id, 'quantity' => 2],
    ], ['vehicle_no' => 'OM-PORT-WS2', 'driver_name' => 'Salim'], $this->admin);

    $inv2 = $invoiceService->postFromDeliveryNote($dn2, $this->admin);
    $orig2 = JournalEntry::where('source_type', 'SALES_INVOICE')->where('source_id', $inv2->invoice_id)->firstOrFail();

    $invoiceService->void($inv2->fresh(), $this->admin, 'Vessel departed');

    $orig2->refresh();
    $rev2 = JournalEntry::where('reversed_of_journal_id', $orig2->journal_id)->first();
    expect($orig2->status)->toBe('REVERSED')
        ->and($rev2)->not->toBeNull()
        ->and($rev2->status)->toBe('POSTED');
});
