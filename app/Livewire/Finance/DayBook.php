<?php

namespace App\Livewire\Finance;

use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Url;
use Livewire\Component;

class DayBook extends Component
{
    use AuthorizesRequests;

    #[Url(except: '')]
    public string $date_from = '';

    #[Url(except: '')]
    public string $date_to = '';

    #[Url(except: '')]
    public string $voucher_type = '';

    #[Url(except: '')]
    public string $source_filter = '';

    #[Url(except: false)]
    public bool $include_cancelled = false;

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        $today = Carbon::now()->format('Y-m-d');
        if ($this->date_from === '') {
            $this->date_from = $today;
        }
        if ($this->date_to === '') {
            $this->date_to = $today;
        }
    }

    public function clearFilters(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $today = Carbon::now()->format('Y-m-d');
        $this->date_from = $today;
        $this->date_to = $today;
        $this->voucher_type = '';
        $this->source_filter = '';
        $this->include_cancelled = false;
    }

    public function render(CashBankDayBookService $service)
    {
        $this->authorize('viewAny', JournalEntry::class);

        [$from, $to] = $this->resolvedDates();
        $dateError = $from > $to ? 'To Date must be on or after From Date.' : null;
        $report = $dateError
            ? null
            : $service->dayBook($from, $to, $this->voucher_type, $this->source_filter, $this->include_cancelled);

        return view('livewire.finance.day-book', [
            'report' => $report,
            'dateError' => $dateError,
            'fromDate' => $from,
            'toDate' => $to,
            'sourceLabels' => CashBankDayBookService::SOURCE_LABELS,
            'categories' => CashBankDayBookService::VOUCHER_CATEGORIES,
        ])->layout('layouts.app');
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function resolvedDates(): array
    {
        $today = Carbon::now()->format('Y-m-d');
        $from = $this->date_from !== '' ? $this->date_from : $today;
        $to = $this->date_to !== '' ? $this->date_to : $today;

        return [$from, $to];
    }
}
