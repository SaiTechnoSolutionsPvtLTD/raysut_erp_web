<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\CustomerCreditNote;
use App\Models\SupplierDebitNote;
use App\Services\CashBankDayBookService;
use App\Services\CurrencyService;
use App\Support\AmountInWords;
use Illuminate\Http\Request;

class CreditDebitNotePrintController extends Controller
{
    public function creditNote(
        Request $request,
        CustomerCreditNote $note,
        CashBankDayBookService $dayBookService,
        CurrencyService $currencyService
    ) {
        $this->authorize('view', $note);
        $note->load(['customer', 'invoice', 'taxRate', 'journal', 'creator']);

        $baseCode = $currencyService->getBaseCurrencyCode();
        $totalAmount = round((float) $note->total_amount, 3);

        return view('finance.reports.print-adjustment-note', [
            'kind' => 'CREDIT_NOTE',
            'title' => 'Customer Credit Note — ' . $note->note_no,
            'banner' => 'CUSTOMER CREDIT NOTE',
            'note' => $note,
            'partyLabel' => 'Customer',
            'partyName' => $note->customer?->customer_name ?? 'N/A',
            'partyCode' => $note->customer?->customer_code ?? '—',
            'docLabel' => 'Sales Invoice',
            'docNo' => $note->invoice?->invoice_no ?? '—',
            'docDate' => $note->invoice?->invoice_date?->format('Y-m-d') ?? '—',
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'baseCode' => $baseCode,
            'amountInWords' => AmountInWords::inWords($totalAmount, $baseCode),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function debitNote(
        Request $request,
        SupplierDebitNote $note,
        CashBankDayBookService $dayBookService,
        CurrencyService $currencyService
    ) {
        $this->authorize('view', $note);
        $note->load(['supplier', 'bill', 'taxRate', 'journal', 'creator']);

        $baseCode = $currencyService->getBaseCurrencyCode();
        $totalAmount = round((float) $note->total_amount, 3);

        return view('finance.reports.print-adjustment-note', [
            'kind' => 'DEBIT_NOTE',
            'title' => 'Supplier Debit Note — ' . $note->note_no,
            'banner' => 'SUPPLIER DEBIT NOTE',
            'note' => $note,
            'partyLabel' => 'Supplier',
            'partyName' => $note->supplier?->supplier_name ?? 'N/A',
            'partyCode' => $note->supplier?->supplier_code ?? '—',
            'docLabel' => 'Supplier Bill',
            'docNo' => $note->bill?->bill_no ?? '—',
            'docDate' => $note->bill?->bill_date?->format('Y-m-d') ?? '—',
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'baseCode' => $baseCode,
            'amountInWords' => AmountInWords::inWords($totalAmount, $baseCode),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
