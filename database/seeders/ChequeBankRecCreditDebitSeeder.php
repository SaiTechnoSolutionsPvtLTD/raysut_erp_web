<?php

namespace Database\Seeders;

use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationItem;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\CustomerCreditNote;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPricingTier;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierDebitNote;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BankReconciliationService;
use App\Services\CreditDebitNoteService;
use App\Services\CurrencyService;
use App\Services\DeliveryNoteService;
use App\Services\DocumentSequenceService;
use App\Services\FinancePostingService;
use App\Services\InvoiceService;
use App\Services\JournalService;
use App\Services\SalesOrderService;
use App\Services\StockLedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ChequeBankRecCreditDebitSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Refusing to run ChequeBankRecCreditDebitSeeder in production.');

            return;
        }

        if (ChartOfAccount::count() === 0) {
            $this->call(ChartOfAccountsSeeder::class);
        }
        if (DB::table('account_mappings')->count() === 0) {
            $this->call(AccountMappingSeeder::class);
        }
        if (BankAccount::count() === 0) {
            $this->call(BankAccountSeeder::class);
        }

        DB::transaction(function () {
            config(['finance.auto_post' => true]);

            $admin = User::where('username', 'admin')->first()
                ?? User::where('email', 'admin@rmsc.om')->first()
                ?? User::first();
            if (! $admin) {
                return;
            }

            $superRole = Role::firstOrCreate(['role_name' => 'Super Admin']);
            if (! $admin->hasRole('Super Admin')) {
                $admin->roles()->attach($superRole->role_id);
            }
            $admin->load('roles.permissions');

            $branch = Branch::where('branch_code', 'BR-MCT')->first() ?? Branch::first();
            if (! $branch) {
                return;
            }

            // Ensure at least one OPEN period covering today or Dec 2026
            $today = now()->toDateString();
            $openPeriod = FiscalPeriod::query()
                ->where('status', 'OPEN')
                ->whereDate('start_date', '<=', $today)
                ->whereDate('end_date', '>=', $today)
                ->first()
                ?? FiscalPeriod::query()->where('status', 'OPEN')->orderByDesc('start_date')->first();

            if (! $openPeriod) {
                $fy = FiscalYear::firstOrCreate(
                    ['year_name' => 'FY ' . now()->format('Y')],
                    [
                        'start_date' => now()->startOfYear()->toDateString(),
                        'end_date' => now()->endOfYear()->toDateString(),
                        'status' => 'OPEN',
                    ]
                );
                $openPeriod = FiscalPeriod::firstOrCreate(
                    ['fiscal_year_id' => $fy->fiscal_year_id, 'period_number' => (int) now()->format('n')],
                    [
                        'period_name' => now()->format('F Y'),
                        'start_date' => now()->startOfMonth()->toDateString(),
                        'end_date' => now()->endOfMonth()->toDateString(),
                        'status' => 'OPEN',
                    ]
                );
            }

            $txDate = now()->between($openPeriod->start_date, $openPeriod->end_date)
                ? $today
                : $openPeriod->end_date->toDateString();

            $accounts = ChartOfAccount::pluck('account_id', 'account_code');
            $baseCode = app(CurrencyService::class)->getBaseCurrencyCode();
            $bankAccount = BankAccount::active()->orderBy('bank_account_id')->first();
            $bankByGl = BankAccount::all()->keyBy('gl_account_id');

            /** @var JournalService $journalService */
            $journalService = app(JournalService::class);

            // -----------------------------------------------------------------
            // 1. Cheques: backfill ISSUED cheques from BANK_PAYMENT vouchers + seed RECEIVED register
            // -----------------------------------------------------------------
            $bankPayments = JournalEntry::with('lines')
                ->where('source_type', 'BANK_PAYMENT')
                ->where('status', 'POSTED')
                ->whereNotNull('cheque_no')
                ->where('cheque_no', '!=', '')
                ->get();

            foreach ($bankPayments as $bp) {
                $creditLine = $bp->lines->first(fn ($l) => (float) $l->credit > 0 && $bankByGl->has($l->account_id));
                $linkedBank = $creditLine ? $bankByGl->get($creditLine->account_id) : $bankAccount;
                if (! $linkedBank) {
                    continue;
                }

                $exists = Cheque::where('direction', 'ISSUED')
                    ->where('bank_account_id', $linkedBank->bank_account_id)
                    ->where('cheque_no', $bp->cheque_no)
                    ->exists();

                if (! $exists) {
                    Cheque::create([
                        'direction' => 'ISSUED',
                        'cheque_no' => $bp->cheque_no,
                        'cheque_date' => $bp->cheque_date?->toDateString() ?? $bp->journal_date->toDateString(),
                        'bank_account_id' => $linkedBank->bank_account_id,
                        'bank_name' => $linkedBank->bank_name,
                        'party_name' => $bp->payee_name ?: 'Vendor Payee',
                        'amount' => round((float) $bp->total_debit, 3),
                        'status' => 'PENDING',
                        'voucher_id' => $bp->journal_id,
                        'created_by' => $admin->user_id,
                    ]);
                }
            }

            // Ensure at least two ISSUED cheques + a contra deposit exist for reconciliation
            if ($bankAccount && Cheque::where('direction', 'ISSUED')->count() < 2) {
                $expenseId = $accounts['5210'] ?? $accounts['5220'] ?? ChartOfAccount::where('is_group', false)->value('account_id');
                if ($expenseId && ! JournalEntry::where('reference_no', 'SEED-CHQ-BPV-1')->exists()) {
                    $bpDraft = $journalService->createDraft([
                        'journal_date' => $txDate,
                        'branch_id' => $branch->branch_id,
                        'source_type' => 'BANK_PAYMENT',
                        'reference_no' => 'SEED-CHQ-BPV-1',
                        'payee_name' => 'Muscat Freight Forwarders LLC',
                        'cheque_no' => 'CHQ-910001',
                        'cheque_date' => $txDate,
                        'narration' => 'Seed: Issued cheque for freight settlement',
                    ], [
                        ['account_id' => $expenseId, 'currency_code' => $baseCode, 'debit' => 245.000, 'credit' => 0.0, 'narration' => 'Port clearing charges'],
                        ['account_id' => $bankAccount->gl_account_id, 'currency_code' => $baseCode, 'debit' => 0.0, 'credit' => 245.000, 'narration' => 'Cheque CHQ-910001'],
                    ], $admin->user_id);
                    $postedBp = $journalService->post($bpDraft, $admin->user_id);

                    Cheque::firstOrCreate(
                        [
                            'direction' => 'ISSUED',
                            'bank_account_id' => $bankAccount->bank_account_id,
                            'cheque_no' => 'CHQ-910001',
                        ],
                        [
                            'cheque_date' => $txDate,
                            'bank_name' => $bankAccount->bank_name,
                            'party_name' => 'Muscat Freight Forwarders LLC',
                            'amount' => 245.000,
                            'status' => 'PENDING',
                            'voucher_id' => $postedBp->journal_id,
                            'created_by' => $admin->user_id,
                        ]
                    );
                }
            }

            $receivedSamples = [
                [
                    'cheque_no' => 'CHQ-RCV-101',
                    'cheque_date' => $txDate,
                    'bank_account_id' => null,
                    'bank_name' => 'National Bank of Oman',
                    'party_name' => 'Al Bustan Palace Hotel',
                    'amount' => 450.000,
                    'status' => 'PENDING',
                    'notes' => 'Post-dated customer settlement cheque held in safe',
                ],
                [
                    'cheque_no' => 'CHQ-RCV-102',
                    'cheque_date' => $txDate,
                    'bank_account_id' => $bankAccount?->bank_account_id,
                    'bank_name' => $bankAccount?->bank_name ?? 'Bank Muscat',
                    'party_name' => 'Shangri-La Barr Al Jissah',
                    'amount' => 820.500,
                    'status' => 'DEPOSITED',
                    'deposited_on' => $txDate,
                    'notes' => 'Deposited awaiting bank clearing',
                ],
                [
                    'cheque_no' => 'CHQ-RCV-103',
                    'cheque_date' => $txDate,
                    'bank_account_id' => $bankAccount?->bank_account_id,
                    'bank_name' => $bankAccount?->bank_name ?? 'Bank Muscat',
                    'party_name' => 'Muscat Duty Free Wholesale',
                    'amount' => 310.000,
                    'status' => 'CLEARED',
                    'deposited_on' => $txDate,
                    'cleared_on' => $txDate,
                    'notes' => 'Cleared on statement',
                ],
                [
                    'cheque_no' => 'CHQ-RCV-104',
                    'cheque_date' => $txDate,
                    'bank_account_id' => $bankAccount?->bank_account_id,
                    'bank_name' => $bankAccount?->bank_name ?? 'Bank Muscat',
                    'party_name' => 'Sohar Coastal Trading LLC',
                    'amount' => 175.000,
                    'status' => 'BOUNCED',
                    'deposited_on' => $txDate,
                    'bounced_on' => $txDate,
                    'reason' => 'Signature mismatch returned by bank',
                    'notes' => 'Customer notified for replacement',
                ],
            ];

            foreach ($receivedSamples as $row) {
                $exists = Cheque::where('direction', 'RECEIVED')
                    ->where('cheque_no', $row['cheque_no'])
                    ->exists();
                if (! $exists) {
                    Cheque::create(array_merge($row, [
                        'direction' => 'RECEIVED',
                        'created_by' => $admin->user_id,
                    ]));
                }
            }

            // -----------------------------------------------------------------
            // 2. Bank Reconciliation: ensure deposits/payments exist, create 1 FINAL + 1 DRAFT
            // -----------------------------------------------------------------
            if ($bankAccount && BankReconciliation::where('bank_account_id', $bankAccount->bank_account_id)->count() === 0) {
                // Ensure bank GL has at least one Contra deposit if none exists yet
                $cashId = $accounts['1110'] ?? null;
                $bankLineCount = JournalLine::join('journal_entries as je', 'je.journal_id', '=', 'journal_lines.journal_id')
                    ->where('journal_lines.account_id', $bankAccount->gl_account_id)
                    ->whereIn('je.status', ['POSTED', 'REVERSED'])
                    ->count();

                if ($cashId && $bankLineCount < 2 && ! JournalEntry::where('reference_no', 'SEED-REC-CTR-1')->exists()) {
                    $ctrDraft = $journalService->createDraft([
                        'journal_date' => $txDate,
                        'branch_id' => $branch->branch_id,
                        'source_type' => 'CONTRA',
                        'reference_no' => 'SEED-REC-CTR-1',
                        'narration' => 'Seed: Counter cash deposit to Bank Muscat',
                    ], [
                        ['account_id' => $bankAccount->gl_account_id, 'currency_code' => $baseCode, 'debit' => 1250.000, 'credit' => 0.0, 'narration' => 'Deposit to bank'],
                        ['account_id' => $cashId, 'currency_code' => $baseCode, 'debit' => 0.0, 'credit' => 1250.000, 'narration' => 'Cash deposited'],
                    ], $admin->user_id);
                    $journalService->post($ctrDraft, $admin->user_id);
                }

                /** @var BankReconciliationService $recService */
                $recService = app(BankReconciliationService::class);
                $initialSnap = $recService->computeSnapshot($bankAccount, $txDate, 0.0, []);
                $lines = $initialSnap['unreconciled_lines'];

                if ($lines->isNotEmpty()) {
                    $tickCount = $lines->count() > 1 ? $lines->count() - 1 : 1;
                    $toFinalise = $lines->take($tickCount);
                    $tickIds = $toFinalise->pluck('journal_line_id')->map(fn ($id) => (int) $id)->all();

                    $finalSnap = $recService->computeSnapshot($bankAccount, $txDate, 0.0, $tickIds);
                    $stmtBal = (float) $finalSnap['cleared_balance'];
                    $balancedSnap = $recService->computeSnapshot($bankAccount, $txDate, $stmtBal, $tickIds);

                    $finalRec = BankReconciliation::create([
                        'bank_account_id' => $bankAccount->bank_account_id,
                        'statement_date' => $txDate,
                        'statement_balance' => $balancedSnap['statement_balance'],
                        'book_balance' => $balancedSnap['book_balance'],
                        'cleared_balance' => $balancedSnap['cleared_balance'],
                        'difference' => 0.000,
                        'status' => 'FINAL',
                        'notes' => 'Seed: Initial statement reconciliation',
                        'created_by' => $admin->user_id,
                        'finalised_by' => $admin->user_id,
                        'finalised_at' => now(),
                    ]);

                    foreach ($balancedSnap['cleared_lines'] as $cl) {
                        BankReconciliationItem::create([
                            'reconciliation_id' => $finalRec->id,
                            'journal_line_id' => (int) $cl['journal_line_id'],
                            'finalised_journal_line_id' => (int) $cl['journal_line_id'],
                            'amount' => (float) $cl['signed_amount'],
                        ]);
                    }

                    $clearedJournalIds = collect($balancedSnap['cleared_lines'])->pluck('journal_id')->unique()->all();
                    if (! empty($clearedJournalIds)) {
                        Cheque::where('direction', 'ISSUED')
                            ->where('bank_account_id', $bankAccount->bank_account_id)
                            ->whereIn('voucher_id', $clearedJournalIds)
                            ->where('status', 'PENDING')
                            ->update([
                                'status' => 'CLEARED',
                                'cleared_on' => $txDate,
                            ]);
                    }

                    // If there are remaining unreconciled lines, create 1 DRAFT reconciliation too
                    $draftSnap = $recService->computeSnapshot($bankAccount, $txDate, (float) $balancedSnap['book_balance'], []);
                    if ($draftSnap['unreconciled_lines']->isNotEmpty()) {
                        BankReconciliation::create([
                            'bank_account_id' => $bankAccount->bank_account_id,
                            'statement_date' => $txDate,
                            'statement_balance' => $draftSnap['book_balance'],
                            'book_balance' => $draftSnap['book_balance'],
                            'cleared_balance' => $draftSnap['cleared_balance'],
                            'difference' => $draftSnap['difference'],
                            'status' => 'DRAFT',
                            'notes' => 'Seed: Work-in-progress statement check',
                            'created_by' => $admin->user_id,
                        ]);
                    }
                }
            }

            // -----------------------------------------------------------------
            // 3. Customer Credit Note & Supplier Debit Note (via CreditDebitNoteService)
            // -----------------------------------------------------------------
            /** @var CreditDebitNoteService $noteService */
            $noteService = app(CreditDebitNoteService::class);
            $vatStd = TaxVatRate::where('is_active', true)->orderByDesc('rate_percent')->first();

            if (CustomerCreditNote::count() === 0) {
                $invoice = SalesInvoice::query()
                    ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
                    ->whereRaw('(grand_total - amount_paid - COALESCE(credited_amount, 0)) >= 25')
                    ->orderByDesc('invoice_id')
                    ->first();

                if (! $invoice) {
                    $warehouse = Warehouse::where('branch_id', $branch->branch_id)
                        ->where('warehouse_type', '!=', 'DUTY_FREE_BONDED')
                        ->where('is_active', true)
                        ->orderBy('warehouse_id')
                        ->first();
                    $uom = Uom::firstOrCreate(['uom_code' => 'PCS'], ['uom_name' => 'Pieces', 'is_active' => true]);
                    $cat = ProductCategory::firstOrCreate(['category_code' => 'CAT-CNDN-SEED'], ['category_name' => 'Wholesale Reserve', 'is_active' => true]);
                    $prod = Product::firstOrCreate(
                        ['sku_code' => 'SKU-CNDN-SEED'],
                        [
                            'product_name' => 'Glenfiddich Reserve 750ml',
                            'category_id' => $cat->category_id,
                            'base_uom_id' => $uom->uom_id,
                            'tax_rate_id' => $vatStd?->tax_rate_id,
                            'cost_price' => 10.000,
                            'selling_price' => 20.000,
                            'is_stock_item' => true,
                            'is_active' => true,
                        ]
                    );
                    ProductPricingTier::firstOrCreate(
                        ['product_id' => $prod->product_id, 'price_tier' => 'WHOLESALE', 'min_quantity' => 1],
                        ['unit_price' => 20.000, 'effective_from' => '2026-01-01']
                    );
                    $cust = Customer::firstOrCreate(
                        ['customer_code' => 'CUST-CNDN-SEED'],
                        [
                            'customer_name' => 'Oman Riviera Hospitality LLC',
                            'customer_segment' => 'WHOLESALE',
                            'customer_type' => 'WHOLESALE',
                            'credit_limit' => 10000.000,
                            'payment_terms_days' => 30,
                            'credit_status' => 'ACTIVE',
                            'is_active' => true,
                        ]
                    );

                    if ($warehouse) {
                        $batch = StockBatch::firstOrCreate(
                            ['batch_number' => 'BATCH-CNDN-SEED'],
                            ['product_id' => $prod->product_id, 'duty_status' => 'DUTY_PAID', 'expiry_date' => '2028-12-31']
                        );
                        $qty = (float) DB::table('warehouse_stock')
                            ->where('warehouse_id', $warehouse->warehouse_id)
                            ->where('product_id', $prod->product_id)
                            ->value('quantity_on_hand');
                        if ($qty < 10) {
                            app(StockLedgerService::class)->recordIntake($warehouse->warehouse_id, $prod->product_id, $batch->batch_id, 50);
                        }

                        $so = app(SalesOrderService::class)->create([
                            'order_channel' => 'WHOLESALE',
                            'customer_id' => $cust->customer_id,
                            'branch_id' => $branch->branch_id,
                            'warehouse_id' => $warehouse->warehouse_id,
                        ], [
                            ['product_id' => $prod->product_id, 'quantity' => 5, 'unit_price' => 20.000, 'vat_rate' => (float) ($vatStd?->rate_percent ?? 5.0)],
                        ], $admin);
                        app(SalesOrderService::class)->confirm($so, $admin);
                        $dn = app(DeliveryNoteService::class)->createAndDispatch($so->fresh(), [
                            ['order_item_id' => $so->items->first()->item_id, 'quantity' => 5],
                        ], ['vehicle_no' => 'OM-SEED-1', 'driver_name' => 'Hassan'], $admin);
                        $invoice = app(InvoiceService::class)->postFromDeliveryNote($dn, $admin, ['invoice_date' => $txDate]);
                    }
                }

                if ($invoice) {
                    $openBal = (float) $invoice->balance_due;
                    $ratePct = $vatStd ? (float) $vatStd->rate_percent : 0.0;
                    $taxable = min(20.000, round(($openBal * 0.5) / (1 + $ratePct / 100), 3));
                    if ($taxable >= 1.0) {
                        $noteService->createCreditNote([
                            'customer_id' => $invoice->customer_id,
                            'invoice_id' => $invoice->invoice_id,
                            'note_date' => $txDate,
                            'taxable_amount' => $taxable,
                            'tax_rate_id' => $vatStd?->tax_rate_id,
                            'reason' => 'Seed: Agreed volume trade discount credit note',
                        ], $admin);
                    }
                }
            }

            if (SupplierDebitNote::count() === 0) {
                $bill = SupplierBill::query()
                    ->whereIn('status', ['OPEN', 'PARTIALLY_PAID'])
                    ->whereRaw('(base_amount - paid_amount - COALESCE(debited_amount, 0)) >= 25')
                    ->orderByDesc('bill_id')
                    ->first();

                if (! $bill) {
                    $supplier = Supplier::firstOrCreate(
                        ['supplier_code' => 'SUP-CNDN-SEED'],
                        [
                            'supplier_name' => 'Muscat Bottling & Distribution LLC',
                            'country' => 'Oman',
                            'currency_code' => 'OMR',
                            'payment_terms_days' => 30,
                            'is_active' => true,
                        ]
                    );

                    $bill = SupplierBill::create([
                        'bill_no' => app(DocumentSequenceService::class)->generateNumber($branch->branch_id, 'SB'),
                        'supplier_bill_ref' => 'SEED-DN-BILL-01',
                        'supplier_id' => $supplier->supplier_id,
                        'branch_id' => $branch->branch_id,
                        'bill_date' => $txDate,
                        'due_date' => now()->addDays(30)->toDateString(),
                        'currency_code' => 'OMR',
                        'exchange_rate' => 1.0,
                        'foreign_amount' => 180.000,
                        'base_amount' => 180.000,
                        'paid_amount' => 0.0,
                        'debited_amount' => 0.0,
                        'paid_foreign_amount' => 0.0,
                        'status' => 'OPEN',
                        'notes' => 'Seed bill for Debit Note demonstration',
                        'created_by' => $admin->user_id,
                    ]);
                    app(FinancePostingService::class)->postSupplierBill($bill);
                }

                if ($bill) {
                    $openBal = (float) $bill->balance_amount;
                    $ratePct = $vatStd ? (float) $vatStd->rate_percent : 0.0;
                    $taxable = min(20.000, round(($openBal * 0.5) / (1 + $ratePct / 100), 3));
                    if ($taxable >= 1.0) {
                        $noteService->createDebitNote([
                            'supplier_id' => $bill->supplier_id,
                            'bill_id' => $bill->bill_id,
                            'note_date' => $txDate,
                            'taxable_amount' => $taxable,
                            'tax_rate_id' => $vatStd?->tax_rate_id,
                            'reason' => 'Seed: Breakage & shortage claim debit note',
                        ], $admin);
                    }
                }
            }
        });

        $this->command?->info('ChequeBankRecCreditDebitSeeder complete:');
        $this->command?->info(' - Cheques total: ' . Cheque::count() . ' (RECEIVED=' . Cheque::where('direction', 'RECEIVED')->count() . ', ISSUED=' . Cheque::where('direction', 'ISSUED')->count() . ')');
        $this->command?->info(' - Bank Reconciliations total: ' . BankReconciliation::count() . ' (FINAL=' . BankReconciliation::where('status', 'FINAL')->count() . ', DRAFT=' . BankReconciliation::where('status', 'DRAFT')->count() . ')');
        $this->command?->info(' - Customer Credit Notes total: ' . CustomerCreditNote::count());
        $this->command?->info(' - Supplier Debit Notes total: ' . SupplierDebitNote::count());
    }
}
