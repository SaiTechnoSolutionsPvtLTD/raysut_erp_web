<?php

namespace Database\Seeders;

use App\Models\AccountGroup;
use App\Models\AccountType;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DeliveryNoteService;
use App\Services\DocumentSequenceService;
use App\Services\FinancePostingService;
use App\Services\InvoiceService;
use App\Services\JournalService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Phase5DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Refusing to run Phase5DemoSeeder in production.');

            return;
        }

        if (Product::count() > 300 && (string) env('DEMO_SEED_FORCE', '0') !== '1') {
            $this->command?->warn('Refusing to run Phase5DemoSeeder: products table has ' . Product::count() . ' rows. Set DEMO_SEED_FORCE=1 to override.');

            return;
        }

        $stats = [
            'journals_created' => 0,
            'invoices_created' => 0,
            'bills_created' => 0,
            'payments_created' => 0,
            'vouchers_created' => 0,
        ];

        DB::transaction(function () use (&$stats) {
            config(['finance.auto_post' => true]);

            $company = Company::first() ?? Company::create([
                'company_name' => 'Raysut Marketing & Supply Co. LLC (RMSC)',
                'trade_license_no' => 'CR-1098234',
                'base_currency_code' => 'OMR',
                'is_active' => true,
            ]);

            $admin = User::where('username', 'admin')->first()
                ?? User::where('email', 'admin@rmsc.om')->first()
                ?? User::first();

            if (! $admin) {
                $admin = User::create([
                    'username' => 'admin',
                    'full_name' => 'System Administrator',
                    'email' => 'admin@rmsc.om',
                    'password_hash' => bcrypt('password'),
                    'is_active' => true,
                ]);
            }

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
                    ['warehouse_code' => 'WH-P5-DEMO'],
                    [
                        'company_id' => $company->company_id,
                        'branch_id' => $branch->branch_id,
                        'warehouse_name' => 'Muscat Demo Warehouse',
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

            $expenseType = AccountType::where('type_code', 'EXPENSE')->firstOrFail();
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
                    'is_active' => true,
                    'is_system' => false,
                ]
            );

            $accounts = ChartOfAccount::pluck('account_id', 'account_code');

            // Ensure FY 2026 periods (Oct CLOSED, Nov OPEN, Dec OPEN) exist without altering existing rows
            $fy = FiscalYear::firstOrCreate(
                ['year_name' => 'FY 2026'],
                ['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'OPEN']
            );
            foreach ([
                10 => ['October 2026', '2026-10-01', '2026-10-31', 'CLOSED'],
                11 => ['November 2026', '2026-11-01', '2026-11-30', 'OPEN'],
                12 => ['December 2026', '2026-12-01', '2026-12-31', 'OPEN'],
            ] as $pNum => [$pName, $pStart, $pEnd, $pStatus]) {
                FiscalPeriod::firstOrCreate(
                    ['fiscal_year_id' => $fy->fiscal_year_id, 'period_number' => $pNum],
                    ['period_name' => $pName, 'start_date' => $pStart, 'end_date' => $pEnd, 'status' => $pStatus]
                );
            }

            // Ensure Bank Account on 1120 & USD Rate
            BankAccount::firstOrCreate(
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

            Currency::firstOrCreate(
                ['currency_code' => 'USD'],
                ['currency_name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 3, 'is_base' => false, 'is_active' => true]
            );
            ExchangeRate::firstOrCreate(
                ['currency_code' => 'USD', 'rate_date' => '2026-12-01'],
                ['rate_to_base' => 0.385000, 'source' => 'CBO', 'is_active' => true]
            );

            $vatStandard = TaxVatRate::firstOrCreate(
                ['rate_percent' => 5.00],
                ['tax_name' => 'Standard VAT 5%', 'tax_type' => 'VAT', 'effective_from' => '2021-04-16', 'is_active' => true]
            );
            $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
            $category = ProductCategory::firstOrCreate(
                ['category_code' => 'CAT-P5-DEMO'],
                ['category_name' => 'Phase 5 Demo Spirits', 'is_active' => true]
            );

            $product = Product::firstOrCreate(
                ['sku_code' => 'SKU-P5-DEMO-01'],
                [
                    'product_name' => 'Highland Single Malt 750ml',
                    'category_id' => $category->category_id,
                    'base_uom_id' => $uom->uom_id,
                    'tax_rate_id' => $vatStandard->tax_rate_id,
                    'cost_price' => 7.500,
                    'selling_price' => 15.000,
                    'is_stock_item' => true,
                    'is_active' => true,
                ]
            );
            ProductPricingTier::firstOrCreate(
                ['product_id' => $product->product_id, 'price_tier' => 'WHOLESALE', 'min_quantity' => 1],
                ['unit_price' => 15.000, 'effective_from' => '2026-01-01']
            );
            $batch = StockBatch::firstOrCreate(
                ['batch_number' => 'BATCH-P5-DEMO-01'],
                ['product_id' => $product->product_id, 'duty_status' => 'DUTY_PAID', 'expiry_date' => '2028-12-31']
            );
            $currentStock = (float) DB::table('warehouse_stock')
                ->where('warehouse_id', $warehouse->warehouse_id)
                ->where('product_id', $product->product_id)
                ->value('quantity_on_hand');
            if ($currentStock < 50) {
                app(StockLedgerService::class)->recordIntake($warehouse->warehouse_id, $product->product_id, $batch->batch_id, 100);
            }

            $customer = Customer::firstOrCreate(
                ['customer_code' => 'CUST-P5-DEMO-01'],
                [
                    'customer_name' => 'Muscat Plaza Hospitality LLC',
                    'customer_segment' => 'WHOLESALE',
                    'customer_type' => 'WHOLESALE',
                    'credit_limit' => 15000.000,
                    'payment_terms_days' => 30,
                    'credit_status' => 'ACTIVE',
                    'is_active' => true,
                ]
            );

            $localSupplier = Supplier::firstOrCreate(
                ['supplier_code' => 'SUP-P5-DEMO-OMR'],
                [
                    'supplier_name' => 'Al Batinah Trading LLC',
                    'country' => 'Oman',
                    'currency_code' => 'OMR',
                    'payment_terms_days' => 30,
                    'is_active' => true,
                ]
            );
            $usdSupplier = Supplier::firstOrCreate(
                ['supplier_code' => 'SUP-P5-DEMO-USD'],
                [
                    'supplier_name' => 'Highland Malt Exports UK',
                    'country' => 'United Kingdom',
                    'currency_code' => 'USD',
                    'payment_terms_days' => 45,
                    'is_active' => true,
                ]
            );

            /** @var JournalService $journalService */
            $journalService = app(JournalService::class);
            /** @var FinancePostingService $postingService */
            $postingService = app(FinancePostingService::class);
            /** @var DocumentSequenceService $seqService */
            $seqService = app(DocumentSequenceService::class);

            // 1. Opening Balance Voucher (OPB) on 2026-12-01 (only if none posted on 2026-12-01)
            $hasOb = JournalEntry::where('source_type', 'OPENING_BALANCE')
                ->whereDate('journal_date', '2026-12-01')
                ->where('status', 'POSTED')
                ->exists();
            if (! $hasOb) {
                $obDraft = $journalService->createDraft([
                    'journal_date' => '2026-12-01',
                    'branch_id' => $branch->branch_id,
                    'source_type' => 'OPENING_BALANCE',
                    'reference_no' => 'P5DEMO-OPB-01',
                    'narration' => 'Phase 5 Demo Opening Balances (Cash, Bank, Inventory vs Retained Earnings)',
                ], [
                    ['account_id' => $accounts['1110'], 'debit' => 1500.000, 'credit' => 0.0, 'narration' => 'Opening Cash float'],
                    ['account_id' => $accounts['1120'], 'debit' => 12000.000, 'credit' => 0.0, 'narration' => 'Opening Bank balance'],
                    ['account_id' => $accounts['1140'], 'debit' => 4500.000, 'credit' => 0.0, 'narration' => 'Opening Stock valuation'],
                    ['account_id' => $accounts['3110'], 'debit' => 0.0, 'credit' => 18000.000, 'narration' => 'Opening Retained Earnings'],
                ], $admin->user_id);
                $journalService->post($obDraft, $admin->user_id);
                $stats['journals_created']++;
            }

            // 2. Wholesale Sales Invoice (10 x 15.000 + 7.500 5% VAT = 157.500 OMR) + Partial Cash Receipt (57.500 OMR => 100.000 AR open)
            $existingDemoSo = SalesOrder::where('customer_id', $customer->customer_id)->exists();
            if (! $existingDemoSo) {
                $so = app(SalesOrderService::class)->create([
                    'order_channel' => 'WHOLESALE',
                    'customer_id' => $customer->customer_id,
                    'branch_id' => $branch->branch_id,
                    'warehouse_id' => $warehouse->warehouse_id,
                ], [
                    ['product_id' => $product->product_id, 'quantity' => 10, 'unit_price' => 15.000, 'vat_rate' => 5.00],
                ], $admin);
                app(SalesOrderService::class)->confirm($so, $admin);
                $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
                    ['order_item_id' => $so->items->first()->item_id, 'quantity' => 10],
                ], ['vehicle_no' => 'OM-P5-101', 'driver_name' => 'Salim'], $admin);
                $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $admin);
                app(InvoiceService::class)->recordPayment($invoice->fresh(), [
                    'amount' => 57.500,
                    'method' => 'CASH',
                    'reference' => 'P5DEMO-RCPT-01',
                ], $admin);
                $stats['invoices_created']++;
            }

            // 3. Supplier Bills: Local OMR Bill (250.000 OMR OPEN) & USD Import Bill ($1,000 @ 0.385 = 385.000 OMR)
            if (! SupplierBill::where('supplier_bill_ref', 'P5DEMO-LOC-101')->exists()) {
                $localBill = SupplierBill::create([
                    'bill_no' => $seqService->generateNumber($branch->branch_id, 'SB'),
                    'supplier_bill_ref' => 'P5DEMO-LOC-101',
                    'supplier_id' => $localSupplier->supplier_id,
                    'branch_id' => $branch->branch_id,
                    'bill_date' => '2026-12-02',
                    'due_date' => '2027-01-01',
                    'currency_code' => 'OMR',
                    'exchange_rate' => 1.0,
                    'foreign_amount' => 250.000,
                    'base_amount' => 250.000,
                    'paid_amount' => 0.0,
                    'paid_foreign_amount' => 0.0,
                    'status' => 'OPEN',
                    'notes' => 'Phase 5 Demo local supplier bill',
                    'created_by' => $admin->user_id,
                ]);
                $postingService->postSupplierBill($localBill);
                $stats['bills_created']++;
            }

            $usdBill = SupplierBill::where('supplier_bill_ref', 'P5DEMO-UK-884')->first();
            if (! $usdBill) {
                $usdBill = SupplierBill::create([
                    'bill_no' => $seqService->generateNumber($branch->branch_id, 'SB'),
                    'supplier_bill_ref' => 'P5DEMO-UK-884',
                    'supplier_id' => $usdSupplier->supplier_id,
                    'branch_id' => $branch->branch_id,
                    'bill_date' => '2026-12-02',
                    'due_date' => '2027-01-16',
                    'currency_code' => 'USD',
                    'exchange_rate' => 0.385000,
                    'foreign_amount' => 1000.000,
                    'base_amount' => 385.000,
                    'paid_amount' => 0.0,
                    'paid_foreign_amount' => 0.0,
                    'status' => 'OPEN',
                    'notes' => 'Phase 5 Demo USD import supplier bill',
                    'created_by' => $admin->user_id,
                ]);
                $postingService->postSupplierBill($usdBill);
                $stats['bills_created']++;
            }

            // Partial USD Payment: $400 @ 0.380000 = 152.000 paid vs 154.000 settled (+2.000 FX gain), leaving $600 (231.000 OMR) open
            if (! SupplierPayment::where('reference', 'P5DEMO-SWIFT-400')->exists()) {
                $payment = SupplierPayment::create([
                    'payment_no' => $seqService->generateNumber($branch->branch_id, 'SP'),
                    'bill_id' => $usdBill->bill_id,
                    'supplier_id' => $usdSupplier->supplier_id,
                    'branch_id' => $branch->branch_id,
                    'payment_date' => '2026-12-03',
                    'method' => 'BANK_TRANSFER',
                    'currency_code' => 'USD',
                    'foreign_amount' => 400.000,
                    'exchange_rate' => 0.380000,
                    'base_amount' => 152.000,
                    'settled_base_amount' => 154.000,
                    'fx_gain_loss' => 2.000,
                    'reference' => 'P5DEMO-SWIFT-400',
                    'notes' => 'Partial USD remittance with realized FX gain',
                    'status' => 'POSTED',
                    'paid_by' => $admin->user_id,
                ]);
                $usdBill->update([
                    'paid_foreign_amount' => 400.000,
                    'paid_amount' => 154.000,
                    'status' => 'PARTIALLY_PAID',
                ]);
                $postingService->postSupplierPayment($payment);
                $stats['payments_created']++;
            }

            // 4. Taxable Expense with 5% Input VAT (200.000 net + 10.000 Input VAT = 210.000 Bank)
            if (! JournalEntry::where('reference_no', 'P5DEMO-INVAT-01')->exists()) {
                $vatDraft = $journalService->createDraft([
                    'journal_date' => '2026-12-02',
                    'branch_id' => $branch->branch_id,
                    'source_type' => 'MANUAL',
                    'reference_no' => 'P5DEMO-INVAT-01',
                    'narration' => 'Taxable office services with 5% Input VAT',
                ], [
                    ['account_id' => $accounts['5220'], 'debit' => 200.000, 'credit' => 0.0, 'narration' => 'Facility maintenance expense'],
                    [
                        'account_id' => $accounts['1150'],
                        'debit' => 10.000,
                        'credit' => 0.0,
                        'narration' => 'Input VAT 5%',
                        'tax_rate_id' => $vatStandard->tax_rate_id,
                        'tax_base' => 200.000,
                        'tax_amount' => 10.000,
                        'vat_type' => 'INPUT',
                    ],
                    ['account_id' => $accounts['1120'], 'debit' => 0.0, 'credit' => 210.000, 'narration' => 'Bank transfer'],
                ], $admin->user_id);
                $journalService->post($vatDraft, $admin->user_id);
                $stats['journals_created']++;
            }

            // 5. Payment & Contra Vouchers (Cash Payment, Bank Payment with Cheque, Contra, Cancelled Voucher)
            if (! JournalEntry::where('reference_no', 'P5DEMO-CP-01')->exists()) {
                $cp = $journalService->createDraft([
                    'journal_date' => '2026-12-03',
                    'branch_id' => $branch->branch_id,
                    'source_type' => 'CASH_PAYMENT',
                    'reference_no' => 'P5DEMO-CP-01',
                    'payee_name' => 'Muscat Express Courier',
                    'narration' => 'Local courier & dispatch charges',
                ], [
                    ['account_id' => $accounts['5220'], 'debit' => 25.000, 'credit' => 0.0, 'narration' => 'Courier fees'],
                    ['account_id' => $accounts['1110'], 'debit' => 0.0, 'credit' => 25.000, 'narration' => 'Paid from Cash on Hand'],
                ], $admin->user_id);
                $journalService->post($cp, $admin->user_id);
                $stats['vouchers_created']++;
            }

            if (! JournalEntry::where('reference_no', 'P5DEMO-BP-01')->exists()) {
                $bp = $journalService->createDraft([
                    'journal_date' => '2026-12-03',
                    'branch_id' => $branch->branch_id,
                    'source_type' => 'BANK_PAYMENT',
                    'reference_no' => 'P5DEMO-BP-01',
                    'payee_name' => 'Oman Electricity & Water Co.',
                    'cheque_no' => 'CHQ-7701',
                    'cheque_date' => '2026-12-03',
                    'narration' => 'Monthly utilities settlement',
                ], [
                    ['account_id' => $accounts['5220'], 'debit' => 75.000, 'credit' => 0.0, 'narration' => 'Electricity & water'],
                    ['account_id' => $accounts['1120'], 'debit' => 0.0, 'credit' => 75.000, 'narration' => 'Cheque CHQ-7701'],
                ], $admin->user_id);
                $journalService->post($bp, $admin->user_id);
                $stats['vouchers_created']++;
            }

            if (! JournalEntry::where('reference_no', 'P5DEMO-CTR-01')->exists()) {
                $ctr = $journalService->createDraft([
                    'journal_date' => '2026-12-03',
                    'branch_id' => $branch->branch_id,
                    'source_type' => 'CONTRA',
                    'reference_no' => 'P5DEMO-CTR-01',
                    'narration' => 'Cash deposit from Muscat counter to Bank Muscat',
                ], [
                    ['account_id' => $accounts['1120'], 'debit' => 300.000, 'credit' => 0.0, 'narration' => 'Deposit to Bank Muscat'],
                    ['account_id' => $accounts['1110'], 'debit' => 0.0, 'credit' => 300.000, 'narration' => 'Cash deposited'],
                ], $admin->user_id);
                $journalService->post($ctr, $admin->user_id);
                $stats['vouchers_created']++;
            }

            if (! JournalEntry::where('reference_no', 'P5DEMO-REV-01')->exists()) {
                $revTarget = $journalService->createDraft([
                    'journal_date' => '2026-12-03',
                    'branch_id' => $branch->branch_id,
                    'source_type' => 'CASH_PAYMENT',
                    'reference_no' => 'P5DEMO-REV-01',
                    'payee_name' => 'Cancelled Demo Payee',
                    'narration' => 'Erroneous petty expense entry',
                ], [
                    ['account_id' => $accounts['5220'], 'debit' => 40.000, 'credit' => 0.0, 'narration' => 'Cancelled expense'],
                    ['account_id' => $accounts['1110'], 'debit' => 0.0, 'credit' => 40.000, 'narration' => 'Cash'],
                ], $admin->user_id);
                $postedRevTarget = $journalService->post($revTarget, $admin->user_id);
                $journalService->reverse($postedRevTarget, $admin->user_id, '2026-12-03', 'Demo cancelled payment voucher');
                $stats['vouchers_created']++;
            }
        });

        $this->command?->info('Phase5DemoSeeder complete:');
        $this->command?->info(' - Journals created: ' . $stats['journals_created']);
        $this->command?->info(' - Invoices created: ' . $stats['invoices_created'] . ' (157.500 OMR gross / 57.500 paid / 100.000 open AR)');
        $this->command?->info(' - Supplier Bills created: ' . $stats['bills_created'] . ' (250.000 OMR + $1,000 USD @ 0.385 = 385.000 OMR)');
        $this->command?->info(' - Supplier Payments created: ' . $stats['payments_created'] . ' ($400 USD @ 0.380 => 152.000 paid, 2.000 FX Gain, 231.000 open USD AP)');
        $this->command?->info(' - Payment/Contra Vouchers created: ' . $stats['vouchers_created'] . ' (Cash 25.000, Bank CHQ-7701 75.000, Contra 300.000, Cancelled 40.000)');
        $this->command?->info(' - Totals: Journals=' . JournalEntry::count() . ', SupplierBills=' . SupplierBill::count() . ', SalesInvoices=' . SalesInvoice::count());
    }
}
