<?php

use App\Http\Controllers\BranchOperations\BranchController;
use App\Http\Controllers\BranchOperations\ShiftController;
use App\Http\Controllers\Sales\Grocery\GroceryPosController;
use App\Http\Controllers\Sales\Retail\PermitVerificationController;
use App\Http\Controllers\Sales\Retail\PosController;
use App\Http\Controllers\Sales\Wholesale\CustomerCreditController;
use App\Http\Controllers\Sales\Wholesale\DeliveryNoteController;
use App\Http\Controllers\Sales\Wholesale\InvoiceController;
use App\Http\Controllers\Sales\Wholesale\QuotationController;
use App\Http\Controllers\Sales\Wholesale\SalesOrderController;
use App\Http\Controllers\System\Phase3DemoController;
use App\Http\Middleware\RequireOpenShift;
use App\Livewire\BranchOperations\BranchManagement;
use App\Livewire\BranchOperations\CounterManagement;
use App\Livewire\BranchOperations\ShiftManagement;
use App\Livewire\Dashboard;
use App\Livewire\MasterData\CategoryChannelSettings;
use App\Livewire\MasterData\CustomerManagement;
use App\Livewire\MasterData\LookupMasterManagement;
use App\Livewire\MasterData\PaymentTermManagement;
use App\Livewire\MasterData\PriceMasterManagement;
use App\Livewire\MasterData\ProductManagement;
use App\Livewire\MasterData\SupplierManagement;
use App\Livewire\MasterData\TaxVatManagement;
use App\Livewire\MasterData\UomManagement;
use App\Livewire\PurchaseImport\DutyAssessmentManagement;
use App\Livewire\PurchaseImport\GoodsReceiptManagement;
use App\Livewire\PurchaseImport\ImportShipmentManagement;
use App\Livewire\PurchaseImport\PurchaseOrderManagement;
use App\Livewire\Sales\Retail\PermitManagement;
use App\Livewire\Sales\Wholesale\CustomerCreditManagement;
use App\Livewire\Sales\Wholesale\DeliveryNoteManagement;
use App\Livewire\Sales\Wholesale\QuotationManagement;
use App\Livewire\Sales\Wholesale\SalesInvoiceManagement;
use App\Livewire\Sales\Wholesale\SalesOrderManagement;
use App\Livewire\System\AuditLogViewer;
use App\Livewire\System\CompanyManagement;
use App\Livewire\System\FacilityTypeManagement;
use App\Livewire\System\RoleManagement;
use App\Livewire\System\UserManagement;
use App\Livewire\System\WarehouseManagement;
use App\Livewire\WarehouseInventory\DutyPaidConversionManagement;
use App\Livewire\WarehouseInventory\StockAdjustments;
use App\Livewire\WarehouseInventory\StockBatches;
use App\Livewire\WarehouseInventory\StockLedger;
use App\Livewire\WarehouseInventory\StockOnHand;
use App\Livewire\WarehouseInventory\StockTransfers;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('dashboard', Dashboard::class)
    ->middleware(['auth'])
    ->name('dashboard');

// System & Facility Setup Routes
Route::middleware(['auth'])->prefix('system')->name('system.')->group(function () {
    Route::get('/company', CompanyManagement::class)->middleware('permission:System, Security & Setup,VIEW')->name('company');
    Route::get('/users', UserManagement::class)->middleware('permission:System, Security & Setup,VIEW')->name('users');
    Route::get('/roles', RoleManagement::class)->middleware('permission:System, Security & Setup,VIEW')->name('roles');
    Route::get('/audit-logs', AuditLogViewer::class)->middleware('permission:System, Security & Setup,VIEW')->name('audit-logs');

    // Branches Routes (BranchManagement Livewire)
    Route::get('/branches', BranchManagement::class)->middleware('permission:Branch & Shift Operations,VIEW')->name('branches');
    Route::get('/branches/list', BranchManagement::class)->middleware('permission:Branch & Shift Operations,VIEW')->name('branches.index');
    Route::post('/branches/switch', [BranchController::class, 'switchBranch'])->name('branches.switch');

    // Counters Routes (CounterManagement Livewire)
    Route::get('/counters', CounterManagement::class)->middleware('permission:Branch & Shift Operations,VIEW')->name('counters');
    Route::get('/counters/list', CounterManagement::class)->name('counters.index');

    Route::get('/warehouses', WarehouseManagement::class)->middleware('permission:Warehouse & Inventory,VIEW')->name('warehouses');

    // Facility Types Master Routes (FacilityTypeManagement Livewire)
    Route::get('/facility-types', FacilityTypeManagement::class)->middleware('permission:Branch & Shift Operations,VIEW')->name('facility-types');
});

