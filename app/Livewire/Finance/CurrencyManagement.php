<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\ExchangeRate;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class CurrencyManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    // Filters
    public string $search = '';
    public string $status_filter = '';
    public string $type_filter = '';

    // Create / Edit modal state
    public bool $showModal = false;
    public bool $isEdit = false;
    #[Locked]
    public ?string $editingCode = null;
    #[Locked]
    public bool $editingIsBase = false;
    #[Locked]
    public bool $editingIsInUse = false;

    public string $currency_code = '';
    public string $currency_name = '';
    public string $symbol = '';
    public int|string $decimal_places = 2;
    public bool $is_active = true;

    // Delete confirmation modal state
    public bool $showDeleteModal = false;
    #[Locked]
    public ?string $currencyToDeleteCode = null;
    #[Locked]
    public string $currencyToDeleteLabel = '';

    // Status change confirmation modal state
    public bool $showToggleStatusModal = false;
    #[Locked]
    public ?string $currencyToToggleCode = null;
    #[Locked]
    public string $currencyToToggleLabel = '';
    #[Locked]
    public bool $currencyToToggleNextActive = false;

    /**
     * Cached list of tables that contain a currency_code column for the current request.
     *
     * @var array<int, string>|null
     */
    protected ?array $discoveredCurrencyCodeTables = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Currency::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCurrencyCode($value): void
    {
        $this->currency_code = strtoupper(trim((string) $value));
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status_filter', 'type_filter']);
        $this->resetPage();
    }

    protected function rules(): array
    {
        return [
            'currency_code' => [
                'required',
                'string',
                'size:3',
                'regex:/^[A-Z]{3}$/',
                Rule::unique('currencies', 'currency_code')->ignore($this->editingCode, 'currency_code'),
            ],
            'currency_name' => ['required', 'string', 'max:100'],
            'symbol' => ['required', 'string', 'max:10'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:4'],
            'is_active' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'currency_code.size' => 'Currency code must be exactly 3 letters.',
            'currency_code.regex' => 'Currency code must consist of 3 uppercase letters (e.g. AED).',
            'currency_code.unique' => 'This currency code already exists.',
        ];
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', Currency::class);

        $this->resetValidation();
        $this->isEdit = false;
        $this->editingCode = null;
        $this->editingIsBase = false;
        $this->editingIsInUse = false;
        $this->currency_code = '';
        $this->currency_name = '';
        $this->symbol = '';
        $this->decimal_places = 2;
        $this->is_active = true;
        $this->showModal = true;
    }

    public function openEditModal(string $code): void
    {
        $currency = Currency::findOrFail(strtoupper(trim($code)));
        $this->authorize('update', $currency);

        $this->resetValidation();
        $this->isEdit = true;
        $this->editingCode = $currency->currency_code;
        $this->editingIsBase = (bool) $currency->is_base;
        $this->editingIsInUse = $this->isCurrencyInUse($currency);

        $this->currency_code = $currency->currency_code;
        $this->currency_name = (string) $currency->currency_name;
        $this->symbol = (string) $currency->symbol;
        $this->decimal_places = (int) $currency->decimal_places;
        $this->is_active = (bool) $currency->is_active;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->currency_code = strtoupper(trim($this->currency_code));
        $this->currency_name = trim($this->currency_name);
        $this->symbol = trim($this->symbol);

        if ($this->isEdit && $this->editingCode) {
            $currency = Currency::findOrFail($this->editingCode);
            $this->authorize('update', $currency);

            $inUse = $this->isCurrencyInUse($currency);

            // Lock code & decimals when currency is base or in use
            if ($currency->is_base || $inUse) {
                $this->currency_code = $currency->currency_code;
            }
            if ($inUse) {
                $this->decimal_places = (int) $currency->decimal_places;
            }

            if ($currency->is_base && ! $this->is_active) {
                $msg = "Base currency '{$currency->currency_code}' cannot be deactivated.";
                $this->addError('is_active', $msg);
                $this->dispatch(
                    'notify',
                    type: 'error',
                    title: 'Action Blocked',
                    message: $msg,
                );
                return;
            }

            $data = $this->validateWithToast();

            $oldValues = [
                'currency_code' => $currency->currency_code,
                'currency_name' => $currency->currency_name,
                'symbol' => $currency->symbol,
                'decimal_places' => (int) $currency->decimal_places,
                'is_active' => (bool) $currency->is_active,
            ];

            $newValues = [
                'currency_code' => $data['currency_code'],
                'currency_name' => $data['currency_name'],
                'symbol' => $data['symbol'],
                'decimal_places' => (int) $data['decimal_places'],
                'is_active' => (bool) $data['is_active'],
            ];

            try {
                $currency->update($newValues);

                $changes = $this->diffChanges($oldValues, $newValues);
                $this->writeAuditLog('UPDATE', $newValues['currency_code'], $changes);
            } catch (\Throwable $e) {
                $this->notifyError('Update Failed', 'Could not update currency: ' . $e->getMessage());
                return;
            }

            $msg = "Currency '{$newValues['currency_code']}' updated successfully.";
        } else {
            $this->authorize('create', Currency::class);

            $data = $this->validateWithToast();

            $payload = [
                'currency_code' => $data['currency_code'],
                'currency_name' => $data['currency_name'],
                'symbol' => $data['symbol'],
                'decimal_places' => (int) $data['decimal_places'],
                'is_base' => false,
                'is_active' => (bool) $data['is_active'],
            ];

            try {
                $currency = Currency::create($payload);

                $this->writeAuditLog('CREATE', $currency->currency_code, [
                    'new' => $payload,
                ]);
            } catch (\Throwable $e) {
                $this->notifyError('Creation Failed', 'Could not create currency: ' . $e->getMessage());
                return;
            }

            $msg = "Currency '{$currency->currency_code}' created successfully.";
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

    public function confirmToggleStatus(string $code): void
    {
        $currency = Currency::findOrFail(strtoupper(trim($code)));
        $this->authorize('update', $currency);

        if ($currency->is_base && $currency->is_active) {
            $this->notifyError('Action Blocked', "Base currency '{$currency->currency_code}' cannot be deactivated.");
            return;
        }

        $this->currencyToToggleCode = $currency->currency_code;
        $this->currencyToToggleLabel = "{$currency->currency_code} — {$currency->currency_name}";
        $this->currencyToToggleNextActive = ! (bool) $currency->is_active;
        $this->showToggleStatusModal = true;
    }

    public function closeToggleStatusModal(): void
    {
        $this->showToggleStatusModal = false;
        $this->currencyToToggleCode = null;
        $this->currencyToToggleLabel = '';
        $this->currencyToToggleNextActive = false;
    }

    public function executeToggleStatus(): void
    {
        if (! $this->currencyToToggleCode) {
            return;
        }

        $code = $this->currencyToToggleCode;
        $this->closeToggleStatusModal();
        $this->toggleStatus($code);
    }

    public function toggleStatus(string $code): void
    {
        $currency = Currency::findOrFail(strtoupper(trim($code)));
        $this->authorize('update', $currency);

        if ($currency->is_base && $currency->is_active) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: "Base currency '{$currency->currency_code}' cannot be deactivated.",
            );
            return;
        }

        $oldStatus = (bool) $currency->is_active;
        $newStatus = ! $oldStatus;

        try {
            $currency->update(['is_active' => $newStatus]);

            $this->writeAuditLog('UPDATE', $currency->currency_code, [
                'is_active' => ['old' => $oldStatus, 'new' => $newStatus],
            ]);
        } catch (\Throwable $e) {
            $this->notifyError('Status Update Failed', 'Could not update currency status: ' . $e->getMessage());
            return;
        }

        $statusLabel = $newStatus ? 'activated' : 'deactivated';

        $this->dispatch(
            'notify',
            type: 'success',
            title: 'Status Updated',
            message: "Currency '{$currency->currency_code}' has been {$statusLabel}.",
        );
    }

    public function confirmDelete(string $code): void
    {
        $currency = Currency::findOrFail(strtoupper(trim($code)));
        $this->authorize('delete', $currency);

        if ($currency->is_base) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Deletion Blocked',
                message: "Base currency '{$currency->currency_code}' cannot be deleted.",
            );
            return;
        }

        if ($this->isCurrencyInUse($currency)) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Deletion Blocked',
                message: "Cannot delete currency '{$currency->currency_code}' because it is in use. Deactivate it instead.",
            );
            return;
        }

        $this->currencyToDeleteCode = $currency->currency_code;
        $this->currencyToDeleteLabel = "{$currency->currency_code} — {$currency->currency_name}";
        $this->showDeleteModal = true;
    }

    public function executeDelete(): void
    {
        if (! $this->currencyToDeleteCode) {
            return;
        }

        $currency = Currency::findOrFail($this->currencyToDeleteCode);
        $this->authorize('delete', $currency);

        if ($currency->is_base) {
            $this->showDeleteModal = false;
            $this->currencyToDeleteCode = null;
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Deletion Blocked',
                message: "Base currency '{$currency->currency_code}' cannot be deleted.",
            );
            return;
        }

        if ($this->isCurrencyInUse($currency)) {
            $this->showDeleteModal = false;
            $this->currencyToDeleteCode = null;
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Deletion Blocked',
                message: "Cannot delete currency '{$currency->currency_code}' because it is in use. Deactivate it instead.",
            );
            return;
        }

        $deletedData = [
            'currency_code' => $currency->currency_code,
            'currency_name' => $currency->currency_name,
            'symbol' => $currency->symbol,
            'decimal_places' => (int) $currency->decimal_places,
            'is_base' => (bool) $currency->is_base,
            'is_active' => (bool) $currency->is_active,
        ];

        $code = $currency->currency_code;
        $label = $this->currencyToDeleteLabel;

        try {
            $currency->delete();

            $this->writeAuditLog('DELETE', $code, [
                'deleted' => $deletedData,
            ]);
        } catch (\Throwable $e) {
            $this->showDeleteModal = false;
            $this->currencyToDeleteCode = null;
            $this->notifyError('Deletion Failed', 'Could not delete currency: ' . $e->getMessage());
            return;
        }

        $this->showDeleteModal = false;
        $this->currencyToDeleteCode = null;

        $this->dispatch(
            'notify',
            type: 'success',
            title: 'Currency Deleted',
            message: "Currency {$label} deleted successfully.",
        );
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
    }

    public function isCurrencyInUse(Currency $currency): bool
    {
        return in_array($currency->currency_code, $this->getInUseCurrencyCodes([$currency->currency_code]), true);
    }

    protected function discoverCurrencyCodeTables(): array
    {
        if (app()->runningUnitTests()) {
            Cache::forget('finance.currency_code_tables');
            $this->discoveredCurrencyCodeTables = null;
        }

        if ($this->discoveredCurrencyCodeTables !== null) {
            return $this->discoveredCurrencyCodeTables;
        }

        $this->discoveredCurrencyCodeTables = Cache::remember('finance.currency_code_tables', 600, function (): array {
            $tables = [];
            foreach (Schema::getTables() as $tableInfo) {
                $tableName = is_array($tableInfo)
                    ? ($tableInfo['name'] ?? null)
                    : ($tableInfo->name ?? null);

                if (! is_string($tableName) || $tableName === '' || $tableName === 'currencies') {
                    continue;
                }

                if (in_array('currency_code', Schema::getColumnListing($tableName), true)) {
                    $tables[] = $tableName;
                }
            }

            return $tables;
        });

        return $this->discoveredCurrencyCodeTables;
    }

    protected function getInUseCurrencyCodes(array $codes): array
    {
        if (empty($codes)) {
            return [];
        }

        $inUse = [];
        foreach ($this->discoverCurrencyCodeTables() as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'currency_code')) {
                continue;
            }

            $matched = DB::table($table)
                ->whereIn('currency_code', $codes)
                ->distinct()
                ->pluck('currency_code')
                ->all();

            foreach ($matched as $code) {
                $inUse[(string) $code] = true;
            }
        }

        if (Schema::hasTable('companies') && Schema::hasColumn('companies', 'base_currency_code')) {
            $matched = DB::table('companies')
                ->whereIn('base_currency_code', $codes)
                ->distinct()
                ->pluck('base_currency_code')
                ->all();

            foreach ($matched as $code) {
                $inUse[(string) $code] = true;
            }
        }

        return array_keys($inUse);
    }

    protected function diffChanges(array $old, array $new): array
    {
        $changes = [];
        foreach ($new as $key => $value) {
            if (! array_key_exists($key, $old) || $old[$key] !== $value) {
                $changes[$key] = [
                    'old' => $old[$key] ?? null,
                    'new' => $value,
                ];
            }
        }
        return $changes;
    }

    protected function writeAuditLog(string $action, string $currencyCode, array $changes): void
    {
        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Finance — Core Accounting',
            'action' => $action,
            'record_table' => 'currencies',
            'record_id' => null,
            'details_json' => [
                'currency_code' => $currencyCode,
                'changes' => $changes,
            ],
            'ip_address' => request()?->ip() ?? '127.0.0.1',
        ]);
    }

    public function render()
    {
        $this->authorize('viewAny', Currency::class);

        $currencies = Currency::query()
            ->when(trim($this->search) !== '', function ($q) {
                $raw = trim($this->search);
                $codeTerm = '%' . strtoupper($raw) . '%';
                $nameTerm = '%' . $raw . '%';
                $q->where(function ($sub) use ($codeTerm, $nameTerm) {
                    $sub->where('currency_code', 'like', $codeTerm)
                        ->orWhere('currency_name', 'like', $nameTerm);
                });
            })
            ->when($this->status_filter === 'active', function ($q) {
                $q->where('is_active', true);
            })
            ->when($this->status_filter === 'inactive', function ($q) {
                $q->where('is_active', false);
            })
            ->when($this->type_filter === 'base', function ($q) {
                $q->where('is_base', true);
            })
            ->when($this->type_filter === 'foreign', function ($q) {
                $q->where('is_base', false);
            })
            ->orderByDesc('is_base')
            ->orderBy('currency_code')
            ->paginate(15);

        $pageCodes = $currencies->getCollection()->pluck('currency_code')->all();
        $foreignCodes = $currencies->getCollection()->where('is_base', false)->pluck('currency_code')->all();

        $latestRates = empty($foreignCodes)
            ? collect()
            : ExchangeRate::active()
                ->whereIn('currency_code', $foreignCodes)
                ->orderByDesc('rate_date')
                ->orderByDesc('exchange_rate_id')
                ->get()
                ->unique('currency_code')
                ->keyBy('currency_code');

        $inUseMap = array_fill_keys($this->getInUseCurrencyCodes($pageCodes), true);

        return view('livewire.finance.currency-management', [
            'currencies' => $currencies,
            'latestRates' => $latestRates,
            'inUseMap' => $inUseMap,
        ])->layout('layouts.app');
    }
}
