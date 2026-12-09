<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\ControlAccountSummaryExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\JournalEntry;
use App\Services\CurrencyService;
use App\Services\FinancialStatementsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ControlAccountSummaryExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, FinancialStatementsService $statements, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $statements, $currencyService);
        $report = $statements->controlAccountSummary($ctx['asOf'], $ctx['branchIds']);
        $company = $this->resolveCompanyHeader();

        $pdf = Pdf::loadView('finance.pdf.control-account-summary', [
            'title' => 'Control Account Summary',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'asOfDate' => $ctx['asOf'],
            'report' => $report,
            'branchLabel' => $ctx['branchLabel'],
            'baseCode' => $ctx['baseCode'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'portrait',
        ])->setPaper('a4', 'portrait');

        $filename = $this->filename($ctx['asOf'], 'pdf');

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, FinancialStatementsService $statements, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $statements, $currencyService);
        $report = $statements->controlAccountSummary($ctx['asOf'], $ctx['branchIds']);
        $filename = $this->filename($ctx['asOf'], 'xlsx');

        return Excel::download(
            new ControlAccountSummaryExport($report, $ctx['branchLabel'], $ctx['baseCode']),
            $filename
        );
    }

    /**
     * @return array{asOf: string, branchIds: array<int, int>|null, branchLabel: string, baseCode: string}
     */
    protected function parseFilters(Request $request, FinancialStatementsService $statements, CurrencyService $currencyService): array
    {
        $asOf = trim((string) $request->query('as_of', '')) ?: Carbon::now()->format('Y-m-d');

        $branchFilter = $request->filled('branch_filter')
            ? $request->integer('branch_filter')
            : ($request->filled('branch_id') ? $request->integer('branch_id') : null);

        if ($branchFilter !== null && $branchFilter <= 0) {
            $branchFilter = null;
        }

        $branchIds = $statements->resolveAccessibleBranchIds($request->user(), $branchFilter);
        if ($branchIds !== null && empty($branchIds)) {
            abort(403, 'You do not have access to the selected branch.');
        }

        return [
            'asOf' => $asOf,
            'branchIds' => $branchIds,
            'branchLabel' => $statements->resolveBranchLabel($branchIds, $branchFilter),
            'baseCode' => $currencyService->getBaseCurrencyCode(),
        ];
    }

    protected function filename(string $asOf, string $ext): string
    {
        return 'control_account_summary_' . str_replace('-', '', $asOf) . ".{$ext}";
    }
}
