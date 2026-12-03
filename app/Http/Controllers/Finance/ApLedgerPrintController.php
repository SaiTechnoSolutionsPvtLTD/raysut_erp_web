<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Services\ApLedgerService;
use App\Services\CashBankDayBookService;
use App\Services\FinancialStatementsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApLedgerPrintController extends Controller
{
    public function supplierLedger(
        Request $request,
        ApLedgerService $apLedger,
        CashBankDayBookService $dayBookService,
        FinancialStatementsService $statements
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $type = trim((string) $request->query('type', 'statement'));
        $branchFilter = $request->filled('branch_filter') ? $request->integer('branch_filter') : null;
        $branchIds = $apLedger->resolveAccessibleBranchIds($request->user(), $branchFilter);
        if ($branchIds !== null && empty($branchIds)) {
            abort(403, 'You do not have access to the selected branch.');
        }

        $branchLabel = $statements->resolveBranchLabel($branchIds, $branchFilter);
        $company = $dayBookService->resolveWholesaleCompanyHeader();

        if ($type === 'balance-summary') {
            $summary = $apLedger->balanceSummary($branchIds);

            return view('finance.reports.print-ap-report', [
                'mode' => 'balance-summary',
                'title' => 'Supplier Balance Summary',
                'banner' => 'SUPPLIER BALANCE SUMMARY (AS OF ' . $summary['as_of_date'] . ')',
                'summary' => $summary,
                'company' => $company,
                'branchLabel' => $branchLabel,
                'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
                'generatedAt' => now()->format('Y-m-d H:i:s'),
            ]);
        }

        $supplierId = $request->integer('supplier_id');
        abort_if($supplierId <= 0, 404, 'Supplier is required.');
        $supplier = Supplier::findOrFail($supplierId);

        if ($type === 'bills') {
            $bills = $apLedger->outstandingBills($supplier->supplier_id, $branchIds);

            return view('finance.reports.print-ap-report', [
                'mode' => 'bills',
                'title' => 'Supplier Outstanding Bills — ' . $supplier->supplier_name,
                'banner' => 'SUPPLIER OUTSTANDING BILLS — ' . $supplier->supplier_code . ' ' . $supplier->supplier_name,
                'supplier' => $supplier,
                'bills' => $bills,
                'company' => $company,
                'branchLabel' => $branchLabel,
                'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
                'generatedAt' => now()->format('Y-m-d H:i:s'),
            ]);
        }

        $statement = $apLedger->statement($supplier->supplier_id, $branchIds);

        return view('finance.reports.print-ap-report', [
            'mode' => 'statement',
            'title' => 'Statement of Accounts Payable — ' . $supplier->supplier_name,
            'banner' => 'STATEMENT OF ACCOUNTS PAYABLE — ' . $supplier->supplier_code . ' ' . $supplier->supplier_name,
            'supplier' => $supplier,
            'statement' => $statement,
            'company' => $company,
            'branchLabel' => $branchLabel,
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }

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

    public function supplierLedgerCsv(Request $request, ApLedgerService $apLedger): StreamedResponse
    {
        $this->authorize('viewAny', JournalEntry::class);

        $type = trim((string) $request->query('type', 'statement'));
        $branchFilter = $request->filled('branch_filter') ? $request->integer('branch_filter') : null;
        $branchIds = $apLedger->resolveAccessibleBranchIds($request->user(), $branchFilter);
        if ($branchIds !== null && empty($branchIds)) {
            abort(403, 'You do not have access to the selected branch.');
        }

        if ($type === 'balance-summary') {
            $summary = $apLedger->balanceSummary($branchIds);

            return response()->streamDownload(function () use ($summary) {
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Supplier Code', 'Supplier Name', 'Currency', 'Bills', 'Total Billed (OMR)', 'Total Paid (OMR)', 'Overdue (OMR)', 'Balance (OMR)']);
                foreach ($summary['rows'] as $row) {
                    fputcsv($out, [$row['supplier_code'], $row['supplier_name'], $row['currency_code'], $row['bill_count'], number_format((float) $row['billed'], 3, '.', ''), number_format((float) $row['paid'], 3, '.', ''), number_format((float) $row['overdue'], 3, '.', ''), number_format((float) $row['balance'], 3, '.', '')]);
                }
                $t = $summary['totals'];
                fputcsv($out, ['TOTALS', '', '', $t['bill_count'], number_format((float) $t['billed'], 3, '.', ''), number_format((float) $t['paid'], 3, '.', ''), number_format((float) $t['overdue'], 3, '.', ''), number_format((float) $t['balance'], 3, '.', '')]);
                fclose($out);
            }, "supplier_balance_summary_{$summary['as_of_date']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $supplierId = $request->integer('supplier_id');
        abort_if($supplierId <= 0, 404, 'Supplier is required.');
        $supplier = Supplier::findOrFail($supplierId);
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $supplier->supplier_code) ?: $supplier->supplier_id;

        if ($type === 'bills') {
            $bills = $apLedger->outstandingBills($supplier->supplier_id, $branchIds);

            return response()->streamDownload(function () use ($bills) {
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Bill No', 'Vendor Ref', 'Bill Date', 'Due Date', 'Days Overdue', 'Total (OMR)', 'Paid (OMR)', 'Balance (OMR)', 'Status']);
                foreach ($bills as $b) {
                    fputcsv($out, [$b['bill_no'], $b['supplier_bill_ref'], $b['bill_date'], $b['due_date'], $b['days_overdue'], number_format((float) $b['base_amount'], 3, '.', ''), number_format((float) $b['paid_amount'], 3, '.', ''), number_format((float) $b['balance'], 3, '.', ''), $b['status']]);
                }
                fclose($out);
            }, "supplier_outstanding_bills_{$code}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $statement = $apLedger->statement($supplier->supplier_id, $branchIds);

        return response()->streamDownload(function () use ($statement) {
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Type', 'Reference', 'Description', 'Branch', 'Foreign Amt', 'Debit (OMR)', 'Credit (OMR)', 'Running Balance (OMR)']);
            foreach ($statement['rows'] as $r) {
                fputcsv($out, [$r['date'], $r['type'], $r['reference'], $r['description'], $r['branch_name'], $r['currency_code'] . ' ' . number_format((float) $r['foreign_amount'], 3, '.', ''), number_format((float) $r['debit'], 3, '.', ''), number_format((float) $r['credit'], 3, '.', ''), number_format((float) $r['running_balance'], 3, '.', '')]);
            }
            fclose($out);
        }, "supplier_statement_{$code}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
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
