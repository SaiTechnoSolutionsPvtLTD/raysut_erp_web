<?php

namespace App\Console\Commands;

use App\Models\CustomerPayment;
use App\Models\DutyAssessment;
use App\Models\GoodsReceiptNote;
use App\Models\JournalEntry;
use App\Models\RetailSale;
use App\Models\SalesInvoice;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Services\FinancePostingService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class FinancePostPending extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'finance:post-pending
                            {--from= : Start date in YYYY-MM-DD format (required)}
                            {--to= : End date in YYYY-MM-DD format (required)}
                            {--dry-run : List counts without posting journals}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Post pending POS sales, sales invoices, customer payments, GRNs, duty assessments, supplier bills, and supplier payments to the General Ledger for a date range';

    /**
     * Execute the console command.
     */
    public function handle(FinancePostingService $postingService): int
    {
        $fromOpt = $this->option('from');
        $toOpt = $this->option('to');
        $dryRun = (bool) $this->option('dry-run');

        if (empty($fromOpt) || empty($toOpt)) {
            $this->error('Both --from=YYYY-MM-DD and --to=YYYY-MM-DD options are required.');

            return self::FAILURE;
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $fromOpt) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $toOpt)) {
            $this->error('Invalid date format. Expected YYYY-MM-DD for both --from and --to.');

            return self::FAILURE;
        }

        try {
            $fromDate = Carbon::createFromFormat('Y-m-d', (string) $fromOpt)->toDateString();
            $toDate = Carbon::createFromFormat('Y-m-d', (string) $toOpt)->toDateString();
        } catch (Throwable $e) {
            $this->error('Invalid calendar date provided: ' . $e->getMessage());

            return self::FAILURE;
        }

        if ($fromDate > $toDate) {
            $this->error("--from ({$fromDate}) must be on or before --to ({$toDate}).");

            return self::FAILURE;
        }

        $sales = RetailSale::where('status', 'COMPLETED')
            ->whereDate('created_at', '>=', $fromDate)
            ->whereDate('created_at', '<=', $toDate)
            ->orderBy('id')
            ->get();

        $invoices = SalesInvoice::whereIn('status', ['POSTED', 'PARTIALLY_PAID', 'PAID'])
            ->whereDate('invoice_date', '>=', $fromDate)
            ->whereDate('invoice_date', '<=', $toDate)
            ->orderBy('invoice_id')
            ->get();

        $payments = CustomerPayment::whereHas('invoice', fn ($q) => $q->where('status', '!=', 'VOIDED'))
            ->whereDate('received_at', '>=', $fromDate)
            ->whereDate('received_at', '<=', $toDate)
            ->orderBy('payment_id')
            ->get();

        $grns = GoodsReceiptNote::with(['items.poItem', 'purchaseOrder'])
            ->whereDate('received_date', '>=', $fromDate)
            ->whereDate('received_date', '<=', $toDate)
            ->orderBy('grn_id')
            ->get();

        $assessments = DutyAssessment::with('landedCostComponents')
            ->whereDate('assessed_date', '>=', $fromDate)
            ->whereDate('assessed_date', '<=', $toDate)
            ->orderBy('assessment_id')
            ->get();

        $bills = SupplierBill::with([
            'purchaseOrder.warehouse',
            'goodsReceiptNote.items.poItem',
            'goodsReceiptNote.purchaseOrder',
            'goodsReceiptNote.warehouse',
        ])
            ->whereIn('status', ['OPEN', 'PARTIALLY_PAID', 'PAID'])
            ->whereDate('bill_date', '>=', $fromDate)
            ->whereDate('bill_date', '<=', $toDate)
            ->orderBy('bill_id')
            ->get();

        $supplierPayments = SupplierPayment::with(['bill', 'supplier', 'branch'])
            ->where('status', 'POSTED')
            ->whereDate('payment_date', '>=', $fromDate)
            ->whereDate('payment_date', '<=', $toDate)
            ->orderBy('payment_id')
            ->get();

        $saleStats = $this->processGroup(
            $sales,
            'RETAIL_SALE',
            'retail_sales',
            fn (RetailSale $sale) => (int) $sale->id,
            fn (RetailSale $sale) => (float) $sale->grand_total,
            fn (RetailSale $sale) => $postingService->postRetailSale($sale),
            $postingService,
            $dryRun
        );

        $invoiceStats = $this->processGroup(
            $invoices,
            'SALES_INVOICE',
            'sales_invoices',
            fn (SalesInvoice $invoice) => (int) $invoice->invoice_id,
            fn (SalesInvoice $invoice) => (float) $invoice->grand_total,
            fn (SalesInvoice $invoice) => $postingService->postSalesInvoice($invoice),
            $postingService,
            $dryRun
        );

        $paymentStats = $this->processGroup(
            $payments,
            'CUSTOMER_PAYMENT',
            'customer_payments',
            fn (CustomerPayment $payment) => (int) $payment->payment_id,
            fn (CustomerPayment $payment) => (float) $payment->amount,
            fn (CustomerPayment $payment) => $postingService->postCustomerPayment($payment),
            $postingService,
            $dryRun
        );

        $grnStats = $this->processGroup(
            $grns,
            'GOODS_RECEIPT',
            'goods_receipt_notes',
            fn (GoodsReceiptNote $grn) => (int) $grn->grn_id,
            function (GoodsReceiptNote $grn) {
                $hasPositiveQty = false;
                $hasMissingCost = false;
                $sum = 0.0;

                foreach ($grn->items as $item) {
                    $qty = (float) ($item->quantity_received ?? 0);
                    if ($qty < 0.0005) {
                        continue;
                    }
                    $hasPositiveQty = true;
                    $unitCost = $item->poItem?->unit_cost;
                    if (! $item->poItem || $unitCost === null || (float) $unitCost <= 0) {
                        $hasMissingCost = true;
                        continue;
                    }
                    $sum += round($qty * (float) $unitCost, 6);
                }

                if (! $hasPositiveQty) {
                    return 0.0;
                }

                return $hasMissingCost ? max(1.0, round($sum, 3)) : round($sum, 3);
            },
            fn (GoodsReceiptNote $grn) => $postingService->postGoodsReceipt($grn),
            $postingService,
            $dryRun
        );

        $assessmentStats = $this->processGroup(
            $assessments,
            'LANDED_COST',
            'duty_assessments',
            fn (DutyAssessment $assessment) => (int) $assessment->assessment_id,
            fn (DutyAssessment $assessment) => $postingService->landedCostTotal($assessment),
            fn (DutyAssessment $assessment) => $postingService->postLandedCost($assessment),
            $postingService,
            $dryRun
        );

        $billStats = $this->processGroup(
            $bills,
            'SUPPLIER_BILL',
            'supplier_bills',
            fn (SupplierBill $bill) => (int) $bill->bill_id,
            function (SupplierBill $bill) use ($postingService) {
                try {
                    $info = $postingService->inspectSupplierBillPosting($bill);

                    return $info ? abs((float) $info['baseDiff']) : 0.0;
                } catch (Throwable) {
                    return max(1.0, abs((float) $bill->base_amount));
                }
            },
            fn (SupplierBill $bill) => $postingService->postSupplierBill($bill),
            $postingService,
            $dryRun
        );

        $supplierPaymentStats = $this->processGroup(
            $supplierPayments,
            'SUPPLIER_PAYMENT',
            'supplier_payments',
            fn (SupplierPayment $payment) => (int) $payment->payment_id,
            fn (SupplierPayment $payment) => max((float) $payment->base_amount, (float) $payment->settled_base_amount),
            fn (SupplierPayment $payment) => $postingService->postSupplierPayment($payment),
            $postingService,
            $dryRun
        );

        $groups = [$saleStats, $invoiceStats, $paymentStats, $grnStats, $assessmentStats, $billStats, $supplierPaymentStats];
        $totals = [
            'posted' => array_sum(array_column($groups, 'posted')),
            'pending' => array_sum(array_column($groups, 'pending')),
            'already_posted' => array_sum(array_column($groups, 'already_posted')),
            'failed' => array_sum(array_column($groups, 'failed')),
            'skipped' => array_sum(array_column($groups, 'skipped')),
        ];

        $this->line($dryRun
            ? "Dry run ({$fromDate} to {$toDate}) — no journals created:"
            : "Finance post pending ({$fromDate} to {$toDate}):"
        );

        $this->renderGroupLine('Retail Sales', $saleStats, $dryRun);
        $this->renderGroupLine('Sales Invoices', $invoiceStats, $dryRun);
        $this->renderGroupLine('Customer Payments', $paymentStats, $dryRun);
        $this->renderGroupLine('Goods Receipts', $grnStats, $dryRun);
        $this->renderGroupLine('Duty Assessments', $assessmentStats, $dryRun);
        $this->renderGroupLine('Supplier Bills', $billStats, $dryRun);
        $this->renderGroupLine('Supplier Payments', $supplierPaymentStats, $dryRun);

        $summary = $dryRun
            ? "Totals: pending {$totals['pending']}, posted 0, already posted {$totals['already_posted']}, failed 0"
            : "Totals: posted {$totals['posted']}, already posted {$totals['already_posted']}, failed {$totals['failed']}";

        if ($totals['skipped'] > 0) {
            $summary .= ", zero-amount {$totals['skipped']}";
        }

        $this->info($summary);

        return self::SUCCESS;
    }

    /**
     * Evaluate or post a collection of source documents against existing GL journals.
     *
     * @return array{posted: int, pending: int, already_posted: int, failed: int, skipped: int}
     */
    protected function processGroup(
        Collection $records,
        string $sourceType,
        string $recordTable,
        callable $idResolver,
        callable $amountResolver,
        callable $poster,
        FinancePostingService $postingService,
        bool $dryRun
    ): array {
        $stats = [
            'posted' => 0,
            'pending' => 0,
            'already_posted' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        if ($records->isEmpty()) {
            return $stats;
        }

        $ids = $records->map($idResolver)->all();
        $existingIds = JournalEntry::where('source_type', $sourceType)
            ->whereIn('source_id', $ids)
            ->where('status', 'POSTED')
            ->pluck('source_id')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->all();

        foreach ($records as $record) {
            $recordId = $idResolver($record);

            if (isset($existingIds[$recordId])) {
                $stats['already_posted']++;
                continue;
            }

            if (round((float) $amountResolver($record), 3) < 0.0005) {
                $stats['skipped']++;
                continue;
            }

            if ($dryRun) {
                $stats['pending']++;
                continue;
            }

            try {
                $entry = DB::transaction(fn () => $poster($record));
                if ($entry instanceof JournalEntry) {
                    $stats['posted']++;
                } else {
                    $stats['skipped']++;
                }
            } catch (Throwable $e) {
                $stats['failed']++;
                $postingService->logFailure($e, [
                    'event' => 'finance_post_pending',
                    'source_type' => $sourceType,
                    'record_table' => $recordTable,
                    'record_id' => $recordId,
                ]);
                $this->warn("Failed {$sourceType} #{$recordId}: {$e->getMessage()}");
            }
        }

        return $stats;
    }

    /**
     * Format one summary line per source document category.
     */
    protected function renderGroupLine(string $label, array $stats, bool $dryRun): void
    {
        if ($dryRun) {
            $line = "  {$label}: pending {$stats['pending']}, already posted {$stats['already_posted']}";
        } else {
            $line = "  {$label}: posted {$stats['posted']}, already posted {$stats['already_posted']}, failed {$stats['failed']}";
        }

        if ($stats['skipped'] > 0) {
            $line .= ", zero-amount {$stats['skipped']}";
        }

        $this->line($line);
    }
}
