<?php

namespace App\Livewire\MasterData;

use App\Livewire\Concerns\HasBulkImportExport;
use App\Models\AdditionalExpense;
use App\Models\Agency;
use App\Models\AuditLog;
use App\Models\DeliveryTerm;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductSubGroup;
use App\Models\ProductType;
use App\Models\ShippingMode;
use App\Models\TaxVatRate;
use App\Support\MasterData\MasterDefinition;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\WithPagination;

class LookupMasterManagement extends Component
{
    use WithPagination;
    use HasBulkImportExport;

    public string $activeMasterType = 'categories';

    public array $availableTabs = [
        'categories' => 'Product Categories',
        'groups' => 'Product Groups',
        'sub_groups' => 'Product Sub-Groups',
        'types' => 'Product Types',
        'agencies' => 'Agencies',
        'shipping_modes' => 'Shipping Modes',
        'delivery_terms' => 'Delivery Terms',
        'additional_expenses' => 'Additional Expenses',
    ];

    // Filters
    public string $search = '';
    public string $statusFilter = '';

    // Create / Edit Modal
    public bool $showModal = false;
    public bool $isEdit = false;
    public ?int $editingId = null;

    // Form data fields
    public array $form = [];

    // Delete confirmation
    public bool $showDeleteModal = false;
    public ?int $deletingId = null;
    public string $deletingCode = '';
    public string $deletingName = '';

    public function mount(?string $type = null): void
    {
        if ($type && array_key_exists($type, $this->availableTabs)) {
            $this->activeMasterType = $type;
        }
        $this->resetForm();
    }

    public function getMasterKey(): string
    {
        return $this->activeMasterType;
    }

