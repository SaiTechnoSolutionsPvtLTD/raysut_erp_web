<?php

namespace App\Livewire\Finance;

use App\Models\Branch;
use App\Models\JournalEntry;
use App\Services\FinancialStatementsService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Url;
use Livewire\Component;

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
