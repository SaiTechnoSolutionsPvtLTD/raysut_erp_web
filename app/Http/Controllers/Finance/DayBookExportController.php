<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\DayBookExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class DayBookExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, CashBankDayBookService $service)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->buildContext($request, $service);
        $company = $this->resolveCompanyHeader();

        $pdf = Pdf::loadView('finance.pdf.day-book', [
            'title' => 'Day Book',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'asOfDate' => "{$ctx['from']} to {$ctx['to']}",
            'from' => $ctx['from'],
            'to' => $ctx['to'],
            'report' => $ctx['report'],
            'categoryLabel' => $ctx['categoryLabel'],
            'sourceLabel' => $ctx['sourceLabel'],
            'includeCancelled' => $ctx['includeCancelled'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'landscape',
        ])->setPaper('a4', 'landscape');

        $filename = $this->filename($ctx, 'pdf');

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, CashBankDayBookService $service)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request);
        $query = $service->dayBookQuery(
            $ctx['from'],
            $ctx['to'],
            $ctx['voucherType'],
            $ctx['sourceFilter'],
            $ctx['includeCancelled']
        );
        $grand = $service->dayBookGrandAggregate(
            $ctx['from'],
            $ctx['to'],
            $ctx['voucherType'],
            $ctx['sourceFilter'],
            $ctx['includeCancelled']
        );
        $filename = $this->filename($ctx, 'xlsx');

        return Excel::download(
            new DayBookExport($query, $ctx['from'], $ctx['to'], $grand, $ctx['filtersSummary']),
            $filename
        );
    }

    /**
     * @return array{from: string, to: string, voucherType: string, sourceFilter: string, includeCancelled: bool, categoryLabel: string, sourceLabel: string, filtersSummary: string}
     */
    protected function parseFilters(Request $request): array
    {
        $today = Carbon::now()->format('Y-m-d');
        $from = trim((string) $request->query('date_from', '')) ?: $today;
        $to = trim((string) $request->query('date_to', '')) ?: $today;

        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

        $voucherType = trim((string) $request->query('voucher_type', ''));
        $sourceFilter = trim((string) $request->query('source_filter', ''));
        $includeCancelled = $request->boolean('include_cancelled');

        $categoryLabel = $voucherType !== ''
            ? (CashBankDayBookService::VOUCHER_CATEGORIES[$voucherType] ?? $voucherType)
            : 'All Categories';
        $sourceLabel = $sourceFilter !== ''
            ? (CashBankDayBookService::SOURCE_LABELS[$sourceFilter] ?? $sourceFilter)
            : 'All Sources';
        $statusLabel = $includeCancelled ? 'Including Cancelled/Reversed' : 'Posted Only';

        return [
            'from' => $from,
            'to' => $to,
            'voucherType' => $voucherType,
            'sourceFilter' => $sourceFilter,
            'includeCancelled' => $includeCancelled,
            'categoryLabel' => $categoryLabel,
            'sourceLabel' => $sourceLabel,
            'filtersSummary' => "{$categoryLabel} | {$sourceLabel} | {$statusLabel}",
        ];
    }

    /**
     * @return array{from: string, to: string, report: array, categoryLabel: string, sourceLabel: string, includeCancelled: bool, filtersSummary: string}
     */
    protected function buildContext(Request $request, CashBankDayBookService $service): array
    {
        $parsed = $this->parseFilters($request);

        return [
            'from' => $parsed['from'],
            'to' => $parsed['to'],
            'report' => $service->dayBook(
                $parsed['from'],
                $parsed['to'],
                $parsed['voucherType'],
                $parsed['sourceFilter'],
                $parsed['includeCancelled']
            ),
            'categoryLabel' => $parsed['categoryLabel'],
            'sourceLabel' => $parsed['sourceLabel'],
            'includeCancelled' => $parsed['includeCancelled'],
            'filtersSummary' => $parsed['filtersSummary'],
        ];
    }

    protected function filename(array $ctx, string $ext): string
    {
        $fromTag = str_replace('-', '', $ctx['from']);
        $toTag = str_replace('-', '', $ctx['to']);

        return "day_book_{$fromTag}_{$toTag}.{$ext}";
    }
}
