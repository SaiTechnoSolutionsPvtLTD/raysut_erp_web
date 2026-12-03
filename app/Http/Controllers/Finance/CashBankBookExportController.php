<?php

namespace App\Http\Controllers\Finance;

use App\Exports\Finance\CashBankBookExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesFinanceReportContext;
use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class CashBankBookExportController extends Controller
{
    use ResolvesFinanceReportContext;

    public function pdf(Request $request, CashBankDayBookService $service)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->buildContext($request, $service);
        $company = $this->resolveCompanyHeader();

        $title = match ($ctx['tab']) {
            'summary' => 'Cash & Bank Summary',
            'bank' => 'Bank Book',
            default => 'Cash Book',
        };

        $pdf = Pdf::loadView('finance.pdf.cash-bank-book', [
            'title' => $title,
            'companyName' => $company['companyName'],
            'companyAddress' => $company['companyAddress'],
            'logoDataUri' => $company['logoDataUri'],
            'asOfDate' => "{$ctx['from']} to {$ctx['to']}",
            'tab' => $ctx['tab'],
            'from' => $ctx['from'],
            'to' => $ctx['to'],
            'book' => $ctx['book'],
            'summary' => $ctx['summary'],
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'orientation' => 'landscape',
        ])->setPaper('a4', 'landscape');

        $filename = $this->filename($ctx, 'pdf');

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function excel(Request $request, CashBankDayBookService $service)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ctx = $this->buildContext($request, $service);
        $filename = $this->filename($ctx, 'xlsx');

        return Excel::download(
            new CashBankBookExport($ctx['tab'], $ctx['from'], $ctx['to'], $ctx['book'], $ctx['summary']),
            $filename
        );
    }

    /**
     * @return array{tab: string, from: string, to: string, book: ?array, summary: ?array}
     */
    protected function buildContext(Request $request, CashBankDayBookService $service): array
    {
        $tab = in_array($request->query('tab'), ['cash', 'bank', 'summary'], true)
            ? (string) $request->query('tab')
            : 'cash';

        $from = trim((string) $request->query('date_from', '')) ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = trim((string) $request->query('date_to', '')) ?: Carbon::now()->endOfMonth()->format('Y-m-d');

        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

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

        return [
            'tab' => $tab,
            'from' => $from,
            'to' => $to,
            'book' => $book,
            'summary' => $summary,
        ];
    }

    protected function filename(array $ctx, string $ext): string
    {
        $fromTag = str_replace('-', '', $ctx['from']);
        $toTag = str_replace('-', '', $ctx['to']);

        if ($ctx['tab'] === 'summary') {
            return "cash_bank_summary_{$fromTag}_{$toTag}.{$ext}";
        }

        $prefix = $ctx['tab'] === 'bank' ? 'bank_book' : 'cash_book';
        $code = $ctx['book'] ? strtolower((string) $ctx['book']['account']->account_code) : 'none';

        return "{$prefix}_{$code}_{$fromTag}_{$toTag}.{$ext}";
    }
}
