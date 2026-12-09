<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\JournalLine;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class BankAccountManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    public string $search = '';

    public string $status_filter = '';

    public string $actionError = '';

    // Create / Edit modal state
    public bool $showModal = false;

    public bool $isEdit = false;

    #[Locked]
    public ?int $editingId = null;

    public string $bank_name = '';

    public string $branch_name = '';

    public string $account_no = '';

    public string $iban = '';

    public string $currency_code = 'OMR';

    public $gl_account_id = '';

    // Status change confirmation modal state
    public bool $showToggleStatusModal = false;

    #[Locked]
    public ?int $togglingId = null;

    #[Locked]
    public string $togglingLabel = '';

    #[Locked]
    public bool $togglingNextActive = false;

    public bool $is_active = true;

    // Delete modal state
    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingId = null;

    #[Locked]
    public string $deletingLabel = '';

    public function mount(): void
    {
        $this->authorize('viewAny', BankAccount::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status_filter']);
        $this->actionError = '';
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', BankAccount::class);
        $this->resetForm();
        $this->isEdit = false;
        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        $bank = BankAccount::findOrFail($id);
        $this->authorize('update', $bank);
        $this->resetValidation();
        $this->actionError = '';

        $this->isEdit = true;
        $this->editingId = $bank->bank_account_id;
        $this->bank_name = $bank->bank_name;
        $this->branch_name = (string) ($bank->branch_name ?? '');
        $this->account_no = $bank->account_no;
        $this->iban = (string) ($bank->iban ?? '');
        $this->currency_code = $bank->currency_code ?: 'OMR';
        $this->gl_account_id = (string) $bank->gl_account_id;
        $this->is_active = (bool) $bank->is_active;
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
    }

    public function save(): void
    {
        if ($this->isEdit && $this->editingId) {
            $bank = BankAccount::findOrFail($this->editingId);
            $this->authorize('update', $bank);
        } else {
            $this->authorize('create', BankAccount::class);
            $bank = null;
        }

        $this->resetValidation();
        $this->actionError = '';

        $this->bank_name = trim($this->bank_name);
        $this->branch_name = trim($this->branch_name);
        $this->account_no = trim($this->account_no);
        $this->iban = strtoupper(trim($this->iban));
        $this->currency_code = strtoupper(trim($this->currency_code ?: 'OMR'));

        $this->validateWithToast([
            'bank_name' => ['required', 'string', 'max:150'],
            'branch_name' => ['nullable', 'string', 'max:150'],
            'account_no' => ['required', 'string', 'max:100'],
            'iban' => ['nullable', 'string', 'max:50'],
            'currency_code' => [
                'required',
                'string',
                'size:3',
                Rule::exists('currencies', 'currency_code')->where('is_active', true),
            ],
            'gl_account_id' => [
                'required',
                'integer',
                Rule::unique('bank_accounts', 'gl_account_id')->ignore($this->editingId, 'bank_account_id'),
            ],
            'is_active' => ['boolean'],
        ], [
            'gl_account_id.required' => 'Please select an active posting ASSET GL account.',
            'gl_account_id.unique' => 'This GL account is already linked to another bank account.',
            'currency_code.exists' => 'Selected currency is missing or inactive.',
        ]);

        $glAccount = ChartOfAccount::with('accountType')->find((int) $this->gl_account_id);
        $typeCode = strtoupper((string) ($glAccount?->accountType?->type_code ?? ''));
        if (! $glAccount || ! $glAccount->is_active || $glAccount->is_group || $typeCode !== 'ASSET') {
            $msg = 'GL account must be an active posting ASSET account.';
            $this->addError('gl_account_id', $msg);
            $this->notifyError('Validation Error', $msg);

            return;
        }

        $payload = [
            'bank_name' => $this->bank_name,
            'branch_name' => $this->branch_name !== '' ? $this->branch_name : null,
            'account_no' => $this->account_no,
            'iban' => $this->iban !== '' ? $this->iban : null,
            'currency_code' => $this->currency_code,
            'gl_account_id' => (int) $this->gl_account_id,
            'is_active' => (bool) $this->is_active,
        ];

        try {
            DB::transaction(function () use ($bank, $payload) {
                if ($bank) {
                    $bank->update($payload);
                    $action = 'UPDATE_BANK_ACCOUNT';
                    $id = $bank->bank_account_id;
                } else {
                    $created = BankAccount::create($payload);
                    $action = 'CREATE_BANK_ACCOUNT';
                    $id = $created->bank_account_id;
                }

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => $action,
                    'record_table' => 'bank_accounts',
                    'record_id' => $id,
                    'details_json' => $payload,
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            });
        } catch (\Throwable $e) {
            $this->notifyError('Save Failed', 'Could not save bank account: ' . $e->getMessage());

            return;
        }

        $this->showModal = false;
        $this->dispatch(
            'notify',
            type: 'success',
            title: $this->isEdit ? 'Bank Account Updated' : 'Bank Account Created',
            message: "{$this->bank_name} ({$this->account_no}) saved successfully."
        );
        $this->resetForm();
    }

    public function confirmToggleStatus(int $id): void
    {
        $bank = BankAccount::findOrFail($id);
        $this->authorize('update', $bank);
        $this->actionError = '';

        $this->togglingId = $bank->bank_account_id;
        $this->togglingLabel = "{$bank->bank_name} ({$bank->account_no})";
        $this->togglingNextActive = ! (bool) $bank->is_active;
        $this->showToggleStatusModal = true;
    }

    public function closeToggleStatusModal(): void
    {
        $this->showToggleStatusModal = false;
        $this->togglingId = null;
        $this->togglingLabel = '';
        $this->togglingNextActive = false;
    }

    public function executeToggleStatus(): void
    {
        if (! $this->togglingId) {
            return;
        }

        $id = $this->togglingId;
        $this->closeToggleStatusModal();
        $this->toggleStatus($id);
    }

    public function toggleStatus(int $id): void
    {
        $bank = BankAccount::findOrFail($id);
        $this->authorize('update', $bank);
        $this->actionError = '';

        $newStatus = ! (bool) $bank->is_active;

        try {
            DB::transaction(function () use ($bank, $newStatus) {
                $bank->update(['is_active' => $newStatus]);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => $newStatus ? 'ACTIVATE_BANK_ACCOUNT' : 'DEACTIVATE_BANK_ACCOUNT',
                    'record_table' => 'bank_accounts',
                    'record_id' => $bank->bank_account_id,
                    'details_json' => [
                        'bank_name' => $bank->bank_name,
                        'account_no' => $bank->account_no,
                        'is_active' => $newStatus,
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            });
        } catch (\Throwable $e) {
            $this->notifyError('Status Update Failed', 'Could not update bank account status: ' . $e->getMessage());

            return;
        }

        $this->dispatch('notify', type: 'success', title: 'Status Updated', message: "{$bank->bank_name} marked " . ($newStatus ? 'Active' : 'Inactive') . '.');
    }

    public function confirmDelete(int $id): void
    {
        $bank = BankAccount::findOrFail($id);
        $this->authorize('delete', $bank);
        $this->actionError = '';

        $this->deletingId = $bank->bank_account_id;
        $this->deletingLabel = "{$bank->bank_name} ({$bank->account_no})";
        $this->showDeleteModal = true;
    }

    public function executeDelete(): void
    {
        if (! $this->deletingId) {
            return;
        }

        $bank = BankAccount::findOrFail($this->deletingId);
        $this->authorize('delete', $bank);
        $this->actionError = '';

        if (JournalLine::where('account_id', $bank->gl_account_id)->exists()) {
            $msg = "Cannot delete {$bank->bank_name}: ledger lines exist on its linked GL account.";
            $this->actionError = $msg;
            $this->addError('deleteBank', $msg);
            $this->showDeleteModal = false;
            $this->dispatch('notify', type: 'error', title: 'Delete Blocked', message: $msg);

            return;
        }

        try {
            DB::transaction(function () use ($bank) {
                $snapshot = $bank->toArray();
                $id = $bank->bank_account_id;
                $bank->delete();

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => 'DELETE_BANK_ACCOUNT',
                    'record_table' => 'bank_accounts',
                    'record_id' => $id,
                    'details_json' => $snapshot,
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            });
        } catch (\Throwable $e) {
            $this->showDeleteModal = false;
            $this->notifyError('Delete Failed', 'Could not delete bank account: ' . $e->getMessage());

            return;
        }

        $label = $this->deletingLabel;
        $this->showDeleteModal = false;
        $this->deletingId = null;
        $this->deletingLabel = '';
        $this->dispatch('notify', type: 'success', title: 'Bank Account Deleted', message: "{$label} deleted.");
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->actionError = '';
        $this->isEdit = false;
        $this->editingId = null;
        $this->bank_name = '';
        $this->branch_name = '';
        $this->account_no = '';
        $this->iban = '';
        $this->currency_code = 'OMR';
        $this->gl_account_id = '';
        $this->is_active = true;
    }

    public function render()
    {
        $this->authorize('viewAny', BankAccount::class);

        $banks = BankAccount::query()
            ->with('glAccount:account_id,account_code,account_name')
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('bank_name', 'like', $term)
                        ->orWhere('branch_name', 'like', $term)
                        ->orWhere('account_no', 'like', $term)
                        ->orWhere('iban', 'like', $term)
                        ->orWhereHas('glAccount', function ($aq) use ($term) {
                            $aq->where('account_code', 'like', $term)
                                ->orWhere('account_name', 'like', $term);
                        });
                });
            })
            ->when($this->status_filter !== '', function ($q) {
                $q->where('is_active', $this->status_filter === 'active');
            })
            ->orderBy('bank_name')
            ->orderBy('bank_account_id')
            ->paginate(15);

        $usedGlIds = BankAccount::query()
            ->when($this->editingId, fn ($q) => $q->where('bank_account_id', '!=', $this->editingId))
            ->pluck('gl_account_id')
            ->all();

        $glOptions = ChartOfAccount::query()
            ->active()
            ->posting()
            ->whereHas('accountType', fn ($q) => $q->where('type_code', 'ASSET'))
            ->when(! empty($usedGlIds), fn ($q) => $q->whereNotIn('account_id', $usedGlIds))
            ->orderBy('account_code')
            ->get(['account_id', 'account_code', 'account_name'])
            ->map(fn (ChartOfAccount $acc) => [
                'id' => (string) $acc->account_id,
                'label' => "{$acc->account_code} — {$acc->account_name}",
            ])
            ->values()
            ->all();

        $currencies = Currency::active()
            ->orderByDesc('is_base')
            ->orderBy('currency_code')
            ->get(['currency_code', 'currency_name']);

        $inUseGlIds = JournalLine::query()
            ->whereIn('account_id', $banks->pluck('gl_account_id')->filter()->all())
            ->distinct()
            ->pluck('account_id')
            ->flip()
            ->all();

        return view('livewire.finance.bank-account-management', [
            'banks' => $banks,
            'glOptions' => $glOptions,
            'currencies' => $currencies,
            'inUseGlIds' => $inUseGlIds,
        ])->layout('layouts.app');
    }
}