// Module 2: Master Data
Route::middleware(['auth', 'permission:Master Data,VIEW'])->prefix('master-data')->name('master-data.')->group(function () {
    Route::get('/products', ProductManagement::class)->name('products');
    Route::get('/suppliers', SupplierManagement::class)->name('suppliers');
    Route::get('/customers', CustomerManagement::class)->name('customers');
    Route::get('/price-master', PriceMasterManagement::class)->name('price-master');
    Route::get('/payment-terms', PaymentTermManagement::class)->name('payment-terms');
    Route::get('/uom', UomManagement::class)->name('uom');
    Route::get('/tax-rates', TaxVatManagement::class)->name('tax-rates');
    Route::get('/lookups/{type?}', LookupMasterManagement::class)->name('lookups');
    Route::get('/category-channels', CategoryChannelSettings::class)->name('category-channels');
});

// Module 3: Purchase & Import
Route::middleware(['auth', 'permission:Purchase & Import,VIEW'])->prefix('purchase-import')->name('purchase-import.')->group(function () {
    Route::get('/purchase-orders', PurchaseOrderManagement::class)->name('purchase-orders');
    Route::get('/shipments', ImportShipmentManagement::class)->name('shipments');
    Route::get('/grns', GoodsReceiptManagement::class)->name('grns');
    Route::get('/duty-assessments', DutyAssessmentManagement::class)->name('duty-assessments');
});

// Module 4: Warehouse & Inventory
Route::middleware(['auth', 'permission:Warehouse & Inventory,VIEW'])->prefix('warehouse-inventory')->name('warehouse-inventory.')->group(function () {
    Route::get('/stock', StockOnHand::class)->name('stock');
    Route::get('/ledger', StockLedger::class)->name('ledger');
    Route::get('/ledger/export', function (\Illuminate\Http\Request $request) {
        $component = new \App\Livewire\WarehouseInventory\StockLedger();
        $component->warehouse_filter = (string) $request->input('warehouse_filter', '');
        $component->branch_filter = (string) $request->input('branch_filter', '');
        $component->product_filter = (string) $request->input('product_filter', '');
        $component->movement_type_filter = (string) $request->input('movement_type_filter', '');
        $component->duty_status_filter = (string) $request->input('duty_status_filter', '');
        $component->date_from = (string) $request->input('date_from', '');
        $component->date_to = (string) $request->input('date_to', '');
        return $component->exportCsv();
    })->name('ledger.export');
    Route::get('/batches', StockBatches::class)->name('batches');
    Route::get('/duty-conversions', DutyPaidConversionManagement::class)->name('duty-conversions');
    Route::get('/transfers', StockTransfers::class)->name('transfers');
    Route::get('/adjustments', StockAdjustments::class)->name('adjustments');
});

// Shift Management Routes
Route::middleware(['auth'])->prefix('shifts')->name('shifts.')->group(function () {
    Route::get('/', ShiftManagement::class)->name('index');
    Route::get('/open', fn () => redirect()->route('shifts.index'))->name('open');
    Route::get('/{shift}/close', fn () => redirect()->route('shifts.index'))->name('show-close');
    Route::get('/{shift}/print', [ShiftController::class, 'printSummary'])->name('print');
});

// POS Checkout Routes (Protected by RequireOpenShift middleware)
Route::middleware(['auth'])->prefix('pos')->name('pos.')->group(function () {
    Route::get('/receipt/{sale}', [PosController::class, 'receipt'])->name('receipt');
    Route::get('/sales/{sale}/invoice', [PosController::class, 'invoice'])->name('sales.invoice');
    Route::get('/sales', [PosController::class, 'sales'])->name('sales.index');
    Route::get('/sales/{sale}', [PosController::class, 'show'])->name('sales.show');
    Route::post('/sales/{sale}/void', [PosController::class, 'voidSale'])->name('sales.void');

    Route::middleware([RequireOpenShift::class])->group(function () {
        Route::get('/terminal', [PosController::class, 'terminal'])->name('terminal');
        Route::get('/products/search', [PosController::class, 'searchProducts'])->name('products.search');
        Route::get('/products/barcode/{code}', [PosController::class, 'barcodeProduct'])->name('products.barcode');
        Route::get('/customers/search', [PosController::class, 'searchCustomers'])->name('customers.search');
        Route::post('/customers/quick-create', [PosController::class, 'quickCreateCustomer'])->name('customers.quick-create');
        Route::get('/stock-availability', [PosController::class, 'stockAvailability'])->name('stock-availability');
        Route::get('/permit-lookup', [PosController::class, 'lookupPermit'])->name('permit-lookup');
        Route::post('/permit/extract', [PosController::class, 'extractPermitScreenshot'])->middleware('throttle:10,1')->name('permit.extract');
        Route::post('/promotions/preview', [PosController::class, 'promotionsPreview'])->name('promotions.preview');
        Route::post('/checkout', [PosController::class, 'checkout'])->name('checkout');
    });
});

