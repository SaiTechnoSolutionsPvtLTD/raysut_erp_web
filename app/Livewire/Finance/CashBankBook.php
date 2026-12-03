<?php

namespace App\Livewire\Finance;

use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Url;
use Livewire\Component;

class CashBankBook extends Component
{
    use AuthorizesRequests;

    #[Url(except: 'cash')]
    public string $tab = 'cash'; // cash | bank | summary

    #[Url(except: '')]
    public $account_id = '';

    #[Url(except: '')]
    public string $date_from = '';

    #[Url(except: '')]
    public string $date_to = '';

    public function mount(CashBankDayBookService $service): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        if (! in_array($this->tab, ['cash', 'bank', 'summary'], true)) {
            $this->tab = 'cash';
        }
        if ($this->date_from === '') {
            $this->date_from = Carbon::now()->startOfMonth()->format('Y-m-d');
        }
        if ($this->date_to === '') {
            $this->date_to = Carbon::now()->endOfMonth()->format('Y-m-d');
        }

        $this->ensureValidAccountForTab($service);
    }

    public function updatedTab(CashBankDayBookService $service): void
    {
        if (! in_array($this->tab, ['cash', 'bank', 'summary'], true)) {
            $this->tab = 'cash';
        }

        $this->ensureValidAccountForTab($service);
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['cash', 'bank', 'summary'], true) ? $tab : 'cash';
        $this->ensureValidAccountForTab(app(CashBankDayBookService::class));
    }

    public function clearFilters(CashBankDayBookService $service): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->date_from = Carbon::now()->startOfMonth()->format('Y-m-d');
        $this->date_to = Carbon::now()->endOfMonth()->format('Y-m-d');
        $this->account_id = '';
        $this->ensureValidAccountForTab($service);
    }

    public function render(CashBankDayBookService $service)
    {
        $this->authorize('viewAny', JournalEntry::class);

        [$from, $to] = $this->resolvedDates();
        $cashAccounts = $service->cashAccounts();
        $bankAccounts = $service->bankAccounts();
        $activeAccounts = $this->tab === 'bank' ? $bankAccounts : $cashAccounts;

        $this->ensureValidAccountForTab($service, $cashAccounts, $bankAccounts);

        $accountOptions = $activeAccounts->map(fn ($acc) => [
            'id' => (string) $acc->account_id,
            'label' => "{$acc->account_code} — {$acc->account_name}",
            'sublabel' => $acc->accountType?->type_name ?: 'Asset',
        ])->values()->all();

        $dateError = $from > $to ? 'To Date must be on or after From Date.' : null;
        $book = null;
        $summary = null;

        if (! $dateError) {
            if ($this->tab === 'summary') {
                $summary = $service->cashBankSummary($from, $to);
            } else {
                $accId = $this->resolvedAccountId($service, $cashAccounts, $bankAccounts);
                if ($accId) {
                    $book = $service->cashBankBook($accId, $from, $to);
                }
            }
        }

        return view('livewire.finance.cash-bank-book', [
            'book' => $book,
            'summary' => $summary,
            'dateError' => $dateError,
            'accountOptions' => $accountOptions,
            'fromDate' => $from,
            'toDate' => $to,
        ])->layout('layouts.app');
    }

    protected function ensureValidAccountForTab(CashBankDayBookService $service, $cashAccounts = null, $bankAccounts = null): void
    {
        if ($this->tab === 'summary') {
            return;
        }

        $pool = $this->tab === 'bank'
            ? ($bankAccounts ?? $service->bankAccounts())
            : ($cashAccounts ?? $service->cashAccounts());

        $ids = $pool->pluck('account_id')->map(fn ($id) => (int) $id)->all();
        $current = $this->account_id !== '' && $this->account_id !== null ? (int) $this->account_id : null;

        if ($current === null || ! in_array($current, $ids, true)) {
            $this->account_id = ! empty($ids) ? (string) $ids[0] : '';
        }
    }

    protected function resolvedAccountId(CashBankDayBookService $service, $cashAccounts = null, $bankAccounts = null): ?int
    {
        $pool = $this->tab === 'bank'
            ? ($bankAccounts ?? $service->bankAccounts())
            : ($cashAccounts ?? $service->cashAccounts());

        $current = $this->account_id !== '' && $this->account_id !== null ? (int) $this->account_id : null;
        if ($current && $pool->contains('account_id', $current)) {
            return $current;
        }

        $first = $pool->first();
        return $first ? (int) $first->account_id : null;
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function resolvedDates(): array
    {
        $from = $this->date_from !== '' ? $this->date_from : Carbon::now()->startOfMonth()->format('Y-m-d');
        $to = $this->date_to !== '' ? $this->date_to : Carbon::now()->endOfMonth()->format('Y-m-d');

        return [$from, $to];
    }
}
