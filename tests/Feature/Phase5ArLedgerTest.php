<?php

declare(strict_types=1);

use App\Livewire\Finance\ArAgeingReport;
use App\Livewire\Finance\CustomerLedger;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StockBatch;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ArLedgerService;
use App\Services\DeliveryNoteService;
use App\Services\InvoiceService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-02 10:00:00');
    config(['finance.auto_post' => true]);

    $this->seed();

    $this->superAdmin = User::where('username', 'admin')->firstOrFail();
    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->otherBranch = Branch::where('branch_code', 'BR-SLL')->first()
        ?? Branch::create([
            'company_id' => $this->branch->company_id,
            'branch_code' => 'BR-AR-SLL',
            'branch_name' => 'Salalah AR Branch',
            'branch_type' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->orderBy('warehouse_id')
        ->firstOrFail();

    $this->otherWarehouse = Warehouse::where('branch_id', $this->otherBranch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->first()
        ?? Warehouse::create([
            'company_id' => $this->otherBranch->company_id,
            'branch_id' => $this->otherBranch->branch_id,
            'warehouse_code' => 'WH-AR-SLL',
            'warehouse_name' => 'Salalah AR Domestic WH',
            'warehouse_type' => 'DISTRIBUTION_CENTER',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $vat5 = TaxVatRate::where('rate_percent', 5.00)->firstOrFail();
    $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $cat = ProductCategory::create([
        'category_code' => 'CAT-AR-TEST',
        'category_name' => 'AR Test Goods',
        'is_active' => true,
    ]);

    $this->product = Product::create([
        'sku_code' => 'AR-PROD-01',
        'product_name' => 'AR Beverage Crate',
        'category_id' => $cat->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat5->tax_rate_id,
        'cost_price' => 5.000,
        'selling_price' => 10.000,
        'is_permit_required' => false,
        'is_active' => true,
        'is_stock_item' => true,
    ]);
    ProductPricingTier::create([
        'product_id' => $this->product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);

    $stockLedger = app(StockLedgerService::class);
    $batch = StockBatch::create([
        'batch_number' => 'AR-BATCH-01',
        'product_id' => $this->product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-12-31',
    ]);
    $stockLedger->recordIntake($this->warehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 500);
    $stockLedger->recordIntake($this->otherWarehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 500);

    $this->receivableAccount = ChartOfAccount::where('account_code', '1130')->firstOrFail();
});

function createPostedWholesaleInvoiceForArTest(Customer $customer, Branch $branch, Warehouse $warehouse, Product $product, User $user, int $qty, string $invoiceDate, ?string $overrideDueDate = null): SalesInvoice
{
    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $branch->branch_id,
        'warehouse_id' => $warehouse->warehouse_id,
        'payment_terms_days' => $customer->payment_terms_days ?? 30,
    ], [
        ['product_id' => $product->product_id, 'quantity' => $qty, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $user);

    app(SalesOrderService::class)->confirm($so, $user);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => $qty],
    ], ['vehicle_no' => 'OM-AR-1', 'driver_name' => 'Salim'], $user);

    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $user, [
        'invoice_date' => $invoiceDate,
        'payment_terms_days' => $customer->payment_terms_days ?? 30,
    ]);

    if ($overrideDueDate !== null) {
        $invoice->due_date = $overrideDueDate;
        $invoice->save();
    }

    return $invoice->fresh();
}

