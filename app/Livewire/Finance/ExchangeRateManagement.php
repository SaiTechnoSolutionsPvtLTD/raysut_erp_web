<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\JournalLine;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class ExchangeRateManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    // Filters
    public string $search = '';
    public string $currency_filter = '';
    public string $date_from = '';
    public string $date_to = '';
    public string $status_filter = '';

    // Create / Edit modal state
    public bool $showModal = false;
    public bool $isEdit = false;
    #[Locked]
    public ?int $rateId = null;

    public string $currency_code = '';
    public string $rate_date = '';
    public string $rate_to_base = '';
    public bool $is_active = true;

    // Delete confirmation modal state
    public bool $showDeleteModal = false;
    #[Locked]
    public ?int $rateToDeleteId = null;
    #[Locked]
    public string $rateToDeleteLabel = '';

    // Status change confirmation modal state
    public bool $showToggleStatusModal = false;
    #[Locked]
    public ?int $rateToToggleId = null;
    #[Locked]
    public string $rateToToggleLabel = '';
    #[Locked]
    public bool $rateToToggleNextActive = false;

    public function mount(): void
    {
        $this->authorize('viewAny', ExchangeRate::class);
        $this->rate_date = now()->format('Y-m-d');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCurrencyFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'currency_filter', 'date_from', 'date_to', 'status_filter']);
        $this->resetPage();
    }

    protected function rules(): array
    {
        return [
            'currency_code' => [
                'required',
                'string',
                'size:3',
                Rule::exists('currencies', 'currency_code')->where(function ($query) {
                    $query->where('is_base', false)->where('is_active', true);
                }),
            ],
            'rate_date' => ['required', 'date'],
            'rate_to_base' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'currency_code.exists' => 'Selected currency must be an active foreign currency (base OMR is not selectable).',
            'rate_to_base.gt' => 'Exchange rate must be greater than 0.',
        ];
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', ExchangeRate::class);

        $this->resetValidation();
        $this->isEdit = false;
        $this->rateId = null;
        $this->currency_code = (string) ($this->activeForeignCurrencies->first()?->currency_code ?? '');
        $this->rate_date = now()->format('Y-m-d');
        $this->rate_to_base = '';
        $this->is_active = true;
        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        $rate = ExchangeRate::findOrFail($id);
        $this->authorize('update', $rate);

        $this->resetValidation();
        $this->isEdit = true;
        $this->rateId = $rate->exchange_rate_id;
        $this->currency_code = $rate->currency_code;
        $this->rate_date = $rate->rate_date ? $rate->rate_date->format('Y-m-d') : now()->format('Y-m-d');
        $this->rate_to_base = number_format((float) $rate->rate_to_base, 6, '.', '');
        $this->is_active = (bool) $rate->is_active;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->currency_code = strtoupper(trim($this->currency_code));

        $this->validateWithToast();

        $dateStr = Carbon::parse($this->rate_date)->format('Y-m-d');

        // Enforce uniqueness: one rate per currency per date (SQLite & MySQL safe via whereDate)
        $duplicateExists = ExchangeRate::where('currency_code', $this->currency_code)
            ->whereDate('rate_date', $dateStr)
            ->when($this->isEdit && $this->rateId, function ($q) {
                $q->where('exchange_rate_id', '!=', $this->rateId);
            })
            ->exists();

        if ($duplicateExists) {
            $dupMessage = "An exchange rate for {$this->currency_code} on {$dateStr} already exists.";
            $this->addError('rate_date', $dupMessage);
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Duplicate Exchange Rate',
                message: $dupMessage,
            );
            return;
        }

        if ($this->isEdit && $this->rateId) {
            $rate = ExchangeRate::findOrFail($this->rateId);
            $this->authorize('update', $rate);

            try {
                $rate->update([
                    'currency_code' => $this->currency_code,
                    'rate_date' => $dateStr,
                    'rate_to_base' => round((float) $this->rate_to_base, 6),
                    'is_active' => $this->is_active,
                ]);
            } catch (\Throwable $e) {
                $this->notifyError('Update Failed', 'Could not update exchange rate: ' . $e->getMessage());
                return;
            }

            $msg = "Exchange rate for {$rate->currency_code} ({$dateStr}) updated successfully.";
        } else {
            $this->authorize('create', ExchangeRate::class);

            try {
                $rate = ExchangeRate::create([
                    'currency_code' => $this->currency_code,
                    'rate_date' => $dateStr,
                    'rate_to_base' => round((float) $this->rate_to_base, 6),
                    'source' => 'MANUAL',
                    'is_active' => $this->is_active,
                ]);
            } catch (\Throwable $e) {
                $this->notifyError('Creation Failed', 'Could not create exchange rate: ' . $e->getMessage());
                return;
            }

            $msg = "Exchange rate for {$rate->currency_code} ({$dateStr}) added successfully.";
        }

        $this->showModal = false;
        $this->resetValidation();

        $this->dispatch(
            'notify',
            type: 'success',
            title: 'Operation Successful',
            message: $msg,
        );
    }

    public function confirmToggleStatus(int $id): void
    {
        $rate = ExchangeRate::findOrFail($id);
        $this->authorize('update', $rate);

        $dateStr = $rate->rate_date ? $rate->rate_date->format('Y-m-d') : '';
        $this->rateToToggleId = $rate->exchange_rate_id;
        $this->rateToToggleLabel = "{$rate->currency_code} ({$dateStr})";
        $this->rateToToggleNextActive = ! (bool) $rate->is_active;
        $this->showToggleStatusModal = true;
    }

    public function closeToggleStatusModal(): void
    {
        $this->showToggleStatusModal = false;
        $this->rateToToggleId = null;
        $this->rateToToggleLabel = '';
        $this->rateToToggleNextActive = false;
    }

    public function executeToggleStatus(): void
    {
        if (! $this->rateToToggleId) {
            return;
        }

        $id = $this->rateToToggleId;
        $this->closeToggleStatusModal();
        $this->toggleStatus($id);
    }

    public function toggleStatus(int $id): void
    {
        $rate = ExchangeRate::findOrFail($id);
        $this->authorize('update', $rate);

        try {
            $rate->update(['is_active' => ! $rate->is_active]);
        } catch (\Throwable $e) {
            $this->notifyError('Status Update Failed', 'Could not update exchange rate status: ' . $e->getMessage());
            return;
        }

        $statusLabel = $rate->is_active ? 'activated' : 'deactivated';
        $dateStr = $rate->rate_date ? $rate->rate_date->format('Y-m-d') : '';

        $this->dispatch(
            'notify',
            type: 'success',
            title: 'Status Updated',
            message: "Exchange rate {$rate->currency_code} ({$dateStr}) has been {$statusLabel}.",
        );
    }

    public function confirmDelete(int $id): void
    {
        $rate = ExchangeRate::findOrFail($id);
        $this->authorize('delete', $rate);

        $dateStr = $rate->rate_date ? $rate->rate_date->format('Y-m-d') : '';

        if ($this->isRateInUse($rate)) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Deletion Blocked',
                message: "Cannot delete exchange rate for '{$rate->currency_code}' on {$dateStr} because it is used by journal entries. Deactivate it instead.",
            );
            return;
        }

        $this->rateToDeleteId = $rate->exchange_rate_id;
        $this->rateToDeleteLabel = "{$rate->currency_code} ({$dateStr})";
        $this->showDeleteModal = true;
    }

    public function executeDelete(): void
    {
        if (! $this->rateToDeleteId) {
            return;
        }

        $rate = ExchangeRate::findOrFail($this->rateToDeleteId);
        $this->authorize('delete', $rate);

        $dateStr = $rate->rate_date ? $rate->rate_date->format('Y-m-d') : '';

        if ($this->isRateInUse($rate)) {
            $this->showDeleteModal = false;
            $this->rateToDeleteId = null;

            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Deletion Blocked',
                message: "Cannot delete exchange rate for '{$rate->currency_code}' on {$dateStr} because it is used by journal entries. Deactivate it instead.",
            );
            return;
        }

        $label = $this->rateToDeleteLabel;
        try {
            $rate->delete();
        } catch (\Throwable $e) {
            $this->showDeleteModal = false;
            $this->rateToDeleteId = null;
            $this->notifyError('Deletion Failed', 'Could not delete exchange rate: ' . $e->getMessage());
            return;
        }

        $this->showDeleteModal = false;
        $this->rateToDeleteId = null;

        $this->dispatch(
            'notify',
            type: 'success',
            title: 'Exchange Rate Deleted',
            message: "Exchange rate {$label} deleted successfully.",
        );
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
    }

    protected function isRateInUse(ExchangeRate $rate): bool
    {
        $dateStr = $rate->rate_date instanceof Carbon
            ? $rate->rate_date->format('Y-m-d')
            : Carbon::parse($rate->rate_date)->format('Y-m-d');

        return JournalLine::join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
            ->where('journal_lines.currency_code', $rate->currency_code)
            ->whereDate('journal_entries.journal_date', $dateStr)
            ->exists();
    }

    public function getForeignCurrenciesProperty(): Collection
    {
        return Currency::foreign()
            ->orderBy('currency_code')
            ->get();
    }

    public function getActiveForeignCurrenciesProperty(): Collection
    {
        return Currency::active()
            ->foreign()
            ->orderBy('currency_code')
            ->get();
    }

    public function getSummaryCardsProperty(): array
    {
        $codes = ['GBP', 'EUR', 'USD'];
        $currencies = Currency::whereIn('currency_code', $codes)->get()->keyBy('currency_code');

        $cards = [];
        foreach ($codes as $code) {
            $latest = ExchangeRate::active()
                ->forCurrency($code)
                ->orderByDesc('rate_date')
                ->orderByDesc('exchange_rate_id')
                ->first();

            $curr = $currencies->get($code);

            $cards[] = [
                'currency_code' => $code,
                'currency_name' => $curr?->currency_name ?? $code,
                'symbol' => $curr?->symbol ?? $code,
                'rate_to_base' => $latest ? (float) $latest->rate_to_base : null,
                'rate_date' => $latest?->rate_date?->format('d M Y'),
            ];
        }

        return $cards;
    }

    public function render()
    {
        $this->authorize('viewAny', ExchangeRate::class);

        $rates = ExchangeRate::with('currency')
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . strtoupper(trim($this->search)) . '%';
                $q->where('currency_code', 'like', $term);
            })
            ->when($this->currency_filter !== '', function ($q) {
                $q->where('currency_code', $this->currency_filter);
            })
            ->when($this->date_from !== '', function ($q) {
                $q->whereDate('rate_date', '>=', $this->date_from);
            })
            ->when($this->date_to !== '', function ($q) {
                $q->whereDate('rate_date', '<=', $this->date_to);
            })
            ->when($this->status_filter === 'active', function ($q) {
                $q->where('is_active', true);
            })
            ->when($this->status_filter === 'inactive', function ($q) {
                $q->where('is_active', false);
            })
            ->orderByDesc('rate_date')
            ->orderBy('currency_code')
            ->orderByDesc('exchange_rate_id')
            ->paginate(15);

        return view('livewire.finance.exchange-rate-management', [
            'rates' => $rates,
            'foreignCurrencies' => $this->foreignCurrencies,
            'activeForeignCurrencies' => $this->activeForeignCurrencies,
            'summaryCards' => $this->summaryCards,
        ])->layout('layouts.app');
    }
}
