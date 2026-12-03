<?php

declare(strict_types=1);

use App\Exports\Finance\ArAgeingExport;
use App\Livewire\Finance\ArAgeingReport;
use App\Livewire\Finance\CustomerLedger;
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
use App\Services\ArLedgerService;
use App\Services\DeliveryNoteService;
use App\Services\InvoiceService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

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
            'branch_code' => 'BR-EXP-SLL',
            'branch_name' => 'Salalah Export Branch',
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
            'warehouse_code' => 'WH-EXP-SLL',
            'warehouse_name' => 'Salalah Export Warehouse',
            'warehouse_type' => 'MAIN',
            'sales_channel' => 'WHOLESALE',
            'is_active' => true,
        ]);

    $vatStandard = TaxVatRate::firstOrCreate(
        ['rate_percent' => 5.00],
        ['tax_name' => 'Standard VAT 5%', 'tax_type' => 'VAT', 'effective_from' => '2021-04-16', 'is_active' => true]
    );
    $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
    $cat = ProductCategory::create([
        'category_code' => 'CAT-AR-EXP',
        'category_name' => 'AR Export Test Cat',
        'is_active' => true,
        'grocery_allowed' => false,
        'ecommerce_allowed' => false,
    ]);

    $this->product = Product::create([
        'sku_code' => 'AR-EXP-SKU',
        'product_name' => 'Arabic / Muscat Case — مشروبات',
        'category_id' => $cat->category_id,
        'base_uom_id' => $uom->uom_id,
        'tax_rate_id' => $vatStandard->tax_rate_id,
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

    $batch = StockBatch::create([
        'batch_number' => 'AR-EXP-BATCH',
        'product_id' => $this->product->product_id,
        'duty_status' => 'DUTY_PAID',
        'expiry_date' => '2028-06-01',
    ]);

    $stockLedger = app(StockLedgerService::class);
    $stockLedger->recordIntake($this->warehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 500);
    $stockLedger->recordIntake($this->otherWarehouse->warehouse_id, $this->product->product_id, $batch->batch_id, 500);

    $this->customerA = Customer::create([
        'customer_code' => 'CUST-EXP-A',
        'customer_name' => 'Alpha Trading LLC شركة ألفا',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 30,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $this->customerB = Customer::create([
        'customer_code' => 'CUST-EXP-B',
        'customer_name' => 'Beta Maritime Co',
        'customer_segment' => 'WHOLESALE',
        'customer_type' => 'WHOLESALE',
        'credit_limit' => 5000.000,
        'payment_terms_days' => 15,
        'credit_status' => 'ACTIVE',
        'is_active' => true,
    ]);

    $this->scopedRole = Role::create([
        'role_name' => 'AR Export Scoped Role',
        'description' => 'Branch-scoped finance viewer',
    ]);
    $financePermId = DB::table('permissions')
        ->where('module_name', 'Finance — Core Accounting')
        ->where('action_code', 'VIEW')
        ->value('permission_id');
    DB::table('role_permissions')->insert([
        'role_id' => $this->scopedRole->role_id,
        'permission_id' => $financePermId,
    ]);

    $this->scopedUser = User::create([
        'username' => 'scoped_ar_exp_user',
        'full_name' => 'Muscat Export Viewer',
        'email' => 'scoped.exp@rmsc.om',
        'password_hash' => bcrypt('password'),
        'default_branch_id' => $this->branch->branch_id,
        'is_active' => true,
    ]);
    $this->scopedUser->roles()->attach($this->scopedRole->role_id);
    $this->scopedUser->branches()->attach($this->branch->branch_id);
    $this->scopedUser->load('roles.permissions', 'branches');
});

function createPostedInvoiceForExportTest(
    Customer $customer,
    Branch $branch,
    Warehouse $warehouse,
    Product $product,
    User $user,
    int $qty,
    string $invoiceDate,
    string $dueDate
): SalesInvoice {
    $so = app(SalesOrderService::class)->create([
        'order_channel' => 'WHOLESALE',
        'customer_id' => $customer->customer_id,
        'branch_id' => $branch->branch_id,
        'warehouse_id' => $warehouse->warehouse_id,
        'payment_terms_days' => 30,
    ], [
        ['product_id' => $product->product_id, 'quantity' => $qty, 'unit_price' => 10.000, 'vat_rate' => 5.00],
    ], $user);

    app(SalesOrderService::class)->confirm($so, $user);
    $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
        ['order_item_id' => $so->items->first()->item_id, 'quantity' => $qty],
    ], ['vehicle_no' => 'OM-EXP-1', 'driver_name' => 'Salim'], $user);

    $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $user, [
        'invoice_date' => $invoiceDate,
    ]);

    $invoice->due_date = $dueDate;
    $invoice->save();

    return $invoice->fresh();
}

