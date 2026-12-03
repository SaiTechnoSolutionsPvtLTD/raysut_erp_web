<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use App\Services\FinancialStatementsService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class FinancialStatementPrintController extends Controller
{
    public function trialBalance(
        Request $request,
        FinancialStatementsService $statements,
        CashBankDayBookService $dayBookService
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $from = trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = trim((string) $request->query('date_to', '')) ?: Carbon::now()->endOfMonth()->format('Y-m-d');
        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

        $branchFilter = $request->filled('branch_filter') ? $request->integer('branch_filter') : null;
        $branchIds = $statements->resolveAccessibleBranchIds($request->user(), $branchFilter);
        $level = $request->query('level') === 'summary' ? 'summary' : 'detailed';
        $showZero = $request->boolean('show_zero');

        return view('finance.reports.print-trial-balance', [
            'report' => $statements->trialBalance($from, $to, $branchIds, $level, $showZero),
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'branchLabel' => $statements->resolveBranchLabel($branchIds, $branchFilter),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function glEnquiry(
        Request $request,
        FinancialStatementsService $statements,
        CashBankDayBookService $dayBookService
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $accountId = $request->integer('account_id');
        if (! $accountId || ! ChartOfAccount::where('account_id', $accountId)->exists()) {
            abort(404, 'Account not found.');
        }

        $from = trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfYear()->format('Y-m-d');
        $to = trim((string) $request->query('date_to', '')) ?: Carbon::now()->format('Y-m-d');
        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

        $branchFilter = $request->filled('branch_filter') ? $request->integer('branch_filter') : null;
        $branchIds = $statements->resolveAccessibleBranchIds($request->user(), $branchFilter);
        $month = trim((string) $request->query('month', '')) ?: null;

        return view('finance.reports.print-gl-enquiry', [
            'enquiry' => $statements->glEnquiry($accountId, $from, $to, $branchIds, $month),
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'branchLabel' => $statements->resolveBranchLabel($branchIds, $branchFilter),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function profitAndLoss(
        Request $request,
        FinancialStatementsService $statements,
        CashBankDayBookService $dayBookService
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $from = trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = trim((string) $request->query('date_to', '')) ?: Carbon::now()->endOfMonth()->format('Y-m-d');
        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

        $branchFilter = $request->filled('branch_filter') ? $request->integer('branch_filter') : null;
        $branchIds = $statements->resolveAccessibleBranchIds($request->user(), $branchFilter);

        return view('finance.reports.print-profit-loss', [
            'report' => $statements->profitAndLoss($from, $to, $branchIds),
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'branchLabel' => $statements->resolveBranchLabel($branchIds, $branchFilter),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function balanceSheet(
        Request $request,
        FinancialStatementsService $statements,
        CashBankDayBookService $dayBookService
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $asOf = trim((string) $request->query('as_of', '')) ?: Carbon::now()->format('Y-m-d');
        $branchFilter = $request->filled('branch_filter') ? $request->integer('branch_filter') : null;
        $branchIds = $statements->resolveAccessibleBranchIds($request->user(), $branchFilter);

        return view('finance.reports.print-balance-sheet', [
            'report' => $statements->balanceSheet($asOf, $branchIds),
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'branchLabel' => $statements->resolveBranchLabel($branchIds, $branchFilter),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function controlAccountSummary(
        Request $request,
        FinancialStatementsService $statements,
        CashBankDayBookService $dayBookService
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $asOf = trim((string) $request->query('as_of', '')) ?: Carbon::now()->format('Y-m-d');
        $branchFilter = $request->filled('branch_filter') ? $request->integer('branch_filter') : null;
        $branchIds = $statements->resolveAccessibleBranchIds($request->user(), $branchFilter);

        return view('finance.reports.print-control-account-summary', [
            'report' => $statements->controlAccountSummary($asOf, $branchIds),
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'branchLabel' => $statements->resolveBranchLabel($branchIds, $branchFilter),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
