<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Services\ArLedgerService;
use App\Services\CreditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class CustomerLedgerPdfController extends Controller
{
    use ResolvesFinanceReportContext;

    public function invoices(
        Request $request,
        ArLedgerService $arLedgerService,
        CreditService $creditService
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $customerId = $request->integer('customer_id');
        abort_if($customerId <= 0, 404, 'Customer is required.');

        $customer = Customer::with(['paymentTerm', 'creditTerms'])->findOrFail($customerId);
        $scope = $this->resolveReportBranchScope($request, $arLedgerService);
        $company = $this->resolveCompanyHeader();

        $asOfDate = now()->toDateString();
        $creditSummary = $creditService->check($customer, 0.0);
        $ledgerBalance = $arLedgerService->customerBalance((int) $customer->customer_id, $scope['branchIds']);
        $invoices = $arLedgerService->outstandingInvoices((int) $customer->customer_id, $scope['branchIds'], $asOfDate);

        $totals = [
            'grand_total' => round((float) $invoices->sum('grand_total'), 3),
            'amount_paid' => round((float) $invoices->sum('amount_paid'), 3),
            'credited_amount' => round((float) $invoices->sum('credited_amount'), 3),
            'balance' => round((float) $invoices->sum('balance'), 3),
        ];

        $termsDays = $customer->getEffectivePaymentTermsDays();
        $termName = $customer->paymentTerm?->term_name;
        $paymentTermsLabel = $termName ? "{$termName} ({$termsDays} days)" : "{$termsDays} days";

        $pdf = Pdf::loadView('finance.pdf.customer-invoices', [
            'title' => 'Outstanding Invoices',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'customer' => $customer,
            'creditSummary' => $creditSummary,
            'ledgerBalance' => $ledgerBalance,
            'paymentTermsLabel' => $paymentTermsLabel,
            'branchLabel' => $scope['branchLabel'],
            'asOfDate' => $asOfDate,
            'invoices' => $invoices,
            'totals' => $totals,
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'portrait',
        ])->setPaper('a4', 'portrait');

        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($customer->customer_code ?: $customer->customer_id));
        $filename = "outstanding_invoices_{$slug}_{$asOfDate}.pdf";

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function statement(
        Request $request,
        ArLedgerService $arLedgerService,
        CreditService $creditService
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $customerId = $request->integer('customer_id');
        abort_if($customerId <= 0, 404, 'Customer is required.');

        $customer = Customer::with(['paymentTerm', 'creditTerms'])->findOrFail($customerId);
        $scope = $this->resolveReportBranchScope($request, $arLedgerService);
        $company = $this->resolveCompanyHeader();

        $asOfDate = now()->toDateString();
        $creditSummary = $creditService->check($customer, 0.0);
        $ledgerBalance = $arLedgerService->customerBalance((int) $customer->customer_id, $scope['branchIds']);
        $statement = $arLedgerService->statement((int) $customer->customer_id, $scope['branchIds']);

        $termsDays = $customer->getEffectivePaymentTermsDays();
        $termName = $customer->paymentTerm?->term_name;
        $paymentTermsLabel = $termName ? "{$termName} ({$termsDays} days)" : "{$termsDays} days";

        $pdf = Pdf::loadView('finance.pdf.customer-statement', [
            'title' => 'Customer Statement',
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'customer' => $customer,
            'creditSummary' => $creditSummary,
            'ledgerBalance' => $ledgerBalance,
            'paymentTermsLabel' => $paymentTermsLabel,
            'branchLabel' => $scope['branchLabel'],
            'asOfDate' => $asOfDate,
            'statement' => $statement,
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'portrait',
        ])->setPaper('a4', 'portrait');

        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($customer->customer_code ?: $customer->customer_id));
        $filename = "customer_statement_{$slug}_{$asOfDate}.pdf";

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }
}
