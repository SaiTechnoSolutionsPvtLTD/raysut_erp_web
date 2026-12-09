<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\BankReconciliation as BankReconciliationModel;
use App\Models\BankReconciliationItem;
use App\Models\Cheque;
use App\Models\JournalLine;
use App\Services\BankReconciliationService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class BankReconciliation extends Component
{
    use AuthorizesRequests, HasFinanceNotifications;

    public $bank_account_id = '';

    public string $statement_date = '';

    public string $statement_balance = '0.000';

    public string $notes = '';

    /** @var array<int, int|string> */
    public array $selectedLineIds = [];

    #[Locked]
    public ?int $activeReconciliationId = null;

    #[Locked]
    public ?int $lastFinalisedId = null;

    public string $formError = '';

    public bool $showNewModal = false;

    public string $new_bank_account_id = '';

    public string $new_statement_date = '';

    public string $new_statement_balance = '0.000';

    public string $new_notes = '';

    // Delete draft confirmation modal state
    public bool $showDeleteDraftModal = false;

    #[Locked]
    public ?int $deletingDraftId = null;

    #[Locked]
    public string $deletingDraftLabel = '';

    public function mount(): void
    {
        $this->authorize('viewAny', BankReconciliationModel::class);

        $this->statement_date = now()->format('Y-m-d');
        $firstBank = BankAccount::active()->orderBy('bank_name')->first();
        if ($firstBank) {
            $this->bank_account_id = (string) $firstBank->bank_account_id;
        }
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

    public function updatedBankAccountId(): void
    {
        $this->selectedLineIds = [];
        $this->activeReconciliationId = null;
        $this->formError = '';
        $this->resetValidation();
    }

    public function startNew(): void
    {
        $this->authorize('create', BankReconciliationModel::class);

        $defaultBankId = (string) $this->bank_account_id;
        if ($defaultBankId === '') {
            $firstBank = BankAccount::active()->orderBy('bank_name')->first();
            $defaultBankId = $firstBank ? (string) $firstBank->bank_account_id : '';
        }

        $this->new_bank_account_id = $defaultBankId;
        $this->new_statement_date = now()->format('Y-m-d');
        $this->new_statement_balance = '0.000';
        $this->new_notes = '';
        $this->resetValidation();
        $this->showNewModal = true;
    }

    public function closeNewModal(): void
    {
        $this->showNewModal = false;
        $this->resetValidation();
    }

    public function confirmStartNew(): void
    {
        $this->authorize('create', BankReconciliationModel::class);

        $this->validateWithToast([
            'new_bank_account_id' => ['required', 'integer', 'exists:bank_accounts,bank_account_id'],
            'new_statement_date' => ['required', 'date'],
            'new_statement_balance' => ['required', 'numeric'],
            'new_notes' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'new_bank_account_id' => 'bank account',
            'new_statement_date' => 'statement date',
            'new_statement_balance' => 'closing balance',
            'new_notes' => 'reference note',
        ]);

        $this->activeReconciliationId = null;
        $this->selectedLineIds = [];
        $this->bank_account_id = (string) $this->new_bank_account_id;
        $this->statement_date = Carbon::parse($this->new_statement_date)->toDateString();
        $this->statement_balance = number_format((float) $this->new_statement_balance, 3, '.', '');
        $this->notes = trim($this->new_notes);
        $this->formError = '';
        $this->showNewModal = false;
        $this->resetValidation();

        $bankName = BankAccount::find((int) $this->bank_account_id)?->bank_name ?? 'bank account';
        $this->dispatch('reconciliation-started');
        $this->dispatch('notify', type: 'success', title: 'Reconciliation Ready', message: "Loaded {$bankName} entries up to {$this->statement_date}.");
    }

    public function loadDraft(int $reconciliationId): void
    {
        $this->authorize('viewAny', BankReconciliationModel::class);
        $rec = BankReconciliationModel::with('items')->findOrFail($reconciliationId);

        if ($rec->isFinal()) {
            $msg = 'Finalised reconciliations cannot be edited or deleted.';
            $this->formError = $msg;
            $this->addError('reconciliation', $msg);
            $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

            return;
        }

        $this->authorize('update', $rec);
        $this->resetValidation();
        $this->formError = '';
        $this->activeReconciliationId = $rec->id;
        $this->bank_account_id = (string) $rec->bank_account_id;
        $this->statement_date = $rec->statement_date->format('Y-m-d');
        $this->statement_balance = number_format((float) $rec->statement_balance, 3, '.', '');
        $this->notes = (string) ($rec->notes ?? '');
        $this->selectedLineIds = $rec->items->pluck('journal_line_id')->map(fn ($id) => (int) $id)->all();

        $this->dispatch('notify', type: 'info', title: 'Draft Loaded', message: "Loaded draft reconciliation #{$rec->id}.");
    }

    public function confirmDeleteDraft(int $reconciliationId): void
    {
        $rec = BankReconciliationModel::with('bankAccount')->findOrFail($reconciliationId);
        if ($rec->isFinal()) {
            $msg = 'Finalised reconciliations cannot be edited or deleted.';
            $this->formError = $msg;
            $this->addError('reconciliation', $msg);
            $this->dispatch('notify', type: 'error', title: 'Delete Blocked', message: $msg);

            return;
        }

        $this->authorize('update', $rec);

        $bankName = $rec->bankAccount?->bank_name ?: 'Bank account';
        $dateLabel = $rec->statement_date ? $rec->statement_date->format('d M Y') : '';
        $this->deletingDraftId = $rec->id;
        $this->deletingDraftLabel = trim("#{$rec->id} — {$bankName} ({$dateLabel})");
        $this->showDeleteDraftModal = true;
    }

    public function closeDeleteDraftModal(): void
    {
        $this->showDeleteDraftModal = false;
        $this->deletingDraftId = null;
        $this->deletingDraftLabel = '';
    }

    public function executeDeleteDraft(): void
    {
        if (! $this->deletingDraftId) {
            return;
        }

        $id = $this->deletingDraftId;
        $this->closeDeleteDraftModal();
        $this->deleteReconciliation($id);
    }

    public function deleteReconciliation(int $reconciliationId): void
    {
        $rec = BankReconciliationModel::findOrFail($reconciliationId);
        if ($rec->isFinal()) {
            $msg = 'Finalised reconciliations cannot be edited or deleted.';
            $this->formError = $msg;
            $this->addError('reconciliation', $msg);
            $this->dispatch('notify', type: 'error', title: 'Delete Blocked', message: $msg);

            return;
        }

        $this->authorize('update', $rec);

        try {
            $rec->delete();
        } catch (\Throwable $e) {
            $this->notifyError('Delete Failed', 'Could not delete draft reconciliation: ' . $e->getMessage());

            return;
        }

        if ($this->activeReconciliationId === $reconciliationId) {
            $this->activeReconciliationId = null;
            $this->selectedLineIds = [];
        }

        $this->dispatch('notify', type: 'success', title: 'Draft Deleted', message: 'Draft bank reconciliation deleted.');
    }

    public function saveDraft(BankReconciliationService $service): void
    {
        $this->resetValidation();
        $this->formError = '';

        $existing = null;
        if ($this->activeReconciliationId) {
            $existing = BankReconciliationModel::findOrFail($this->activeReconciliationId);
            if ($existing->isFinal()) {
                $msg = 'Finalised reconciliations cannot be edited or deleted.';
                $this->formError = $msg;
                $this->addError('reconciliation', $msg);
                $this->dispatch('notify', type: 'error', title: 'Action Blocked', message: $msg);

                return;
            }
            $this->authorize('update', $existing);
        } else {
            $this->authorize('create', BankReconciliationModel::class);
        }

        $this->validateWithToast([
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,bank_account_id'],
            'statement_date' => ['required', 'date'],
            'statement_balance' => ['required', 'numeric'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $bank = BankAccount::findOrFail((int) $this->bank_account_id);
        $stmtDate = Carbon::parse($this->statement_date)->toDateString();
        $stmtBal = round((float) $this->statement_balance, 3);
        $tickedIds = array_values(array_unique(array_map('intval', $this->selectedLineIds)));

        try {
            $saved = DB::transaction(function () use ($service, $existing, $bank, $stmtDate, $stmtBal, $tickedIds) {
                $snapshot = $service->computeSnapshot($bank, $stmtDate, $stmtBal, $tickedIds);
                $validIds = $snapshot['unreconciled_lines']->pluck('journal_line_id')->map(fn ($id) => (int) $id)->all();
                $cleanTicked = array_values(array_intersect($tickedIds, $validIds));

                // Recompute cleanly with validated line IDs
                if (count($cleanTicked) !== count($tickedIds)) {
                    throw new DomainException('One or more selected lines are already finalised or outside the statement date.');
                }

                $payload = [
                    'bank_account_id' => $bank->bank_account_id,
                    'statement_date' => $stmtDate,
                    'statement_balance' => $snapshot['statement_balance'],
                    'book_balance' => $snapshot['book_balance'],
                    'cleared_balance' => $snapshot['cleared_balance'],
                    'difference' => $snapshot['difference'],
                    'status' => 'DRAFT',
                    'notes' => trim($this->notes) !== '' ? trim($this->notes) : null,
                ];

                if ($existing) {
                    $rec = BankReconciliationModel::lockForUpdate()->findOrFail($existing->id);
                    if ($rec->isFinal()) {
                        throw new DomainException('Finalised reconciliations cannot be edited or deleted.');
                    }
                    $rec->update($payload);
                    $rec->items()->delete();
                } else {
                    $rec = BankReconciliationModel::create(array_merge($payload, [
                        'created_by' => auth()->id(),
                    ]));
                }

                $clearedById = $snapshot['cleared_lines']->keyBy('journal_line_id');
                foreach ($cleanTicked as $lineId) {
                    $row = $clearedById->get($lineId);
                    BankReconciliationItem::create([
                        'reconciliation_id' => $rec->id,
                        'journal_line_id' => $lineId,
                        'finalised_journal_line_id' => null,
                        'amount' => $row ? (float) $row['signed_amount'] : 0.0,
                    ]);
                }

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => 'SAVE_BANK_RECONCILIATION_DRAFT',
                    'record_table' => 'bank_reconciliations',
                    'record_id' => $rec->id,
                    'details_json' => [
                        'bank_account_id' => $bank->bank_account_id,
                        'statement_date' => $stmtDate,
                        'statement_balance' => $snapshot['statement_balance'],
                        'cleared_balance' => $snapshot['cleared_balance'],
                        'difference' => $snapshot['difference'],
                        'item_count' => count($cleanTicked),
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);

                return $rec;
            });

            $this->activeReconciliationId = $saved->id;
            $this->dispatch('notify', type: 'success', title: 'Draft Saved', message: "Bank reconciliation draft #{$saved->id} saved.");
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
            $this->addError('reconciliation', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Draft Not Saved', message: $e->getMessage());
        } catch (\Throwable $e) {
            $this->formError = $e->getMessage();
            $this->notifyError('Draft Not Saved', 'Could not save draft reconciliation: ' . $e->getMessage());
        }
    }

    public function finalise(BankReconciliationService $service): void
    {
        $this->authorize('finalise', BankReconciliationModel::class);
        $this->resetValidation();
        $this->formError = '';

        $this->validateWithToast([
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,bank_account_id'],
            'statement_date' => ['required', 'date'],
            'statement_balance' => ['required', 'numeric'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $bank = BankAccount::findOrFail((int) $this->bank_account_id);
        $stmtDate = Carbon::parse($this->statement_date)->toDateString();
        $stmtBal = round((float) $this->statement_balance, 3);
        $tickedIds = array_values(array_unique(array_map('intval', $this->selectedLineIds)));

        try {
            $finalised = DB::transaction(function () use ($service, $bank, $stmtDate, $stmtBal, $tickedIds) {
                $existing = null;
                if ($this->activeReconciliationId) {
                    $existing = BankReconciliationModel::lockForUpdate()->findOrFail($this->activeReconciliationId);
                    if ($existing->isFinal()) {
                        throw new DomainException('Finalised reconciliations cannot be edited or deleted.');
                    }
                }

                // Ensure no ticked line is already in a FINAL reconciliation
                if (! empty($tickedIds)) {
                    $alreadyFinal = BankReconciliationItem::query()
                        ->whereIn('journal_line_id', $tickedIds)
                        ->where(function ($q) {
                            $q->whereNotNull('finalised_journal_line_id')
                                ->orWhereHas('reconciliation', fn ($rq) => $rq->where('status', 'FINAL'));
                        })
                        ->exists();

                    if ($alreadyFinal) {
                        throw new DomainException('One or more selected lines have already been finalised in another reconciliation.');
                    }
                }

                $snapshot = $service->computeSnapshot($bank, $stmtDate, $stmtBal, $tickedIds);
                $validIds = $snapshot['unreconciled_lines']->pluck('journal_line_id')->map(fn ($id) => (int) $id)->all();
                if (count(array_diff($tickedIds, $validIds)) > 0) {
                    throw new DomainException('One or more selected lines are no longer eligible for this bank account or date.');
                }

                if (! $snapshot['is_balanced']) {
                    $diffFmt = number_format((float) $snapshot['difference'], 3);
                    throw new DomainException("Cannot finalise bank reconciliation: Difference is {$diffFmt} OMR. It must be 0.000 OMR.");
                }

                $payload = [
                    'bank_account_id' => $bank->bank_account_id,
                    'statement_date' => $stmtDate,
                    'statement_balance' => $snapshot['statement_balance'],
                    'book_balance' => $snapshot['book_balance'],
                    'cleared_balance' => $snapshot['cleared_balance'],
                    'difference' => 0.000,
                    'status' => 'FINAL',
                    'notes' => trim($this->notes) !== '' ? trim($this->notes) : null,
                    'finalised_by' => auth()->id(),
                    'finalised_at' => now(),
                ];

                if ($existing) {
                    $existing->update($payload);
                    $existing->items()->delete();
                    $rec = $existing;
                } else {
                    $rec = BankReconciliationModel::create(array_merge($payload, [
                        'created_by' => auth()->id(),
                    ]));
                }

                $clearedById = $snapshot['cleared_lines']->keyBy('journal_line_id');
                foreach ($tickedIds as $lineId) {
                    $row = $clearedById->get($lineId);
                    BankReconciliationItem::create([
                        'reconciliation_id' => $rec->id,
                        'journal_line_id' => $lineId,
                        'finalised_journal_line_id' => $lineId,
                        'amount' => $row ? (float) $row['signed_amount'] : 0.0,
                    ]);
                }

                // Clear matching ISSUED PENDING cheques whose voucher's bank line is ticked
                $clearedCheques = [];
                if (! empty($tickedIds)) {
                    $tickedJournalIds = JournalLine::whereIn('journal_line_id', $tickedIds)
                        ->pluck('journal_id')
                        ->unique()
                        ->all();

                    if (! empty($tickedJournalIds)) {
                        $cheques = Cheque::query()
                            ->where('direction', 'ISSUED')
                            ->where('bank_account_id', $bank->bank_account_id)
                            ->whereIn('voucher_id', $tickedJournalIds)
                            ->where('status', 'PENDING')
                            ->lockForUpdate()
                            ->get();

                        foreach ($cheques as $cheque) {
                            $cheque->update([
                                'status' => 'CLEARED',
                                'cleared_on' => $stmtDate,
                            ]);
                            $clearedCheques[] = $cheque->cheque_no;

                            AuditLog::create([
                                'user_id' => auth()->id(),
                                'module_name' => 'Finance — Core Accounting',
                                'action' => 'CHEQUE_CLEAR',
                                'record_table' => 'cheques',
                                'record_id' => $cheque->cheque_id,
                                'details_json' => [
                                    'cheque_no' => $cheque->cheque_no,
                                    'direction' => $cheque->direction,
                                    'from_status' => 'PENDING',
                                    'to_status' => 'CLEARED',
                                    'cleared_on' => $stmtDate,
                                    'reconciliation_id' => $rec->id,
                                ],
                                'ip_address' => request()?->ip() ?? '127.0.0.1',
                            ]);
                        }
                    }
                }

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => 'FINALISE_BANK_RECONCILIATION',
                    'record_table' => 'bank_reconciliations',
                    'record_id' => $rec->id,
                    'details_json' => [
                        'bank_account_id' => $bank->bank_account_id,
                        'statement_date' => $stmtDate,
                        'statement_balance' => $snapshot['statement_balance'],
                        'book_balance' => $snapshot['book_balance'],
                        'cleared_balance' => $snapshot['cleared_balance'],
                        'item_count' => count($tickedIds),
                        'cleared_cheques' => $clearedCheques,
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);

                return $rec;
            });

            $this->lastFinalisedId = $finalised->id;
            $this->activeReconciliationId = null;
            $this->selectedLineIds = [];
            $this->dispatch('notify', type: 'success', title: 'Reconciliation Finalised', message: "Bank reconciliation #{$finalised->id} finalised.");
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
            $this->addError('reconciliation', $e->getMessage());
            $this->dispatch('notify', type: 'error', title: 'Finalise Blocked', message: $e->getMessage());
        } catch (\Throwable $e) {
            $this->formError = $e->getMessage();
            $this->notifyError('Finalise Failed', 'Could not finalise bank reconciliation: ' . $e->getMessage());
        }
    }

    public function render(BankReconciliationService $service)
    {
        $this->authorize('viewAny', BankReconciliationModel::class);

        $bankAccounts = BankAccount::active()->orderBy('bank_name')->get();
        $selectedBank = $this->bank_account_id !== ''
            ? $bankAccounts->firstWhere('bank_account_id', (int) $this->bank_account_id)
                ?? BankAccount::find((int) $this->bank_account_id)
            : null;

        $stmtDate = $this->statement_date !== '' ? $this->statement_date : now()->format('Y-m-d');
        $stmtBal = is_numeric($this->statement_balance) ? round((float) $this->statement_balance, 3) : 0.0;

        $snapshot = $selectedBank
            ? $service->computeSnapshot($selectedBank, $stmtDate, $stmtBal, $this->selectedLineIds)
            : null;

        $pastReconciliations = BankReconciliationModel::query()
            ->with(['bankAccount', 'finaliser'])
            ->when($selectedBank, fn ($q) => $q->where('bank_account_id', $selectedBank->bank_account_id))
            ->orderByDesc('statement_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('livewire.finance.bank-reconciliation', [
            'bankAccounts' => $bankAccounts,
            'selectedBank' => $selectedBank,
            'snapshot' => $snapshot,
            'pastReconciliations' => $pastReconciliations,
        ])->layout('layouts.app');
    }
}