test('customer ledger screen shows pdf buttons and invoices/statement pdf endpoints return 200 application/pdf', function () {
    $inv = createPostedInvoiceForExportTest($this->customerA, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 2, '2026-11-20', '2026-12-20');
    app(InvoiceService::class)->recordPayment($inv, [
        'amount' => 5.000,
        'method' => 'CASH',
        'reference' => 'PMT-EXP-1',
    ], $this->superAdmin);

    Livewire::actingAs($this->superAdmin)
        ->test(CustomerLedger::class)
        ->call('selectCustomer', $this->customerA->customer_id)
        ->assertSee('View PDF')
        ->assertSee('Download PDF')
        ->assertSee(route('finance.customer-ledger.invoices-pdf', ['customer_id' => $this->customerA->customer_id]), false)
        ->assertSee(route('finance.customer-ledger.statement-pdf', ['customer_id' => $this->customerA->customer_id]), false);

    $invStream = $this->actingAs($this->superAdmin)
        ->get(route('finance.customer-ledger.invoices-pdf', ['customer_id' => $this->customerA->customer_id]));
    $invStream->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect($invStream->getContent())->toStartWith('%PDF-');

    $invDownload = $this->actingAs($this->superAdmin)
        ->get(route('finance.customer-ledger.invoices-pdf', [
            'customer_id' => $this->customerA->customer_id,
            'download' => 1,
        ]));
    $invDownload->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect((string) $invDownload->headers->get('content-disposition'))->toContain('attachment;');

    $stmtStream = $this->actingAs($this->superAdmin)
        ->get(route('finance.customer-ledger.statement-pdf', ['customer_id' => $this->customerA->customer_id]));
    $stmtStream->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect($stmtStream->getContent())->toStartWith('%PDF-');
});

test('branch scoped user gets 403 when exporting ledger or ageing for an unauthorized branch', function () {
    $this->actingAs($this->scopedUser)
        ->get(route('finance.customer-ledger.invoices-pdf', [
            'customer_id' => $this->customerA->customer_id,
            'branch_id' => $this->otherBranch->branch_id,
        ]))
        ->assertForbidden();

    $this->actingAs($this->scopedUser)
        ->get(route('finance.customer-ledger.statement-pdf', [
            'customer_id' => $this->customerA->customer_id,
            'branch_id' => $this->otherBranch->branch_id,
        ]))
        ->assertForbidden();

    $this->actingAs($this->scopedUser)
        ->get(route('finance.ar-ageing.pdf', [
            'branch_id' => $this->otherBranch->branch_id,
        ]))
        ->assertForbidden();

    $this->actingAs($this->scopedUser)
        ->get(route('finance.ar-ageing.excel', [
            'branch_id' => $this->otherBranch->branch_id,
        ]))
        ->assertForbidden();
});

