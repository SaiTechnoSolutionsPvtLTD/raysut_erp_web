<?php

declare(strict_types=1);

use App\Livewire\Finance\ArAgeingReport;
use App\Models\Branch;
use App\Models\Customer;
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
use App\Models\WholesaleQuotation;
use App\Services\ArLedgerService;
use App\Services\DeliveryNoteService;
use App\Services\FinancialStatementsService;
use App\Services\InvoiceService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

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

    $vat5 = TaxVatRate::where('rate_percent', 5.00)->firstOrFail();
    $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $cat = ProductCategory::firstOrCreate(['category_code' => 'CAT-CH-SPLIT'], ['category_name' => 'Channel Split Goods', 'is_active' => true]);

    $this->product = Product::create([
        'sku_code' => 'SKU-CH-SPLIT-01',
        'product_name' => 'Channel Split Carton',
        'category_id' => $cat->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vat5->tax_rate_id,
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
        'batch_number' => 'BATCH-CH-SPLIT-01',
        'product_id' => $this->product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-12-31',
    ]);
    app(StockLedgerService::class)->recordIntake($this->warehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 500);

    $this->wholesaleCustomer = Customer::create([
        'customer_code' => 'CUST-WS-SPLIT',
        'customer_name' => 'Wholesale Beverage Corp',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $this->retailCustomer = Customer::create([
        'customer_code' => 'CUST-RT-SPLIT',
        'customer_name' => 'Walk-in Retail Account',
        'customer_segment' => 'RETAIL',
        'customer_type' => 'RETAIL',
        'credit_limit' => 2000.000,
        'payment_terms_days' => 15,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);
});

function createChannelInvoiceForAgeing(
    Customer $customer,
    Branch $branch,
    Warehouse $warehouse,
    Product $product,
    User $user,
    int $qty,
    string $orderChannel,
    string $dueDate
): SalesInvoice {
    $so = app(SalesOrderService::class)->create([
        'order_channel' => $orderChannel,
        'customer_id' => $customer->customer_id,
        'branch_id' => $branch->branch_id,
        'warehouse_id' => $warehouse->warehouse_id,
    ], [
        ['product_id' => $product->product_id, 'quantity' => $qty, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $user);

    app(SalesOrderService::class)->confirm($so, $user);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => $qty],
    ], ['vehicle_no' => 'OM-CH-1', 'driver_name' => 'Salim'], $user);

    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $user, [
        'invoice_date' => '2026-12-09',
    ]);

    $invoice->due_date = $dueDate;
    $invoice->save();

    return $invoice->fresh();
}

