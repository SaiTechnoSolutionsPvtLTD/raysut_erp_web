<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\AccVouchersExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use App\Services\CurrencyService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

class AccVouchersExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, CashBankDayBookService $service, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $currencyService);
        $limited = $service->accVouchersLimited($ctx['filters']);
        $company = $this->resolveCompanyHeader();

        $pdf = Pdf::loadView('finance.pdf.acc-vouchers', [
            'title' => 'Accounting Vouchers',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'asOfDate' => "{$ctx['from']} to {$ctx['to']}",
            'from' => $ctx['from'],
            'to' => $ctx['to'],
            'vouchers' => $limited['vouchers'],
            'totalMatching' => $limited['total_count'],
            'isTruncated' => $limited['is_truncated'],
            'screenLimit' => $limited['limit'],
            'baseCode' => $ctx['baseCode'],
            'sourceLabels' => CashBankDayBookService::SOURCE_LABELS,
            'typeLabel' => $ctx['typeLabel'],
            'statusLabel' => $ctx['statusLabel'],
            'searchTerm' => $ctx['filters']['search'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'landscape',
        ])->setPaper('a4', 'landscape');

        $filename = $this->filename($ctx['from'], $ctx['to'], 'pdf');

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, CashBankDayBookService $service, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->parseFilters($request, $currencyService);
        $query = $service->accVouchersQuery($ctx['filters']);
        $filename = $this->filename($ctx['from'], $ctx['to'], 'xlsx');

        return Excel::download(
            new AccVouchersExport(
                $query,
                $ctx['from'],
                $ctx['to'],
                $ctx['baseCode'],
                $ctx['filtersSummary']
            ),
            $filename
        );
    }

    /**
     * @return array{from: string, to: string, filters: array, baseCode: string, typeLabel: string, statusLabel: string, filtersSummary: string}
     */
    protected function parseFilters(Request $request, CurrencyService $currencyService): array
    {
        $from = trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = trim((string) $request->query('date_to', '')) ?: Carbon::now()->endOfMonth()->format('Y-m-d');

        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

        $voucherType = trim((string) $request->query('voucher_type', ''));
        $status = trim((string) $request->query('status', ''));

        $filters = [
            'date_from' => $from,
            'date_to' => $to,
            'voucher_type' => $voucherType,
            'status' => $status,
            'account_id' => $request->query('account_id', ''),
            'created_by' => $request->query('created_by', ''),
            'search' => trim((string) $request->query('search', '')),
        ];

        $baseCode = $currencyService->getBaseCurrencyCode();

        $typeLabel = $voucherType !== ''
            ? (CashBankDayBookService::SOURCE_LABELS[$voucherType] ?? $voucherType)
            : 'All Types';
        $statusLabel = $status !== '' ? $status : 'All Statuses';

        $summaryParts = [$typeLabel, $statusLabel];
        if ($filters['search'] !== '') {
            $summaryParts[] = 'Search: ' . $filters['search'];
        }

        return [
            'from' => $from,
            'to' => $to,
            'filters' => $filters,
            'baseCode' => $baseCode,
            'typeLabel' => $typeLabel,
            'statusLabel' => $statusLabel,
            'filtersSummary' => implode(' | ', $summaryParts),
        ];
    }

    protected function filename(string $from, string $to, string $ext): string
    {
        $fromTag = str_replace('-', '', $from);
        $toTag = str_replace('-', '', $to);

        return "acc_vouchers_{$fromTag}_{$toTag}.{$ext}";
    }
}
