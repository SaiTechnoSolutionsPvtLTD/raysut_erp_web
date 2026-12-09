<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Cheque;
use App\Models\JournalEntry;
use App\Services\AccountMappingService;
use App\Services\CashBankDayBookService;
use App\Services\CurrencyService;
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
        'CONTRA' => 'Contra Voucher (CTR)',
        'PETTY_CASH' => 'Petty Cash Voucher (PCV)',
    ];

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

    // Credit / Source account for CASH_PAYMENT, BANK_PAYMENT, PETTY_CASH
    public $credit_account_id = '';

    // Contra transfer fields
    public $from_account_id = '';

    public $to_account_id = '';

    public string $contra_amount = '';

    // Repeatable debit lines for CASH_PAYMENT, BANK_PAYMENT, PETTY_CASH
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
        CashBankDayBookService $dayBookService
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

            if ($this->voucher_type === 'BANK_PAYMENT') {
                $rules['cheque_no'] = ['nullable', 'string', 'max:50'];
                $rules['cheque_date'] = ['nullable', 'date'];
            }
        }

        $this->validateWithToast($rules, [
            'from_account_id.different' => 'From account and To account must be different.',
            'lines.*.account_id.required' => 'Account is required on every payment line.',
            'lines.*.amount.required' => 'Amount is required on every payment line.',
            'lines.*.amount.min' => 'Amount must be greater than 0.000.',
        ]);

        // Guard: Receivable and Payable control accounts may NOT be used on payment vouchers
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

        // Validate Cash/Bank account eligibility
        $cashAccountIds = $dayBookService->cashAccounts()->pluck('account_id')->map(fn ($id) => (int) $id)->all();
        $bankAccountIds = $dayBookService->bankAccounts()->pluck('account_id')->map(fn ($id) => (int) $id)->all();
        $cashOrBankIds = array_values(array_unique(array_merge($cashAccountIds, $bankAccountIds)));

        if ($this->voucher_type === 'BANK_PAYMENT') {
            if (! in_array((int) $this->credit_account_id, $bankAccountIds, true)) {
                $msg = 'Selected account is not an active bank account.';
                $this->addError('credit_account_id', $msg);
                $this->notifyError('Validation Error', $msg);

                return;
            }
        } elseif (in_array($this->voucher_type, ['CASH_PAYMENT', 'PETTY_CASH'], true)) {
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

        $baseCode = $currencyService->getBaseCurrencyCode();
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
        } else {
            $totalAmount = 0.0;
            foreach ($this->lines as $line) {
                $amt = round((float) $line['amount'], 3);
                $totalAmount += $amt;
                $lineNarration = trim((string) ($line['narration'] ?? ''));

                $journalLines[] = [
                    'account_id' => (int) $line['account_id'],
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

        $header = [
            'journal_date' => $this->voucher_date,
            'branch_id' => (int) $this->branch_id,
            'source_type' => $this->voucher_type,
            'narration' => $this->narration !== '' ? $this->narration : ($this->payee_name !== '' ? "Paid to {$this->payee_name}" : self::VOUCHER_TYPES[$this->voucher_type]),
            'reference_no' => $this->reference_no !== '' ? $this->reference_no : null,
            'payee_name' => $this->payee_name !== '' ? $this->payee_name : null,
            'cheque_no' => ($this->voucher_type === 'BANK_PAYMENT' && $this->cheque_no !== '') ? $this->cheque_no : null,
            'cheque_date' => ($this->voucher_type === 'BANK_PAYMENT' && $this->cheque_date !== '') ? $this->cheque_date : null,
        ];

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

        try {
            $posted = DB::transaction(function () use ($journalService, $header, $journalLines) {
                $draft = $journalService->createDraft($header, $journalLines, auth()->id());
                $entry = $journalService->post($draft, auth()->id());

                if ($this->voucher_type === 'BANK_PAYMENT' && $this->cheque_no !== '') {
                    $bankAcc = BankAccount::where('gl_account_id', (int) $this->credit_account_id)
                        ->lockForUpdate()
                        ->first();

                    if ($bankAcc && Cheque::where('direction', 'ISSUED')
                        ->where('bank_account_id', $bankAcc->bank_account_id)
                        ->where('cheque_no', $this->cheque_no)
                        ->exists()) {
                        throw new DomainException("Cheque number '{$this->cheque_no}' has already been issued for {$bankAcc->bank_name}.");
                    }

                    Cheque::create([
                        'direction' => 'ISSUED',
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
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: 'Only posted payment/contra vouchers can be cancelled.');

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

    public function cancelVoucher(JournalService $journalService, ?int $journalId = null): void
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
            $reversal = DB::transaction(function () use ($journalService, $voucher) {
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
        $this->credit_account_id = '';
        $this->from_account_id = '';
        $this->to_account_id = '';
        $this->contra_amount = '';
        $this->lines = [
            ['account_id' => '', 'amount' => '', 'narration' => ''],
        ];
    }

    public function render(AccountMappingService $mappingService, CashBankDayBookService $dayBookService)
    {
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

        return view('livewire.finance.voucher-management', [
            'vouchers' => $vouchers,
            'voucherTypes' => self::VOUCHER_TYPES,
            'lineAccountOptions' => $lineAccountOptions,
            'cashChoices' => $cashChoices,
            'bankAccountChoices' => $bankAccountChoices,
            'contraChoices' => $contraChoices,
            'branches' => $branches,
        ])->layout('layouts.app');
    }
}
