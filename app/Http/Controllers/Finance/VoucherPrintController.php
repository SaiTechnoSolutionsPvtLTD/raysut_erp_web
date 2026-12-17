<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Livewire\Finance\VoucherManagement;
use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use App\Services\CurrencyService;
use App\Support\AmountInWords;
use Illuminate\Http\Request;

class VoucherPrintController extends Controller
{
    public function __invoke(
        Request $request,
        JournalEntry $journal,
        CashBankDayBookService $service,
        CurrencyService $currencyService
    ) {
        $this->authorize('view', $journal);

        $journal->load(['lines.account', 'branch', 'creator', 'poster', 'fiscalPeriod', 'reversedOf']);

        $company = $service->resolveWholesaleCompanyHeader();
        $baseCode = $currencyService->getBaseCurrencyCode();
        $totalAmount = round((float) $journal->total_debit, 3);
        $amountInWords = AmountInWords::inWords($totalAmount, $baseCode);

        $src = strtoupper((string) ($journal->source_type ?: 'MANUAL'));
        $voucherTitle = match ($src) {
            'CASH_PAYMENT' => 'CASH PAYMENT VOUCHER',
            'BANK_PAYMENT' => 'BANK PAYMENT VOUCHER',
            'CASH_RECEIPT' => 'CASH RECEIPT VOUCHER',
            'BANK_RECEIPT' => 'BANK RECEIPT VOUCHER',
            'CONTRA' => 'CONTRA VOUCHER',
            'PETTY_CASH' => 'PETTY CASH VOUCHER',
            default => 'ACCOUNTING VOUCHER',
        };

        return view('finance.voucher-print', [
            'voucher' => $journal,
            'voucherTitle' => $voucherTitle,
            'voucherTypeLabel' => VoucherManagement::VOUCHER_TYPES[$src]
                ?? CashBankDayBookService::SOURCE_LABELS[$src]
                ?? $src,
            'company' => $company,
            'baseCode' => $baseCode,
            'totalAmount' => $totalAmount,
            'amountInWords' => $amountInWords,
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
