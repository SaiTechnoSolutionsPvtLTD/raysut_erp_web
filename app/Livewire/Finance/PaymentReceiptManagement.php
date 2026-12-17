<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\JournalEntry;
use App\Models\SalesInvoice;
use App\Services\CurrencyService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class PaymentReceiptManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    public const METHODS = [
        'BANK_TRANSFER' => 'Bank Transfer',
        'CASH' => 'Cash',
        'CHEQUE' => 'Cheque',
        'CARD' => 'Card',
    ];

    #[Url(except: '')]
    public string $methodFilter = '';

    #[Url(except: '')]
    public string $date_from = '';

    #[Url(except: '')]
    public string $date_to = '';

    #[Url(except: '')]
    public string $search = '';

    // Create Receipt Modal
    public bool $showCreateModal = false;

    public $customer_id = '';

    public $invoice_id = '';

    public string $received_date = '';

    public string $method = 'BANK_TRANSFER';

    public string $amount = '';

    public string $reference = '';

    public string $notes = '';

    // View Receipt Modal
    public bool $showViewModal = false;

    #[Locked]
    public ?int $viewingPaymentId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', CustomerPayment::class);
        $this->received_date = now()->format('Y-m-d');
    }

    public function updated($property): void
    {
        if (in_array($property, ['methodFilter', 'date_from', 'date_to', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function updatedCustomerId(): void
    {
        $this->invoice_id = '';
        $this->amount = '';
    }

    public function updatedInvoiceId($value): void
    {
        $invoiceId = (int) $value;
        if ($invoiceId > 0) {
            $inv = SalesInvoice::find($invoiceId);
            if ($inv) {
                $this->amount = number_format((float) $inv->balance_due, 3, '.', '');
                return;
            }
        }
        $this->amount = '';
    }

    public function getCanCreateProperty(): bool
    {
        return (bool) auth()->user()?->can('create', CustomerPayment::class);
    }

    public function clearFilters(): void
    {
        $this->reset(['methodFilter', 'date_from', 'date_to', 'search']);
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', CustomerPayment::class);

        $this->resetValidation();
        $this->customer_id = '';
        $this->invoice_id = '';
        $this->received_date = now()->format('Y-m-d');
        $this->method = 'BANK_TRANSFER';
        $this->amount = '';
        $this->reference = '';
        $this->notes = '';
        $this->showCreateModal = true;
    }

    public function saveReceipt(InvoiceService $invoiceService): void
    {
        $this->authorize('create', CustomerPayment::class);

        if (! $this->showCreateModal) {
            return;
        }

        $this->validateWithToast([
            'customer_id' => ['required', 'integer', 'exists:customers,customer_id'],
            'invoice_id' => ['required', 'integer', 'exists:sales_invoices,invoice_id'],
            'received_date' => ['required', 'date'],
            'method' => ['required', 'in:CASH,CARD,BANK_TRANSFER,CHEQUE'],
            'amount' => ['required', 'numeric', 'min:0.001'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'customer_id.required' => 'Please select a customer.',
            'invoice_id.required' => 'Please select an open sales invoice.',
            'received_date.required' => 'Receipt date is required.',
            'amount.min' => 'Receipt amount must be greater than zero.',
        ]);

        try {
            $invoice = SalesInvoice::findOrFail((int) $this->invoice_id);
            if ((int) $invoice->customer_id !== (int) $this->customer_id) {
                $this->notifyError('Invalid Invoice', 'Selected invoice does not belong to the chosen customer.');
                return;
            }

            $payment = $invoiceService->recordPayment($invoice, [
                'amount' => (float) $this->amount,
                'method' => $this->method,
                'reference' => $this->reference !== '' ? $this->reference : null,
                'received_at' => $this->received_date . ' ' . now()->format('H:i:s'),
                'notes' => $this->notes !== '' ? $this->notes : null,
            ], auth()->user());

            $this->showCreateModal = false;
            $this->reset(['customer_id', 'invoice_id', 'amount', 'reference', 'notes']);
            $receiptNo = $payment->displayReceiptNo();
            $this->notifySuccess(
                'Payment Receipt Recorded',
                "Payment Receipt '{$receiptNo}' (" . number_format((float) $payment->amount, 3) . " OMR) recorded for {$invoice->invoice_no}."
            );
        } catch (\Throwable $e) {
            $this->notifyError('Receipt Failed', $e->getMessage());
        }
    }

    public function openViewModal(int $paymentId): void
    {
        $payment = CustomerPayment::findOrFail($paymentId);
        $this->authorize('view', $payment);

        $this->viewingPaymentId = $payment->payment_id;
        $this->showViewModal = true;
    }

    public function closeModals(): void
    {
        $this->showCreateModal = false;
        $this->showViewModal = false;
        $this->viewingPaymentId = null;
        $this->resetValidation();
    }

    public function render(CurrencyService $currencyService)
    {
        $this->authorize('viewAny', CustomerPayment::class);

        $receipts = CustomerPayment::with(['customer', 'invoice', 'receivedBy'])
            ->when($this->methodFilter !== '', fn ($q) => $q->where('method', $this->methodFilter))
            ->when($this->date_from !== '', fn ($q) => $q->whereDate('received_at', '>=', $this->date_from))
            ->when($this->date_to !== '', fn ($q) => $q->whereDate('received_at', '<=', $this->date_to))
            ->when($this->search !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('receipt_no', 'like', $term)
                        ->orWhere('reference', 'like', $term)
                        ->orWhereHas('customer', fn ($cq) => $cq->where('customer_name', 'like', $term)->orWhere('customer_code', 'like', $term))
                        ->orWhereHas('invoice', fn ($iq) => $iq->where('invoice_no', 'like', $term));
                });
            })
            ->orderByDesc('received_at')
            ->orderByDesc('payment_id')
            ->paginate(15);

        $customerOptions = Customer::where('is_active', true)
            ->orderBy('customer_name')
            ->get(['customer_id', 'customer_code', 'customer_name'])
            ->map(fn (Customer $c) => [
                'id' => (string) $c->customer_id,
                'label' => "{$c->customer_code} — {$c->customer_name}",
                'sublabel' => $c->customer_code,
            ])
            ->values()
            ->all();

        $openInvoices = collect();
        if ($this->showCreateModal && ! empty($this->customer_id)) {
            $openInvoices = SalesInvoice::where('customer_id', (int) $this->customer_id)
                ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
                ->whereRaw('(grand_total - amount_paid - COALESCE(credited_amount, 0)) > 0.0005')
                ->orderBy('due_date')
                ->orderBy('invoice_id')
                ->get();
        }

        $viewingPayment = $this->viewingPaymentId
            ? CustomerPayment::with(['customer', 'invoice', 'receivedBy'])->find($this->viewingPaymentId)
            : null;

        $viewingJournal = $viewingPayment
            ? JournalEntry::where('source_type', 'CUSTOMER_PAYMENT')
                ->where('source_id', $viewingPayment->payment_id)
                ->orderByDesc('journal_id')
                ->first()
            : null;

        return view('livewire.finance.payment-receipt-management', [
            'receipts' => $receipts,
            'methods' => self::METHODS,
            'customerOptions' => $customerOptions,
            'openInvoices' => $openInvoices,
            'viewingPayment' => $viewingPayment,
            'viewingJournal' => $viewingJournal,
            'baseCode' => $currencyService->getBaseCurrencyCode(),
        ])->layout('layouts.app');
    }
}
