<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\ApAgeingExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Services\ApLedgerService;
use App\Services\ArLedgerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ApAgeingExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, ApLedgerService $apLedgerService, ArLedgerService $arLedgerService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $context = $this->buildAgeingContext($request, $apLedgerService, $arLedgerService);
        $company = $this->resolveCompanyHeader();
        $isDetail = $context['isDetail'];

        $pdf = Pdf::loadView('finance.pdf.ap-ageing', [
            'title' => $isDetail ? 'AP Ageing Detail Report' : 'AP Ageing Report',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'report' => $context['report'],
            'isDetail' => $isDetail,
            'asOfDate' => $context['report']['as_of_date'],
            'filtersSummary' => $context['filtersSummary'],
            'supplierLabel' => $context['supplierLabel'],
            'branchLabel' => $context['branchLabel'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'landscape',
        ])->setPaper('a4', 'landscape');

        $dateTag = str_replace('-', '', $context['report']['as_of_date']);
        $prefix = $isDetail ? 'ap_ageing_detail' : 'ap_ageing_report';
        $filename = "{$prefix}_{$dateTag}.pdf";

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, ApLedgerService $apLedgerService, ArLedgerService $arLedgerService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $context = $this->buildAgeingContext($request, $apLedgerService, $arLedgerService);
        $dateTag = str_replace('-', '', $context['report']['as_of_date']);
        $prefix = $context['isDetail'] ? 'ap_ageing_detail' : 'ap_ageing_report';
        $filename = "{$prefix}_{$dateTag}.xlsx";

        return Excel::download(
            new ApAgeingExport($context['report'], $context['filtersSummary'], $context['isDetail']),
            $filename
        );
    }

    /**
     * Resolve filters, branch scope, and ageing report payload shared by PDF and Excel exports.
     *
     * @return array{report: array, filtersSummary: string, supplierLabel: string, branchLabel: string, isDetail: bool}
     */
    protected function buildAgeingContext(
        Request $request,
        ApLedgerService $apLedgerService,
        ArLedgerService $arLedgerService
    ): array {
        $scope = $this->resolveReportBranchScope($request, $arLedgerService);

        $isDetail = strtolower(trim((string) $request->query('tab', 'summary'))) === 'detail';

        $rawAsOf = trim((string) $request->query('as_of_date', ''));
        $asOf = $rawAsOf !== '' ? $rawAsOf : now()->toDateString();

        $supplierId = $request->filled('supplier_id') ? $request->integer('supplier_id') : null;
        if ($supplierId !== null && $supplierId <= 0) {
            $supplierId = null;
        }

        $supplierLabel = 'All Suppliers';
        if ($supplierId !== null) {
            $supplier = Supplier::find($supplierId);
            $supplierLabel = $supplier ? "{$supplier->supplier_code} — {$supplier->supplier_name}" : "Supplier #{$supplierId}";
        }

        $report = $isDetail
            ? $apLedgerService->ageingDetail($asOf, $supplierId, $scope['branchIds'])
            : $apLedgerService->ageing($asOf, $supplierId, $scope['branchIds']);
        $filtersSummary = "Supplier: {$supplierLabel} | Branch: {$scope['branchLabel']}";

        return [
            'report' => $report,
            'filtersSummary' => $filtersSummary,
            'supplierLabel' => $supplierLabel,
            'branchLabel' => $scope['branchLabel'],
            'isDetail' => $isDetail,
        ];
    }
}