test('ar ageing splits wholesale and retail channels accurately and combined totals reconcile with GL receivable', function () {
    // Wholesale: 2 qty (21.000 current) + 3 qty (31.500 1-30 overdue) = 52.500
    createChannelInvoiceForAgeing($this->wholesaleCustomer, $this->branch, $this->warehouse, $this->product, $this->admin, 2, 'WHOLESALE', '2026-12-20');
    createChannelInvoiceForAgeing($this->wholesaleCustomer, $this->branch, $this->warehouse, $this->product, $this->admin, 3, 'WHOLESALE', '2026-11-20');

    // Retail: 4 qty (42.000 31-60 overdue) = 42.000
    createChannelInvoiceForAgeing($this->retailCustomer, $this->branch, $this->warehouse, $this->product, $this->admin, 4, 'RETAIL', '2026-10-25');

    $ar = app(ArLedgerService::class);
    $all = $ar->ageing('2026-12-09', null, null, 'ALL');
    $wholesaleOnly = $ar->ageing('2026-12-09', null, null, 'WHOLESALE');
    $retailOnly = $ar->ageing('2026-12-09', null, null, 'RETAIL');

    // Individual channel totals
    expect((float) $wholesaleOnly['totals']['total'])->toBe(52.500)
        ->and((float) $wholesaleOnly['totals']['current'])->toBe(21.000)
        ->and((float) $wholesaleOnly['totals']['days_1_30'])->toBe(31.500)
        ->and((int) $wholesaleOnly['totals']['invoice_count'])->toBe(2)
        ->and(count($wholesaleOnly['channels']['RETAIL']['rows']))->toBe(0);

    expect((float) $retailOnly['totals']['total'])->toBe(42.000)
        ->and((float) $retailOnly['totals']['days_31_60'])->toBe(42.000)
        ->and((int) $retailOnly['totals']['invoice_count'])->toBe(1)
        ->and(count($retailOnly['channels']['WHOLESALE']['rows']))->toBe(0);

    // Combined totals reconcile exactly: Wholesale + Retail === ALL === GL Control Account
    $wsT = $all['channels']['WHOLESALE']['totals'];
    $rtT = $all['channels']['RETAIL']['totals'];
    expect(round((float) $wsT['total'] + (float) $rtT['total'], 3))->toBe(round((float) $all['totals']['total'], 3))
        ->and(round((float) $all['totals']['total'], 3))->toBe(94.500)
        ->and((int) $wsT['invoice_count'] + (int) $rtT['invoice_count'])->toBe((int) $all['totals']['invoice_count']);

    $ctrl = app(FinancialStatementsService::class)->controlAccountSummary('2026-12-09');
    $arControl = collect($ctrl['rows'])->firstWhere('key', 'RECEIVABLE');
    expect(round((float) $arControl['subledger_total'], 3))->toBe(round((float) $all['totals']['total'], 3))
        ->and(round((float) $arControl['gl_balance'], 3))->toBe(round((float) $all['totals']['total'], 3));

    // Livewire UI shows both sections & Grand Total in ALL, and isolates each when filtered
    Livewire::actingAs($this->admin)
        ->test(ArAgeingReport::class)
        ->set('as_of_date', '2026-12-09')
        ->set('channel', 'ALL')
        ->assertSee('Wholesale receivables ageing')
        ->assertSee('Retail receivables ageing')
        ->assertSee('Wholesale Subtotal')
        ->assertSee('Retail Subtotal')
        ->assertSee('Grand Total')
        ->assertSee('52.500')
        ->assertSee('42.000')
        ->assertSee('94.500');

    Livewire::actingAs($this->admin)
        ->test(ArAgeingReport::class)
        ->set('as_of_date', '2026-12-09')
        ->set('channel', 'WHOLESALE')
        ->assertSee('Wholesale receivables ageing')
        ->assertSee('Wholesale Subtotal')
        ->assertSee('Wholesale Beverage Corp')
        ->assertSee('52.500')
        ->assertDontSee('Retail receivables ageing')
        ->assertDontSee('Retail Subtotal')
        ->assertDontSee('Grand total summary');

    Livewire::actingAs($this->admin)
        ->test(ArAgeingReport::class)
        ->set('as_of_date', '2026-12-09')
        ->set('channel', 'RETAIL')
        ->assertSee('Retail receivables ageing')
        ->assertSee('Retail Subtotal')
        ->assertSee('Walk-in Retail Account')
        ->assertSee('42.000')
        ->assertDontSee('Wholesale receivables ageing')
        ->assertDontSee('Wholesale Subtotal')
        ->assertDontSee('Grand total summary');

    // PDF & Excel exports respect channel filter & split
    $pdfAll = $this->actingAs($this->admin)
        ->get(route('finance.ar-ageing.pdf', ['as_of_date' => '2026-12-09', 'channel' => 'ALL']));
    $pdfAll->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($pdfAll->getContent())->toStartWith('%PDF-');

    $excelRetail = $this->actingAs($this->admin)
        ->get(route('finance.ar-ageing.excel', ['as_of_date' => '2026-12-09', 'channel' => 'RETAIL']));
    $excelRetail->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tmpRetail = tempnam(sys_get_temp_dir(), 'ar_rt_');
    file_put_contents($tmpRetail, $excelRetail->getFile() ? file_get_contents($excelRetail->getFile()->getPathname()) : $excelRetail->getContent());
    $wbRetail = IOFactory::load($tmpRetail);
    @unlink($tmpRetail);

    $sheetRetail = $wbRetail->getSheet(0);
    expect($sheetRetail->getCell('A6')->getValue())->toBe('CUST-RT-SPLIT')
        ->and(round((float) $sheetRetail->getCell('H7')->getValue(), 3))->toBe(42.000);

    // Combined Excel contains both Wholesale Subtotal, Retail Subtotal, and Grand Total
    $excelAll = $this->actingAs($this->admin)
        ->get(route('finance.ar-ageing.excel', ['as_of_date' => '2026-12-09', 'channel' => 'ALL']));
    $excelAll->assertOk();

    $tmpAll = tempnam(sys_get_temp_dir(), 'ar_all_');
    file_put_contents($tmpAll, $excelAll->getFile() ? file_get_contents($excelAll->getFile()->getPathname()) : $excelAll->getContent());
    $wbAll = IOFactory::load($tmpAll);
    @unlink($tmpAll);

    $allColA = collect($wbAll->getSheet(0)->toArray())->pluck(0)->all();
    expect($allColA)->toContain('Wholesale Subtotal')
        ->and($allColA)->toContain('Retail Subtotal')
        ->and($allColA)->toContain('Grand Total');
});

