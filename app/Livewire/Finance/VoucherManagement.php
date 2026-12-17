<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\JournalEntry;
use App\Models\SalesInvoice;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Services\AccountMappingService;
use App\Services\ApLedgerService;
use App\Services\ArLedgerService;
use App\Services\CashBankDayBookService;
use App\Services\CurrencyService;
use App\Services\FinancePostingService;
use App\Services\InvoiceService;
use App\Services\JournalService;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class VoucherManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    public const VOUCHER_TYPES = [
        'CASH_PAYMENT' => 'Cash Payment Voucher (CPV)',
        'BANK_PAYMENT' => 'Bank Payment Voucher (BPV)',
        'CASH_RECEIPT' => 'Cash Receipt Voucher (RCV)',
        'BANK_RECEIPT' => 'Bank Receipt Voucher (RCV)',
        'CONTRA' => 'Contra Voucher (CTR)',
        'PETTY_CASH' => 'Petty Cash Voucher (PCV)',
    ];

    public const PAYMENT_VOUCHER_TYPES = ['CASH_PAYMENT', 'BANK_PAYMENT', 'PETTY_CASH'];

    public const RECEIPT_VOUCHER_TYPES = ['CASH_RECEIPT', 'BANK_RECEIPT'];

    // List filters
    #[Url(except: '')]
    public string $type_filter = '';

    #[Url(except: '')]
    public string $status_filter = '';

    public string $date_from = '';

    public string $date_to = '';

    #[Url(except: '')]
    public string $search = '';

    public string $formError = '';

    // Create Voucher modal
    public bool $showModal = false;

    public string $voucher_type = 'CASH_PAYMENT';

    public string $voucher_date = '';

    public ?int $branch_id = null;

    public string $reference_no = '';

    public string $payee_name = '';

    public string $cheque_no = '';

    public string $cheque_date = '';

    public string $narration = '';

    // Optional party sub-ledger linkage
    public string $supplier_id = '';

    public string $supplier_bill_id = '';

    public string $customer_id = '';

    public string $invoice_id = '';

    // Cash/Bank offset account (Credit on payment vouchers, Debit on receipt vouchers)
    public $credit_account_id = '';

    // Contra transfer fields
    public $from_account_id = '';

    public $to_account_id = '';

    public string $contra_amount = '';

    // Repeatable lines (Debit on payments, Credit on receipts)
    public array $lines = [];

    // Cancel / Reverse modal
    public bool $showCancelModal = false;

    #[Locked]
    public ?int $cancellingJournalId = null;

    #[Locked]
    public string $cancellingVoucherNumber = '';

    public string $cancelReason = '';

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->voucher_date = now()->format('Y-m-d');
        $this->branch_id = auth()->user()?->default_branch_id ?: Branch::value('branch_id');
    }

    public function getCanCancelProperty(): bool
    {
        $user = auth()->user();

        return (bool) $user && (
            $user->hasRole('Super Admin')
            || $user->hasPermission('Finance — Core Accounting', 'APPROVE')
            || $user->hasPermission('Finance — Core Accounting', 'DELETE')
        );
    }

    public function isReceiptVoucher(): bool
    {
        return in_array($this->voucher_type, self::RECEIPT_VOUCHER_TYPES, true);
    }

    public function isPaymentVoucher(): bool
    {
        return in_array($this->voucher_type, self::PAYMENT_VOUCHER_TYPES, true);
    }

    public function isBankVoucher(): bool
    {
        return in_array($this->voucher_type, ['BANK_PAYMENT', 'BANK_RECEIPT'], true);
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedVoucherType(): void
    {
        $this->resetValidation();
        $this->formError = '';
        $this->credit_account_id = '';
        $this->from_account_id = '';
        $this->to_account_id = '';
        $this->cheque_no = '';
        $this->cheque_date = '';
        $this->supplier_id = '';
        $this->supplier_bill_id = '';
        $this->customer_id = '';
        $this->invoice_id = '';
        $this->lines = [
            ['account_id' => '', 'amount' => '', 'narration' => ''],
        ];
    }

    public function updatedSupplierId($value): void
    {
        $this->supplier_id = trim((string) $value);
        $this->supplier_bill_id = '';

        $amount = (string) ($this->lines[0]['amount'] ?? '');
        $lineNarration = (string) ($this->lines[0]['narration'] ?? '');

        if ($this->supplier_id !== '') {
            $supplier = Supplier::find((int) $this->supplier_id);
            if ($supplier) {
                $this->payee_name = $supplier->supplier_name;
            }
            $apAccount = $this->resolvePayableControlAccount(app(AccountMappingService::class));
            $this->lines = [[
                'account_id' => (string) $apAccount->account_id,
                'amount' => $amount,
                'narration' => $lineNarration,
            ]];
        } else {
            $this->lines = [[
                'account_id' => '',
                'amount' => $amount,
                'narration' => $lineNarration,
            ]];
        }
    }

    public function updatedSupplierBillId($value): void
    {
        $this->supplier_bill_id = trim((string) $value);
        if ($this->supplier_bill_id === '' || $this->supplier_id === '') {
            return;
        }

        $bill = SupplierBill::where('bill_id', (int) $this->supplier_bill_id)
            ->where('supplier_id', (int) $this->supplier_id)
            ->whereNotIn('status', ['VOID', 'DRAFT'])
            ->first();

        if ($bill) {
            $this->lines[0]['amount'] = number_format($bill->balance_amount, 3, '.', '');
            if ($this->reference_no === '') {
                $this->reference_no = (string) ($bill->supplier_bill_ref ?: $bill->bill_no);
            }
        }
    }

    public function updatedCustomerId($value): void
    {
        $this->customer_id = trim((string) $value);
        $this->invoice_id = '';

        $amount = (string) ($this->lines[0]['amount'] ?? '');
        $lineNarration = (string) ($this->lines[0]['narration'] ?? '');

        if ($this->customer_id !== '') {
            $customer = Customer::find((int) $this->customer_id);
            if ($customer) {
                $this->payee_name = $customer->customer_name;
            }
            $arAccount = $this->resolveReceivableControlAccount(app(AccountMappingService::class));
            $this->lines = [[
                'account_id' => (string) $arAccount->account_id,
                'amount' => $amount,
                'narration' => $lineNarration,
            ]];
        } else {
            $this->lines = [[
                'account_id' => '',
                'amount' => $amount,
                'narration' => $lineNarration,
            ]];
        }
    }

    public function updatedInvoiceId($value): void
    {
        $this->invoice_id = trim((string) $value);
        if ($this->invoice_id === '' || $this->customer_id === '') {
            return;
        }

        $invoice = SalesInvoice::where('invoice_id', (int) $this->invoice_id)
            ->where('customer_id', (int) $this->customer_id)
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
            ->first();

        if ($invoice) {
            $this->lines[0]['amount'] = number_format($invoice->balance_due, 3, '.', '');
            if ($this->reference_no === '') {
                $this->reference_no = (string) $invoice->invoice_no;
            }
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['type_filter', 'status_filter', 'date_from', 'date_to', 'search']);
        $this->resetPage();
    }

    public function openCreateModal(string $type = 'CASH_PAYMENT'): void
    {
        $this->authorize('create', JournalEntry::class);
        $this->resetForm($type);
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
        $this->formError = '';
    }

    public function addLine(): void
    {
        if ($this->supplier_id !== '' || $this->customer_id !== '') {
            return;
        }

        $this->lines[] = ['account_id' => '', 'amount' => '', 'narration' => ''];
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) > 1 && isset($this->lines[$index])) {
            array_splice($this->lines, $index, 1);
        }
    }

    public function saveVoucher(
        JournalService $journalService,
        CurrencyService $currencyService,
        AccountMappingService $mappingService,
        CashBankDayBookService $dayBookService,
        ApLedgerService $apLedgerService,
        FinancePostingService $postingService,
        InvoiceService $invoiceService
    ): void {
        $this->authorize('create', JournalEntry::class);
        $this->resetValidation();
        $this->formError = '';

        if (! array_key_exists($this->voucher_type, self::VOUCHER_TYPES)) {
            $msg = 'Invalid voucher type selected.';
            $this->addError('voucher_type', $msg);
            $this->notifyError('Validation Error', $msg);

            return;
        }

        $this->reference_no = trim($this->reference_no);
        $this->payee_name = trim($this->payee_name);
        $this->cheque_no = trim($this->cheque_no);
        $this->narration = trim($this->narration);
        $this->supplier_id = trim((string) $this->supplier_id);
        $this->supplier_bill_id = trim((string) $this->supplier_bill_id);
        $this->customer_id = trim((string) $this->customer_id);
        $this->invoice_id = trim((string) $this->invoice_id);

        if (! $this->isPaymentVoucher()) {
            $this->supplier_id = '';
            $this->supplier_bill_id = '';
        }
        if (! $this->isReceiptVoucher()) {
            $this->customer_id = '';
            $this->invoice_id = '';
        }

        $hasSupplier = $this->isPaymentVoucher() && $this->supplier_id !== '';
        $hasCustomer = $this->isReceiptVoucher() && $this->customer_id !== '';

        // Auto-assign AP/AR control account & party name when party selector is active
        if ($hasSupplier) {
            $supplier = Supplier::find((int) $this->supplier_id);
            if ($supplier && $this->payee_name === '') {
                $this->payee_name = $supplier->supplier_name;
            }
            $apAccount = $this->resolvePayableControlAccount($mappingService);
            $this->lines = [[
                'account_id' => (string) $apAccount->account_id,
                'amount' => $this->lines[0]['amount'] ?? '',
                'narration' => $this->lines[0]['narration'] ?? '',
            ]];
        } elseif ($hasCustomer) {
            $customer = Customer::find((int) $this->customer_id);
            if ($customer && $this->payee_name === '') {
                $this->payee_name = $customer->customer_name;
            }
            $arAccount = $this->resolveReceivableControlAccount($mappingService);
            $this->lines = [[
                'account_id' => (string) $arAccount->account_id,
                'amount' => $this->lines[0]['amount'] ?? '',
                'narration' => $this->lines[0]['narration'] ?? '',
            ]];
        }

        $rules = [
            'voucher_type' => ['required', Rule::in(array_keys(self::VOUCHER_TYPES))],
            'voucher_date' => ['required', 'date'],
            'branch_id' => ['required', 'integer', 'exists:branches,branch_id'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'narration' => ['nullable', 'string', 'max:500'],
        ];

        if ($this->voucher_type === 'CONTRA') {
            $rules['payee_name'] = ['nullable', 'string', 'max:150'];
            $rules['from_account_id'] = ['required', 'integer', 'different:to_account_id'];
            $rules['to_account_id'] = ['required', 'integer'];
            $rules['contra_amount'] = ['required', 'numeric', 'min:0.001'];
        } else {
            $rules['payee_name'] = ['required', 'string', 'max:150'];
            $rules['credit_account_id'] = ['required', 'integer'];
            $rules['lines'] = ['required', 'array', 'min:1'];
            $rules['lines.*.account_id'] = ['required', 'integer'];
            $rules['lines.*.amount'] = ['required', 'numeric', 'min:0.001'];
            $rules['lines.*.narration'] = ['nullable', 'string', 'max:255'];

            if ($this->isPaymentVoucher()) {
                $rules['supplier_id'] = ['nullable', 'integer', 'exists:suppliers,supplier_id'];
                if ($hasSupplier) {
                    $rules['supplier_bill_id'] = ['nullable', 'integer', 'exists:supplier_bills,bill_id'];
                }
            }

            if ($this->isReceiptVoucher()) {
                $rules['customer_id'] = ['nullable', 'integer', 'exists:customers,customer_id'];
                if ($hasCustomer) {
                    $rules['invoice_id'] = ['nullable', 'integer', 'exists:sales_invoices,invoice_id'];
                }
            }

            if ($this->isBankVoucher()) {
                $rules['cheque_no'] = ['nullable', 'string', 'max:50'];
                $rules['cheque_date'] = ['nullable', 'date'];
            }
        }

        $this->validateWithToast($rules, [
            'from_account_id.different' => 'From account and To account must be different.',
            'lines.*.account_id.required' => 'Account is required on every voucher line.',
            'lines.*.amount.required' => 'Amount is required on every voucher line.',
            'lines.*.amount.min' => 'Amount must be greater than 0.000.',
        ]);

        // Guard: Receivable and Payable control accounts may NOT be used without a party
        $controlIds = $this->controlAccountIds($mappingService);
        if ($this->voucher_type === 'CONTRA') {
            if (in_array((int) $this->from_account_id, $controlIds, true) || in_array((int) $this->to_account_id, $controlIds, true)) {
                $msg = 'Use Customer Receipts or Supplier Bills for party settlements.';
                $this->formError = $msg;
                $this->addError('from_account_id', $msg);
                $this->notifyError('Account Blocked', $msg);

                return;
            }
        } else {
            if (in_array((int) $this->credit_account_id, $controlIds, true)) {
                $msg = 'Use Customer Receipts or Supplier Bills for party settlements.';
                $this->formError = $msg;
                $this->addError('credit_account_id', $msg);
                $this->notifyError('Account Blocked', $msg);

                return;
            }

            if (! $hasSupplier && ! $hasCustomer) {
                foreach ($this->lines as $idx => $line) {
                    $accId = (int) ($line['account_id'] ?? 0);
                    if (in_array($accId, $controlIds, true)) {
                        $msg = 'Use Customer Receipts or Supplier Bills for party settlements.';
                        $this->formError = $msg;
                        $this->addError("lines.{$idx}.account_id", $msg);
                        $this->notifyError('Account Blocked', $msg);

                        return;
                    }
                }
            }
        }

        // Validate Cash/Bank account eligibility
        $cashAccountIds = $dayBookService->cashAccounts()->pluck('account_id')->map(fn ($id) => (int) $id)->all();
        $bankAccountIds = $dayBookService->bankAccounts()->pluck('account_id')->map(fn ($id) => (int) $id)->all();
        $cashOrBankIds = array_values(array_unique(array_merge($cashAccountIds, $bankAccountIds)));

        if ($this->isBankVoucher()) {
            if (! in_array((int) $this->credit_account_id, $bankAccountIds, true)) {
                $msg = 'Selected account is not an active bank account.';
                $this->addError('credit_account_id', $msg);
                $this->notifyError('Validation Error', $msg);

                return;
            }
        } elseif (in_array($this->voucher_type, ['CASH_PAYMENT', 'PETTY_CASH', 'CASH_RECEIPT'], true)) {
            if (! in_array((int) $this->credit_account_id, $cashAccountIds, true)) {
                $msg = 'Selected account must be an active cash account.';
                $this->addError('credit_account_id', $msg);
                $this->notifyError('Validation Error', $msg);

                return;
            }
        } elseif ($this->voucher_type === 'CONTRA') {
            if (! in_array((int) $this->from_account_id, $cashOrBankIds, true)) {
                $msg = 'From account must be an active cash or bank account.';
                $this->addError('from_account_id', $msg);
                $this->notifyError('Validation Error', $msg);

                return;
            }
            if (! in_array((int) $this->to_account_id, $cashOrBankIds, true)) {
                $msg = 'To account must be an active cash or bank account.';
                $this->addError('to_account_id', $msg);
                $this->notifyError('Validation Error', $msg);

                return;
            }
        }

        if ($this->voucher_type === 'BANK_PAYMENT' && $this->cheque_no !== '') {
            $bankAcc = BankAccount::where('gl_account_id', (int) $this->credit_account_id)->first();
            if ($bankAcc && Cheque::where('direction', 'ISSUED')
                ->where('bank_account_id', $bankAcc->bank_account_id)
                ->where('cheque_no', $this->cheque_no)
                ->exists()) {
                $msg = "Cheque number '{$this->cheque_no}' has already been issued for {$bankAcc->bank_name}.";
                $this->formError = $msg;
                $this->addError('cheque_no', $msg);
                $this->notifyError('Duplicate Cheque', $msg);

                return;
            }
        }

        $baseCode = $currencyService->getBaseCurrencyCode();

        // Path 1: Payment Voucher settling an open Supplier Bill via SupplierPayment logic
        if ($hasSupplier && $this->supplier_bill_id !== '') {
            $payAmountBase = round((float) $this->lines[0]['amount'], 3);
            $bill = SupplierBill::findOrFail((int) $this->supplier_bill_id);

            if ((int) $bill->supplier_id !== (int) $this->supplier_id) {
                $msg = 'Selected supplier bill does not belong to the chosen supplier.';
                $this->addError('supplier_bill_id', $msg);
                $this->notifyError('Validation Error', $msg);

                return;
            }

            if (! $bill->isPayable()) {
                $msg = "Supplier bill {$bill->bill_no} is {$bill->status} and cannot accept payments.";
                $this->addError('supplier_bill_id', $msg);
                $this->notifyError('Action Blocked', $msg);

                return;
            }

            $billCurrency = strtoupper(trim((string) ($bill->currency_code ?: $baseCode))) ?: $baseCode;
            $isForeign = $billCurrency !== $baseCode;
            $billRate = $isForeign ? round((float) ($bill->exchange_rate ?: $currencyService->getRate($billCurrency, $this->voucher_date)), 6) : 1.0;
            if ($billRate <= 0) {
                $billRate = 1.0;
            }
            $payForeign = $isForeign
                ? (abs($payAmountBase - $bill->balance_amount) < 0.002 ? $bill->foreign_balance_amount : round($payAmountBase / $billRate, 3))
                : $payAmountBase;

            $pmtMethod = $this->voucher_type === 'BANK_PAYMENT'
                ? ($this->cheque_no !== '' ? 'CHEQUE' : 'BANK_TRANSFER')
                : 'CASH';

            try {
                $posted = DB::transaction(function () use ($bill, $billRate, $payForeign, $pmtMethod, $apLedgerService, $postingService) {
                    $savedPayment = $apLedgerService->recordBillPayment($bill, [
                        'payment_date' => $this->voucher_date,
                        'method' => $pmtMethod,
                        'foreign_amount' => $payForeign,
                        'exchange_rate' => $billRate,
                        'reference' => $this->reference_no !== '' ? $this->reference_no : null,
                        'notes' => $this->narration !== '' ? $this->narration : null,
                    ], (int) auth()->id(), (int) $this->branch_id);

                    $entry = $postingService->postSupplierPayment($savedPayment, [
                        'source_type' => $this->voucher_type,
                        'credit_account_id' => (int) $this->credit_account_id,
                        'payee_name' => $this->payee_name,
                        'reference_no' => $this->reference_no !== '' ? $this->reference_no : $savedPayment->payment_no,
                        'cheque_no' => ($this->voucher_type === 'BANK_PAYMENT' && $this->cheque_no !== '') ? $this->cheque_no : null,
                        'cheque_date' => ($this->voucher_type === 'BANK_PAYMENT' && $this->cheque_date !== '') ? $this->cheque_date : null,
                        'narration' => $this->narration !== '' ? $this->narration : null,
                    ]);

                    if (! $entry) {
                        throw new DomainException('Could not post payment voucher journal.');
                    }

                    $this->createChequeRecordIfPresent($entry);

                    return $entry;
                });

                $this->showModal = false;
                $this->resetForm($this->voucher_type);
                $this->dispatch('notify', type: 'success', title: 'Voucher Posted', message: "Voucher {$posted->journal_number} posted successfully.");
            } catch (DomainException $e) {
                $this->formError = $e->getMessage();
                $this->addError('voucher_date', $e->getMessage());
                $this->dispatch('notify', type: 'error', title: 'Posting Rejected', message: $e->getMessage());
            } catch (\Throwable $e) {
                $this->formError = $e->getMessage();
                $this->notifyError('Posting Failed', 'Could not post voucher: ' . $e->getMessage());
            }

            return;
        }

        // Path 2: Receipt Voucher allocating to an open Sales Invoice via CustomerPayment logic
        if ($hasCustomer && $this->invoice_id !== '') {
            $receiptAmount = round((float) $this->lines[0]['amount'], 3);
            $invoice = SalesInvoice::findOrFail((int) $this->invoice_id);

            if ((int) $invoice->customer_id !== (int) $this->customer_id) {
                $msg = 'Selected sales invoice does not belong to the chosen customer.';
                $this->addError('invoice_id', $msg);
                $this->notifyError('Validation Error', $msg);

                return;
            }

            $rcpMethod = $this->voucher_type === 'BANK_RECEIPT'
                ? ($this->cheque_no !== '' ? 'CHEQUE' : 'BANK_TRANSFER')
                : 'CASH';

            try {
                $posted = DB::transaction(function () use ($invoice, $receiptAmount, $rcpMethod, $invoiceService) {
                    $payment = $invoiceService->recordPayment($invoice, [
                        'amount' => $receiptAmount,
                        'method' => $rcpMethod,
                        'reference' => $this->reference_no !== '' ? $this->reference_no : null,
                        'received_at' => $this->voucher_date,
                        'notes' => $this->narration !== '' ? $this->narration : null,
                        'strict_posting' => true,
                        'journal_options' => [
                            'source_type' => $this->voucher_type,
                            'debit_account_id' => (int) $this->credit_account_id,
                            'journal_date' => $this->voucher_date,
                            'payee_name' => $this->payee_name,
                            'reference_no' => $this->reference_no !== '' ? $this->reference_no : null,
                            'cheque_no' => ($this->voucher_type === 'BANK_RECEIPT' && $this->cheque_no !== '') ? $this->cheque_no : null,
                            'cheque_date' => ($this->voucher_type === 'BANK_RECEIPT' && $this->cheque_date !== '') ? $this->cheque_date : null,
                            'narration' => $this->narration !== '' ? $this->narration : null,
                        ],
                    ], auth()->user());

                    $entry = JournalEntry::where('source_type', $this->voucher_type)
                        ->where('source_id', (int) $payment->payment_id)
                        ->where('status', 'POSTED')
                        ->firstOrFail();

                    $this->createChequeRecordIfPresent($entry);

                    return $entry;
                });

                $this->showModal = false;
                $this->resetForm($this->voucher_type);
                $this->dispatch('notify', type: 'success', title: 'Voucher Posted', message: "Voucher {$posted->journal_number} posted successfully.");
            } catch (\Throwable $e) {
                $this->formError = $e->getMessage();
                $this->addError('voucher_date', $e->getMessage());
                $this->dispatch('notify', type: 'error', title: 'Posting Rejected', message: $e->getMessage());
            }

            return;
        }

        // Path 3: Standard Voucher or Unlinked Party (On-Account) AP / AR Voucher
        $journalLines = [];

        if ($this->voucher_type === 'CONTRA') {
            $amt = round((float) $this->contra_amount, 3);
            $lineDesc = $this->narration !== '' ? $this->narration : 'Contra fund transfer';

            $journalLines[] = [
                'account_id' => (int) $this->to_account_id,
                'currency_code' => $baseCode,
                'debit' => $amt,
                'credit' => 0.0,
                'narration' => $lineDesc,
            ];
            $journalLines[] = [
                'account_id' => (int) $this->from_account_id,
                'currency_code' => $baseCode,
                'debit' => 0.0,
                'credit' => $amt,
                'narration' => $lineDesc,
            ];
        } elseif ($this->isReceiptVoucher()) {
            $totalAmount = 0.0;
            $creditLines = [];
            foreach ($this->lines as $line) {
                $amt = round((float) $line['amount'], 3);
                $totalAmount += $amt;
                $lineNarration = trim((string) ($line['narration'] ?? ''));

                $creditLines[] = [
                    'account_id' => (int) $line['account_id'],
                    'customer_id' => $hasCustomer ? (int) $this->customer_id : null,
                    'currency_code' => $baseCode,
                    'debit' => 0.0,
                    'credit' => $amt,
                    'narration' => $lineNarration !== '' ? $lineNarration : ($this->narration ?: "Receipt from {$this->payee_name}"),
                ];
            }

            $totalAmount = round($totalAmount, 3);
            $journalLines[] = [
                'account_id' => (int) $this->credit_account_id,
                'currency_code' => $baseCode,
                'debit' => $totalAmount,
                'credit' => 0.0,
                'narration' => $this->narration ?: "Receipt from {$this->payee_name}",
            ];
            $journalLines = array_merge($journalLines, $creditLines);
        } else {
            $totalAmount = 0.0;
            foreach ($this->lines as $line) {
                $amt = round((float) $line['amount'], 3);
                $totalAmount += $amt;
                $lineNarration = trim((string) ($line['narration'] ?? ''));

                $journalLines[] = [
                    'account_id' => (int) $line['account_id'],
                    'supplier_id' => $hasSupplier ? (int) $this->supplier_id : null,
                    'currency_code' => $baseCode,
                    'debit' => $amt,
                    'credit' => 0.0,
                    'narration' => $lineNarration !== '' ? $lineNarration : ($this->narration ?: "Payment to {$this->payee_name}"),
                ];
            }

            $totalAmount = round($totalAmount, 3);
            $journalLines[] = [
                'account_id' => (int) $this->credit_account_id,
                'currency_code' => $baseCode,
                'debit' => 0.0,
                'credit' => $totalAmount,
                'narration' => $this->narration ?: "Payment to {$this->payee_name}",
            ];
        }

        $defaultNarration = $this->payee_name !== ''
            ? ($this->isReceiptVoucher() ? "Received from {$this->payee_name}" : "Paid to {$this->payee_name}")
            : self::VOUCHER_TYPES[$this->voucher_type];

        $header = [
            'journal_date' => $this->voucher_date,
            'branch_id' => (int) $this->branch_id,
            'source_type' => $this->voucher_type,
            'narration' => $this->narration !== '' ? $this->narration : $defaultNarration,
            'reference_no' => $this->reference_no !== '' ? $this->reference_no : null,
            'payee_name' => $this->payee_name !== '' ? $this->payee_name : null,
            'cheque_no' => ($this->isBankVoucher() && $this->cheque_no !== '') ? $this->cheque_no : null,
            'cheque_date' => ($this->isBankVoucher() && $this->cheque_date !== '') ? $this->cheque_date : null,
        ];

        try {
            $posted = DB::transaction(function () use ($journalService, $header, $journalLines) {
                $draft = $journalService->createDraft($header, $journalLines, auth()->id());
                $entry = $journalService->post($draft, auth()->id());

                $this->createChequeRecordIfPresent($entry);

                return $entry;
            });

            $this->showModal = false;
            $this->resetForm($this->voucher_type);
            $this->dispatch('notify', type: 'success', title: 'Voucher Posted', message: "Voucher {$posted->journal_number} posted successfully.");
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
            $this->addError('voucher_date', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Posting Rejected', message: $e->getMessage());
        } catch (\Throwable $e) {
            $this->formError = $e->getMessage();
            $this->notifyError('Posting Failed', 'Could not post voucher: ' . $e->getMessage());
        }
    }

    public function openCancelModal(int $journalId): void
    {
        abort_unless($this->canCancel, 403);
        $voucher = JournalEntry::findOrFail($journalId);

        if (! in_array($voucher->source_type, array_keys(self::VOUCHER_TYPES), true) || ! $voucher->isPosted()) {
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: 'Only posted vouchers can be cancelled.');

            return;
        }

        $this->resetValidation();
        $this->cancellingJournalId = $voucher->journal_id;
        $this->cancellingVoucherNumber = $voucher->journal_number ?: "#{$voucher->journal_id}";
        $this->cancelReason = '';
        $this->showCancelModal = true;
    }

    public function closeCancelModal(): void
    {
        $this->showCancelModal = false;
        $this->cancellingJournalId = null;
        $this->cancellingVoucherNumber = '';
        $this->cancelReason = '';
        $this->resetValidation();
    }

    public function cancelVoucher(JournalService $journalService, ApLedgerService $apLedgerService, ?int $journalId = null): void
    {
        abort_unless($this->canCancel, 403);

        $targetId = $journalId ?? $this->cancellingJournalId;
        $voucher = JournalEntry::findOrFail((int) $targetId);

        $this->cancelReason = trim($this->cancelReason);

        $this->validateWithToast([
            'cancelReason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'cancelReason.required' => 'A cancellation reason is required.',
            'cancelReason.min' => 'Cancellation reason must be at least 3 characters.',
        ]);

        try {
            $reversal = DB::transaction(function () use ($journalService, $apLedgerService, $voucher) {
                if ($voucher->source_id) {
                    if (in_array($voucher->source_type, self::PAYMENT_VOUCHER_TYPES, true)) {
                        $sp = SupplierPayment::find($voucher->source_id);
                        if ($sp && $sp->status === 'POSTED') {
                            $apLedgerService->voidBillPayment($sp, $this->cancelReason);
                        }
                    } elseif (in_array($voucher->source_type, self::RECEIPT_VOUCHER_TYPES, true)) {
                        $cp = CustomerPayment::find($voucher->source_id);
                        if ($cp) {
                            $inv = SalesInvoice::lockForUpdate()->find($cp->invoice_id);
                            if ($inv && $inv->status !== 'VOIDED') {
                                $newPaid = max(0.0, round((float) $inv->amount_paid - (float) $cp->amount, 3));
                                $settled = round($newPaid + (float) ($inv->credited_amount ?? 0), 3);
                                $inv->amount_paid = $newPaid;
                                $inv->status = $settled < 0.0005 ? 'POSTED' : ($settled >= ((float) $inv->grand_total - 0.001) ? 'PAID' : 'PARTIALLY_PAID');
                                $inv->save();
                            }
                            $cp->delete();
                        }
                    }
                }

                $rev = $journalService->reverse(
                    $voucher,
                    auth()->id(),
                    now()->format('Y-m-d'),
                    $this->cancelReason
                );

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => 'CANCEL_PAYMENT_VOUCHER',
                    'record_table' => 'journal_entries',
                    'record_id' => $voucher->journal_id,
                    'details_json' => [
                        'voucher_no' => $voucher->journal_number,
                        'reversal_no' => $rev->journal_number,
                        'reason' => $this->cancelReason,
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);

                return $rev;
            });

            $this->closeCancelModal();
            $this->dispatch('notify', type: 'success', title: 'Voucher Cancelled', message: "Voucher {$voucher->journal_number} reversed via {$reversal->journal_number}.");
        } catch (DomainException $e) {
            $this->addError('cancelReason', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Cancellation Failed', message: $e->getMessage());
        } catch (\Throwable $e) {
            $this->addError('cancelReason', $e->getMessage());
            $this->notifyError('Cancellation Failed', 'Could not cancel voucher: ' . $e->getMessage());
        }
    }

    protected function createChequeRecordIfPresent(JournalEntry $entry): void
    {
        if (! $this->isBankVoucher() || $this->cheque_no === '') {
            return;
        }

        $direction = $this->voucher_type === 'BANK_RECEIPT' ? 'RECEIVED' : 'ISSUED';
        $bankAcc = BankAccount::where('gl_account_id', (int) $this->credit_account_id)
            ->lockForUpdate()
            ->first();

        if ($direction === 'ISSUED' && $bankAcc && Cheque::where('direction', 'ISSUED')
            ->where('bank_account_id', $bankAcc->bank_account_id)
            ->where('cheque_no', $this->cheque_no)
            ->exists()) {
            throw new DomainException("Cheque number '{$this->cheque_no}' has already been issued for {$bankAcc->bank_name}.");
        }

        Cheque::create([
            'direction' => $direction,
            'cheque_no' => $this->cheque_no,
            'cheque_date' => $this->cheque_date !== '' ? $this->cheque_date : $this->voucher_date,
            'bank_account_id' => $bankAcc?->bank_account_id,
            'bank_name' => $bankAcc?->bank_name,
            'party_name' => $this->payee_name,
            'amount' => round((float) $entry->total_debit, 3),
            'status' => 'PENDING',
            'voucher_id' => $entry->journal_id,
            'created_by' => auth()->id(),
        ]);
    }

    protected function resolvePayableControlAccount(AccountMappingService $mappingService): ChartOfAccount
    {
        try {
            return $mappingService->account('PURCHASE', 'PAYABLE');
        } catch (DomainException) {
            return ChartOfAccount::where('account_code', '2110')->firstOrFail();
        }
    }

    protected function resolveReceivableControlAccount(AccountMappingService $mappingService): ChartOfAccount
    {
        try {
            return $mappingService->account('WHOLESALE', 'RECEIVABLE');
        } catch (DomainException) {
            return ChartOfAccount::where('account_code', '1130')->firstOrFail();
        }
    }

    /**
     * @return array<int, int>
     */
    protected function controlAccountIds(AccountMappingService $mappingService): array
    {
        $mapped = $mappingService->accountIdsForKeys(['RECEIVABLE', 'PAYABLE']);
        $canonical = ChartOfAccount::query()
            ->whereIn('account_code', ['1130', '2110'])
            ->pluck('account_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($mapped, $canonical)));
    }

    protected function resetForm(string $type = 'CASH_PAYMENT'): void
    {
        $this->resetValidation();
        $this->formError = '';
        $this->voucher_type = array_key_exists($type, self::VOUCHER_TYPES) ? $type : 'CASH_PAYMENT';
        $this->voucher_date = now()->format('Y-m-d');
        $this->branch_id = auth()->user()?->default_branch_id ?: Branch::value('branch_id');
        $this->reference_no = '';
        $this->payee_name = '';
        $this->cheque_no = '';
        $this->cheque_date = '';
        $this->narration = '';
        $this->supplier_id = '';
        $this->supplier_bill_id = '';
        $this->customer_id = '';
        $this->invoice_id = '';
        $this->credit_account_id = '';
        $this->from_account_id = '';
        $this->to_account_id = '';
        $this->contra_amount = '';
        $this->lines = [
            ['account_id' => '', 'amount' => '', 'narration' => ''],
        ];
    }

    public function render(
        AccountMappingService $mappingService,
        CashBankDayBookService $dayBookService,
        ApLedgerService $apLedgerService,
        ArLedgerService $arLedgerService
    ) {
        $this->authorize('viewAny', JournalEntry::class);

        $types = array_keys(self::VOUCHER_TYPES);

        $vouchers = JournalEntry::query()
            ->with(['branch:branch_id,branch_name', 'creator:user_id,full_name', 'reversingEntry'])
            ->whereIn('source_type', $types)
            ->when($this->type_filter !== '', fn ($q) => $q->where('source_type', $this->type_filter))
            ->when($this->status_filter !== '', fn ($q) => $q->where('status', $this->status_filter))
            ->when($this->date_from !== '', fn ($q) => $q->whereDate('journal_date', '>=', $this->date_from))
            ->when($this->date_to !== '', fn ($q) => $q->whereDate('journal_date', '<=', $this->date_to))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('journal_number', 'like', $term)
                        ->orWhere('payee_name', 'like', $term)
                        ->orWhere('reference_no', 'like', $term)
                        ->orWhere('cheque_no', 'like', $term)
                        ->orWhere('narration', 'like', $term);
                });
            })
            ->orderByDesc('journal_date')
            ->orderByDesc('journal_id')
            ->paginate(15);

        $controlIds = $this->controlAccountIds($mappingService);

        $postingAccountsQuery = ChartOfAccount::query()
            ->with('accountType')
            ->active()
            ->posting()
            ->when(! empty($controlIds), fn ($q) => $q->whereNotIn('account_id', $controlIds))
            ->when($this->voucher_type === 'PETTY_CASH', function ($q) {
                $q->whereHas('accountType', fn ($tq) => $tq->where('type_code', 'EXPENSE'));
            })
            ->orderBy('account_code');

        $lineAccountOptions = $postingAccountsQuery
            ->get(['account_id', 'account_code', 'account_name'])
            ->map(fn (ChartOfAccount $acc) => [
                'id' => (string) $acc->account_id,
                'label' => "{$acc->account_code} — {$acc->account_name}",
            ])
            ->values()
            ->all();

        $supplierOptions = Supplier::query()
            ->where('is_active', true)
            ->orderBy('supplier_name')
            ->get(['supplier_id', 'supplier_code', 'supplier_name'])
            ->map(fn (Supplier $s) => [
                'id' => (string) $s->supplier_id,
                'label' => "{$s->supplier_code} — {$s->supplier_name}",
            ])
            ->values()
            ->all();

        $customerOptions = Customer::query()
            ->where('is_active', true)
            ->orderBy('customer_name')
            ->get(['customer_id', 'customer_code', 'customer_name'])
            ->map(fn (Customer $c) => [
                'id' => (string) $c->customer_id,
                'label' => "{$c->customer_code} — {$c->customer_name}",
            ])
            ->values()
            ->all();

        $openSupplierBills = ($this->isPaymentVoucher() && $this->supplier_id !== '')
            ? $apLedgerService->outstandingBills((int) $this->supplier_id)
            : collect();

        $openCustomerInvoices = ($this->isReceiptVoucher() && $this->customer_id !== '')
            ? $arLedgerService->outstandingInvoices((int) $this->customer_id)
            : collect();

        $cashAccounts = $dayBookService->cashAccounts();

        $hasBankTableRows = BankAccount::query()->exists();
        if ($hasBankTableRows) {
            $bankAccountChoices = BankAccount::query()
                ->with('glAccount:account_id,account_code,account_name')
                ->where('is_active', true)
                ->orderBy('bank_name')
                ->get()
                ->filter(fn (BankAccount $b) => $b->glAccount !== null)
                ->map(fn (BankAccount $b) => [
                    'id' => (int) $b->gl_account_id,
                    'label' => "{$b->bank_name} ({$b->account_no}) — {$b->glAccount->account_code} {$b->glAccount->account_name}",
                ])
                ->values();
        } else {
            $bankAccountChoices = $dayBookService->bankAccounts()
                ->map(fn (ChartOfAccount $a) => [
                    'id' => (int) $a->account_id,
                    'label' => "{$a->account_code} — {$a->account_name}",
                ])
                ->values();
        }

        $cashChoices = $cashAccounts
            ->map(fn (ChartOfAccount $a) => [
                'id' => (int) $a->account_id,
                'label' => "{$a->account_code} — {$a->account_name}",
            ])
            ->values();

        $contraChoices = $cashChoices->concat($bankAccountChoices)->values();

        $branches = Branch::where('is_active', true)
            ->orderBy('branch_name')
            ->get(['branch_id', 'branch_code', 'branch_name']);

        $issuedChequesByVoucher = Cheque::with('bankAccount.chequeTemplate')
            ->where('direction', 'ISSUED')
            ->whereIn('voucher_id', $vouchers->pluck('journal_id')->all())
            ->get()
            ->keyBy('voucher_id');

        $partyControlLabel = null;
        if ($this->isPaymentVoucher() && $this->supplier_id !== '') {
            $acc = $this->resolvePayableControlAccount($mappingService);
            $partyControlLabel = "{$acc->account_code} — {$acc->account_name}";
        } elseif ($this->isReceiptVoucher() && $this->customer_id !== '') {
            $acc = $this->resolveReceivableControlAccount($mappingService);
            $partyControlLabel = "{$acc->account_code} — {$acc->account_name}";
        }

        return view('livewire.finance.voucher-management', [
            'vouchers' => $vouchers,
            'issuedChequesByVoucher' => $issuedChequesByVoucher,
            'voucherTypes' => self::VOUCHER_TYPES,
            'lineAccountOptions' => $lineAccountOptions,
            'supplierOptions' => $supplierOptions,
            'customerOptions' => $customerOptions,
            'openSupplierBills' => $openSupplierBills,
            'openCustomerInvoices' => $openCustomerInvoices,
            'partyControlLabel' => $partyControlLabel,
            'cashChoices' => $cashChoices,
            'bankAccountChoices' => $bankAccountChoices,
            'contraChoices' => $contraChoices,
            'branches' => $branches,
        ])->layout('layouts.app');
    }
}