Route::get('/retail/sales/{sale}', [PosController::class, 'show'])->middleware(['auth'])->name('retail.sales.show');

// Module: Grocery Sales
Route::middleware(['auth'])->prefix('grocery')->name('grocery.')->group(function () {
    Route::get('/receipt/{sale}', [GroceryPosController::class, 'receipt'])->name('receipt');
    Route::get('/sales/{sale}/invoice', [GroceryPosController::class, 'invoice'])->name('sales.invoice');
    Route::get('/sales', [GroceryPosController::class, 'sales'])->name('sales.index');
    Route::get('/sales/{sale}', [GroceryPosController::class, 'show'])->name('sales.show');
    Route::post('/sales/{sale}/void', [GroceryPosController::class, 'voidSale'])->name('sales.void');

    Route::middleware([RequireOpenShift::class])->group(function () {
        Route::get('/terminal', [GroceryPosController::class, 'terminal'])->name('terminal');
        Route::get('/products/search', [GroceryPosController::class, 'searchProducts'])->name('products.search');
        Route::get('/products/barcode/{code}', [GroceryPosController::class, 'barcodeProduct'])->name('products.barcode');
        Route::get('/customers/search', [GroceryPosController::class, 'searchCustomers'])->name('customers.search');
        Route::post('/customers/quick-create', [GroceryPosController::class, 'quickCreateCustomer'])->name('customers.quick-create');
        Route::get('/stock-availability', [GroceryPosController::class, 'stockAvailability'])->name('stock-availability');
        Route::post('/promotions/preview', [GroceryPosController::class, 'promotionsPreview'])->name('promotions.preview');
        Route::post('/checkout', [GroceryPosController::class, 'checkout'])->name('checkout');
    });
});

// Oman Permits Management Routes
Route::middleware(['auth'])->prefix('permits')->name('permits.')->group(function () {
    Route::get('/', PermitManagement::class)->name('index');
    Route::get('/export/csv', [PermitVerificationController::class, 'exportCsv'])->name('export');
    Route::get('/{verification}/screenshot', [PermitVerificationController::class, 'screenshot'])->name('screenshot');
});

// Module: Retail & Wholesale Sales - Wholesale Flow Routes
Route::middleware(['auth'])->prefix('wholesale')->name('wholesale.')->group(function () {
    // Wholesale Quotations
    Route::get('/quotations', QuotationManagement::class)->name('quotations.index');
    Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
    Route::get('/quotations/{quotation}/print', [QuotationController::class, 'print'])->name('quotations.print');

    // Sales Orders
    Route::get('/orders', SalesOrderManagement::class)->name('orders.index');
    Route::get('/orders/{order}', [SalesOrderController::class, 'show'])->name('orders.show');
    Route::get('/orders/{order}/print', [SalesOrderController::class, 'print'])->name('orders.print');

    // Delivery Notes
    Route::get('/delivery-notes', DeliveryNoteManagement::class)->name('delivery-notes.index');
    Route::get('/delivery-notes/{deliveryNote}', [DeliveryNoteController::class, 'show'])->name('delivery-notes.show');
    Route::get('/delivery-notes/{deliveryNote}/print', [DeliveryNoteController::class, 'print'])->name('delivery-notes.print');

    // Sales Invoices
    Route::get('/invoices', SalesInvoiceManagement::class)->name('invoices.index');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');

    // Customer Credit Management
    Route::get('/credit', CustomerCreditManagement::class)->name('credit.index');
    Route::get('/credit/{customer}', [CustomerCreditController::class, 'show'])->name('credit.show');
    Route::get('/credit/{customer}/print', [CustomerCreditController::class, 'print'])->name('credit.print');
});

