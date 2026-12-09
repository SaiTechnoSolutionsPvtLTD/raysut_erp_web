<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\SupplierLedgerExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\Branch;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Services\ApLedgerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class SupplierLedgerExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, ApLedgerService $apLedger)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $context = $this->buildLedgerContext($request, $apLedger);
        $company = $this->resolveCompanyHeader();
        $asOfDate = $context['asOfDate'];

        $common = [
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'branchLabel' => $context['branchLabel'],
            'asOfDate' => $asOfDate,
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ];

        if ($context['mode'] === 'balance-summary') {
            $pdf = Pdf::loadView('finance.pdf.supplier-balance-summary', array_merge($common, [
                'title' => 'Supplier Balance Summary',
                'summary' => $context['summary'],
                'orientation' => 'portrait',
            ]))->setPaper('a4', 'portrait');

            $filename = "supplier_balance_summary_{$asOfDate}.pdf";
        } elseif ($context['mode'] === 'bills') {
            $supplier = $context['supplier'];
            $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($supplier->supplier_code ?: $supplier->supplier_id));

            $pdf = Pdf::loadView('finance.pdf.supplier-bills', array_merge($common, [
                'title' => 'Outstanding Supplier Bills',
                'supplier' => $supplier,
                'paymentTermsLabel' => $context['paymentTermsLabel'],
                'ledgerBalance' => $context['ledgerBalance'],
                'bills' => $context['bills'],
                'totals' => $context['totals'],
                'orientation' => 'landscape',
            ]))->setPaper('a4', 'landscape');

            $filename = "supplier_outstanding_bills_{$slug}_{$asOfDate}.pdf";
        } else {
            $supplier = $context['supplier'];
            $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($supplier->supplier_code ?: $supplier->supplier_id));

            $pdf = Pdf::loadView('finance.pdf.supplier-statement', array_merge($common, [
                'title' => 'Supplier Account Statement',
                'supplier' => $supplier,
                'paymentTermsLabel' => $context['paymentTermsLabel'],
                'ledgerBalance' => $context['ledgerBalance'],
                'statement' => $context['statement'],
                'orientation' => 'landscape',
            ]))->setPaper('a4', 'landscape');

            $filename = "supplier_statement_{$slug}_{$asOfDate}.pdf";
        }

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, ApLedgerService $apLedger)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $context = $this->buildLedgerContext($request, $apLedger);
        $asOfDate = $context['asOfDate'];

        if ($context['mode'] === 'balance-summary') {
            $filename = "supplier_balance_summary_{$asOfDate}.xlsx";
        } else {
            $supplier = $context['supplier'];
            $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($supplier->supplier_code ?: $supplier->supplier_id));
            $prefix = $context['mode'] === 'bills' ? 'supplier_outstanding_bills' : 'supplier_statement';
            $filename = "{$prefix}_{$slug}_{$asOfDate}.xlsx";
        }

        return Excel::download(
            new SupplierLedgerExport($context['mode'], $context, $context['filtersSummary']),
            $filename
        );
    }

    /**
     * Resolve supplier ledger payload, branch access scope, and filter label for PDF/Excel exports.
     *
     * @return array<string, mixed>
     */
    protected function buildLedgerContext(Request $request, ApLedgerService $apLedger): array
    {
        $rawType = strtolower(trim((string) $request->query('type', 'statement')));
        $mode = match ($rawType) {
            'balance-summary' => 'balance-summary',
            'bills' => 'bills',
            default => 'statement',
        };

        $branchFilter = $request->filled('branch_filter')
            ? $request->integer('branch_filter')
            : ($request->filled('branch_id') ? $request->integer('branch_id') : null);
        if ($branchFilter !== null && $branchFilter <= 0) {
            $branchFilter = null;
        }

        $branchIds = $apLedger->resolveAccessibleBranchIds($request->user(), $branchFilter);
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

        $asOfDate = now()->toDateString();

        if ($mode === 'balance-summary') {
            $summary = $apLedger->balanceSummary($branchIds);

            return [
                'mode' => 'balance-summary',
                'asOfDate' => (string) ($summary['as_of_date'] ?? $asOfDate),
                'branchLabel' => $branchLabel,
                'filtersSummary' => "Scope: All Suppliers | Branch: {$branchLabel}",
                'summary' => $summary,
            ];
        }

        $supplierId = $request->integer('supplier_id');
        abort_if($supplierId <= 0, 404, 'Supplier is required.');
        $supplier = Supplier::findOrFail($supplierId);

        $terms = (int) ($supplier->payment_terms_days ?? 0);
        $paymentTermsLabel = $terms > 0 ? "Net {$terms} days" : 'Immediate / Cash';
        $ledgerBalance = $apLedger->supplierBalance((int) $supplier->supplier_id, $branchIds);
        $filtersSummary = "Supplier: {$supplier->supplier_code} — {$supplier->supplier_name} | Branch: {$branchLabel}";

        if ($mode === 'bills') {
            $bills = $apLedger->outstandingBills((int) $supplier->supplier_id, $branchIds);
            $totals = [
                'base_amount' => round((float) $bills->sum('base_amount'), 3),
                'paid_amount' => round((float) $bills->sum('paid_amount'), 3),
                'balance' => round((float) $bills->sum('balance'), 3),
            ];

            return [
                'mode' => 'bills',
                'asOfDate' => $asOfDate,
                'branchLabel' => $branchLabel,
                'filtersSummary' => $filtersSummary,
                'supplier' => $supplier,
                'paymentTermsLabel' => $paymentTermsLabel,
                'ledgerBalance' => $ledgerBalance,
                'bills' => $bills,
                'totals' => $totals,
            ];
        }

        $statement = $apLedger->statement((int) $supplier->supplier_id, $branchIds);

        return [
            'mode' => 'statement',
            'asOfDate' => $asOfDate,
            'branchLabel' => $branchLabel,
            'filtersSummary' => $filtersSummary,
            'supplier' => $supplier,
            'paymentTermsLabel' => $paymentTermsLabel,
            'ledgerBalance' => $ledgerBalance,
            'statement' => $statement,
        ];
    }
}
