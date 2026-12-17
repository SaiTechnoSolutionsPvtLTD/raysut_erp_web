<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Cheque;
use App\Services\JournalService;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ChequeManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    public const TRANSITIONS = [
        'DEPOSIT' => [
            'RECEIVED' => ['PENDING' => 'DEPOSITED'],
            'ISSUED' => [],
        ],
        'CLEAR' => [
            'RECEIVED' => ['DEPOSITED' => 'CLEARED'],
            'ISSUED' => ['PENDING' => 'CLEARED'],
        ],
        'BOUNCE' => [
            'RECEIVED' => ['PENDING' => 'BOUNCED', 'DEPOSITED' => 'BOUNCED'],
            'ISSUED' => ['PENDING' => 'BOUNCED'],
        ],
        'CANCEL' => [
            'RECEIVED' => ['PENDING' => 'CANCELLED'],
            'ISSUED' => ['PENDING' => 'CANCELLED'],
        ],
    ];

    #[Url(except: '')]
    public string $filterDirection = '';

    #[Url(except: '')]
    public string $filterStatus = '';

    #[Url(except: '')]
    public string $filterBankId = '';

    #[Url(except: '')]
    public string $date_from = '';

    #[Url(except: '')]
    public string $date_to = '';

    #[Url(except: '')]
    public string $search = '';

    public string $actionError = '';

    // Create / Edit modal (RECEIVED create; PENDING edit)
    public bool $showFormModal = false;

    #[Locked]
    public ?int $editingChequeId = null;

    #[Locked]
    public string $editingDirection = 'RECEIVED';

    public string $cheque_no = '';

    public string $cheque_date = '';

    public $bank_account_id = '';

    public string $bank_name = '';

    public string $party_name = '';

    public string $amount = '';

    public string $notes = '';

    // Transition modal
    public bool $showTransitionModal = false;

    #[Locked]
    public string $transitionAction = '';

    #[Locked]
    public ?int $transitionChequeId = null;

    #[Locked]
    public string $transitionChequeNo = '';

    #[Locked]
    public string $transitionDirection = '';

    public $transition_bank_account_id = '';

    public string $transition_date = '';

    public string $transition_reason = '';

    // Pre-print warning confirmation modal
    public bool $showPrintModal = false;

    #[Locked]
    public ?int $printChequeId = null;

    #[Locked]
    public string $printChequeNo = '';

    #[Locked]
    public int $printChequeCount = 0;

    #[Locked]
    public ?int $printBankAccountId = null;

    #[Locked]
    public bool $printHasBankAccount = false;

    #[Locked]
    public bool $printHasTemplate = false;

    #[Locked]
    public bool $printHasTemplateImage = false;

    public string $printMode = 'LEAF';

    // Read-only View modal
    public bool $showViewModal = false;

    #[Locked]
    public ?int $viewChequeId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Cheque::class);
    }

    public function getCanCreateProperty(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasRole('Super Admin') || $user->hasPermission('Finance — Core Accounting', 'CREATE'));
    }

    public function getCanEditProperty(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasRole('Super Admin') || $user->hasPermission('Finance — Core Accounting', 'EDIT'));
    }

    public function getCanApproveProperty(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasRole('Super Admin') || $user->hasPermission('Finance — Core Accounting', 'APPROVE'));
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterDirection(): void
    {
        $this->resetPage();
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
    }

    public function updatingFilterBankId(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->filterDirection = '';
        $this->filterStatus = '';
        $this->filterBankId = '';
        $this->date_from = '';
        $this->date_to = '';
        $this->search = '';
        $this->actionError = '';
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', Cheque::class);
        $this->resetValidation();
        $this->actionError = '';

        $this->editingChequeId = null;
        $this->editingDirection = 'RECEIVED';
        $this->cheque_no = '';
        $this->cheque_date = now()->format('Y-m-d');
        $this->bank_account_id = '';
        $this->bank_name = '';
        $this->party_name = '';
        $this->amount = '';
        $this->notes = '';
        $this->showFormModal = true;
    }

    public function openEditModal(int $chequeId): void
    {
        $cheque = Cheque::findOrFail($chequeId);
        $this->authorize('update', $cheque);
        $this->resetValidation();
        $this->actionError = '';

        if ($cheque->status !== 'PENDING') {
            $msg = "Only PENDING cheques can be edited. Cheque {$cheque->cheque_no} is currently {$cheque->status}.";
            $this->actionError = $msg;
            $this->addError('chequeAction', $msg);

            return;
        }

        $this->editingChequeId = $cheque->cheque_id;
        $this->editingDirection = $cheque->direction;
        $this->cheque_no = $cheque->cheque_no;
        $this->cheque_date = $cheque->cheque_date?->format('Y-m-d') ?? '';
        $this->bank_account_id = $cheque->bank_account_id ? (string) $cheque->bank_account_id : '';
        $this->bank_name = (string) ($cheque->bank_name ?? '');
        $this->party_name = $cheque->party_name;
        $this->amount = number_format((float) $cheque->amount, 3, '.', '');
        $this->notes = (string) ($cheque->notes ?? '');
        $this->showFormModal = true;
    }

    public function closeFormModal(): void
    {
        $this->showFormModal = false;
        $this->editingChequeId = null;
        $this->resetValidation();
    }

    public function saveCheque(): void
    {
        $this->resetValidation();
        $this->actionError = '';

        $this->cheque_no = trim($this->cheque_no);
        $this->bank_name = trim($this->bank_name);
        $this->party_name = trim($this->party_name);
        $this->notes = trim($this->notes);

        if ($this->editingChequeId) {
            $cheque = Cheque::findOrFail($this->editingChequeId);
            $this->authorize('update', $cheque);

            if ($cheque->status !== 'PENDING') {
                $msg = "Only PENDING cheques can be edited. Cheque {$cheque->cheque_no} is currently {$cheque->status}.";
                $this->actionError = $msg;
                $this->addError('chequeAction', $msg);
                $this->notifyError('Action Blocked', $msg);

                return;
            }

            if ($cheque->direction === 'ISSUED') {
                // Keep ledger-linked amount, bank account, and cheque number immutable on posted ISSUED cheques
                $this->validateWithToast([
                    'cheque_date' => ['required', 'date'],
                    'party_name' => ['required', 'string', 'max:150'],
                    'notes' => ['nullable', 'string', 'max:1000'],
                ]);

                try {
                    DB::transaction(function () use ($cheque) {
                        $cheque->update([
                            'cheque_date' => $this->cheque_date,
                            'party_name' => $this->party_name,
                            'notes' => $this->notes !== '' ? $this->notes : null,
                        ]);

                        AuditLog::create([
                            'user_id' => auth()->id(),
                            'module_name' => 'Finance — Core Accounting',
                            'action' => 'CHEQUE_UPDATE',
                            'record_table' => 'cheques',
                            'record_id' => $cheque->cheque_id,
                            'details_json' => [
                                'cheque_no' => $cheque->cheque_no,
                                'direction' => $cheque->direction,
                                'cheque_date' => $this->cheque_date,
                                'party_name' => $this->party_name,
                            ],
                            'ip_address' => request()?->ip() ?? '127.0.0.1',
                        ]);
                    });
                } catch (\Throwable $e) {
                    $this->notifyError('Update Failed', 'Could not update cheque: ' . $e->getMessage());

                    return;
                }

                $this->closeFormModal();
                $this->dispatch('notify', type: 'success', title: 'Cheque Updated', message: "Cheque {$cheque->cheque_no} updated.");

                return;
            }
        } else {
            $this->authorize('create', Cheque::class);
        }

        $this->validateWithToast([
            'cheque_no' => ['required', 'string', 'max:50'],
            'cheque_date' => ['required', 'date'],
            'bank_account_id' => ['nullable', 'integer', 'exists:bank_accounts,bank_account_id'],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'party_name' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.001'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $bankId = $this->bank_account_id !== '' && $this->bank_account_id !== null
            ? (int) $this->bank_account_id
            : null;

        if ($bankId !== null) {
            $dup = Cheque::query()
                ->where('direction', 'RECEIVED')
                ->where('bank_account_id', $bankId)
                ->where('cheque_no', $this->cheque_no)
                ->when($this->editingChequeId, fn ($q) => $q->where('cheque_id', '!=', $this->editingChequeId))
                ->exists();

            if ($dup) {
                $msg = "Received cheque number '{$this->cheque_no}' already exists for this bank account.";
                $this->addError('cheque_no', $msg);
                $this->notifyError('Duplicate Cheque', $msg);

                return;
            }
        }

        $resolvedBankName = $this->bank_name;
        if ($resolvedBankName === '' && $bankId !== null) {
            $resolvedBankName = (string) BankAccount::where('bank_account_id', $bankId)->value('bank_name');
        }

        try {
            DB::transaction(function () use ($bankId, $resolvedBankName) {
                $payload = [
                    'cheque_no' => $this->cheque_no,
                    'cheque_date' => $this->cheque_date,
                    'bank_account_id' => $bankId,
                    'bank_name' => $resolvedBankName !== '' ? $resolvedBankName : null,
                    'party_name' => $this->party_name,
                    'amount' => round((float) $this->amount, 3),
                    'notes' => $this->notes !== '' ? $this->notes : null,
                ];

                if ($this->editingChequeId) {
                    $cheque = Cheque::findOrFail($this->editingChequeId);
                    $cheque->update($payload);
                    $action = 'CHEQUE_UPDATE';
                } else {
                    $cheque = Cheque::create(array_merge($payload, [
                        'direction' => 'RECEIVED',
                        'status' => 'PENDING',
                        'created_by' => auth()->id(),
                    ]));
                    $action = 'CHEQUE_CREATE';
                }

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => $action,
                    'record_table' => 'cheques',
                    'record_id' => $cheque->cheque_id,
                    'details_json' => [
                        'cheque_no' => $cheque->cheque_no,
                        'direction' => $cheque->direction,
                        'amount' => (float) $cheque->amount,
                        'status' => $cheque->status,
                        'party_name' => $cheque->party_name,
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            });
        } catch (\Throwable $e) {
            $this->notifyError('Save Failed', 'Could not save cheque: ' . $e->getMessage());

            return;
        }

        $this->closeFormModal();
        $this->dispatch('notify', type: 'success', title: 'Cheque Saved', message: "Cheque {$this->cheque_no} saved.");
    }

    public function openTransitionModal(int $chequeId, string $action): void
    {
        $action = strtoupper(trim($action));
        $cheque = Cheque::findOrFail($chequeId);
        $this->authorizeActionForCheque($cheque, $action);

        $this->resetValidation();
        $this->actionError = '';

        $targetStatus = $this->resolveTransitionTarget($cheque, $action);
        if ($targetStatus === null) {
            return;
        }

        $this->transitionAction = $action;
        $this->transitionChequeId = $cheque->cheque_id;
        $this->transitionChequeNo = $cheque->cheque_no;
        $this->transitionDirection = $cheque->direction;
        $this->transition_bank_account_id = $cheque->bank_account_id ? (string) $cheque->bank_account_id : '';
        $this->transition_date = now()->format('Y-m-d');
        $this->transition_reason = '';
        $this->showTransitionModal = true;
    }

    public function openSpoiledModal(int $chequeId): void
    {
        $this->openTransitionModal($chequeId, 'CANCEL');
        if ($this->showTransitionModal) {
            $this->transition_reason = 'Spoiled cheque leaf — damaged during printing';
        }
    }

    public function openPrintModal(int $chequeId): void
    {
        $cheque = Cheque::with('bankAccount.chequeTemplate')->findOrFail($chequeId);
        $this->authorize('print', $cheque);

        if ($cheque->direction !== 'ISSUED' || in_array($cheque->status, ['CANCELLED', 'BOUNCED'], true)) {
            $this->notifyError('Print Blocked', "Cheque {$cheque->cheque_no} ({$cheque->direction} / {$cheque->status}) cannot be printed.");

            return;
        }

        $this->printChequeId = $cheque->cheque_id;
        $this->printChequeNo = $cheque->cheque_no;
        $this->printChequeCount = (int) ($cheque->print_count ?? 0);
        $this->printBankAccountId = $cheque->bank_account_id;
        $this->printHasBankAccount = $cheque->bankAccount !== null;
        $this->printHasTemplate = $cheque->bankAccount?->chequeTemplate !== null;
        $this->printHasTemplateImage = ! empty($cheque->bankAccount?->chequeTemplate?->image_path);
        $this->printMode = strtoupper((string) ($cheque->bankAccount?->chequeTemplate?->default_print_mode ?? 'LEAF'));
        $this->showPrintModal = true;
    }

    public function closePrintModal(): void
    {
        $this->showPrintModal = false;
        $this->printChequeId = null;
        $this->printChequeNo = '';
        $this->printChequeCount = 0;
        $this->printBankAccountId = null;
        $this->printHasBankAccount = false;
        $this->printHasTemplate = false;
        $this->printHasTemplateImage = false;
        $this->printMode = 'LEAF';
    }

    public function openViewModal(int $chequeId): void
    {
        $cheque = Cheque::with(['bankAccount', 'voucher', 'printedBy'])->findOrFail($chequeId);
        $this->authorize('view', $cheque);

        $this->viewChequeId = $cheque->cheque_id;
        $this->showViewModal = true;
    }

    public function closeViewModal(): void
    {
        $this->showViewModal = false;
        $this->viewChequeId = null;
    }

    public function getViewChequeProperty(): ?Cheque
    {
        if (! $this->viewChequeId) {
            return null;
        }

        return Cheque::with(['bankAccount', 'voucher', 'printedBy'])->find($this->viewChequeId);
    }

    public function closeTransitionModal(): void
    {
        $this->showTransitionModal = false;
        $this->transitionAction = '';
        $this->transitionChequeId = null;
        $this->transitionChequeNo = '';
        $this->transitionDirection = '';
        $this->transition_bank_account_id = '';
        $this->transition_date = '';
        $this->transition_reason = '';
    }

    public function executeTransition(JournalService $journalService, ?int $chequeId = null, ?string $action = null): void
    {
        $targetChequeId = $chequeId ?? $this->transitionChequeId;
        $targetAction = strtoupper(trim($action ?? $this->transitionAction));

        $cheque = Cheque::with('voucher')->findOrFail((int) $targetChequeId);
        $this->authorizeActionForCheque($cheque, $targetAction);

        $this->resetValidation();
        $this->actionError = '';
        $this->transition_reason = trim($this->transition_reason);

        $nextStatus = $this->resolveTransitionTarget($cheque, $targetAction);
        if ($nextStatus === null) {
            return;
        }

        if ($targetAction === 'DEPOSIT') {
            $this->validateWithToast([
                'transition_bank_account_id' => ['required', 'integer', 'exists:bank_accounts,bank_account_id'],
                'transition_date' => ['required', 'date'],
            ], [
                'transition_bank_account_id.required' => 'Please select a bank account for deposit.',
                'transition_date.required' => 'Deposit date is required.',
            ]);

            $bankAcc = BankAccount::findOrFail((int) $this->transition_bank_account_id);
            if (! $bankAcc->is_active) {
                $msg = 'Selected bank account is inactive.';
                $this->addError('transition_bank_account_id', $msg);
                $this->notifyError('Action Blocked', $msg);

                return;
            }

            $duplicate = Cheque::query()
                ->where('direction', $cheque->direction)
                ->where('bank_account_id', $bankAcc->bank_account_id)
                ->where('cheque_no', $cheque->cheque_no)
                ->where('cheque_id', '!=', $cheque->cheque_id)
                ->exists();
            if ($duplicate) {
                $msg = "Cheque number '{$cheque->cheque_no}' is already recorded on {$bankAcc->bank_name}.";
                $this->actionError = $msg;
                $this->addError('transition_bank_account_id', $msg);
                $this->notifyError('Duplicate Cheque', $msg);

                return;
            }
        } elseif ($targetAction === 'CLEAR') {
            $this->validateWithToast([
                'transition_date' => ['required', 'date'],
            ], [
                'transition_date.required' => 'Cleared date is required.',
            ]);
        } elseif ($targetAction === 'BOUNCE') {
            $this->validateWithToast([
                'transition_date' => ['nullable', 'date'],
                'transition_reason' => ['required', 'string', 'min:3', 'max:500'],
            ], [
                'transition_reason.required' => 'A bounce reason is required.',
                'transition_reason.min' => 'Bounce reason must be at least 3 characters.',
            ]);
        } else {
            $this->validateWithToast([
                'transition_reason' => ['nullable', 'string', 'max:500'],
            ]);
        }

        $actionDate = $this->transition_date !== '' ? $this->transition_date : now()->format('Y-m-d');

        try {
            DB::transaction(function () use ($cheque, $targetAction, $nextStatus, $actionDate, $journalService) {
                $fromStatus = $cheque->status;
                $reversalId = null;

                $updates = ['status' => $nextStatus];

                if ($targetAction === 'DEPOSIT') {
                    $bankAcc = BankAccount::findOrFail((int) $this->transition_bank_account_id);
                    $updates['bank_account_id'] = $bankAcc->bank_account_id;
                    $updates['bank_name'] = $bankAcc->bank_name;
                    $updates['deposited_on'] = $actionDate;
                } elseif ($targetAction === 'CLEAR') {
                    $updates['cleared_on'] = $actionDate;
                } elseif ($targetAction === 'BOUNCE') {
                    $updates['bounced_on'] = $actionDate;
                    $updates['reason'] = $this->transition_reason;

                    if ($cheque->direction === 'ISSUED' && $cheque->voucher_id && $cheque->voucher) {
                        $rev = $journalService->reverse(
                            $cheque->voucher,
                            auth()->id(),
                            $actionDate,
                            "Bounced cheque {$cheque->cheque_no}: {$this->transition_reason}"
                        );
                        $reversalId = $rev->journal_id;
                    }
                } elseif ($targetAction === 'CANCEL') {
                    $reason = $this->transition_reason !== '' ? $this->transition_reason : 'Cheque cancelled';
                    $updates['reason'] = $reason;

                    if ($cheque->direction === 'ISSUED' && $cheque->voucher_id && $cheque->voucher) {
                        $rev = $journalService->reverse(
                            $cheque->voucher,
                            auth()->id(),
                            $actionDate,
                            "Cancelled cheque {$cheque->cheque_no}: {$reason}"
                        );
                        $reversalId = $rev->journal_id;
                    }
                }

                $cheque->update($updates);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => 'CHEQUE_' . $targetAction,
                    'record_table' => 'cheques',
                    'record_id' => $cheque->cheque_id,
                    'details_json' => [
                        'cheque_no' => $cheque->cheque_no,
                        'direction' => $cheque->direction,
                        'from_status' => $fromStatus,
                        'to_status' => $nextStatus,
                        'voucher_id' => $cheque->voucher_id,
                        'reversal_journal_id' => $reversalId,
                        'reason' => $updates['reason'] ?? null,
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            });

            $this->closeTransitionModal();
            $this->dispatch('notify', type: 'success', title: 'Cheque Updated', message: "Cheque {$cheque->cheque_no} is now {$nextStatus}.");
        } catch (DomainException $e) {
            $this->actionError = $e->getMessage();
            $this->addError('chequeAction', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Action Rejected', message: $e->getMessage());
        } catch (\Throwable $e) {
            $this->actionError = $e->getMessage();
            $this->notifyError('Action Failed', 'Could not update cheque: ' . $e->getMessage());
        }
    }

    protected function authorizeActionForCheque(Cheque $cheque, string $action): void
    {
        if ($action === 'BOUNCE') {
            $this->authorize('bounce', $cheque);

            return;
        }

        $this->authorize('update', $cheque);
    }

    protected function resolveTransitionTarget(Cheque $cheque, string $action): ?string
    {
        $map = self::TRANSITIONS[$action] ?? null;
        if ($map === null) {
            $msg = "Unsupported cheque action '{$action}'.";
            $this->actionError = $msg;
            $this->addError('chequeAction', $msg);
            $this->notifyError('Invalid Action', $msg);

            return null;
        }

        $next = $map[$cheque->direction][$cheque->status] ?? null;
        if ($next === null) {
            $msg = "Cannot {$action} a {$cheque->direction} cheque in {$cheque->status} status.";
            $this->actionError = $msg;
            $this->addError('chequeAction', $msg);
            $this->dispatch('notify', type: 'error', title: 'Invalid Transition', message: $msg);

            return null;
        }

        return $next;
    }

    public function render()
    {
        $this->authorize('viewAny', Cheque::class);

        $search = trim($this->search);

        $cheques = Cheque::query()
            ->with(['bankAccount', 'voucher'])
            ->when($this->filterDirection !== '', fn ($q) => $q->where('direction', $this->filterDirection))
            ->when($this->filterStatus !== '', fn ($q) => $q->where('status', $this->filterStatus))
            ->when($this->filterBankId !== '', fn ($q) => $q->where('bank_account_id', (int) $this->filterBankId))
            ->when($this->date_from !== '', fn ($q) => $q->whereDate('cheque_date', '>=', $this->date_from))
            ->when($this->date_to !== '', fn ($q) => $q->whereDate('cheque_date', '<=', $this->date_to))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->where('cheque_no', 'like', "%{$search}%")
                        ->orWhere('party_name', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('cheque_date')
            ->orderByDesc('cheque_id')
            ->paginate(20);

        $bankAccounts = BankAccount::active()->orderBy('bank_name')->get();

        return view('livewire.finance.cheque-management', [
            'cheques' => $cheques,
            'bankAccounts' => $bankAccounts,
        ])->layout('layouts.app');
    }
}
