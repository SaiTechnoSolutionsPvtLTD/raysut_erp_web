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

class ProfitAndLossReport extends Component
{
    use AuthorizesRequests;

    #[Url(except: '')]
    public string $date_from = '';

    #[Url(except: '')]
    public string $date_to = '';

    #[Url(except: '')]
    public string $branch_filter = '';

    public function mount(FinancialStatementsService $statements): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        if ($this->date_from === '') {
            $this->date_from = Carbon::now()->startOfMonth()->format('Y-m-d');
        }
        if ($this->date_to === '') {
            $this->date_to = Carbon::now()->endOfMonth()->format('Y-m-d');
        }

        $accessible = $statements->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1 && $this->branch_filter === '') {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function clearFilters(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->date_from = Carbon::now()->startOfMonth()->format('Y-m-d');
        $this->date_to = Carbon::now()->endOfMonth()->format('Y-m-d');
        $this->branch_filter = '';

        $accessible = app(FinancialStatementsService::class)->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1) {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function exportCsv(FinancialStatementsService $statements): StreamedResponse
    {
        $this->authorize('viewAny', JournalEntry::class);

        $from = $this->date_from !== '' ? $this->date_from : Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = $this->date_to !== '' ? $this->date_to : Carbon::now()->endOfMonth()->format('Y-m-d');
        if ($from > $to) {
            abort(422, 'To Date must be on or after From Date.');
        }

        $requestedBranch = $this->branch_filter !== '' ? (int) $this->branch_filter : null;
        $branchIds = $statements->resolveAccessibleBranchIds(auth()->user(), $requestedBranch);
        $report = $statements->profitAndLoss($from, $to, $branchIds);

        $filename = "profit_and_loss_{$report['date_from']}_to_{$report['date_to']}.csv";

        return response()->streamDownload(function () use ($report) {
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');

            fputcsv($out, ['Profit & Loss Statement', $report['date_from'] . ' to ' . $report['date_to']]);
            fputcsv($out, []);
            fputcsv($out, ['Section / Group', 'Account Code', 'Account Name', 'Amount (OMR)', '% of Income']);

            $writeSection = function (string $title, $groups) use ($out) {
                fputcsv($out, [$title, '', '', '', '']);
                foreach ($groups as $g) {
                    foreach ($g['accounts'] as $acct) {
                        fputcsv($out, [
                            $g['group_name'],
                            $acct['account_code'],
                            $acct['account_name'],
                            number_format((float) $acct['amount'], 3, '.', ''),
                            number_format((float) $acct['pct_of_income'], 2, '.', '') . '%',
                        ]);
                    }
                    fputcsv($out, [
                        'Subtotal - ' . $g['group_name'],
                        '',
                        '',
                        number_format((float) $g['subtotal'], 3, '.', ''),
                        number_format((float) $g['pct_of_income'], 2, '.', '') . '%',
                    ]);
                }
            };

            $t = $report['totals'];
            $writeSection('INCOME', $report['income_groups']);
            fputcsv($out, ['Total Income', '', '', number_format((float) $t['income'], 3, '.', ''), number_format((float) $t['income_pct'], 2, '.', '') . '%']);
            fputcsv($out, []);

            $writeSection('COST OF SALES', $report['cogs_groups']);
            fputcsv($out, ['Total Cost of Sales', '', '', number_format((float) $t['cogs'], 3, '.', ''), number_format((float) $t['cogs_pct'], 2, '.', '') . '%']);
            fputcsv($out, ['GROSS PROFIT', '', '', number_format((float) $t['gross_profit'], 3, '.', ''), number_format((float) $t['gross_profit_pct'], 2, '.', '') . '%']);
            fputcsv($out, []);

            $writeSection('OPERATING EXPENSES', $report['opex_groups']);
            fputcsv($out, ['Total Operating Expenses', '', '', number_format((float) $t['opex'], 3, '.', ''), number_format((float) $t['opex_pct'], 2, '.', '') . '%']);
            fputcsv($out, []);

            $writeSection('OTHER INCOME / EXPENSE', $report['other_groups']);
            fputcsv($out, ['Total Other Income / (Expense)', '', '', number_format((float) $t['other'], 3, '.', ''), number_format((float) $t['other_pct'], 2, '.', '') . '%']);
            fputcsv($out, []);

            fputcsv($out, ['NET PROFIT / (LOSS)', '', '', number_format((float) $t['net_profit'], 3, '.', ''), number_format((float) $t['net_profit_pct'], 2, '.', '') . '%']);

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

        $from = $this->date_from !== '' ? $this->date_from : Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = $this->date_to !== '' ? $this->date_to : Carbon::now()->endOfMonth()->format('Y-m-d');

        $dateError = null;
        $report = null;

        if ($from > $to) {
            $dateError = 'To Date must be on or after From Date.';
        } else {
            $report = $statements->profitAndLoss($from, $to, $branchIds);
        }

        return view('livewire.finance.profit-and-loss-report', [
            'report' => $report,
            'dateError' => $dateError,
            'branches' => $branches,
            'isHq' => $isHq,
        ])->layout('layouts.app');
    }
}
