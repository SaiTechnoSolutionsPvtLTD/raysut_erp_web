<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\ArAgeingExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Services\ArLedgerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ArAgeingExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, ArLedgerService $arLedgerService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $context = $this->buildAgeingContext($request, $arLedgerService);
        $company = $this->resolveCompanyHeader();

        $pdf = Pdf::loadView('finance.pdf.ar-ageing', [
            'title' => 'AR Ageing Report',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'report' => $context['report'],
            'asOfDate' => $context['report']['as_of'],
            'filtersSummary' => $context['filtersSummary'],
            'customerLabel' => $context['customerLabel'],
            'branchLabel' => $context['branchLabel'],
            'channel' => $context['channel'],
            'channelLabel' => $context['channelLabel'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'landscape',
        ])->setPaper('a4', 'landscape');

        $dateTag = str_replace('-', '', $context['report']['as_of']);
        $filename = "ar_ageing_report_{$dateTag}.pdf";

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, ArLedgerService $arLedgerService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $context = $this->buildAgeingContext($request, $arLedgerService);
        $dateTag = str_replace('-', '', $context['report']['as_of']);
        $filename = "ar_ageing_report_{$dateTag}.xlsx";

        return Excel::download(
            new ArAgeingExport($context['report'], $context['filtersSummary'], $context['hasCustomerFilter']),
            $filename
        );
    }

    /**
     * Resolve filters, branch scope, and ageing report payload shared by PDF and Excel exports.
     *
     * @return array{report: array, filtersSummary: string, customerLabel: string, branchLabel: string, channel: string, channelLabel: string, hasCustomerFilter: bool}
     */
    protected function buildAgeingContext(Request $request, ArLedgerService $arLedgerService): array
    {
        $scope = $this->resolveReportBranchScope($request, $arLedgerService);

        $rawAsOf = trim((string) $request->query('as_of_date', ''));
        $asOf = $rawAsOf !== '' ? $rawAsOf : now()->toDateString();

        $rawChannel = strtoupper(trim((string) $request->query('channel', 'ALL')));
        $channel = in_array($rawChannel, ['ALL', 'WHOLESALE', 'RETAIL'], true) ? $rawChannel : 'ALL';
        $channelLabel = match ($channel) {
            'WHOLESALE' => 'Wholesale',
            'RETAIL' => 'Retail',
            default => 'All Channels (Wholesale & Retail)',
        };

        $customerId = $request->filled('customer_id') ? $request->integer('customer_id') : null;
        if ($customerId !== null && $customerId <= 0) {
            $customerId = null;
        }

        $customerLabel = 'All Customers';
        if ($customerId !== null) {
            $cust = Customer::find($customerId);
            $customerLabel = $cust ? "{$cust->customer_code} — {$cust->customer_name}" : "Customer #{$customerId}";
        }

        $report = $arLedgerService->ageing($asOf, $customerId, $scope['branchIds'], $channel);
        $filtersSummary = "Channel: {$channelLabel} | Customer: {$customerLabel} | Branch: {$scope['branchLabel']}";

        return [
            'report' => $report,
            'filtersSummary' => $filtersSummary,
            'customerLabel' => $customerLabel,
            'branchLabel' => $scope['branchLabel'],
            'channel' => $channel,
            'channelLabel' => $channelLabel,
            'hasCustomerFilter' => $customerId !== null,
        ];
    }
}
