<?php

namespace App\Livewire\Finance;

use App\Models\ChartOfAccount;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Services\LedgerService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Livewire\Component;

class GeneralLedgerReport extends Component
{
    use AuthorizesRequests;

    public ?int $account_id = null;
    public string $date_from = '';
    public string $date_to = '';
    public string $accountSearch = '';
    public string $sortDirection = 'desc';

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        $today = now()->format('Y-m-d');
        $fy = FiscalYear::where('start_date', '<=', $today)
            ->where('end_date', '>=', $today)
            ->first()
            ?? FiscalYear::orderByDesc('start_date')->first();

        $this->date_from = $fy?->start_date?->format('Y-m-d') ?? now()->startOfYear()->format('Y-m-d');
        $this->date_to = $today;
    }

    public function selectAccount(?int $accountId): void
    {
        $this->account_id = $accountId;
        $this->resetValidation('account_id');
    }

    public function generateReport(): void
    {
        $this->validate([
            'account_id' => ['required', 'integer', 'exists:chart_of_accounts,account_id'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
        ], [
            'account_id.required' => 'Please select an account to view its General Ledger.',
            'date_to.after_or_equal' => 'End date must be on or after the start date.',
        ]);
    }

    public function setSortDirection(string $direction): void
    {
        $this->sortDirection = strtolower($direction) === 'asc' ? 'asc' : 'desc';
    }

    public function toggleSortDirection(): void
    {
        $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
    }

    public function clearFilters(): void
    {
        $today = now()->format('Y-m-d');
        $fy = FiscalYear::where('start_date', '<=', $today)
            ->where('end_date', '>=', $today)
            ->first()
            ?? FiscalYear::orderByDesc('start_date')->first();

        $this->account_id = null;
        $this->accountSearch = '';
        $this->date_from = $fy?->start_date?->format('Y-m-d') ?? now()->startOfYear()->format('Y-m-d');
        $this->date_to = $today;
        $this->sortDirection = 'desc';
        $this->resetValidation();
    }

    public function getAccountsProperty(): Collection
    {
        return ChartOfAccount::with('accountType')
            ->posting()
            ->orderBy('account_code')
            ->get(['account_id', 'account_code', 'account_name', 'account_type_id', 'is_active']);
    }

    public function getSelectedAccountProperty(): ?ChartOfAccount
    {
        if (! $this->account_id) {
            return null;
        }

        return ChartOfAccount::with('accountType')->find($this->account_id);
    }

    public function render(LedgerService $ledgerService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $ledger = null;
        $dateError = null;

        if ($this->account_id && $this->date_from && $this->date_to) {
            if ($this->date_from > $this->date_to) {
                $dateError = 'End date must be on or after the start date.';
            } else {
                $ledger = $ledgerService->accountLedger(
                    (int) $this->account_id,
                    $this->date_from,
                    $this->date_to
                );
                if ($this->sortDirection !== 'asc' && ! empty($ledger['lines'])) {
                    $ledger['lines'] = array_reverse($ledger['lines']);
                }
            }
        }

        return view('livewire.finance.general-ledger-report', [
            'accounts' => $this->accounts,
            'selectedAccount' => $this->selectedAccount,
            'ledger' => $ledger,
            'dateError' => $dateError,
        ])->layout('layouts.app');
    }
}
