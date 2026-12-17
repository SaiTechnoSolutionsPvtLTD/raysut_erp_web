<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\CustomerPayment;
use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use App\Services\CurrencyService;
use App\Support\AmountInWords;
use Illuminate\Http\Request;

class PaymentReceiptPrintController extends Controller
{
    public function __invoke(
        Request $request,
        CustomerPayment $payment,
        CashBankDayBookService $dayBookService,
        CurrencyService $currencyService
    ) {
        $this->authorize('view', $payment);
        $payment->load(['customer', 'invoice.branch', 'receivedBy']);

        $journal = JournalEntry::where('source_type', 'CUSTOMER_PAYMENT')
            ->where('source_id', $payment->payment_id)
            ->orderByDesc('journal_id')
            ->first();

        $baseCode = $currencyService->getBaseCurrencyCode();
        $amount = round((float) $payment->amount, 3);

        return view('finance.reports.print-payment-receipt', [
            'title' => 'Payment Receipt — ' . $payment->displayReceiptNo(),
            'banner' => 'PAYMENT RECEIPT',
            'payment' => $payment,
            'receiptNo' => $payment->displayReceiptNo(),
            'journal' => $journal,
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'baseCode' => $baseCode,
            'amountInWords' => AmountInWords::inWords($amount, $baseCode),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
