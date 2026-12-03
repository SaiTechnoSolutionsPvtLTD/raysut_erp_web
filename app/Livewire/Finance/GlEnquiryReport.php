<?php

namespace App\Livewire\Finance;

use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Services\FinancialStatementsService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Url;
use Livewire\Component;

class GlEnquiryReport extends Component
{
    use AuthorizesRequests;

    #[Url(except: '')]
    public string $account_id = '';

    #[Url(except: '')]
    public string $date_from = '';

    #[Url(except: '')]
    public string $date_to = '';

    #[Url(except: '')]
    public string $branch_filter = '';

    #[Url(except: '')]
    public string $selectedMonth = '';

    public function mount(FinancialStatementsService $statements): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        if ($this->date_from === '') {
            $this->date_from = Carbon::now()->startOfYear()->format('Y-m-d');
        }
        if ($this->date_to === '') {
            $this->date_to = Carbon::now()->format('Y-m-d');
        }

        $accessible = $statements->resolveAccessibleBranchIds(auth()->user());
        if ($accessible !== null && count($accessible) === 1 && $this->branch_filter === '') {
            $this->branch_filter = (string) $accessible[0];
        }
    }

    public function updatedAccountId(): void
    {
        $this->selectedMonth = '';
    }

    public function selectMonth(string $ym): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->selectedMonth = $this->selectedMonth === $ym ? '' : $ym;
    }

    public function clearFilters(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->account_id = '';
        $this->selectedMonth = '';
        $this->date_from = Carbon::now()->startOfYear()->format('Y-m-d');
        $this->date_to = Carbon::now()->format('Y-m-d');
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

        $accountOptions = ChartOfAccount::with('accountType')
            ->orderBy('account_code')
            ->get()
            ->map(function (ChartOfAccount $a) {
                $groupTag = $a->is_group ? ' [Group]' : '';
                return [
                    'id' => (string) $a->account_id,
                    'label' => $a->account_code . ' — ' . $a->account_name . $groupTag,
                    'sublabel' => $a->accountType?->type_name ?? $a->accountType?->type_code ?? '',
                    'keywords' => $a->account_code . ' ' . $a->account_name . ($a->is_group ? ' group' : ''),
                ];
            })
            ->values()
            ->all();

        $from = $this->date_from !== '' ? $this->date_from : Carbon::now()->startOfYear()->format('Y-m-d');
        $to = $this->date_to !== '' ? $this->date_to : Carbon::now()->format('Y-m-d');

        $dateError = null;
        $enquiry = null;

        if ($from > $to) {
            $dateError = 'To Date must be on or after From Date.';
        } elseif ((int) $this->account_id > 0 && ChartOfAccount::where('account_id', (int) $this->account_id)->exists()) {
            $month = $this->selectedMonth !== '' ? $this->selectedMonth : null;
            $enquiry = $statements->glEnquiry((int) $this->account_id, $from, $to, $branchIds, $month);
        }

        return view('livewire.finance.gl-enquiry-report', [
            'enquiry' => $enquiry,
            'dateError' => $dateError,
            'accountOptions' => $accountOptions,
            'branches' => $branches,
            'isHq' => $isHq,
        ])->layout('layouts.app');
    }
}
