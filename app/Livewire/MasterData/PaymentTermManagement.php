<?php

namespace App\Livewire\MasterData;

use App\Livewire\Concerns\HasBulkImportExport;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerCreditTerm;
use App\Models\PaymentTerm;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class PaymentTermManagement extends Component
{
    use AuthorizesRequests, WithPagination, HasBulkImportExport;

    public function getMasterKey(): string
    {
        return 'payment_terms';
    }

    // Filters
    public string $search = '';
    public string $status_filter = '';

    // Create / Edit Modal State
    public bool $showModal = false;
    public bool $isEdit = false;
    #[Locked]
    public ?int $paymentTermId = null;

    public string $term_code = '';
    public string $term_name = '';
    public int $days = 0;
    public bool $is_active = true;
    public int $sort_order = 0;

    #[Locked]
    public int $customerUsageCount = 0;

    // Delete Modal State
    public bool $showItemDeleteModal = false;
    #[Locked]
    public ?int $itemToDeleteId = null;
    #[Locked]
    public string $itemToDeleteName = '';

    protected function rules(): array
    {
        return [
            'term_code'  => [
                'required',
                'string',
                'max:30',
                Rule::unique('payment_terms', 'term_code')->ignore($this->paymentTermId, 'payment_term_id'),
            ],
            'term_name'  => ['required', 'string', 'max:100'],
            'days'       => ['required', 'integer', 'min:0', 'max:365'],
            'is_active'  => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status_filter']);
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', PaymentTerm::class);

        $this->resetForm();
        $this->isEdit = false;
        $this->showModal = true;
    }

    public function editTerm(int $id): void
    {
        $term = PaymentTerm::findOrFail($id);
        $this->authorize('update', $term);

        $this->resetForm();
        $this->isEdit = true;
        $this->paymentTermId = $term->payment_term_id;
        $this->term_code = (string) $term->term_code;
        $this->term_name = (string) $term->term_name;
        $this->days = (int) $term->days;
        $this->sort_order = (int) $term->sort_order;
        $this->is_active = (bool) $term->is_active;

        $this->customerUsageCount = Customer::where('payment_term_id', $term->payment_term_id)->count();

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->reset([
            'isEdit',
            'paymentTermId',
            'term_code',
            'term_name',
            'days',
            'is_active',
            'sort_order',
            'customerUsageCount',
        ]);
        $this->days = 0;
        $this->is_active = true;
        $this->sort_order = 0;
        $this->customerUsageCount = 0;
        $this->resetValidation();
    }

    public function saveTerm(): void
    {
        $this->term_code = strtoupper(trim(str_replace(' ', '_', $this->term_code)));

        if ($this->isEdit) {
            $term = PaymentTerm::findOrFail($this->paymentTermId);
            $this->authorize('update', $term);
        } else {
            $this->authorize('create', PaymentTerm::class);
        }

        $data = $this->validate();
        $data['term_code'] = $this->term_code;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['days'] = (int) $data['days'];

        DB::transaction(function () use ($data) {
            if ($this->isEdit) {
                $term = PaymentTerm::findOrFail($this->paymentTermId);
                $oldDays = (int) $term->days;
                $newDays = $data['days'];

                $term->update($data);

                if ($oldDays !== $newDays) {
                    Customer::where('payment_term_id', $term->payment_term_id)
                        ->update(['payment_terms_days' => $newDays]);

                    $customerIds = Customer::where('payment_term_id', $term->payment_term_id)->pluck('customer_id');
                    if ($customerIds->isNotEmpty()) {
                        CustomerCreditTerm::whereIn('customer_id', $customerIds)
                            ->update(['payment_terms_days' => $newDays]);
                    }
                }

                $this->audit('UPDATE', $term->payment_term_id, [
                    'term_code' => $term->term_code,
                    'term_name' => $term->term_name,
                    'days' => $term->days,
                ]);

                $message = "Payment term '{$term->term_code}' updated successfully.";
            } else {
                $term = PaymentTerm::create($data);

                $this->audit('CREATE', $term->payment_term_id, [
                    'term_code' => $term->term_code,
                    'term_name' => $term->term_name,
                    'days' => $term->days,
                ]);

                $message = "Payment term '{$term->term_code}' created successfully.";
            }

            session()->flash('message', $message);
            $this->dispatch('notify', type: 'success', title: 'Payment Term Saved', message: $message);
        });

        $this->closeModal();
    }

    public function toggleStatus(int $id): void
    {
        $term = PaymentTerm::findOrFail($id);
        $this->authorize('update', $term);

        $term->is_active = ! $term->is_active;
        $term->save();

        $this->audit('UPDATE', $term->payment_term_id, ['is_active' => $term->is_active]);

        $status = $term->is_active ? 'Active' : 'Inactive';
        $msg = "Payment term '{$term->term_code}' status updated to {$status}.";
        session()->flash('message', $msg);
        $this->dispatch('notify', type: 'success', title: 'Status Updated', message: $msg);
    }

    public function confirmDelete(int $id): void
    {
        $term = PaymentTerm::findOrFail($id);
        $this->authorize('delete', $term);

        $customerCount = Customer::where('payment_term_id', $term->payment_term_id)->count();

        if ($customerCount > 0) {
            $msg = "Cannot delete payment term '{$term->term_code}' because it is in use by {$customerCount} customer(s). Please deactivate it instead.";
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Deletion Blocked', message: $msg);
            return;
        }

        $this->itemToDeleteId = $term->payment_term_id;
        $this->itemToDeleteName = "{$term->term_name} ({$term->term_code})";
        $this->showItemDeleteModal = true;
    }

    public function executeDeleteItem(): void
    {
        if (! $this->itemToDeleteId) {
            return;
        }

        $term = PaymentTerm::findOrFail($this->itemToDeleteId);
        $this->authorize('delete', $term);

        $customerCount = Customer::where('payment_term_id', $term->payment_term_id)->count();
        if ($customerCount > 0) {
            $msg = "Cannot delete payment term '{$term->term_code}' because it is in use by {$customerCount} customer(s). Please deactivate it instead.";
            session()->flash('error', $msg);
            $this->dispatch('notify', type: 'error', title: 'Deletion Blocked', message: $msg);
            $this->showItemDeleteModal = false;
            $this->reset(['itemToDeleteId', 'itemToDeleteName']);
            return;
        }

        $code = $term->term_code;
        $termId = $term->payment_term_id;
        $term->delete();

        $this->audit('DELETE', $termId, ['code' => $code]);

        $msg = "Payment term '{$code}' deleted successfully.";
        session()->flash('message', $msg);
        $this->dispatch('notify', type: 'success', title: 'Deleted', message: $msg);

        $this->showItemDeleteModal = false;
        $this->reset(['itemToDeleteId', 'itemToDeleteName']);
    }

    protected function audit(string $action, int $recordId, array $details): void
    {
        try {
            AuditLog::create([
                'user_id'      => auth()->id() ?? 1,
                'module_name'  => 'Master Data',
                'action'       => $action,
                'record_table' => 'payment_terms',
                'record_id'    => $recordId,
                'details_json' => $details,
                'ip_address'   => request()->ip() ?? '127.0.0.1',
            ]);
        } catch (\Throwable $e) {
            // Silently ignore audit errors
        }
    }

    public function render()
    {
        $search = trim($this->search);

        $paymentTerms = PaymentTerm::query()
            ->withCount('customers')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('term_code', 'like', "%{$search}%")
                      ->orWhere('term_name', 'like', "%{$search}%");
                });
            })
            ->when($this->status_filter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status_filter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('sort_order')
            ->orderBy('days')
            ->orderBy('term_code')
            ->paginate(15);

        return view('livewire.master-data.payment-term-management', compact('paymentTerms'))
            ->layout('layouts.app');
    }
}

