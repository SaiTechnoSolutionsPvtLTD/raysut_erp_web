<?php

namespace App\Livewire\Finance;

use App\Models\Branch;
use App\Models\JournalEntry;
use App\Services\VatReturnService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VatReturnReport extends Component
{
    use AuthorizesRequests;

    #[Url(except: '')]
    public string $date_from = '';

    #[Url(except: '')]
    public string $date_to = '';

    #[Url(except: '')]
    public string $branch_filter = '';

    public function mount(VatReturnService $vatReturnService): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        if ($this->date_from === '') {
            $this->date_from = Carbon::now()->startOfMonth()->format('Y-m-d');
        }
        if ($this->date_to === '') {
            $this->date_to = Carbon::now()->endOfMonth()->format('Y-m-d');
        }

        $accessible = $vatReturnService->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1) {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function clearFilters(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->date_from = Carbon::now()->startOfMonth()->format('Y-m-d');
        $this->date_to = Carbon::now()->endOfMonth()->format('Y-m-d');
        $this->branch_filter = '';

        $accessible = app(VatReturnService::class)->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1) {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function exportCsv(VatReturnService $vatReturnService): StreamedResponse
    {
        $this->authorize('viewAny', JournalEntry::class);

        $from = $this->date_from !== '' ? $this->date_from : Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = $this->date_to !== '' ? $this->date_to : Carbon::now()->endOfMonth()->format('Y-m-d');

        $requestedBranch = $this->branch_filter !== '' ? (int) $this->branch_filter : null;
        $branchIds = $vatReturnService->resolveAccessibleBranchIds(auth()->user(), $requestedBranch);
        $report = $vatReturnService->build($from, $to, $branchIds);

        $filename = "vat_return_{$report['date_from']}_to_{$report['date_to']}.csv";

        return response()->streamDownload(function () use ($report) {
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');

            fputcsv($out, ['VAT Return Report', $report['date_from'] . ' to ' . $report['date_to']]);
            fputcsv($out, []);

            // Sales (Output VAT)
            fputcsv($out, ['SALES (OUTPUT VAT)']);
            fputcsv($out, ['Tax Rate', 'Code', 'Rate %', 'Documents', 'Taxable Value (OMR)', 'VAT Amount (OMR)']);
            foreach ($report['sales_rows'] as $row) {
                fputcsv($out, [
                    $row['tax_name'],
                    $row['tax_code'],
                    number_format((float) $row['rate_percent'], 2, '.', ''),
                    $row['doc_count'],
                    number_format((float) $row['taxable_value'], 3, '.', ''),
                    number_format((float) $row['vat_amount'], 3, '.', ''),
                ]);
            }
            fputcsv($out, [
                'Total Output VAT',
                '',
                '',
                $report['totals']['sales_doc_count'],
                number_format((float) $report['totals']['sales_taxable'], 3, '.', ''),
                number_format((float) $report['totals']['output_vat'], 3, '.', ''),
            ]);
            fputcsv($out, []);

            // Purchases (Input VAT)
            fputcsv($out, ['PURCHASES (INPUT VAT)']);
            fputcsv($out, ['Tax Rate', 'Code', 'Rate %', 'Documents', 'Taxable Value (OMR)', 'VAT Amount (OMR)']);
            foreach ($report['purchase_rows'] as $row) {
                fputcsv($out, [
                    $row['tax_name'],
                    $row['tax_code'],
                    number_format((float) $row['rate_percent'], 2, '.', ''),
                    $row['doc_count'],
                    number_format((float) $row['taxable_value'], 3, '.', ''),
                    number_format((float) $row['vat_amount'], 3, '.', ''),
                ]);
            }
            fputcsv($out, [
                'Total Input VAT',
                '',
                '',
                $report['totals']['purchases_doc_count'],
                number_format((float) $report['totals']['purchases_taxable'], 3, '.', ''),
                number_format((float) $report['totals']['input_vat'], 3, '.', ''),
            ]);
            fputcsv($out, []);

            // Net & Ledger Reconciliation
            fputcsv($out, [
                'Net VAT (' . $report['totals']['net_position'] . ')',
                '',
                '',
                '',
                '',
                number_format((float) $report['totals']['net_vat'], 3, '.', ''),
            ]);
            fputcsv($out, []);
            fputcsv($out, ['LEDGER RECONCILIATION', 'Report Total (OMR)', 'VAT Ledger Accounts (OMR)', 'Difference (OMR)']);
            fputcsv($out, [
                'Output VAT',
                number_format((float) $report['totals']['output_vat'], 3, '.', ''),
                number_format((float) $report['reconciliation']['ledger_output_vat'], 3, '.', ''),
                number_format((float) $report['reconciliation']['output_diff'], 3, '.', ''),
            ]);
            fputcsv($out, [
                'Input VAT',
                number_format((float) $report['totals']['input_vat'], 3, '.', ''),
                number_format((float) $report['reconciliation']['ledger_input_vat'], 3, '.', ''),
                number_format((float) $report['reconciliation']['input_diff'], 3, '.', ''),
            ]);

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function render(VatReturnService $vatReturnService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $user = auth()->user();
        $allAccessible = $vatReturnService->resolveAccessibleBranchIds($user);
        $isHq = $allAccessible === null;

        $requestedBranch = $this->branch_filter !== '' ? (int) $this->branch_filter : null;
        $branchIds = $vatReturnService->resolveAccessibleBranchIds($user, $requestedBranch);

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
            $report = $vatReturnService->build($from, $to, $branchIds);
        }

        return view('livewire.finance.vat-return-report', [
            'report' => $report,
            'dateError' => $dateError,
            'branches' => $branches,
            'isHq' => $isHq,
        ])->layout('layouts.app');
    }
}