    public function switchTab(string $type): void
    {
        if (array_key_exists($type, $this->availableTabs)) {
            $this->activeMasterType = $type;
            $this->reset(['search', 'statusFilter', 'showModal', 'showDeleteModal', 'editingId']);
            $this->resetForm();
            $this->resetPage();
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function resetForm(): void
    {
        $this->isEdit = false;
        $this->editingId = null;
        $this->resetValidation();

        $this->form = [
            'code' => '',
            'name' => '',
            'is_active' => true,
            // Categories specific
            'inv_gl_code' => '',
            'cons_gl_code' => '',
            'cost_gl_code' => '',
            'sales_gl_code' => '',
            'tax_code' => 'VAT-STD',
            'service_charge_pos_rate' => 0.0000,
            'service_charge_ontrade_rate' => 0.0000,
            'stamp_charge_item_code' => '',
            // Additional expenses specific
            'is_percentage' => false,
            'is_reversal' => false,
            'is_gross' => false,
            'total_before' => false,
            'total_after' => false,
            'gl_code' => '',
            'is_distributed' => false,
            'is_sales' => false,
            'percent_value' => 0.000,
        ];
    }

    public function openCreateModal(): void
    {
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->resetForm();
        $this->isEdit = true;
        $this->editingId = $id;

        $def = MasterDefinition::get($this->activeMasterType);
        $modelClass = $def->getModelClass();
        $record = $modelClass::findOrFail($id);

        $codeField = $def->getNaturalKey();
        $nameField = $this->getNameFieldFor($this->activeMasterType);

        $this->form['code'] = (string) ($record->{$codeField} ?? '');
        $this->form['name'] = (string) ($record->{$nameField} ?? '');
        $this->form['is_active'] = (bool) $record->is_active;

        if ($this->activeMasterType === 'categories') {
            $this->form['inv_gl_code'] = $record->inv_gl_code ?? '';
            $this->form['cons_gl_code'] = $record->cons_gl_code ?? '';
            $this->form['cost_gl_code'] = $record->cost_gl_code ?? '';
            $this->form['sales_gl_code'] = $record->sales_gl_code ?? '';
            $this->form['tax_code'] = $record->tax_code ?? '';
            $this->form['service_charge_pos_rate'] = $record->service_charge_pos_rate ?? 0;
            $this->form['service_charge_ontrade_rate'] = $record->service_charge_ontrade_rate ?? 0;
            $this->form['stamp_charge_item_code'] = $record->stamp_charge_item_code ?? '';
        } elseif ($this->activeMasterType === 'additional_expenses') {
            $this->form['gl_code'] = $record->gl_code ?? '';
            $this->form['percent_value'] = $record->percent_value ?? 0;
            $this->form['is_percentage'] = (bool) $record->is_percentage;
            $this->form['is_reversal'] = (bool) $record->is_reversal;
            $this->form['is_gross'] = (bool) $record->is_gross;
            $this->form['total_before'] = (bool) $record->total_before;
            $this->form['total_after'] = (bool) $record->total_after;
            $this->form['is_distributed'] = (bool) $record->is_distributed;
            $this->form['is_sales'] = (bool) $record->is_sales;
        }

        $this->showModal = true;
    }

    public function save(): void
    {
        $def = MasterDefinition::get($this->activeMasterType);
        $codeCol = $def->getNaturalKey();
        $nameCol = $this->getNameFieldFor($this->activeMasterType);
        $pk = $def->getPrimaryKey();

        // Code formatting
        $formattedCode = $def->formatCode($this->form['code']);
        $this->form['code'] = $formattedCode;

        // Validation rules (categories.category_code is nullable for legacy/seeded categories on edit)
        $allowEmptyCode = ($this->activeMasterType === 'categories' && $this->isEdit);
        $rules = [
            'form.code' => $allowEmptyCode ? 'nullable|string|max:50' : 'required|string|max:50',
            'form.name' => 'required|string|max:255',
            'form.is_active' => 'boolean',
        ];

        $this->validate($rules);

        $codeValue = $formattedCode !== '' ? $formattedCode : null;

        // Unique code check
        if ($codeValue !== null) {
            $query = DB::table($def->getTable())->where($codeCol, $codeValue);
            if ($this->isEdit && $this->editingId) {
                $query->where($pk, '!=', $this->editingId);
            }
            if ($query->exists()) {
                $this->addError('form.code', "The code '{$codeValue}' is already in use.");
                return;
            }
        }

        $table = $def->getTable();
        $hasCreatedAt = Schema::hasColumn($table, 'created_at');
        $hasUpdatedAt = Schema::hasColumn($table, 'updated_at');

        $attributes = [
            $codeCol => $codeValue,
            $nameCol => trim($this->form['name']),
            'is_active' => (bool)$this->form['is_active'],
        ];

        if ($hasUpdatedAt) {
            $attributes['updated_at'] = now();
        }

        if ($this->activeMasterType === 'categories') {
            $attributes['inv_gl_code'] = trim((string)$this->form['inv_gl_code']) ?: null;
            $attributes['cons_gl_code'] = trim((string)$this->form['cons_gl_code']) ?: null;
            $attributes['cost_gl_code'] = trim((string)$this->form['cost_gl_code']) ?: null;
            $attributes['sales_gl_code'] = trim((string)$this->form['sales_gl_code']) ?: null;
            $attributes['tax_code'] = trim((string)$this->form['tax_code']) ?: null;
            $attributes['service_charge_pos_rate'] = (float)$this->form['service_charge_pos_rate'];
            $attributes['service_charge_ontrade_rate'] = (float)$this->form['service_charge_ontrade_rate'];
            $attributes['stamp_charge_item_code'] = trim((string)$this->form['stamp_charge_item_code']) ?: null;
        } elseif ($this->activeMasterType === 'additional_expenses') {
            $attributes['gl_code'] = trim((string)$this->form['gl_code']) ?: null;
            $attributes['percent_value'] = (float)$this->form['percent_value'];
            $attributes['is_percentage'] = (bool)$this->form['is_percentage'];
            $attributes['is_reversal'] = (bool)$this->form['is_reversal'];
            $attributes['is_gross'] = (bool)$this->form['is_gross'];
            $attributes['total_before'] = (bool)$this->form['total_before'];
            $attributes['total_after'] = (bool)$this->form['total_after'];
            $attributes['is_distributed'] = (bool)$this->form['is_distributed'];
            $attributes['is_sales'] = (bool)$this->form['is_sales'];
        }

        if ($this->isEdit && $this->editingId) {
            DB::table($table)->where($pk, $this->editingId)->update($attributes);
            $action = 'EDIT';
            $msg = "{$def->getLabel()} record updated successfully.";
        } else {
            if ($hasCreatedAt) {
                $attributes['created_at'] = now();
            }
            $newId = DB::table($table)->insertGetId($attributes);
            $this->editingId = $newId;
            $action = 'CREATE';
            $msg = "{$def->getLabel()} record created successfully.";
        }

        AuditLog::log(
            module: 'Master Data',
            action: $action,
            referenceType: $def->getTable(),
            referenceId: (string) $this->editingId,
            description: "Saved {$def->getLabel()} record '" . ($codeValue ?? 'N/A') . "'",
            newData: $attributes,
        );

        $this->dispatch('notify', type: 'success', title: 'Saved Successfully', message: $msg);
        $this->showModal = false;
        $this->resetForm();
    }

    public function toggleStatus(int $id): void
    {
        $def = MasterDefinition::get($this->activeMasterType);
        $pk = $def->getPrimaryKey();
        $record = DB::table($def->getTable())->where($pk, $id)->first();

        if (!$record) {
            return;
        }

        $newStatus = !$record->is_active;
        $updateData = [
            'is_active' => $newStatus,
        ];
        if (Schema::hasColumn($def->getTable(), 'updated_at')) {
            $updateData['updated_at'] = now();
        }
        DB::table($def->getTable())->where($pk, $id)->update($updateData);

        $codeCol = $def->getNaturalKey();
        AuditLog::log(
            module: 'Master Data',
            action: 'EDIT',
            referenceType: $def->getTable(),
            referenceId: (string) $id,
            description: "Changed status of {$record->{$codeCol}} to " . ($newStatus ? 'active' : 'inactive'),
        );

        $this->dispatch('notify', type: 'success', title: 'Status Updated', message: "Status updated to " . ($newStatus ? 'Active' : 'Inactive'));
    }

    public function promptDelete(int $id, string $code, string $name): void
    {
        $this->deletingId = $id;
        $this->deletingCode = $code;
        $this->deletingName = $name;
        $this->showDeleteModal = true;
    }

    public function confirmDelete(): void
    {
        if (!$this->deletingId) {
            return;
        }

        $def = MasterDefinition::get($this->activeMasterType);
        $pk = $def->getPrimaryKey();

        // Check reference protection
        $blocked = false;
        $reason = '';

        switch ($this->activeMasterType) {
            case 'categories':
                $count = Product::where('category_id', $this->deletingId)->count();
                if ($count > 0) {
                    $blocked = true;
                    $reason = "referenced by {$count} product(s).";
                }
                break;
            case 'groups':
                $count = Product::where('group_id', $this->deletingId)->count();
                if ($count > 0) {
                    $blocked = true;
                    $reason = "referenced by {$count} product(s).";
                }
                break;
            case 'sub_groups':
                $count = Product::where('sub_group_id', $this->deletingId)->count();
                if ($count > 0) {
                    $blocked = true;
                    $reason = "referenced by {$count} product(s).";
                }
                break;
            case 'types':
                $count = Product::where('product_type_id', $this->deletingId)->count();
                if ($count > 0) {
                    $blocked = true;
                    $reason = "referenced by {$count} product(s).";
                }
                break;
            case 'agencies':
                $count = Product::where('agency_id', $this->deletingId)->count();
                if ($count > 0) {
                    $blocked = true;
                    $reason = "referenced by {$count} product(s).";
                }
                break;
            case 'shipping_modes':
                if (DB::table('import_shipments')->where('shipping_mode_id', $this->deletingId)->exists()) {
                    $blocked = true;
                    $reason = "referenced by import shipments.";
                }
                break;
            case 'additional_expenses':
                if (DB::table('landed_cost_components')->where('additional_expense_id', $this->deletingId)->exists()) {
                    $blocked = true;
                    $reason = "referenced by landed cost calculations.";
                }
                break;
        }

        if ($blocked) {
            $this->dispatch('notify', type: 'error', title: 'Cannot Delete Record', message: "Cannot delete '{$this->deletingCode}' because it is {$reason} Deactivate it instead.");
            $this->showDeleteModal = false;
            return;
        }

        DB::table($def->getTable())->where($pk, $this->deletingId)->delete();

        AuditLog::log(
            module: 'Master Data',
            action: 'DELETE',
            referenceType: $def->getTable(),
            referenceId: (string) $this->deletingId,
            description: "Deleted {$def->getLabel()} '{$this->deletingCode}' ({$this->deletingName})",
        );

        $this->dispatch('notify', type: 'warning', title: 'Record Deleted', message: "'{$this->deletingCode}' deleted successfully.");
        $this->showDeleteModal = false;
        $this->reset(['deletingId', 'deletingCode', 'deletingName']);
    }

    protected function getNameFieldFor(string $type): string
    {
        return match ($type) {
            'categories' => 'category_name',
            'groups' => 'group_name',
            'sub_groups' => 'sub_group_name',
            'types' => 'type_name',
            'agencies' => 'agency_name',
            'shipping_modes' => 'mode_name',
            'delivery_terms' => 'term_name',
            'additional_expenses' => 'description',
            default => 'name',
        };
    }

    public function render()
    {
        $def = MasterDefinition::get($this->activeMasterType);
        $codeCol = $def->getNaturalKey();
        $nameCol = $this->getNameFieldFor($this->activeMasterType);
        $pk = $def->getPrimaryKey();

        $query = DB::table($def->getTable());

        if (!empty($this->search)) {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term, $codeCol, $nameCol) {
                $q->where($codeCol, 'like', $term)
                  ->orWhere($nameCol, 'like', $term);
            });
        }

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        $records = $query->orderBy($codeCol)->paginate(15);
        $taxRates = $this->activeMasterType === 'categories' ? TaxVatRate::where('is_active', true)->get() : collect();

        return view('livewire.master-data.lookup-master-management', [
            'records' => $records,
            'currentDef' => $def,
            'codeCol' => $codeCol,
            'nameCol' => $nameCol,
            'pk' => $pk,
            'taxRates' => $taxRates,
        ])->layout('layouts.app');
    }
}
