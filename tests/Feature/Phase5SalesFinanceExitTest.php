<?php

declare(strict_types=1);

use App\Livewire\Finance\AccountsDashboard;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\RetailSale;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Vessel;
use App\Models\Warehouse;
use App\Services\DeliveryNoteService;
use App\Services\ExchangeGainLossService;
use App\Services\HarborRequisitionService;
use App\Services\InvoiceService;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Services\PosCheckoutService;
use App\Services\SalesOrderService;
use App\Services\ShiftService;
use App\Services\StockLedgerService;
use App\Services\TaxPostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-02 10:00:00');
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
        ->firstOrFail();

    $this->groceryWarehouse = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-EXIT-GROC'],
        [
            'company_id' => $this->branch->company_id,
            'branch_id' => $this->branch->branch_id,
            'warehouse_name' => 'Muscat Exit Grocery Warehouse',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'GROCERY',
            'is_active' => true,
        ]
    );

    $this->retailCounter = Counter::firstOrCreate(
        ['counter_code' => 'CNT-EXIT-RET'],
        [
            'branch_id' => $this->branch->branch_id,
            'counter_name' => 'Exit Retail Counter',
            'sales_channel' => 'RETAIL',
            'is_active' => true,
        ]
    );

    $this->groceryCounter = Counter::firstOrCreate(
        ['counter_code' => 'CNT-EXIT-GROC'],
        [
            'branch_id' => $this->branch->branch_id,
            'counter_name' => 'Exit Grocery Counter',
            'sales_channel' => 'GROCERY',
            'is_active' => true,
        ]
    );

    $this->accounts = ChartOfAccount::pluck('account_id', 'account_code');
});

