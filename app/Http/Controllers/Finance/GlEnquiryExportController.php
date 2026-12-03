<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\GlEnquiryExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Services\CurrencyService;
use App\Services\FinancialStatementsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class GlEnquiryExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, FinancialStatementsService $statements, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $statements, $currencyService);
        $enquiry = $statements->glEnquiry($ctx['accountId'], $ctx['from'], $ctx['to'], $ctx['branchIds'], $ctx['month']);
        $company = $this->resolveCompanyHeader();

        $pdf = Pdf::loadView('finance.pdf.gl-enquiry', [
            'title' => 'GL Enquiry',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'asOfDate' => "{$ctx['from']} to {$ctx['to']}",
            'enquiry' => $enquiry,
            'branchLabel' => $ctx['branchLabel'],
            'baseCode' => $ctx['baseCode'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'landscape',
        ])->setPaper('a4', 'landscape');

        $filename = $this->filename($enquiry['account']->account_code, $ctx['from'], $ctx['to'], 'pdf');

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, FinancialStatementsService $statements, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $statements, $currencyService);
        $enquiry = $statements->glEnquiry($ctx['accountId'], $ctx['from'], $ctx['to'], $ctx['branchIds'], $ctx['month']);
        $filename = $this->filename($enquiry['account']->account_code, $ctx['from'], $ctx['to'], 'xlsx');

        return Excel::download(
            new GlEnquiryExport($enquiry, $ctx['branchLabel'], $ctx['baseCode']),
            $filename
        );
    }

    /**
     * @return array{accountId: int, from: string, to: string, branchIds: array<int, int>|null, branchLabel: string, month: ?string, baseCode: string}
     */
    protected function parseFilters(Request $request, FinancialStatementsService $statements, CurrencyService $currencyService): array
    {
        $accountId = $request->integer('account_id');
        if (! $accountId || ! ChartOfAccount::where('account_id', $accountId)->exists()) {
            abort(404, 'Account not found.');
        }

        $from = trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfYear()->format('Y-m-d');
        $to = trim((string) $request->query('date_to', '')) ?: Carbon::now()->format('Y-m-d');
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

        $month = trim((string) $request->query('month', '')) ?: null;

        return [
            'accountId' => $accountId,
            'from' => $from,
            'to' => $to,
            'branchIds' => $branchIds,
            'branchLabel' => $statements->resolveBranchLabel($branchIds, $branchFilter),
            'month' => $month,
            'baseCode' => $currencyService->getBaseCurrencyCode(),
        ];
    }

    protected function filename(string $accountCode, string $from, string $to, string $ext): string
    {
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', $accountCode) ?: 'account';
        $f = str_replace('-', '', $from);
        $t = str_replace('-', '', $to);

        return "gl_enquiry_{$code}_{$f}_{$t}.{$ext}";
    }
}
