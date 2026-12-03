<?php

namespace App\Livewire\MasterData;

use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\Product;
use App\Models\TaxVatRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class TaxVatManagement extends Component
{
    use WithPagination;

    // Filters
    public $search = '';
    public $typeFilter = '';
    public $statusFilter = '';

    // Modal State
    public $showModal = false;
    public $tax_rate_id = null;
    public $tax_name = '';
    public $tax_code = '';
    public $tax_type = 'STANDARD';
    public $rate_percent = 5.0;
    public $output_account_id = '';
    public $input_account_id = '';
    public $description = '';
    public $effective_from = '';
    public $effective_to = null;
    public $is_default = false;
    public $is_active = true;

    // Warning state when editing a rate linked to products
    public $original_rate_percent = null;
    public $products_linked_count = 0;

    // Delete Modal State
    public $showDeleteModal = false;
    public $taxToDeleteId = null;
    public $taxToDeleteName = '';
    public $taxToDeleteInUse = false;
    public $taxToDeleteCount = 0;

    public function mount(): void
    {
        $this->effective_from = now()->format('Y-m-d');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    protected function checkPermission(string $action): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(401);
        }

        if ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin') || $user->hasRole('Branch Admin')) {
            return;
        }

        if (! $user->hasPermission('Master Data', $action)) {
            abort(403, "You do not have {$action} permissions for Master Data.");
        }
    }

    public function render()
    {
        $query = TaxVatRate::with(['outputAccount', 'inputAccount'])->withCount('products');

        if ($this->search) {
            $s = trim($this->search);
            $query->where(function ($q) use ($s) {
                $q->where('tax_name', 'like', "%{$s}%")
                    ->orWhere('tax_code', 'like', "%{$s}%")
                    ->orWhere('description', 'like', "%{$s}%");
            });
        }

        if ($this->typeFilter) {
            $query->where('tax_type', $this->typeFilter);
        }

        if ($this->statusFilter !== '') {
            $query->where('is_active', (bool) $this->statusFilter);
        }

        $taxRates = $query->orderBy('is_default', 'desc')
            ->orderBy('rate_percent', 'desc')
            ->paginate(10);

        $accountOptions = ChartOfAccount::active()
            ->posting()
            ->with('accountType')
            ->orderBy('account_code')
            ->get()
            ->map(fn (ChartOfAccount $acc) => [
                'id' => (string) $acc->account_id,
                'label' => "{$acc->account_code} — {$acc->account_name}",
                'sublabel' => $acc->accountType?->type_name,
            ])
            ->values()
            ->all();

        return view('livewire.master-data.tax-vat-management', [
            'taxRates' => $taxRates,
            'accountOptions' => $accountOptions,
        ])->layout('layouts.app');
    }

    public function openCreateModal(): void
    {
        $this->checkPermission('CREATE');
        $this->reset([
            'tax_rate_id',
            'tax_name',
            'tax_code',
            'output_account_id',
            'input_account_id',
            'description',
            'effective_to',
            'original_rate_percent',
            'products_linked_count',
        ]);

        $this->tax_type = 'STANDARD';
        $this->rate_percent = 5.0;
        $this->output_account_id = '';
        $this->input_account_id = '';
        $this->effective_from = now()->format('Y-m-d');
        $this->is_default = false;
        $this->is_active = true;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function editTax(int $id): void
    {
        $this->checkPermission('EDIT');
        $tax = TaxVatRate::withCount('products')->findOrFail($id);

        $this->tax_rate_id = $tax->tax_rate_id;
        $this->tax_name = $tax->tax_name;
        $this->tax_code = $tax->tax_code ?? '';
        $this->tax_type = $tax->tax_type;
        $this->rate_percent = (float) $tax->rate_percent;
        $this->output_account_id = $tax->output_account_id ? (string) $tax->output_account_id : '';
        $this->input_account_id = $tax->input_account_id ? (string) $tax->input_account_id : '';
        $this->description = $tax->description ?? '';
        $this->effective_from = $tax->effective_from ? $tax->effective_from->format('Y-m-d') : '';
        $this->effective_to = $tax->effective_to ? $tax->effective_to->format('Y-m-d') : null;
        $this->is_default = (bool) $tax->is_default;
        $this->is_active = (bool) $tax->is_active;

        $this->original_rate_percent = (float) $tax->rate_percent;
        $this->products_linked_count = $tax->products_count;

        $this->resetValidation();
        $this->showModal = true;
    }

    public function saveTax(): void
    {
        $isEdit = ! empty($this->tax_rate_id);
        $this->checkPermission($isEdit ? 'EDIT' : 'CREATE');

        $this->output_account_id = ($this->output_account_id !== '' && $this->output_account_id !== null) ? (int) $this->output_account_id : null;
        $this->input_account_id = ($this->input_account_id !== '' && $this->input_account_id !== null) ? (int) $this->input_account_id : null;

        $this->validate([
            'tax_name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('tax_vat_rates', 'tax_name')->ignore($this->tax_rate_id, 'tax_rate_id'),
            ],
            'tax_code' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('tax_vat_rates', 'tax_code')->ignore($this->tax_rate_id, 'tax_rate_id'),
            ],
            'tax_type' => 'required|string|in:STANDARD,ZERO_RATED,EXEMPT,EXCISE,CUSTOMS_DUTY,VAT,OTHER',
            'rate_percent' => 'required|numeric|min:0|max:100',
            'output_account_id' => [
                'nullable',
                'integer',
                Rule::exists('chart_of_accounts', 'account_id')->where(fn ($q) => $q->where('is_active', true)->where('is_group', false)),
            ],
            'input_account_id' => [
                'nullable',
                'integer',
                Rule::exists('chart_of_accounts', 'account_id')->where(fn ($q) => $q->where('is_active', true)->where('is_group', false)),
            ],
            'description' => 'nullable|string|max:255',
            'effective_from' => 'required|date',
            'effective_to' => 'nullable|date|after_or_equal:effective_from',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ], [
            'effective_to.after_or_equal' => 'Effective To date must be on or after Effective From date.',
            'output_account_id.exists' => 'VAT output account must be an active posting (non-group) account.',
            'input_account_id.exists' => 'VAT input account must be an active posting (non-group) account.',
        ]);

        DB::transaction(function () use ($isEdit) {
            // Rule: Only one tax rate can be default. Unset others if this is default.
            if ($this->is_default) {
                TaxVatRate::where('is_default', true)
                    ->when($this->tax_rate_id, fn ($q) => $q->where('tax_rate_id', '!=', $this->tax_rate_id))
                    ->update(['is_default' => false]);
            }

            $tax = TaxVatRate::updateOrCreate(
                ['tax_rate_id' => $this->tax_rate_id],
                [
                    'tax_name' => trim($this->tax_name),
                    'tax_code' => strtoupper(trim($this->tax_code)) ?: null,
                    'tax_type' => $this->tax_type,
                    'rate_percent' => $this->rate_percent,
                    'output_account_id' => $this->output_account_id,
                    'input_account_id' => $this->input_account_id,
                    'description' => trim($this->description) ?: null,
                    'effective_from' => $this->effective_from,
                    'effective_to' => $this->effective_to ?: null,
                    'is_default' => (bool) $this->is_default,
                    'is_active' => (bool) $this->is_active,
                ]
            );

            AuditLog::create([
                'user_id' => auth()->id(),
                'module_name' => 'Master Data',
                'action' => $isEdit ? 'UPDATE' : 'CREATE',
                'record_table' => 'tax_vat_rates',
                'record_id' => $tax->tax_rate_id,
                'details_json' => [
                    'name' => $tax->tax_name,
                    'code' => $tax->tax_code,
                    'rate' => $tax->rate_percent,
                    'type' => $tax->tax_type,
                    'is_default' => $tax->is_default,
                ],
                'ip_address' => request()->ip(),
            ]);
        });

        $this->showModal = false;
        session()->flash('message', $isEdit ? "Tax rate '{$this->tax_name}' updated successfully." : "Tax rate '{$this->tax_name}' created successfully.");
        $this->dispatch('toast', message: $isEdit ? 'Tax rate updated successfully.' : 'Tax rate created successfully.', type: 'success');
    }

    public function confirmDeleteTax(int $id): void
    {
        $this->checkPermission('DELETE');
        $tax = TaxVatRate::withCount('products')->findOrFail($id);

        $this->taxToDeleteId = $tax->tax_rate_id;
        $this->taxToDeleteName = $tax->tax_name;
        $this->taxToDeleteCount = $tax->products_count;
        $this->taxToDeleteInUse = ($tax->products_count > 0);
        $this->showDeleteModal = true;
    }

    public function executeDeleteTax(): void
    {
        $this->checkPermission('DELETE');
        if (! $this->taxToDeleteId) {
            return;
        }

        $tax = TaxVatRate::withCount('products')->findOrFail($this->taxToDeleteId);

        if ($tax->products_count > 0) {
            $this->showDeleteModal = false;
            session()->flash('error', "Cannot delete tax rate '{$tax->tax_name}' because it is assigned to {$tax->products_count} existing product(s). You can deactivate it instead.");
            $this->dispatch('toast', message: "Cannot delete tax rate '{$tax->tax_name}'. It is in use.", type: 'error');
            return;
        }

        $name = $tax->tax_name;

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => 'DELETE',
            'record_table' => 'tax_vat_rates',
            'record_id' => $tax->tax_rate_id,
            'details_json' => ['name' => $name],
            'ip_address' => request()->ip(),
        ]);

        $tax->delete();
        $this->showDeleteModal = false;
        $this->taxToDeleteId = null;

        session()->flash('message', "Tax rate '{$name}' was successfully deleted.");
        $this->dispatch('toast', message: "Tax rate '{$name}' deleted successfully.", type: 'warning');
    }

    public function deactivateTax(int $id): void
    {
        $this->checkPermission('EDIT');
        $tax = TaxVatRate::findOrFail($id);

        $updates = ['is_active' => false];
        if ($tax->is_default) {
            $updates['is_default'] = false;
        }

        $tax->update($updates);

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => 'DEACTIVATE',
            'record_table' => 'tax_vat_rates',
            'record_id' => $tax->tax_rate_id,
            'details_json' => ['name' => $tax->tax_name, 'is_active' => false],
            'ip_address' => request()->ip(),
        ]);

        $this->showDeleteModal = false;
        $this->taxToDeleteId = null;

        session()->flash('message', "Tax rate '{$tax->tax_name}' has been deactivated.");
        $this->dispatch('toast', message: "Tax rate '{$tax->tax_name}' deactivated.", type: 'success');
    }

    public function toggleTaxStatus(int $id): void
    {
        $this->checkPermission('EDIT');
        $tax = TaxVatRate::findOrFail($id);
        $newActive = ! $tax->is_active;

        $updates = ['is_active' => $newActive];
        if (! $newActive && $tax->is_default) {
            $updates['is_default'] = false;
        }

        $tax->update($updates);

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Master Data',
            'action' => $newActive ? 'ACTIVATE' : 'DEACTIVATE',
            'record_table' => 'tax_vat_rates',
            'record_id' => $tax->tax_rate_id,
            'details_json' => ['name' => $tax->tax_name, 'is_active' => $newActive],
            'ip_address' => request()->ip(),
        ]);

        $statusText = $newActive ? 'activated' : 'deactivated';
        session()->flash('message', "Tax rate '{$tax->tax_name}' {$statusText}.");
    }

    public function setAsDefault(int $id): void
    {
        $this->checkPermission('EDIT');
        DB::transaction(function () use ($id) {
            TaxVatRate::where('is_default', true)->update(['is_default' => false]);
            $tax = TaxVatRate::findOrFail($id);
            $tax->update([
                'is_default' => true,
                'is_active' => true,
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'module_name' => 'Master Data',
                'action' => 'SET_DEFAULT',
                'record_table' => 'tax_vat_rates',
                'record_id' => $tax->tax_rate_id,
                'details_json' => ['name' => $tax->tax_name, 'rate' => $tax->rate_percent],
                'ip_address' => request()->ip(),
            ]);
        });

        session()->flash('message', 'Tax rate has been set as the system default.');
        $this->dispatch('toast', message: 'Default tax rate updated.', type: 'success');
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->typeFilter = '';
        $this->statusFilter = '';
        $this->resetPage();
    }
}