// Module: Promotions & Expiry Management
Route::middleware(['auth', 'permission:Promotions & Expiry Management,VIEW'])->group(function () {
    Route::get('/promotions', \App\Livewire\Promotions\PromotionManagement::class)->name('promotions.index');
    Route::get('/expiry', \App\Livewire\Promotions\ExpiryDashboard::class)->name('expiry.index');
});

// Module: Harbor, Grocery & E-Commerce
Route::middleware(['auth', 'permission:Harbor, Grocery & E-Commerce,VIEW'])->group(function () {
    Route::prefix('harbor')->name('harbor.')->group(function () {
        Route::get('/vessels', \App\Livewire\Harbor\VesselManagement::class)->name('vessels.index');
        Route::get('/requisitions', \App\Livewire\Harbor\HarborRequisitionManagement::class)->name('requisitions.index');
        Route::get('/requisitions/{id}', \App\Livewire\Harbor\HarborRequisitionShow::class)->name('requisitions.show');
    });

    Route::middleware(['ecommerce.enabled'])->group(function () {
        Route::get('/ecommerce/orders', \App\Livewire\Ecommerce\OnlineOrderManagement::class)->name('ecommerce.orders.index');
        Route::get('/ecommerce/api-keys', \App\Livewire\Ecommerce\ApiKeyManagement::class)->name('ecommerce.api-keys.index');
    });
});

