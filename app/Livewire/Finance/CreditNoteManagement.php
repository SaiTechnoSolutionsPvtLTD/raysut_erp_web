<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\Customer;
use App\Models\CustomerCreditNote;
use App\Models\SalesInvoice;
use App\Models\TaxVatRate;
use App\Services\CreditDebitNoteService;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CreditNoteManagement extends Component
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

    public $customer_id = '';

    public $invoice_id = '';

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
        $this->authorize('viewAny', CustomerCreditNote::class);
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

    public function updatedCustomerId(): void
    {
        $this->invoice_id = '';
        $this->resetValidation('invoice_id');
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', CustomerCreditNote::class);
        $this->resetValidation();
        $this->actionError = '';

        $this->customer_id = '';
        $this->invoice_id = '';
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

        $invoice = $this->invoice_id !== '' && $this->invoice_id !== null
            ? SalesInvoice::find((int) $this->invoice_id)
            : null;
        $openBalance = $invoice ? (float) $invoice->balance_due : 0.0;

        return [
            'taxable' => $taxable,
            'rate_percent' => $ratePercent,
            'vat' => $vat,
            'total' => $total,
            'open_balance' => $openBalance,
            'exceeds' => $invoice !== null && $total > ($openBalance + 0.0005),
        ];
    }

    public function saveCreditNote(CreditDebitNoteService $service): void
    {
        $this->authorize('create', CustomerCreditNote::class);
        $this->resetValidation();
        $this->actionError = '';

        $validated = $this->validateWithToast([
            'customer_id' => ['required', 'integer', 'exists:customers,customer_id'],
            'invoice_id' => ['required', 'integer', 'exists:sales_invoices,invoice_id'],
            'note_date' => ['required', 'date'],
            'taxable_amount' => ['required', 'numeric', 'min:0.001'],
            'tax_rate_id' => ['nullable', 'integer', 'exists:tax_vat_rates,tax_rate_id'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $note = $service->createCreditNote($validated, auth()->user());
            $this->closeCreateModal();
            $this->dispatch('notify', type: 'success', title: 'Credit Note Posted', message: "Credit note {$note->note_no} posted.");
        } catch (DomainException $e) {
            $this->actionError = $e->getMessage();
            $this->addError('creditNote', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Credit Note Rejected', message: $e->getMessage());
        } catch (\Throwable $e) {
            $this->actionError = $e->getMessage();
            $this->notifyError('Credit Note Failed', 'Could not post credit note: ' . $e->getMessage());
        }
    }

    public function openViewModal(int $noteId): void
    {
        $note = CustomerCreditNote::findOrFail($noteId);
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
        $note = CustomerCreditNote::findOrFail($noteId);
        $this->authorize('cancel', $note);

        if ($note->status !== 'POSTED') {
            $msg = "Credit note {$note->note_no} is already {$note->status}.";
            $this->actionError = $msg;
            $this->addError('creditNote', $msg);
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
        $note = CustomerCreditNote::findOrFail((int) $this->cancellingNoteId);
        $this->authorize('cancel', $note);

        $this->validateWithToast([
            'cancelReason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'cancelReason.required' => 'Please enter a cancellation reason.',
        ]);

        try {
            $service->cancelCreditNote($note, $this->cancelReason, auth()->user());
            $this->closeCancelModal();
            $this->dispatch('notify', type: 'success', title: 'Credit Note Cancelled', message: "Credit note {$note->note_no} reversed.");
        } catch (DomainException $e) {
            $this->actionError = $e->getMessage();
            $this->addError('cancelReason', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Cancel Blocked', message: $e->getMessage());
        } catch (\Throwable $e) {
            $this->actionError = $e->getMessage();
            $this->notifyError('Cancel Failed', 'Could not cancel credit note: ' . $e->getMessage());
        }
    }

    public function render()
    {
        $this->authorize('viewAny', CustomerCreditNote::class);

        $search = trim($this->search);

        $notes = CustomerCreditNote::query()
            ->with(['customer', 'invoice', 'taxRate', 'journal'])
            ->when($this->statusFilter !== '', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->date_from !== '', fn ($q) => $q->whereDate('note_date', '>=', $this->date_from))
            ->when($this->date_to !== '', fn ($q) => $q->whereDate('note_date', '<=', $this->date_to))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->where('note_no', 'like', "%{$search}%")
                        ->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($cq) => $cq->where('customer_name', 'like', "%{$search}%")->orWhere('customer_code', 'like', "%{$search}%"))
                        ->orWhereHas('invoice', fn ($iq) => $iq->where('invoice_no', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('note_date')
            ->orderByDesc('note_id')
            ->paginate(20);

        $customers = Customer::where('is_active', true)->orderBy('customer_name')->get(['customer_id', 'customer_code', 'customer_name']);

        $openInvoices = $this->customer_id !== '' && $this->customer_id !== null
            ? SalesInvoice::where('customer_id', (int) $this->customer_id)
                ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
                ->whereRaw('(grand_total - amount_paid - COALESCE(credited_amount, 0)) > 0.0005')
                ->orderBy('invoice_date')
                ->get()
            : collect();

        $taxRates = TaxVatRate::where('is_active', true)->orderBy('rate_percent')->get();
        $viewingNote = $this->viewingNoteId
            ? CustomerCreditNote::with(['customer', 'invoice', 'taxRate', 'journal.lines.account', 'journal.reversingEntry', 'creator'])->find($this->viewingNoteId)
            : null;
        $cancellingNote = $this->cancellingNoteId
            ? CustomerCreditNote::with(['customer', 'invoice', 'taxRate', 'journal'])->find($this->cancellingNoteId)
            : null;

        return view('livewire.finance.credit-note-management', [
            'notes' => $notes,
            'customers' => $customers,
            'openInvoices' => $openInvoices,
            'taxRates' => $taxRates,
            'viewingNote' => $viewingNote,
            'cancellingNote' => $cancellingNote,
        ])->layout('layouts.app');
    }
}
