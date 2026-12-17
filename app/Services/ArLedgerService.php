<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\CustomerCreditNote;
use App\Models\CustomerPayment;
use App\Models\SalesInvoice;
use App\Models\User;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ArLedgerService
{
    public const UNLINKED_RECEIPT_VOUCHER_TYPES = ['CASH_RECEIPT', 'BANK_RECEIPT'];
    /**
     * Resolve branch IDs accessible to the given user following the sales screens convention.
     * Returns null when all branches are allowed; returns an array (possibly empty) otherwise.
     *
     * @return array<int, int>|null
     */
    public function resolveAccessibleBranchIds(?User $user = null, ?int $branchFilter = null): ?array
    {
        if (! $user) {
            return $branchFilter ? [$branchFilter] : null;
        }

        if ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin')) {
            if ($branchFilter) {
                return [$branchFilter];
            }

            if ($activeBranchId = session('active_branch_id')) {
                return [(int) $activeBranchId];
            }

            return null;
        }

        $accessible = $user->branches
            ->pluck('branch_id')
            ->push($user->default_branch_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($branchFilter) {
            return in_array($branchFilter, $accessible, true) ? [$branchFilter] : [];
        }

        return $accessible;
    }

    /**
     * Calculate customer's AR ledger balance from posted (non-voided) SalesInvoice balances (grand_total - amount_paid).
     * Matches posted SALES_INVOICE and CUSTOMER_PAYMENT GL movements on RECEIVABLE.
     */
    public function customerBalance(int $customerId, ?array $branchIds = null): float
    {
        $query = SalesInvoice::query()
            ->where('customer_id', $customerId)
            ->whereNotIn('status', ['VOIDED', 'DRAFT']);

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        $balance = round((float) $query->selectRaw('COALESCE(SUM(grand_total - amount_paid - COALESCE(credited_amount, 0)), 0) as balance')->value('balance'), 3);
        $balance = round($balance + $this->unlinkedVoucherNetBalance($customerId, $branchIds), 3);

        return abs($balance) < 0.0005 ? 0.0 : $balance;
    }

    /**
     * Resolve AR control account IDs (RECEIVABLE mappings or canonical 1130).
     *
     * @return array<int, int>
     */
    public function receivableControlAccountIds(): array
    {
        $ids = app(AccountMappingService::class)->accountIdsForKeys(['RECEIVABLE']);
        if (empty($ids)) {
            $ids = ChartOfAccount::where('account_code', '1130')->pluck('account_id')->map(fn ($id) => (int) $id)->all();
        }

        return $ids;
    }

    /**
     * Base query for customer-linked AR control journal lines posted through unlinked Receipt Vouchers
     * (and their reversals) that are not backed by a CustomerPayment row.
     */
    public function unlinkedVoucherLinesQuery(
        ?int $customerId = null,
        ?array $branchIds = null,
        string|DateTimeInterface|null $asOf = null
    ): ?Builder {
        if ($branchIds === []) {
            return null;
        }

        $arIds = $this->receivableControlAccountIds();
        if (empty($arIds)) {
            return null;
        }

        $query = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->leftJoin('branches as br', 'br.branch_id', '=', 'je.branch_id')
            ->whereNotNull('jl.customer_id')
            ->whereIn('jl.account_id', $arIds)
            ->whereIn('je.status', ['POSTED', 'REVERSED'])
            ->where(function (Builder $q) {
                $q->where(function (Builder $sub) {
                    $sub->whereIn('je.source_type', self::UNLINKED_RECEIPT_VOUCHER_TYPES)
                        ->whereNull('je.source_id');
                })->orWhere(function (Builder $sub) {
                    $sub->where('je.source_type', 'REVERSAL')
                        ->whereExists(function (Builder $ex) {
                            $ex->selectRaw('1')
                                ->from('journal_entries as orig')
                                ->whereColumn('orig.journal_id', 'je.reversed_of_journal_id')
                                ->whereIn('orig.source_type', self::UNLINKED_RECEIPT_VOUCHER_TYPES)
                                ->whereNull('orig.source_id');
                        });
                });
            });

        if ($customerId !== null) {
            $query->where('jl.customer_id', $customerId);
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
     * Net AR balance delta (debit - credit) from unlinked customer receipt vouchers and reversals.
     */
    public function unlinkedVoucherNetBalance(
        ?int $customerId = null,
        ?array $branchIds = null,
        string|DateTimeInterface|null $asOf = null
    ): float {
        $query = $this->unlinkedVoucherLinesQuery($customerId, $branchIds, $asOf);
        if ($query === null) {
            return 0.0;
        }

        $net = round((float) $query->selectRaw('COALESCE(SUM(jl.debit - jl.credit), 0) as bal')->value('bal'), 3);

        return abs($net) < 0.0005 ? 0.0 : $net;
    }

    /**
     * Return outstanding non-voided invoices for a customer with balance > 0 and computed days_overdue.
     */
    public function outstandingInvoices(int $customerId, ?array $branchIds = null, string|\DateTimeInterface|null $asOf = null): Collection
    {
        $asOfDate = ($asOf ? Carbon::parse($asOf) : now())->startOfDay();

        $query = SalesInvoice::with(['branch', 'salesOrder'])
            ->where('customer_id', $customerId)
            ->whereNotIn('status', ['VOIDED', 'DRAFT'])
            ->whereRaw('(grand_total - amount_paid - COALESCE(credited_amount, 0)) > 0.0005')
            ->orderBy('invoice_date')
            ->orderBy('invoice_id');

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        return $query->get()->map(function (SalesInvoice $invoice) use ($asOfDate) {
            $dueDate = $invoice->due_date ? $invoice->due_date->copy()->startOfDay() : null;
            $daysOverdue = ($dueDate && $asOfDate->gt($dueDate))
                ? (int) round($dueDate->diffInDays($asOfDate))
                : 0;

            return [
                'invoice_id' => (int) $invoice->invoice_id,
                'invoice_no' => $invoice->invoice_no,
                'order_channel' => $invoice->order_channel ?: $invoice->salesOrder?->order_channel ?: 'WHOLESALE',
                'branch_name' => $invoice->branch?->branch_name ?? '—',
                'invoice_date' => $invoice->invoice_date?->format('Y-m-d') ?? '—',
                'due_date' => $dueDate?->format('Y-m-d') ?? '—',
                'days_overdue' => $daysOverdue,
                'grand_total' => round((float) $invoice->grand_total, 3),
                'amount_paid' => round((float) $invoice->amount_paid, 3),
                'credited_amount' => round((float) ($invoice->credited_amount ?? 0), 3),
                'balance' => round(max(0.0, (float) $invoice->grand_total - (float) $invoice->amount_paid - (float) ($invoice->credited_amount ?? 0)), 3),
                'status' => $invoice->status,
            ];
        });
    }

    /**
     * Build chronological AR statement combining posted SalesInvoice and CustomerPayment rows with running balance.
     *
     * @return array{rows: array<int, array>, closing_balance: float, total_debit: float, total_credit: float}
     */
    public function statement(int $customerId, ?array $branchIds = null): array
    {
        $invoiceQuery = SalesInvoice::with(['branch'])
            ->where('customer_id', $customerId)
            ->whereNotIn('status', ['VOIDED', 'DRAFT']);

        if ($branchIds !== null) {
            $invoiceQuery->whereIn('branch_id', $branchIds);
        }

        $invoices = $invoiceQuery->get();

        $paymentQuery = CustomerPayment::with(['invoice.branch'])
            ->where('customer_id', $customerId)
            ->whereHas('invoice', function ($q) use ($branchIds) {
                $q->whereNotIn('status', ['VOIDED', 'DRAFT']);
                if ($branchIds !== null) {
                    $q->whereIn('branch_id', $branchIds);
                }
            });

        $payments = $paymentQuery->get();

        $creditNotes = CustomerCreditNote::with(['invoice.branch'])
            ->where('customer_id', $customerId)
            ->where('status', 'POSTED')
            ->whereHas('invoice', function ($q) use ($branchIds) {
                $q->whereNotIn('status', ['VOIDED', 'DRAFT']);
                if ($branchIds !== null) {
                    $q->whereIn('branch_id', $branchIds);
                }
            })
            ->get();

        $events = [];

        foreach ($invoices as $inv) {
            $date = $inv->invoice_date ? $inv->invoice_date->format('Y-m-d') : now()->format('Y-m-d');
            $timestamp = $inv->posted_at?->timestamp ?? $inv->created_at?->timestamp ?? strtotime($date);

            $events[] = [
                'sort_date' => $date,
                'sort_order' => 0,
                'sort_ts' => (int) $timestamp,
                'sort_id' => (int) $inv->invoice_id,
                'date' => $date,
                'type' => 'INVOICE',
                'type_label' => 'Invoice',
                'reference' => $inv->invoice_no,
                'description' => "Sales Invoice {$inv->invoice_no}",
                'branch_name' => $inv->branch?->branch_name ?? '—',
                'debit' => round((float) $inv->grand_total, 3),
                'credit' => 0.0,
                'status' => $inv->status,
            ];
        }

        foreach ($payments as $pmt) {
            $date = $pmt->received_at ? $pmt->received_at->format('Y-m-d') : ($pmt->created_at?->format('Y-m-d') ?? now()->format('Y-m-d'));
            $timestamp = $pmt->received_at?->timestamp ?? $pmt->created_at?->timestamp ?? strtotime($date);
            $receiptNo = trim((string) ($pmt->receipt_no ?? ''));
            $ref = trim((string) ($pmt->reference ?? ''));
            $refDisplay = $receiptNo !== '' ? $receiptNo : ($ref !== '' ? $ref : "PMT-{$pmt->payment_id}");
            $refSuffix = ($receiptNo !== '' && $ref !== '' && $ref !== $receiptNo) ? " — Ref: {$ref}" : '';
            $invNo = $pmt->invoice?->invoice_no ?? "#{$pmt->invoice_id}";

            $events[] = [
                'sort_date' => $date,
                'sort_order' => 1,
                'sort_ts' => (int) $timestamp,
                'sort_id' => (int) $pmt->payment_id,
                'date' => $date,
                'type' => 'RECEIPT',
                'type_label' => 'Receipt',
                'reference' => $refDisplay,
                'description' => "Payment Receipt ({$pmt->method}) for {$invNo}{$refSuffix}",
                'branch_name' => $pmt->invoice?->branch?->branch_name ?? '—',
                'debit' => 0.0,
                'credit' => round((float) $pmt->amount, 3),
                'status' => $pmt->method,
            ];
        }

        foreach ($creditNotes as $cn) {
            $date = $cn->note_date ? $cn->note_date->format('Y-m-d') : ($cn->created_at?->format('Y-m-d') ?? now()->format('Y-m-d'));
            $timestamp = $cn->created_at?->timestamp ?? strtotime($date);
            $invNo = $cn->invoice?->invoice_no ?? "#{$cn->invoice_id}";

            $events[] = [
                'sort_date' => $date,
                'sort_order' => 2,
                'sort_ts' => (int) $timestamp,
                'sort_id' => (int) $cn->note_id,
                'date' => $date,
                'type' => 'CREDIT_NOTE',
                'type_label' => 'Credit Note',
                'reference' => $cn->note_no,
                'description' => "Credit Note for {$invNo}: {$cn->reason}",
                'branch_name' => $cn->invoice?->branch?->branch_name ?? '—',
                'debit' => 0.0,
                'credit' => round((float) $cn->total_amount, 3),
                'status' => $cn->status,
            ];
        }

        $unlinkedQuery = $this->unlinkedVoucherLinesQuery($customerId, $branchIds);
        if ($unlinkedQuery !== null) {
            $voucherLines = $unlinkedQuery
                ->select([
                    'jl.journal_line_id',
                    'jl.debit',
                    'jl.credit',
                    'jl.narration as line_narration',
                    'je.journal_date',
                    'je.journal_number',
                    'je.source_type',
                    'je.status',
                    'je.narration as entry_narration',
                    'je.posted_at',
                    'br.branch_name',
                ])
                ->get();

            foreach ($voucherLines as $vl) {
                $dr = round((float) $vl->debit, 3);
                $cr = round((float) $vl->credit, 3);
                if ($dr < 0.0005 && $cr < 0.0005) {
                    continue;
                }
                $date = Carbon::parse($vl->journal_date)->format('Y-m-d');
                $ts = $vl->posted_at ? strtotime((string) $vl->posted_at) : strtotime($date);
                $src = strtoupper((string) ($vl->source_type ?: 'CASH_RECEIPT'));
                $desc = trim((string) ($vl->line_narration ?: $vl->entry_narration ?: '')) ?: "Receipt Voucher {$vl->journal_number}";

                $events[] = [
                    'sort_date' => $date,
                    'sort_order' => 3,
                    'sort_ts' => (int) ($ts ?: 0),
                    'sort_id' => (int) $vl->journal_line_id,
                    'date' => $date,
                    'type' => $src === 'REVERSAL' ? 'REVERSAL' : 'RECEIPT',
                    'type_label' => $src === 'REVERSAL' ? 'Reversal' : 'Receipt Voucher',
                    'reference' => $vl->journal_number,
                    'description' => $desc,
                    'branch_name' => $vl->branch_name ?? '—',
                    'debit' => $dr,
                    'credit' => $cr,
                    'status' => $vl->status,
                ];
            }
        }

        usort($events, function ($a, $b) {
            return [$a['sort_date'], $a['sort_order'], $a['sort_ts'], $a['sort_id']]
                <=> [$b['sort_date'], $b['sort_order'], $b['sort_ts'], $b['sort_id']];
        });

        $running = 0.0;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $rows = [];

        foreach ($events as $event) {
            $totalDebit = round($totalDebit + $event['debit'], 3);
            $totalCredit = round($totalCredit + $event['credit'], 3);
            $running = round($running + $event['debit'] - $event['credit'], 3);
            if (abs($running) < 0.0005) {
                $running = 0.0;
            }

            $rows[] = [
                'date' => $event['date'],
                'type' => $event['type'],
                'type_label' => $event['type_label'],
                'reference' => $event['reference'],
                'description' => $event['description'],
                'branch_name' => $event['branch_name'],
                'debit' => $event['debit'],
                'credit' => $event['credit'],
                'running_balance' => $running,
                'status' => $event['status'],
            ];
        }

        return [
            'rows' => $rows,
            'closing_balance' => $running,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    public function resolveCustomerChannel(?Customer $customer): string
    {
        $custType = strtoupper(trim((string) ($customer?->customer_type ?? '')));
        $custSegment = strtoupper(trim((string) ($customer?->customer_segment ?? '')));

        if ($custType === 'RETAIL' || in_array($custSegment, ['RETAIL', 'GROCERY', 'ECOMMERCE'], true)) {
            return 'RETAIL';
        }

        return 'WHOLESALE';
    }

    /**
     * Classify an invoice receivable as WHOLESALE or RETAIL:
     * - RETAIL / GROCERY / ECOMMERCE channels always classify as RETAIL
     * - Wholesale Quotation / Harbor Requisition orders always classify as WHOLESALE
     * - Otherwise fall back to customer_type and customer_segment (RETAIL / GROCERY / ECOMMERCE => RETAIL)
     */
    public function resolveInvoiceChannel(SalesInvoice $invoice): string
    {
        $rawChannel = strtoupper(trim((string) ($invoice->order_channel ?: $invoice->salesOrder?->order_channel ?: '')));

        if (in_array($rawChannel, ['RETAIL', 'GROCERY', 'ECOMMERCE'], true)) {
            return 'RETAIL';
        }

        if ($invoice->salesOrder?->quotation_id !== null || $invoice->salesOrder?->requisition_id !== null) {
            return 'WHOLESALE';
        }

        return $this->resolveCustomerChannel($invoice->customer);
    }

    /**
     * Compute AR ageing buckets as of the given date: Current (<=0), 1-30, 31-60, 60+ days past due date.
     * Supports optional channel filter ('ALL', 'WHOLESALE', 'RETAIL') and returns per-channel breakdowns.
     *
     * @return array{
     *     as_of: string,
     *     channel: string,
     *     rows: array<int, array{customer_id: int, customer_code: string, customer_name: string, current: float, days_1_30: float, days_31_60: float, days_60_plus: float, total: float, invoice_count: int}>,
     *     totals: array{current: float, days_1_30: float, days_31_60: float, days_60_plus: float, total: float, invoice_count: int},
     *     channels: array{
     *         WHOLESALE: array{label: string, rows: array<int, array>, totals: array},
     *         RETAIL: array{label: string, rows: array<int, array>, totals: array}
     *     }
     * }
     */
    public function ageing(
        string|\DateTimeInterface|null $asOf = null,
        ?int $customerId = null,
        ?array $branchIds = null,
        string $channel = 'ALL'
    ): array {
        $asOfDate = ($asOf ? Carbon::parse($asOf) : now())->startOfDay();
        $normalizedChannel = strtoupper(trim($channel));
        if (! in_array($normalizedChannel, ['ALL', 'WHOLESALE', 'RETAIL'], true)) {
            $normalizedChannel = 'ALL';
        }

        $query = SalesInvoice::with(['customer', 'salesOrder'])
            ->whereNotIn('status', ['VOIDED', 'DRAFT'])
            ->whereRaw('(grand_total - amount_paid - COALESCE(credited_amount, 0)) > 0.0005');

        if ($customerId !== null) {
            $query->where('customer_id', $customerId);
        }

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        $invoices = $query->orderBy('invoice_date')->orderBy('invoice_id')->get();

        $byChannelCustomer = [
            'WHOLESALE' => [],
            'RETAIL' => [],
        ];
        $combinedByCustomer = [];

        foreach ($invoices as $invoice) {
            $balance = round((float) $invoice->grand_total - (float) $invoice->amount_paid - (float) ($invoice->credited_amount ?? 0), 3);
            if ($balance < 0.0005) {
                continue;
            }

            $invoiceChannel = $this->resolveInvoiceChannel($invoice);
            if ($normalizedChannel !== 'ALL' && $invoiceChannel !== $normalizedChannel) {
                continue;
            }

            $custId = (int) $invoice->customer_id;
            $custCode = $invoice->customer?->customer_code ?? "CUST-{$custId}";
            $custName = $invoice->customer?->customer_name ?? "Customer #{$custId}";

            $dueDate = $invoice->due_date
                ? $invoice->due_date->copy()->startOfDay()
                : ($invoice->invoice_date ? $invoice->invoice_date->copy()->startOfDay() : $asOfDate->copy());

            $daysOverdue = $asOfDate->gt($dueDate)
                ? (int) round($dueDate->diffInDays($asOfDate))
                : 0;

            if ($daysOverdue <= 0) {
                $bucket = 'current';
            } elseif ($daysOverdue <= 30) {
                $bucket = 'days_1_30';
            } elseif ($daysOverdue <= 60) {
                $bucket = 'days_31_60';
            } else {
                $bucket = 'days_60_plus';
            }

            foreach ([&$byChannelCustomer[$invoiceChannel], &$combinedByCustomer] as &$targetMap) {
                if (! isset($targetMap[$custId])) {
                    $targetMap[$custId] = [
                        'customer_id' => $custId,
                        'customer_code' => $custCode,
                        'customer_name' => $custName,
                        'current' => 0.0,
                        'days_1_30' => 0.0,
                        'days_31_60' => 0.0,
                        'days_60_plus' => 0.0,
                        'total' => 0.0,
                        'invoice_count' => 0,
                    ];
                }

                $targetMap[$custId][$bucket] = round($targetMap[$custId][$bucket] + $balance, 3);
                $targetMap[$custId]['total'] = round($targetMap[$custId]['total'] + $balance, 3);
                $targetMap[$custId]['invoice_count']++;
            }
            unset($targetMap);
        }

        // Net unlinked customer receipt vouchers so AR ageing reconciles with customerBalance & GL AR
        $unlinkedQuery = $this->unlinkedVoucherLinesQuery($customerId, $branchIds, $asOfDate);
        if ($unlinkedQuery !== null) {
            $unlinkedByCustomer = $unlinkedQuery
                ->selectRaw('jl.customer_id, COALESCE(SUM(jl.debit - jl.credit), 0) as net_delta')
                ->groupBy('jl.customer_id')
                ->get();

            $custIds = $unlinkedByCustomer->pluck('customer_id')->map(fn ($id) => (int) $id)->all();
            $customersMap = ! empty($custIds)
                ? Customer::whereIn('customer_id', $custIds)->get()->keyBy('customer_id')
                : collect();

            foreach ($unlinkedByCustomer as $uRow) {
                $custId = (int) $uRow->customer_id;
                $delta = round((float) $uRow->net_delta, 3);
                if (abs($delta) < 0.0005) {
                    continue;
                }

                $cust = $customersMap->get($custId);
                $custChannel = $this->resolveCustomerChannel($cust);
                if ($normalizedChannel !== 'ALL' && $custChannel !== $normalizedChannel) {
                    continue;
                }

                $custCode = $cust?->customer_code ?? "CUST-{$custId}";
                $custName = $cust?->customer_name ?? "Customer #{$custId}";

                foreach ([&$byChannelCustomer[$custChannel], &$combinedByCustomer] as &$targetMap) {
                    if (! isset($targetMap[$custId])) {
                        $targetMap[$custId] = [
                            'customer_id' => $custId,
                            'customer_code' => $custCode,
                            'customer_name' => $custName,
                            'current' => 0.0,
                            'days_1_30' => 0.0,
                            'days_31_60' => 0.0,
                            'days_60_plus' => 0.0,
                            'total' => 0.0,
                            'invoice_count' => 0,
                        ];
                    }

                    $targetMap[$custId]['current'] = round($targetMap[$custId]['current'] + $delta, 3);
                    $targetMap[$custId]['total'] = round($targetMap[$custId]['total'] + $delta, 3);
                }
                unset($targetMap);
            }
        }

        $finalizeRowsAndTotals = function (array $map): array {
            $rows = array_values($map);
            usort($rows, fn ($a, $b) => strcmp($a['customer_name'], $b['customer_name']));

            $totals = [
                'current' => 0.0,
                'days_1_30' => 0.0,
                'days_31_60' => 0.0,
                'days_60_plus' => 0.0,
                'total' => 0.0,
                'invoice_count' => 0,
            ];

            foreach ($rows as $row) {
                $totals['current'] = round($totals['current'] + $row['current'], 3);
                $totals['days_1_30'] = round($totals['days_1_30'] + $row['days_1_30'], 3);
                $totals['days_31_60'] = round($totals['days_31_60'] + $row['days_31_60'], 3);
                $totals['days_60_plus'] = round($totals['days_60_plus'] + $row['days_60_plus'], 3);
                $totals['total'] = round($totals['total'] + $row['total'], 3);
                $totals['invoice_count'] += $row['invoice_count'];
            }

            return [$rows, $totals];
        };

        [$rows, $totals] = $finalizeRowsAndTotals($combinedByCustomer);
        [$wholesaleRows, $wholesaleTotals] = $finalizeRowsAndTotals($byChannelCustomer['WHOLESALE']);
        [$retailRows, $retailTotals] = $finalizeRowsAndTotals($byChannelCustomer['RETAIL']);

        return [
            'as_of' => $asOfDate->toDateString(),
            'channel' => $normalizedChannel,
            'rows' => $rows,
            'totals' => $totals,
            'channels' => [
                'WHOLESALE' => [
                    'label' => 'Wholesale',
                    'rows' => $wholesaleRows,
                    'totals' => $wholesaleTotals,
                ],
                'RETAIL' => [
                    'label' => 'Retail',
                    'rows' => $retailRows,
                    'totals' => $retailTotals,
                ],
            ],
        ];
    }
}