test('customer ledger and ar ageing routes return 200 for super admin and 403 without finance permission', function () {
    $this->actingAs($this->superAdmin)
        ->get(route('finance.customer-ledger'))
        ->assertStatus(200)
        ->assertSee('Customer ledger (AR)');

    $this->actingAs($this->superAdmin)
        ->get(route('finance.ar-ageing'))
        ->assertStatus(200)
        ->assertSee('AR ageing report');

    $branchAdminRole = Role::where('role_name', 'Branch Admin')->firstOrFail();
    $noFinanceUser = User::create([
        'username' => 'ar_no_finance_user',
        'full_name' => 'No Finance Access',
        'email' => 'nofinance.ar@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $noFinanceUser->roles()->attach($branchAdminRole->role_id);
    $noFinanceUser->branches()->attach($this->branch->branch_id);
    $noFinanceUser->load('roles.permissions', 'branches');

    $this->actingAs($noFinanceUser)
        ->getJson(route('finance.customer-ledger'))
        ->assertStatus(403);

    $this->actingAs($noFinanceUser)
        ->getJson(route('finance.ar-ageing'))
        ->assertStatus(403);
});

test('customer ledger shows only outstanding invoices, credit metrics, statement and agrees with GL receivable', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-AR-LEDGER',
        'customer_name' => 'Mazoon Distribution LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 500.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    // Invoice 1: 21.000, fully paid -> must NOT appear in Outstanding Invoices
    $invPaid = createPostedWholesaleInvoiceForArTest($customer, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 2, '2026-12-01');
    app(InvoiceService::class)->recordPayment($invPaid, ['amount' => 21.000, 'method' => 'CASH', 'reference' => 'PMT-FULL', 'received_at' => '2026-12-01 11:00:00'], $this->superAdmin);

    // Invoice 2: 42.000, partially paid 12.000 -> balance 30.000 -> appears
    $invPartial = createPostedWholesaleInvoiceForArTest($customer, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 4, '2026-12-02');
    app(InvoiceService::class)->recordPayment($invPartial, ['amount' => 12.000, 'method' => 'BANK_TRANSFER', 'reference' => 'PMT-PART', 'received_at' => '2026-12-02 12:00:00'], $this->superAdmin);

    // Invoice 3: 31.500, voided -> must NOT appear
    $invVoided = createPostedWholesaleInvoiceForArTest($customer, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 3, '2026-12-02');
    app(InvoiceService::class)->void($invVoided, $this->superAdmin, 'Duplicate entry');

    // Also make sure customer is not blocked before adding another open invoice (4th invoice 10.500 -> balance 40.500)
    $invOpen = createPostedWholesaleInvoiceForArTest($customer, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 1, '2026-12-02');

    // Assert ArLedgerService::customerBalance == 40.500
    $arService = app(ArLedgerService::class);
    $screenBalance = $arService->customerBalance((int) $customer->customer_id);
    expect($screenBalance)->toBe(40.500);

    // Assert GL RECEIVABLE net across posted SALES_INVOICE, CUSTOMER_PAYMENT, and their REVERSAL journals equals screenBalance
    $glReceivable = round((float) DB::table('journal_lines')
        ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
        ->where('journal_lines.account_id', $this->receivableAccount->account_id)
        ->whereIn('journal_entries.status', ['POSTED', 'REVERSED'])
        ->where(function ($q) {
            $q->whereIn('journal_entries.source_type', ['SALES_INVOICE', 'CUSTOMER_PAYMENT'])
                ->orWhere(function ($rev) {
                    $rev->where('journal_entries.source_type', 'REVERSAL')
                        ->whereIn('journal_entries.reversed_of_journal_id', function ($sub) {
                            $sub->select('journal_id')
                                ->from('journal_entries')
                                ->whereIn('source_type', ['SALES_INVOICE', 'CUSTOMER_PAYMENT']);
                        });
                });
        })
        ->selectRaw('COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0) as net')
        ->value('net'), 3);

    expect($glReceivable)->toBe($screenBalance);

    // Check Livewire screen values & rendered rows
    $component = Livewire::actingAs($this->superAdmin)
        ->test(CustomerLedger::class)
        ->call('selectCustomer', $customer->customer_id);

    $component->assertViewHas('ledgerBalance', 40.500)
        ->assertViewHas('creditSummary', function ($summary) {
            return round((float) $summary['credit_limit'], 3) === 500.000
                // CreditService includes open DISPATCHED SalesOrder (31.500) from the voided invoice alongside billed AR (40.500)
                && round((float) $summary['outstanding'], 3) === 72.000
                && round((float) $summary['available'], 3) === 428.000
                && $summary['on_hold'] === false;
        })
        ->assertViewHas('outstandingInvoices', function ($rows) use ($invPartial, $invOpen, $invPaid, $invVoided) {
            $nos = $rows->pluck('invoice_no')->all();
            return in_array($invPartial->invoice_no, $nos, true)
                && in_array($invOpen->invoice_no, $nos, true)
                && ! in_array($invPaid->invoice_no, $nos, true)
                && ! in_array($invVoided->invoice_no, $nos, true);
        })
        ->assertSee($invPartial->invoice_no)
        ->assertSee($invOpen->invoice_no)
        ->assertSee('PMT-PART')
        ->assertSee('40.500')
        ->assertSee('428.000');
});

test('ar ageing buckets invoices accurately by overdue age, handles partial payments, customer filter and excludes voided', function () {
    $custA = Customer::create([
        'customer_code' => 'CUST-AGE-A',
        'customer_name' => 'Alpha Trading LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $custB = Customer::create([
        'customer_code' => 'CUST-AGE-B',
        'customer_name' => 'Beta Maritime Co',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    // 1. Current invoice (due 2026-12-15 -> not yet due as of 2026-12-02) = 21.000
    $invCurrent = createPostedWholesaleInvoiceForArTest($custA, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 2, '2026-12-02');

    // 2. 20 days overdue invoice = 42.000 less 12.000 partial payment = 30.000 in 1-30 bucket
    $inv20 = createPostedWholesaleInvoiceForArTest($custA, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 4, '2026-12-02');
    app(InvoiceService::class)->recordPayment($inv20, ['amount' => 12.000, 'method' => 'CASH', 'reference' => 'AGE-PART'], $this->superAdmin);

    // 3. Voided invoice -> excluded
    $invVoided = createPostedWholesaleInvoiceForArTest($custA, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 5, '2026-12-02');
    app(InvoiceService::class)->void($invVoided, $this->superAdmin, 'Cancelled order');

    // 4. 45 days overdue on Customer A = 31.500 in 31-60 bucket
    $inv45 = createPostedWholesaleInvoiceForArTest($custA, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 3, '2026-12-02');

    // 5. 90 days overdue on Customer B = 63.000 in 60+ bucket
    $inv90 = createPostedWholesaleInvoiceForArTest($custB, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 6, '2026-12-02');

    // Apply historical invoice_date / due_date ages after SO credit checks
    $invCurrent->update(['invoice_date' => '2026-11-15', 'due_date' => '2026-12-15']);
    $inv20->update(['invoice_date' => '2026-10-13', 'due_date' => '2026-11-12']);
    $invVoided->update(['invoice_date' => '2026-10-01', 'due_date' => '2026-11-01']);
    $inv45->update(['invoice_date' => '2026-09-18', 'due_date' => '2026-10-18']);
    $inv90->update(['invoice_date' => '2026-08-04', 'due_date' => '2026-09-03']);

    $arService = app(ArLedgerService::class);
    $allAgeing = $arService->ageing('2026-12-02');

    expect($allAgeing['rows'])->toHaveCount(2);

    $rowA = collect($allAgeing['rows'])->firstWhere('customer_id', $custA->customer_id);
    $rowB = collect($allAgeing['rows'])->firstWhere('customer_id', $custB->customer_id);

    expect($rowA['current'])->toBe(21.000)
        ->and($rowA['days_1_30'])->toBe(30.000)
        ->and($rowA['days_31_60'])->toBe(31.500)
        ->and($rowA['days_60_plus'])->toBe(0.0)
        ->and($rowA['total'])->toBe(82.500);

    expect($rowB['current'])->toBe(0.0)
        ->and($rowB['days_1_30'])->toBe(0.0)
        ->and($rowB['days_31_60'])->toBe(0.0)
        ->and($rowB['days_60_plus'])->toBe(63.000)
        ->and($rowB['total'])->toBe(63.000);

    expect($allAgeing['totals'])->toMatchArray([
        'current' => 21.000,
        'days_1_30' => 30.000,
        'days_31_60' => 31.500,
        'days_60_plus' => 63.000,
        'total' => 145.500,
    ]);

    // Customer filter
    $filtered = $arService->ageing('2026-12-02', (int) $custB->customer_id);
    expect($filtered['rows'])->toHaveCount(1)
        ->and($filtered['totals']['days_60_plus'])->toBe(63.000)
        ->and($filtered['totals']['total'])->toBe(63.000);

    // Livewire ArAgeingReport screen with PDF and Excel export links (CSV removed)
    Livewire::actingAs($this->superAdmin)
        ->test(ArAgeingReport::class)
        ->set('as_of_date', '2026-12-02')
        ->assertSee('Alpha Trading LLC')
        ->assertSee('Beta Maritime Co')
        ->assertSee('145.500')
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV');

    expect(method_exists(ArAgeingReport::class, 'exportCsv'))->toBeFalse();
});

test('branch scoping restricts non-HQ user invoices in CustomerLedger and ArAgeingReport', function () {
    $financeRole = Role::where('role_name', 'Accountant')->first()
        ?? Role::where('role_name', 'Finance Manager')->first()
        ?? Role::where('role_name', 'Super Admin')->first();

    // Create explicit role with Finance Core Accounting VIEW without HQ Admin / Super Admin role
    $arRole = Role::create([
        'role_name' => 'AR Viewer Scoped',
        'description' => 'Branch-scoped finance viewer',
    ]);
    $financePermId = DB::table('permissions')
        ->where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->value('permission_id');
    DB::table('role_permissions')->insert([
        'role_id' => $arRole->role_id,
        'permission_id' => $financePermId,
    ]);

    $scopedUser = User::create([
        'username' => 'scoped_ar_user',
        'full_name' => 'Muscat Scoped AR User',
        'email' => 'scoped.ar@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $scopedUser->roles()->attach($arRole->role_id);
    $scopedUser->branches()->attach($this->branch->branch_id);
    $scopedUser->load('roles.permissions', 'branches');

    $customer = Customer::create([
        'customer_code' => 'CUST-AR-SCOPE',
        'customer_name' => 'Multi Branch Client',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    // Muscat invoice = 21.000; Salalah invoice = 31.500
    $mctInv = createPostedWholesaleInvoiceForArTest($customer, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 2, '2026-12-01');
    $sllInv = createPostedWholesaleInvoiceForArTest($customer, $this->otherBranch, $this->otherWarehouse, $this->product, $this->superAdmin, 3, '2026-12-01');

    Livewire::actingAs($scopedUser)
        ->test(CustomerLedger::class)
        ->call('selectCustomer', $customer->customer_id)
        ->assertViewHas('ledgerBalance', 21.000)
        ->assertSee($mctInv->invoice_no)
        ->assertDontSee($sllInv->invoice_no);

    Livewire::actingAs($scopedUser)
        ->test(ArAgeingReport::class)
        ->assertViewHas('report', fn ($report) => round((float) $report['totals']['total'], 3) === 21.000);
});

test('CustomerLedger defaults to DESC order and toggles ASC/DESC while preserving running balance', function () {
    $customer = Customer::create([
        'customer_code' => 'CUST-SORT-TEST',
        'customer_name' => 'Salalah Sort LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 500.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $invOld = createPostedWholesaleInvoiceForArTest($customer, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 2, '2026-12-01');
    $invNew = createPostedWholesaleInvoiceForArTest($customer, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 1, '2026-12-03');

    Livewire::actingAs($this->superAdmin)
        ->test(CustomerLedger::class)
        ->call('selectCustomer', $customer->customer_id)
        ->assertSet('sortDirection', 'desc')
        ->assertViewHas('statement', function ($stmt) use ($invOld, $invNew) {
            $rows = $stmt['rows'];
            return count($rows) === 2
                && $rows[0]['reference'] === $invNew->invoice_no
                && round((float) $rows[0]['running_balance'], 3) === 31.500
                && $rows[1]['reference'] === $invOld->invoice_no
                && round((float) $rows[1]['running_balance'], 3) === 21.000;
        })
        ->call('toggleSortDirection')
        ->assertSet('sortDirection', 'asc')
        ->assertViewHas('statement', function ($stmt) use ($invOld, $invNew) {
            $rows = $stmt['rows'];
            return count($rows) === 2
                && $rows[0]['reference'] === $invOld->invoice_no
                && $rows[1]['reference'] === $invNew->invoice_no;
        });
});
