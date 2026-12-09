<?php

namespace App\Services;

use App\Models\CustomerCreditNote;
use App\Models\CustomerPayment;
use App\Models\SalesInvoice;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ArLedgerService
{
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

        return abs($balance) < 0.0005 ? 0.0 : $balance;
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
            $ref = trim((string) ($pmt->reference ?? ''));
            $refDisplay = $ref !== '' ? $ref : "PMT-{$pmt->payment_id}";
            $invNo = $pmt->invoice?->invoice_no ?? "#{$pmt->invoice_id}";

            $events[] = [
                'sort_date' => $date,
                'sort_order' => 1,
                'sort_ts' => (int) $timestamp,
                'sort_id' => (int) $pmt->payment_id,
                'date' => $date,
                'type' => 'PAYMENT',
                'reference' => $refDisplay,
                'description' => "Payment ({$pmt->method}) for {$invNo}",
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
                'reference' => $cn->note_no,
                'description' => "Credit Note for {$invNo}: {$cn->reason}",
                'branch_name' => $cn->invoice?->branch?->branch_name ?? '—',
                'debit' => 0.0,
                'credit' => round((float) $cn->total_amount, 3),
                'status' => $cn->status,
            ];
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

    /**
     * Compute AR ageing buckets as of the given date: Current (<=0), 1-30, 31-60, 60+ days past due date.
     * Excludes voided and draft invoices; uses remaining balance after partial payments.
     *
     * @return array{
     *     as_of: string,
     *     rows: array<int, array{customer_id: int, customer_code: string, customer_name: string, current: float, days_1_30: float, days_31_60: float, days_60_plus: float, total: float, invoice_count: int}>,
     *     totals: array{current: float, days_1_30: float, days_31_60: float, days_60_plus: float, total: float, invoice_count: int}
     * }
     */
    public function ageing(string|\DateTimeInterface|null $asOf = null, ?int $customerId = null, ?array $branchIds = null): array
    {
        $asOfDate = ($asOf ? Carbon::parse($asOf) : now())->startOfDay();

        $query = SalesInvoice::with('customer')
            ->whereNotIn('status', ['VOIDED', 'DRAFT'])
            ->whereRaw('(grand_total - amount_paid - COALESCE(credited_amount, 0)) > 0.0005');

        if ($customerId !== null) {
            $query->where('customer_id', $customerId);
        }

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        $invoices = $query->orderBy('invoice_date')->orderBy('invoice_id')->get();

        $byCustomer = [];

        foreach ($invoices as $invoice) {
            $balance = round((float) $invoice->grand_total - (float) $invoice->amount_paid - (float) ($invoice->credited_amount ?? 0), 3);
            if ($balance < 0.0005) {
                continue;
            }

            $custId = (int) $invoice->customer_id;
            if (! isset($byCustomer[$custId])) {
                $byCustomer[$custId] = [
                    'customer_id' => $custId,
                    'customer_code' => $invoice->customer?->customer_code ?? "CUST-{$custId}",
                    'customer_name' => $invoice->customer?->customer_name ?? "Customer #{$custId}",
                    'current' => 0.0,
                    'days_1_30' => 0.0,
                    'days_31_60' => 0.0,
                    'days_60_plus' => 0.0,
                    'total' => 0.0,
                    'invoice_count' => 0,
                ];
            }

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

            $byCustomer[$custId][$bucket] = round($byCustomer[$custId][$bucket] + $balance, 3);
            $byCustomer[$custId]['total'] = round($byCustomer[$custId]['total'] + $balance, 3);
            $byCustomer[$custId]['invoice_count']++;
        }

        $rows = array_values($byCustomer);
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

        return [
            'as_of' => $asOfDate->toDateString(),
            'rows' => $rows,
            'totals' => $totals,
        ];
    }
}