test('ar ageing pdf and excel return valid files whose totals match ArLedgerService::ageing and respect customer_id filter', function () {
    // Customer A: 21.000 current, 31.500 (1-30 days overdue) => Total 52.500, 2 invoices
    createPostedInvoiceForExportTest($this->customerA, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 2, '2026-11-25', '2026-12-25');
    createPostedInvoiceForExportTest($this->customerA, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 3, '2026-10-20', '2026-11-15');

    // Customer B: 42.000 (60+ days overdue) => Total 42.000, 1 invoice
    createPostedInvoiceForExportTest($this->customerB, $this->branch, $this->warehouse, $this->product, $this->superAdmin, 4, '2026-08-01', '2026-09-01');

    // Old CSV route and component method no longer exist
    expect(method_exists(ArAgeingReport::class, 'exportCsv'))->toBeFalse()
        ->and(Route::has('finance.ar-ageing.csv'))->toBeFalse();

    // Screen shows Export PDF & Export Excel buttons and hides Export CSV
    Livewire::actingAs($this->superAdmin)
        ->test(ArAgeingReport::class)
        ->set('as_of_date', '2026-12-02')
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertDontSee('Export CSV');

    // 1. AR Ageing PDF returns 200 application/pdf
    $pdfRes = $this->actingAs($this->superAdmin)
        ->get(route('finance.ar-ageing.pdf', ['as_of_date' => '2026-12-02']));
    $pdfRes->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect($pdfRes->getContent())->toStartWith('%PDF-');

    // 2. Real Excel stream opens in PhpSpreadsheet, checks sheet title, numeric '#,##0.000' cells, and exact totals
    $excelRes = $this->actingAs($this->superAdmin)
        ->get(route('finance.ar-ageing.excel', ['as_of_date' => '2026-12-02']));
    $excelRes->assertOk()
        ->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

    $tmpFile = tempnam(sys_get_temp_dir(), 'ar_ageing_');
    file_put_contents($tmpFile, $excelRes->getFile() ? file_get_contents($excelRes->getFile()->getPathname()) : $excelRes->getContent());

    $spreadsheet = IOFactory::load($tmpFile);
    @unlink($tmpFile);

    expect($spreadsheet->getSheetCount())->toBe(1);
    $sheet = $spreadsheet->getSheet(0);
    expect($sheet->getTitle())->toBe('AR Ageing')
        ->and($sheet->getFreezePane())->toBe('A6');

    $ageing = app(ArLedgerService::class)->ageing('2026-12-02');
    $expectedTotals = $ageing['totals'];
    $totalsRowIndex = 6 + count($ageing['rows']);

    expect($sheet->getCell("D6")->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.000')
        ->and($sheet->getCell("H6")->getDataType())->toBe('n')
        ->and($sheet->getCell("A{$totalsRowIndex}")->getValue())->toBe('Totals')
        ->and((int) $sheet->getCell("C{$totalsRowIndex}")->getValue())->toBe((int) $expectedTotals['invoice_count'])
        ->and(round((float) $sheet->getCell("D{$totalsRowIndex}")->getValue(), 3))->toBe(round((float) $expectedTotals['current'], 3))
        ->and(round((float) $sheet->getCell("E{$totalsRowIndex}")->getValue(), 3))->toBe(round((float) $expectedTotals['days_1_30'], 3))
        ->and(round((float) $sheet->getCell("F{$totalsRowIndex}")->getValue(), 3))->toBe(round((float) $expectedTotals['days_31_60'], 3))
        ->and(round((float) $sheet->getCell("G{$totalsRowIndex}")->getValue(), 3))->toBe(round((float) $expectedTotals['days_60_plus'], 3))
        ->and(round((float) $sheet->getCell("H{$totalsRowIndex}")->getValue(), 3))->toBe(round((float) $expectedTotals['total'], 3));

    // 3. Filtering by customer_id limits rows in Excel export
    Excel::fake();
    $this->actingAs($this->superAdmin)
        ->get(route('finance.ar-ageing.excel', [
            'as_of_date' => '2026-12-02',
            'customer_id' => $this->customerB->customer_id,
        ]))
        ->assertOk();

    Excel::assertDownloaded('ar_ageing_report_20261202.xlsx', function (ArAgeingExport $export) {
        $rows = $export->array();
        // Header (4) + Column Headings (1) + 1 customer row + Totals (1) = 7 rows
        $dataRow = $rows[5];
        $totalRow = $rows[6];

        return count($rows) === 7
            && $dataRow[0] === 'CUST-EXP-B'
            && (float) $dataRow[6] === 42.000
            && (float) $totalRow[7] === 42.000;
    });
});
