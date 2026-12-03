<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\TaxAccountMapping;
use App\Models\TaxVatRate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VatReturnService
{
    public function __construct(
        protected ArLedgerService $arLedgerService
    ) {}

    /**
     * Reuse centralized branch visibility scoping.
     *
     * @return array<int, int>|null
     */
    public function resolveAccessibleBranchIds(?User $user = null, ?int $branchFilter = null): ?array
    {
        return $this->arLedgerService->resolveAccessibleBranchIds($user, $branchFilter);
    }

    /**
     * Build the full VAT return payload (Sales Output VAT, Purchases Input VAT, Net VAT, and GL Reconciliation).
     * Each section uses a single grouped query (no per-row queries).
     *
     * @param array<int, int>|null $branchIds
     * @return array{
     *   date_from: string,
     *   date_to: string,
     *   sales_rows: Collection,
     *   purchase_rows: Collection,
     *   has_grn_vat_lines: bool,
     *   totals: array<string, float|int|string>,
     *   reconciliation: array<string, float|bool>
     * }
     */
    public function build(string $dateFrom, string $dateTo, ?array $branchIds = null): array
    {
        $from = Carbon::parse($dateFrom)->toDateString();
        $to = Carbon::parse($dateTo)->toDateString();

        if ($branchIds === []) {
            return $this->emptyPayload($from, $to);
        }

        $rateDirectory = $this->loadRateDirectory();

        $salesRows = $this->querySalesSection($from, $to, $branchIds, $rateDirectory);
        [$purchaseRows, $hasGrnVatLines] = $this->queryPurchasesSection($from, $to, $branchIds, $rateDirectory);

        $salesTaxable = round((float) $salesRows->sum('taxable_value'), 3);
        $outputVat = round((float) $salesRows->sum('vat_amount'), 3);
        $salesDocCount = (int) $salesRows->sum('doc_count');

        $purchasesTaxable = round((float) $purchaseRows->sum('taxable_value'), 3);
        $inputVat = round((float) $purchaseRows->sum('vat_amount'), 3);
        $purchasesDocCount = (int) $purchaseRows->sum('doc_count');

        $netVat = round($outputVat - $inputVat, 3);
        if (abs($netVat) < 0.0005) {
            $netVat = 0.0;
        }

        $ledgerReconciliation = $this->queryLedgerReconciliation($from, $to, $branchIds);
        $ledgerOutputVat = $ledgerReconciliation['output_vat'];
        $ledgerInputVat = $ledgerReconciliation['input_vat'];
        $ledgerNetVat = round($ledgerOutputVat - $ledgerInputVat, 3);
        if (abs($ledgerNetVat) < 0.0005) {
            $ledgerNetVat = 0.0;
        }

        $outputDiff = round($outputVat - $ledgerOutputVat, 3);
        $inputDiff = round($inputVat - $ledgerInputVat, 3);
        $netDiff = round($netVat - $ledgerNetVat, 3);

        return [
            'date_from' => $from,
            'date_to' => $to,
            'sales_rows' => $salesRows,
            'purchase_rows' => $purchaseRows,
            'has_grn_vat_lines' => $hasGrnVatLines,
            'totals' => [
                'sales_taxable' => $salesTaxable,
                'output_vat' => $outputVat,
                'sales_doc_count' => $salesDocCount,
                'purchases_taxable' => $purchasesTaxable,
                'input_vat' => $inputVat,
                'purchases_doc_count' => $purchasesDocCount,
                'net_vat' => $netVat,
                'net_position' => $netVat >= 0 ? 'PAYABLE' : 'REFUNDABLE',
            ],
            'reconciliation' => [
                'ledger_output_vat' => $ledgerOutputVat,
                'ledger_input_vat' => $ledgerInputVat,
                'ledger_net_vat' => $ledgerNetVat,
                'output_diff' => abs($outputDiff) < 0.0005 ? 0.0 : $outputDiff,
                'input_diff' => abs($inputDiff) < 0.0005 ? 0.0 : $inputDiff,
                'net_diff' => abs($netDiff) < 0.0005 ? 0.0 : $netDiff,
                'is_reconciled' => abs($outputDiff) < 0.001 && abs($inputDiff) < 0.001,
            ],
        ];
    }

    /**
     * Load TaxVatRate metadata keyed by rate string (and rate ID) once per request.
     *
     * @return array{byRate: array<string, TaxVatRate>, byId: Collection}
     */
    protected function loadRateDirectory(): array
    {
        $rates = TaxVatRate::query()
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderBy('tax_rate_id')
            ->get();

        $byRate = [];
        foreach ($rates as $rate) {
            if (! in_array(strtoupper((string) $rate->tax_type), TaxPostingService::VAT_TAX_TYPES, true)) {
                continue;
            }
            $key = number_format((float) $rate->rate_percent, 3, '.', '');
            if (! isset($byRate[$key])) {
                $byRate[$key] = $rate;
            }
        }

        return [
            'byRate' => $byRate,
            'byId' => $rates->keyBy('tax_rate_id'),
        ];
    }

    /**
     * Single grouped SQL query across wholesale/harbor/ecommerce invoices, POS/grocery sales,
     * and posted credit notes (negatives), excluding cancelled/voided/draft documents.
     */
    protected function querySalesSection(string $from, string $to, ?array $branchIds, array $rateDirectory): Collection
    {
        $fromStart = Carbon::parse($from)->startOfDay()->format('Y-m-d H:i:s');
        $toEnd = Carbon::parse($to)->endOfDay()->format('Y-m-d H:i:s');

        $invItems = DB::table('sales_invoice_items as sii')
            ->join('sales_invoices as si', 'si.invoice_id', '=', 'sii.invoice_id')
            ->whereNotIn('si.status', ['DRAFT', 'VOIDED', 'CANCELLED'])
            ->whereDate('si.invoice_date', '>=', $from)
            ->whereDate('si.invoice_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('si.branch_id', $branchIds))
            ->selectRaw("
                CASE WHEN si.order_channel = 'HARBOR' THEN 0 ELSE ROUND(COALESCE(sii.vat_rate, 0), 3) END as rate_percent,
                sii.line_total - CASE WHEN si.order_channel = 'HARBOR' THEN 0 ELSE COALESCE(sii.vat_amount, 0) END as taxable_amount,
                CASE WHEN si.order_channel = 'HARBOR' THEN 0 ELSE COALESCE(sii.vat_amount, 0) END as vat_amount,
                (si.invoice_id * 10 + 1) as doc_uid
            ");

        $invPacking = DB::table('sales_invoices as si')
            ->whereNotIn('si.status', ['DRAFT', 'VOIDED', 'CANCELLED'])
            ->where('si.packing_charge', '>=', 0.0005)
            ->whereDate('si.invoice_date', '>=', $from)
            ->whereDate('si.invoice_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('si.branch_id', $branchIds))
            ->selectRaw("
                CASE WHEN si.order_channel = 'HARBOR' THEN 0 ELSE ROUND(COALESCE(si.packing_vat_rate, 0), 3) END as rate_percent,
                si.packing_charge as taxable_amount,
                CASE WHEN si.order_channel = 'HARBOR' THEN 0 ELSE COALESCE(si.packing_vat_amount, 0) END as vat_amount,
                (si.invoice_id * 10 + 1) as doc_uid
            ");

        $posItems = DB::table('retail_sale_items as rsi')
            ->join('retail_sales as rs', 'rs.id', '=', 'rsi.retail_sale_id')
            ->where('rs.status', '=', 'COMPLETED')
            ->where(function ($q) {
                $q->whereNull('rsi.is_free')->orWhere('rsi.is_free', false);
            })
            ->where('rs.created_at', '>=', $fromStart)
            ->where('rs.created_at', '<=', $toEnd)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('rs.branch_id', $branchIds))
            ->selectRaw('
                ROUND(COALESCE(rsi.vat_rate, 0), 3) as rate_percent,
                rsi.line_total - COALESCE(rsi.vat_amount, 0) as taxable_amount,
                COALESCE(rsi.vat_amount, 0) as vat_amount,
                (rs.id * 10 + 2) as doc_uid
            ');

        $creditNotes = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->leftJoin('tax_vat_rates as tvr', 'tvr.tax_rate_id', '=', 'jl.tax_rate_id')
            ->where('je.status', '=', 'POSTED')
            ->whereIn('je.source_type', ['CREDIT_NOTE', 'SALES_CREDIT_NOTE'])
            ->where('jl.vat_type', '=', 'OUTPUT')
            ->whereDate('je.journal_date', '>=', $from)
            ->whereDate('je.journal_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
            ->selectRaw('
                ROUND(COALESCE(tvr.rate_percent, 0), 3) as rate_percent,
                (CASE WHEN jl.debit > 0 THEN -1 ELSE 1 END) * COALESCE(jl.tax_base, 0) as taxable_amount,
                (CASE WHEN jl.debit > 0 THEN -1 ELSE 1 END) * COALESCE(jl.tax_amount, 0) as vat_amount,
                (je.journal_id * 10 + 3) as doc_uid
            ');

        $union = $invItems
            ->unionAll($invPacking)
            ->unionAll($posItems)
            ->unionAll($creditNotes);

        $rows = DB::query()
            ->fromSub($union, 'sales_vat')
            ->selectRaw('
                rate_percent,
                COALESCE(SUM(taxable_amount), 0) as taxable_value,
                COALESCE(SUM(vat_amount), 0) as vat_amount,
                COUNT(DISTINCT doc_uid) as doc_count
            ')
            ->groupBy('rate_percent')
            ->orderByDesc('rate_percent')
            ->get();

        return $rows->map(function ($row) use ($rateDirectory) {
            $rate = round((float) $row->rate_percent, 3);
            $key = number_format($rate, 3, '.', '');
            $meta = $rateDirectory['byRate'][$key] ?? null;

            return [
                'tax_rate_id' => $meta?->tax_rate_id,
                'tax_name' => $meta?->tax_name ?? ($rate > 0 ? "VAT {$rate}%" : 'Zero-Rated / Exempt (0%)'),
                'tax_code' => $meta?->tax_code ?? ($rate > 0 ? 'VAT' : 'ZERO'),
                'rate_percent' => $rate,
                'taxable_value' => round((float) $row->taxable_value, 3),
                'vat_amount' => round((float) $row->vat_amount, 3),
                'doc_count' => (int) $row->doc_count,
            ];
        })->values();
    }

    /**
     * Single grouped SQL query across posted/reversed VAT input journal lines
     * (e.g. goods receipts, debit notes, input VAT vouchers).
     *
     * @return array{0: Collection, 1: bool}
     */
    protected function queryPurchasesSection(string $from, string $to, ?array $branchIds, array $rateDirectory): array
    {
        $rows = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->leftJoin('tax_vat_rates as tvr', 'tvr.tax_rate_id', '=', 'jl.tax_rate_id')
            ->whereIn('je.status', ['POSTED', 'REVERSED'])
            ->where('jl.vat_type', '=', 'INPUT')
            ->whereDate('je.journal_date', '>=', $from)
            ->whereDate('je.journal_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
            ->selectRaw("
                jl.tax_rate_id,
                ROUND(COALESCE(tvr.rate_percent, 0), 3) as rate_percent,
                COALESCE(SUM((CASE WHEN jl.credit > 0 THEN -1 ELSE 1 END) * COALESCE(jl.tax_base, 0)), 0) as taxable_value,
                COALESCE(SUM((CASE WHEN jl.credit > 0 THEN -1 ELSE 1 END) * COALESCE(jl.tax_amount, 0)), 0) as vat_amount,
                COUNT(DISTINCT je.journal_id) as doc_count,
                COALESCE(SUM(CASE WHEN je.source_type = 'GOODS_RECEIPT' THEN 1 ELSE 0 END), 0) as grn_vat_lines
            ")
            ->groupBy('jl.tax_rate_id', 'tvr.rate_percent')
            ->orderByDesc('rate_percent')
            ->get();

        $hasGrnVatLines = false;

        $mapped = $rows->map(function ($row) use ($rateDirectory, &$hasGrnVatLines) {
            if ((int) ($row->grn_vat_lines ?? 0) > 0) {
                $hasGrnVatLines = true;
            }

            $rate = round((float) $row->rate_percent, 3);
            $meta = $row->tax_rate_id
                ? $rateDirectory['byId']->get((int) $row->tax_rate_id)
                : ($rateDirectory['byRate'][number_format($rate, 3, '.', '')] ?? null);

            return [
                'tax_rate_id' => $row->tax_rate_id ? (int) $row->tax_rate_id : $meta?->tax_rate_id,
                'tax_name' => $meta?->tax_name ?? ($rate > 0 ? "Input VAT {$rate}%" : 'Zero-Rated / Exempt (0%)'),
                'tax_code' => $meta?->tax_code ?? ($rate > 0 ? 'VAT' : 'ZERO'),
                'rate_percent' => $rate,
                'taxable_value' => round((float) $row->taxable_value, 3),
                'vat_amount' => round((float) $row->vat_amount, 3),
                'doc_count' => (int) $row->doc_count,
            ];
        })->values();

        return [$mapped, $hasGrnVatLines];
    }

    /**
     * Single aggregate query summing GL movements on all configured Output and Input VAT accounts.
     *
     * @return array{output_vat: float, input_vat: float}
     */
    protected function queryLedgerReconciliation(string $from, string $to, ?array $branchIds): array
    {
        $hasRateOut = Schema::hasColumn('tax_vat_rates', 'output_account_id');
        $hasRateIn = Schema::hasColumn('tax_vat_rates', 'input_account_id');

        $outputIds = collect()
            ->when($hasRateOut, fn ($c) => $c->merge(TaxVatRate::whereNotNull('output_account_id')->pluck('output_account_id')))
            ->merge(TaxAccountMapping::whereNotNull('output_account_id')->pluck('output_account_id'))
            ->merge(ChartOfAccount::where('account_code', '2120')->pluck('account_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $inputIds = collect()
            ->when($hasRateIn, fn ($c) => $c->merge(TaxVatRate::whereNotNull('input_account_id')->pluck('input_account_id')))
            ->merge(TaxAccountMapping::whereNotNull('input_account_id')->pluck('input_account_id'))
            ->merge(ChartOfAccount::where('account_code', '1150')->pluck('account_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $allIds = array_values(array_unique(array_merge($outputIds, $inputIds)));
        if (empty($allIds)) {
            return ['output_vat' => 0.0, 'input_vat' => 0.0];
        }

        $outList = empty($outputIds) ? '0' : implode(',', $outputIds);
        $inList = empty($inputIds) ? '0' : implode(',', $inputIds);

        $row = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->whereIn('je.status', ['POSTED', 'REVERSED'])
            ->whereIn('jl.account_id', $allIds)
            ->whereDate('je.journal_date', '>=', $from)
            ->whereDate('je.journal_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
            ->selectRaw("
                COALESCE(SUM(CASE WHEN jl.account_id IN ({$outList}) THEN (jl.credit - jl.debit) ELSE 0 END), 0) as output_vat,
                COALESCE(SUM(CASE WHEN jl.account_id IN ({$inList}) THEN (jl.debit - jl.credit) ELSE 0 END), 0) as input_vat
            ")
            ->first();

        $out = round((float) ($row->output_vat ?? 0), 3);
        $in = round((float) ($row->input_vat ?? 0), 3);

        return [
            'output_vat' => abs($out) < 0.0005 ? 0.0 : $out,
            'input_vat' => abs($in) < 0.0005 ? 0.0 : $in,
        ];
    }

    protected function emptyPayload(string $from, string $to): array
    {
        return [
            'date_from' => $from,
            'date_to' => $to,
            'sales_rows' => collect(),
            'purchase_rows' => collect(),
            'has_grn_vat_lines' => false,
            'totals' => [
                'sales_taxable' => 0.0,
                'output_vat' => 0.0,
                'sales_doc_count' => 0,
                'purchases_taxable' => 0.0,
                'input_vat' => 0.0,
                'purchases_doc_count' => 0,
                'net_vat' => 0.0,
                'net_position' => 'PAYABLE',
            ],
            'reconciliation' => [
                'ledger_output_vat' => 0.0,
                'ledger_input_vat' => 0.0,
                'ledger_net_vat' => 0.0,
                'output_diff' => 0.0,
                'input_diff' => 0.0,
                'net_diff' => 0.0,
                'is_reconciled' => true,
            ],
        ];
    }
}
