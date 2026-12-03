<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CashBankBookPrintController extends Controller
{
    public function __invoke(Request $request, CashBankDayBookService $service)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $tab = in_array($request->query('tab'), ['cash', 'bank', 'summary'], true)
            ? (string) $request->query('tab')
            : 'cash';

        $from = trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = trim((string) $request->query('date_to', '')) ?: Carbon::now()->endOfMonth()->format('Y-m-d');

        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

        $company = $service->resolveWholesaleCompanyHeader();
        $summary = null;
        $book = null;

        if ($tab === 'summary') {
            $summary = $service->cashBankSummary($from, $to);
        } else {
            $pool = $tab === 'bank' ? $service->bankAccounts() : $service->cashAccounts();
            $reqAccId = $request->filled('account_id') ? $request->integer('account_id') : null;
            $acc = ($reqAccId && $pool->contains('account_id', $reqAccId))
                ? $pool->firstWhere('account_id', $reqAccId)
                : $pool->first();

            if ($acc) {
                $book = $service->cashBankBook((int) $acc->account_id, $from, $to);
            }
        }

        return view('finance.cash-bank-book-print', [
            'tab' => $tab,
            'from' => $from,
            'to' => $to,
            'book' => $book,
            'summary' => $summary,
            'company' => $company,
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
