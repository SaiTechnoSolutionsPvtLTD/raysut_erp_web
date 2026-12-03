<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use App\Services\CurrencyService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AccVouchersPrintController extends Controller
{
    public function __invoke(Request $request, CashBankDayBookService $service, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $filters = [
            'date_from' => trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfMonth()->format('Y-m-d'),
            'date_to' => trim((string) $request->query('date_to', '')) ?: Carbon::now()->endOfMonth()->format('Y-m-d'),
            'voucher_type' => trim((string) $request->query('voucher_type', '')),
            'status' => trim((string) $request->query('status', '')),
            'account_id' => $request->query('account_id', ''),
            'created_by' => $request->query('created_by', ''),
            'search' => trim((string) $request->query('search', '')),
        ];

        if ($filters['date_from'] > $filters['date_to']) {
            abort(422, 'To Date must be on or after From Date.');
        }

        $limited = $service->accVouchersLimited($filters);
        $company = $service->resolveWholesaleCompanyHeader();

        return view('finance.acc-vouchers-print', [
            'vouchers' => $limited['vouchers'],
            'totalMatching' => $limited['total_count'],
            'isTruncated' => $limited['is_truncated'],
            'screenLimit' => $limited['limit'],
            'filters' => $filters,
            'company' => $company,
            'baseCode' => $currencyService->getBaseCurrencyCode(),
            'sourceLabels' => CashBankDayBookService::SOURCE_LABELS,
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
