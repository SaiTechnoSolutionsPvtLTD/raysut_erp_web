<?php

namespace App\Livewire\Finance;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Services\ArLedgerService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

class ArAgeingReport extends Component
{
    use AuthorizesRequests;

    public string $as_of_date = '';
    public string $customer_id = '';
    public string $branch_id = '';
    public string $channel = 'ALL';

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->as_of_date = now()->toDateString();
    }

    public function clearFilters(): void
    {
        $this->as_of_date = now()->toDateString();
        $this->customer_id = '';
        $this->branch_id = '';
        $this->channel = 'ALL';
        $this->resetValidation();
    }

    public function render(ArLedgerService $arLedgerService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $user = auth()->user();
        $isHq = $user && ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin'));

        $branches = $isHq
            ? Branch::where('is_active', true)->orderBy('branch_name')->get(['branch_id', 'branch_code', 'branch_name'])
            : ($user?->branches ?? collect());

        $customers = Customer::query()
            ->orderBy('customer_name')
            ->get(['customer_id', 'customer_code', 'customer_name']);

        $asOf = $this->as_of_date !== '' ? $this->as_of_date : now()->toDateString();
        $branchIds = $arLedgerService->resolveAccessibleBranchIds(
            $user,
            $this->branch_id !== '' ? (int) $this->branch_id : null
        );

        $report = $arLedgerService->ageing(
            $asOf,
            $this->customer_id !== '' ? (int) $this->customer_id : null,
            $branchIds,
            $this->channel
        );

        return view('livewire.finance.ar-ageing-report', [
            'report' => $report,
            'customers' => $customers,
            'branches' => $branches,
            'isHq' => $isHq,
        ])->layout('layouts.app');
    }
}