test('end-to-end Phase 5 sales, invoices, payments, void, and shift variance reconcile cleanly to GL and Books Check', function () {
    $retailCat = ProductCategory::create([
        'category_code' => 'CAT-EXIT-RET',
        'category_name' => 'Exit Retail Goods',
        'is_active' => true,
        'grocery_allowed' => false,
    ]);
    $groceryCat = ProductCategory::create([
        'category_code' => 'CAT-EXIT-GROC',
        'category_name' => 'Exit Grocery Goods',
        'is_active' => true,
        'grocery_allowed' => true,
    ]);

    $fivePctItem = Product::create([
        'sku_code' => 'EXIT-RET-5',
        'product_name' => 'Crystal Carafe',
        'category_id' => $retailCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
        'cost_price' => 5.000,
        'selling_price' => 10.000,
        'is_permit_required' => false,
        'is_active' => true,
        'is_stock_item' => true,
    ]);
    ProductPricingTier::create([
        'product_id' => $fivePctItem->product_id,
        'price_tier' => 'RETAIL',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);
    ProductPricingTier::create([
        'product_id' => $fivePctItem->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);

    $zeroPctItem = Product::create([
        'sku_code' => 'EXIT-GROC-0',
        'product_name' => 'Organic Honey Bread',
        'category_id' => $groceryCat->category_id,
        'base_uom_id' => $this->uomPiece->uom_id,
        'tax_rate_id' => $this->vatZero->tax_rate_id,
        'cost_price' => 1.000,
        'selling_price' => 2.000,
        'is_permit_required' => false,
        'is_active' => true,
        'is_stock_item' => true,
    ]);

    $stockLedger = app(StockLedgerService::class);
    $retBatch = StockBatch::create([
        'batch_number' => 'EXIT-BATCH-RET',
        'product_id' => $fivePctItem->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-06-01',
    ]);
    $stockLedger->recordIntake($this->retailWarehouse->warehouse_id, $fivePctItem->product_id, $retBatch->batch_id, 200);

    $grocBatch = StockBatch::create([
        'batch_number' => 'EXIT-BATCH-GROC',
        'product_id' => $zeroPctItem->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-06-01',
    ]);
    $stockLedger->recordIntake($this->groceryWarehouse->warehouse_id, $zeroPctItem->product_id, $grocBatch->batch_id, 200);

    $shiftService = app(ShiftService::class);
    $checkoutService = app(PosCheckoutService::class);

    // 1. Retail CASH sale with 5% item: 2 x 10.000 = 20.000 net + 1.000 VAT = 21.000
    $retailShift = $shiftService->open($this->admin, $this->retailCounter->counter_id, 50.000);
    $checkoutService->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $fivePctItem->product_id, 'quantity' => 2, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 25.000]
    );

    // 2. Voided retail CASH sale (1 x 10.000 + 0.500 VAT = 10.500 -> voided before shift close)
    $voidedSale = $checkoutService->checkout(
        $this->admin,
        $this->retailCounter,
        [['product_id' => $fivePctItem->product_id, 'quantity' => 1, 'unit_price' => 10.000]],
        ['method' => 'CASH', 'cash_amount' => 15.000]
    );
    $checkoutService->void($voidedSale, 'Customer changed mind', $this->admin);

    // 3. Shift close with SHORT variance: expected cash = 50.000 + 21.000 = 71.000, counted = 68.500 -> variance -2.500
    $shiftService->close($retailShift->fresh(), 68.500, 0.000, 'End of shift cash short', 5.000, $this->admin);

    // 4. Grocery CARD sale with 0% item: 3 x 2.000 = 6.000 net + 0.000 VAT = 6.000
    $groceryShift = $shiftService->open($this->admin, $this->groceryCounter->counter_id, 20.000);
    $checkoutService->checkout(
        $this->admin,
        $this->groceryCounter,
        [['product_id' => $zeroPctItem->product_id, 'quantity' => 3, 'unit_price' => 2.000]],
        ['method' => 'CARD', 'card_amount' => 6.000, 'card_reference' => 'GROC-POS-1']
    );
    $shiftService->close($groceryShift->fresh(), 20.000, 6.000, 'Balanced grocery shift', 5.000, $this->admin);

    // 5. Wholesale invoice with packing: 5 x 10.000 (VAT 2.500) + 10.000 packing (VAT 0.500) = 63.000
    $wsCustomer = Customer::create([
        'customer_code' => 'CUST-EXIT-WS',
        'customer_name' => 'Oman Horizon Hospitality',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 10000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);
    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $wsCustomer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->retailWarehouse->warehouse_id,
        'packing_charge' => 10.000,
        'packing_vat_rate' => 5.00,
    ], [
        ['product_id' => $fivePctItem->product_id, 'quantity' => 5, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    app(SalesOrderService::class)->confirm($so, $this->admin);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => 5],
    ], ['vehicle_no' => 'OM-901', 'driver_name' => 'Salim'], $this->admin);
    $wsInvoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $this->admin);

    // 6. Partial customer payment on the wholesale invoice (25.000 CASH)
    app(InvoiceService::class)->recordPayment($wsInvoice->fresh(), [
        'amount' => 25.000,
        'method' => 'CASH',
        'reference' => 'WS-PART-01',
    ], $this->admin);

    // 7. Harbor invoice (zero-rated): 4 x 8.000 = 32.000
    $harborBranch = Branch::firstOrCreate(
        ['branch_code' => 'BR-EXIT-SLH'],
        [
            'company_id' => $this->branch->company_id,
            'branch_name' => 'Salalah Port Exit',
            'branch_type' => 'HARBOR',
            'is_active' => true,
        ]
    );
    $bondedWh = Warehouse::firstOrCreate(
        ['warehouse_code' => 'WH-EXIT-BOND'],
        [
            'company_id' => $this->branch->company_id,
            'branch_id' => $harborBranch->branch_id,
            'warehouse_name' => 'Salalah Exit Bonded',
            'warehouse_type' => 'DUTY_FREE_BONDED',
            'is_active' => true,
        ]
    );
    $agent = Customer::create([
        'customer_code' => 'CUST-EXIT-HARB',
        'customer_name' => 'Salalah Maritime Logistics',
        'customer_type' => 'CORPORATE',
        'customer_segment' => 'HARBOR',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);
    $vessel = Vessel::create([
        'vessel_name' => 'MV Dhofar Queen',
        'imo_number' => 'IMO9900112',
        'call_sign' => 'A4DQ9',
        'flag_country' => 'Oman',
        'vessel_type' => 'CARGO',
        'agent_customer_id' => $agent->customer_id,
        'is_active' => true,
    ]);
    $bondedBatch = StockBatch::create([
        'batch_number' => 'EXIT-BATCH-BOND',
        'product_id' => $fivePctItem->product_id,
        'duty_status' => 'DUTY_FREE_BONDED',
        'expiry_date' => '2028-06-01',
    ]);
    $stockLedger->recordIntake($bondedWh->warehouse_id, $fivePctItem->product_id, $bondedBatch->batch_id, 50);

    $harborService = app(HarborRequisitionService::class);
    $req = $harborService->create([
        'vessel_id' => $vessel->vessel_id,
        'agent_customer_id' => $agent->customer_id,
        'branch_id' => $harborBranch->branch_id,
        'port_name' => 'Port of Salalah',
        'eta_date' => '2026-12-03',
    ], [
        ['product_id' => $fivePctItem->product_id, 'quantity' => 4, 'unit_price' => 8.000, 'vat_rate' => 0.00],
    ], $this->admin);
    $harborService->submit($req, $this->admin);
    $harborService->approve($req, $this->admin);
    $issued = $harborService->issue($req, $this->admin);
    $harbSo = $issued->salesOrder;
    $harbDn = app(DeliveryNoteService::class)->createAndDispatch($harbSo, [
        ['order_item_id' => $harbSo->items->first()->item_id, 'quantity' => 4],
    ], ['vehicle_no' => 'OM-PORT-9', 'driver_name' => 'Rashid'], $this->admin);
    app(InvoiceService::class)->postFromDeliveryNote($harbDn, $this->admin);

    // --- Assertions ---
    // A. Every posted journal balances
    $journals = JournalEntry::with('lines')->whereIn('status', ['POSTED', 'REVERSED'])->get();
    expect($journals)->not->toBeEmpty();
    foreach ($journals as $j) {
        $lineDebit = round((float) $j->lines->sum('debit'), 3);
        $lineCredit = round((float) $j->lines->sum('credit'), 3);
        expect(abs($lineDebit - $lineCredit))->toBeLessThan(0.001)
            ->and(abs((float) $j->total_debit - (float) $j->total_credit))->toBeLessThan(0.001);
    }

    // B. Sum of all POSTED + REVERSED debits equals sum of credits
    $bookTotals = DB::table('journal_lines')
        ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
        ->whereIn('journal_entries.status', ['POSTED', 'REVERSED'])
        ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as total_debit, COALESCE(SUM(journal_lines.credit), 0) as total_credit')
        ->first();
    expect(round((float) $bookTotals->total_debit, 3))->toBe(round((float) $bookTotals->total_credit, 3));

    $ledger = app(LedgerService::class);

    // C. Output VAT (2120) = VAT of all non-voided sales + invoices (1.000 + 3.000 = 4.000)
    $expectedVat = round(
        (float) RetailSale::where('status', 'COMPLETED')->sum('vat_total')
        + (float) SalesInvoice::where('status', '!=', 'VOIDED')->sum('vat_total'),
        3
    );
    $vatClosing = (float) $ledger->accountLedger($this->accounts['2120'], '2026-12-01', '2026-12-31')['closing_balance'];
    expect($expectedVat)->toBe(4.000)
        ->and($vatClosing)->toBe($expectedVat);

    // D. Sales Revenue (4110) = net revenue of all non-voided sales + invoices (20 + 6 + 60 + 32 = 118.000)
    $expectedSales = round(
        (float) RetailSale::where('status', 'COMPLETED')->selectRaw('COALESCE(SUM(subtotal - discount_total), 0) as net')->value('net')
        + (float) SalesInvoice::where('status', '!=', 'VOIDED')->selectRaw('COALESCE(SUM(subtotal + packing_charge), 0) as net')->value('net'),
        3
    );
    $salesClosing = (float) $ledger->accountLedger($this->accounts['4110'], '2026-12-01', '2026-12-31')['closing_balance'];
    expect($expectedSales)->toBe(118.000)
        ->and($salesClosing)->toBe($expectedSales);

    // E. Accounts Receivable (1130) = sum of non-voided invoice balance_due (38.000 + 32.000 = 70.000)
    $expectedAr = round(
        (float) SalesInvoice::where('status', '!=', 'VOIDED')
            ->selectRaw('COALESCE(SUM(grand_total - amount_paid), 0) as due')
            ->value('due'),
        3
    );
    $arClosing = (float) $ledger->accountLedger($this->accounts['1130'], '2026-12-01', '2026-12-31')['closing_balance'];
    expect($expectedAr)->toBe(70.000)
        ->and($arClosing)->toBe($expectedAr);

    // F. Cash on Hand (1110) & Bank (1120) balances
    $cashSalesNet = round((float) RetailSale::where('status', 'COMPLETED')->selectRaw('COALESCE(SUM(grand_total - card_amount), 0) as c')->value('c'), 3);
    $cashPayments = round((float) CustomerPayment::where('method', 'CASH')->sum('amount'), 3);
    $shortVariance = 2.500; // Dr 5210, Cr 1110
    $expectedCash = round($cashSalesNet + $cashPayments - $shortVariance, 3); // 21.000 + 25.000 - 2.500 = 43.500

    $cardSales = round((float) RetailSale::where('status', 'COMPLETED')->sum('card_amount'), 3);
    $bankPayments = round((float) CustomerPayment::where('method', '!=', 'CASH')->sum('amount'), 3);
    $expectedBank = round($cardSales + $bankPayments, 3); // 6.000 + 0.000 = 6.000

    $cashClosing = (float) $ledger->accountLedger($this->accounts['1110'], '2026-12-01', '2026-12-31')['closing_balance'];
    $bankClosing = (float) $ledger->accountLedger($this->accounts['1120'], '2026-12-01', '2026-12-31')['closing_balance'];

    expect($cashClosing)->toBe($expectedCash)
        ->and($bankClosing)->toBe($expectedBank);

    // G. Accounts Dashboard "Books Check" shows Balanced
    Livewire::actingAs($this->admin)
        ->test(AccountsDashboard::class)
        ->assertViewHas('isBooksBalanced', true)
        ->assertSee('Balanced');

    $this->actingAs($this->admin)
        ->get(route('finance.dashboard'))
        ->assertStatus(200)
        ->assertSee('Balanced');
});

