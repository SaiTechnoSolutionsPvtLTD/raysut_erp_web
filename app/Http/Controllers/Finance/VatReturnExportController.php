<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\VatReturnExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\Branch;
use App\Models\JournalEntry;
use App\Services\CurrencyService;
use App\Services\VatReturnService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class VatReturnExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, VatReturnService $vatReturnService, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $vatReturnService, $currencyService);
        $report = $vatReturnService->build($ctx['from'], $ctx['to'], $ctx['branchIds']);
        $company = $this->resolveCompanyHeader();

        $pdf = Pdf::loadView('finance.pdf.vat-return', [
            'title' => 'VAT Return Report',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'asOfDate' => "{$ctx['from']} to {$ctx['to']}",
            'report' => $report,
            'branchLabel' => $ctx['branchLabel'],
            'baseCode' => $ctx['baseCode'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'portrait',
        ])->setPaper('a4', 'portrait');

        $filename = $this->filename($ctx['from'], $ctx['to'], 'pdf');

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, VatReturnService $vatReturnService, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $vatReturnService, $currencyService);
        $report = $vatReturnService->build($ctx['from'], $ctx['to'], $ctx['branchIds']);
        $filename = $this->filename($ctx['from'], $ctx['to'], 'xlsx');

        return Excel::download(
            new VatReturnExport($report, $ctx['branchLabel'], $ctx['baseCode']),
            $filename
        );
    }

    /**
     * @return array{from: string, to: string, branchIds: array<int, int>|null, branchLabel: string, baseCode: string}
     */
    protected function parseFilters(Request $request, VatReturnService $vatReturnService, CurrencyService $currencyService): array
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

        $branchIds = $vatReturnService->resolveAccessibleBranchIds($request->user(), $branchFilter);
        if ($branchIds !== null && empty($branchIds)) {
            abort(403, 'You do not have access to the selected branch.');
        }

        $branchLabel = 'All Accessible Branches';
        if ($branchFilter !== null) {
            $branch = Branch::find($branchFilter);
            $branchLabel = $branch ? "{$branch->branch_code} — {$branch->branch_name}" : "Branch #{$branchFilter}";
        } elseif (is_array($branchIds) && count($branchIds) === 1) {
            $branch = Branch::find($branchIds[0]);
            if ($branch) {
                $branchLabel = "{$branch->branch_code} — {$branch->branch_name}";
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'branchIds' => $branchIds,
            'branchLabel' => $branchLabel,
            'baseCode' => $currencyService->getBaseCurrencyCode(),
        ];
    }

    protected function filename(string $from, string $to, string $ext): string
    {
        $f = str_replace('-', '', $from);
        $t = str_replace('-', '', $to);

        return "vat_return_{$f}_{$t}.{$ext}";
    }
}
