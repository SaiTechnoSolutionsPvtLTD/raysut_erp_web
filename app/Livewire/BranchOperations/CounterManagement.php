<?php

namespace App\Livewire\BranchOperations;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class CounterManagement extends Component
{
    use AuthorizesRequests, WithPagination;

    // Filters
    public string $search = '';
    public string $branch_filter = '';
    public string $channel_filter = '';
    public string $status_filter = '';

    // Modal state
    public bool $showModal = false;
    public bool $isEdit = false;
    public ?int $counter_id = null;

    public string $counter_code = '';
    public string $counter_name = '';
    public ?int $branch_id = null;
    public ?int $warehouse_id = null;
    public string $sales_channel = 'RETAIL';
    public string $terminal_id = '';
    public ?int $assigned_user_id = null;
    public bool $is_active = true;

    // Delete modal
    public bool $showItemDeleteModal = false;
    public string $itemToDeleteType = 'POS Counter';
    public ?int $itemToDeleteId = null;
    public string $itemToDeleteName = '';

    // Status change confirmation modal
    public bool $showStatusConfirmModal = false;
    public ?int $statusToggleId = null;
    public string $statusToggleName = '';
    public string $statusToggleCode = '';
    public bool $statusToggleNextActive = true;

    protected function rules(): array
    {
        return [
            'counter_code' => ['required', 'string', 'max:50', Rule::unique('counters', 'counter_code')->ignore($this->counter_id, 'counter_id')],
            'counter_name' => ['required', 'string', 'max:100'],
            'branch_id' => [
                'required',
                Rule::exists('branches', 'branch_id')->where(function ($query) {
                    $query->whereIn('branch_type', ['RETAIL', 'MIXED', 'GROCERY']);
                }),
            ],
            'sales_channel' => ['required', Rule::in(['RETAIL', 'GROCERY'])],
            'warehouse_id' => ['nullable', 'exists:warehouses,warehouse_id'],
            'terminal_id' => ['nullable', 'string', 'max:100'],
            'assigned_user_id' => ['nullable', 'exists:users,user_id'],
            'is_active' => ['boolean'],
        ];
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingBranchFilter(): void
    {
        $this->resetPage();
    }

    public function updatingChannelFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'branch_filter', 'channel_filter', 'status_filter']);
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        if (! auth()->user()?->hasPermission('Branch & Shift Operations', 'CREATE')) {
            abort(403, 'Unauthorized action: You do not have permission to CREATE counters.');
        }

        $this->reset(['counter_id', 'counter_code', 'counter_name', 'terminal_id', 'assigned_user_id', 'warehouse_id']);
        $this->isEdit = false;
        $this->is_active = true;
        $this->sales_channel = 'RETAIL';

        // Default to active branch or first available retail/mixed/grocery branch
        $user = auth()->user();
        if ($activeBranchId = session('active_branch_id')) {
            $b = Branch::find($activeBranchId);
            if ($b && in_array($b->branch_type, ['RETAIL', 'MIXED', 'GROCERY'])) {
                $this->branch_id = (int) $activeBranchId;
                if ($b->branch_type === 'GROCERY') {
                    $this->sales_channel = 'GROCERY';
                }
            }
        }

        if (! $this->branch_id && $user->default_branch_id) {
            $b = Branch::find($user->default_branch_id);
            if ($b && in_array($b->branch_type, ['RETAIL', 'MIXED', 'GROCERY'])) {
                $this->branch_id = (int) $user->default_branch_id;
                if ($b->branch_type === 'GROCERY') {
                    $this->sales_channel = 'GROCERY';
                }
            }
        }

        if (! $this->branch_id) {
            $firstBranch = Branch::where('is_active', true)->whereIn('branch_type', ['RETAIL', 'MIXED', 'GROCERY'])->first();
            $this->branch_id = (int) ($firstBranch?->branch_id ?? 1);
            if ($firstBranch && $firstBranch->branch_type === 'GROCERY') {
                $this->sales_channel = 'GROCERY';
            }
        }

        $nextNum = (Counter::max('counter_id') ?? 0) + 1;
        $this->counter_code = 'CNT-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
        $this->terminal_id = 'POS-T' . (100 + $nextNum);

        $this->showModal = true;
    }

    public function editCounter(int $id): void
    {
        if (! auth()->user()?->hasPermission('Branch & Shift Operations', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to EDIT counters.');
        }

        $counter = Counter::findOrFail($id);
        $this->counter_id = $counter->counter_id;
        $this->counter_code = $counter->counter_code;
        $this->counter_name = $counter->counter_name;
        $this->branch_id = $counter->branch_id;
        $this->warehouse_id = $counter->warehouse_id;
        $this->sales_channel = $counter->sales_channel ?? 'RETAIL';
        $this->terminal_id = (string) $counter->terminal_id;
        $this->assigned_user_id = $counter->assigned_user_id;
        $this->is_active = (bool) $counter->is_active;

        $this->isEdit = true;
        $this->showModal = true;
    }

    public function saveCounter(): void
    {
        $action = $this->isEdit ? 'EDIT' : 'CREATE';
        if (! auth()->user()?->hasPermission('Branch & Shift Operations', $action)) {
            abort(403, "Unauthorized action: You do not have permission to {$action} counters.");
        }

        $data = $this->validate();
        $data['warehouse_id'] = ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : null;
        $data['terminal_id'] = ! empty($data['terminal_id']) ? trim($data['terminal_id']) : null;
        $data['assigned_user_id'] = ! empty($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : null;
        $data['sales_channel'] = $this->sales_channel;

        $branch = Branch::find($data['branch_id']);
        if (! $branch || ! in_array($branch->branch_type, ['RETAIL', 'MIXED', 'GROCERY'])) {
            $this->addError('branch_id', 'Counters can only be created for RETAIL, GROCERY or MIXED branches.');
            return;
        }

        if ($this->sales_channel === 'RETAIL' && ! in_array($branch->branch_type, ['RETAIL', 'MIXED'])) {
            $this->addError('sales_channel', 'Retail counters can only be created for Retail or Mixed branches.');
            return;
        }

        if ($this->sales_channel === 'GROCERY' && ! in_array($branch->branch_type, ['GROCERY', 'MIXED'])) {
            $this->addError('sales_channel', 'Grocery counters can only be created for Grocery or Mixed branches.');
            return;
        }

        // Block deactivating counter with an OPEN shift
        if ($this->isEdit && ! $data['is_active']) {
            if (CashierShift::where('counter_id', $this->counter_id)->where('status', 'OPEN')->exists()) {
                $err = 'Cannot deactivate counter while it has an active OPEN shift. Please close the shift first.';
                $this->addError('is_active', $err);
                $this->dispatch('notify', type: 'error', title: 'Cannot Deactivate Counter', message: $err);
                return;
            }
        }

        if ($this->isEdit && $this->counter_id) {
            $counter = Counter::findOrFail($this->counter_id);
            $counter->update($data);
            $message = "Counter '{$counter->counter_name}' updated successfully.";

            AuditLog::create([
                'user_id' => auth()->id(),
                'module_name' => 'Branch & Shift Operations',
                'action' => 'EDIT',
                'record_table' => 'counters',
                'record_id' => $counter->counter_id,
                'details_json' => $data,
                'ip_address' => request()->ip(),
            ]);
        } else {
            $counter = Counter::create($data);
            $message = "Counter '{$counter->counter_name}' created successfully.";

            AuditLog::create([
                'user_id' => auth()->id(),
                'module_name' => 'Branch & Shift Operations',
                'action' => 'CREATE',
                'record_table' => 'counters',
                'record_id' => $counter->counter_id,
                'details_json' => $data,
                'ip_address' => request()->ip(),
            ]);
        }

        $this->showModal = false;
        session()->flash('message', $message);
        $this->dispatch('notify', type: 'success', title: 'Counter Saved', message: $message);
    }

    public function confirmToggleStatus(int $id): void
    {
        if (! auth()->user()?->hasPermission('Branch & Shift Operations', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to EDIT counters.');
        }

        $counter = Counter::findOrFail($id);

        if ($counter->is_active) {
            $hasOpenShift = CashierShift::where('counter_id', $id)->where('status', 'OPEN')->exists();
            if ($hasOpenShift) {
                $err = "Cannot deactivate Counter '{$counter->counter_name}': It currently has an active OPEN shift. Please close the shift first.";
                session()->flash('error', $err);
                $this->dispatch('notify', type: 'error', title: 'Cannot Deactivate Counter', message: $err);
                return;
            }
        }

        $this->statusToggleId = $counter->counter_id;
        $this->statusToggleName = (string) $counter->counter_name;
        $this->statusToggleCode = (string) $counter->counter_code;
        $this->statusToggleNextActive = ! (bool) $counter->is_active;
        $this->showStatusConfirmModal = true;
    }

    public function executeToggleStatus(): void
    {
        $id = $this->statusToggleId;
        $this->showStatusConfirmModal = false;
        $this->reset(['statusToggleId', 'statusToggleName', 'statusToggleCode', 'statusToggleNextActive']);

        if ($id) {
            $this->toggleStatus($id);
        }
    }

    public function toggleStatus(int $id): void
    {
        if (! auth()->user()?->hasPermission('Branch & Shift Operations', 'EDIT')) {
            abort(403, 'Unauthorized action: You do not have permission to EDIT counters.');
        }

        $counter = Counter::findOrFail($id);

        // Block deactivating counter with an OPEN shift
        if ($counter->is_active) {
            $hasOpenShift = CashierShift::where('counter_id', $id)->where('status', 'OPEN')->exists();
            if ($hasOpenShift) {
                $err = "Cannot deactivate Counter '{$counter->counter_name}': It currently has an active OPEN shift. Please close the shift first.";
                session()->flash('error', $err);
                $this->dispatch('notify', type: 'error', title: 'Cannot Deactivate Counter', message: $err);
                return;
            }
        }

        $counter->is_active = ! $counter->is_active;
        $counter->save();

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Branch & Shift Operations',
            'action' => 'EDIT',
            'record_table' => 'counters',
            'record_id' => $counter->counter_id,
            'details_json' => ['is_active' => $counter->is_active],
            'ip_address' => request()->ip(),
        ]);

        $statusStr = $counter->is_active ? 'Active' : 'Inactive';
        session()->flash('message', "Counter '{$counter->counter_name}' status updated to {$statusStr}.");
        $this->dispatch('notify', type: 'success', title: 'Status Changed', message: "Counter '{$counter->counter_name}' status updated to {$statusStr}.");
    }

    public function confirmDeleteCounter(int $id, ?string $name = null): void
    {
        if (! auth()->user()?->hasPermission('Branch & Shift Operations', 'DELETE')) {
            abort(403, 'Unauthorized action: You do not have permission to DELETE counters.');
        }

        $this->itemToDeleteType = 'POS Counter';
        $this->itemToDeleteId = $id;
        $this->itemToDeleteName = $name ?? (Counter::find($id)?->counter_name ?? '');
        $this->showItemDeleteModal = true;
    }

    public function executeDeleteItem(): void
    {
        if ($this->itemToDeleteType === 'POS Counter' && $this->itemToDeleteId) {
            $this->deleteCounter($this->itemToDeleteId);
        }

        $this->showItemDeleteModal = false;
        $this->reset(['itemToDeleteId', 'itemToDeleteType', 'itemToDeleteName']);
    }

    public function deleteCounter(int $id): void
    {
        if (! auth()->user()?->hasPermission('Branch & Shift Operations', 'DELETE')) {
            abort(403, 'Unauthorized action: You do not have permission to DELETE counters.');
        }

        $counter = Counter::find($id);
        if (! $counter) {
            return;
        }

        // Safe deletion checks: refuse if it has an active OPEN shift
        $hasOpenShift = CashierShift::where('counter_id', $id)->where('status', 'OPEN')->exists();
        if ($hasOpenShift) {
            $err = "Cannot delete POS Counter '{$counter->counter_code}' because it currently has an active OPEN shift. Close the shift first; after that the counter can only be deactivated, not deleted.";
            session()->flash('error', $err);
            $this->dispatch('notify', type: 'error', title: 'Cannot Delete Counter', message: $err);
            return;
        }

        // Safe deletion checks: refuse if it has cashier_shifts or sales
        $hasShifts = CashierShift::where('counter_id', $id)->exists();
        $hasSales = (Schema::hasTable('retail_sales') && DB::table('retail_sales')->where('counter_id', $id)->exists())
            || (Schema::hasTable('sales') && DB::table('sales')->where('counter_id', $id)->exists());

        if ($hasShifts || $hasSales) {
            $linked = [];
            if ($hasShifts) $linked[] = 'cashier shifts';
            if ($hasSales) $linked[] = 'sales transactions';

            $err = "Cannot delete POS Counter '{$counter->counter_code}' because it has recorded " . implode(', ', $linked) . '. the counter can only be deactivated, not deleted.';
            session()->flash('error', $err);
            $this->dispatch('notify', type: 'error', title: 'Cannot Delete Counter', message: $err);
            return;
        }

        $code = $counter->counter_code;
        $name = $counter->counter_name;
        $counter->delete();

        AuditLog::create([
            'user_id' => auth()->id(),
            'module_name' => 'Branch & Shift Operations',
            'action' => 'DELETE',
            'record_table' => 'counters',
            'record_id' => $id,
            'details_json' => ['code' => $code, 'name' => $name],
            'ip_address' => request()->ip(),
        ]);

        session()->flash('message', "POS Counter '{$name}' deleted successfully.");
        $this->dispatch('notify', type: 'warning', title: 'Counter Deleted', message: "Counter '{$name}' deleted successfully.");
    }

    public function render()
    {
        $user = auth()->user();
        $query = Counter::with(['branch', 'warehouse', 'assignedCashier', 'currentShift.user'])->withCount('shifts');

        // Branch Isolation Scope
        if ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin')) {
            if ($activeBranchId = session('active_branch_id')) {
                $query->where('branch_id', $activeBranchId);
            }
        } else {
            $accessibleBranchIds = $user->branches->pluck('branch_id')->push($user->default_branch_id)->filter();
            $query->whereIn('branch_id', $accessibleBranchIds);
        }

        if ($this->channel_filter !== '') {
            $query->where('sales_channel', $this->channel_filter);
        } else {
            $query->whereIn('sales_channel', ['RETAIL', 'GROCERY']);
        }

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('counter_name', 'like', '%' . $this->search . '%')
                  ->orWhere('counter_code', 'like', '%' . $this->search . '%')
                  ->orWhere('terminal_id', 'like', '%' . $this->search . '%');
            });
        }

        if ($this->branch_filter !== '') {
            $query->where('branch_id', $this->branch_filter);
        }

        if ($this->status_filter !== '') {
            $query->where('is_active', $this->status_filter === 'active');
        }

        $branches = Branch::where('is_active', true)
            ->whereIn('branch_type', ['RETAIL', 'MIXED', 'GROCERY'])
            ->orderBy('branch_name')
            ->get();
        $cashiers = User::where('is_active', true)->orderBy('full_name')->get();

        $retailWarehouses = Warehouse::where('is_active', true)
            ->whereIn('sales_channel', ['RETAIL', 'GROCERY'])
            ->orderBy('warehouse_name')
            ->get();

        return view('livewire.branch-operations.counter-management', [
            'counters' => $query->orderBy('branch_id')->orderBy('counter_code')->paginate(10),
            'branches' => $branches,
            'cashiers' => $cashiers,
            'retailWarehouses' => $retailWarehouses,
        ])->layout('layouts.app');
    }
}
