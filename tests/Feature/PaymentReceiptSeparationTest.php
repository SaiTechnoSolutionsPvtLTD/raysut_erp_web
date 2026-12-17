<?php

declare(strict_types=1);

use App\Livewire\Finance\CreditNoteManagement;
use App\Livewire\Finance\CustomerLedger;
use App\Livewire\Finance\PaymentReceiptManagement;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerCreditNote;
use App\Models\CustomerPayment;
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
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-09 10:00:00');
    config(['finance.auto_post' => true]);

    $this->seed();

    $this->admin = User::where('email', 'admin@rmsc.om')->firstOrFail();
    $superAdminRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
    if (! $this->admin->hasRole('Super Admin')) {
        $this->admin->roles()->attach($superAdminRole->role_id);
    }
    $this->admin->load('roles.permissions');

    $this->branch = Branch::where('branch_code', 'BR-MCT')->firstOrFail();
    $this->warehouse = Warehouse::where('branch_id', $this->branch->branch_id)
        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
        ->where('is_active', true)
        ->orderBy('warehouse_id')
        ->firstOrFail();

    $this->vatStandard = TaxVatRate::where('rate_percent', 5.00)->firstOrFail();
    $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $cat = ProductCategory::firstOrCreate(['category_code' => 'CAT-RCT-SEP'], ['category_name' => 'Receipt Separation Goods', 'is_active' => true]);

    $this->product = Product::create([
        'sku_code' => 'SKU-RCT-SEP-01',
        'product_name' => 'Separation Test Case',
        'category_id' => $cat->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $this->vatStandard->tax_rate_id,
        'cost_price' => 5.000,
        'selling_price' => 10.000,
        'is_stock_item' => true,
        'is_active' => true,
    ]);
    ProductPricingTier::create([
        'product_id' => $this->product->product_id,
        'price_tier' => 'WHOLESALE',
        'min_quantity' => 1,
        'unit_price' => 10.000,
        'effective_from' => '2026-01-01',
    ]);

    $batch = StockBatch::create([
        'batch_number' => 'BATCH-RCT-SEP-01',
        'product_id' => $this->product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-12-31',
    ]);
    app(StockLedgerService::class)->recordIntake($this->warehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 100);

    $this->customer = Customer::create([
        'customer_code' => 'CUST-RCT-SEP',
        'customer_name' => 'Separation Test Hospitality LLC',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);
});

function createOpenWholesaleInvoiceForReceiptTest(
    Customer $customer,
    Branch $branch,
    Warehouse $warehouse,
    Product $product,
    User $user,
    int $qty = 10
): SalesInvoice {
    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $branch->branch_id,
        'warehouse_id' => $warehouse->warehouse_id,
    ], [
        ['product_id' => $product->product_id, 'quantity' => $qty, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $user);

    app(SalesOrderService::class)->confirm($so, $user);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => $qty],
    ], ['vehicle_no' => 'OM-RCT-1', 'driver_name' => 'Tariq'], $user);

    return app(InvoiceService::class)->postFromDeliveryNote($dn, $user, [
        'invoice_date' => '2026-12-09',
    ]);
}

