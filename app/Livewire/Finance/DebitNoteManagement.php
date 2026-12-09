<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierDebitNote;
use App\Models\TaxVatRate;
use App\Services\CreditDebitNoteService;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class DebitNoteManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    #[Url(except: '')]
    public string $statusFilter = '';

    #[Url(except: '')]
    public string $date_from = '';

    #[Url(except: '')]
    public string $date_to = '';

    #[Url(except: '')]
    public string $search = '';

    public string $actionError = '';

    // Create Modal
    public bool $showCreateModal = false;

    public $supplier_id = '';

    public $bill_id = '';

    public string $note_date = '';

    public string $taxable_amount = '';

    public $tax_rate_id = '';

    public string $reason = '';

    // View Modal
    public bool $showViewModal = false;

    #[Locked]
    public ?int $viewingNoteId = null;

    // Cancel Modal
    public bool $showCancelModal = false;

    #[Locked]
    public ?int $cancellingNoteId = null;

    #[Locked]
    public string $cancellingNoteNo = '';

    public string $cancelReason = '';

    public function mount(): void
    {
        $this->authorize('viewAny', SupplierDebitNote::class);
    }

    public function getCanCreateProperty(): bool
    {
        $u = auth()->user();

        return (bool) $u && ($u->hasRole('Super Admin') || $u->hasPermission('Finance — Core Accounting', 'CREATE'));
    }

    public function getCanApproveProperty(): bool
    {
        $u = auth()->user();

        return (bool) $u && ($u->hasRole('Super Admin') || $u->hasPermission('Finance — Core Accounting', 'APPROVE'));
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
        $this->statusFilter = '';
        $this->date_from = '';
        $this->date_to = '';
        $this->search = '';
        $this->actionError = '';
        $this->resetPage();
    }

    public function updatedSupplierId(): void
    {
        $this->bill_id = '';
        $this->resetValidation('bill_id');
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', SupplierDebitNote::class);
        $this->resetValidation();
        $this->actionError = '';

        $this->supplier_id = '';
        $this->bill_id = '';
        $this->note_date = now()->format('Y-m-d');
        $this->taxable_amount = '';
        $this->tax_rate_id = '';
        $this->reason = '';
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
        $this->resetValidation();
    }

    public function getPreviewProperty(): array
    {
        $taxable = is_numeric($this->taxable_amount) ? max(0.0, round((float) $this->taxable_amount, 3)) : 0.0;
        $rate = $this->tax_rate_id !== '' && $this->tax_rate_id !== null
            ? TaxVatRate::find((int) $this->tax_rate_id)
            : null;
        $ratePercent = $rate ? (float) $rate->rate_percent : 0.0;
        $vat = $ratePercent > 0 ? round($taxable * ($ratePercent / 100), 3) : 0.0;
        $total = round($taxable + $vat, 3);

        $bill = $this->bill_id !== '' && $this->bill_id !== null
            ? SupplierBill::find((int) $this->bill_id)
            : null;
        $openBalance = $bill ? (float) $bill->balance_amount : 0.0;

        return [
            'taxable' => $taxable,
            'rate_percent' => $ratePercent,
            'vat' => $vat,
            'total' => $total,
            'open_balance' => $openBalance,
            'exceeds' => $bill !== null && $total > ($openBalance + 0.0005),
        ];
    }

    public function saveDebitNote(CreditDebitNoteService $service): void
    {
        $this->authorize('create', SupplierDebitNote::class);
        $this->resetValidation();
        $this->actionError = '';

        $validated = $this->validateWithToast([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,supplier_id'],
            'bill_id' => ['required', 'integer', 'exists:supplier_bills,bill_id'],
            'note_date' => ['required', 'date'],
            'taxable_amount' => ['required', 'numeric', 'min:0.001'],
            'tax_rate_id' => ['nullable', 'integer', 'exists:tax_vat_rates,tax_rate_id'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $note = $service->createDebitNote($validated, auth()->user());
            $this->closeCreateModal();
            $this->dispatch('notify', type: 'success', title: 'Debit Note Posted', message: "Debit note {$note->note_no} posted.");
        } catch (DomainException $e) {
            $this->actionError = $e->getMessage();
            $this->addError('debitNote', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Debit Note Rejected', message: $e->getMessage());
        } catch (\Throwable $e) {
            $this->actionError = $e->getMessage();
            $this->notifyError('Debit Note Failed', 'Could not post debit note: ' . $e->getMessage());
        }
    }

    public function openViewModal(int $noteId): void
    {
        $note = SupplierDebitNote::findOrFail($noteId);
        $this->authorize('view', $note);
        $this->viewingNoteId = $note->note_id;
        $this->showViewModal = true;
    }

    public function closeViewModal(): void
    {
        $this->showViewModal = false;
        $this->viewingNoteId = null;
    }

    public function openCancelModal(int $noteId): void
    {
        $note = SupplierDebitNote::findOrFail($noteId);
        $this->authorize('cancel', $note);

        if ($note->status !== 'POSTED') {
            $msg = "Debit note {$note->note_no} is already {$note->status}.";
            $this->actionError = $msg;
            $this->addError('debitNote', $msg);
            $this->notifyError('Action Blocked', $msg);

            return;
        }

        $this->closeViewModal();
        $this->resetValidation();
        $this->cancellingNoteId = $note->note_id;
        $this->cancellingNoteNo = $note->note_no;
        $this->cancelReason = '';
        $this->showCancelModal = true;
    }

    public function closeCancelModal(): void
    {
        $this->showCancelModal = false;
        $this->cancellingNoteId = null;
        $this->cancellingNoteNo = '';
        $this->cancelReason = '';
        $this->resetValidation();
    }

    public function confirmCancel(CreditDebitNoteService $service): void
    {
        $note = SupplierDebitNote::findOrFail((int) $this->cancellingNoteId);
        $this->authorize('cancel', $note);

        $this->validateWithToast([
            'cancelReason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'cancelReason.required' => 'Please enter a cancellation reason.',
        ]);

        try {
            $service->cancelDebitNote($note, $this->cancelReason, auth()->user());
            $this->closeCancelModal();
            $this->dispatch('notify', type: 'success', title: 'Debit Note Cancelled', message: "Debit note {$note->note_no} reversed.");
        } catch (DomainException $e) {
            $this->actionError = $e->getMessage();
            $this->addError('cancelReason', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Cancel Blocked', message: $e->getMessage());
        } catch (\Throwable $e) {
            $this->actionError = $e->getMessage();
            $this->notifyError('Cancel Failed', 'Could not cancel debit note: ' . $e->getMessage());
        }
    }

    public function render()
    {
        $this->authorize('viewAny', SupplierDebitNote::class);

        $search = trim($this->search);

        $notes = SupplierDebitNote::query()
            ->with(['supplier', 'bill', 'taxRate', 'journal'])
            ->when($this->statusFilter !== '', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->date_from !== '', fn ($q) => $q->whereDate('note_date', '>=', $this->date_from))
            ->when($this->date_to !== '', fn ($q) => $q->whereDate('note_date', '<=', $this->date_to))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->where('note_no', 'like', "%{$search}%")
                        ->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('supplier', fn ($cq) => $cq->where('supplier_name', 'like', "%{$search}%")->orWhere('supplier_code', 'like', "%{$search}%"))
                        ->orWhereHas('bill', fn ($bq) => $bq->where('bill_no', 'like', "%{$search}%")->orWhere('supplier_bill_ref', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('note_date')
            ->orderByDesc('note_id')
            ->paginate(20);

        $suppliers = Supplier::where('is_active', true)->orderBy('supplier_name')->get(['supplier_id', 'supplier_code', 'supplier_name']);

        $openBills = $this->supplier_id !== '' && $this->supplier_id !== null
            ? SupplierBill::where('supplier_id', (int) $this->supplier_id)
                ->whereIn('status', ['OPEN', 'PARTIALLY_PAID'])
                ->whereRaw('(base_amount - paid_amount - COALESCE(debited_amount, 0)) > 0.0005')
                ->orderBy('bill_date')
                ->get()
            : collect();

        $taxRates = TaxVatRate::where('is_active', true)->orderBy('rate_percent')->get();
        $viewingNote = $this->viewingNoteId
            ? SupplierDebitNote::with(['supplier', 'bill', 'taxRate', 'journal.lines.account', 'journal.reversingEntry', 'creator'])->find($this->viewingNoteId)
            : null;
        $cancellingNote = $this->cancellingNoteId
            ? SupplierDebitNote::with(['supplier', 'bill', 'taxRate', 'journal'])->find($this->cancellingNoteId)
            : null;

        return view('livewire.finance.debit-note-management', [
            'notes' => $notes,
            'suppliers' => $suppliers,
            'openBills' => $openBills,
            'taxRates' => $taxRates,
            'viewingNote' => $viewingNote,
            'cancellingNote' => $cancellingNote,
        ])->layout('layouts.app');
    }
}
