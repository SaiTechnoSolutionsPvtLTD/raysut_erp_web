<?php

namespace App\Livewire\Finance;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\CashBankDayBookService;
use App\Services\CurrencyService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AccVouchersReport extends Component
{
    use AuthorizesRequests, WithPagination;

    #[Url(except: '')]
    public string $date_from = '';

    #[Url(except: '')]
    public string $date_to = '';

    #[Url(except: '')]
    public string $voucher_type = '';

    #[Url(except: '')]
    public string $status_filter = '';

    #[Url(except: '')]
    public $account_id = '';

    #[Url(except: '')]
    public $created_by = '';

    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);

        if ($this->date_from === '') {
            $this->date_from = Carbon::now()->startOfMonth()->format('Y-m-d');
        }
        if ($this->date_to === '') {
            $this->date_to = Carbon::now()->endOfMonth()->format('Y-m-d');
        }
    }

    public function updated($property): void
    {
        if (in_array($property, ['date_from', 'date_to', 'voucher_type', 'status_filter', 'account_id', 'created_by', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->date_from = Carbon::now()->startOfMonth()->format('Y-m-d');
        $this->date_to = Carbon::now()->endOfMonth()->format('Y-m-d');
        $this->voucher_type = '';
        $this->status_filter = '';
        $this->account_id = '';
        $this->created_by = '';
        $this->search = '';
        $this->resetPage();
    }

    public function render(CashBankDayBookService $service, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $filters = $this->filtersArray();
        $dateError = ($filters['date_from'] && $filters['date_to'] && $filters['date_from'] > $filters['date_to'])
            ? 'To Date must be on or after From Date.'
            : null;

        $bounded = $dateError ? null : $service->accVouchersPaginatedBounded($filters, 15);
        $vouchers = $bounded['paginator'] ?? null;
        $baseCode = $currencyService->getBaseCurrencyCode();

        $accountOptions = ChartOfAccount::query()
            ->posting()
            ->orderBy('account_code')
            ->get(['account_id', 'account_code', 'account_name'])
            ->map(fn (ChartOfAccount $acc) => [
                'id' => (string) $acc->account_id,
                'label' => "{$acc->account_code} — {$acc->account_name}",
            ])
            ->values()
            ->all();

        $userOptions = User::query()
            ->orderBy('full_name')
            ->get(['user_id', 'full_name', 'username'])
            ->map(fn (User $u) => [
                'id' => (string) $u->user_id,
                'label' => $u->full_name ?: $u->username,
                'sublabel' => $u->username,
            ])
            ->values()
            ->all();

        return view('livewire.finance.acc-vouchers-report', [
            'vouchers' => $vouchers,
            'totalMatching' => $bounded['total_count'] ?? 0,
            'isTruncated' => $bounded['is_truncated'] ?? false,
            'screenLimit' => $bounded['limit'] ?? CashBankDayBookService::MAX_SCREEN_VOUCHERS,
            'dateError' => $dateError,
            'baseCode' => $baseCode,
            'sourceLabels' => CashBankDayBookService::SOURCE_LABELS,
            'accountOptions' => $accountOptions,
            'userOptions' => $userOptions,
            'filters' => $filters,
        ])->layout('layouts.app');
    }

    protected function filtersArray(): array
    {
        return [
            'date_from' => $this->date_from !== '' ? $this->date_from : Carbon::now()->startOfMonth()->format('Y-m-d'),
            'date_to' => $this->date_to !== '' ? $this->date_to : Carbon::now()->endOfMonth()->format('Y-m-d'),
            'voucher_type' => $this->voucher_type,
            'status' => $this->status_filter,
            'account_id' => $this->account_id,
            'created_by' => $this->created_by,
            'search' => $this->search,
        ];
    }
}