test('payment receipt creates only receipt rows and journal with RCT prefix without creating credit notes', function () {
    $invoice = createOpenWholesaleInvoiceForReceiptTest($this->customer, $this->branch, $this->warehouse, $this->product, $this->admin, 10);

    Livewire::actingAs($this->admin)
        ->test(PaymentReceiptManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', (string) $this->customer->customer_id)
        ->set('invoice_id', (string) $invoice->invoice_id)
        ->set('received_date', '2026-12-09')
        ->set('method', 'BANK_TRANSFER')
        ->set('amount', '40.000')
        ->set('reference', 'TT-2026-009')
        ->call('saveReceipt')
        ->assertDispatched('notify', type: 'success');

    expect(CustomerPayment::count())->toBe(1)
        ->and(CustomerCreditNote::count())->toBe(0);

    $payment = CustomerPayment::firstOrFail();
    $journal = JournalEntry::where('source_type', 'CUSTOMER_PAYMENT')
        ->where('source_id', $payment->payment_id)
        ->first();

    expect($payment->receipt_no)->toStartWith('RCT-')
        ->and($journal)->not->toBeNull()
        ->and($journal->source_type)->toBe('CUSTOMER_PAYMENT')
        ->and($journal->journal_number)->toStartWith('RCT-')
        ->and(JournalEntry::where('source_type', 'CREDIT_NOTE')->count())->toBe(0);

    // Appears on Payment Receipts screen & print, NOT on Credit Notes screen
    $this->actingAs($this->admin)
        ->get(route('finance.payment-receipts'))
        ->assertOk()
        ->assertSee('Payment Receipts')
        ->assertSee($payment->receipt_no);

    $this->actingAs($this->admin)
        ->get(route('finance.payment-receipts.print', $payment->payment_id))
        ->assertOk()
        ->assertSee('PAYMENT RECEIPT')
        ->assertSee($payment->receipt_no);

    Livewire::actingAs($this->admin)
        ->test(CreditNoteManagement::class)
        ->assertDontSee($payment->receipt_no);
});

test('credit note creates only credit note rows and journal with CN prefix without creating payment receipts', function () {
    $invoice = createOpenWholesaleInvoiceForReceiptTest($this->customer, $this->branch, $this->warehouse, $this->product, $this->admin, 10);

    Livewire::actingAs($this->admin)
        ->test(CreditNoteManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', (string) $this->customer->customer_id)
        ->set('invoice_id', (string) $invoice->invoice_id)
        ->set('note_date', '2026-12-09')
        ->set('taxable_amount', '20.000')
        ->set('tax_rate_id', (string) $this->vatStandard->tax_rate_id)
        ->set('reason', 'Damaged carton credit adjustment')
        ->call('saveCreditNote')
        ->assertHasNoErrors();

    expect(CustomerCreditNote::count())->toBe(1)
        ->and(CustomerPayment::count())->toBe(0);

    $note = CustomerCreditNote::with('journal')->firstOrFail();
    expect($note->note_no)->toStartWith('CN-')
        ->and($note->journal)->not->toBeNull()
        ->and($note->journal->source_type)->toBe('CREDIT_NOTE')
        ->and(JournalEntry::where('source_type', 'CUSTOMER_PAYMENT')->count())->toBe(0);

    // Appears on Credit Notes screen & print, NOT on Payment Receipts screen
    $this->actingAs($this->admin)
        ->get(route('finance.credit-notes.print', $note->note_id))
        ->assertOk()
        ->assertSee('CUSTOMER CREDIT NOTE')
        ->assertSee($note->note_no);

    Livewire::actingAs($this->admin)
        ->test(PaymentReceiptManagement::class)
        ->assertDontSee($note->note_no);
});

test('customer ledger statement and numbering prefixes separate receipts and credit notes clearly', function () {
    $invoice = createOpenWholesaleInvoiceForReceiptTest($this->customer, $this->branch, $this->warehouse, $this->product, $this->admin, 10);

    $payment = app(InvoiceService::class)->recordPayment($invoice->fresh(), [
        'amount' => 45.000,
        'method' => 'CASH',
        'reference' => 'CASH-01',
    ], $this->admin);

    Livewire::actingAs($this->admin)
        ->test(CreditNoteManagement::class)
        ->call('openCreateModal')
        ->set('customer_id', (string) $this->customer->customer_id)
        ->set('invoice_id', (string) $invoice->invoice_id)
        ->set('note_date', '2026-12-09')
        ->set('taxable_amount', '20.000')
        ->set('tax_rate_id', (string) $this->vatStandard->tax_rate_id)
        ->set('reason', 'Shortage adjustment')
        ->call('saveCreditNote')
        ->assertHasNoErrors();

    $note = CustomerCreditNote::firstOrFail();

    expect($payment->receipt_no)->toStartWith('RCT-')
        ->and($note->note_no)->toStartWith('CN-')
        ->and($payment->receipt_no)->not->toBe($note->note_no);

    $statement = app(ArLedgerService::class)->statement($this->customer->customer_id);
    $receiptRow = collect($statement['rows'])->firstWhere('type', 'RECEIPT');
    $creditNoteRow = collect($statement['rows'])->firstWhere('type', 'CREDIT_NOTE');

    expect($receiptRow)->not->toBeNull()
        ->and($receiptRow['type_label'])->toBe('Receipt')
        ->and($receiptRow['reference'])->toBe($payment->receipt_no)
        ->and((float) $receiptRow['credit'])->toBe(45.0)
        ->and($creditNoteRow)->not->toBeNull()
        ->and($creditNoteRow['type_label'])->toBe('Credit Note')
        ->and($creditNoteRow['reference'])->toBe($note->note_no)
        ->and((float) $creditNoteRow['credit'])->toBe(21.0);

    Livewire::actingAs($this->admin)
        ->test(CustomerLedger::class)
        ->call('selectCustomer', $this->customer->customer_id)
        ->assertSee('Receipt')
        ->assertSee('Credit Note')
        ->assertSee($payment->receipt_no)
        ->assertSee($note->note_no);
});
