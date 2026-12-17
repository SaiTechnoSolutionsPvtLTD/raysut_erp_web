<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierDebitNote;
use App\Models\SupplierPayment;
use App\Models\User;
use Carbon\Carbon;
use DateTimeInterface;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ApLedgerService
{
    public const UNLINKED_VOUCHER_TYPES = ['CASH_PAYMENT', 'BANK_PAYMENT', 'PETTY_CASH'];

    public function __construct(
        protected ArLedgerService $arLedgerService
    ) {}

    /**
     * Reuse the central branch-visibility resolver used across Finance reports.
     *
     * @return array<int, int>|null Null means unrestricted HQ view across all branches.
     */
    public function resolveAccessibleBranchIds(?User $user = null, ?int $branchFilter = null): ?array
    {
        return $this->arLedgerService->resolveAccessibleBranchIds($user, $branchFilter);
    }

    /**
     * Outstanding AP balance in OMR from posted supplier bills (excludes VOID and DRAFT).
     */
    public function supplierBalance(int $supplierId, ?array $branchIds = null): float
    {
        if ($branchIds === []) {
            return 0.0;
        }

        $query = SupplierBill::query()
            ->where('supplier_id', $supplierId)
            ->whereNotIn('status', ['VOID', 'DRAFT']);

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        $balance = round((float) $query->selectRaw('COALESCE(SUM(base_amount - paid_amount - COALESCE(debited_amount, 0)), 0) as balance')->value('balance'), 3);
        $balance = round($balance + $this->unlinkedVoucherNetBalance($supplierId, $branchIds), 3);

        return abs($balance) < 0.0005 ? 0.0 : $balance;
    }

    /**
     * Record a SupplierPayment against an open SupplierBill and update paid totals/status atomically.
     */
    public function recordBillPayment(SupplierBill $bill, array $data, int $userId, ?int $fallbackBranchId = null): SupplierPayment
    {
        $sequenceService = app(DocumentSequenceService::class);
        $currencyService = app(CurrencyService::class);
        $gainLossService = app(ExchangeGainLossService::class);

        $baseCode = $currencyService->getBaseCurrencyCode();
        $billCurrency = strtoupper(trim((string) ($bill->currency_code ?: $baseCode))) ?: $baseCode;
        $isForeign = ($billCurrency !== $baseCode);
        $payForeign = round((float) $data['foreign_amount'], 3);
        $settlementRate = $isForeign ? round((float) ($data['exchange_rate'] ?? $bill->exchange_rate ?? 1), 6) : 1.0;

        return DB::transaction(function () use (
            $bill,
            $billCurrency,
            $isForeign,
            $payForeign,
            $settlementRate,
            $data,
            $sequenceService,
            $gainLossService,
            $userId,
            $fallbackBranchId
        ) {
            $lockedBill = SupplierBill::lockForUpdate()->findOrFail($bill->bill_id);

            if (! in_array($lockedBill->status, ['OPEN', 'PARTIALLY_PAID'], true)) {
                throw new DomainException("Supplier bill {$lockedBill->bill_no} is {$lockedBill->status} and cannot accept payments.");
            }

            $remForeign = $lockedBill->foreign_balance_amount;
            $remBase = $lockedBill->balance_amount;

            if ($payForeign > $remForeign + 0.0005) {
                $maxFmt = number_format($remForeign, 3);
                throw new DomainException("Overpayment blocked: remaining balance is {$maxFmt} {$billCurrency}.");
            }

            $billRate = $isForeign ? round((float) $lockedBill->exchange_rate, 6) : 1.0;
            if ($billRate <= 0) {
                $billRate = $settlementRate;
            }

            $basePaid = $isForeign ? round($payForeign * $settlementRate, 3) : $payForeign;
            $isFinal = abs($payForeign - $remForeign) < 0.0005;

            $debitedBase = round((float) ($lockedBill->debited_amount ?? 0), 3);
            $maxSettleableBase = max(0.0, round((float) $lockedBill->base_amount - $debitedBase, 3));

            if ($isFinal) {
                $settledBase = $remBase;
                $newPaidForeign = round((float) $lockedBill->foreign_amount, 3);
                $newPaidBase = $maxSettleableBase;
                $newStatus = 'PAID';
            } else {
                $realized = $isForeign
                    ? $gainLossService->realized('PAYABLE', $billCurrency, $payForeign, $billRate, $settlementRate)
                    : ['original_base' => $payForeign];
                $settledBase = min($remBase, round((float) $realized['original_base'], 3));
                $newPaidForeign = min(
                    round((float) $lockedBill->foreign_amount, 3),
                    round((float) $lockedBill->paid_foreign_amount + $payForeign, 3)
                );
                $newPaidBase = min(
                    $maxSettleableBase,
                    round((float) $lockedBill->paid_amount + $settledBase, 3)
                );
                $newStatus = round((float) $lockedBill->base_amount - $newPaidBase - $debitedBase, 3) < 0.0005
                    ? 'PAID'
                    : 'PARTIALLY_PAID';
            }

            $fxGainLoss = round($settledBase - $basePaid, 3);
            if (abs($fxGainLoss) < 0.0005) {
                $fxGainLoss = 0.0;
            }

            $seqBranchId = (int) ($lockedBill->branch_id ?: $fallbackBranchId ?: 1);
            $paymentNo = $sequenceService->generateNumber($seqBranchId, 'SP');

            $payment = SupplierPayment::create([
                'payment_no' => $paymentNo,
                'bill_id' => (int) $lockedBill->bill_id,
                'supplier_id' => (int) $lockedBill->supplier_id,
                'branch_id' => $lockedBill->branch_id,
                'payment_date' => $data['payment_date'],
                'method' => $data['method'],
                'currency_code' => $billCurrency,
                'foreign_amount' => $payForeign,
                'exchange_rate' => $settlementRate,
                'base_amount' => $basePaid,
                'settled_base_amount' => $settledBase,
                'fx_gain_loss' => $fxGainLoss,
                'reference' => trim((string) ($data['reference'] ?? '')) !== ''
                    ? trim((string) $data['reference'])
                    : null,
                'notes' => trim((string) ($data['notes'] ?? '')) !== ''
                    ? trim((string) $data['notes'])
                    : null,
                'status' => 'POSTED',
                'paid_by' => $userId,
            ]);

            $lockedBill->update([
                'paid_foreign_amount' => $newPaidForeign,
                'paid_amount' => $newPaidBase,
                'status' => $newStatus,
            ]);

            return $payment;
        });
    }

    /**
     * Void a posted SupplierPayment and restore paid totals/status on its SupplierBill atomically.
     */
    public function voidBillPayment(SupplierPayment $payment, string $reason): SupplierPayment
    {
        return DB::transaction(function () use ($payment, $reason) {
            $freshPayment = SupplierPayment::lockForUpdate()->findOrFail($payment->payment_id);
            if ($freshPayment->status === 'VOID') {
                throw new DomainException('This payment has already been voided.');
            }

            $freshBill = SupplierBill::lockForUpdate()->findOrFail($freshPayment->bill_id);

            $freshPayment->update([
                'status' => 'VOID',
                'void_reason' => $reason,
            ]);

            $newPaidForeign = max(0.0, round((float) $freshBill->paid_foreign_amount - (float) $freshPayment->foreign_amount, 3));
            $newPaidBase = max(0.0, round((float) $freshBill->paid_amount - (float) $freshPayment->settled_base_amount, 3));

            if ($newPaidForeign < 0.0005) {
                $newPaidForeign = 0.0;
            }
            if ($newPaidBase < 0.0005) {
                $newPaidBase = 0.0;
            }

            $debitedBase = round((float) ($freshBill->debited_amount ?? 0), 3);
            $settledBaseAfterVoid = round($newPaidBase + $debitedBase, 3);
            $newStatus = $freshBill->status;
            if ($freshBill->status !== 'VOID') {
                if ($settledBaseAfterVoid < 0.0005 && $newPaidForeign < 0.0005) {
                    $newStatus = 'OPEN';
                } elseif (round((float) $freshBill->base_amount - $settledBaseAfterVoid, 3) < 0.0005) {
                    $newStatus = 'PAID';
                } else {
                    $newStatus = 'PARTIALLY_PAID';
                }
            }

            $freshBill->update([
                'paid_foreign_amount' => $newPaidForeign,
                'paid_amount' => $newPaidBase,
                'status' => $newStatus,
            ]);

            return $freshPayment->fresh();
        });
    }

    /**
     * Resolve AP control account IDs (PURCHASE / PAYABLE mapping or canonical 2110).
     *
     * @return array<int, int>
     */
    public function payableControlAccountIds(): array
    {
        $ids = app(AccountMappingService::class)->accountIdsForKeys(['PAYABLE']);
        if (empty($ids)) {
            $ids = ChartOfAccount::where('account_code', '2110')->pluck('account_id')->map(fn ($id) => (int) $id)->all();
        }

        return $ids;
    }

    /**
     * Base query for supplier-linked AP control journal lines posted through unlinked Payment Vouchers
     * (and their reversals) that are not backed by a SupplierPayment row.
     */
    public function unlinkedVoucherLinesQuery(
        ?int $supplierId = null,
        ?array $branchIds = null,
        string|DateTimeInterface|null $asOf = null
    ): ?Builder {
        if ($branchIds === []) {
            return null;
        }

        $apIds = $this->payableControlAccountIds();
        if (empty($apIds)) {
            return null;
        }

        $query = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->leftJoin('branches as br', 'br.branch_id', '=', 'je.branch_id')
            ->whereNotNull('jl.supplier_id')
            ->whereIn('jl.account_id', $apIds)
            ->whereIn('je.status', ['POSTED', 'REVERSED'])
            ->where(function (Builder $q) {
                $q->where(function (Builder $sub) {
                    $sub->whereIn('je.source_type', self::UNLINKED_VOUCHER_TYPES)
                        ->whereNull('je.source_id');
                })->orWhere(function (Builder $sub) {
                    $sub->where('je.source_type', 'REVERSAL')
                        ->whereExists(function (Builder $ex) {
                            $ex->selectRaw('1')
                                ->from('journal_entries as orig')
                                ->whereColumn('orig.journal_id', 'je.reversed_of_journal_id')
                                ->whereIn('orig.source_type', self::UNLINKED_VOUCHER_TYPES)
                                ->whereNull('orig.source_id');
                        });
                });
            });

        if ($supplierId !== null) {
            $query->where('jl.supplier_id', $supplierId);
        }

        if ($branchIds !== null) {
            $query->whereIn('je.branch_id', $branchIds);
        }

        if ($asOf !== null) {
            $query->whereDate('je.journal_date', '<=', Carbon::parse($asOf)->toDateString());
        }

        return $query;
    }

    /**
     * Net AP balance delta (credit - debit) from unlinked supplier payment vouchers and reversals.
     */
    public function unlinkedVoucherNetBalance(
        ?int $supplierId = null,
        ?array $branchIds = null,
        string|DateTimeInterface|null $asOf = null
    ): float {
        $query = $this->unlinkedVoucherLinesQuery($supplierId, $branchIds, $asOf);
        if ($query === null) {
            return 0.0;
        }

        $net = round((float) $query->selectRaw('COALESCE(SUM(jl.credit - jl.debit), 0) as bal')->value('bal'), 3);

        return abs($net) < 0.0005 ? 0.0 : $net;
    }

    /**
     * Unpaid posted supplier bills (not VOID/DRAFT, remaining OMR balance > 0) ordered by due date.
     */
    public function outstandingBills(
        int $supplierId,
        ?array $branchIds = null,
        string|DateTimeInterface|null $asOf = null
    ): Collection {
        if ($branchIds === []) {
            return collect();
        }

        $asOfDate = $asOf ? Carbon::parse($asOf)->startOfDay() : Carbon::today();

        $query = SupplierBill::with(['branch', 'purchaseOrder', 'goodsReceiptNote'])
            ->where('supplier_id', $supplierId)
            ->whereNotIn('status', ['VOID', 'DRAFT'])
            ->whereRaw('(base_amount - paid_amount - COALESCE(debited_amount, 0)) > 0.0005')
            ->orderBy('due_date')
            ->orderBy('bill_date')
            ->orderBy('bill_id');

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        return $query->get()->map(function (SupplierBill $bill) use ($asOfDate) {
            $dueDate = $bill->due_date
                ? Carbon::parse($bill->due_date)->startOfDay()
                : Carbon::parse($bill->bill_date)->startOfDay();

            $daysOverdue = max(0, (int) $dueDate->diffInDays($asOfDate, false));
            $baseAmount = round((float) $bill->base_amount, 3);
            $paidAmount = round((float) $bill->paid_amount, 3);
            $debitedAmount = round((float) ($bill->debited_amount ?? 0), 3);
            $balance = max(0.0, round($baseAmount - $paidAmount - $debitedAmount, 3));

            $foreignAmount = round((float) $bill->foreign_amount, 3);
            $paidForeign = round((float) $bill->paid_foreign_amount, 3);
            $foreignBalance = $bill->foreign_balance_amount;

            return [
                'bill_id' => $bill->bill_id,
                'bill_no' => $bill->bill_no,
                'supplier_bill_ref' => $bill->supplier_bill_ref,
                'po_number' => $bill->purchaseOrder?->po_number,
                'grn_number' => $bill->goodsReceiptNote?->grn_number,
                'branch_id' => $bill->branch_id,
                'branch_name' => $bill->branch?->branch_name ?? '—',
                'bill_date' => $bill->bill_date?->format('Y-m-d') ?? '',
                'due_date' => $dueDate->format('Y-m-d'),
                'days_overdue' => $daysOverdue,
                'currency_code' => strtoupper((string) ($bill->currency_code ?: 'OMR')),
                'exchange_rate' => round((float) ($bill->exchange_rate ?: 1), 6),
                'foreign_amount' => $foreignAmount,
                'paid_foreign_amount' => $paidForeign,
                'foreign_balance' => $foreignBalance,
                'base_amount' => $baseAmount,
                'paid_amount' => $paidAmount,
                'debited_amount' => $debitedAmount,
                'balance' => $balance,
                'status' => $bill->status,
            ];
        });
    }

    /**
     * Chronological supplier statement of bills and posted payments with running payable balance.
     * Both foreign currency figures and OMR equivalents are included per row.
     *
     * @return array{rows: Collection, opening_balance: float, total_debit: float, total_credit: float, closing_balance: float}
     */
    public function statement(int $supplierId, ?array $branchIds = null): array
    {
        if ($branchIds === []) {
            return [
                'rows' => collect(),
                'opening_balance' => 0.0,
                'total_debit' => 0.0,
                'total_credit' => 0.0,
                'closing_balance' => 0.0,
            ];
        }

        $billsQuery = SupplierBill::with(['branch', 'purchaseOrder'])
            ->where('supplier_id', $supplierId)
            ->whereNotIn('status', ['VOID', 'DRAFT']);

        $paymentsQuery = SupplierPayment::with(['branch', 'bill'])
            ->where('supplier_id', $supplierId)
            ->where('status', 'POSTED');

        $debitNotesQuery = SupplierDebitNote::with(['bill.branch'])
            ->where('supplier_id', $supplierId)
            ->where('status', 'POSTED');

        if ($branchIds !== null) {
            $billsQuery->whereIn('branch_id', $branchIds);
            $paymentsQuery->whereIn('branch_id', $branchIds);
            $debitNotesQuery->whereHas('bill', fn ($q) => $q->whereIn('branch_id', $branchIds));
        }

        $entries = collect();

        foreach ($billsQuery->get() as $bill) {
            $base = round((float) $bill->base_amount, 3);
            $foreign = round((float) $bill->foreign_amount, 3);
            $refParts = ['Supplier Bill'];
            if ($bill->supplier_bill_ref) {
                $refParts[] = 'Ref ' . $bill->supplier_bill_ref;
            }
            if ($bill->purchaseOrder?->po_number) {
                $refParts[] = $bill->purchaseOrder->po_number;
            }

            $entries->push([
                'date' => $bill->bill_date?->format('Y-m-d') ?? '',
                'sort_order' => 1,
                'sort_id' => (int) $bill->bill_id,
                'type' => 'BILL',
                'reference' => $bill->bill_no,
                'description' => implode(' · ', $refParts),
                'branch_name' => $bill->branch?->branch_name ?? '—',
                'currency_code' => strtoupper((string) ($bill->currency_code ?: 'OMR')),
                'exchange_rate' => round((float) ($bill->exchange_rate ?: 1), 6),
                'foreign_amount' => $foreign,
                'cash_base_amount' => 0.0,
                'fx_gain_loss' => 0.0,
                'debit' => 0.0,
                'credit' => $base,
            ]);
        }

        foreach ($paymentsQuery->get() as $pmt) {
            $settledBase = round((float) $pmt->settled_base_amount, 3);
            $foreign = round((float) $pmt->foreign_amount, 3);
            $fxGainLoss = round((float) $pmt->fx_gain_loss, 3);
            $desc = 'Payment · ' . str_replace('_', ' ', (string) $pmt->method);
            if ($pmt->bill?->bill_no) {
                $desc .= ' · ' . $pmt->bill->bill_no;
            }
            if ($pmt->reference) {
                $desc .= ' (' . $pmt->reference . ')';
            }

            $entries->push([
                'date' => $pmt->payment_date?->format('Y-m-d') ?? '',
                'sort_order' => 2,
                'sort_id' => (int) $pmt->payment_id,
                'type' => 'PAYMENT',
                'reference' => $pmt->payment_no,
                'description' => $desc,
                'branch_name' => $pmt->branch?->branch_name ?? '—',
                'currency_code' => strtoupper((string) ($pmt->currency_code ?: 'OMR')),
                'exchange_rate' => round((float) ($pmt->exchange_rate ?: 1), 6),
                'foreign_amount' => $foreign,
                'cash_base_amount' => round((float) $pmt->base_amount, 3),
                'fx_gain_loss' => $fxGainLoss,
                'debit' => $settledBase,
                'credit' => 0.0,
            ]);
        }

        foreach ($debitNotesQuery->get() as $dn) {
            $amt = round((float) $dn->total_amount, 3);
            $billNo = $dn->bill?->bill_no ? " · {$dn->bill->bill_no}" : '';
            $entries->push([
                'date' => $dn->note_date?->format('Y-m-d') ?? '',
                'sort_order' => 3,
                'sort_id' => (int) $dn->note_id,
                'type' => 'DEBIT_NOTE',
                'reference' => $dn->note_no,
                'description' => "Debit Note{$billNo}: {$dn->reason}",
                'branch_name' => $dn->bill?->branch?->branch_name ?? '—',
                'currency_code' => 'OMR',
                'exchange_rate' => 1.0,
                'foreign_amount' => $amt,
                'cash_base_amount' => $amt,
                'fx_gain_loss' => 0.0,
                'debit' => $amt,
                'credit' => 0.0,
            ]);
        }

        $unlinkedQuery = $this->unlinkedVoucherLinesQuery($supplierId, $branchIds);
        if ($unlinkedQuery !== null) {
            $voucherLines = $unlinkedQuery
                ->select([
                    'jl.journal_line_id',
                    'jl.currency_code',
                    'jl.exchange_rate',
                    'jl.foreign_debit',
                    'jl.foreign_credit',
                    'jl.debit',
                    'jl.credit',
                    'jl.narration as line_narration',
                    'je.journal_date',
                    'je.journal_number',
                    'je.source_type',
                    'je.narration as entry_narration',
                    'br.branch_name',
                ])
                ->get();

            foreach ($voucherLines as $vl) {
                $dr = round((float) $vl->debit, 3);
                $cr = round((float) $vl->credit, 3);
                if ($dr < 0.0005 && $cr < 0.0005) {
                    continue;
                }
                $src = strtoupper((string) ($vl->source_type ?: 'PAYMENT_VOUCHER'));
                $desc = trim((string) ($vl->line_narration ?: $vl->entry_narration ?: '')) ?: "Voucher {$vl->journal_number}";
                $entries->push([
                    'date' => Carbon::parse($vl->journal_date)->format('Y-m-d'),
                    'sort_order' => 4,
                    'sort_id' => (int) $vl->journal_line_id,
                    'type' => $src === 'REVERSAL' ? 'REVERSAL' : 'PAYMENT_VOUCHER',
                    'reference' => $vl->journal_number,
                    'description' => $desc,
                    'branch_name' => $vl->branch_name ?? '—',
                    'currency_code' => strtoupper((string) ($vl->currency_code ?: 'OMR')),
                    'exchange_rate' => round((float) ($vl->exchange_rate ?: 1), 6),
                    'foreign_amount' => round((float) (($vl->foreign_debit ?? 0) > 0 ? $vl->foreign_debit : ($vl->foreign_credit ?? $dr + $cr)), 3),
                    'cash_base_amount' => round($dr + $cr, 3),
                    'fx_gain_loss' => 0.0,
                    'debit' => $dr,
                    'credit' => $cr,
                ]);
            }
        }

        $sorted = $entries->sort(function (array $a, array $b) {
            return [$a['date'], $a['sort_order'], $a['sort_id']]
                <=> [$b['date'], $b['sort_order'], $b['sort_id']];
        })->values();

        $running = 0.0;
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        $rows = $sorted->map(function (array $row) use (&$running, &$totalDebit, &$totalCredit) {
            $running = round($running + $row['credit'] - $row['debit'], 3);
            if (abs($running) < 0.0005) {
                $running = 0.0;
            }
            $totalDebit = round($totalDebit + $row['debit'], 3);
            $totalCredit = round($totalCredit + $row['credit'], 3);
            $row['running_balance'] = $running;

            return $row;
        });

        return [
            'rows' => $rows,
            'opening_balance' => 0.0,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'closing_balance' => $running,
        ];
    }

    /**
     * AP ageing breakdown by supplier in OMR using bill due_date:
     * Current (<= 0 days overdue), 1-30, 31-60, 60+.
     * Excludes VOID and DRAFT bills and nets partial payments.
     *
     * @return array{as_of_date: string, rows: Collection, totals: array<string, float|int>}
     */
    public function ageing(
        string|DateTimeInterface|null $asOf = null,
        ?int $supplierId = null,
        ?array $branchIds = null
    ): array {
        $asOfDate = $asOf ? Carbon::parse($asOf)->startOfDay() : Carbon::today();

        if ($branchIds === []) {
            return [
                'as_of_date' => $asOfDate->format('Y-m-d'),
                'rows' => collect(),
                'totals' => [
                    'current' => 0.0,
                    'days_1_30' => 0.0,
                    'days_31_60' => 0.0,
                    'days_60_plus' => 0.0,
                    'total' => 0.0,
                    'bill_count' => 0,
                    'supplier_count' => 0,
                ],
            ];
        }

        $query = SupplierBill::with('supplier')
            ->whereNotIn('status', ['VOID', 'DRAFT'])
            ->whereRaw('(base_amount - paid_amount - COALESCE(debited_amount, 0)) > 0.0005');

        if ($supplierId !== null) {
            $query->where('supplier_id', $supplierId);
        }

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        $grouped = [];

        foreach ($query->get() as $bill) {
            $balance = round((float) $bill->base_amount - (float) $bill->paid_amount - (float) ($bill->debited_amount ?? 0), 3);
            if ($balance <= 0.0005) {
                continue;
            }

            $dueDate = $bill->due_date
                ? Carbon::parse($bill->due_date)->startOfDay()
                : Carbon::parse($bill->bill_date)->startOfDay();

            $daysOverdue = max(0, (int) $dueDate->diffInDays($asOfDate, false));
            $sid = (int) $bill->supplier_id;

            if (! isset($grouped[$sid])) {
                $grouped[$sid] = [
                    'supplier_id' => $sid,
                    'supplier_code' => $bill->supplier?->supplier_code ?? ('SUP-' . $sid),
                    'supplier_name' => $bill->supplier?->supplier_name ?? 'Unknown Supplier',
                    'currency_code' => strtoupper((string) ($bill->supplier?->currency_code ?: $bill->currency_code ?: 'OMR')),
                    'payment_terms_days' => (int) ($bill->supplier?->payment_terms_days ?? 0),
                    'bill_count' => 0,
                    'current' => 0.0,
                    'days_1_30' => 0.0,
                    'days_31_60' => 0.0,
                    'days_60_plus' => 0.0,
                    'total' => 0.0,
                ];
            }

            if ($daysOverdue <= 0) {
                $grouped[$sid]['current'] = round($grouped[$sid]['current'] + $balance, 3);
            } elseif ($daysOverdue <= 30) {
                $grouped[$sid]['days_1_30'] = round($grouped[$sid]['days_1_30'] + $balance, 3);
            } elseif ($daysOverdue <= 60) {
                $grouped[$sid]['days_31_60'] = round($grouped[$sid]['days_31_60'] + $balance, 3);
            } else {
                $grouped[$sid]['days_60_plus'] = round($grouped[$sid]['days_60_plus'] + $balance, 3);
            }

            $grouped[$sid]['bill_count']++;
            $grouped[$sid]['total'] = round($grouped[$sid]['total'] + $balance, 3);
        }

        // Net unlinked supplier payment vouchers (advance/on-account payments) so AP ageing matches supplierBalance & GL AP
        $unlinkedQuery = $this->unlinkedVoucherLinesQuery($supplierId, $branchIds, $asOfDate);
        if ($unlinkedQuery !== null) {
            $unlinkedBySupplier = $unlinkedQuery
                ->selectRaw('jl.supplier_id, COALESCE(SUM(jl.credit - jl.debit), 0) as net_delta')
                ->groupBy('jl.supplier_id')
                ->get();

            $missingIds = $unlinkedBySupplier
                ->pluck('supplier_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($sid) => ! isset($grouped[$sid]))
                ->values()
                ->all();
            $extraSuppliers = ! empty($missingIds)
                ? Supplier::whereIn('supplier_id', $missingIds)->get()->keyBy('supplier_id')
                : collect();

            foreach ($unlinkedBySupplier as $uRow) {
                $sid = (int) $uRow->supplier_id;
                $delta = round((float) $uRow->net_delta, 3);
                if (abs($delta) < 0.0005) {
                    continue;
                }

                if (! isset($grouped[$sid])) {
                    $sup = $extraSuppliers->get($sid);
                    $grouped[$sid] = [
                        'supplier_id' => $sid,
                        'supplier_code' => $sup?->supplier_code ?? ('SUP-' . $sid),
                        'supplier_name' => $sup?->supplier_name ?? 'Unknown Supplier',
                        'currency_code' => strtoupper((string) ($sup?->currency_code ?: 'OMR')),
                        'payment_terms_days' => (int) ($sup?->payment_terms_days ?? 0),
                        'bill_count' => 0,
                        'current' => 0.0,
                        'days_1_30' => 0.0,
                        'days_31_60' => 0.0,
                        'days_60_plus' => 0.0,
                        'total' => 0.0,
                    ];
                }

                $grouped[$sid]['current'] = round($grouped[$sid]['current'] + $delta, 3);
                $grouped[$sid]['total'] = round($grouped[$sid]['total'] + $delta, 3);
            }
        }

        $rows = collect(array_values($grouped))
            ->sort(function (array $a, array $b) {
                return [$b['total'], $a['supplier_name']] <=> [$a['total'], $b['supplier_name']];
            })
            ->values();

        $totals = [
            'current' => round((float) $rows->sum('current'), 3),
            'days_1_30' => round((float) $rows->sum('days_1_30'), 3),
            'days_31_60' => round((float) $rows->sum('days_31_60'), 3),
            'days_60_plus' => round((float) $rows->sum('days_60_plus'), 3),
            'total' => round((float) $rows->sum('total'), 3),
            'bill_count' => (int) $rows->sum('bill_count'),
            'supplier_count' => $rows->count(),
        ];

        return [
            'as_of_date' => $asOfDate->format('Y-m-d'),
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * All-suppliers AP Balance Summary (total billed, total paid, overdue, closing balance in OMR).
     *
     * @return array{as_of_date: string, rows: Collection, totals: array<string, float|int>}
     */
    public function balanceSummary(
        ?array $branchIds = null,
        string|DateTimeInterface|null $asOf = null
    ): array {
        $asOfDate = $asOf ? Carbon::parse($asOf)->startOfDay() : Carbon::today();

        if ($branchIds === []) {
            return [
                'as_of_date' => $asOfDate->format('Y-m-d'),
                'rows' => collect(),
                'totals' => [
                    'billed' => 0.0,
                    'paid' => 0.0,
                    'overdue' => 0.0,
                    'balance' => 0.0,
                    'bill_count' => 0,
                    'supplier_count' => 0,
                ],
            ];
        }

        $query = SupplierBill::with('supplier')
            ->whereNotIn('status', ['VOID', 'DRAFT'])
            ->whereDate('bill_date', '<=', $asOfDate->toDateString());

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        $grouped = [];
        foreach ($query->get() as $bill) {
            $sid = (int) $bill->supplier_id;
            $base = round((float) $bill->base_amount, 3);
            $paid = round((float) $bill->paid_amount, 3);
            $debited = round((float) ($bill->debited_amount ?? 0), 3);
            $bal = max(0.0, round($base - $paid - $debited, 3));

            $dueDate = $bill->due_date
                ? Carbon::parse($bill->due_date)->startOfDay()
                : Carbon::parse($bill->bill_date)->startOfDay();
            $isOverdue = $bal > 0.0005 && $dueDate->lt($asOfDate);

            if (! isset($grouped[$sid])) {
                $grouped[$sid] = [
                    'supplier_id' => $sid,
                    'supplier_code' => $bill->supplier?->supplier_code ?? ("SUP-{$sid}"),
                    'supplier_name' => $bill->supplier?->supplier_name ?? 'Unknown Supplier',
                    'currency_code' => strtoupper((string) ($bill->supplier?->currency_code ?: $bill->currency_code ?: 'OMR')),
                    'bill_count' => 0,
                    'billed' => 0.0,
                    'paid' => 0.0,
                    'overdue' => 0.0,
                    'balance' => 0.0,
                ];
            }

            $grouped[$sid]['bill_count']++;
            $grouped[$sid]['billed'] = round($grouped[$sid]['billed'] + $base, 3);
            $grouped[$sid]['paid'] = round($grouped[$sid]['paid'] + $paid, 3);
            $grouped[$sid]['balance'] = round($grouped[$sid]['balance'] + $bal, 3);
            if ($isOverdue) {
                $grouped[$sid]['overdue'] = round($grouped[$sid]['overdue'] + $bal, 3);
            }
        }

        $unlinkedQuery = $this->unlinkedVoucherLinesQuery(null, $branchIds, $asOfDate);
        if ($unlinkedQuery !== null) {
            $unlinkedBySupplier = $unlinkedQuery
                ->selectRaw('jl.supplier_id, COALESCE(SUM(jl.debit - jl.credit), 0) as net_paid')
                ->groupBy('jl.supplier_id')
                ->get();

            $missingIds = $unlinkedBySupplier
                ->pluck('supplier_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($sid) => ! isset($grouped[$sid]))
                ->values()
                ->all();
            $extraSuppliers = ! empty($missingIds)
                ? Supplier::whereIn('supplier_id', $missingIds)->get()->keyBy('supplier_id')
                : collect();

            foreach ($unlinkedBySupplier as $uRow) {
                $sid = (int) $uRow->supplier_id;
                $netPaid = round((float) $uRow->net_paid, 3);
                if (abs($netPaid) < 0.0005) {
                    continue;
                }

                if (! isset($grouped[$sid])) {
                    $sup = $extraSuppliers->get($sid);
                    $grouped[$sid] = [
                        'supplier_id' => $sid,
                        'supplier_code' => $sup?->supplier_code ?? ("SUP-{$sid}"),
                        'supplier_name' => $sup?->supplier_name ?? 'Unknown Supplier',
                        'currency_code' => strtoupper((string) ($sup?->currency_code ?: 'OMR')),
                        'bill_count' => 0,
                        'billed' => 0.0,
                        'paid' => 0.0,
                        'overdue' => 0.0,
                        'balance' => 0.0,
                    ];
                }

                $grouped[$sid]['paid'] = round($grouped[$sid]['paid'] + $netPaid, 3);
                $grouped[$sid]['balance'] = round($grouped[$sid]['balance'] - $netPaid, 3);
            }
        }

        $rows = collect(array_values($grouped))
            ->sort(fn (array $a, array $b) => [$b['balance'], $a['supplier_name']] <=> [$a['balance'], $b['supplier_name']])
            ->values();

        return [
            'as_of_date' => $asOfDate->format('Y-m-d'),
            'rows' => $rows,
            'totals' => [
                'billed' => round((float) $rows->sum('billed'), 3),
                'paid' => round((float) $rows->sum('paid'), 3),
                'overdue' => round((float) $rows->sum('overdue'), 3),
                'balance' => round((float) $rows->sum('balance'), 3),
                'bill_count' => (int) $rows->sum('bill_count'),
                'supplier_count' => $rows->count(),
            ],
        ];
    }

    /**
     * Bill-level AP Ageing Detail breakdown with per-bill bucket allocation as of $asOf.
     *
     * @return array{as_of_date: string, rows: Collection, totals: array<string, float|int>}
     */
    public function ageingDetail(
        string|DateTimeInterface|null $asOf = null,
        ?int $supplierId = null,
        ?array $branchIds = null
    ): array {
        $asOfDate = $asOf ? Carbon::parse($asOf)->startOfDay() : Carbon::today();

        if ($branchIds === []) {
            return [
                'as_of_date' => $asOfDate->format('Y-m-d'),
                'rows' => collect(),
                'totals' => [
                    'current' => 0.0,
                    'days_1_30' => 0.0,
                    'days_31_60' => 0.0,
                    'days_60_plus' => 0.0,
                    'total' => 0.0,
                    'bill_count' => 0,
                ],
            ];
        }

        $query = SupplierBill::with(['supplier', 'branch'])
            ->whereNotIn('status', ['VOID', 'DRAFT'])
            ->whereRaw('(base_amount - paid_amount - COALESCE(debited_amount, 0)) > 0.0005')
            ->orderBy('due_date')
            ->orderBy('bill_id');

        if ($supplierId !== null) {
            $query->where('supplier_id', $supplierId);
        }

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        $rows = collect();

        foreach ($query->get() as $bill) {
            $base = round((float) $bill->base_amount, 3);
            $paid = round((float) $bill->paid_amount, 3);
            $debited = round((float) ($bill->debited_amount ?? 0), 3);
            $balance = round($base - $paid - $debited, 3);
            if ($balance <= 0.0005) {
                continue;
            }

            $dueDate = $bill->due_date
                ? Carbon::parse($bill->due_date)->startOfDay()
                : Carbon::parse($bill->bill_date)->startOfDay();
            $daysOverdue = max(0, (int) $dueDate->diffInDays($asOfDate, false));

            $cur = $daysOverdue <= 0 ? $balance : 0.0;
            $d30 = ($daysOverdue > 0 && $daysOverdue <= 30) ? $balance : 0.0;
            $d60 = ($daysOverdue > 30 && $daysOverdue <= 60) ? $balance : 0.0;
            $d60p = $daysOverdue > 60 ? $balance : 0.0;

            $rows->push([
                'bill_id' => $bill->bill_id,
                'bill_no' => $bill->bill_no,
                'supplier_bill_ref' => $bill->supplier_bill_ref,
                'supplier_id' => (int) $bill->supplier_id,
                'supplier_code' => $bill->supplier?->supplier_code ?? ('SUP-' . $bill->supplier_id),
                'supplier_name' => $bill->supplier?->supplier_name ?? 'Unknown Supplier',
                'branch_name' => $bill->branch?->branch_name ?? '—',
                'bill_date' => $bill->bill_date?->format('Y-m-d') ?? '',
                'due_date' => $dueDate->format('Y-m-d'),
                'days_overdue' => $daysOverdue,
                'currency_code' => strtoupper((string) ($bill->currency_code ?: 'OMR')),
                'base_amount' => $base,
                'paid_amount' => $paid,
                'current' => $cur,
                'days_1_30' => $d30,
                'days_31_60' => $d60,
                'days_60_plus' => $d60p,
                'balance' => $balance,
                'status' => $bill->status,
            ]);
        }

        return [
            'as_of_date' => $asOfDate->format('Y-m-d'),
            'rows' => $rows->values(),
            'totals' => [
                'current' => round((float) $rows->sum('current'), 3),
                'days_1_30' => round((float) $rows->sum('days_1_30'), 3),
                'days_31_60' => round((float) $rows->sum('days_31_60'), 3),
                'days_60_plus' => round((float) $rows->sum('days_60_plus'), 3),
                'total' => round((float) $rows->sum('balance'), 3),
                'bill_count' => $rows->count(),
            ],
        ];
    }
}
