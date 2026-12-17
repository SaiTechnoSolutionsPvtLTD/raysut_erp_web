<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\FiscalYear;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FinancialStatementsService
{
    public const COUNTED_STATUSES = ['POSTED', 'REVERSED'];

    public function __construct(
        protected ArLedgerService $arLedgerService,
        protected CurrencyService $currencyService
    ) {}

    /**
     * @return array<int, int>|null
     */
    public function resolveAccessibleBranchIds(?User $user = null, ?int $branchFilter = null): ?array
    {
        return $this->arLedgerService->resolveAccessibleBranchIds($user, $branchFilter);
    }

    public function resolveBranchLabel(?array $branchIds, ?int $branchFilter = null): string
    {
        if ($branchFilter) {
            $b = Branch::find($branchFilter);

            return $b ? "{$b->branch_code} — {$b->branch_name}" : "Branch #{$branchFilter}";
        }

        if (is_array($branchIds)) {
            if (empty($branchIds)) {
                return 'No Accessible Branches';
            }
            if (count($branchIds) === 1) {
                $b = Branch::find($branchIds[0]);

                return $b ? "{$b->branch_code} — {$b->branch_name}" : "Branch #{$branchIds[0]}";
            }
        }

        return 'All Accessible Branches';
    }

    /**
     * Resolve fiscal year start date containing $date, falling back to calendar year start.
     */
    public function fiscalYearStartFor(string $date): string
    {
        $dateStr = Carbon::parse($date)->toDateString();

        $fy = FiscalYear::query()
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->orderByDesc('start_date')
            ->first();

        return $fy?->start_date?->toDateString() ?? Carbon::parse($dateStr)->startOfYear()->toDateString();
    }

    /**
     * Build Trial Balance in either 'detailed' (posting accounts) or 'summary' (summary account groups).
     *
     * Opening = all movements before $from for Balance Sheet accounts (ASSET, LIABILITY, EQUITY),
     * and fiscal-year-start to day-before-$from for INCOME and EXPENSE accounts.
     *
     * @param  array<int, int>|null  $branchIds
     */
    public function trialBalance(
        string $dateFrom,
        string $dateTo,
        ?array $branchIds = null,
        string $level = 'detailed',
        bool $showZeroBalances = false
    ): array {
        $from = Carbon::parse($dateFrom)->toDateString();
        $to = Carbon::parse($dateTo)->toDateString();
        $fyStart = $this->fiscalYearStartFor($from);
        $level = $level === 'summary' ? 'summary' : 'detailed';

        $accounts = ChartOfAccount::with(['accountType', 'group'])
            ->orderBy('account_code')
            ->get();

        $aggregates = collect();
        if ($branchIds !== []) {
            $aggregates = DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
                ->join('chart_of_accounts as coa', 'coa.account_id', '=', 'jl.account_id')
                ->join('account_types as at', 'at.account_type_id', '=', 'coa.account_type_id')
                ->whereIn('je.status', self::COUNTED_STATUSES)
                ->whereDate('je.journal_date', '<=', $to)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
                ->selectRaw(
                    "jl.account_id,
                     COALESCE(SUM(
                        CASE
                            WHEN at.type_code IN ('INCOME', 'EXPENSE')
                                THEN CASE WHEN DATE(je.journal_date) >= ? AND DATE(je.journal_date) < ? THEN (jl.debit - jl.credit) ELSE 0 END
                            ELSE CASE WHEN DATE(je.journal_date) < ? THEN (jl.debit - jl.credit) ELSE 0 END
                        END
                     ), 0) as opening_net,
                     COALESCE(SUM(CASE WHEN DATE(je.journal_date) >= ? AND DATE(je.journal_date) <= ? THEN jl.debit ELSE 0 END), 0) as period_debit,
                     COALESCE(SUM(CASE WHEN DATE(je.journal_date) >= ? AND DATE(je.journal_date) <= ? THEN jl.credit ELSE 0 END), 0) as period_credit",
                    [$fyStart, $from, $from, $from, $to, $from, $to]
                )
                ->groupBy('jl.account_id')
                ->get()
                ->keyBy('account_id');
        }

        // Build numeric node values for all accounts (posting + rolled-up groups)
        $byId = $accounts->keyBy('account_id');
        $childrenByParent = $accounts->groupBy(fn (ChartOfAccount $a) => (int) ($a->parent_account_id ?? 0));

        $computeNode = function (int $accountId) use (&$computeNode, $byId, $childrenByParent, $aggregates): array {
            /** @var ChartOfAccount $acc */
            $acc = $byId->get($accountId);
            $children = $childrenByParent->get($accountId, collect());

            $ownAgg = $aggregates->get($accountId);
            $openingNet = $this->cleanZero(round((float) ($ownAgg->opening_net ?? 0), 3));
            $periodDebit = $this->cleanZero(round((float) ($ownAgg->period_debit ?? 0), 3));
            $periodCredit = $this->cleanZero(round((float) ($ownAgg->period_credit ?? 0), 3));

            foreach ($children as $child) {
                $childCalc = $computeNode((int) $child->account_id);
                $openingNet = $this->cleanZero(round($openingNet + $childCalc['opening_net'], 3));
                $periodDebit = $this->cleanZero(round($periodDebit + $childCalc['period_debit'], 3));
                $periodCredit = $this->cleanZero(round($periodCredit + $childCalc['period_credit'], 3));
            }

            $closingNet = $this->cleanZero(round($openingNet + $periodDebit - $periodCredit, 3));

            return [
                'account_id' => (int) $acc->account_id,
                'account_code' => $acc->account_code,
                'account_name' => $acc->account_name,
                'type_code' => strtoupper((string) ($acc->accountType?->type_code ?? '')),
                'is_group' => (bool) $acc->is_group,
                'parent_account_id' => $acc->parent_account_id ? (int) $acc->parent_account_id : null,
                'opening_net' => $openingNet,
                'opening_debit' => $openingNet > 0 ? $openingNet : 0.0,
                'opening_credit' => $openingNet < 0 ? abs($openingNet) : 0.0,
                'period_debit' => $periodDebit,
                'period_credit' => $periodCredit,
                'closing_net' => $closingNet,
                'closing_debit' => $closingNet > 0 ? $closingNet : 0.0,
                'closing_credit' => $closingNet < 0 ? abs($closingNet) : 0.0,
            ];
        };

        $nodeStats = [];
        foreach ($accounts as $acc) {
            $nodeStats[(int) $acc->account_id] = $computeNode((int) $acc->account_id);
        }

        // Grand totals ALWAYS come from non-overlapping leaf posting accounts
        $postingNodes = collect($nodeStats)->filter(fn (array $n) => ! $n['is_group']);
        $totalOpeningNet = $this->cleanZero(round((float) $postingNodes->sum('opening_net'), 3));
        $totalPeriodDebit = $this->cleanZero(round((float) $postingNodes->sum('period_debit'), 3));
        $totalPeriodCredit = $this->cleanZero(round((float) $postingNodes->sum('period_credit'), 3));
        $totalClosingDebit = $this->cleanZero(round((float) $postingNodes->sum('closing_debit'), 3));
        $totalClosingCredit = $this->cleanZero(round((float) $postingNodes->sum('closing_credit'), 3));

        $rows = collect();

        if ($level === 'summary') {
            // Partition by summary group: groups that have direct posting children (or top-level group without sub-groups)
            $summaryGroups = $accounts->filter(function (ChartOfAccount $acc) use ($childrenByParent) {
                if (! $acc->is_group) {
                    return false;
                }
                $kids = $childrenByParent->get((int) $acc->account_id, collect());

                return $kids->contains(fn (ChartOfAccount $k) => ! $k->is_group)
                    || $acc->parent_account_id === null && $kids->isEmpty();
            });

            foreach ($summaryGroups as $grp) {
                $row = $nodeStats[(int) $grp->account_id];
                $row['depth'] = $grp->parent_account_id ? 1 : 0;
                $row['group_name'] = $grp->group?->group_name ?? $grp->account_name;
                if ($showZeroBalances || $this->rowHasActivity($row)) {
                    $rows->push($row);
                }
            }
        } else {
            // Detailed: traverse tree hierarchy emitting group headers + indented posting rows
            $walkTree = function (int $parentId, int $depth) use (&$walkTree, $childrenByParent, $nodeStats, $showZeroBalances, $rows): void {
                $kids = $childrenByParent->get($parentId, collect());
                foreach ($kids as $acc) {
                    $row = $nodeStats[(int) $acc->account_id];
                    $row['depth'] = $depth;

                    $hasActivity = $this->rowHasActivity($row);
                    if (! $showZeroBalances && ! $hasActivity) {
                        continue;
                    }

                    $rows->push($row);
                    if ($acc->is_group) {
                        $walkTree((int) $acc->account_id, $depth + 1);
                    }
                }
            };
            $walkTree(0, 0);
        }

        $closingDiff = $this->cleanZero(round($totalClosingDebit - $totalClosingCredit, 3));
        $periodDiff = $this->cleanZero(round($totalPeriodDebit - $totalPeriodCredit, 3));

        return [
            'date_from' => $from,
            'date_to' => $to,
            'fy_start' => $fyStart,
            'level' => $level,
            'show_zero' => $showZeroBalances,
            'rows' => $rows->values(),
            'totals' => [
                'opening_net' => $totalOpeningNet,
                'period_debit' => $totalPeriodDebit,
                'period_credit' => $totalPeriodCredit,
                'closing_debit' => $totalClosingDebit,
                'closing_credit' => $totalClosingCredit,
                'period_diff' => $periodDiff,
                'closing_diff' => $closingDiff,
                'is_balanced' => abs($closingDiff) < 0.001 && abs($periodDiff) < 0.001,
            ],
        ];
    }

    /**
     * Build GL Enquiry with monthly breakup and optional selected month detail lines.
     * Supports BOTH posting accounts and group accounts (summing descendant children).
     *
     * @param  array<int, int>|null  $branchIds
     */
    public function glEnquiry(
        int $accountId,
        string $dateFrom,
        string $dateTo,
        ?array $branchIds = null,
        ?string $selectedMonth = null
    ): array {
        $account = ChartOfAccount::with('accountType')->findOrFail($accountId);
        $normalBalance = strtoupper((string) ($account->accountType?->normal_balance ?? 'DEBIT'));
        $baseCode = $this->currencyService->getBaseCurrencyCode();

        $from = Carbon::parse($dateFrom)->toDateString();
        $to = Carbon::parse($dateTo)->toDateString();

        $targetIds = $this->resolveDescendantAccountIds($accountId);

        $emptyResult = [
            'account' => $account,
            'target_account_ids' => $targetIds,
            'is_group_account' => (bool) $account->is_group,
            'normal_balance' => $normalBalance,
            'base_currency' => $baseCode,
            'date_from' => $from,
            'date_to' => $to,
            'opening_balance' => 0.0,
            'opening_side' => $normalBalance === 'CREDIT' ? 'Cr' : 'Dr',
            'months' => collect(),
            'totals' => [
                'debit' => 0.0,
                'credit' => 0.0,
                'net' => 0.0,
                'closing_balance' => 0.0,
                'closing_side' => $normalBalance === 'CREDIT' ? 'Cr' : 'Dr',
            ],
            'selected_month' => $selectedMonth,
            'month_opening' => 0.0,
            'month_opening_side' => $normalBalance === 'CREDIT' ? 'Cr' : 'Dr',
            'entries' => collect(),
        ];

        if ($branchIds === [] || empty($targetIds)) {
            return $emptyResult;
        }

        // Opening balance strictly before $from
        $openingRow = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->whereIn('jl.account_id', $targetIds)
            ->whereIn('je.status', self::COUNTED_STATUSES)
            ->whereDate('je.journal_date', '<', $from)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
            ->selectRaw('COALESCE(SUM(jl.debit), 0) as total_debit, COALESCE(SUM(jl.credit), 0) as total_credit')
            ->first();

        $openDr = round((float) ($openingRow->total_debit ?? 0), 3);
        $openCr = round((float) ($openingRow->total_credit ?? 0), 3);
        $openingBalance = $this->signedByNormal($openDr, $openCr, $normalBalance);

        // Monthly grouped SQL query (works on MySQL and SQLite)
        $driver = DB::connection()->getDriverName();
        $monthExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', je.journal_date)"
            : "DATE_FORMAT(je.journal_date, '%Y-%m')";

        $monthlyAgg = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->whereIn('jl.account_id', $targetIds)
            ->whereIn('je.status', self::COUNTED_STATUSES)
            ->whereDate('je.journal_date', '>=', $from)
            ->whereDate('je.journal_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
            ->selectRaw("{$monthExpr} as ym, COALESCE(SUM(jl.debit), 0) as total_debit, COALESCE(SUM(jl.credit), 0) as total_credit, COUNT(DISTINCT je.journal_id) as doc_count")
            ->groupByRaw($monthExpr)
            ->get()
            ->keyBy('ym');

        $months = collect();
        $cursor = Carbon::parse($from)->startOfMonth();
        $endMonth = Carbon::parse($to)->startOfMonth();
        $running = $openingBalance;
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        while ($cursor->lte($endMonth)) {
            $ym = $cursor->format('Y-m');
            $agg = $monthlyAgg->get($ym);

            $dr = $this->cleanZero(round((float) ($agg->total_debit ?? 0), 3));
            $cr = $this->cleanZero(round((float) ($agg->total_credit ?? 0), 3));
            $netSigned = $this->signedByNormal($dr, $cr, $normalBalance);
            $monthOpening = $running;
            $running = $this->cleanZero(round($running + $netSigned, 3));

            $totalDebit = $this->cleanZero(round($totalDebit + $dr, 3));
            $totalCredit = $this->cleanZero(round($totalCredit + $cr, 3));

            $months->push([
                'ym' => $ym,
                'month_label' => $cursor->format('F Y'),
                'opening_balance' => $monthOpening,
                'debit' => $dr,
                'credit' => $cr,
                'net' => $netSigned,
                'closing_balance' => $running,
                'closing_side' => $this->balanceSide($running, $normalBalance),
                'doc_count' => (int) ($agg->doc_count ?? 0),
            ]);

            $cursor->addMonthNoOverflow();
        }

        $entries = collect();
        $monthOpening = $openingBalance;
        $hasValidMonth = $selectedMonth && preg_match('/^\d{4}-\d{2}$/', $selectedMonth);
        if ($hasValidMonth) {
            $monthInfo = $months->firstWhere('ym', $selectedMonth);
            $monthOpening = $monthInfo['opening_balance'] ?? $openingBalance;

            $mStart = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth()->toDateString();
            $mEnd = Carbon::createFromFormat('Y-m', $selectedMonth)->endOfMonth()->toDateString();
            $clipFrom = max($from, $mStart);
            $clipTo = min($to, $mEnd);
        } else {
            $clipFrom = $from;
            $clipTo = $to;
        }

        if ($clipFrom <= $clipTo) {
            $selectCols = [
                'jl.journal_line_id',
                'jl.journal_id',
                'jl.debit',
                'jl.credit',
                'jl.narration as line_narration',
                'coa.account_code',
                'coa.account_name',
                'je.journal_number',
                'je.journal_date',
                'je.source_type',
                'je.source_id',
                'je.status',
                'je.narration as entry_narration',
            ];
            $hasPayeeName = Schema::hasColumn('journal_entries', 'payee_name');
            if ($hasPayeeName) {
                $selectCols[] = 'je.payee_name';
            }

            $rawRows = DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
                ->join('chart_of_accounts as coa', 'coa.account_id', '=', 'jl.account_id')
                ->whereIn('jl.account_id', $targetIds)
                ->whereIn('je.status', self::COUNTED_STATUSES)
                ->whereDate('je.journal_date', '>=', $clipFrom)
                ->whereDate('je.journal_date', '<=', $clipTo)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
                ->orderBy('je.journal_date')
                ->orderBy('je.journal_id')
                ->orderBy('jl.journal_line_id')
                ->select($selectCols)
                ->get();

            $partyMap = $this->resolvePartiesBatch($rawRows);
            $entryRunning = $monthOpening;

            foreach ($rawRows as $r) {
                $dr = $this->cleanZero(round((float) $r->debit, 3));
                $cr = $this->cleanZero(round((float) $r->credit, 3));
                $delta = $normalBalance === 'CREDIT' ? ($cr - $dr) : ($dr - $cr);
                $entryRunning = $this->cleanZero(round($entryRunning + $delta, 3));

                $src = strtoupper((string) ($r->source_type ?: 'MANUAL'));
                $srcId = $r->source_id ? (int) $r->source_id : null;
                $voucherNo = $r->journal_number ?: ('JV #' . $r->journal_id);
                $partyKey = $src . ':' . (int) ($srcId ?? 0);
                $payeeFallback = $hasPayeeName ? ($r->payee_name ?? null) : null;
                $party = $partyMap[$partyKey] ?? ($payeeFallback ?: '—');

                $entries->push([
                    'journal_line_id' => (int) $r->journal_line_id,
                    'journal_id' => (int) $r->journal_id,
                    'date' => Carbon::parse($r->journal_date)->toDateString(),
                    'voucher_no' => $voucherNo,
                    'source_type' => $src,
                    'source_id' => $srcId,
                    'source_url' => $this->resolveSourceLink($src, $srcId, $r->journal_number, (int) $r->journal_id),
                    'account_code' => $r->account_code,
                    'account_name' => $r->account_name,
                    'narration' => trim((string) ($r->line_narration ?: $r->entry_narration ?: '')) ?: '—',
                    'party' => $party,
                    'status' => $r->status,
                    'debit' => $dr,
                    'credit' => $cr,
                    'running_balance' => $entryRunning,
                    'running_side' => $this->balanceSide($entryRunning, $normalBalance),
                ]);
            }
        }

        $closingNet = $running;

        return [
            'account' => $account,
            'target_account_ids' => $targetIds,
            'is_group_account' => (bool) $account->is_group,
            'normal_balance' => $normalBalance,
            'base_currency' => $baseCode,
            'date_from' => $from,
            'date_to' => $to,
            'opening_balance' => $openingBalance,
            'opening_side' => $this->balanceSide($openingBalance, $normalBalance),
            'months' => $months,
            'totals' => [
                'debit' => $totalDebit,
                'credit' => $totalCredit,
                'net' => $this->signedByNormal($totalDebit, $totalCredit, $normalBalance),
                'closing_balance' => $closingNet,
                'closing_side' => $this->balanceSide($closingNet, $normalBalance),
            ],
            'selected_month' => $selectedMonth,
            'month_opening' => $monthOpening,
            'month_opening_side' => $this->balanceSide($monthOpening, $normalBalance),
            'entries' => $entries,
        ];
    }

    /**
     * Resolve link URL to source document with safe fallback to Journal Entries screen.
     */
    public function resolveSourceLink(?string $sourceType, ?int $sourceId, ?string $journalNumber = null, ?int $journalId = null): string
    {
        $src = strtoupper(trim((string) ($sourceType ?: 'MANUAL')));
        $id = (int) ($sourceId ?? 0);

        return match ($src) {
            'SALES_INVOICE' => $id > 0
                ? route('wholesale.invoices.show', $id)
                : route('finance.journal-entries', ['search' => $journalNumber ?: $journalId]),
            'RETAIL_SALE' => $id > 0
                ? route('pos.sales.show', $id)
                : route('finance.journal-entries', ['search' => $journalNumber ?: $journalId]),
            'GOODS_RECEIPT' => route('purchase-import.grns'),
            'SUPPLIER_BILL', 'SUPPLIER_PAYMENT' => route('finance.supplier-bills'),
            'CUSTOMER_PAYMENT' => route('finance.customer-ledger'),
            'CASH_PAYMENT', 'BANK_PAYMENT', 'CASH_RECEIPT', 'BANK_RECEIPT', 'CONTRA', 'PETTY_CASH' => route('finance.vouchers', ['search' => $journalNumber ?: $journalId]),
            default => route('finance.journal-entries', ['search' => $journalNumber ?: $journalId]),
        };
    }

    /**
     * Build Profit & Loss Statement over [$dateFrom .. $dateTo] using CoA account types & hierarchy.
     *
     * Classification from real CoA:
     * - Cost of Sales: EXPENSE accounts under 5100 (Direct Costs / COGS) or account_group "Cost of Goods Sold"
     * - Other Income/Expense: INCOME/EXPENSE accounts under 4200 (Other Gains & Losses, incl. 4210 Exchange Gain/Loss)
     * - Operating Income: remaining INCOME accounts (under 4100 Operating Revenue)
     * - Operating Expenses: remaining EXPENSE accounts (under 5200 Operating Expenses)
     *
     * @param  array<int, int>|null  $branchIds
     */
    public function profitAndLoss(string $dateFrom, string $dateTo, ?array $branchIds = null): array
    {
        $from = Carbon::parse($dateFrom)->toDateString();
        $to = Carbon::parse($dateTo)->toDateString();

        $accounts = ChartOfAccount::with(['accountType', 'group', 'parent'])
            ->whereHas('accountType', fn ($q) => $q->whereIn('type_code', ['INCOME', 'EXPENSE']))
            ->orderBy('account_code')
            ->get();

        $aggregates = collect();
        if ($branchIds !== []) {
            $aggregates = DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
                ->join('chart_of_accounts as coa', 'coa.account_id', '=', 'jl.account_id')
                ->join('account_types as at', 'at.account_type_id', '=', 'coa.account_type_id')
                ->whereIn('je.status', self::COUNTED_STATUSES)
                ->whereIn('at.type_code', ['INCOME', 'EXPENSE'])
                ->whereDate('je.journal_date', '>=', $from)
                ->whereDate('je.journal_date', '<=', $to)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
                ->selectRaw('jl.account_id, COALESCE(SUM(jl.debit), 0) as total_debit, COALESCE(SUM(jl.credit), 0) as total_credit')
                ->groupBy('jl.account_id')
                ->get()
                ->keyBy('account_id');
        }

        $byId = $accounts->keyBy('account_id');

        $incomeBuckets = [];
        $cogsBuckets = [];
        $opexBuckets = [];
        $otherBuckets = [];

        foreach ($accounts->where('is_group', false) as $acc) {
            $agg = $aggregates->get($acc->account_id);
            $dr = round((float) ($agg->total_debit ?? 0), 3);
            $cr = round((float) ($agg->total_credit ?? 0), 3);

            $typeCode = strtoupper((string) ($acc->accountType?->type_code ?? ''));
            $section = $this->classifyPnlSection($acc, $byId, $typeCode);

            // Credit-normal net (positive = gain/income) for INCOME & OTHER; Debit-normal net (positive = cost) for COGS (DIRECT) & OPEX (INDIRECT)
            $amount = in_array($section, ['INCOME', 'OTHER'], true)
                ? $this->cleanZero(round($cr - $dr, 3))
                : $this->cleanZero(round($dr - $cr, 3));

            $groupNode = $this->resolveSectionGroup($acc, $byId);
            $groupKey = $groupNode ? (string) $groupNode->account_id : 'misc';
            $groupTitle = $groupNode?->account_name ?? ($acc->group?->group_name ?: 'General');
            $groupCode = $groupNode?->account_code ?? '';

            $target = match ($section) {
                'INCOME' => 'incomeBuckets',
                'COGS' => 'cogsBuckets',
                'OPEX' => 'opexBuckets',
                default => 'otherBuckets',
            };

            if (! isset(${$target}[$groupKey])) {
                ${$target}[$groupKey] = [
                    'group_id' => $groupNode?->account_id,
                    'group_code' => $groupCode,
                    'group_name' => $groupTitle,
                    'accounts' => [],
                    'subtotal' => 0.0,
                ];
            }

            if (abs($amount) >= 0.0005 || abs($dr) >= 0.0005 || abs($cr) >= 0.0005) {
                ${$target}[$groupKey]['accounts'][] = [
                    'account_id' => (int) $acc->account_id,
                    'account_code' => $acc->account_code,
                    'account_name' => $acc->account_name,
                    'cost_nature' => $section === 'COGS' ? 'DIRECT' : ($section === 'OPEX' ? 'INDIRECT' : null),
                    'amount' => $amount,
                ];
            }

            ${$target}[$groupKey]['subtotal'] = $this->cleanZero(round(${$target}[$groupKey]['subtotal'] + $amount, 3));
        }

        $totalIncome = $this->cleanZero(round(array_sum(array_column($incomeBuckets, 'subtotal')), 3));
        $totalCogs = $this->cleanZero(round(array_sum(array_column($cogsBuckets, 'subtotal')), 3));
        $grossProfit = $this->cleanZero(round($totalIncome - $totalCogs, 3));
        $totalOpex = $this->cleanZero(round(array_sum(array_column($opexBuckets, 'subtotal')), 3));
        $totalOther = $this->cleanZero(round(array_sum(array_column($otherBuckets, 'subtotal')), 3));
        $netProfit = $this->cleanZero(round($grossProfit - $totalOpex + $totalOther, 3));

        $attachPct = function (array $buckets) use ($totalIncome): Collection {
            return collect($buckets)
                ->filter(fn ($g) => ! empty($g['accounts']) || abs($g['subtotal']) >= 0.0005)
                ->map(function (array $g) use ($totalIncome) {
                    $g['pct_of_income'] = $this->pctOfIncome($g['subtotal'], $totalIncome);
                    $g['accounts'] = collect($g['accounts'])->map(function (array $a) use ($totalIncome) {
                        $a['pct_of_income'] = $this->pctOfIncome($a['amount'], $totalIncome);

                        return $a;
                    })->values()->all();

                    return $g;
                })
                ->sortBy('group_code')
                ->values();
        };

        $incomeGroups = $attachPct($incomeBuckets);
        $directGroups = $attachPct($cogsBuckets);
        $indirectGroups = $attachPct($opexBuckets);
        $otherGroups = $attachPct($otherBuckets);

        $flattenAccounts = fn (Collection $groups): array => $groups
            ->flatMap(fn (array $g) => $g['accounts'])
            ->values()
            ->all();

        $totalAllIncome = $this->cleanZero(round($totalIncome + $totalOther, 3));
        $totalExpenses = $this->cleanZero(round($totalCogs + $totalOpex, 3));
        $tradingSideTotal = $this->cleanZero(round($totalCogs + ($grossProfit > 0 ? $grossProfit : 0.0), 3));
        $pnlLeftSideTotal = $this->cleanZero(round(($grossProfit < 0 ? abs($grossProfit) : 0.0) + $totalOpex + ($netProfit > 0 ? $netProfit : 0.0), 3));
        $tLeftTotal = $this->cleanZero(round($totalExpenses + ($netProfit > 0 ? $netProfit : 0.0), 3));
        $tRightTotal = $this->cleanZero(round($totalAllIncome + ($netProfit < 0 ? abs($netProfit) : 0.0), 3));

        return [
            'date_from' => $from,
            'date_to' => $to,
            'income_groups' => $incomeGroups,
            'cogs_groups' => $directGroups,
            'opex_groups' => $indirectGroups,
            'other_groups' => $otherGroups,
            'income' => [
                'operating_groups' => $incomeGroups,
                'other_groups' => $otherGroups,
                'accounts' => array_merge($flattenAccounts($incomeGroups), $flattenAccounts($otherGroups)),
                'operating_total' => $totalIncome,
                'other_total' => $totalOther,
                'total' => $totalAllIncome,
                'pct_of_income' => abs($totalIncome) >= 0.0005 ? 100.00 : null,
            ],
            'direct_costs' => [
                'groups' => $directGroups,
                'accounts' => $flattenAccounts($directGroups),
                'total' => $totalCogs,
                'pct_of_income' => $this->pctOfIncome($totalCogs, $totalIncome),
            ],
            'gross_profit' => [
                'amount' => $grossProfit,
                'is_loss' => $grossProfit < 0,
                'carried_amount' => abs($grossProfit),
                'pct_of_income' => $this->pctOfIncome($grossProfit, $totalIncome),
            ],
            'indirect_costs' => [
                'groups' => $indirectGroups,
                'accounts' => $flattenAccounts($indirectGroups),
                'total' => $totalOpex,
                'pct_of_income' => $this->pctOfIncome($totalOpex, $totalIncome),
            ],
            'net_profit' => [
                'amount' => $netProfit,
                'is_loss' => $netProfit < 0,
                'display_amount' => abs($netProfit),
                'pct_of_income' => $this->pctOfIncome($netProfit, $totalIncome),
            ],
            'totals' => [
                'income' => $totalIncome,
                'income_pct' => abs($totalIncome) >= 0.0005 ? 100.00 : null,
                'cogs' => $totalCogs,
                'cogs_pct' => $this->pctOfIncome($totalCogs, $totalIncome),
                'direct_costs' => $totalCogs,
                'direct_costs_pct' => $this->pctOfIncome($totalCogs, $totalIncome),
                'gross_profit' => $grossProfit,
                'gross_profit_pct' => $this->pctOfIncome($grossProfit, $totalIncome),
                'opex' => $totalOpex,
                'opex_pct' => $this->pctOfIncome($totalOpex, $totalIncome),
                'indirect_costs' => $totalOpex,
                'indirect_costs_pct' => $this->pctOfIncome($totalOpex, $totalIncome),
                'other' => $totalOther,
                'other_pct' => $this->pctOfIncome($totalOther, $totalIncome),
                'total_income' => $totalAllIncome,
                'total_expenses' => $totalExpenses,
                'trading_side_total' => $tradingSideTotal,
                'pnl_side_total' => $pnlLeftSideTotal,
                't_left_total' => $tLeftTotal,
                't_right_total' => $tRightTotal,
                't_is_balanced' => abs($tLeftTotal - $tRightTotal) < 0.0005,
                'net_profit' => $netProfit,
                'net_profit_pct' => $this->pctOfIncome($netProfit, $totalIncome),
            ],
        ];
    }

    /**
     * Build Balance Sheet as of $asOfDate with Current Year Profit (fyStart .. asOfDate).
     *
     * @param  array<int, int>|null  $branchIds
     */
    public function balanceSheet(string $asOfDate, ?array $branchIds = null): array
    {
        $asOf = Carbon::parse($asOfDate)->toDateString();
        $fyStart = $this->fiscalYearStartFor($asOf);

        $accounts = ChartOfAccount::with(['accountType', 'group', 'parent'])
            ->orderBy('account_code')
            ->get();

        $aggregates = collect();
        if ($branchIds !== []) {
            $aggregates = DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
                ->join('chart_of_accounts as coa', 'coa.account_id', '=', 'jl.account_id')
                ->join('account_types as at', 'at.account_type_id', '=', 'coa.account_type_id')
                ->whereIn('je.status', self::COUNTED_STATUSES)
                ->whereDate('je.journal_date', '<=', $asOf)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
                ->selectRaw(
                    "jl.account_id,
                     COALESCE(SUM(CASE WHEN at.type_code IN ('INCOME', 'EXPENSE') THEN (CASE WHEN DATE(je.journal_date) >= ? THEN jl.debit ELSE 0 END) ELSE jl.debit END), 0) as total_debit,
                     COALESCE(SUM(CASE WHEN at.type_code IN ('INCOME', 'EXPENSE') THEN (CASE WHEN DATE(je.journal_date) >= ? THEN jl.credit ELSE 0 END) ELSE jl.credit END), 0) as total_credit",
                    [$fyStart, $fyStart]
                )
                ->groupBy('jl.account_id')
                ->get()
                ->keyBy('account_id');
        }

        $byId = $accounts->keyBy('account_id');
        $buckets = ['ASSET' => [], 'LIABILITY' => [], 'EQUITY' => []];
        $fyIncome = 0.0;
        $fyExpense = 0.0;

        foreach ($accounts->where('is_group', false) as $acc) {
            $typeCode = strtoupper((string) ($acc->accountType?->type_code ?? ''));
            $agg = $aggregates->get($acc->account_id);
            $dr = round((float) ($agg->total_debit ?? 0), 3);
            $cr = round((float) ($agg->total_credit ?? 0), 3);

            if ($typeCode === 'INCOME') {
                $fyIncome = round($fyIncome + ($cr - $dr), 3);
                continue;
            }
            if ($typeCode === 'EXPENSE') {
                $fyExpense = round($fyExpense + ($dr - $cr), 3);
                continue;
            }
            if (! array_key_exists($typeCode, $buckets)) {
                continue;
            }

            $balance = $typeCode === 'ASSET'
                ? $this->cleanZero(round($dr - $cr, 3))
                : $this->cleanZero(round($cr - $dr, 3));

            $groupNode = $this->resolveSectionGroup($acc, $byId);
            $groupKey = $groupNode ? (string) $groupNode->account_id : 'misc';
            $groupName = $groupNode?->account_name ?? ($acc->group?->group_name ?: ucfirst(strtolower($typeCode)));
            $groupCode = $groupNode?->account_code ?? '';

            if (! isset($buckets[$typeCode][$groupKey])) {
                $buckets[$typeCode][$groupKey] = [
                    'group_id' => $groupNode?->account_id,
                    'group_code' => $groupCode,
                    'group_name' => $groupName,
                    'accounts' => [],
                    'subtotal' => 0.0,
                ];
            }

            if (abs($balance) >= 0.0005) {
                $buckets[$typeCode][$groupKey]['accounts'][] = [
                    'account_id' => (int) $acc->account_id,
                    'account_code' => $acc->account_code,
                    'account_name' => $acc->account_name,
                    'balance' => $balance,
                ];
            }

            $buckets[$typeCode][$groupKey]['subtotal'] = $this->cleanZero(round($buckets[$typeCode][$groupKey]['subtotal'] + $balance, 3));
        }

        $formatSection = fn (array $sec) => collect($sec)
            ->filter(fn ($g) => ! empty($g['accounts']) || abs($g['subtotal']) >= 0.0005)
            ->sortBy('group_code')
            ->values();

        $assetGroups = $formatSection($buckets['ASSET']);
        $liabilityGroups = $formatSection($buckets['LIABILITY']);
        $equityGroups = $formatSection($buckets['EQUITY']);

        $totalAssets = $this->cleanZero(round((float) $assetGroups->sum('subtotal'), 3));
        $totalLiabilities = $this->cleanZero(round((float) $liabilityGroups->sum('subtotal'), 3));
        $totalEquityAccounts = $this->cleanZero(round((float) $equityGroups->sum('subtotal'), 3));
        $currentYearProfit = $this->cleanZero(round($fyIncome - $fyExpense, 3));
        $totalEquityWithProfit = $this->cleanZero(round($totalEquityAccounts + $currentYearProfit, 3));
        $totalLiabilitiesAndEquity = $this->cleanZero(round($totalLiabilities + $totalEquityWithProfit, 3));
        $difference = $this->cleanZero(round($totalAssets - $totalLiabilitiesAndEquity, 3));

        return [
            'as_of' => $asOf,
            'fy_start' => $fyStart,
            'asset_groups' => $assetGroups,
            'liability_groups' => $liabilityGroups,
            'equity_groups' => $equityGroups,
            'totals' => [
                'assets' => $totalAssets,
                'liabilities' => $totalLiabilities,
                'equity_accounts' => $totalEquityAccounts,
                'current_year_profit' => $currentYearProfit,
                'equity_total' => $totalEquityWithProfit,
                'liabilities_and_equity' => $totalLiabilitiesAndEquity,
                'difference' => $difference,
                'is_balanced' => abs($difference) < 0.001,
            ],
        ];
    }

    /**
     * Compare GL control account balances (RECEIVABLE & PAYABLE) against AR/AP sub-ledger totals as of $asOfDate.
     *
     * @param  array<int, int>|null  $branchIds
     */
    public function controlAccountSummary(string $asOfDate, ?array $branchIds = null): array
    {
        $asOf = Carbon::parse($asOfDate)->toDateString();
        $mapping = app(AccountMappingService::class);

        $arIds = $mapping->accountIdsForKeys(['RECEIVABLE']);
        if (empty($arIds)) {
            $arIds = ChartOfAccount::where('account_code', '1130')->pluck('account_id')->map(fn ($id) => (int) $id)->all();
        }

        $apIds = $mapping->accountIdsForKeys(['PAYABLE']);
        if (empty($apIds)) {
            $apIds = ChartOfAccount::where('account_code', '2110')->pluck('account_id')->map(fn ($id) => (int) $id)->all();
        }

        $arAccount = ! empty($arIds) ? ChartOfAccount::whereIn('account_id', $arIds)->orderBy('account_code')->first() : null;
        $apAccount = ! empty($apIds) ? ChartOfAccount::whereIn('account_id', $apIds)->orderBy('account_code')->first() : null;

        $glAr = 0.0;
        $glAp = 0.0;
        $subAr = 0.0;
        $subAp = 0.0;

        if ($branchIds !== []) {
            if (! empty($arIds)) {
                $row = DB::table('journal_lines as jl')
                    ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
                    ->whereIn('jl.account_id', $arIds)
                    ->whereIn('je.status', self::COUNTED_STATUSES)
                    ->whereDate('je.journal_date', '<=', $asOf)
                    ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
                    ->selectRaw('COALESCE(SUM(jl.debit - jl.credit), 0) as bal')
                    ->first();
                $glAr = $this->cleanZero(round((float) ($row->bal ?? 0), 3));
            }

            if (! empty($apIds)) {
                $row = DB::table('journal_lines as jl')
                    ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
                    ->whereIn('jl.account_id', $apIds)
                    ->whereIn('je.status', self::COUNTED_STATUSES)
                    ->whereDate('je.journal_date', '<=', $asOf)
                    ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
                    ->selectRaw('COALESCE(SUM(jl.credit - jl.debit), 0) as bal')
                    ->first();
                $glAp = $this->cleanZero(round((float) ($row->bal ?? 0), 3));
            }

            // AR sub-ledger as of $asOfDate (posted invoices minus customer payments up to $asOfDate)
            $arInvSum = (float) DB::table('sales_invoices as si')
                ->whereNotIn('si.status', ['VOIDED', 'DRAFT'])
                ->whereDate('si.invoice_date', '<=', $asOf)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('si.branch_id', $branchIds))
                ->selectRaw('COALESCE(SUM(si.grand_total), 0) as total')
                ->value('total');

            $arPmtSum = (float) DB::table('customer_payments as cp')
                ->join('sales_invoices as si', 'si.invoice_id', '=', 'cp.invoice_id')
                ->whereNotIn('si.status', ['VOIDED', 'DRAFT'])
                ->whereRaw('DATE(COALESCE(cp.received_at, cp.created_at)) <= ?', [$asOf])
                ->when($branchIds !== null, fn ($q) => $q->whereIn('si.branch_id', $branchIds))
                ->selectRaw('COALESCE(SUM(cp.amount), 0) as total')
                ->value('total');

            $arCnSum = (float) DB::table('customer_credit_notes as ccn')
                ->join('sales_invoices as si', 'si.invoice_id', '=', 'ccn.invoice_id')
                ->where('ccn.status', '=', 'POSTED')
                ->whereNotIn('si.status', ['VOIDED', 'DRAFT'])
                ->whereDate('ccn.note_date', '<=', $asOf)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('si.branch_id', $branchIds))
                ->selectRaw('COALESCE(SUM(ccn.total_amount), 0) as total')
                ->value('total');

            $arVoucherNet = app(ArLedgerService::class)->unlinkedVoucherNetBalance(null, $branchIds, $asOf);
            $subAr = $this->cleanZero(round($arInvSum - $arPmtSum - $arCnSum + $arVoucherNet, 3));

            // AP sub-ledger as of $asOfDate (posted supplier bills minus settled supplier payments and debit notes up to $asOfDate)
            $apBillSum = (float) DB::table('supplier_bills as sb')
                ->whereNotIn('sb.status', ['VOID', 'DRAFT'])
                ->whereDate('sb.bill_date', '<=', $asOf)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('sb.branch_id', $branchIds))
                ->selectRaw('COALESCE(SUM(sb.base_amount), 0) as total')
                ->value('total');

            $apPmtSum = (float) DB::table('supplier_payments as sp')
                ->where('sp.status', '=', 'POSTED')
                ->whereDate('sp.payment_date', '<=', $asOf)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('sp.branch_id', $branchIds))
                ->selectRaw('COALESCE(SUM(sp.settled_base_amount), 0) as total')
                ->value('total');

            $apDnSum = (float) DB::table('supplier_debit_notes as sdn')
                ->join('supplier_bills as sb', 'sb.bill_id', '=', 'sdn.bill_id')
                ->where('sdn.status', '=', 'POSTED')
                ->whereNotIn('sb.status', ['VOID', 'DRAFT'])
                ->whereDate('sdn.note_date', '<=', $asOf)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('sb.branch_id', $branchIds))
                ->selectRaw('COALESCE(SUM(sdn.total_amount), 0) as total')
                ->value('total');

            $apVoucherNet = app(ApLedgerService::class)->unlinkedVoucherNetBalance(null, $branchIds, $asOf);
            $subAp = $this->cleanZero(round($apBillSum - $apPmtSum - $apDnSum + $apVoucherNet, 3));
        }

        $arDiff = $this->cleanZero(round($glAr - $subAr, 3));
        $apDiff = $this->cleanZero(round($glAp - $subAp, 3));
        $arReconciled = abs($arDiff) <= 0.0010001;
        $apReconciled = abs($apDiff) <= 0.0010001;

        $rows = [
            [
                'key' => 'RECEIVABLE',
                'label' => 'Accounts Receivable Control',
                'account_code' => $arAccount?->account_code ?? '1130',
                'account_name' => $arAccount?->account_name ?? 'Accounts Receivable',
                'normal_side' => 'Dr',
                'gl_balance' => $glAr,
                'subledger_total' => $subAr,
                'difference' => $arDiff,
                'is_reconciled' => $arReconciled,
                'ageing_route' => 'finance.ar-ageing',
                'ageing_label' => 'AR Ageing',
                'ledger_route' => 'finance.customer-ledger',
                'ledger_label' => 'Customer Ledger',
            ],
            [
                'key' => 'PAYABLE',
                'label' => 'Accounts Payable Control',
                'account_code' => $apAccount?->account_code ?? '2110',
                'account_name' => $apAccount?->account_name ?? 'Accounts Payable',
                'normal_side' => 'Cr',
                'gl_balance' => $glAp,
                'subledger_total' => $subAp,
                'difference' => $apDiff,
                'is_reconciled' => $apReconciled,
                'ageing_route' => 'finance.ap-ageing',
                'ageing_label' => 'AP Ageing',
                'ledger_route' => 'finance.supplier-ledger',
                'ledger_label' => 'Supplier Ledger',
            ],
        ];

        return [
            'as_of' => $asOf,
            'rows' => $rows,
            'all_reconciled' => $arReconciled && $apReconciled,
        ];
    }

    /**
     * Resolve all descendant account IDs (inclusive) for a group or posting account.
     *
     * @return array<int, int>
     */
    protected function resolveDescendantAccountIds(int $accountId): array
    {
        $all = ChartOfAccount::get(['account_id', 'parent_account_id', 'is_group']);
        $childrenByParent = $all->groupBy(fn (ChartOfAccount $a) => (int) ($a->parent_account_id ?? 0));

        $ids = [];
        $collect = function (int $id) use (&$collect, &$ids, $childrenByParent): void {
            $ids[] = $id;
            foreach ($childrenByParent->get($id, collect()) as $child) {
                $collect((int) $child->account_id);
            }
        };
        $collect($accountId);

        return array_values(array_unique($ids));
    }

    /**
     * @param  Collection<int, ChartOfAccount>  $byId
     */
    protected function classifyPnlSection(ChartOfAccount $acc, Collection $byId, string $typeCode): string
    {
        $chainNames = [strtolower((string) $acc->account_name), strtolower((string) ($acc->group?->group_name ?? ''))];
        $resolvedCostNature = $acc->cost_nature ? strtoupper((string) $acc->cost_nature) : null;

        $curr = $acc;
        $guard = 0;
        while ($curr->parent_account_id && $guard++ < 10) {
            $parent = $byId->get($curr->parent_account_id);
            if (! $parent) {
                break;
            }
            if ($resolvedCostNature === null && $parent->cost_nature) {
                $resolvedCostNature = strtoupper((string) $parent->cost_nature);
            }
            $chainNames[] = strtolower((string) $parent->account_name);
            if ($parent->group?->group_name) {
                $chainNames[] = strtolower((string) $parent->group->group_name);
            }
            $curr = $parent;
        }

        $joinedNames = implode(' ', $chainNames);

        if ($typeCode === 'EXPENSE') {
            if ($resolvedCostNature === 'DIRECT') {
                return 'COGS';
            }
            if ($resolvedCostNature === 'INDIRECT') {
                return 'OPEX';
            }

            if (str_contains($joinedNames, 'cost of goods')
                || str_contains($joinedNames, 'cost of sales')
                || str_contains($joinedNames, 'direct cost')
                || str_contains($joinedNames, 'cogs')) {
                return 'COGS';
            }

            return 'OPEX';
        }

        if (str_contains($joinedNames, 'other gains')
            || str_contains($joinedNames, 'other income')
            || str_contains($joinedNames, 'other expense')
            || str_contains($joinedNames, 'exchange gain')) {
            return 'OTHER';
        }

        return 'INCOME';
    }

    /**
     * Resolve sub-header group (direct parent group below root header) for clean report sections.
     *
     * @param  Collection<int, ChartOfAccount>  $byId
     */
    protected function resolveSectionGroup(ChartOfAccount $acc, Collection $byId): ?ChartOfAccount
    {
        if (! $acc->parent_account_id) {
            return null;
        }

        $parent = $byId->get($acc->parent_account_id);
        while ($parent && $parent->parent_account_id) {
            $grand = $byId->get($parent->parent_account_id);
            if ($grand && $grand->parent_account_id === null) {
                return $parent;
            }
            $parent = $grand;
        }

        return $parent ?: $byId->get($acc->parent_account_id);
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
            foreach (DB::table('customer_payments as cp')
                ->join('customers as c', 'c.customer_id', '=', 'cp.customer_id')
                ->whereIn('cp.payment_id', array_keys($byType['CUSTOMER_PAYMENT']))
                ->select('cp.payment_id', 'c.customer_name')
                ->get() as $r) {
                $parties['CUSTOMER_PAYMENT:' . $r->payment_id] = $r->customer_name;
            }
        }

        if (! empty($byType['SALES_INVOICE'])) {
            foreach (DB::table('sales_invoices as si')
                ->join('customers as c', 'c.customer_id', '=', 'si.customer_id')
                ->whereIn('si.invoice_id', array_keys($byType['SALES_INVOICE']))
                ->select('si.invoice_id', 'c.customer_name')
                ->get() as $r) {
                $parties['SALES_INVOICE:' . $r->invoice_id] = $r->customer_name;
            }
        }

        if (! empty($byType['RETAIL_SALE'])) {
            foreach (DB::table('retail_sales as rs')
                ->leftJoin('customers as c', 'c.customer_id', '=', 'rs.customer_id')
                ->whereIn('rs.id', array_keys($byType['RETAIL_SALE']))
                ->select('rs.id', 'c.customer_name')
                ->get() as $r) {
                $parties['RETAIL_SALE:' . $r->id] = $r->customer_name ?: 'Walk-in Customer';
            }
        }

        if (! empty($byType['SUPPLIER_PAYMENT'])) {
            foreach (DB::table('supplier_payments as sp')
                ->join('suppliers as s', 's.supplier_id', '=', 'sp.supplier_id')
                ->whereIn('sp.payment_id', array_keys($byType['SUPPLIER_PAYMENT']))
                ->select('sp.payment_id', 's.supplier_name')
                ->get() as $r) {
                $parties['SUPPLIER_PAYMENT:' . $r->payment_id] = $r->supplier_name;
            }
        }

        if (! empty($byType['SUPPLIER_BILL'])) {
            foreach (DB::table('supplier_bills as sb')
                ->join('suppliers as s', 's.supplier_id', '=', 'sb.supplier_id')
                ->whereIn('sb.bill_id', array_keys($byType['SUPPLIER_BILL']))
                ->select('sb.bill_id', 's.supplier_name')
                ->get() as $r) {
                $parties['SUPPLIER_BILL:' . $r->bill_id] = $r->supplier_name;
            }
        }

        if (! empty($byType['GOODS_RECEIPT'])) {
            foreach (DB::table('goods_receipt_notes as grn')
                ->join('purchase_orders as po', 'po.po_id', '=', 'grn.po_id')
                ->join('suppliers as s', 's.supplier_id', '=', 'po.supplier_id')
                ->whereIn('grn.grn_id', array_keys($byType['GOODS_RECEIPT']))
                ->select('grn.grn_id', 's.supplier_name')
                ->get() as $r) {
                $parties['GOODS_RECEIPT:' . $r->grn_id] = $r->supplier_name;
            }
        }

        return $parties;
    }

    protected function rowHasActivity(array $row): bool
    {
        return abs($row['opening_net']) >= 0.0005
            || abs($row['period_debit']) >= 0.0005
            || abs($row['period_credit']) >= 0.0005
            || abs($row['closing_net']) >= 0.0005;
    }

    protected function signedByNormal(float $debit, float $credit, string $normalBalance): float
    {
        return $this->cleanZero(
            $normalBalance === 'CREDIT'
                ? round($credit - $debit, 3)
                : round($debit - $credit, 3)
        );
    }

    protected function balanceSide(float $signedBalance, string $normalBalance): string
    {
        if ($normalBalance === 'CREDIT') {
            return $signedBalance >= 0 ? 'Cr' : 'Dr';
        }

        return $signedBalance >= 0 ? 'Dr' : 'Cr';
    }

    protected function pctOfIncome(float $amount, float $totalIncome): ?float
    {
        if (abs($totalIncome) < 0.0005) {
            return null;
        }

        return round(($amount / $totalIncome) * 100, 2);
    }

    protected function cleanZero(float $value): float
    {
        return abs($value) < 0.0005 ? 0.0 : $value;
    }
}
