<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\GoodsReceiptNote;
use App\Models\JournalEntry;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Services\ArLedgerService;
use App\Services\CurrencyService;
use App\Services\DocumentSequenceService;
use App\Services\ExchangeGainLossService;
use App\Services\FinancePostingService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class SupplierBillManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    // Filters
    public string $search = '';
    public string $statusFilter = '';
    public string $supplierFilter = '';
    public string $branchFilter = '';
    public string $dateFrom = '';
    public string $dateTo = '';

    // Create / Edit Modal
    public bool $showModal = false;
    public bool $isEdit = false;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public string $editingBillNo = '';

    public string $supplier_id = '';
    public string $branch_id = '';
    public string $po_id = '';
    public string $grn_id = '';
    public string $supplier_bill_ref = '';
    public string $bill_date = '';
    public string $due_date = '';
    public string $currency_code = 'OMR';
    public string $exchange_rate = '1.000000';
    public string $foreign_amount = '';
    public string $notes = '';

    // Void Bill Modal
    public bool $showVoidModal = false;

    #[Locked]
    public ?int $voidingId = null;

    public string $voidingBillNo = '';
    public string $void_reason = '';

    // Record Payment Modal
    public bool $showPayModal = false;

    #[Locked]
    public ?int $payingBillId = null;

    public string $pay_payment_date = '';
    public string $pay_method = 'CASH';
    public string $pay_foreign_amount = '';
    public string $pay_exchange_rate = '1.000000';
    public string $pay_reference = '';
    public string $pay_notes = '';

    // Void Payment Modal
    public bool $showVoidPaymentModal = false;

    #[Locked]
    public ?int $voidingPaymentId = null;

    public string $voidingPaymentNo = '';
    public string $void_payment_reason = '';

    // View Bill Modal
    public bool $showViewModal = false;

    #[Locked]
    public ?int $viewingId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', SupplierBill::class);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSupplierFilter(): void
    {
        $this->resetPage();
    }

    public function updatingBranchFilter(): void
    {
        $this->resetPage();
    }

    public function updatingDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatingDateTo(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->statusFilter = '';
        $this->supplierFilter = '';
        $this->branchFilter = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage();
    }

    public function openCreateModal(ArLedgerService $arLedgerService, CurrencyService $currencyService): void
    {
        $this->authorize('create', SupplierBill::class);

        $this->resetForm();
        $this->isEdit = false;
        $this->editingId = null;
        $this->editingBillNo = '';

        $baseCode = $currencyService->getBaseCurrencyCode();
        $this->bill_date = now()->toDateString();
        $this->due_date = $this->bill_date;
        $this->currency_code = $baseCode;
        $this->exchange_rate = '1.000000';
        $this->branch_id = $this->resolveDefaultBranchId($arLedgerService);
        $this->showModal = true;
    }

    public function openEditModal(int $billId, ArLedgerService $arLedgerService): void
    {
        $bill = SupplierBill::findOrFail($billId);
        $this->ensureBranchAccessible($arLedgerService, $bill->branch_id);

        if (! $bill->isEditable()) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: 'Only OPEN or DRAFT bills with no payments recorded can be edited.',
            );

            return;
        }

        $this->authorize('update', $bill);

        $this->resetForm();
        $this->isEdit = true;
        $this->editingId = (int) $bill->bill_id;
        $this->editingBillNo = (string) $bill->bill_no;
        $this->supplier_id = (string) $bill->supplier_id;
        $this->branch_id = (string) ($bill->branch_id ?? '');
        $this->po_id = $bill->po_id ? (string) $bill->po_id : '';
        $this->grn_id = $bill->grn_id ? (string) $bill->grn_id : '';
        $this->supplier_bill_ref = (string) $bill->supplier_bill_ref;
        $this->bill_date = $bill->bill_date ? $bill->bill_date->toDateString() : now()->toDateString();
        $this->due_date = $bill->due_date ? $bill->due_date->toDateString() : $this->bill_date;
        $this->currency_code = (string) ($bill->currency_code ?: 'OMR');
        $this->exchange_rate = number_format((float) $bill->exchange_rate, 6, '.', '');
        $this->foreign_amount = number_format((float) $bill->foreign_amount, 3, '.', '');
        $this->notes = (string) ($bill->notes ?? '');

        $this->showModal = true;
    }

    public function openViewModal(int $billId, ArLedgerService $arLedgerService): void
    {
        $bill = SupplierBill::findOrFail($billId);
        $this->ensureBranchAccessible($arLedgerService, $bill->branch_id);
        $this->authorize('view', $bill);

        $this->viewingId = (int) $bill->bill_id;
        $this->showViewModal = true;
    }

    public function closeViewModal(): void
    {
        $this->showViewModal = false;
        $this->viewingId = null;
    }

    public function openPayModal(int $billId, ArLedgerService $arLedgerService, CurrencyService $currencyService): void
    {
        $bill = SupplierBill::findOrFail($billId);
        $this->ensureBranchAccessible($arLedgerService, $bill->branch_id);
        $this->authorize('create', SupplierPayment::class);

        if ($bill->status === 'VOID') {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: "Cannot record payment for void bill {$bill->bill_no}.",
            );

            return;
        }

        if ($bill->status === 'DRAFT') {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: "Draft bill {$bill->bill_no} cannot be paid until it is open.",
            );

            return;
        }

        if (! $bill->isPayable()) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: "Supplier bill {$bill->bill_no} is already fully paid.",
            );

            return;
        }

        $this->resetPayForm();
        $this->payingBillId = (int) $bill->bill_id;
        $this->pay_payment_date = now()->toDateString();
        $this->pay_method = 'CASH';
        $this->pay_foreign_amount = number_format($bill->foreign_balance_amount, 3, '.', '');
        $this->refreshPayExchangeRate($bill, $currencyService);
        $this->showPayModal = true;
    }

    public function closePayModal(): void
    {
        $this->showPayModal = false;
        $this->resetPayForm();
    }

    public function updatedPayPaymentDate(CurrencyService $currencyService): void
    {
        $bill = $this->payingBill;
        if ($bill) {
            $this->refreshPayExchangeRate($bill, $currencyService);
        }
    }

    public function getPayingBillProperty(): ?SupplierBill
    {
        if (! $this->payingBillId) {
            return null;
        }

        return SupplierBill::with(['supplier', 'branch', 'purchaseOrder', 'goodsReceiptNote'])
            ->find($this->payingBillId);
    }

    public function getPaymentPreviewProperty(): array
    {
        $currencyService = app(CurrencyService::class);
        $baseCode = $currencyService->getBaseCurrencyCode();
        $bill = $this->payingBill;

        if (! $bill) {
            return [
                'is_foreign' => false,
                'bill_currency' => $baseCode,
                'base_code' => $baseCode,
                'bill_rate' => 1.0,
                'remaining_foreign' => 0.0,
                'remaining_base' => 0.0,
                'base_paid' => 0.0,
                'settled_base' => 0.0,
                'fx_gain_loss' => 0.0,
            ];
        }

        $billCurrency = strtoupper(trim((string) ($bill->currency_code ?: $baseCode))) ?: $baseCode;
        $isForeign = ($billCurrency !== $baseCode);
        $remainingForeign = $bill->foreign_balance_amount;
        $remainingBase = $bill->balance_amount;
        $billRate = $isForeign ? round((float) $bill->exchange_rate, 6) : 1.0;

        $payForeign = is_numeric($this->pay_foreign_amount) ? round((float) $this->pay_foreign_amount, 3) : 0.0;
        $settlementRate = $isForeign
            ? (is_numeric($this->pay_exchange_rate) ? round((float) $this->pay_exchange_rate, 6) : 0.0)
            : 1.0;

        if ($payForeign <= 0 || $settlementRate <= 0) {
            return [
                'is_foreign' => $isForeign,
                'bill_currency' => $billCurrency,
                'base_code' => $baseCode,
                'bill_rate' => $billRate,
                'remaining_foreign' => $remainingForeign,
                'remaining_base' => $remainingBase,
                'base_paid' => 0.0,
                'settled_base' => 0.0,
                'fx_gain_loss' => 0.0,
            ];
        }

        $basePaid = $isForeign ? round($payForeign * $settlementRate, 3) : $payForeign;
        $isFinal = abs($payForeign - $remainingForeign) < 0.0005;

        if ($isFinal) {
            $settledBase = $remainingBase;
        } else {
            $realized = $isForeign
                ? app(ExchangeGainLossService::class)->realized('PAYABLE', $billCurrency, $payForeign, $billRate, $settlementRate)
                : ['original_base' => $payForeign];
            $settledBase = min($remainingBase, round((float) $realized['original_base'], 3));
        }

        $fxGainLoss = round($settledBase - $basePaid, 3);
        if (abs($fxGainLoss) < 0.0005) {
            $fxGainLoss = 0.0;
        }

        return [
            'is_foreign' => $isForeign,
            'bill_currency' => $billCurrency,
            'base_code' => $baseCode,
            'bill_rate' => $billRate,
            'remaining_foreign' => $remainingForeign,
            'remaining_base' => $remainingBase,
            'base_paid' => $basePaid,
            'settled_base' => $settledBase,
            'fx_gain_loss' => $fxGainLoss,
        ];
    }

    public function getViewingBillProperty(): ?SupplierBill
    {
        if (! $this->viewingId) {
            return null;
        }

        return SupplierBill::with([
            'supplier',
            'purchaseOrder',
            'goodsReceiptNote',
            'branch',
            'creator',
            'payments.payer',
            'payments.branch',
        ])->find($this->viewingId);
    }

    public function getViewingBillJournalsProperty(): array
    {
        $bill = $this->viewingBill;
        if (! $bill) {
            return ['bill' => collect(), 'grn' => collect(), 'payments' => collect()];
        }

        $billJournals = JournalEntry::with('reversingEntry')
            ->where('source_type', 'SUPPLIER_BILL')
            ->where('source_id', $bill->bill_id)
            ->orderByDesc('journal_id')
            ->get();

        $grnJournals = $bill->grn_id
            ? JournalEntry::with('reversingEntry')
                ->where('source_type', 'GOODS_RECEIPT')
                ->where('source_id', $bill->grn_id)
                ->orderByDesc('journal_id')
                ->get()
            : collect();

        $paymentIds = $bill->payments->pluck('payment_id')->filter()->all();
        $paymentJournals = empty($paymentIds)
            ? collect()
            : JournalEntry::with('reversingEntry')
                ->where('source_type', 'SUPPLIER_PAYMENT')
                ->whereIn('source_id', $paymentIds)
                ->orderByDesc('journal_id')
                ->get()
                ->groupBy('source_id');

        return [
            'bill' => $billJournals,
            'grn' => $grnJournals,
            'payments' => $paymentJournals,
        ];
    }

    public function recordPayment(
        ArLedgerService $arLedgerService,
        CurrencyService $currencyService,
        DocumentSequenceService $sequenceService,
        ExchangeGainLossService $gainLossService,
        FinancePostingService $postingService
    ): void {
        if (! $this->payingBillId) {
            return;
        }

        $bill = SupplierBill::findOrFail($this->payingBillId);
        $this->ensureBranchAccessible($arLedgerService, $bill->branch_id);
        $this->authorize('create', SupplierPayment::class);

        if (! $bill->isPayable()) {
            $msg = $bill->status === 'VOID'
                ? "Cannot pay void supplier bill {$bill->bill_no}."
                : "Supplier bill {$bill->bill_no} has no remaining balance.";
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

            return;
        }

        $baseCode = $currencyService->getBaseCurrencyCode();
        $billCurrency = strtoupper(trim((string) ($bill->currency_code ?: $baseCode))) ?: $baseCode;
        $isForeign = ($billCurrency !== $baseCode);

        if (! $isForeign) {
            $this->pay_exchange_rate = '1.000000';
        }

        $validated = $this->validateWithToast([
            'pay_payment_date' => ['required', 'date'],
            'pay_method' => ['required', 'string', Rule::in(SupplierPayment::METHODS)],
            'pay_foreign_amount' => ['required', 'numeric', 'min:0.001'],
            'pay_exchange_rate' => $isForeign ? ['required', 'numeric', 'gt:0'] : ['nullable', 'numeric'],
            'pay_reference' => ['nullable', 'string', 'max:100'],
            'pay_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'pay_payment_date.required' => 'Payment date is required.',
            'pay_method.required' => 'Payment method is required.',
            'pay_foreign_amount.required' => 'Payment amount is required.',
            'pay_foreign_amount.min' => 'Payment amount must be at least 0.001.',
            'pay_exchange_rate.required' => 'Settlement exchange rate is required.',
            'pay_exchange_rate.gt' => 'Settlement exchange rate must be greater than 0.',
        ]);

        $payForeign = round((float) $validated['pay_foreign_amount'], 3);
        $remainingForeign = $bill->foreign_balance_amount;

        if ($payForeign > $remainingForeign + 0.0005) {
            $maxFmt = number_format($remainingForeign, 3);
            $msg = "Overpayment blocked: amount exceeds remaining bill balance ({$maxFmt} {$billCurrency}).";
            $this->addError('pay_foreign_amount', $msg);
            $this->dispatch('notify', type: 'error', title: 'Overpayment Blocked', message: $msg);

            return;
        }

        $settlementRate = $isForeign ? round((float) $validated['pay_exchange_rate'], 6) : 1.0;
        $userId = auth()->id();

        try {
            $savedPayment = DB::transaction(function () use (
                $bill,
                $billCurrency,
                $isForeign,
                $payForeign,
                $settlementRate,
                $validated,
                $arLedgerService,
                $sequenceService,
                $gainLossService,
                $userId
            ) {
                $lockedBill = SupplierBill::lockForUpdate()->findOrFail($bill->bill_id);

                if (! in_array($lockedBill->status, ['OPEN', 'PARTIALLY_PAID'], true)) {
                    throw new DomainException("Supplier bill {$lockedBill->bill_no} is {$lockedBill->status} and cannot accept payments.");
                }

                $remForeign = $lockedBill->foreign_balance_amount;
                $remBase = $lockedBill->balance_amount;

                if ($payForeign > $remForeign + 0.0005) {
                    $maxFmt = number_format($remForeign, 3);
                    throw new DomainException("Overpayment blocked: remaining balance is {$maxFmt} {$billCurrency}.");
                }

                $billRate = $isForeign ? round((float) $lockedBill->exchange_rate, 6) : 1.0;
                if ($billRate <= 0) {
                    $billRate = $settlementRate;
                }

                $basePaid = $isForeign ? round($payForeign * $settlementRate, 3) : $payForeign;
                $isFinal = abs($payForeign - $remForeign) < 0.0005;

                $debitedBase = round((float) ($lockedBill->debited_amount ?? 0), 3);
                $maxSettleableBase = max(0.0, round((float) $lockedBill->base_amount - $debitedBase, 3));

                if ($isFinal) {
                    $settledBase = $remBase;
                    $newPaidForeign = round((float) $lockedBill->foreign_amount, 3);
                    $newPaidBase = $maxSettleableBase;
                    $newStatus = 'PAID';
                } else {
                    $realized = $isForeign
                        ? $gainLossService->realized('PAYABLE', $billCurrency, $payForeign, $billRate, $settlementRate)
                        : ['original_base' => $payForeign];
                    $settledBase = min($remBase, round((float) $realized['original_base'], 3));
                    $newPaidForeign = min(
                        round((float) $lockedBill->foreign_amount, 3),
                        round((float) $lockedBill->paid_foreign_amount + $payForeign, 3)
                    );
                    $newPaidBase = min(
                        $maxSettleableBase,
                        round((float) $lockedBill->paid_amount + $settledBase, 3)
                    );
                    $newStatus = round((float) $lockedBill->base_amount - $newPaidBase - $debitedBase, 3) < 0.0005
                        ? 'PAID'
                        : 'PARTIALLY_PAID';
                }

                $fxGainLoss = round($settledBase - $basePaid, 3);
                if (abs($fxGainLoss) < 0.0005) {
                    $fxGainLoss = 0.0;
                }

                $seqBranchId = (int) ($lockedBill->branch_id ?: $this->resolveDefaultBranchId($arLedgerService));
                $paymentNo = $sequenceService->generateNumber($seqBranchId, 'SP');

                $payment = SupplierPayment::create([
                    'payment_no' => $paymentNo,
                    'bill_id' => (int) $lockedBill->bill_id,
                    'supplier_id' => (int) $lockedBill->supplier_id,
                    'branch_id' => $lockedBill->branch_id,
                    'payment_date' => $validated['pay_payment_date'],
                    'method' => $validated['pay_method'],
                    'currency_code' => $billCurrency,
                    'foreign_amount' => $payForeign,
                    'exchange_rate' => $settlementRate,
                    'base_amount' => $basePaid,
                    'settled_base_amount' => $settledBase,
                    'fx_gain_loss' => $fxGainLoss,
                    'reference' => trim((string) ($validated['pay_reference'] ?? '')) !== ''
                        ? trim((string) $validated['pay_reference'])
                        : null,
                    'notes' => trim((string) ($validated['pay_notes'] ?? '')) !== ''
                        ? trim((string) $validated['pay_notes'])
                        : null,
                    'status' => 'POSTED',
                    'paid_by' => $userId,
                ]);

                $lockedBill->update([
                    'paid_foreign_amount' => $newPaidForeign,
                    'paid_amount' => $newPaidBase,
                    'status' => $newStatus,
                ]);

                return $payment;
            });
        } catch (DomainException $e) {
            $this->addError('pay_foreign_amount', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Payment Blocked', message: $e->getMessage());

            return;
        } catch (\Throwable $e) {
            $this->notifyError('Payment Failed', 'Could not record payment: ' . $e->getMessage());

            return;
        }

        $autoPostEnabled = (bool) config('finance.auto_post', true);
        $postedJournal = $postingService->guard(
            fn () => $postingService->postSupplierPayment($savedPayment),
            [
                'event' => 'supplier_payment_created',
                'record_table' => 'supplier_payments',
                'record_id' => (int) $savedPayment->payment_id,
                'payment_no' => $savedPayment->payment_no,
                'bill_id' => (int) $savedPayment->bill_id,
            ]
        );

        $this->showPayModal = false;
        $this->resetPayForm();

        if ($autoPostEnabled && ! $postedJournal) {
            $this->dispatch(
                'notify',
                type: 'warning',
                title: 'GL Posting Failed',
                message: 'Payment saved, but GL posting failed — see Audit Trail',
            );

            return;
        }

        $this->dispatch(
            'notify',
            type: 'success',
            title: 'Payment Recorded',
            message: "Payment {$savedPayment->payment_no} recorded for {$bill->bill_no}.",
        );
    }

    public function openVoidPaymentModal(int $paymentId, ArLedgerService $arLedgerService): void
    {
        $payment = SupplierPayment::with('bill')->findOrFail($paymentId);
        $this->ensureBranchAccessible($arLedgerService, $payment->branch_id ?: $payment->bill?->branch_id);

        if ($payment->status === 'VOID') {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: "Payment {$payment->payment_no} is already void.",
            );

            return;
        }

        $this->authorize('void', $payment);

        $this->voidingPaymentId = (int) $payment->payment_id;
        $this->voidingPaymentNo = (string) $payment->payment_no;
        $this->void_payment_reason = '';
        $this->resetValidation('void_payment_reason');
        $this->showVoidPaymentModal = true;
    }

    public function closeVoidPaymentModal(): void
    {
        $this->showVoidPaymentModal = false;
        $this->voidingPaymentId = null;
        $this->voidingPaymentNo = '';
        $this->void_payment_reason = '';
        $this->resetValidation('void_payment_reason');
    }

    public function confirmVoidPayment(ArLedgerService $arLedgerService, FinancePostingService $postingService): void
    {
        if (! $this->voidingPaymentId) {
            return;
        }

        $payment = SupplierPayment::with('bill')->findOrFail($this->voidingPaymentId);
        $this->ensureBranchAccessible($arLedgerService, $payment->branch_id ?: $payment->bill?->branch_id);

        if ($payment->status === 'VOID') {
            $msg = "Payment {$payment->payment_no} is already void.";
            $this->addError('void_payment_reason', $msg);
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

            return;
        }

        $this->authorize('void', $payment);

        $validated = $this->validateWithToast([
            'void_payment_reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'void_payment_reason.required' => 'A void reason is required.',
        ]);

        $reason = trim($validated['void_payment_reason']);
        $userId = auth()->id();

        try {
            $voidedPayment = DB::transaction(function () use ($payment, $reason) {
                $freshPayment = SupplierPayment::lockForUpdate()->findOrFail($payment->payment_id);
                if ($freshPayment->status === 'VOID') {
                    throw new DomainException('This payment has already been voided.');
                }

                $freshBill = SupplierBill::lockForUpdate()->findOrFail($freshPayment->bill_id);

                $freshPayment->update([
                    'status' => 'VOID',
                    'void_reason' => $reason,
                ]);

                $newPaidForeign = max(0.0, round((float) $freshBill->paid_foreign_amount - (float) $freshPayment->foreign_amount, 3));
                $newPaidBase = max(0.0, round((float) $freshBill->paid_amount - (float) $freshPayment->settled_base_amount, 3));

                if ($newPaidForeign < 0.0005) {
                    $newPaidForeign = 0.0;
                }
                if ($newPaidBase < 0.0005) {
                    $newPaidBase = 0.0;
                }

                $debitedBase = round((float) ($freshBill->debited_amount ?? 0), 3);
                $settledBaseAfterVoid = round($newPaidBase + $debitedBase, 3);
                $newStatus = $freshBill->status;
                if ($freshBill->status !== 'VOID') {
                    if ($settledBaseAfterVoid < 0.0005 && $newPaidForeign < 0.0005) {
                        $newStatus = 'OPEN';
                    } elseif (round((float) $freshBill->base_amount - $settledBaseAfterVoid, 3) < 0.0005) {
                        $newStatus = 'PAID';
                    } else {
                        $newStatus = 'PARTIALLY_PAID';
                    }
                }

                $freshBill->update([
                    'paid_foreign_amount' => $newPaidForeign,
                    'paid_amount' => $newPaidBase,
                    'status' => $newStatus,
                ]);

                return $freshPayment->fresh();
            });
        } catch (DomainException $e) {
            $this->addError('void_payment_reason', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $e->getMessage());

            return;
        } catch (\Throwable $e) {
            $this->notifyError('Void Payment Failed', 'Could not void payment: ' . $e->getMessage());

            return;
        }

        $postingService->guard(
            fn () => $postingService->reverseSupplierPayment($voidedPayment, "Void payment {$voidedPayment->payment_no}: {$reason}", $userId),
            [
                'event' => 'supplier_payment_voided',
                'record_table' => 'supplier_payments',
                'record_id' => (int) $voidedPayment->payment_id,
                'payment_no' => $voidedPayment->payment_no,
                'bill_id' => (int) $voidedPayment->bill_id,
            ]
        );

        $this->showVoidPaymentModal = false;
        $this->voidingPaymentId = null;
        $this->voidingPaymentNo = '';
        $this->void_payment_reason = '';
        $this->resetValidation('void_payment_reason');

        $this->dispatch(
            'notify',
            type: 'success',
            title: 'Payment Voided',
            message: "Payment {$voidedPayment->payment_no} voided.",
        );
    }

    public function updatedSupplierId(CurrencyService $currencyService): void
    {
        $this->po_id = '';
        $this->grn_id = '';

        if ($this->supplier_id === '') {
            return;
        }

        $supplier = Supplier::find((int) $this->supplier_id);
        if (! $supplier) {
            return;
        }

        $baseCode = $currencyService->getBaseCurrencyCode();
        $this->currency_code = strtoupper(trim((string) ($supplier->currency_code ?: $baseCode))) ?: $baseCode;
        $this->refreshDueDateFromSupplier($supplier);
        $this->refreshExchangeRate($currencyService);
    }

    public function updatedPoId(ArLedgerService $arLedgerService, CurrencyService $currencyService): void
    {
        if ($this->po_id === '') {
            $this->grn_id = '';

            return;
        }

        $po = PurchaseOrder::with('warehouse')->find((int) $this->po_id);
        if (! $po) {
            $this->po_id = '';
            $this->grn_id = '';

            return;
        }

        if ($this->grn_id !== '') {
            $grn = GoodsReceiptNote::find((int) $this->grn_id);
            if (! $grn || (int) $grn->po_id !== (int) $po->po_id) {
                $this->grn_id = '';
            }
        }

        $poBranchId = $po->warehouse?->branch_id;
        if ($poBranchId && $this->isBranchAllowed($arLedgerService, (int) $poBranchId)) {
            $this->branch_id = (string) $poBranchId;
        }

        if (! empty($po->currency_code)) {
            $this->currency_code = strtoupper(trim((string) $po->currency_code));
            $this->refreshExchangeRate($currencyService);
        }
    }

    public function updatedGrnId(ArLedgerService $arLedgerService, CurrencyService $currencyService, FinancePostingService $postingService): void
    {
        if ($this->grn_id === '') {
            return;
        }

        $grn = GoodsReceiptNote::with(['purchaseOrder.warehouse', 'warehouse', 'items.poItem'])->find((int) $this->grn_id);
        if (! $grn) {
            $this->grn_id = '';

            return;
        }

        if ($grn->po_id) {
            $this->po_id = (string) $grn->po_id;
        }

        $grnBranchId = $grn->warehouse?->branch_id ?: $grn->purchaseOrder?->warehouse?->branch_id;
        if ($grnBranchId && $this->isBranchAllowed($arLedgerService, (int) $grnBranchId)) {
            $this->branch_id = (string) $grnBranchId;
        }

        $poCurrency = $grn->purchaseOrder?->currency_code;
        if (! empty($poCurrency)) {
            $this->currency_code = strtoupper(trim((string) $poCurrency));
            $this->refreshExchangeRate($currencyService);
        }

        if (trim($this->foreign_amount) === '') {
            try {
                $val = $postingService->resolveGrnValuation($grn);
                if ($val !== null) {
                    $this->foreign_amount = number_format((float) $val['foreignTotal'], 3, '.', '');
                }
            } catch (DomainException) {
                // Leave amount blank if FX rate is not yet maintained for the GRN date.
            }
        }
    }

    public function updatedBillDate(CurrencyService $currencyService): void
    {
        if ($this->supplier_id !== '') {
            $supplier = Supplier::find((int) $this->supplier_id);
            if ($supplier) {
                $this->refreshDueDateFromSupplier($supplier);
            }
        } elseif ($this->bill_date !== '' && ($this->due_date === '' || $this->due_date < $this->bill_date)) {
            $this->due_date = $this->bill_date;
        }

        $this->refreshExchangeRate($currencyService);
    }

    public function updatedCurrencyCode(CurrencyService $currencyService): void
    {
        $this->currency_code = strtoupper(trim($this->currency_code));
        $this->refreshExchangeRate($currencyService);
    }

    public function getBaseEquivalentProperty(): float
    {
        $foreign = is_numeric($this->foreign_amount) ? round((float) $this->foreign_amount, 3) : 0.0;
        $baseCode = app(CurrencyService::class)->getBaseCurrencyCode();
        $rate = strtoupper(trim($this->currency_code)) === $baseCode
            ? 1.0
            : (is_numeric($this->exchange_rate) ? round((float) $this->exchange_rate, 6) : 0.0);

        if ($foreign <= 0 || $rate <= 0) {
            return 0.0;
        }

        return round($foreign * $rate, 3);
    }

    public function save(
        ArLedgerService $arLedgerService,
        CurrencyService $currencyService,
        DocumentSequenceService $sequenceService,
        FinancePostingService $postingService
    ): void {
        $baseCode = $currencyService->getBaseCurrencyCode();
        $this->currency_code = strtoupper(trim($this->currency_code)) ?: $baseCode;
        if ($this->currency_code === $baseCode) {
            $this->exchange_rate = '1.000000';
        }

        $validated = $this->validateWithToast([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,supplier_id'],
            'branch_id' => ['required', 'integer', 'exists:branches,branch_id'],
            'po_id' => ['nullable', 'integer', 'exists:purchase_orders,po_id'],
            'grn_id' => ['nullable', 'integer', 'exists:goods_receipt_notes,grn_id'],
            'supplier_bill_ref' => ['required', 'string', 'max:80'],
            'bill_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:bill_date'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,currency_code'],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'foreign_amount' => ['required', 'numeric', 'min:0.001'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'supplier_id.required' => 'Please select a supplier.',
            'branch_id.required' => 'Please select a branch.',
            'supplier_bill_ref.required' => 'Please enter the supplier invoice reference.',
            'due_date.after_or_equal' => 'Due date cannot be earlier than the bill date.',
            'foreign_amount.min' => 'Amount must be at least 0.001.',
        ]);

        $supplierId = (int) $validated['supplier_id'];
        $branchId = (int) $validated['branch_id'];
        $poId = ! empty($validated['po_id']) ? (int) $validated['po_id'] : null;
        $grnId = ! empty($validated['grn_id']) ? (int) $validated['grn_id'] : null;

        $this->ensureBranchAccessible($arLedgerService, $branchId);

        if ($poId !== null) {
            $po = PurchaseOrder::find($poId);
            if (! $po || (int) $po->supplier_id !== $supplierId) {
                $msg = 'Selected PO does not belong to the chosen supplier.';
                $this->addError('po_id', $msg);
                $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

                return;
            }
        }

        if ($grnId !== null) {
            $grn = GoodsReceiptNote::with('purchaseOrder')->find($grnId);
            if (! $grn || ! $grn->purchaseOrder || (int) $grn->purchaseOrder->supplier_id !== $supplierId) {
                $msg = 'Selected GRN does not belong to the chosen supplier.';
                $this->addError('grn_id', $msg);
                $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

                return;
            }

            if ($poId !== null && (int) $grn->po_id !== $poId) {
                $msg = 'Selected GRN does not belong to the chosen Purchase Order.';
                $this->addError('grn_id', $msg);
                $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

                return;
            }

            if ($poId === null) {
                $poId = (int) $grn->po_id;
            }
        }

        $foreignAmount = round((float) $validated['foreign_amount'], 3);
        $rate = $this->currency_code === $baseCode ? 1.0 : round((float) $validated['exchange_rate'], 6);
        $baseAmount = round($foreignAmount * $rate, 3);

        if ($baseAmount < 0.001) {
            $msg = 'Converted OMR amount must be at least 0.001.';
            $this->addError('foreign_amount', $msg);
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

            return;
        }

        if ($this->isEdit && $this->editingId) {
            $existing = SupplierBill::findOrFail($this->editingId);
            $this->ensureBranchAccessible($arLedgerService, $existing->branch_id);

            if (! $existing->isEditable()) {
                $msg = 'Only OPEN bills without payments can be edited.';
                $this->addError('supplier_bill_ref', $msg);
                $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

                return;
            }

            $this->authorize('update', $existing);
        } else {
            $this->authorize('create', SupplierBill::class);
        }

        if ($grnId !== null) {
            $duplicateGrn = SupplierBill::where('grn_id', $grnId)
                ->where('status', '!=', 'VOID')
                ->when($this->isEdit && $this->editingId, fn ($q) => $q->where('bill_id', '!=', $this->editingId))
                ->exists();

            if ($duplicateGrn) {
                $msg = 'An active supplier bill already exists for this GRN.';
                $this->addError('grn_id', $msg);
                $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

                return;
            }
        }

        $isUpdating = $this->isEdit && $this->editingId !== null;
        $userId = auth()->id();

        try {
            $savedBill = DB::transaction(function () use (
                $isUpdating,
                $supplierId,
                $poId,
                $grnId,
                $branchId,
                $validated,
                $rate,
                $foreignAmount,
                $baseAmount,
                $sequenceService,
                $userId
            ) {
                if ($grnId !== null) {
                    $conflict = SupplierBill::where('grn_id', $grnId)
                        ->where('status', '!=', 'VOID')
                        ->when($isUpdating, fn ($q) => $q->where('bill_id', '!=', $this->editingId))
                        ->exists();

                    if ($conflict) {
                        throw new DomainException('An active supplier bill already exists for this GRN.');
                    }
                }

                $payload = [
                    'supplier_bill_ref' => trim($validated['supplier_bill_ref']),
                    'supplier_id' => $supplierId,
                    'po_id' => $poId,
                    'grn_id' => $grnId,
                    'branch_id' => $branchId,
                    'bill_date' => $validated['bill_date'],
                    'due_date' => $validated['due_date'],
                    'currency_code' => $this->currency_code,
                    'exchange_rate' => $rate,
                    'foreign_amount' => $foreignAmount,
                    'base_amount' => $baseAmount,
                    'notes' => $validated['notes'] !== '' ? trim((string) $validated['notes']) : null,
                ];

                if ($isUpdating) {
                    $bill = SupplierBill::findOrFail($this->editingId);
                    $bill->update($payload);

                    return $bill->fresh();
                }

                $payload['bill_no'] = $sequenceService->generateNumber($branchId, 'SB');
                $payload['paid_amount'] = 0.0;
                $payload['debited_amount'] = 0.0;
                $payload['paid_foreign_amount'] = 0.0;
                $payload['status'] = 'OPEN';
                $payload['created_by'] = $userId;

                return SupplierBill::create($payload);
            });
        } catch (DomainException $e) {
            $this->addError('grn_id', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $e->getMessage());

            return;
        } catch (\Throwable $e) {
            $this->notifyError('Save Failed', 'Could not save supplier bill: ' . $e->getMessage());

            return;
        }

        $postingService->guard(function () use ($postingService, $savedBill, $isUpdating, $userId) {
            if ($isUpdating) {
                $postingService->reverseSupplierBill($savedBill, 'Supplier bill updated', $userId);
            }

            return $postingService->postSupplierBill($savedBill);
        }, [
            'event' => $isUpdating ? 'supplier_bill_updated' : 'supplier_bill_created',
            'record_table' => 'supplier_bills',
            'record_id' => (int) $savedBill->bill_id,
            'bill_no' => $savedBill->bill_no,
        ]);

        $this->showModal = false;
        $this->resetForm();

        $this->dispatch(
            'notify',
            type: 'success',
            title: 'Operation Successful',
            message: $isUpdating
                ? "Supplier bill {$savedBill->bill_no} updated."
                : "Supplier bill {$savedBill->bill_no} created.",
        );
    }

    public function openVoidModal(int $billId, ArLedgerService $arLedgerService): void
    {
        $bill = SupplierBill::findOrFail($billId);
        $this->ensureBranchAccessible($arLedgerService, $bill->branch_id);

        if ($bill->status === 'VOID') {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: "Supplier bill {$bill->bill_no} is already void.",
            );

            return;
        }

        if ($bill->hasActivePayments() || $bill->hasActiveDebitNotes()) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: "Cannot void supplier bill {$bill->bill_no} because payments or debit notes exist.",
            );

            return;
        }

        $this->authorize('void', $bill);

        $this->voidingId = (int) $bill->bill_id;
        $this->voidingBillNo = (string) $bill->bill_no;
        $this->void_reason = '';
        $this->resetValidation('void_reason');
        $this->showVoidModal = true;
    }

    public function confirmVoid(ArLedgerService $arLedgerService, FinancePostingService $postingService): void
    {
        if (! $this->voidingId) {
            return;
        }

        $bill = SupplierBill::findOrFail($this->voidingId);
        $this->ensureBranchAccessible($arLedgerService, $bill->branch_id);

        if ($bill->hasActivePayments() || $bill->hasActiveDebitNotes()) {
            $msg = 'Cannot void a bill that already has payments or debit notes recorded.';
            $this->addError('void_reason', $msg);
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

            return;
        }

        if ($bill->status === 'VOID') {
            $msg = 'This bill is already voided.';
            $this->addError('void_reason', $msg);
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

            return;
        }

        $this->authorize('void', $bill);

        $validated = $this->validateWithToast([
            'void_reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'void_reason.required' => 'A void reason is required.',
        ]);

        $reason = trim($validated['void_reason']);
        $userId = auth()->id();

        try {
            DB::transaction(function () use ($bill, $reason) {
                $fresh = SupplierBill::lockForUpdate()->findOrFail($bill->bill_id);

                if ($fresh->status === 'VOID' || $fresh->hasActivePayments()) {
                    throw new DomainException('Supplier bill can no longer be voided.');
                }

                $fresh->update([
                    'status' => 'VOID',
                    'void_reason' => $reason,
                ]);
            });
        } catch (DomainException $e) {
            $this->addError('void_reason', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $e->getMessage());

            return;
        } catch (\Throwable $e) {
            $this->notifyError('Void Bill Failed', 'Could not void supplier bill: ' . $e->getMessage());

            return;
        }

        $voidedBill = $bill->fresh();

        $postingService->guard(
            fn () => $postingService->reverseSupplierBill($voidedBill, "Void supplier bill {$voidedBill->bill_no}: {$reason}", $userId),
            [
                'event' => 'supplier_bill_voided',
                'record_table' => 'supplier_bills',
                'record_id' => (int) $voidedBill->bill_id,
                'bill_no' => $voidedBill->bill_no,
            ]
        );

        $this->showVoidModal = false;
        $this->voidingId = null;
        $this->voidingBillNo = '';
        $this->void_reason = '';

        $this->dispatch(
            'notify',
            type: 'success',
            title: 'Bill Voided',
            message: "Supplier bill {$voidedBill->bill_no} voided.",
        );
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    public function closeVoidModal(): void
    {
        $this->showVoidModal = false;
        $this->voidingId = null;
        $this->voidingBillNo = '';
        $this->void_reason = '';
        $this->resetValidation('void_reason');
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->supplier_id = '';
        $this->branch_id = '';
        $this->po_id = '';
        $this->grn_id = '';
        $this->supplier_bill_ref = '';
        $this->bill_date = '';
        $this->due_date = '';
        $this->currency_code = 'OMR';
        $this->exchange_rate = '1.000000';
        $this->foreign_amount = '';
        $this->notes = '';
    }

    protected function resetPayForm(): void
    {
        $this->resetValidation([
            'pay_payment_date',
            'pay_method',
            'pay_foreign_amount',
            'pay_exchange_rate',
            'pay_reference',
            'pay_notes',
        ]);
        $this->payingBillId = null;
        $this->pay_payment_date = '';
        $this->pay_method = 'CASH';
        $this->pay_foreign_amount = '';
        $this->pay_exchange_rate = '1.000000';
        $this->pay_reference = '';
        $this->pay_notes = '';
    }

    protected function refreshDueDateFromSupplier(Supplier $supplier): void
    {
        if ($this->bill_date === '') {
            return;
        }

        $terms = max(0, (int) ($supplier->payment_terms_days ?? 0));
        $this->due_date = Carbon::parse($this->bill_date)->addDays($terms)->toDateString();
    }

    protected function refreshExchangeRate(CurrencyService $currencyService): void
    {
        $baseCode = $currencyService->getBaseCurrencyCode();
        $code = strtoupper(trim($this->currency_code)) ?: $baseCode;
        $date = $this->bill_date !== '' ? $this->bill_date : now()->toDateString();

        if ($code === $baseCode) {
            $this->exchange_rate = '1.000000';

            return;
        }

        try {
            $rate = $currencyService->getRate($code, $date);
            $this->exchange_rate = number_format((float) $rate, 6, '.', '');
            $this->resetErrorBag('exchange_rate');
        } catch (DomainException $e) {
            $this->exchange_rate = '';
            $this->addError('exchange_rate', $e->getMessage());
        }
    }

    protected function refreshPayExchangeRate(SupplierBill $bill, CurrencyService $currencyService): void
    {
        $baseCode = $currencyService->getBaseCurrencyCode();
        $code = strtoupper(trim((string) ($bill->currency_code ?: $baseCode))) ?: $baseCode;
        $date = $this->pay_payment_date !== '' ? $this->pay_payment_date : now()->toDateString();

        if ($code === $baseCode) {
            $this->pay_exchange_rate = '1.000000';

            return;
        }

        try {
            $rate = $currencyService->getRate($code, $date);
            $this->pay_exchange_rate = number_format((float) $rate, 6, '.', '');
            $this->resetErrorBag('pay_exchange_rate');
        } catch (DomainException $e) {
            $this->pay_exchange_rate = '';
            $this->addError('pay_exchange_rate', $e->getMessage());
        }
    }

    protected function resolveDefaultBranchId(ArLedgerService $arLedgerService): string
    {
        $user = auth()->user();
        $allowed = $arLedgerService->resolveAccessibleBranchIds($user);
        $activeBranchId = session('active_branch_id') ? (int) session('active_branch_id') : null;

        if ($activeBranchId && ($allowed === null || in_array($activeBranchId, $allowed, true))) {
            return (string) $activeBranchId;
        }

        if ($user?->default_branch_id && ($allowed === null || in_array((int) $user->default_branch_id, $allowed, true))) {
            return (string) $user->default_branch_id;
        }

        if (is_array($allowed) && ! empty($allowed)) {
            return (string) $allowed[0];
        }

        $firstBranch = Branch::where('is_active', true)->orderBy('branch_id')->first();

        return $firstBranch ? (string) $firstBranch->branch_id : '';
    }

    protected function isBranchAllowed(ArLedgerService $arLedgerService, ?int $branchId): bool
    {
        $allowed = $arLedgerService->resolveAccessibleBranchIds(auth()->user());
        if ($allowed === null) {
            return true;
        }

        return $branchId !== null && in_array((int) $branchId, $allowed, true);
    }

    protected function ensureBranchAccessible(ArLedgerService $arLedgerService, ?int $branchId): void
    {
        if (! $this->isBranchAllowed($arLedgerService, $branchId)) {
            abort(403, 'You do not have access to this branch.');
        }
    }

    public function render(ArLedgerService $arLedgerService, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', SupplierBill::class);

        $user = auth()->user();
        $isHq = $user && ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin'));

        $allowedBranchIds = $arLedgerService->resolveAccessibleBranchIds($user);
        $filteredBranchIds = $arLedgerService->resolveAccessibleBranchIds(
            $user,
            $this->branchFilter !== '' ? (int) $this->branchFilter : null
        );

        $branches = $isHq
            ? Branch::where('is_active', true)->orderBy('branch_name')->get(['branch_id', 'branch_code', 'branch_name'])
            : (empty($allowedBranchIds)
                ? collect()
                : Branch::whereIn('branch_id', $allowedBranchIds)->where('is_active', true)->orderBy('branch_name')->get(['branch_id', 'branch_code', 'branch_name']));

        $baseQuery = SupplierBill::with(['supplier', 'purchaseOrder', 'goodsReceiptNote', 'branch']);

        if ($filteredBranchIds !== null) {
            if (empty($filteredBranchIds)) {
                $baseQuery->whereRaw('1 = 0');
            } else {
                $baseQuery->whereIn('branch_id', $filteredBranchIds);
            }
        }

        if ($this->search !== '') {
            $term = '%' . trim($this->search) . '%';
            $baseQuery->where(function ($q) use ($term) {
                $q->where('bill_no', 'like', $term)
                    ->orWhere('supplier_bill_ref', 'like', $term)
                    ->orWhereHas('supplier', function ($sq) use ($term) {
                        $sq->where('supplier_name', 'like', $term)
                            ->orWhere('supplier_code', 'like', $term);
                    })
                    ->orWhereHas('purchaseOrder', fn ($pq) => $pq->where('po_number', 'like', $term))
                    ->orWhereHas('goodsReceiptNote', fn ($gq) => $gq->where('grn_number', 'like', $term));
            });
        }

        if ($this->statusFilter !== '') {
            $baseQuery->where('status', $this->statusFilter);
        }

        if ($this->supplierFilter !== '') {
            $baseQuery->where('supplier_id', (int) $this->supplierFilter);
        }

        if ($this->dateFrom !== '') {
            $baseQuery->whereDate('bill_date', '>=', $this->dateFrom);
        }

        if ($this->dateTo !== '') {
            $baseQuery->whereDate('bill_date', '<=', $this->dateTo);
        }

        $today = now()->toDateString();

        $activeMetricsQuery = (clone $baseQuery)->where('status', '!=', 'VOID');
        $totalBilledOmr = round((float) (clone $activeMetricsQuery)->sum('base_amount'), 3);
        $totalPaidOmr = round((float) (clone $activeMetricsQuery)->sum('paid_amount'), 3);
        $openBillsQuery = (clone $activeMetricsQuery)->whereIn('status', ['OPEN', 'PARTIALLY_PAID']);
        $openBalanceOmr = round((float) (clone $openBillsQuery)->selectRaw('COALESCE(SUM(base_amount - paid_amount - COALESCE(debited_amount, 0)), 0) as agg')->value('agg'), 3);
        $overdueBillsQuery = (clone $openBillsQuery)->whereDate('due_date', '<', $today);
        $overdueCount = (clone $overdueBillsQuery)->count();
        $overdueBalanceOmr = round((float) (clone $overdueBillsQuery)->selectRaw('COALESCE(SUM(base_amount - paid_amount - COALESCE(debited_amount, 0)), 0) as agg')->value('agg'), 3);

        $bills = $baseQuery
            ->orderByDesc('bill_date')
            ->orderByDesc('bill_id')
            ->paginate(15);

        $suppliers = Supplier::where('is_active', true)
            ->orderBy('supplier_name')
            ->get(['supplier_id', 'supplier_code', 'supplier_name', 'currency_code', 'payment_terms_days']);

        $currencies = Currency::where('is_active', true)
            ->orderByDesc('is_base')
            ->orderBy('currency_code')
            ->get(['currency_code', 'currency_name', 'symbol', 'is_base']);

        $poOptions = collect();
        $grnOptions = collect();

        if ($this->showModal && $this->supplier_id !== '') {
            $supplierIdInt = (int) $this->supplier_id;

            $poOptions = PurchaseOrder::with('warehouse')
                ->where('supplier_id', $supplierIdInt)
                ->when($allowedBranchIds !== null, function ($q) use ($allowedBranchIds) {
                    if (empty($allowedBranchIds)) {
                        $q->whereRaw('1 = 0');
                    } else {
                        $q->whereHas('warehouse', fn ($wq) => $wq->whereIn('branch_id', $allowedBranchIds));
                    }
                })
                ->orderByDesc('po_id')
                ->get(['po_id', 'po_number', 'currency_code', 'order_date', 'warehouse_id']);

            $takenGrnIds = SupplierBill::whereNotNull('grn_id')
                ->where('status', '!=', 'VOID')
                ->when($this->isEdit && $this->editingId, fn ($q) => $q->where('bill_id', '!=', $this->editingId))
                ->pluck('grn_id')
                ->all();

            $grnQuery = GoodsReceiptNote::with(['purchaseOrder', 'warehouse'])
                ->whereHas('purchaseOrder', fn ($pq) => $pq->where('supplier_id', $supplierIdInt))
                ->when($this->po_id !== '', fn ($gq) => $gq->where('po_id', (int) $this->po_id))
                ->when($allowedBranchIds !== null, function ($gq) use ($allowedBranchIds) {
                    if (empty($allowedBranchIds)) {
                        $gq->whereRaw('1 = 0');
                    } else {
                        $gq->whereHas('warehouse', fn ($wq) => $wq->whereIn('branch_id', $allowedBranchIds));
                    }
                });

            if (! empty($takenGrnIds)) {
                $grnQuery->whereNotIn('grn_id', $takenGrnIds);
            }

            $grnOptions = $grnQuery->orderByDesc('grn_id')->get();
        }

        $baseCurrencyCode = $currencyService->getBaseCurrencyCode();

        return view('livewire.finance.supplier-bill-management', [
            'bills' => $bills,
            'suppliers' => $suppliers,
            'branches' => $branches,
            'currencies' => $currencies,
            'poOptions' => $poOptions,
            'grnOptions' => $grnOptions,
            'isHq' => $isHq,
            'baseCurrencyCode' => $baseCurrencyCode,
            'payingBill' => $this->payingBill,
            'paymentPreview' => $this->paymentPreview,
            'viewingBill' => $this->viewingBill,
            'viewingBillJournals' => $this->viewingBillJournals,
            'metrics' => [
                'totalBilled' => $totalBilledOmr,
                'totalPaid' => $totalPaidOmr,
                'openBalance' => $openBalanceOmr,
                'overdueCount' => $overdueCount,
                'overdueBalance' => $overdueBalanceOmr,
            ],
        ])->layout('layouts.app');
    }
}