test('ar ageing classifies retail-segment and ecommerce invoices under RETAIL and wholesale quotation orders under WHOLESALE', function () {
    // Retail-segment customer whose DB customer_type defaulted to WHOLESALE (e.g. permit individual customer)
    $retailSegCust = Customer::create([
        'customer_code' => 'CUST-SEG-RT',
        'customer_name' => 'Retail Permit Holder',
        'customer_segment' => 'RETAIL',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 2000.000,
        'payment_terms_days' => 15,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);
    $retailSegInv = createChannelInvoiceForAgeing($retailSegCust, $this->branch, $this->warehouse, $this->product, $this->admin, 2, 'WHOLESALE', '2026-12-20');

    // E-Commerce order invoice
    $ecomInv = createChannelInvoiceForAgeing($this->retailCustomer, $this->branch, $this->warehouse, $this->product, $this->admin, 1, 'ECOMMERCE', '2026-12-20');

    // Wholesale Quotation-linked sales order invoice
    $quote = WholesaleQuotation::create([
        'quote_no' => 'QT-AR-SPLIT-01',
        'customer_id' => $this->wholesaleCustomer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'valid_until' => '2026-12-31',
        'status' => 'CONVERTED',
        'subtotal' => 30.000,
        'vat_total' => 1.500,
        'grand_total' => 31.500,
        'payment_terms_days' => 30,
        'created_by' => $this->admin->user_id,
    ]);
    $quoteSo = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'quotation_id' => $quote->quotation_id,
        'customer_id' => $this->wholesaleCustomer->customer_id,
        'branch_id' => $this->branch->branch_id,
        'warehouse_id' => $this->warehouse->warehouse_id,
    ], [
        ['product_id' => $this->product->product_id, 'quantity' => 3, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $this->admin);
    app(SalesOrderService::class)->confirm($quoteSo, $this->admin);
    $quoteDn = app(DeliveryNoteService::class)->createAndDispatch($quoteSo->fresh(), [
        ['order_item_id' => $quoteSo->items->first()->item_id, 'quantity' => 3],
    ], ['vehicle_no' => 'OM-QT-1', 'driver_name' => 'Salim'], $this->admin);
    $quoteInv = app(InvoiceService::class)->postFromDeliveryNote($quoteDn, $this->admin, [
        'invoice_date' => '2026-12-09',
    ]);

    $ar = app(ArLedgerService::class);
    expect($ar->resolveInvoiceChannel($retailSegInv->fresh(['customer', 'salesOrder'])))->toBe('RETAIL')
        ->and($ar->resolveInvoiceChannel($ecomInv->fresh(['customer', 'salesOrder'])))->toBe('RETAIL')
        ->and($ar->resolveInvoiceChannel($quoteInv->fresh(['customer', 'salesOrder'])))->toBe('WHOLESALE');

    $ageing = $ar->ageing('2026-12-09', null, null, 'ALL');
    expect((float) $ageing['channels']['RETAIL']['totals']['total'])->toBe(31.500)
        ->and((float) $ageing['channels']['WHOLESALE']['totals']['total'])->toBe(31.500);
});
