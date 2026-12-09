<?php

namespace App\Services;

use App\Models\SupplierBill;
use App\Models\SupplierDebitNote;
use App\Models\SupplierPayment;
use App\Models\User;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Collection;

class ApLedgerService
{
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

        return abs($balance) < 0.0005 ? 0.0 : $balance;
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
