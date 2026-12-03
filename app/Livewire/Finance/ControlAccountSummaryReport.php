<?php

namespace App\Livewire\Finance;

use App\Models\Branch;
use App\Models\JournalEntry;
use App\Services\FinancialStatementsService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ControlAccountSummaryReport extends Component
{
    use AuthorizesRequests;

    #[Url(except: '')]
    public string $as_of = '';

    #[Url(except: '')]
    public string $branch_filter = '';

    public function mount(FinancialStatementsService $statements): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        if ($this->as_of === '') {
            $this->as_of = Carbon::now()->format('Y-m-d');
        }

        $accessible = $statements->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1 && $this->branch_filter === '') {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function clearFilters(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->as_of = Carbon::now()->format('Y-m-d');
        $this->branch_filter = '';

        $accessible = app(FinancialStatementsService::class)->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1) {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function exportCsv(FinancialStatementsService $statements): StreamedResponse
    {
        $this->authorize('viewAny', JournalEntry::class);

        $asOf = $this->as_of !== '' ? $this->as_of : Carbon::now()->format('Y-m-d');
        $requestedBranch = $this->branch_filter !== '' ? (int) $this->branch_filter : null;
        $branchIds = $statements->resolveAccessibleBranchIds(auth()->user(), $requestedBranch);
        $report = $statements->controlAccountSummary($asOf, $branchIds);

        $filename = "control_account_summary_{$report['as_of']}.csv";

        return response()->streamDownload(function () use ($report) {
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');

            fputcsv($out, ['Control Account Summary', 'As of ' . $report['as_of']]);
            fputcsv($out, []);
            fputcsv($out, ['Control Account', 'Code', 'GL Balance (OMR)', 'Sub-Ledger Total (OMR)', 'Difference (OMR)', 'Status']);

            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['account_name'],
                    $row['account_code'],
                    number_format((float) $row['gl_balance'], 3, '.', ''),
                    number_format((float) $row['subledger_total'], 3, '.', ''),
                    number_format((float) $row['difference'], 3, '.', ''),
                    $row['is_reconciled'] ? 'RECONCILED' : 'VARIANCE',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function render(FinancialStatementsService $statements)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $user = auth()->user();
        $allAccessible = $statements->resolveAccessibleBranchIds($user);
        $isHq = $allAccessible === null;

        $requestedBranch = $this->branch_filter !== '' ? (int) $this->branch_filter : null;
        $branchIds = $statements->resolveAccessibleBranchIds($user, $requestedBranch);

        $branches = $isHq
            ? Branch::where('is_active', true)->orderBy('branch_name')->get()
            : Branch::whereIn('branch_id', $allAccessible ?? [])->where('is_active', true)->orderBy('branch_name')->get();

        $asOf = $this->as_of !== '' ? $this->as_of : Carbon::now()->format('Y-m-d');
        $report = $statements->controlAccountSummary($asOf, $branchIds);

        return view('livewire.finance.control-account-summary-report', [
            'report' => $report,
            'branches' => $branches,
            'isHq' => $isHq,
        ])->layout('layouts.app');
    }
}