// Phase 5: Finance & Accounting Routes
Route::middleware(['auth'])->prefix('finance')->name('finance.')->group(function () {
    Route::get('/dashboard', \App\Livewire\Finance\AccountsDashboard::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('dashboard');
    Route::get('/chart-of-accounts', \App\Livewire\Finance\ChartOfAccountsManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('chart-of-accounts');
    Route::get('/journal-entries', \App\Livewire\Finance\JournalEntryManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('journal-entries');
    Route::get('/standard-journal-vouchers', \App\Livewire\Finance\StandardJournalVoucherManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('standard-journal-vouchers');
    Route::get('/general-ledger', \App\Livewire\Finance\GeneralLedgerReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('general-ledger');
    Route::get('/currencies', \App\Livewire\Finance\CurrencyManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('currencies');
    Route::get('/exchange-rates', \App\Livewire\Finance\ExchangeRateManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('exchange-rates');
    Route::get('/revaluation', \App\Livewire\Finance\RevaluationManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('revaluation');
    Route::get('/account-mappings', \App\Livewire\Finance\AccountMappingSettings::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('account-mappings');
    Route::get('/fiscal-periods', \App\Livewire\Finance\FiscalPeriodManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('fiscal-periods');
    Route::get('/bank-accounts', \App\Livewire\Finance\BankAccountManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('bank-accounts');
    Route::get('/bank-accounts/{bankAccount}/cheque-test', [\App\Http\Controllers\Finance\ChequePrintController::class, 'alignmentTest'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('bank-accounts.cheque-test');
    Route::get('/bank-accounts/{bankAccount}/cheque-test/pdf', [\App\Http\Controllers\Finance\ChequePrintController::class, 'alignmentTestPdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('bank-accounts.cheque-test.pdf');
    Route::get('/bank-accounts/{bankAccount}/cheque-scan', [\App\Http\Controllers\Finance\ChequePrintController::class, 'previewScan'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('bank-accounts.cheque-scan');
    Route::get('/vouchers', \App\Livewire\Finance\VoucherManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('vouchers');
    Route::get('/vouchers/{journal}/print', \App\Http\Controllers\Finance\VoucherPrintController::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('vouchers.print');
    Route::get('/cheques', \App\Livewire\Finance\ChequeManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('cheques');
    Route::get('/cheques/{cheque}/print', [\App\Http\Controllers\Finance\ChequePrintController::class, 'print'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('cheques.print');
    Route::get('/cheques/{cheque}/pdf', [\App\Http\Controllers\Finance\ChequePrintController::class, 'printPdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('cheques.pdf');
    Route::get('/cheques/{cheque}/received-slip', [\App\Http\Controllers\Finance\ChequePrintController::class, 'receivedSlip'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('cheques.received-slip');
    Route::get('/cheque-templates', \App\Livewire\Finance\ChequeTemplateManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('cheque-templates');
    Route::get('/cheque-templates/{template}/image', [\App\Http\Controllers\Finance\ChequePrintController::class, 'templateImage'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('cheque-templates.image');
    Route::get('/cheque-templates/{template}/test', [\App\Http\Controllers\Finance\ChequePrintController::class, 'templateAlignmentTest'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('cheque-templates.test');
    Route::get('/cheque-templates/{template}/test/pdf', [\App\Http\Controllers\Finance\ChequePrintController::class, 'templateAlignmentTestPdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('cheque-templates.test.pdf');
    Route::get('/bank-reconciliation', \App\Livewire\Finance\BankReconciliation::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('bank-reconciliation');
    Route::get('/bank-reconciliation/{reconciliation}/print', \App\Http\Controllers\Finance\BankReconciliationPrintController::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('bank-reconciliation.print');
    Route::get('/opening-balances', \App\Livewire\Finance\OpeningBalanceEntry::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('opening-balances');
    Route::get('/customer-ledger', \App\Livewire\Finance\CustomerLedger::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('customer-ledger');
    Route::get('/customer-ledger/invoices-pdf', [\App\Http\Controllers\Finance\CustomerLedgerPdfController::class, 'invoices'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('customer-ledger.invoices-pdf');
    Route::get('/customer-ledger/statement-pdf', [\App\Http\Controllers\Finance\CustomerLedgerPdfController::class, 'statement'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('customer-ledger.statement-pdf');
    Route::get('/ar-ageing', \App\Livewire\Finance\ArAgeingReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('ar-ageing');
    Route::get('/ar-ageing/pdf', [\App\Http\Controllers\Finance\ArAgeingExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('ar-ageing.pdf');
    Route::get('/ar-ageing/excel', [\App\Http\Controllers\Finance\ArAgeingExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('ar-ageing.excel');
    Route::get('/payment-receipts', \App\Livewire\Finance\PaymentReceiptManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('payment-receipts');
    Route::get('/payment-receipts/{payment}/print', \App\Http\Controllers\Finance\PaymentReceiptPrintController::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('payment-receipts.print');
    Route::get('/credit-notes', \App\Livewire\Finance\CreditNoteManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('credit-notes');
    Route::get('/credit-notes/{note}/print', [\App\Http\Controllers\Finance\CreditDebitNotePrintController::class, 'creditNote'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('credit-notes.print');
    Route::get('/supplier-bills', \App\Livewire\Finance\SupplierBillManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('supplier-bills');
    Route::get('/debit-notes', \App\Livewire\Finance\DebitNoteManagement::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('debit-notes');
    Route::get('/debit-notes/{note}/print', [\App\Http\Controllers\Finance\CreditDebitNotePrintController::class, 'debitNote'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('debit-notes.print');
    Route::get('/supplier-ledger', \App\Livewire\Finance\SupplierLedger::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('supplier-ledger');
    Route::get('/supplier-ledger/pdf', [\App\Http\Controllers\Finance\SupplierLedgerExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('supplier-ledger.pdf');
    Route::get('/supplier-ledger/excel', [\App\Http\Controllers\Finance\SupplierLedgerExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('supplier-ledger.excel');
    Route::get('/ap-ageing', \App\Livewire\Finance\ApAgeingReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('ap-ageing');
    Route::get('/ap-ageing/print', [\App\Http\Controllers\Finance\ApLedgerPrintController::class, 'apAgeingDetail'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('ap-ageing.print');
    Route::get('/ap-ageing/detail-csv', [\App\Http\Controllers\Finance\ApLedgerPrintController::class, 'apAgeingDetailCsv'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('ap-ageing.detail-csv');
    Route::get('/ap-ageing/pdf', [\App\Http\Controllers\Finance\ApAgeingExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('ap-ageing.pdf');
    Route::get('/ap-ageing/excel', [\App\Http\Controllers\Finance\ApAgeingExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('ap-ageing.excel');
    Route::get('/reports/vat-return', \App\Livewire\Finance\VatReturnReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.vat-return');
    Route::get('/reports/vat-return/print', \App\Http\Controllers\Finance\VatReturnPrintController::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.vat-return.print');
    Route::get('/reports/vat-return/pdf', [\App\Http\Controllers\Finance\VatReturnExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.vat-return.pdf');
    Route::get('/reports/vat-return/excel', [\App\Http\Controllers\Finance\VatReturnExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.vat-return.excel');
    Route::get('/reports/cash-bank-book', \App\Livewire\Finance\CashBankBook::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.cash-bank-book');
    Route::get('/reports/cash-bank-book/pdf', [\App\Http\Controllers\Finance\CashBankBookExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.cash-bank-book.pdf');
    Route::get('/reports/cash-bank-book/excel', [\App\Http\Controllers\Finance\CashBankBookExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.cash-bank-book.excel');
    Route::get('/reports/day-book', \App\Livewire\Finance\DayBook::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.day-book');
    Route::get('/reports/day-book/pdf', [\App\Http\Controllers\Finance\DayBookExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.day-book.pdf');
    Route::get('/reports/day-book/excel', [\App\Http\Controllers\Finance\DayBookExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.day-book.excel');
    Route::get('/reports/acc-vouchers', \App\Livewire\Finance\AccVouchersReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.acc-vouchers');
    Route::get('/reports/acc-vouchers/pdf', [\App\Http\Controllers\Finance\AccVouchersExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.acc-vouchers.pdf');
    Route::get('/reports/acc-vouchers/excel', [\App\Http\Controllers\Finance\AccVouchersExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.acc-vouchers.excel');
    Route::get('/reports/trial-balance', \App\Livewire\Finance\TrialBalanceReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.trial-balance');
    Route::get('/reports/trial-balance/print', [\App\Http\Controllers\Finance\FinancialStatementPrintController::class, 'trialBalance'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.trial-balance.print');
    Route::get('/reports/trial-balance/pdf', [\App\Http\Controllers\Finance\TrialBalanceExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.trial-balance.pdf');
    Route::get('/reports/trial-balance/excel', [\App\Http\Controllers\Finance\TrialBalanceExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.trial-balance.excel');
    Route::get('/reports/gl-enquiry', \App\Livewire\Finance\GlEnquiryReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.gl-enquiry');
    Route::get('/reports/gl-enquiry/print', [\App\Http\Controllers\Finance\FinancialStatementPrintController::class, 'glEnquiry'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.gl-enquiry.print');
    Route::get('/reports/gl-enquiry/pdf', [\App\Http\Controllers\Finance\GlEnquiryExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.gl-enquiry.pdf');
    Route::get('/reports/gl-enquiry/excel', [\App\Http\Controllers\Finance\GlEnquiryExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.gl-enquiry.excel');
    Route::get('/reports/profit-loss', \App\Livewire\Finance\ProfitAndLossReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.profit-loss');
    Route::get('/reports/profit-loss/print', [\App\Http\Controllers\Finance\FinancialStatementPrintController::class, 'profitAndLoss'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.profit-loss.print');
    Route::get('/reports/profit-loss/pdf', [\App\Http\Controllers\Finance\ProfitAndLossExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.profit-loss.pdf');
    Route::get('/reports/profit-loss/excel', [\App\Http\Controllers\Finance\ProfitAndLossExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.profit-loss.excel');
    Route::get('/reports/balance-sheet', \App\Livewire\Finance\BalanceSheetReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.balance-sheet');
    Route::get('/reports/balance-sheet/print', [\App\Http\Controllers\Finance\FinancialStatementPrintController::class, 'balanceSheet'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.balance-sheet.print');
    Route::get('/reports/balance-sheet/pdf', [\App\Http\Controllers\Finance\BalanceSheetExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.balance-sheet.pdf');
    Route::get('/reports/balance-sheet/excel', [\App\Http\Controllers\Finance\BalanceSheetExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.balance-sheet.excel');
    Route::get('/reports/control-account-summary', \App\Livewire\Finance\ControlAccountSummaryReport::class)
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.control-account-summary');
    Route::get('/reports/control-account-summary/print', [\App\Http\Controllers\Finance\FinancialStatementPrintController::class, 'controlAccountSummary'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.control-account-summary.print');
    Route::get('/reports/control-account-summary/pdf', [\App\Http\Controllers\Finance\ControlAccountSummaryExportController::class, 'pdf'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.control-account-summary.pdf');
    Route::get('/reports/control-account-summary/excel', [\App\Http\Controllers\Finance\ControlAccountSummaryExportController::class, 'excel'])
        ->middleware('permission:Finance — Core Accounting,VIEW')
        ->name('reports.control-account-summary.excel');
});

// Phase 3 Exit Demo & Walkthrough Routes
Route::middleware(['auth'])->prefix('phase3')->name('phase3.')->group(function () {
    Route::get('/demo', [Phase3DemoController::class, 'index'])->name('demo');
    Route::post('/demo/run', [Phase3DemoController::class, 'run'])->name('demo.run');
    Route::post('/demo/reset', [Phase3DemoController::class, 'reset'])->name('demo.reset');
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