test('multi-currency USD journal at 0.385, rate change, revaluation, and VAT-captured journal reconcile accurately', function () {
    $journalService = app(JournalService::class);
    $taxService = app(TaxPostingService::class);
    $fxService = app(ExchangeGainLossService::class);
    $ledger = app(LedgerService::class);

    // 1. Post USD 100.000 manual journal on 2026-12-02 @ 0.385 -> 38.500 OMR
    $fxDraft = $journalService->createDraft([
        'journal_date' => '2026-12-02',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Export sale in USD',
    ], [
        ['account_id' => $this->accounts['1130'], 'currency_code' => 'USD', 'foreign_debit' => 100.000],
        ['account_id' => $this->accounts['4110'], 'currency_code' => 'OMR', 'credit' => 38.500],
    ], $this->admin->user_id);
    $fxJournal = $journalService->post($fxDraft, $this->admin->user_id);

    $usdLine = $fxJournal->lines->firstWhere('account_id', $this->accounts['1130']);
    expect($usdLine->currency_code)->toBe('USD')
        ->and((float) $usdLine->exchange_rate)->toBe(0.385)
        ->and((float) $usdLine->foreign_debit)->toBe(100.000)
        ->and((float) $usdLine->debit)->toBe(38.500);

    // 2. Rate change on 2026-12-10: USD moves from 0.385 to 0.400 (+1.500 OMR unrealized gain)
    ExchangeRate::create([
        'currency_code' => 'USD',
        'rate_to_base' => 0.400000,
        'rate_date' => '2026-12-10',
        'source' => 'MANUAL',
        'is_active' => true,
    ]);

    $revalJournal = $fxService->postRevaluation('2026-12-10', $this->admin->user_id, $this->branch->branch_id);

    expect($revalJournal)->not->toBeNull()
        ->and($revalJournal->source_type)->toBe('REVALUATION')
        ->and($revalJournal->status)->toBe('POSTED')
        ->and((float) $revalJournal->total_debit)->toBe(1.500)
        ->and((float) $revalJournal->lines->firstWhere('account_id', $this->accounts['1130'])->debit)->toBe(1.500)
        ->and((float) $revalJournal->lines->firstWhere('account_id', $this->accounts['4210'])->credit)->toBe(1.500);

    // Check updated OMR balances
    expect((float) $ledger->accountLedger($this->accounts['1130'], '2026-12-01', '2026-12-31')['closing_balance'])->toBe(40.000)
        ->and((float) $ledger->accountLedger($this->accounts['4210'], '2026-12-01', '2026-12-31')['closing_balance'])->toBe(1.500);

    // 3. Post a VAT-captured manual journal (5% Input VAT on 200.000 inventory purchase)
    $vat5 = $taxService->resolveTaxRate(5.0, '2026-12-10');
    $inputVatLine = $taxService->vatLine($vat5, 'INPUT', 200.000, 10.000, 'DEBIT');

    $vatDraft = $journalService->createDraft([
        'journal_date' => '2026-12-10',
        'branch_id' => $this->branch->branch_id,
        'narration' => 'Taxable stock intake',
    ], [
        ['account_id' => $this->accounts['1140'], 'currency_code' => 'OMR', 'debit' => 200.000],
        $inputVatLine,
        ['account_id' => $this->accounts['2110'], 'currency_code' => 'OMR', 'credit' => 210.000],
    ], $this->admin->user_id);
    $vatJournal = $journalService->post($vatDraft, $this->admin->user_id);

    $savedVatLine = $vatJournal->lines->firstWhere('account_id', $this->accounts['1150']);
    expect($savedVatLine)->not->toBeNull()
        ->and((int) $savedVatLine->tax_rate_id)->toBe((int) $vat5->tax_rate_id)
        ->and((float) $savedVatLine->tax_base)->toBe(200.000)
        ->and((float) $savedVatLine->tax_amount)->toBe(10.000)
        ->and($savedVatLine->vat_type)->toBe('INPUT');

    // Overall Books Check remains Balanced
    Livewire::actingAs($this->admin)
        ->test(AccountsDashboard::class)
        ->assertViewHas('isBooksBalanced', true);
});
