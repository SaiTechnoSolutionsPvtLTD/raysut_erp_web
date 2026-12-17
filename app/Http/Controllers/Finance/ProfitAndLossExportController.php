<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\ProfitAndLossExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\JournalEntry;
use App\Services\CurrencyService;
use App\Services\FinancialStatementsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ProfitAndLossExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, FinancialStatementsService $statements, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $statements, $currencyService);
        $report = $statements->profitAndLoss($ctx['from'], $ctx['to'], $ctx['branchIds']);
        $company = $this->resolveCompanyHeader();

        $pdf = Pdf::loadView('finance.pdf.profit-loss', [
            'title' => 'Profit & Loss Statement (T-Format)',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'asOfDate' => "{$ctx['from']} to {$ctx['to']}",
            'report' => $report,
            'branchLabel' => $ctx['branchLabel'],
            'baseCode' => $ctx['baseCode'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'landscape',
        ])->setPaper('a4', 'landscape');

        $filename = $this->filename($ctx['from'], $ctx['to'], 'pdf');

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, FinancialStatementsService $statements, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $statements, $currencyService);
        $report = $statements->profitAndLoss($ctx['from'], $ctx['to'], $ctx['branchIds']);
        $filename = $this->filename($ctx['from'], $ctx['to'], 'xlsx');

        return Excel::download(
            new ProfitAndLossExport($report, $ctx['branchLabel'], $ctx['baseCode']),
            $filename
        );
    }

    /**
     * @return array{from: string, to: string, branchIds: array<int, int>|null, branchLabel: string, baseCode: string}
     */
    protected function parseFilters(Request $request, FinancialStatementsService $statements, CurrencyService $currencyService): array
    {
        $from = trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = trim((string) $request->query('date_to', '')) ?: Carbon::now()->endOfMonth()->format('Y-m-d');

        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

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
            'from' => $from,
            'to' => $to,
            'branchIds' => $branchIds,
            'branchLabel' => $statements->resolveBranchLabel($branchIds, $branchFilter),
            'baseCode' => $currencyService->getBaseCurrencyCode(),
        ];
    }

    protected function filename(string $from, string $to, string $ext): string
    {
        return 'profit_and_loss_' . str_replace('-', '', $from) . '_to_' . str_replace('-', '', $to) . ".{$ext}";
    }
}
