<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\JournalEntry;
use App\Services\CurrencyService;
use App\Services\ExchangeGainLossService;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Livewire\Component;

class RevaluationManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications;

    public string $as_of_date = '';
    public bool $showConfirmModal = false;

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->as_of_date = now()->format('Y-m-d');
    }

    public function getCanPostRevaluationProperty(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('Super Admin')
            || $user->hasPermission('Finance — Core Accounting', 'APPROVE')
            || $user->hasPermission('Finance — Core Accounting', 'CREATE');
    }

    public function openConfirmModal(): void
    {
        if (! $this->canPostRevaluation) {
            abort(403);
        }

        $this->validateWithToast([
            'as_of_date' => ['required', 'date'],
        ]);

        $this->showConfirmModal = true;
    }

    public function closeConfirmModal(): void
    {
        $this->showConfirmModal = false;
    }

    public function postRevaluation(ExchangeGainLossService $service): void
    {
        if (! $this->canPostRevaluation) {
            abort(403);
        }

        $this->validateWithToast([
            'as_of_date' => ['required', 'date'],
        ]);

        try {
            $journal = $service->postRevaluation(
                $this->as_of_date,
                auth()->id(),
                auth()->user()?->default_branch_id
            );

            $this->showConfirmModal = false;

            if (! $journal) {
                $this->dispatch(
                    'notify',
                    type: 'info',
                    title: 'Nothing to Adjust',
                    message: "All foreign-currency balances are already in line with rates as at {$this->as_of_date}.",
                );
                return;
            }

            $this->dispatch(
                'notify',
                type: 'success',
                title: 'Revaluation Posted',
                message: "Revaluation journal '{$journal->journal_number}' posted successfully.",
            );
        } catch (DomainException $e) {
            $this->showConfirmModal = false;
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Revaluation Blocked',
                message: $e->getMessage(),
            );
        } catch (\Throwable $e) {
            $this->showConfirmModal = false;
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Error',
                message: $e->getMessage(),
            );
        }
    }

    public function getRecentRevaluationsProperty(): Collection
    {
        return JournalEntry::with('poster')
            ->where('source_type', 'REVALUATION')
            ->orderByDesc('journal_date')
            ->orderByDesc('journal_id')
            ->limit(5)
            ->get();
    }

    public function render(ExchangeGainLossService $service, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $previewRows = [];
        $previewError = null;

        if ($this->as_of_date !== '') {
            try {
                $previewRows = $service->revaluationPreview($this->as_of_date);
            } catch (DomainException $e) {
                $previewError = $e->getMessage();
            }
        }

        $netGainLoss = round(collect($previewRows)->sum('adjustment'), 3);

        return view('livewire.finance.revaluation-management', [
            'previewRows' => $previewRows,
            'previewError' => $previewError,
            'netGainLoss' => $netGainLoss,
            'baseCurrencyCode' => $currencyService->getBaseCurrencyCode(),
            'recentRevaluations' => $this->recentRevaluations,
        ])->layout('layouts.app');
    }
}
