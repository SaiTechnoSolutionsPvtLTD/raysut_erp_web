<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\BankReconciliation;
use App\Services\BankReconciliationService;
use App\Services\CashBankDayBookService;
use Illuminate\Http\Request;

class BankReconciliationPrintController extends Controller
{
    public function __invoke(
        Request $request,
        BankReconciliation $reconciliation,
        BankReconciliationService $reconciliationService,
        CashBankDayBookService $dayBookService
    ) {
        $this->authorize('view', $reconciliation);

        $reconciliation->load(['bankAccount.glAccount', 'items', 'finaliser', 'creator']);
        $tickedIds = $reconciliation->items->pluck('journal_line_id')->map(fn ($id) => (int) $id)->all();

        $snapshot = $reconciliationService->computeSnapshot(
            $reconciliation->bankAccount,
            $reconciliation->statement_date->format('Y-m-d'),
            (float) $reconciliation->statement_balance,
            $tickedIds,
            $reconciliation
        );

        return view('finance.reports.print-bank-reconciliation', [
            'reconciliation' => $reconciliation,
            'snapshot' => $snapshot,
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
