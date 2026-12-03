<?php

namespace App\Services;

use App\Models\AccountMapping;
use App\Models\ChartOfAccount;
use App\Models\Company;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CashBankDayBookService
{
    public const SOURCE_LABELS = [
        'MANUAL' => 'Manual Journal Voucher',
        'SALES_INVOICE' => 'Sales Invoice Posting',
        'RETAIL_SALE' => 'POS Sale Posting',
        'CUSTOMER_PAYMENT' => 'Customer Receipt',
        'GOODS_RECEIPT' => 'Goods Receipt Posting',
        'LANDED_COST' => 'Landed Cost Posting',
        'SUPPLIER_BILL' => 'Supplier Bill Posting',
        'SUPPLIER_PAYMENT' => 'Supplier Payment',
        'SHIFT_VARIANCE' => 'Shift Variance',
        'REVALUATION' => 'FX Revaluation',
        'REVERSAL' => 'Journal Reversal',
    ];

    public const VOUCHER_CATEGORIES = [
        'MANUAL' => 'Manual Vouchers',
        'AUTO' => 'System Auto-Postings',
        'REVERSAL' => 'Reversals',
    ];

    public function __construct(
        protected CurrencyService $currencyService
    ) {}

    /**
     * Identify active/posting Cash accounts in ChartOfAccounts via account mappings (CASH)
     * plus ASSET posting accounts named as cash/petty cash (1110, 1160, etc.).
     *
     * @return Collection<int, ChartOfAccount>
     */
    public function cashAccounts(): Collection
    {
        $bankIds = $this->bankAccounts()->pluck('account_id')->all();
        $mappedCashIds = AccountMapping::where('mapping_key', 'CASH')->pluck('account_id')->all();

        return ChartOfAccount::query()
            ->with('accountType')
            ->posting()
            ->whereHas('accountType', fn ($q) => $q->where('type_code', 'ASSET'))
            ->when(! empty($bankIds), fn ($q) => $q->whereNotIn('account_id', $bankIds))
            ->where(function ($q) use ($mappedCashIds) {
                if (! empty($mappedCashIds)) {
                    $q->whereIn('account_id', $mappedCashIds)->orWhereRaw("LOWER(account_name) LIKE '%cash%'");
                } else {
                    $q->whereRaw("LOWER(account_name) LIKE '%cash%'");
                }
                $q->orWhereIn('account_code', ['1110', '1160']);
            })
            ->orderBy('account_code')
            ->get();
    }

    /**
     * Identify active/posting Bank accounts in ChartOfAccounts via account mappings (BANK)
     * plus ASSET posting accounts named as bank accounts (1120, 1170, etc.).
     *
     * @return Collection<int, ChartOfAccount>
     */
    public function bankAccounts(): Collection
    {
        $mappedBankIds = AccountMapping::where('mapping_key', 'BANK')->pluck('account_id')->all();

        return ChartOfAccount::query()
            ->with('accountType')
            ->posting()
            ->whereHas('accountType', fn ($q) => $q->where('type_code', 'ASSET'))
            ->where(function ($q) use ($mappedBankIds) {
                if (! empty($mappedBankIds)) {
                    $q->whereIn('account_id', $mappedBankIds)->orWhereRaw("LOWER(account_name) LIKE '%bank%'");
                } else {
                    $q->whereRaw("LOWER(account_name) LIKE '%bank%'");
                }
                $q->orWhereIn('account_code', ['1120', '1170']);
            })
            ->orderBy('account_code')
            ->get();
    }

    /**
     * Build Cash Book or Bank Book data (opening balance, chronological rows with running balance, totals, closing).
     *
     * @return array{
     *   account: ChartOfAccount,
     *   date_from: string,
     *   date_to: string,
     *   opening_balance: float,
     *   rows: array<int, array<string, mixed>>,
     *   total_receipts: float,
     *   total_payments: float,
     *   closing_balance: float
     * }
     */
    public function cashBankBook(int $accountId, string $dateFrom, string $dateTo): array
    {
        $account = ChartOfAccount::with('accountType')->findOrFail($accountId);
        $from = Carbon::parse($dateFrom)->toDateString();
        $to = Carbon::parse($dateTo)->toDateString();
        $postedStatuses = ['POSTED', 'REVERSED'];

        $openingRow = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->where('jl.account_id', $accountId)
            ->whereIn('je.status', $postedStatuses)
            ->whereDate('je.journal_date', '<', $from)
            ->selectRaw('COALESCE(SUM(jl.debit - jl.credit), 0) as opening_net')
            ->first();

        $opening = $this->cleanZero(round((float) ($openingRow->opening_net ?? 0), 3));

        $entries = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->where('jl.account_id', $accountId)
            ->whereIn('je.status', $postedStatuses)
            ->whereDate('je.journal_date', '>=', $from)
            ->whereDate('je.journal_date', '<=', $to)
            ->orderBy('je.journal_date')
            ->orderBy('je.journal_id')
            ->orderBy('jl.journal_line_id')
            ->select([
                'jl.journal_line_id',
                'jl.journal_id',
                'jl.debit',
                'jl.credit',
                'jl.narration as line_narration',
                'je.journal_number',
                'je.journal_date',
                'je.source_type',
                'je.source_id',
                'je.status',
                'je.narration as entry_narration',
            ])
            ->get();

        $partyMap = $this->resolvePartiesBatch($entries);

        $running = $opening;
        $totalReceipts = 0.0;
        $totalPayments = 0.0;
        $rows = [];

        foreach ($entries as $row) {
            $receipt = round((float) $row->debit, 3);
            $payment = round((float) $row->credit, 3);
            $totalReceipts = round($totalReceipts + $receipt, 3);
            $totalPayments = round($totalPayments + $payment, 3);
            $running = $this->cleanZero(round($running + $receipt - $payment, 3));

            $sourceType = strtoupper((string) ($row->source_type ?: 'MANUAL'));
            $partyKey = $sourceType . ':' . (int) ($row->source_id ?? 0);
            $narration = trim((string) ($row->line_narration ?: $row->entry_narration ?: '')) ?: '—';

            $rows[] = [
                'journal_line_id' => (int) $row->journal_line_id,
                'journal_id' => (int) $row->journal_id,
                'date' => Carbon::parse($row->journal_date)->toDateString(),
                'voucher_no' => $row->journal_number ?: ('JV #' . $row->journal_id),
                'search_key' => $row->journal_number ?: (string) $row->journal_id,
                'source_type' => $sourceType,
                'type_label' => self::SOURCE_LABELS[$sourceType] ?? $sourceType,
                'narration' => $narration,
                'party' => $partyMap[$partyKey] ?? '—',
                'receipt' => $receipt,
                'payment' => $payment,
                'running_balance' => $running,
                'status' => $row->status,
            ];
        }

        return [
            'account' => $account,
            'date_from' => $from,
            'date_to' => $to,
            'opening_balance' => $opening,
            'rows' => $rows,
            'total_receipts' => $this->cleanZero($totalReceipts),
            'total_payments' => $this->cleanZero($totalPayments),
            'closing_balance' => $this->cleanZero(round($opening + $totalReceipts - $totalPayments, 3)),
        ];
    }

    /**
     * Build the Cash & Bank Summary across all cash and bank accounts using a single grouped query.
     *
     * @return array{
     *   date_from: string,
     *   date_to: string,
     *   rows: Collection<int, array<string, mixed>>,
     *   totals: array<string, float>
     * }
     */
    public function cashBankSummary(string $dateFrom, string $dateTo): array
    {
        $from = Carbon::parse($dateFrom)->toDateString();
        $to = Carbon::parse($dateTo)->toDateString();

        $cashAccounts = $this->cashAccounts()->map(fn (ChartOfAccount $a) => ['kind' => 'CASH', 'account' => $a]);
        $bankAccounts = $this->bankAccounts()->map(fn (ChartOfAccount $a) => ['kind' => 'BANK', 'account' => $a]);

        $accounts = $cashAccounts->concat($bankAccounts)->values();
        $accountIds = $accounts->map(fn ($item) => (int) $item['account']->account_id)->unique()->values()->all();

        $aggregates = collect();
        if (! empty($accountIds)) {
            $aggregates = DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
                ->whereIn('jl.account_id', $accountIds)
                ->whereIn('je.status', ['POSTED', 'REVERSED'])
                ->whereDate('je.journal_date', '<=', $to)
                ->selectRaw(
                    'jl.account_id,
                     COALESCE(SUM(CASE WHEN DATE(je.journal_date) < ? THEN (jl.debit - jl.credit) ELSE 0 END), 0) as opening_net,
                     COALESCE(SUM(CASE WHEN DATE(je.journal_date) >= ? AND DATE(je.journal_date) <= ? THEN jl.debit ELSE 0 END), 0) as receipts,
                     COALESCE(SUM(CASE WHEN DATE(je.journal_date) >= ? AND DATE(je.journal_date) <= ? THEN jl.credit ELSE 0 END), 0) as payments',
                    [$from, $from, $to, $from, $to]
                )
                ->groupBy('jl.account_id')
                ->get()
                ->keyBy('account_id');
        }

        $rows = $accounts->map(function (array $item) use ($aggregates) {
            /** @var ChartOfAccount $acc */
            $acc = $item['account'];
            $agg = $aggregates->get($acc->account_id);

            $opening = $this->cleanZero(round((float) ($agg->opening_net ?? 0), 3));
            $receipts = $this->cleanZero(round((float) ($agg->receipts ?? 0), 3));
            $payments = $this->cleanZero(round((float) ($agg->payments ?? 0), 3));
            $closing = $this->cleanZero(round($opening + $receipts - $payments, 3));

            return [
                'account_id' => (int) $acc->account_id,
                'kind' => $item['kind'],
                'account_code' => $acc->account_code,
                'account_name' => $acc->account_name,
                'is_active' => (bool) $acc->is_active,
                'opening' => $opening,
                'receipts' => $receipts,
                'payments' => $payments,
                'closing' => $closing,
            ];
        })->sortBy('account_code')->values();

        return [
            'date_from' => $from,
            'date_to' => $to,
            'rows' => $rows,
            'totals' => [
                'opening' => $this->cleanZero(round((float) $rows->sum('opening'), 3)),
                'receipts' => $this->cleanZero(round((float) $rows->sum('receipts'), 3)),
                'payments' => $this->cleanZero(round((float) $rows->sum('payments'), 3)),
                'closing' => $this->cleanZero(round((float) $rows->sum('closing'), 3)),
            ],
        ];
    }

    /**
     * Build Day Book grouped by journal date with per-day subtotals and grand totals.
     *
     * @return array{
     *   date_from: string,
     *   date_to: string,
     *   days: Collection<int, array<string, mixed>>,
     *   grand: array{count: int, total_debit: float, total_credit: float}
     * }
     */
    public function dayBook(
        string $dateFrom,
        string $dateTo,
        string $voucherType = '',
        string $sourceType = '',
        bool $includeCancelled = false
    ): array {
        $from = Carbon::parse($dateFrom)->toDateString();
        $to = Carbon::parse($dateTo)->toDateString();

        $statuses = $includeCancelled ? ['POSTED', 'REVERSED', 'CANCELLED'] : ['POSTED'];

        $entries = JournalEntry::query()
            ->with(['branch:branch_id,branch_name', 'creator:user_id,full_name'])
            ->whereIn('status', $statuses)
            ->whereDate('journal_date', '>=', $from)
            ->whereDate('journal_date', '<=', $to)
            ->when($sourceType !== '', fn (Builder $q) => $q->where('source_type', $sourceType))
            ->when($voucherType !== '', fn (Builder $q) => $this->applyVoucherCategoryFilter($q, $voucherType))
            ->orderBy('journal_date')
            ->orderBy('journal_id')
            ->get();

        $days = $entries->groupBy(fn (JournalEntry $e) => $e->journal_date?->toDateString() ?? '')
            ->map(function (Collection $dayEntries, string $date) {
                $totalDebit = round((float) $dayEntries->sum('total_debit'), 3);
                $totalCredit = round((float) $dayEntries->sum('total_credit'), 3);

                return [
                    'date' => $date,
                    'date_label' => $date !== '' ? Carbon::parse($date)->format('d M Y') : '—',
                    'entries' => $dayEntries->map(function (JournalEntry $e) {
                        $src = strtoupper((string) ($e->source_type ?: 'MANUAL'));

                        return [
                            'journal_id' => (int) $e->journal_id,
                            'voucher_no' => $e->journal_number ?: ('JV #' . $e->journal_id),
                            'date' => $e->journal_date?->toDateString(),
                            'source_type' => $src,
                            'type_label' => self::SOURCE_LABELS[$src] ?? $src,
                            'status' => $e->status,
                            'is_cancelled' => in_array($e->status, ['REVERSED', 'CANCELLED'], true),
                            'narration' => trim((string) ($e->narration ?? '')) ?: '—',
                            'branch_name' => $e->branch?->branch_name,
                            'created_by' => $e->creator?->full_name,
                            'total_debit' => round((float) $e->total_debit, 3),
                            'total_credit' => round((float) $e->total_credit, 3),
                        ];
                    })->values(),
                    'subtotal_debit' => $this->cleanZero($totalDebit),
                    'subtotal_credit' => $this->cleanZero($totalCredit),
                    'count' => $dayEntries->count(),
                ];
            })
            ->values();

        return [
            'date_from' => $from,
            'date_to' => $to,
            'days' => $days,
            'grand' => [
                'count' => $entries->count(),
                'total_debit' => $this->cleanZero(round((float) $entries->sum('total_debit'), 3)),
                'total_credit' => $this->cleanZero(round((float) $entries->sum('total_credit'), 3)),
            ],
        ];
    }

    /**
     * Build paginated or full query for ACC_VOUCHERS with eager-loaded lines & accounts.
     */
    public function accVouchersQuery(array $filters): Builder
    {
        $from = ! empty($filters['date_from']) ? Carbon::parse($filters['date_from'])->toDateString() : null;
        $to = ! empty($filters['date_to']) ? Carbon::parse($filters['date_to'])->toDateString() : null;
        $voucherType = trim((string) ($filters['voucher_type'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $accountId = ! empty($filters['account_id']) ? (int) $filters['account_id'] : null;
        $createdBy = ! empty($filters['created_by']) ? (int) $filters['created_by'] : null;
        $search = trim((string) ($filters['search'] ?? ''));

        return JournalEntry::query()
            ->with([
                'lines' => fn ($q) => $q->orderBy('journal_line_id'),
                'lines.account:account_id,account_code,account_name',
                'creator:user_id,full_name,username',
                'branch:branch_id,branch_name',
            ])
            ->when($from, fn (Builder $q) => $q->whereDate('journal_date', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('journal_date', '<=', $to))
            ->when($voucherType !== '', fn (Builder $q) => $q->where('source_type', $voucherType))
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($accountId, fn (Builder $q) => $q->whereHas('lines', fn ($lq) => $lq->where('account_id', $accountId)))
            ->when($createdBy, fn (Builder $q) => $q->where('created_by', $createdBy))
            ->when($search !== '', function (Builder $q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->where('journal_number', 'like', "%{$search}%")
                        ->orWhere('narration', 'like', "%{$search}%");
                });
            })
            ->orderBy('journal_date')
            ->orderBy('journal_id');
    }

    public function accVouchersPaginated(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->accVouchersQuery($filters)->paginate($perPage);
    }

    /**
     * Resolve company header matching Wholesale Invoice Print (`sales.wholesale.invoices.print` + `letterhead`).
     *
     * @return array{name: string, address: string, vat_no: string, logoDataUri: ?string, logoAssetUrl: ?string}
     */
    public function resolveWholesaleCompanyHeader(): array
    {
        $company = Company::first();

        $name = $company?->company_name
            ?: config('company.name', 'RAYSUT MARKETING & SUPPLY CO LLC.');
        $address = $company?->address
            ?: config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman');
        $vatNo = config('rmsc.company_vat_no', config('company.vat_no', 'OM1100000001'));

        $logoUrl = null;
        $logoDataUri = null;
        $candidates = [];

        $cfgLogo = config('company.logo');
        if ($cfgLogo && file_exists(public_path(ltrim((string) $cfgLogo, '/')))) {
            $candidates[] = public_path(ltrim((string) $cfgLogo, '/'));
            $logoUrl = asset(ltrim((string) $cfgLogo, '/'));
        }
        $candidates[] = public_path('images/rmsc-logo-full.jpg');
        $candidates[] = public_path('images/rmsc-logo-mark-square.png');

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                if (! $logoUrl && str_starts_with($path, public_path())) {
                    $rel = ltrim(str_replace(['\\', public_path()], ['/', ''], $path), '/');
                    $logoUrl = asset($rel);
                }
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'png';
                $mime = match ($ext) {
                    'jpg', 'jpeg' => 'image/jpeg',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                    'svg' => 'image/svg+xml',
                    default => 'image/png',
                };
                $raw = @file_get_contents($path);
                if ($raw !== false) {
                    $logoDataUri = "data:{$mime};base64," . base64_encode($raw);
                    break;
                }
            }
        }

        return [
            'name' => $name,
            'address' => $address,
            'vat_no' => $vatNo,
            'logoDataUri' => $logoDataUri,
            'logoAssetUrl' => $logoUrl,
        ];
    }

    /**
     * Batch-resolve party names (customer/supplier) by source_type + source_id with zero N+1 queries.
     *
     * @return array<string, string>
     */
    protected function resolvePartiesBatch(Collection $entries): array
    {
        $byType = [];
        foreach ($entries as $row) {
            $id = (int) ($row->source_id ?? 0);
            $type = strtoupper((string) ($row->source_type ?? ''));
            if ($id > 0 && $type !== '') {
                $byType[$type][$id] = true;
            }
        }

        $parties = [];

        if (! empty($byType['CUSTOMER_PAYMENT'])) {
            $rows = DB::table('customer_payments as cp')
                ->join('customers as c', 'c.customer_id', '=', 'cp.customer_id')
                ->whereIn('cp.payment_id', array_keys($byType['CUSTOMER_PAYMENT']))
                ->select('cp.payment_id', 'c.customer_name')
                ->get();
            foreach ($rows as $r) {
                $parties['CUSTOMER_PAYMENT:' . $r->payment_id] = $r->customer_name;
            }
        }

        if (! empty($byType['SALES_INVOICE'])) {
            $rows = DB::table('sales_invoices as si')
                ->join('customers as c', 'c.customer_id', '=', 'si.customer_id')
                ->whereIn('si.invoice_id', array_keys($byType['SALES_INVOICE']))
                ->select('si.invoice_id', 'c.customer_name')
                ->get();
            foreach ($rows as $r) {
                $parties['SALES_INVOICE:' . $r->invoice_id] = $r->customer_name;
            }
        }

        if (! empty($byType['RETAIL_SALE'])) {
            $rows = DB::table('retail_sales as rs')
                ->leftJoin('customers as c', 'c.customer_id', '=', 'rs.customer_id')
                ->whereIn('rs.id', array_keys($byType['RETAIL_SALE']))
                ->select('rs.id', 'c.customer_name')
                ->get();
            foreach ($rows as $r) {
                $parties['RETAIL_SALE:' . $r->id] = $r->customer_name ?: 'Walk-in Customer';
            }
        }

        if (! empty($byType['SUPPLIER_PAYMENT'])) {
            $rows = DB::table('supplier_payments as sp')
                ->join('suppliers as s', 's.supplier_id', '=', 'sp.supplier_id')
                ->whereIn('sp.payment_id', array_keys($byType['SUPPLIER_PAYMENT']))
                ->select('sp.payment_id', 's.supplier_name')
                ->get();
            foreach ($rows as $r) {
                $parties['SUPPLIER_PAYMENT:' . $r->payment_id] = $r->supplier_name;
            }
        }

        if (! empty($byType['SUPPLIER_BILL'])) {
            $rows = DB::table('supplier_bills as sb')
                ->join('suppliers as s', 's.supplier_id', '=', 'sb.supplier_id')
                ->whereIn('sb.bill_id', array_keys($byType['SUPPLIER_BILL']))
                ->select('sb.bill_id', 's.supplier_name')
                ->get();
            foreach ($rows as $r) {
                $parties['SUPPLIER_BILL:' . $r->bill_id] = $r->supplier_name;
            }
        }

        if (! empty($byType['GOODS_RECEIPT'])) {
            $rows = DB::table('goods_receipt_notes as grn')
                ->join('purchase_orders as po', 'po.po_id', '=', 'grn.po_id')
                ->join('suppliers as s', 's.supplier_id', '=', 'po.supplier_id')
                ->whereIn('grn.grn_id', array_keys($byType['GOODS_RECEIPT']))
                ->select('grn.grn_id', 's.supplier_name')
                ->get();
            foreach ($rows as $r) {
                $parties['GOODS_RECEIPT:' . $r->grn_id] = $r->supplier_name;
            }
        }

        return $parties;
    }

    protected function applyVoucherCategoryFilter(Builder $query, string $voucherType): Builder
    {
        return match ($voucherType) {
            'MANUAL' => $query->where('source_type', 'MANUAL'),
            'REVERSAL' => $query->where('source_type', 'REVERSAL'),
            'AUTO' => $query->whereNotIn('source_type', ['MANUAL', 'REVERSAL']),
            default => $query->where('source_type', $voucherType),
        };
    }

    protected function cleanZero(float $value): float
    {
        return abs($value) < 0.0005 ? 0.0 : $value;
    }
}
