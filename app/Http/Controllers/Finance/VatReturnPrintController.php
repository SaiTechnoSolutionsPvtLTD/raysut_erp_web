<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\JournalEntry;
use App\Services\ArLedgerService;
use App\Services\VatReturnService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class VatReturnPrintController extends Controller
{
    use ResolvesFinanceReportContext;

    public function __invoke(Request $request, VatReturnService $vatReturnService, ArLedgerService $arLedgerService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $scope = $this->resolveReportBranchScope($request, $arLedgerService);
        $from = trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = trim((string) $request->query('date_to', '')) ?: Carbon::now()->endOfMonth()->format('Y-m-d');

        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

        $report = $vatReturnService->build($from, $to, $scope['branchIds']);
        $company = $this->resolveCompanyHeader();

        return view('finance.vat-return-print', [
            'report' => $report,
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'branchLabel' => $scope['branchLabel'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}

