<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\ChartOfAccount;
use App\Models\CustomerPayment;
use App\Models\DutyAssessment;
use App\Models\GoodsReceiptNote;
use App\Models\JournalEntry;
use App\Models\RetailSale;
use App\Models\SalesInvoice;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class FinancePostingService
{
    public function __construct(
        protected JournalService $journalService,
        protected TaxPostingService $taxPostingService,
        protected AccountMappingService $mappingService,
        protected CurrencyService $currencyService
    ) {}

    /**
     * Guard auto-posting inside a nested DB transaction: never blocks operational transactions.
     * Returns null when finance.auto_post is disabled or on any failure (after writing AuditLog).
     */
    public function guard(callable $fn, array $context = []): mixed
    {
        if (! config('finance.auto_post', true)) {
            return null;
        }

        try {
            return DB::transaction(fn () => $fn());
        } catch (Throwable $e) {
            $this->logFailure($e, $context);

            return null;
        }
    }

    /**
     * Record a FINANCE_POST_FAILED audit entry and log error without throwing.
     */
    public function logFailure(Throwable $e, array $context = []): void
    {
        try {
            AuditLog::create([
                'user_id' => $context['user_id'] ?? auth()->id(),
                'module_name' => 'Finance — Core Accounting',
                'action' => 'FINANCE_POST_FAILED',
                'record_table' => $context['record_table'] ?? 'journal_entries',
                'record_id' => $context['record_id'] ?? null,
                'details_json' => [
                    'context' => $context,
                    'message' => $e->getMessage(),
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);
        } catch (Throwable $auditEx) {
            Log::error('Failed to write FINANCE_POST_FAILED audit log: ' . $auditEx->getMessage());
        }

        Log::error('Finance auto-posting failed: ' . $e->getMessage(), [
            'context' => $context,
            'exception' => $e,
        ]);
    }

    /**
     * Reverse a posted journal identified by source_type and source_id.
     * Does nothing when no active POSTED journal exists.
     */
    public function reverseBySource(string $sourceType, int $sourceId, string $reason, ?int $userId, ?string $date = null): ?JournalEntry
    {
        $journal = JournalEntry::where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('status', 'POSTED')
            ->orderByDesc('journal_id')
            ->first();

        if (! $journal) {
            return null;
        }

        return $this->journalService->reverse(
            $journal,
            $userId,
            $date ?: now()->toDateString(),
            $reason
        );
    }

    /**
     * Post a completed Retail / Grocery POS sale to the General Ledger.
     */
    public function postRetailSale(RetailSale $sale): ?JournalEntry
    {
        $sale->loadMissing(['items', 'counter', 'branch']);

        $grandTotal = round((float) $sale->grand_total, 3);
        if ($grandTotal < 0.0005) {
            return null;
        }

        $module = strtoupper((string) $sale->sale_channel) === 'GROCERY' ? 'GROCERY' : 'RETAIL';
        $journalDate = $sale->created_at ? $sale->created_at->toDateString() : now()->toDateString();
        $baseCode = $this->currencyService->getBaseCurrencyCode();

        $cardAmount = round((float) $sale->card_amount, 3);
        $cashNet = round($grandTotal - $cardAmount, 3);

        $lines = [];
        if ($cashNet >= 0.0005) {
            $cashAccount = $this->mappingService->account($module, 'CASH');
            $lines[] = [
                'account_id' => $cashAccount->account_id,
                'currency_code' => $baseCode,
                'debit' => $cashNet,
                'credit' => 0.0,
                'narration' => "Cash receipt {$sale->receipt_no}",
            ];
        }

        if ($cardAmount >= 0.0005) {
            $bankAccount = $this->mappingService->account($module, 'BANK');
            $lines[] = [
                'account_id' => $bankAccount->account_id,
                'currency_code' => $baseCode,
                'debit' => $cardAmount,
                'credit' => 0.0,
                'narration' => "Card receipt {$sale->receipt_no}",
            ];
        }

        $groups = [];
        foreach ($sale->items as $item) {
            if ($item->is_free) {
                continue;
            }

            $rate = (float) ($item->vat_rate ?? 0);
            $rateKey = number_format($rate, 3, '.', '');
            $itemVat = round((float) ($item->vat_amount ?? 0), 3);
            $itemNet = round((float) $item->line_total - $itemVat, 3);

            if (! isset($groups[$rateKey])) {
                $groups[$rateKey] = ['rate' => $rate, 'net' => 0.0, 'vat' => 0.0];
            }
            $groups[$rateKey]['net'] += $itemNet;
            $groups[$rateKey]['vat'] += $itemVat;
        }

        $creditLines = $this->buildSalesAndVatCreditLines(
            $groups,
            $module,
            $journalDate,
            $grandTotal,
            "POS sale {$sale->receipt_no}"
        );

        return $this->postJournal([
            'journal_date' => $journalDate,
            'branch_id' => $sale->branch_id,
            'source_type' => 'RETAIL_SALE',
            'source_id' => (int) $sale->id,
            'narration' => "POS sale {$sale->receipt_no}",
        ], array_merge($lines, $creditLines), $sale->user_id);
    }

    /**
     * Reverse the GL journal for a voided POS sale.
     */
    public function reverseRetailSale(RetailSale $sale, string $reason, ?int $userId): ?JournalEntry
    {
        return $this->reverseBySource('RETAIL_SALE', (int) $sale->id, $reason, $userId, now()->toDateString());
    }

    /**
     * Post cashier shift closing variance when non-zero and not FLAGGED or REJECTED.
     */
    public function postShiftVariance(CashierShift $shift): ?JournalEntry
    {
        $shift->loadMissing(['counter', 'branch']);

        $variance = round((float) ($shift->variance ?? 0), 3);
        $varianceStatus = strtoupper((string) ($shift->variance_status ?? ''));

        if (abs($variance) < 0.0005 || in_array($varianceStatus, ['FLAGGED', 'REJECTED'], true)) {
            return null;
        }

        $counterChannel = strtoupper((string) ($shift->counter?->sales_channel ?: 'RETAIL'));
        $cashModule = $counterChannel === 'GROCERY' ? 'GROCERY' : 'RETAIL';

        $cashAccount = $this->mappingService->account($cashModule, 'CASH');
        $overShortAccount = $this->mappingService->account('GENERAL', 'CASH_OVER_SHORT');
        $baseCode = $this->currencyService->getBaseCurrencyCode();

        $absVariance = round(abs($variance), 3);
        $journalDate = $shift->closed_at ? $shift->closed_at->toDateString() : now()->toDateString();

        if ($variance < 0) {
            // SHORT: Dr Cash Over/Short, Cr Cash
            $lines = [
                [
                    'account_id' => $overShortAccount->account_id,
                    'currency_code' => $baseCode,
                    'debit' => $absVariance,
                    'credit' => 0.0,
                    'narration' => "Cash shortage shift {$shift->shift_id}",
                ],
                [
                    'account_id' => $cashAccount->account_id,
                    'currency_code' => $baseCode,
                    'debit' => 0.0,
                    'credit' => $absVariance,
                    'narration' => "Cash drawer adjustment shift {$shift->shift_id}",
                ],
            ];
        } else {
            // OVER: Dr Cash, Cr Cash Over/Short
            $lines = [
                [
                    'account_id' => $cashAccount->account_id,
                    'currency_code' => $baseCode,
                    'debit' => $absVariance,
                    'credit' => 0.0,
                    'narration' => "Cash overage shift {$shift->shift_id}",
                ],
                [
                    'account_id' => $overShortAccount->account_id,
                    'currency_code' => $baseCode,
                    'debit' => 0.0,
                    'credit' => $absVariance,
                    'narration' => "Cash overage shift {$shift->shift_id}",
                ],
            ];
        }

        return $this->postJournal([
            'journal_date' => $journalDate,
            'branch_id' => $shift->branch_id,
            'source_type' => 'SHIFT_VARIANCE',
            'source_id' => (int) $shift->shift_id,
            'narration' => "Cash variance shift {$shift->shift_id}",
        ], $lines, $shift->approved_by ?? $shift->user_id);
    }

    /**
     * Post a posted Wholesale, Harbor, or E-Commerce sales invoice to the General Ledger.
     */
    public function postSalesInvoice(SalesInvoice $invoice): ?JournalEntry
    {
        $invoice->loadMissing(['items', 'salesOrder', 'branch']);

        $grandTotal = round((float) $invoice->grand_total, 3);
        if ($grandTotal < 0.0005) {
            return null;
        }

        $rawChannel = strtoupper((string) ($invoice->order_channel ?: $invoice->salesOrder?->order_channel ?: 'WHOLESALE'));
        $module = $this->mappingService->normalizeModule($rawChannel);
        $isHarbor = ($rawChannel === 'HARBOR');

        $journalDate = $invoice->invoice_date
            ? $invoice->invoice_date->toDateString()
            : ($invoice->posted_at ? $invoice->posted_at->toDateString() : now()->toDateString());
        $baseCode = $this->currencyService->getBaseCurrencyCode();

        $receivableAccount = $this->mappingService->account($module, 'RECEIVABLE');
        $debitLine = [
            'account_id' => $receivableAccount->account_id,
            'currency_code' => $baseCode,
            'debit' => $grandTotal,
            'credit' => 0.0,
            'narration' => "Receivable for invoice {$invoice->invoice_no}",
        ];

        $groups = [];
        foreach ($invoice->items as $item) {
            $rate = $isHarbor ? 0.0 : (float) ($item->vat_rate ?? 0);
            $rateKey = number_format($rate, 3, '.', '');
            $itemVat = $isHarbor ? 0.0 : round((float) ($item->vat_amount ?? 0), 3);
            $itemNet = round((float) $item->line_total - $itemVat, 3);

            if (! isset($groups[$rateKey])) {
                $groups[$rateKey] = ['rate' => $rate, 'net' => 0.0, 'vat' => 0.0];
            }
            $groups[$rateKey]['net'] += $itemNet;
            $groups[$rateKey]['vat'] += $itemVat;
        }

        $packingCharge = round((float) ($invoice->packing_charge ?? 0), 3);
        if ($packingCharge >= 0.0005) {
            $packingRate = $isHarbor ? 0.0 : (float) ($invoice->packing_vat_rate ?? 0);
            $packingRateKey = number_format($packingRate, 3, '.', '');
            $packingVat = $isHarbor ? 0.0 : round((float) ($invoice->packing_vat_amount ?? 0), 3);

            if (! isset($groups[$packingRateKey])) {
                $groups[$packingRateKey] = ['rate' => $packingRate, 'net' => 0.0, 'vat' => 0.0];
            }
            $groups[$packingRateKey]['net'] += $packingCharge;
            $groups[$packingRateKey]['vat'] += $packingVat;
        }

        $creditLines = $this->buildSalesAndVatCreditLines(
            $groups,
            $module,
            $journalDate,
            $grandTotal,
            "Invoice {$invoice->invoice_no}",
            $isHarbor
        );

        return $this->postJournal([
            'journal_date' => $journalDate,
            'branch_id' => $invoice->branch_id,
            'source_type' => 'SALES_INVOICE',
            'source_id' => (int) $invoice->invoice_id,
            'narration' => "Invoice {$invoice->invoice_no}",
        ], array_merge([$debitLine], $creditLines), $invoice->created_by);
    }

    /**
     * Reverse the GL journal for a voided sales invoice.
     */
    public function reverseSalesInvoice(SalesInvoice $invoice, string $reason, ?int $userId): ?JournalEntry
    {
        return $this->reverseBySource('SALES_INVOICE', (int) $invoice->invoice_id, $reason, $userId, now()->toDateString());
    }

    /**
     * Post a customer payment against a sales invoice to the General Ledger.
     *
     * @param  array{source_type?: string, debit_account_id?: int|null, journal_date?: string|null, payee_name?: string|null, reference_no?: string|null, cheque_no?: string|null, cheque_date?: string|null, narration?: string|null}  $options
     */
    public function postCustomerPayment(CustomerPayment $payment, array $options = []): ?JournalEntry
    {
        $payment->loadMissing(['invoice.salesOrder', 'customer']);

        $invoice = $payment->invoice;
        if (! $invoice) {
            throw new DomainException("Cannot post customer payment #{$payment->payment_id}: missing invoice.");
        }

        $amount = round((float) $payment->amount, 3);
        if ($amount < 0.0005) {
            return null;
        }

        $rawChannel = strtoupper((string) ($invoice->order_channel ?: $invoice->salesOrder?->order_channel ?: 'WHOLESALE'));
        $module = $this->mappingService->normalizeModule($rawChannel);

        $journalDate = ! empty($options['journal_date'])
            ? (string) $options['journal_date']
            : ($payment->received_at ? $payment->received_at->toDateString() : now()->toDateString());
        $baseCode = $this->currencyService->getBaseCurrencyCode();

        $method = strtoupper(trim((string) ($payment->method ?: 'CASH')));
        $debitKey = $method === 'CASH' ? 'CASH' : 'BANK';

        $debitAccount = ! empty($options['debit_account_id'])
            ? ChartOfAccount::findOrFail((int) $options['debit_account_id'])
            : $this->mappingService->account($module, $debitKey);
        $receivableAccount = $this->mappingService->account($module, 'RECEIVABLE');

        $ref = trim((string) ($payment->reference ?? ''));
        $receiptLabel = trim((string) ($payment->receipt_no ?? '')) ?: ($ref !== '' ? $ref : (string) $payment->payment_id);
        $defaultNarration = "Payment Receipt {$receiptLabel} for invoice {$invoice->invoice_no}";
        $narration = ! empty($options['narration']) ? trim((string) $options['narration']) : $defaultNarration;
        $sourceType = ! empty($options['source_type']) ? strtoupper(trim((string) $options['source_type'])) : 'CUSTOMER_PAYMENT';

        $lines = [
            [
                'account_id' => $debitAccount->account_id,
                'currency_code' => $baseCode,
                'debit' => $amount,
                'credit' => 0.0,
                'narration' => $narration,
            ],
            [
                'account_id' => $receivableAccount->account_id,
                'customer_id' => (int) $payment->customer_id,
                'currency_code' => $baseCode,
                'debit' => 0.0,
                'credit' => $amount,
                'narration' => $narration,
            ],
        ];

        $header = [
            'journal_date' => $journalDate,
            'branch_id' => $invoice->branch_id,
            'source_type' => $sourceType,
            'source_id' => (int) $payment->payment_id,
            'reference_no' => $options['reference_no'] ?? ($payment->receipt_no ?: ($ref !== '' ? $ref : null)),
            'narration' => $narration,
        ];

        if (! empty($options['payee_name'])) {
            $header['payee_name'] = (string) $options['payee_name'];
        }
        if (! empty($options['cheque_no'])) {
            $header['cheque_no'] = (string) $options['cheque_no'];
            $header['cheque_date'] = ! empty($options['cheque_date']) ? (string) $options['cheque_date'] : null;
        }

        return $this->postJournal($header, $lines, $payment->received_by);
    }

    /**
     * Resolve GRN valuation in PO currency and base currency.
     * Returns null when total received quantity/value is zero; throws on missing cost or FX rate.
     *
     * @throws DomainException
     */
    public function resolveGrnValuation(GoodsReceiptNote $grn): ?array
    {
        $grn->loadMissing(['items.poItem', 'items.warehouse', 'purchaseOrder.warehouse', 'warehouse']);

        $hasPositiveQty = false;
        $foreignTotal = 0.0;

        foreach ($grn->items as $item) {
            $qty = (float) ($item->quantity_received ?? 0);
            if ($qty < 0.0005) {
                continue;
            }

            $hasPositiveQty = true;
            $unitCost = $item->poItem?->unit_cost;

            if (! $item->poItem || $unitCost === null || (float) $unitCost <= 0) {
                throw new DomainException("Missing unit cost for PO item #{$item->po_item_id} on GRN {$grn->grn_number}.");
            }

            $foreignTotal += round($qty * (float) $unitCost, 6);
        }

        if (! $hasPositiveQty) {
            return null;
        }

        $foreignTotal = round($foreignTotal, 3);
        if ($foreignTotal < 0.0005) {
            return null;
        }

        $baseCode = $this->currencyService->getBaseCurrencyCode();
        $poCurrency = strtoupper(trim((string) ($grn->purchaseOrder?->currency_code ?: $baseCode))) ?: $baseCode;
        $journalDate = $grn->received_date ? $grn->received_date->toDateString() : now()->toDateString();

        $rate = $this->currencyService->getRate($poCurrency, $journalDate);
        $baseTotal = $this->currencyService->convertToBase($foreignTotal, $poCurrency, $journalDate);

        if ($baseTotal < 0.0005) {
            return null;
        }

        $branchId = $grn->warehouse?->branch_id
            ?: $grn->items->first()?->warehouse?->branch_id
            ?: $grn->purchaseOrder?->warehouse?->branch_id;

        return [
            'foreignTotal' => $foreignTotal,
            'baseTotal' => $baseTotal,
            'poCurrency' => $poCurrency,
            'baseCode' => $baseCode,
            'rate' => $rate,
            'journalDate' => $journalDate,
            'branchId' => $branchId,
        ];
    }

    /**
     * Post a posted Goods Receipt Note to Inventory and Accounts Payable in GL.
     */
    public function postGoodsReceipt(GoodsReceiptNote $grn): ?JournalEntry
    {
        $val = $this->resolveGrnValuation($grn);
        if ($val === null) {
            return null;
        }

        $inventoryAccount = $this->mappingService->account('PURCHASE', 'INVENTORY');
        $payableAccount = $this->mappingService->account('PURCHASE', 'PAYABLE');
        $isForeign = ($val['poCurrency'] !== $val['baseCode']);

        if ($isForeign) {
            $lines = [
                [
                    'account_id' => $inventoryAccount->account_id,
                    'currency_code' => $val['poCurrency'],
                    'exchange_rate' => $val['rate'],
                    'foreign_debit' => $val['foreignTotal'],
                    'foreign_credit' => 0.0,
                    'debit' => $val['baseTotal'],
                    'credit' => 0.0,
                    'narration' => "Inventory receipt {$grn->grn_number}",
                ],
                [
                    'account_id' => $payableAccount->account_id,
                    'currency_code' => $val['poCurrency'],
                    'exchange_rate' => $val['rate'],
                    'foreign_debit' => 0.0,
                    'foreign_credit' => $val['foreignTotal'],
                    'debit' => 0.0,
                    'credit' => $val['baseTotal'],
                    'narration' => "Payable for GRN {$grn->grn_number}",
                ],
            ];
        } else {
            $lines = [
                [
                    'account_id' => $inventoryAccount->account_id,
                    'currency_code' => $val['baseCode'],
                    'debit' => $val['baseTotal'],
                    'credit' => 0.0,
                    'narration' => "Inventory receipt {$grn->grn_number}",
                ],
                [
                    'account_id' => $payableAccount->account_id,
                    'currency_code' => $val['baseCode'],
                    'debit' => 0.0,
                    'credit' => $val['baseTotal'],
                    'narration' => "Payable for GRN {$grn->grn_number}",
                ],
            ];
        }

        return $this->postJournal([
            'journal_date' => $val['journalDate'],
            'branch_id' => $val['branchId'],
            'source_type' => 'GOODS_RECEIPT',
            'source_id' => (int) $grn->grn_id,
            'narration' => "Goods receipt {$grn->grn_number}",
        ], $lines, $grn->received_by);
    }

    /**
     * Reverse the GL journal for an updated or deleted Goods Receipt Note.
     */
    public function reverseGoodsReceipt(GoodsReceiptNote $grn, string $reason, ?int $userId): ?JournalEntry
    {
        return $this->reverseBySource('GOODS_RECEIPT', (int) $grn->grn_id, $reason, $userId, now()->toDateString());
    }

    /**
     * Calculate capitalizable landed cost charges (customs duty plus landed cost components).
     */
    public function landedCostTotal(DutyAssessment $assessment): float
    {
        $assessment->loadMissing('landedCostComponents');

        $dutyAmount = round((float) ($assessment->duty_amount ?? 0), 3);
        $componentsSum = round((float) $assessment->landedCostComponents->sum('amount'), 3);
        $headerOther = round((float) ($assessment->other_charges ?? 0), 3);

        if ($assessment->landedCostComponents->isEmpty()) {
            $otherCharges = $headerOther;
        } elseif ($dutyAmount >= 0.0005 && $headerOther >= 0.0005 && abs($componentsSum - ($dutyAmount + $headerOther)) < 0.01) {
            // Avoid double-counting legacy seeded components where duty was duplicated as a component row.
            $otherCharges = $headerOther;
        } else {
            $otherCharges = $componentsSum;
        }

        return round($dutyAmount + $otherCharges, 3);
    }

    /**
     * Capitalize customs duty and import charges to Inventory vs Import Charges Payable.
     */
    public function postLandedCost(DutyAssessment $assessment): ?JournalEntry
    {
        $assessment->loadMissing(['shipment.purchaseOrder.warehouse', 'landedCostComponents']);

        $total = $this->landedCostTotal($assessment);
        if ($total < 0.0005) {
            return null;
        }

        $inventoryAccount = $this->mappingService->account('PURCHASE', 'INVENTORY');
        $importPayableAccount = $this->mappingService->account('PURCHASE', 'IMPORT_CHARGES_PAYABLE');
        $baseCode = $this->currencyService->getBaseCurrencyCode();
        $journalDate = $assessment->assessed_date ? $assessment->assessed_date->toDateString() : now()->toDateString();
        $branchId = $assessment->shipment?->purchaseOrder?->warehouse?->branch_id;
        $shipmentRef = $assessment->shipment?->shipment_ref ?: "Assessment #{$assessment->assessment_id}";

        $lines = [
            [
                'account_id' => $inventoryAccount->account_id,
                'currency_code' => $baseCode,
                'debit' => $total,
                'credit' => 0.0,
                'narration' => "Capitalize duty & charges ({$shipmentRef})",
            ],
            [
                'account_id' => $importPayableAccount->account_id,
                'currency_code' => $baseCode,
                'debit' => 0.0,
                'credit' => $total,
                'narration' => "Import charges payable ({$shipmentRef})",
            ],
        ];

        return $this->postJournal([
            'journal_date' => $journalDate,
            'branch_id' => $branchId,
            'source_type' => 'LANDED_COST',
            'source_id' => (int) $assessment->assessment_id,
            'narration' => "Landed cost {$shipmentRef} (#{$assessment->assessment_id})",
        ], $lines, $assessment->assessed_by);
    }

    /**
     * Reverse the GL journal for an updated or deleted Duty Assessment.
     */
    public function reverseLandedCost(DutyAssessment $assessment, string $reason, ?int $userId): ?JournalEntry
    {
        return $this->reverseBySource('LANDED_COST', (int) $assessment->assessment_id, $reason, $userId, now()->toDateString());
    }

    /**
     * Determine whether a Supplier Bill requires a GL posting and compute its net OMR variance.
     * Does not require account mappings so dry-run checks remain side-effect free.
     *
     * @return array{
     *   mode: string,
     *   journalDate: string,
     *   branchId: ?int,
     *   baseCode: string,
     *   billCurrency: string,
     *   billForeign: float,
     *   billRate: float,
     *   billBase: float,
     *   foreignDiff: float,
     *   baseDiff: float,
     *   grnBase: float,
     *   grnRate: float,
     *   grnCurrency: string
     * }|null
     */
    public function inspectSupplierBillPosting(SupplierBill $bill): ?array
    {
        if (in_array($bill->status, ['DRAFT', 'VOID'], true)) {
            return null;
        }

        $bill->loadMissing([
            'purchaseOrder.warehouse',
            'goodsReceiptNote.items.poItem',
            'goodsReceiptNote.purchaseOrder',
            'goodsReceiptNote.warehouse',
        ]);

        $baseCode = $this->currencyService->getBaseCurrencyCode();
        $journalDate = $bill->bill_date ? $bill->bill_date->toDateString() : now()->toDateString();
        $branchId = $bill->branch_id
            ?: $bill->purchaseOrder?->warehouse?->branch_id
            ?: $bill->goodsReceiptNote?->warehouse?->branch_id;

        $billCurrency = strtoupper(trim((string) ($bill->currency_code ?: $baseCode))) ?: $baseCode;
        $billForeign = round((float) $bill->foreign_amount, 3);
        $billRate = $billCurrency === $baseCode
            ? 1.0
            : round((float) $bill->exchange_rate, 6);

        if ($billRate <= 0) {
            $billRate = $this->currencyService->getRate($billCurrency, $journalDate);
        }

        $billBase = round((float) $bill->base_amount, 3);
        if ($billBase < 0.0005 && $billForeign >= 0.0005) {
            $billBase = round($billForeign * $billRate, 3);
        }

        $grnVal = $bill->goodsReceiptNote ? $this->resolveGrnValuation($bill->goodsReceiptNote) : null;

        if ($grnVal === null) {
            if ($billBase < 0.0005) {
                return null;
            }

            return [
                'mode' => 'FULL',
                'journalDate' => $journalDate,
                'branchId' => $branchId ? (int) $branchId : null,
                'baseCode' => $baseCode,
                'billCurrency' => $billCurrency,
                'billForeign' => $billForeign,
                'billRate' => $billRate,
                'billBase' => $billBase,
                'foreignDiff' => $billForeign,
                'baseDiff' => $billBase,
                'grnBase' => 0.0,
                'grnRate' => 1.0,
                'grnCurrency' => $baseCode,
            ];
        }

        $grnCurrency = $grnVal['poCurrency'];
        $grnForeign = round((float) $grnVal['foreignTotal'], 3);
        $grnRate = round((float) $grnVal['rate'], 6);
        $grnBase = round((float) $grnVal['baseTotal'], 3);

        $foreignDiff = round($billForeign - $grnForeign, 3);
        $baseDiff = round($billBase - $grnBase, 3);
        $rateDiff = abs($billRate - $grnRate);

        // Exact match with GRN accrual: no additional journal needed.
        if ($billCurrency === $grnCurrency && abs($foreignDiff) < 0.0005 && $rateDiff < 0.000001) {
            return null;
        }

        if (abs($baseDiff) < 0.0005) {
            return null;
        }

        $mode = ($billCurrency === $grnCurrency && abs($foreignDiff) < 0.0005)
            ? 'FX_DIFF'
            : 'AMOUNT_DIFF';

        return [
            'mode' => $mode,
            'journalDate' => $journalDate,
            'branchId' => $branchId ? (int) $branchId : null,
            'baseCode' => $baseCode,
            'billCurrency' => $billCurrency,
            'billForeign' => $billForeign,
            'billRate' => $billRate,
            'billBase' => $billBase,
            'foreignDiff' => $foreignDiff,
            'baseDiff' => $baseDiff,
            'grnBase' => $grnBase,
            'grnRate' => $grnRate,
            'grnCurrency' => $grnCurrency,
        ];
    }

    /**
     * Post a Supplier Bill (or its net variance against a linked GRN accrual) to the GL.
     */
    public function postSupplierBill(SupplierBill $bill): ?JournalEntry
    {
        $info = $this->inspectSupplierBillPosting($bill);
        if ($info === null) {
            return null;
        }

        $baseCode = $info['baseCode'];
        $billCurrency = $info['billCurrency'];
        $billRate = $info['billRate'];
        $refSuffix = $bill->supplier_bill_ref ? " ({$bill->supplier_bill_ref})" : '';

        $payableAccount = $this->mappingService->account('PURCHASE', 'PAYABLE');

        if ($info['mode'] === 'FX_DIFF') {
            $baseDiff = $info['baseDiff'];
            $absDiff = round(abs($baseDiff), 3);
            $gainLoss = round($info['grnBase'] - $info['billBase'], 3);

            $fxLine = app(ExchangeGainLossService::class)->realizedLine(
                $gainLoss,
                "FX difference on supplier bill {$bill->bill_no}{$refSuffix}"
            );

            if ($fxLine === null) {
                return null;
            }

            $payableLine = $billCurrency !== $baseCode
                ? [
                    'account_id' => $payableAccount->account_id,
                    'currency_code' => $billCurrency,
                    'exchange_rate' => $billRate,
                    'foreign_debit' => 0.0,
                    'foreign_credit' => 0.0,
                    'debit' => $baseDiff < 0 ? $absDiff : 0.0,
                    'credit' => $baseDiff > 0 ? $absDiff : 0.0,
                    'adjustment_only' => true,
                    'narration' => "AP FX adjustment for {$bill->bill_no}{$refSuffix}",
                ]
                : [
                    'account_id' => $payableAccount->account_id,
                    'currency_code' => $baseCode,
                    'debit' => $baseDiff < 0 ? $absDiff : 0.0,
                    'credit' => $baseDiff > 0 ? $absDiff : 0.0,
                    'narration' => "AP FX adjustment for {$bill->bill_no}{$refSuffix}",
                ];

            $lines = $baseDiff > 0 ? [$fxLine, $payableLine] : [$payableLine, $fxLine];

            return $this->postJournal([
                'journal_date' => $info['journalDate'],
                'branch_id' => $info['branchId'],
                'source_type' => 'SUPPLIER_BILL',
                'source_id' => (int) $bill->bill_id,
                'narration' => "Supplier bill FX adjustment {$bill->bill_no}{$refSuffix}",
            ], $lines, $bill->created_by);
        }

        $inventoryAccount = $this->mappingService->account('PURCHASE', 'INVENTORY');

        if ($info['mode'] === 'FULL') {
            $billForeign = $info['billForeign'];
            $billBase = $info['billBase'];
            $useForeign = ($billCurrency !== $baseCode)
                && abs(round($billForeign * $billRate, 3) - $billBase) < 0.0005;

            if ($useForeign) {
                $lines = [
                    [
                        'account_id' => $inventoryAccount->account_id,
                        'currency_code' => $billCurrency,
                        'exchange_rate' => $billRate,
                        'foreign_debit' => $billForeign,
                        'foreign_credit' => 0.0,
                        'debit' => $billBase,
                        'credit' => 0.0,
                        'narration' => "Supplier bill inventory {$bill->bill_no}{$refSuffix}",
                    ],
                    [
                        'account_id' => $payableAccount->account_id,
                        'currency_code' => $billCurrency,
                        'exchange_rate' => $billRate,
                        'foreign_debit' => 0.0,
                        'foreign_credit' => $billForeign,
                        'debit' => 0.0,
                        'credit' => $billBase,
                        'narration' => "Payable for supplier bill {$bill->bill_no}{$refSuffix}",
                    ],
                ];
            } else {
                $lines = [
                    [
                        'account_id' => $inventoryAccount->account_id,
                        'currency_code' => $baseCode,
                        'debit' => $billBase,
                        'credit' => 0.0,
                        'narration' => "Supplier bill inventory {$bill->bill_no}{$refSuffix}",
                    ],
                    [
                        'account_id' => $payableAccount->account_id,
                        'currency_code' => $baseCode,
                        'debit' => 0.0,
                        'credit' => $billBase,
                        'narration' => "Payable for supplier bill {$bill->bill_no}{$refSuffix}",
                    ],
                ];
            }

            return $this->postJournal([
                'journal_date' => $info['journalDate'],
                'branch_id' => $info['branchId'],
                'source_type' => 'SUPPLIER_BILL',
                'source_id' => (int) $bill->bill_id,
                'narration' => "Supplier bill {$bill->bill_no}{$refSuffix}",
            ], $lines, $bill->created_by);
        }

        // AMOUNT_DIFF (GRN-linked bill where foreign amount or currency differs from GRN accrual)
        $baseDiff = $info['baseDiff'];
        $absBase = round(abs($baseDiff), 3);
        $absForeignDiff = round(abs($info['foreignDiff']), 3);
        $useForeignDiff = ($billCurrency === $info['grnCurrency'])
            && ($billCurrency !== $baseCode)
            && abs($billRate - $info['grnRate']) < 0.000001
            && $absForeignDiff >= 0.0005
            && abs(round($absForeignDiff * $billRate, 3) - $absBase) < 0.0005;

        if ($baseDiff > 0) {
            $lines = $useForeignDiff
                ? [
                    [
                        'account_id' => $inventoryAccount->account_id,
                        'currency_code' => $billCurrency,
                        'exchange_rate' => $billRate,
                        'foreign_debit' => $absForeignDiff,
                        'foreign_credit' => 0.0,
                        'debit' => $absBase,
                        'credit' => 0.0,
                        'narration' => "Bill variance vs GRN ({$bill->bill_no}{$refSuffix})",
                    ],
                    [
                        'account_id' => $payableAccount->account_id,
                        'currency_code' => $billCurrency,
                        'exchange_rate' => $billRate,
                        'foreign_debit' => 0.0,
                        'foreign_credit' => $absForeignDiff,
                        'debit' => 0.0,
                        'credit' => $absBase,
                        'narration' => "AP bill variance ({$bill->bill_no}{$refSuffix})",
                    ],
                ]
                : [
                    [
                        'account_id' => $inventoryAccount->account_id,
                        'currency_code' => $baseCode,
                        'debit' => $absBase,
                        'credit' => 0.0,
                        'narration' => "Bill variance vs GRN ({$bill->bill_no}{$refSuffix})",
                    ],
                    [
                        'account_id' => $payableAccount->account_id,
                        'currency_code' => $baseCode,
                        'debit' => 0.0,
                        'credit' => $absBase,
                        'narration' => "AP bill variance ({$bill->bill_no}{$refSuffix})",
                    ],
                ];
        } else {
            $lines = $useForeignDiff
                ? [
                    [
                        'account_id' => $payableAccount->account_id,
                        'currency_code' => $billCurrency,
                        'exchange_rate' => $billRate,
                        'foreign_debit' => $absForeignDiff,
                        'foreign_credit' => 0.0,
                        'debit' => $absBase,
                        'credit' => 0.0,
                        'narration' => "AP bill variance reduction ({$bill->bill_no}{$refSuffix})",
                    ],
                    [
                        'account_id' => $inventoryAccount->account_id,
                        'currency_code' => $billCurrency,
                        'exchange_rate' => $billRate,
                        'foreign_debit' => 0.0,
                        'foreign_credit' => $absForeignDiff,
                        'debit' => 0.0,
                        'credit' => $absBase,
                        'narration' => "Inventory bill variance reduction ({$bill->bill_no}{$refSuffix})",
                    ],
                ]
                : [
                    [
                        'account_id' => $payableAccount->account_id,
                        'currency_code' => $baseCode,
                        'debit' => $absBase,
                        'credit' => 0.0,
                        'narration' => "AP bill variance reduction ({$bill->bill_no}{$refSuffix})",
                    ],
                    [
                        'account_id' => $inventoryAccount->account_id,
                        'currency_code' => $baseCode,
                        'debit' => 0.0,
                        'credit' => $absBase,
                        'narration' => "Inventory bill variance reduction ({$bill->bill_no}{$refSuffix})",
                    ],
                ];
        }

        return $this->postJournal([
            'journal_date' => $info['journalDate'],
            'branch_id' => $info['branchId'],
            'source_type' => 'SUPPLIER_BILL',
            'source_id' => (int) $bill->bill_id,
            'narration' => "Supplier bill variance {$bill->bill_no}{$refSuffix}",
        ], $lines, $bill->created_by);
    }

    /**
     * Reverse the GL journal for a voided or edited Supplier Bill.
     */
    public function reverseSupplierBill(SupplierBill $bill, string $reason, ?int $userId): ?JournalEntry
    {
        return $this->reverseBySource('SUPPLIER_BILL', (int) $bill->bill_id, $reason, $userId, now()->toDateString());
    }

    /**
     * Auto-create or adjust the linked Supplier Bill from a posted GRN (idempotent; max one active bill per GRN).
     *
     * @return array{action: 'created'|'adjusted'|'voided'|'existing', bill: SupplierBill}|null
     */
    public function syncAutoSupplierBillForGrn(GoodsReceiptNote $grn, ?int $userId = null, ?string $adjustmentReason = null): ?array
    {
        $grn->loadMissing(['purchaseOrder.supplier', 'purchaseOrder.warehouse', 'warehouse', 'items.poItem']);

        $val = $this->resolveGrnValuation($grn);
        if ($val === null) {
            if ($adjustmentReason !== null) {
                $voided = $this->voidBillsForGrn((int) $grn->grn_id, (string) $grn->grn_number, $adjustmentReason, $userId);
                if (! empty($voided)) {
                    return ['action' => 'voided', 'bill' => $voided[0]];
                }
            }

            return null;
        }

        $po = $grn->purchaseOrder;
        $supplier = $po?->supplier;
        if (! $supplier) {
            throw new DomainException("Missing supplier on Purchase Order for GRN {$grn->grn_number}.");
        }

        $branchId = (int) ($val['branchId']
            ?: $grn->warehouse?->branch_id
            ?: $po?->warehouse?->branch_id
            ?: Branch::value('branch_id')
            ?: 1);

        $billDate = $val['journalDate'];
        $terms = max(0, (int) ($supplier->payment_terms_days ?? 0));
        $dueDate = Carbon::parse($billDate)->addDays($terms)->toDateString();
        $currency = $val['poCurrency'];
        $rate = round((float) $val['rate'], 6);
        $foreignAmount = round((float) $val['foreignTotal'], 3);
        $baseAmount = round((float) $val['baseTotal'], 3);
        $actorId = $userId ?? $grn->received_by;

        return DB::transaction(function () use (
            $grn,
            $po,
            $supplier,
            $branchId,
            $billDate,
            $dueDate,
            $currency,
            $rate,
            $foreignAmount,
            $baseAmount,
            $adjustmentReason,
            $actorId
        ) {
            $existing = SupplierBill::where('grn_id', $grn->grn_id)
                ->where('status', '!=', 'VOID')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $unchanged = abs((float) $existing->foreign_amount - $foreignAmount) < 0.0005
                    && abs((float) $existing->base_amount - $baseAmount) < 0.0005
                    && strtoupper((string) $existing->currency_code) === $currency
                    && abs((float) $existing->exchange_rate - $rate) < 0.000001
                    && (int) $existing->branch_id === $branchId
                    && (int) $existing->supplier_id === (int) $supplier->supplier_id;

                if ($unchanged) {
                    return ['action' => 'existing', 'bill' => $existing];
                }

                if (! $existing->isEditable() || $existing->hasActiveDebitNotes()) {
                    throw new DomainException("Cannot adjust linked supplier bill {$existing->bill_no} because payments or debit notes already exist.");
                }

                $this->guard(
                    fn () => $this->reverseSupplierBill($existing, $adjustmentReason ?: "GRN {$grn->grn_number} updated", $actorId),
                    [
                        'event' => 'supplier_bill_grn_reverse',
                        'record_table' => 'supplier_bills',
                        'record_id' => (int) $existing->bill_id,
                        'bill_no' => $existing->bill_no,
                    ]
                );

                $existing->update([
                    'supplier_id' => (int) $supplier->supplier_id,
                    'po_id' => $grn->po_id,
                    'branch_id' => $branchId,
                    'bill_date' => $billDate,
                    'due_date' => $dueDate,
                    'currency_code' => $currency,
                    'exchange_rate' => $rate,
                    'foreign_amount' => $foreignAmount,
                    'base_amount' => $baseAmount,
                ]);

                $freshBill = $existing->fresh();
                $this->guard(
                    fn () => $this->postSupplierBill($freshBill),
                    [
                        'event' => 'supplier_bill_grn_adjust',
                        'record_table' => 'supplier_bills',
                        'record_id' => (int) $freshBill->bill_id,
                        'bill_no' => $freshBill->bill_no,
                    ]
                );

                return ['action' => 'adjusted', 'bill' => $freshBill->fresh()];
            }

            $billNo = app(DocumentSequenceService::class)->generateNumber($branchId, 'SB');

            $bill = SupplierBill::create([
                'bill_no' => $billNo,
                'supplier_bill_ref' => (string) $grn->grn_number,
                'supplier_id' => (int) $supplier->supplier_id,
                'po_id' => $grn->po_id,
                'grn_id' => (int) $grn->grn_id,
                'branch_id' => $branchId,
                'bill_date' => $billDate,
                'due_date' => $dueDate,
                'currency_code' => $currency,
                'exchange_rate' => $rate,
                'foreign_amount' => $foreignAmount,
                'base_amount' => $baseAmount,
                'paid_amount' => 0.0,
                'debited_amount' => 0.0,
                'paid_foreign_amount' => 0.0,
                'status' => 'OPEN',
                'notes' => "Auto-created from GRN {$grn->grn_number}" . ($po ? " (PO {$po->po_number})" : ''),
                'created_by' => $actorId,
            ]);

            $this->guard(
                fn () => $this->postSupplierBill($bill),
                [
                    'event' => 'supplier_bill_auto_post',
                    'record_table' => 'supplier_bills',
                    'record_id' => (int) $bill->bill_id,
                    'bill_no' => $bill->bill_no,
                ]
            );

            return ['action' => 'created', 'bill' => $bill->fresh()];
        });
    }

    /**
     * Void active supplier bills linked to a deleted or zeroed GRN and reverse their bill journals.
     *
     * @return array<int, SupplierBill>
     */
    public function voidBillsForGrn(int $grnId, string $grnNumber, string $reason, ?int $userId = null): array
    {
        $bills = SupplierBill::where('grn_id', $grnId)
            ->where('status', '!=', 'VOID')
            ->get();

        $voided = [];

        foreach ($bills as $bill) {
            if ($bill->hasActivePayments() || $bill->hasActiveDebitNotes()) {
                throw new DomainException("Cannot void linked bill {$bill->bill_no} for GRN {$grnNumber} because active payments or debit notes exist.");
            }

            $bill->update([
                'status' => 'VOID',
                'void_reason' => $reason,
                'notes' => trim(($bill->notes ? $bill->notes . "\n" : '') . "Voided automatically: {$reason}"),
            ]);

            $fresh = $bill->fresh();
            $this->guard(
                fn () => $this->reverseSupplierBill($fresh, $reason, $userId),
                [
                    'event' => 'supplier_bill_grn_void',
                    'record_table' => 'supplier_bills',
                    'record_id' => (int) $fresh->bill_id,
                    'bill_no' => $fresh->bill_no,
                ]
            );

            $voided[] = $fresh;
        }

        return $voided;
    }

    /**
     * Post a Supplier Payment (AP settlement, Cash/Bank credit, and realized FX gain/loss) to the GL.
     *
     * @param  array{source_type?: string, credit_account_id?: int|null, payee_name?: string|null, reference_no?: string|null, cheque_no?: string|null, cheque_date?: string|null, narration?: string|null}  $options
     */
    public function postSupplierPayment(SupplierPayment $payment, array $options = []): ?JournalEntry
    {
        if ($payment->status === 'VOID') {
            return null;
        }

        $payment->loadMissing(['bill', 'supplier', 'branch']);

        $settledBase = round((float) $payment->settled_base_amount, 3);
        $basePaid = round((float) $payment->base_amount, 3);
        $foreignPaid = round((float) $payment->foreign_amount, 3);

        if ($settledBase < 0.0005 && $basePaid < 0.0005) {
            return null;
        }

        $bill = $payment->bill;
        $baseCode = $this->currencyService->getBaseCurrencyCode();
        $currency = strtoupper(trim((string) ($payment->currency_code ?: $bill?->currency_code ?: $baseCode))) ?: $baseCode;
        $isForeign = ($currency !== $baseCode);

        $settlementRate = $isForeign ? round((float) $payment->exchange_rate, 6) : 1.0;
        $billRate = $isForeign
            ? round((float) ($bill?->exchange_rate ?: $settlementRate), 6)
            : 1.0;
        if ($billRate <= 0) {
            $billRate = $settlementRate;
        }

        $payableAccount = $this->mappingService->account('PURCHASE', 'PAYABLE');
        $method = strtoupper(trim((string) ($payment->method ?: 'CASH')));
        $creditKey = $method === 'CASH' ? 'CASH' : 'BANK';
        $creditAccount = ! empty($options['credit_account_id'])
            ? ChartOfAccount::findOrFail((int) $options['credit_account_id'])
            : $this->mappingService->account('PURCHASE', $creditKey);

        $billLabel = $bill?->bill_no ?: "Bill #{$payment->bill_id}";
        $refSuffix = $payment->reference ? " ({$payment->reference})" : '';
        $journalDate = $payment->payment_date ? $payment->payment_date->toDateString() : now()->toDateString();

        $payableLine = $isForeign
            ? [
                'account_id' => $payableAccount->account_id,
                'supplier_id' => (int) $payment->supplier_id,
                'currency_code' => $currency,
                'exchange_rate' => $billRate,
                'foreign_debit' => $foreignPaid,
                'foreign_credit' => 0.0,
                'debit' => $settledBase,
                'credit' => 0.0,
                'narration' => "Settle payable {$billLabel} via {$payment->payment_no}{$refSuffix}",
            ]
            : [
                'account_id' => $payableAccount->account_id,
                'supplier_id' => (int) $payment->supplier_id,
                'currency_code' => $baseCode,
                'debit' => $settledBase,
                'credit' => 0.0,
                'narration' => "Settle payable {$billLabel} via {$payment->payment_no}{$refSuffix}",
            ];

        $creditLine = $isForeign
            ? [
                'account_id' => $creditAccount->account_id,
                'currency_code' => $currency,
                'exchange_rate' => $settlementRate,
                'foreign_debit' => 0.0,
                'foreign_credit' => $foreignPaid,
                'debit' => 0.0,
                'credit' => $basePaid,
                'narration' => "{$method} payment {$payment->payment_no}{$refSuffix}",
            ]
            : [
                'account_id' => $creditAccount->account_id,
                'currency_code' => $baseCode,
                'debit' => 0.0,
                'credit' => $basePaid,
                'narration' => "{$method} payment {$payment->payment_no}{$refSuffix}",
            ];

        $lines = [$payableLine, $creditLine];

        $fxDiff = round($settledBase - $basePaid, 3);
        if (abs($fxDiff) >= 0.0005) {
            $fxLine = app(ExchangeGainLossService::class)->realizedLine(
                $fxDiff,
                "FX on supplier payment {$payment->payment_no} ({$billLabel})"
            );
            if ($fxLine !== null) {
                $lines[] = $fxLine;
            }
        }

        $sourceType = ! empty($options['source_type']) ? strtoupper(trim((string) $options['source_type'])) : 'SUPPLIER_PAYMENT';
        $defaultNarration = "Supplier payment {$payment->payment_no} for {$billLabel}{$refSuffix}";
        $header = [
            'journal_date' => $journalDate,
            'branch_id' => $payment->branch_id ?: $bill?->branch_id,
            'source_type' => $sourceType,
            'source_id' => (int) $payment->payment_id,
            'narration' => ! empty($options['narration']) ? trim((string) $options['narration']) : $defaultNarration,
        ];

        if (! empty($options['payee_name'])) {
            $header['payee_name'] = (string) $options['payee_name'];
        }
        if (! empty($options['reference_no'])) {
            $header['reference_no'] = (string) $options['reference_no'];
        }
        if (! empty($options['cheque_no'])) {
            $header['cheque_no'] = (string) $options['cheque_no'];
            $header['cheque_date'] = ! empty($options['cheque_date']) ? (string) $options['cheque_date'] : null;
        }

        return $this->postJournal($header, $lines, $payment->paid_by);
    }

    /**
     * Reverse the GL journal for a voided Supplier Payment.
     */
    public function reverseSupplierPayment(SupplierPayment $payment, string $reason, ?int $userId): ?JournalEntry
    {
        return $this->reverseBySource('SUPPLIER_PAYMENT', (int) $payment->payment_id, $reason, $userId, now()->toDateString());
    }

    /**
     * Create and post a journal entry idempotently by source_type and source_id.
     */
    private function postJournal(array $header, array $lines, ?int $userId): JournalEntry
    {
        if (! empty($header['source_type']) && ! empty($header['source_id'])) {
            $existing = JournalEntry::where('source_type', $header['source_type'])
                ->where('source_id', $header['source_id'])
                ->where('status', 'POSTED')
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        $draft = $this->journalService->createDraft($header, $lines, $userId);

        return $this->journalService->post($draft, $userId);
    }

    /**
     * Build Sales and Output VAT credit lines per VAT rate group, applying <= 0.010 OMR rounding adjustment
     * to the largest sales group so total credits match the expected grand_total.
     *
     * @throws DomainException
     */
    protected function buildSalesAndVatCreditLines(
        array $groups,
        string $module,
        string $journalDate,
        float $expectedTotal,
        string $docLabel,
        bool $forceZeroRated = false
    ): array {
        $activeGroups = [];
        foreach ($groups as $key => $group) {
            $net = round((float) $group['net'], 3);
            $vat = $forceZeroRated ? 0.0 : round((float) $group['vat'], 3);

            if ($net < 0.0005 && $vat < 0.0005) {
                continue;
            }

            $activeGroups[$key] = [
                'rate' => (float) $group['rate'],
                'net' => $net,
                'vat' => $vat,
            ];
        }

        if (empty($activeGroups)) {
            throw new DomainException("Cannot build sales journal lines for {$docLabel}: no positive revenue lines.");
        }

        $sumCredits = round(array_sum(array_map(
            fn ($g) => $g['net'] + $g['vat'],
            $activeGroups
        )), 3);

        $diff = round($expectedTotal - $sumCredits, 3);
        if (abs($diff) >= 0.0005) {
            if (abs($diff) > 0.010) {
                throw new DomainException("{$docLabel} credit total ({$sumCredits}) does not match grand total ({$expectedTotal}).");
            }

            $largestKey = null;
            $largestNet = -1.0;
            foreach ($activeGroups as $key => $group) {
                if ($group['net'] > $largestNet) {
                    $largestNet = $group['net'];
                    $largestKey = $key;
                }
            }

            if ($largestKey === null) {
                throw new DomainException("No sales group available to absorb rounding difference for {$docLabel}.");
            }

            $activeGroups[$largestKey]['net'] = round($activeGroups[$largestKey]['net'] + $diff, 3);
        }

        $salesAccount = $this->mappingService->account($module, 'SALES');
        $baseCode = $this->currencyService->getBaseCurrencyCode();
        $vatResolver = app(VatAccountResolver::class);
        $creditLines = [];

        foreach ($activeGroups as $group) {
            $taxRate = $this->taxPostingService->resolveTaxRate($group['rate'], $journalDate);
            $hasPositiveVat = ! $forceZeroRated && $group['vat'] >= 0.0005;
            $vatAccount = $hasPositiveVat
                ? $vatResolver->output($taxRate)
                : null;

            if ($hasPositiveVat && $vatAccount === null) {
                $rateLabel = rtrim(rtrim(number_format((float) $group['rate'], 3, '.', ''), '0'), '.');
                if ($rateLabel === '' || $rateLabel === '-0') {
                    $rateLabel = '0';
                }
                throw new DomainException("No output VAT account mapped for rate {$rateLabel}%");
            }

            if ($vatAccount !== null) {
                if ($group['net'] >= 0.0005) {
                    $creditLines[] = [
                        'account_id' => $salesAccount->account_id,
                        'currency_code' => $baseCode,
                        'debit' => 0.0,
                        'credit' => $group['net'],
                        'narration' => "Sales ({$taxRate->tax_name})",
                    ];
                }

                $creditLines[] = $this->taxPostingService->vatLine(
                    $taxRate,
                    'OUTPUT',
                    $group['net'],
                    $group['vat'],
                    'CREDIT'
                );
            } else {
                $netPlusVat = $forceZeroRated
                    ? $group['net']
                    : round($group['net'] + $group['vat'], 3);

                $creditLines[] = $this->taxPostingService->zeroRatedLine(
                    $taxRate,
                    'OUTPUT',
                    $salesAccount->account_id,
                    $netPlusVat,
                    'CREDIT',
                    "Sales ({$taxRate->tax_name})"
                );
            }
        }

        return $creditLines;
    }
}
