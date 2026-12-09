<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\AuditLog;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class FiscalPeriodManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications;

    public string $actionError = '';

    // Create Fiscal Year modal
    public bool $showCreateYearModal = false;

    public int|string $newYear = '';

    // Reopen Period modal
    public bool $showReopenModal = false;

    #[Locked]
    public ?int $reopeningPeriodId = null;

    #[Locked]
    public string $reopeningPeriodName = '';

    public string $reopenReason = '';

    // Close Period modal
    public bool $showCloseModal = false;

    #[Locked]
    public ?int $closingPeriodId = null;

    #[Locked]
    public string $closingPeriodName = '';

    #[Locked]
    public string $closingPeriodDates = '';

    #[Locked]
    public int $closingDraftCount = 0;

    public function mount(): void
    {
        $this->authorize('viewAny', FiscalPeriod::class);
        $this->newYear = (string) ((int) Carbon::now()->format('Y') + 1);
    }

    public function getCanCreateProperty(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasRole('Super Admin') || $user->hasPermission('Finance — Core Accounting', 'CREATE'));
    }

    public function getCanEditProperty(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasRole('Super Admin') || $user->hasPermission('Finance — Core Accounting', 'EDIT'));
    }

    public function getCanApproveProperty(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasRole('Super Admin') || $user->hasPermission('Finance — Core Accounting', 'APPROVE'));
    }

    public function openCreateYearModal(): void
    {
        $this->authorize('create', FiscalPeriod::class);
        $this->resetValidation();
        $this->actionError = '';

        $latestEnd = FiscalYear::query()->max('end_date');
        $nextYear = $latestEnd
            ? ((int) Carbon::parse($latestEnd)->format('Y') + 1)
            : ((int) Carbon::now()->format('Y') + 1);

        $this->newYear = (string) $nextYear;
        $this->showCreateYearModal = true;
    }

    public function closeCreateYearModal(): void
    {
        $this->showCreateYearModal = false;
        $this->resetValidation();
    }

    public function createFiscalYear(): void
    {
        $this->authorize('create', FiscalPeriod::class);
        $this->resetValidation();
        $this->actionError = '';

        $this->validateWithToast([
            'newYear' => ['required', 'integer', 'min:2000', 'max:2100'],
        ], [
            'newYear.required' => 'Fiscal year is required.',
            'newYear.integer' => 'Fiscal year must be a 4-digit year.',
            'newYear.min' => 'Fiscal year must be 2000 or later.',
            'newYear.max' => 'Fiscal year must be 2100 or earlier.',
        ]);

        $year = (int) $this->newYear;
        $yearName = "FY {$year}";
        $startDate = "{$year}-01-01";
        $endDate = "{$year}-12-31";

        $exists = FiscalYear::query()
            ->where('year_name', $yearName)
            ->orWhere(function ($q) use ($startDate, $endDate) {
                $q->whereDate('start_date', '<=', $endDate)
                    ->whereDate('end_date', '>=', $startDate);
            })
            ->exists();

        if ($exists) {
            $msg = "Fiscal year {$yearName} already exists.";
            $this->addError('newYear', $msg);
            $this->actionError = $msg;
            $this->notifyError('Duplicate Fiscal Year', $msg);

            return;
        }

        try {
            $fiscalYear = DB::transaction(function () use ($year, $yearName, $startDate, $endDate) {
                $fy = FiscalYear::create([
                    'year_name' => $yearName,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'status' => 'OPEN',
                ]);

                $createdPeriods = [];
                for ($month = 1; $month <= 12; $month++) {
                    $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
                    $monthEnd = $monthStart->copy()->endOfMonth();
                    $status = $month === 1 ? 'OPEN' : 'CLOSED';

                    $period = FiscalPeriod::create([
                        'fiscal_year_id' => $fy->fiscal_year_id,
                        'period_name' => $monthStart->format('F Y'),
                        'start_date' => $monthStart->toDateString(),
                        'end_date' => $monthEnd->toDateString(),
                        'status' => $status,
                    ]);

                    $createdPeriods[] = [
                        'fiscal_period_id' => $period->fiscal_period_id,
                        'period_name' => $period->period_name,
                        'status' => $status,
                    ];
                }

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => 'CREATE_FISCAL_YEAR',
                    'record_table' => 'fiscal_years',
                    'record_id' => $fy->fiscal_year_id,
                    'details_json' => [
                        'year_name' => $yearName,
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                        'periods_count' => count($createdPeriods),
                        'first_period' => $createdPeriods[0]['period_name'] ?? null,
                        'first_period_status' => 'OPEN',
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);

                return $fy;
            });
        } catch (\Throwable $e) {
            $this->notifyError('Creation Failed', 'Could not create fiscal year: ' . $e->getMessage());

            return;
        }

        $this->showCreateYearModal = false;
        $this->dispatch('notify', type: 'success', title: 'Fiscal Year Created', message: "{$fiscalYear->year_name} created with 12 monthly periods (January {$year} OPEN).");
    }

    public function openCloseModal(int $periodId): void
    {
        $period = FiscalPeriod::findOrFail($periodId);
        $this->authorize('close', $period);
        $this->resetValidation();
        $this->actionError = '';

        $startStr = $period->start_date->toDateString();
        $endStr = $period->end_date->toDateString();

        $this->closingPeriodId = $period->fiscal_period_id;
        $this->closingPeriodName = $period->period_name;
        $this->closingPeriodDates = "{$startStr} to {$endStr}";
        $this->closingDraftCount = JournalEntry::query()
            ->where('status', 'DRAFT')
            ->where(function ($q) use ($period, $startStr, $endStr) {
                $q->where('fiscal_period_id', $period->fiscal_period_id)
                    ->orWhere(function ($dq) use ($startStr, $endStr) {
                        $dq->whereDate('journal_date', '>=', $startStr)
                            ->whereDate('journal_date', '<=', $endStr);
                    });
            })
            ->count();

        $this->showCloseModal = true;
    }

    public function closeCloseModal(): void
    {
        $this->showCloseModal = false;
        $this->closingPeriodId = null;
        $this->closingPeriodName = '';
        $this->closingPeriodDates = '';
        $this->closingDraftCount = 0;
        $this->resetValidation();
    }

    public function closePeriod(?int $periodId = null): void
    {
        $targetId = $periodId ?? $this->closingPeriodId;
        $period = FiscalPeriod::findOrFail((int) $targetId);
        $this->authorize('close', $period);
        $this->resetValidation();
        $this->actionError = '';

        if (strtoupper((string) $period->status) === 'CLOSED') {
            $msg = "Period '{$period->period_name}' is already CLOSED.";
            $this->actionError = $msg;
            $this->addError('periodAction', $msg);
            $this->notifyError('Action Blocked', $msg);
            $this->closeCloseModal();

            return;
        }

        $startStr = $period->start_date->toDateString();
        $endStr = $period->end_date->toDateString();

        $draftCount = JournalEntry::query()
            ->where('status', 'DRAFT')
            ->where(function ($q) use ($period, $startStr, $endStr) {
                $q->where('fiscal_period_id', $period->fiscal_period_id)
                    ->orWhere(function ($dq) use ($startStr, $endStr) {
                        $dq->whereDate('journal_date', '>=', $startStr)
                            ->whereDate('journal_date', '<=', $endStr);
                    });
            })
            ->count();

        if ($draftCount > 0) {
            $noun = Str::plural('draft journal', $draftCount);
            $msg = "Cannot close {$period->period_name}: {$draftCount} {$noun} dated in this period must be posted or deleted first.";
            $this->actionError = $msg;
            $this->addError('periodAction', $msg);
            $this->dispatch('notify', type: 'error', title: 'Close Blocked', message: $msg);
            $this->closeCloseModal();

            return;
        }

        try {
            DB::transaction(function () use ($period, $startStr, $endStr) {
                $period->update(['status' => 'CLOSED']);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => 'CLOSE_PERIOD',
                    'record_table' => 'fiscal_periods',
                    'record_id' => $period->fiscal_period_id,
                    'details_json' => [
                        'period_name' => $period->period_name,
                        'start_date' => $startStr,
                        'end_date' => $endStr,
                        'previous_status' => 'OPEN',
                        'new_status' => 'CLOSED',
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            });
        } catch (\Throwable $e) {
            $this->closeCloseModal();
            $this->notifyError('Close Failed', 'Could not close fiscal period: ' . $e->getMessage());

            return;
        }

        $this->closeCloseModal();
        $this->dispatch('notify', type: 'success', title: 'Period Closed', message: "Fiscal period '{$period->period_name}' is now CLOSED.");
    }

    public function openReopenModal(int $periodId): void
    {
        $period = FiscalPeriod::findOrFail($periodId);
        $this->authorize('reopen', $period);
        $this->resetValidation();
        $this->actionError = '';

        $this->reopeningPeriodId = $period->fiscal_period_id;
        $this->reopeningPeriodName = $period->period_name;
        $this->reopenReason = '';
        $this->showReopenModal = true;
    }

    public function closeReopenModal(): void
    {
        $this->showReopenModal = false;
        $this->reopeningPeriodId = null;
        $this->reopeningPeriodName = '';
        $this->reopenReason = '';
        $this->resetValidation();
    }

    public function reopenPeriod(?int $periodId = null): void
    {
        $targetId = $periodId ?? $this->reopeningPeriodId;
        $period = FiscalPeriod::findOrFail((int) $targetId);
        $this->authorize('reopen', $period);
        $this->actionError = '';

        $this->reopenReason = trim($this->reopenReason);

        $this->validateWithToast([
            'reopenReason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reopenReason.required' => 'A reason is required to reopen a closed fiscal period.',
            'reopenReason.min' => 'Reopen reason must be at least 3 characters.',
        ]);

        if (strtoupper((string) $period->status) === 'OPEN') {
            $msg = "Period '{$period->period_name}' is already OPEN.";
            $this->actionError = $msg;
            $this->addError('periodAction', $msg);
            $this->notifyError('Action Blocked', $msg);

            return;
        }

        $reason = $this->reopenReason;

        try {
            DB::transaction(function () use ($period, $reason) {
                $period->update(['status' => 'OPEN']);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => 'REOPEN_PERIOD',
                    'record_table' => 'fiscal_periods',
                    'record_id' => $period->fiscal_period_id,
                    'details_json' => [
                        'period_name' => $period->period_name,
                        'start_date' => $period->start_date->toDateString(),
                        'end_date' => $period->end_date->toDateString(),
                        'previous_status' => 'CLOSED',
                        'new_status' => 'OPEN',
                        'reason' => $reason,
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            });
        } catch (\Throwable $e) {
            $this->notifyError('Reopen Failed', 'Could not reopen fiscal period: ' . $e->getMessage());

            return;
        }

        $this->closeReopenModal();
        $this->dispatch('notify', type: 'success', title: 'Period Reopened', message: "Fiscal period '{$period->period_name}' has been reopened.");
    }

    public function render()
    {
        $this->authorize('viewAny', FiscalPeriod::class);

        $fiscalYears = FiscalYear::query()
            ->with(['periods' => fn ($q) => $q->orderBy('start_date')])
            ->orderBy('start_date')
            ->get();

        $draftCounts = JournalEntry::query()
            ->where('status', 'DRAFT')
            ->selectRaw('fiscal_period_id, COUNT(*) as cnt')
            ->groupBy('fiscal_period_id')
            ->pluck('cnt', 'fiscal_period_id');

        return view('livewire.finance.fiscal-period-management', [
            'fiscalYears' => $fiscalYears,
            'draftCounts' => $draftCounts,
        ])->layout('layouts.app');
    }
}
