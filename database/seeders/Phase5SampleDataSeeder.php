<?php

namespace Database\Seeders;

use App\Models\AccountGroup;
use App\Models\AccountMapping;
use App\Models\AccountType;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Cheque;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerCreditNote;
use App\Models\CustomerPayment;
use App\Models\ExchangeRate;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptNote;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StandardJournalTemplate;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountMappingService;
use App\Services\ChequePrintService;
use App\Services\CreditDebitNoteService;
use App\Services\DeliveryNoteService;
use App\Services\FinancePostingService;
use App\Services\InvoiceService;
use App\Services\JournalService;
use App\Services\SalesOrderService;
use App\Services\StandardJournalTemplateService;
use App\Services\StockLedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent sample data seeder covering Phase 5 features P5A through P5J.
 *
 * Run standalone via:
 *   php artisan db:seed --class=Phase5SampleDataSeeder
 */
class Phase5SampleDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() && (string) env('P5_SAMPLE_FORCE', '0') !== '1') {
            $this->command?->warn('Refusing to run Phase5SampleDataSeeder in production. Set P5_SAMPLE_FORCE=1 to override.');

            return;
        }

        $today = now();
        $todayStr = $today->toDateString();

        $summary = [];

        DB::transaction(function () use ($today, $todayStr, &$summary) {
            config(['finance.auto_post' => true]);

            // -----------------------------------------------------------------
            // 0. Core prerequisites (company, admin, branch, warehouse, COA, periods)
            // -----------------------------------------------------------------
            $company = Company::first() ?? Company::create([
                'company_name' => 'Raysut Marketing & Supply Co. LLC (RMSC)',
                'trade_license_no' => 'CR-1098234',
                'base_currency_code' => 'OMR',
                'is_active' => true,
            ]);

            $admin = User::where('username', 'admin')->first()
                ?? User::where('email', 'admin@rmsc.om')->first()
                ?? User::first()
                ?? User::create([
                    'username' => 'admin',
                    'full_name' => 'System Administrator',
                    'email' => 'admin@rmsc.om',
                    'password_hash' => bcrypt('password'),
                    'is_active' => true,
                ]);

            $superRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
            if (! $admin->hasRole('Super Admin')) {
                $admin->roles()->attach($superRole->role_id);
            }
            $admin->load('roles.permissions');

            $branch = Branch::where('branch_code', 'BR-MCT')->first()
                ?? Branch::first()
                ?? Branch::create([
                    'company_id' => $company->company_id,
                    'branch_code' => 'BR-MCT',
                    'branch_name' => 'Muscat Headquarters & Distribution',
                    'branch_type' => 'MIXED',
                    'city' => 'Muscat',
                    'is_active' => true,
                ]);

            $warehouse = Warehouse::where('branch_id', $branch->branch_id)
                ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                ->where('is_active', true)
                ->orderBy('warehouse_id')
                ->first()
                ?? Warehouse::firstOrCreate(
                    ['warehouse_code' => 'WH-P5S-MAIN'],
                    [
                        'company_id' => $company->company_id,
                        'branch_id' => $branch->branch_id,
                        'warehouse_name' => 'Muscat Main Distribution Warehouse',
                        'warehouse_type' => 'MAIN',
                        'sales_channel' => 'WHOLESALE',
                        'is_active' => true,
                    ]
                );

            if (ChartOfAccount::count() === 0) {
                $this->call(ChartOfAccountsSeeder::class);
            }
            if (DB::table('account_mappings')->count() === 0) {
                $this->call(AccountMappingSeeder::class);
            }

            // Ensure core expense & bank GL accounts exist (and RETAIL / RECEIVABLE mapping from P5I)
            $expenseType = AccountType::where('type_code', 'EXPENSE')->firstOrFail();
            $cogsGroup = AccountGroup::where('account_type_id', $expenseType->account_type_id)
                ->where('group_name', 'Cost of Goods Sold')
                ->first();
            $opexGroup = AccountGroup::where('account_type_id', $expenseType->account_type_id)
                ->where('group_name', 'Operating Expenses')
                ->first();
            $opexHeader = ChartOfAccount::where('account_code', '5200')->first();

            ChartOfAccount::firstOrCreate(
                ['account_code' => '5220'],
                [
                    'account_name' => 'Utilities & Office Expenses',
                    'account_type_id' => $expenseType->account_type_id,
                    'account_group_id' => $opexGroup?->account_group_id,
                    'parent_account_id' => $opexHeader?->account_id,
                    'is_group' => false,
                    'cost_nature' => 'INDIRECT',
                    'is_active' => true,
                    'is_system' => false,
                ]
            );

            ChartOfAccount::firstOrCreate(
                ['account_code' => '5230'],
                [
                    'account_name' => 'Distribution & Cold Chain Costs',
                    'account_type_id' => $expenseType->account_type_id,
                    'account_group_id' => $opexGroup?->account_group_id,
                    'parent_account_id' => $opexHeader?->account_id,
                    'is_group' => false,
                    'cost_nature' => 'INDIRECT',
                    'is_active' => true,
                    'is_system' => false,
                ]
            );

            // P5E: explicit DIRECT vs INDIRECT classification on posting expense accounts
            $cogsAccount = ChartOfAccount::where('account_code', '5110')->first();
            if ($cogsAccount && $cogsAccount->cost_nature === null) {
                $cogsAccount->update([
                    'cost_nature' => 'DIRECT',
                    'account_group_id' => $cogsAccount->account_group_id ?? $cogsGroup?->account_group_id,
                ]);
            }
            ChartOfAccount::whereIn('account_code', ['5220', '5230'])
                ->whereNull('cost_nature')
                ->update(['cost_nature' => 'INDIRECT']);

            $accounts = ChartOfAccount::pluck('account_id', 'account_code');

            if (isset($accounts['1130'])) {
                AccountMapping::updateOrCreate(
                    ['module_code' => 'RETAIL', 'mapping_key' => 'RECEIVABLE'],
                    ['account_id' => $accounts['1130']]
                );
                app(AccountMappingService::class)->clearCache();
            }

            // Ensure OPEN fiscal period covering $today (and closed Nov/Oct sample period if missing)
            $yearStr = $today->format('Y');
            $fy = FiscalYear::firstOrCreate(
                ['year_name' => "FY {$yearStr}"],
                ['start_date' => "{$yearStr}-01-01", 'end_date' => "{$yearStr}-12-31", 'status' => 'OPEN']
            );

            $openPeriod = FiscalPeriod::whereDate('start_date', '<=', $todayStr)
                ->whereDate('end_date', '>=', $todayStr)
                ->first();
            if (! $openPeriod) {
                $openPeriod = FiscalPeriod::create([
                    'fiscal_year_id' => $fy->fiscal_year_id,
                    'period_name' => $today->format('F Y'),
                    'start_date' => $today->copy()->startOfMonth()->toDateString(),
                    'end_date' => $today->copy()->endOfMonth()->toDateString(),
                    'status' => 'OPEN',
                ]);
            } elseif (strtoupper((string) $openPeriod->status) !== 'OPEN') {
                $openPeriod->update(['status' => 'OPEN']);
            }

            // Base & USD Currency + Rate for today
            Currency::firstOrCreate(
                ['currency_code' => 'OMR'],
                ['currency_name' => 'Omani Rial', 'symbol' => 'OMR', 'decimal_places' => 3, 'is_base' => true, 'is_active' => true]
            );
            Currency::firstOrCreate(
                ['currency_code' => 'USD'],
                ['currency_name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 3, 'is_base' => false, 'is_active' => true]
            );
            ExchangeRate::firstOrCreate(
                ['currency_code' => 'USD', 'rate_date' => $todayStr],
                ['rate_to_base' => 0.385000, 'source' => 'CBO', 'is_active' => true]
            );

            // Stock & Tax Prerequisites
            $vat5 = TaxVatRate::where('rate_percent', 5.00)->first()
                ?? TaxVatRate::create([
                    'tax_name' => 'Standard VAT 5%',
                    'rate_percent' => 5.00,
                    'tax_type' => 'VAT',
                    'effective_from' => '2021-04-16',
                    'is_active' => true,
                ]);

            $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
            $category = ProductCategory::firstOrCreate(
                ['category_code' => 'CAT-P5S'],
                ['category_name' => 'Phase 5 Sample Spirits', 'is_active' => true]
            );
            $product = Product::firstOrCreate(
                ['sku_code' => 'SKU-P5S-001'],
                [
                    'product_name' => 'Glenfiddich Reserve 12YO 750ml',
                    'category_id' => $category->category_id,
                    'base_uom_id' => $uom->uom_id,
                    'tax_rate_id' => $vat5->tax_rate_id,
                    'is_stock_item' => true,
                    'is_active' => true,
                ]
            );
            ProductPricingTier::firstOrCreate(
                ['product_id' => $product->product_id, 'price_tier' => 'WHOLESALE', 'min_quantity' => 1],
                ['unit_price' => 20.000, 'effective_from' => '2026-01-01']
            );
            $sampleBatch = StockBatch::firstOrCreate(
                ['batch_number' => 'BATCH-P5S-OPEN-01'],
                ['product_id' => $product->product_id, 'duty_status' => 'DUTY_PAID', 'expiry_date' => '2029-12-31']
            );
            $stockOnHand = (float) DB::table('warehouse_stock')
                ->where('warehouse_id', $warehouse->warehouse_id)
                ->where('product_id', $product->product_id)
                ->value('quantity_on_hand');
            if ($stockOnHand < 100) {
                app(StockLedgerService::class)->recordIntake($warehouse->warehouse_id, $product->product_id, $sampleBatch->batch_id, 200);
            }

            /** @var JournalService $journalService */
            $journalService = app(JournalService::class);
            /** @var FinancePostingService $postingService */
            $postingService = app(FinancePostingService::class);
            /** @var StandardJournalTemplateService $sjvService */
            $sjvService = app(StandardJournalTemplateService::class);
            /** @var ChequePrintService $chequePrintService */
            $chequePrintService = app(ChequePrintService::class);

            // Seed opening capital if ledger is otherwise fresh so Balance Sheet is well-funded
            if (! JournalEntry::where('reference_no', 'P5S-CAP-01')->exists()) {
                $cap = $journalService->createDraft([
                    'journal_date' => $todayStr,
                    'branch_id' => $branch->branch_id,
                    'source_type' => 'OPENING_BALANCE',
                    'reference_no' => 'P5S-CAP-01',
                    'narration' => 'Sample Capital & Bank Float for Phase 5 Testing',
                ], [
                    ['account_id' => $accounts['1110'], 'debit' => 1000.000, 'credit' => 0.0, 'narration' => 'Cash float'],
                    ['account_id' => $accounts['1120'], 'debit' => 15000.000, 'credit' => 0.0, 'narration' => 'Bank Muscat opening float'],
                    ['account_id' => $accounts['3120'], 'debit' => 0.0, 'credit' => 16000.000, 'narration' => 'Share capital'],
                ], $admin->user_id);
                $journalService->post($cap, $admin->user_id);
            }

            // -----------------------------------------------------------------
            // P5A: Standard Journal Vouchers (Used + Unused + Inactive Templates & Posted SJV)
            // -----------------------------------------------------------------
            $rentTpl = StandardJournalTemplate::where('template_code', 'SJV-RENT')->first();
            if (! $rentTpl) {
                $rentTpl = $sjvService->saveTemplate(null, [
                    'template_code' => 'SJV-RENT',
                    'template_name' => 'Monthly Warehouse Rent Accrual',
                    'narration' => 'Monthly warehouse lease accrual',
                    'branch_id' => $branch->branch_id,
                    'is_active' => true,
                ], [
                    ['account_id' => $accounts['5220'], 'side' => 'DEBIT', 'currency_code' => 'OMR', 'default_amount' => 350.000, 'narration' => 'Warehouse rent expense'],
                    ['account_id' => $accounts['2110'], 'side' => 'CREDIT', 'currency_code' => 'OMR', 'default_amount' => 350.000, 'narration' => 'Rent payable'],
                ], $admin->user_id);
            }

            if (! JournalEntry::where('source_type', 'SJV')->where('source_id', $rentTpl->template_id)->exists()) {
                $sjvJournal = $sjvService->postFromTemplate($rentTpl, [
                    'journal_date' => $todayStr,
                    'branch_id' => $branch->branch_id,
                    'narration' => 'Monthly warehouse lease accrual — Sample Post',
                ], [
                    ['account_id' => $accounts['5220'], 'side' => 'DEBIT', 'currency_code' => 'OMR', 'amount' => 350.000],
                    ['account_id' => $accounts['2110'], 'side' => 'CREDIT', 'currency_code' => 'OMR', 'amount' => 350.000],
                ], $admin->user_id);
                $summary['P5A SJV posted'] = $sjvJournal->journal_number . ' (template SJV-RENT locked against delete)';
            }

            if (! StandardJournalTemplate::where('template_code', 'SJV-UTIL')->exists()) {
                $sjvService->saveTemplate(null, [
                    'template_code' => 'SJV-UTIL',
                    'template_name' => 'Utilities & Telecom Allocation',
                    'narration' => 'Enter monthly electricity, water & telecom amounts before posting',
                    'branch_id' => $branch->branch_id,
                    'is_active' => true,
                ], [
                    ['account_id' => $accounts['5220'], 'side' => 'DEBIT', 'currency_code' => 'OMR', 'narration' => 'Utilities expense'],
                    ['account_id' => $accounts['1120'], 'side' => 'CREDIT', 'currency_code' => 'OMR', 'narration' => 'Bank settlement'],
                ], $admin->user_id);
            }

            if (! StandardJournalTemplate::where('template_code', 'SJV-INACT')->exists()) {
                $sjvService->saveTemplate(null, [
                    'template_code' => 'SJV-INACT',
                    'template_name' => 'Year-End Audit Accrual (Inactive)',
                    'narration' => 'Archived sample template',
                    'branch_id' => $branch->branch_id,
                    'is_active' => false,
                ], [
                    ['account_id' => $accounts['5220'], 'side' => 'DEBIT', 'currency_code' => 'OMR', 'default_amount' => 500.000],
                    ['account_id' => $accounts['2110'], 'side' => 'CREDIT', 'currency_code' => 'OMR', 'default_amount' => 500.000],
                ], $admin->user_id);
            }

            // -----------------------------------------------------------------
            // P5B & P5C: Wholesale & Retail Invoices, Payment Receipt (RCT-), Credit Note (CN-), Ageing Split
            // -----------------------------------------------------------------
            $wsCustomer = Customer::firstOrCreate(
                ['customer_code' => 'CUST-P5S-WS'],
                [
                    'customer_name' => 'Oman Marine Logistics LLC',
                    'customer_segment' => 'WHOLESALE',
                    'customer_type' => 'WHOLESALE',
                    'credit_limit' => 25000.000,
                    'payment_terms_days' => 30,
                    'credit_status' => 'ACTIVE',
                    'is_active' => true,
                ]
            );

            $rtCustomer = Customer::firstOrCreate(
                ['customer_code' => 'CUST-P5S-RT'],
                [
                    'customer_name' => 'Muscat Duty-Paid Walk-in Account',
                    'customer_segment' => 'RETAIL',
                    'customer_type' => 'RETAIL',
                    'credit_limit' => 5000.000,
                    'payment_terms_days' => 15,
                    'credit_status' => 'ACTIVE',
                    'is_active' => true,
                ]
            );

            $createChannelInvoice = function (
                Customer $customer,
                int $qty,
                string $channel,
                string $dueDate
            ) use ($branch, $warehouse, $product, $admin, $todayStr): SalesInvoice {
                $so = app(SalesOrderService::class)->create([
                    'order_channel' => $channel,
                    'customer_id' => $customer->customer_id,
                    'branch_id' => $branch->branch_id,
                    'warehouse_id' => $warehouse->warehouse_id,
                ], [
                    ['product_id' => $product->product_id, 'quantity' => $qty, 'unit_price' => 20.000, 'vat_rate' => 5.00],
                ], $admin);

                app(SalesOrderService::class)->confirm($so, $admin);
                $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
                    ['order_item_id' => $so->items->first()->item_id, 'quantity' => $qty],
                ], ['vehicle_no' => 'OM-P5S-01', 'driver_name' => 'Tariq'], $admin);

                $inv = app(InvoiceService::class)->postFromDeliveryNote($dn, $admin, [
                    'invoice_date' => $todayStr,
                ]);
                $inv->due_date = $dueDate;
                $inv->save();

                return $inv->fresh();
            };

            if (! SalesInvoice::where('customer_id', $wsCustomer->customer_id)->exists()) {
                // Invoice 1 (Current): 10 pcs = 210.000 OMR; Receipt RCT- = 80.000; Credit Note CN- = 31.500; Open = 98.500
                $wsInv1 = $createChannelInvoice($wsCustomer, 10, 'WHOLESALE', $today->copy()->addDays(15)->toDateString());
                // Invoice 2 (1-30 overdue): 5 pcs = 105.000 OMR open
                $createChannelInvoice($wsCustomer, 5, 'WHOLESALE', $today->copy()->subDays(15)->toDateString());

                $receipt = app(InvoiceService::class)->recordPayment($wsInv1, [
                    'amount' => 80.000,
                    'method' => 'BANK_TRANSFER',
                    'reference' => 'P5S-TT-80',
                    'received_at' => $todayStr . ' 10:30:00',
                    'notes' => 'Sample P5B Payment Receipt',
                ], $admin);

                $creditNote = app(CreditDebitNoteService::class)->createCreditNote([
                    'customer_id' => $wsCustomer->customer_id,
                    'invoice_id' => $wsInv1->invoice_id,
                    'note_date' => $todayStr,
                    'taxable_amount' => 30.000,
                    'tax_rate_id' => $vat5->tax_rate_id,
                    'reason' => 'Sample P5B damaged carton adjustment',
                ], $admin);

                $summary['P5B Receipt'] = $receipt->displayReceiptNo() . ' (80.000 OMR)';
                $summary['P5B Credit Note'] = $creditNote->note_no . ' (31.500 OMR)';
            }

            if (! SalesInvoice::where('customer_id', $rtCustomer->customer_id)->exists()) {
                // Create both retail invoices before ageing due_date so SO credit check passes
                $rtInv1 = $createChannelInvoice($rtCustomer, 4, 'RETAIL', $todayStr);
                $rtInv2 = $createChannelInvoice($rtCustomer, 3, 'RETAIL', $todayStr);

                // Age due dates: 31-60 overdue (84.000 OMR) and 60+ overdue (63.000 OMR)
                $rtInv1->due_date = $today->copy()->subDays(45)->toDateString();
                $rtInv1->save();
                $rtInv2->due_date = $today->copy()->subDays(75)->toDateString();
                $rtInv2->save();

                $summary['P5C Retail Invoices'] = '84.000 OMR (31-60) + 63.000 OMR (60+)';
            }

            // -----------------------------------------------------------------
            // P5D: Auto-Created Supplier Bills via PO + GRN (OMR & USD)
            // -----------------------------------------------------------------
            $omrSupplier = Supplier::firstOrCreate(
                ['supplier_code' => 'SUP-P5S-OMR'],
                [
                    'supplier_name' => 'Al Maha Packaging Industries LLC',
                    'country' => 'Oman',
                    'currency_code' => 'OMR',
                    'payment_terms_days' => 30,
                    'is_active' => true,
                ]
            );
            $usdSupplier = Supplier::firstOrCreate(
                ['supplier_code' => 'SUP-P5S-USD'],
                [
                    'supplier_name' => 'Caledonia Craft Distillers UK',
                    'country' => 'United Kingdom',
                    'currency_code' => 'USD',
                    'payment_terms_days' => 45,
                    'is_active' => true,
                ]
            );

            $createGrnAndAutoBill = function (
                string $poNo,
                string $grnNo,
                Supplier $supplier,
                float $qty,
                float $unitCost
            ) use ($warehouse, $product, $uom, $admin, $todayStr, $postingService): ?SupplierBill {
                if (GoodsReceiptNote::where('grn_number', $grnNo)->exists()) {
                    return null;
                }

                $po = PurchaseOrder::create([
                    'po_number' => $poNo,
                    'supplier_id' => $supplier->supplier_id,
                    'warehouse_id' => $warehouse->warehouse_id,
                    'order_date' => $todayStr,
                    'currency_code' => $supplier->currency_code,
                    'status' => 'COMPLETED',
                    'created_by' => $admin->user_id,
                    'approved_by' => $admin->user_id,
                ]);

                $poItem = PurchaseOrderItem::create([
                    'po_id' => $po->po_id,
                    'product_id' => $product->product_id,
                    'warehouse_id' => $warehouse->warehouse_id,
                    'entered_uom_id' => $uom->uom_id,
                    'entered_quantity' => $qty,
                    'conversion_factor' => 1.0,
                    'quantity_ordered' => $qty,
                    'quantity_received' => $qty,
                    'unit_cost' => $unitCost,
                ]);

                $grn = GoodsReceiptNote::create([
                    'grn_number' => $grnNo,
                    'po_id' => $po->po_id,
                    'warehouse_id' => $warehouse->warehouse_id,
                    'received_date' => $todayStr,
                    'received_by' => $admin->user_id,
                    'has_discrepancy' => false,
                ]);

                $batch = StockBatch::create([
                    'batch_number' => 'BATCH-' . $grnNo,
                    'product_id' => $product->product_id,
                    'source_grn_id' => $grn->grn_id,
                    'duty_status' => 'DUTY_PAID',
                    'cost_per_unit' => $unitCost,
                    'expiry_date' => '2029-12-31',
                ]);

                GoodsReceiptItem::create([
                    'grn_id' => $grn->grn_id,
                    'po_item_id' => $poItem->po_item_id,
                    'product_id' => $product->product_id,
                    'batch_id' => $batch->batch_id,
                    'warehouse_id' => $warehouse->warehouse_id,
                    'entered_uom_id' => $uom->uom_id,
                    'entered_quantity' => $qty,
                    'conversion_factor' => 1.0,
                    'quantity_received' => $qty,
                    'quantity_ordered' => $qty,
                ]);

                app(StockLedgerService::class)->recordIntake($warehouse->warehouse_id, $product->product_id, $batch->batch_id, $qty);
                $postingService->postGoodsReceipt($grn);
                $syncResult = $postingService->syncAutoSupplierBillForGrn($grn, $admin->user_id);

                return $syncResult['bill'] ?? null;
            };

            $omrBill = $createGrnAndAutoBill('PO-P5S-001', 'GRN-P5S-001', $omrSupplier, 20, 8.000);
            $usdBill = $createGrnAndAutoBill('PO-P5S-002', 'GRN-P5S-002', $usdSupplier, 40, 15.000);
            if ($omrBill || $usdBill) {
                $summary['P5D Auto Supplier Bills'] = trim(($omrBill?->bill_no ?? '') . ' & ' . ($usdBill?->bill_no ?? ''), ' &');
            }

            // -----------------------------------------------------------------
            // P5E & P5F: Direct vs Indirect Cost Journal for T-Format P&L + Balanced Balance Sheet
            // -----------------------------------------------------------------
            if (! JournalEntry::where('reference_no', 'P5S-PNL-COSTS-01')->exists() && isset($accounts['5110'], $accounts['5230'])) {
                $costJv = $journalService->createDraft([
                    'journal_date' => $todayStr,
                    'branch_id' => $branch->branch_id,
                    'source_type' => 'MANUAL',
                    'reference_no' => 'P5S-PNL-COSTS-01',
                    'narration' => 'Sample Direct Cost (5110) & Indirect Overhead (5230) for P&L T-Format',
                ], [
                    ['account_id' => $accounts['5110'], 'debit' => 120.000, 'credit' => 0.0, 'narration' => 'Direct product cost (5110)'],
                    ['account_id' => $accounts['5230'], 'debit' => 45.000, 'credit' => 0.0, 'narration' => 'Indirect cold-chain overhead (5230)'],
                    ['account_id' => $accounts['1120'], 'debit' => 0.0, 'credit' => 165.000, 'narration' => 'Settled via Bank'],
                ], $admin->user_id);
                $journalService->post($costJv, $admin->user_id);
                $summary['P5E Direct/Indirect Costs'] = '120.000 (5110) + 45.000 (5230)';
            }

            // -----------------------------------------------------------------
            // P5H: Bank Account Cheque Print Layouts + Issued / Reprint / Cancelled Cheques
            // -----------------------------------------------------------------
            $bmPreset = $chequePrintService->getPreset('bank_muscat');
            $bdPreset = $chequePrintService->getPreset('bank_dhofar');

            $bankMuscat = BankAccount::firstOrCreate(
                ['account_no' => '0301-01984210-001'],
                [
                    'bank_name' => 'Bank Muscat',
                    'branch_name' => 'Ruwi Main Branch',
                    'iban' => 'OM23027030101984210001',
                    'currency_code' => 'OMR',
                    'gl_account_id' => $accounts['1120'],
                    'is_active' => true,
                ]
            );
            if (! is_array($bankMuscat->cheque_layout)) {
                $bankMuscat->update([
                    'cheque_width_mm' => $bmPreset['width_mm'],
                    'cheque_height_mm' => $bmPreset['height_mm'],
                    'cheque_layout' => $bmPreset['layout'],
                ]);
            }

            $glDhofar = $accounts['1122'] ?? $accounts['1170'] ?? $accounts['1120'];
            $bankDhofar = BankAccount::firstOrCreate(
                ['account_no' => '0205-88341200-001'],
                [
                    'bank_name' => 'Bank Dhofar',
                    'branch_name' => 'Salalah Commercial Branch',
                    'iban' => 'OM61015020588341200001',
                    'currency_code' => 'OMR',
                    'gl_account_id' => $glDhofar,
                    'is_active' => true,
                ]
            );
            if (! is_array($bankDhofar->cheque_layout)) {
                $bankDhofar->update([
                    'cheque_width_mm' => $bdPreset['width_mm'],
                    'cheque_height_mm' => $bdPreset['height_mm'],
                    'cheque_layout' => $bdPreset['layout'],
                ]);
            }

            $createSampleCheque = function (
                string $chequeNo,
                BankAccount $bankAcc,
                string $payeeName,
                float $amount,
                string $narration,
                int $printCount = 0,
                bool $cancelled = false
            ) use ($branch, $accounts, $admin, $todayStr, $journalService): void {
                if (Cheque::where('direction', 'ISSUED')->where('cheque_no', $chequeNo)->exists()) {
                    return;
                }

                $draft = $journalService->createDraft([
                    'journal_date' => $todayStr,
                    'branch_id' => $branch->branch_id,
                    'source_type' => 'BANK_PAYMENT',
                    'payee_name' => $payeeName,
                    'cheque_no' => $chequeNo,
                    'cheque_date' => $todayStr,
                    'narration' => $narration,
                ], [
                    ['account_id' => $accounts['5220'], 'debit' => $amount, 'credit' => 0.0, 'narration' => $narration],
                    ['account_id' => $bankAcc->gl_account_id, 'debit' => 0.0, 'credit' => $amount, 'narration' => "Cheque {$chequeNo}"],
                ], $admin->user_id);
                $posted = $journalService->post($draft, $admin->user_id);

                $cheque = Cheque::create([
                    'direction' => 'ISSUED',
                    'cheque_no' => $chequeNo,
                    'cheque_date' => $todayStr,
                    'bank_account_id' => $bankAcc->bank_account_id,
                    'bank_name' => $bankAcc->bank_name,
                    'party_name' => $payeeName,
                    'amount' => $amount,
                    'status' => 'PENDING',
                    'voucher_id' => $posted->journal_id,
                    'created_by' => $admin->user_id,
                    'printed_at' => $printCount > 0 ? now() : null,
                    'printed_by' => $printCount > 0 ? $admin->user_id : null,
                    'print_count' => $printCount,
                ]);

                if ($cancelled) {
                    $journalService->reverse($posted, $admin->user_id, $todayStr, "Spoiled cheque sheet {$chequeNo}");
                    $cheque->update([
                        'status' => 'CANCELLED',
                        'reason' => 'Spoiled cheque leaf sample',
                    ]);
                }
            };

            // 1. Fresh ISSUED cheque (Bank Muscat split Rials/Baisa, print_count=0)
            $createSampleCheque(
                'CHQ-BM-9001',
                $bankMuscat,
                'AL BATINAH LOGISTICS & TRANSPORT CO LLC',
                250.500,
                'Sample unprinted Bank Muscat cheque (split Rials/Baisa)',
                0,
                false
            );

            // 2. Printed-once ISSUED cheque (Bank Dhofar single box + crossing, print_count=1 => tests Reprint & Spoiled Sheet)
            $createSampleCheque(
                'CHQ-BD-9002',
                $bankDhofar,
                'DHOFAR PORT SERVICES & CUSTOMS CLEARANCE',
                1234.567,
                'Sample already-printed Bank Dhofar cheque (tests Reprint #2 / Spoiled sheet)',
                1,
                false
            );

            // 3. CANCELLED cheque (blocked from printing)
            $createSampleCheque(
                'CHQ-BM-9003',
                $bankMuscat,
                'MUSCAT OFFICE SUPPLIES LLC',
                100.000,
                'Sample spoiled/cancelled Bank Muscat cheque (print blocked)',
                0,
                true
            );

            $summary['P5H Cheques'] = 'CHQ-BM-9001 (unprinted), CHQ-BD-9002 (Reprint #1), CHQ-BM-9003 (CANCELLED)';
        });

        $this->command?->info('Phase5SampleDataSeeder completed successfully.');
        foreach ($summary as $k => $v) {
            $this->command?->line(" - {$k}: {$v}");
        }
        $this->command?->line(sprintf(
            ' - DB Totals: SJV Templates=%d, CustomerPayments=%d, CreditNotes=%d, GRNs=%d, SupplierBills=%d, IssuedCheques=%d',
            StandardJournalTemplate::count(),
            CustomerPayment::count(),
            CustomerCreditNote::count(),
            GoodsReceiptNote::count(),
            SupplierBill::count(),
            Cheque::where('direction', 'ISSUED')->count()
        ));
    }
}
