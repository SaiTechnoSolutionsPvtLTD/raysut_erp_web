<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Services\ApLedgerService;
use App\Services\CashBankDayBookService;
use App\Services\FinancialStatementsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApLedgerPrintController extends Controller
{
    public function apAgeingDetail(
        Request $request,
        ApLedgerService $apLedger,
        CashBankDayBookService $dayBookService,
        FinancialStatementsService $statements
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $asOf = trim((string) $request->query('as_of_date', '')) ?: Carbon::today()->format('Y-m-d');
        $supplierId = $request->filled('supplier_id') ? $request->integer('supplier_id') : null;
        if ($supplierId !== null && $supplierId <= 0) {
            $supplierId = null;
        }

        $branchFilter = $request->filled('branch_filter')
            ? $request->integer('branch_filter')
            : ($request->filled('branch_id') ? $request->integer('branch_id') : null);
        $branchIds = $apLedger->resolveAccessibleBranchIds($request->user(), $branchFilter);
        if ($branchIds !== null && empty($branchIds)) {
            abort(403, 'You do not have access to the selected branch.');
        }

        $detail = $apLedger->ageingDetail($asOf, $supplierId, $branchIds);

        return view('finance.reports.print-ap-report', [
            'mode' => 'ageing-detail',
            'title' => 'AP Ageing Detail — As of ' . $detail['as_of_date'],
            'banner' => 'AP AGEING DETAIL (AS OF ' . $detail['as_of_date'] . ')',
            'orientation' => 'landscape',
            'detail' => $detail,
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'branchLabel' => $statements->resolveBranchLabel($branchIds, $branchFilter),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function apAgeingDetailCsv(Request $request, ApLedgerService $apLedger): StreamedResponse
    {
        $this->authorize('viewAny', JournalEntry::class);

        $asOf = trim((string) $request->query('as_of_date', '')) ?: Carbon::today()->format('Y-m-d');
        $supplierId = $request->filled('supplier_id') ? $request->integer('supplier_id') : null;
        if ($supplierId !== null && $supplierId <= 0) {
            $supplierId = null;
        }
        $branchFilter = $request->filled('branch_filter')
            ? $request->integer('branch_filter')
            : ($request->filled('branch_id') ? $request->integer('branch_id') : null);
        $branchIds = $apLedger->resolveAccessibleBranchIds($request->user(), $branchFilter);
        if ($branchIds !== null && empty($branchIds)) {
            abort(403, 'You do not have access to the selected branch.');
        }

        $detail = $apLedger->ageingDetail($asOf, $supplierId, $branchIds);

        return response()->streamDownload(function () use ($detail) {
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Bill No', 'Vendor Ref', 'Supplier Code', 'Supplier Name', 'Bill Date', 'Due Date', 'Days Overdue', 'Current', '1-30', '31-60', '60+', 'Balance (OMR)']);
            foreach ($detail['rows'] as $row) {
                fputcsv($out, [$row['bill_no'], $row['supplier_bill_ref'], $row['supplier_code'], $row['supplier_name'], $row['bill_date'], $row['due_date'], $row['days_overdue'], number_format((float) $row['current'], 3, '.', ''), number_format((float) $row['days_1_30'], 3, '.', ''), number_format((float) $row['days_31_60'], 3, '.', ''), number_format((float) $row['days_60_plus'], 3, '.', ''), number_format((float) $row['balance'], 3, '.', '')]);
            }
            $t = $detail['totals'];
            fputcsv($out, ['TOTALS', '', '', '', '', '', '', number_format((float) $t['current'], 3, '.', ''), number_format((float) $t['days_1_30'], 3, '.', ''), number_format((float) $t['days_31_60'], 3, '.', ''), number_format((float) $t['days_60_plus'], 3, '.', ''), number_format((float) $t['total'], 3, '.', '')]);
            fclose($out);
        }, "ap_ageing_detail_{$detail['as_of_date']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
