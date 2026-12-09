<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\JournalEntry;
use App\Services\CashBankDayBookService;
use App\Services\CurrencyService;
use App\Services\JournalService;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class JournalEntryManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    // Filters
    #[Url(except: '')]
    public string $search = '';
    public string $status_filter = '';
    public string $source_filter = '';
    public string $date_from = '';
    public string $date_to = '';

    // Create / Edit modal state
    public bool $showModal = false;
    public bool $isEdit = false;
    #[Locked]
    public ?int $journalId = null;

    public string $journal_date = '';
    public ?int $branch_id = null;
    public string $narration = '';
    public array $lines = [];

    // Delete modal state
    public bool $showDeleteModal = false;
    #[Locked]
    public ?int $journalToDeleteId = null;
    #[Locked]
    public string $journalToDeleteNumber = '';

    // Reverse modal state
    public bool $showReverseModal = false;
    #[Locked]
    public ?int $journalToReverseId = null;
    #[Locked]
    public string $journalToReverseNumber = '';
    public string $reversal_date = '';
    public string $reversal_reason = '';

    // View modal state
    public bool $showViewModal = false;
    #[Locked]
    public ?int $viewJournalId = null;

    public function mount(): void
    {
        $this->journal_date = now()->format('Y-m-d');
        $this->reversal_date = now()->format('Y-m-d');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSourceFilter(): void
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

    public function clearFilters(): void
    {
        $this->reset(['search', 'status_filter', 'source_filter', 'date_from', 'date_to']);
        $this->resetPage();
    }

    protected function baseCurrencyCode(): string
    {
        return app(CurrencyService::class)->getBaseCurrencyCode();
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', JournalEntry::class);

        $this->resetForm();
        $this->isEdit = false;
        $this->journalId = null;
        $this->journal_date = now()->format('Y-m-d');
        $this->branch_id = auth()->user()?->default_branch_id ?: Branch::value('branch_id');

        $baseCode = $this->baseCurrencyCode();

        // Initialize with two empty lines in base currency
        $this->lines = [
            ['account_id' => '', 'currency_code' => $baseCode, 'debit' => '', 'credit' => '', 'narration' => ''],
            ['account_id' => '', 'currency_code' => $baseCode, 'debit' => '', 'credit' => '', 'narration' => ''],
        ];

        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        $journal = JournalEntry::with('lines')->findOrFail($id);
        $this->authorize('update', $journal);

        if (! $journal->isDraft()) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Failed',
                message: 'Only draft journal entries can be edited.',
            );
            return;
        }

        $this->resetForm();
        $this->isEdit = true;
        $this->journalId = $journal->journal_id;
        $this->journal_date = $journal->journal_date ? $journal->journal_date->format('Y-m-d') : '';
        $this->branch_id = $journal->branch_id;
        $this->narration = $journal->narration ?? '';

        $baseCode = $this->baseCurrencyCode();

        $this->lines = $journal->lines->map(function ($l) use ($baseCode) {
            $code = strtoupper(trim((string) ($l->currency_code ?: $baseCode))) ?: $baseCode;
            $isForeign = $code !== $baseCode;
            $debitVal = $isForeign ? (float) ($l->foreign_debit ?? 0) : (float) $l->debit;
            $creditVal = $isForeign ? (float) ($l->foreign_credit ?? 0) : (float) $l->credit;

            return [
                'account_id' => $l->account_id,
                'currency_code' => $code,
                'debit' => $debitVal > 0 ? (string) $debitVal : '',
                'credit' => $creditVal > 0 ? (string) $creditVal : '',
                'narration' => $l->narration ?? '',
            ];
        })->toArray();

        if (count($this->lines) < 2) {
            $this->lines[] = ['account_id' => '', 'currency_code' => $baseCode, 'debit' => '', 'credit' => '', 'narration' => ''];
        }

        $this->showModal = true;
    }

    public function addLine(): void
    {
        $this->lines[] = [
            'account_id' => '',
            'currency_code' => $this->baseCurrencyCode(),
            'debit' => '',
            'credit' => '',
            'narration' => '',
        ];
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) > 2) {
            unset($this->lines[$index]);
            $this->lines = array_values($this->lines);
        } else {
            $this->dispatch(
                'notify',
                type: 'warning',
                title: 'Minimum Lines Required',
                message: 'A journal entry must contain at least 2 lines.',
            );
        }
    }

    public function getLineConversionsProperty(): array
    {
        $currencyService = app(CurrencyService::class);
        $baseCode = $currencyService->getBaseCurrencyCode();
        $date = $this->journal_date ?: now()->format('Y-m-d');
        $rateCache = [$baseCode => 1.0];

        $conversions = [];
        foreach ($this->lines as $index => $line) {
            $code = strtoupper(trim((string) ($line['currency_code'] ?? $baseCode))) ?: $baseCode;
            $isForeign = $code !== $baseCode;

            if (! array_key_exists($code, $rateCache)) {
                try {
                    $rateCache[$code] = $currencyService->getRate($code, $date);
                } catch (DomainException $e) {
                    $rateCache[$code] = null;
                }
            }

            $rate = $rateCache[$code];
            $hasRate = $rate !== null && $rate > 0;

            $rawDebit = round((float) ($line['debit'] ?? 0), 3);
            $rawCredit = round((float) ($line['credit'] ?? 0), 3);

            $baseDebit = ($hasRate && $rawDebit > 0) ? round($rawDebit * $rate, 3) : 0.0;
            $baseCredit = ($hasRate && $rawCredit > 0) ? round($rawCredit * $rate, 3) : 0.0;

            $conversions[$index] = [
                'currency_code' => $code,
                'is_foreign' => $isForeign,
                'has_rate' => $hasRate,
                'rate' => $rate,
                'raw_debit' => $rawDebit,
                'raw_credit' => $rawCredit,
                'base_debit' => $baseDebit,
                'base_credit' => $baseCredit,
            ];
        }

        return $conversions;
    }

    public function getHasMissingRatesProperty(): bool
    {
        foreach ($this->lineConversions as $conv) {
            if (! $conv['has_rate']) {
                return true;
            }
        }
        return false;
    }

    public function getTotalDebitProperty(): float
    {
        $total = 0.0;
        foreach ($this->lineConversions as $conv) {
            if ($conv['base_debit'] > 0) {
                $total += $conv['base_debit'];
            }
        }
        return round($total, 3);
    }

    public function getTotalCreditProperty(): float
    {
        $total = 0.0;
        foreach ($this->lineConversions as $conv) {
            if ($conv['base_credit'] > 0) {
                $total += $conv['base_credit'];
            }
        }
        return round($total, 3);
    }

    public function getDifferenceProperty(): float
    {
        return round(abs($this->totalDebit - $this->totalCredit), 3);
    }

    public function getIsBalancedProperty(): bool
    {
        if (count($this->lines) < 2 || $this->hasMissingRates) {
            return false;
        }

        if ($this->totalDebit <= 0 || $this->totalCredit <= 0) {
            return false;
        }

        if ($this->difference >= 0.001) {
            return false;
        }

        foreach ($this->lines as $index => $line) {
            if (empty($line['account_id'])) {
                return false;
            }
            $conv = $this->lineConversions[$index] ?? null;
            if (! $conv || ! $conv['has_rate']) {
                return false;
            }
            $d = $conv['raw_debit'];
            $c = $conv['raw_credit'];
            if (($d > 0 && $c > 0) || ($d <= 0 && $c <= 0)) {
                return false;
            }
        }

        return true;
    }

    public function saveDraft(JournalService $journalService): void
    {
        $this->saveEntry($journalService, andPost: false);
    }

    public function saveAndPost(JournalService $journalService): void
    {
        $this->saveEntry($journalService, andPost: true);
    }

    protected function saveEntry(JournalService $journalService, bool $andPost = false): void
    {
        $this->validateWithToast([
            'journal_date' => ['required', 'date'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,branch_id'],
            'narration' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:chart_of_accounts,account_id'],
            'lines.*.currency_code' => [
                'nullable',
                'string',
                'size:3',
                Rule::exists('currencies', 'currency_code')->where('is_active', true),
            ],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.narration' => ['nullable', 'string', 'max:255'],
        ], [
            'lines.min' => 'A journal entry requires at least 2 lines.',
            'lines.*.account_id.required' => 'Account is required for every line.',
            'lines.*.currency_code.exists' => 'Selected currency must be active.',
        ]);

        $conversions = $this->lineConversions;
        foreach ($conversions as $index => $conv) {
            if (! $conv['has_rate']) {
                $msg = "No active exchange rate for {$conv['currency_code']} on or before {$this->journal_date}.";
                $this->addError("lines.{$index}.currency_code", 'No rate');
                $this->dispatch(
                    'notify',
                    type: 'error',
                    title: 'Missing Exchange Rate',
                    message: $msg,
                );
                return;
            }
        }

        if (! $this->isBalanced) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Unbalanced Entry',
                message: 'Total Debits must equal Total Credits before saving. Difference: ' . number_format($this->difference, 3) . ' OMR.',
            );
            return;
        }

        $header = [
            'journal_date' => $this->journal_date,
            'branch_id' => $this->branch_id,
            'narration' => $this->narration,
            'source_type' => 'MANUAL',
        ];

        $formattedLines = [];
        foreach ($this->lines as $index => $l) {
            $conv = $conversions[$index];
            if ($conv['is_foreign']) {
                $formattedLines[] = [
                    'account_id' => (int) $l['account_id'],
                    'currency_code' => $conv['currency_code'],
                    'foreign_debit' => $conv['raw_debit'],
                    'foreign_credit' => $conv['raw_credit'],
                    'exchange_rate' => $conv['rate'],
                    'narration' => $l['narration'] ?? null,
                ];
            } else {
                $formattedLines[] = [
                    'account_id' => (int) $l['account_id'],
                    'currency_code' => $conv['currency_code'],
                    'debit' => $conv['raw_debit'],
                    'credit' => $conv['raw_credit'],
                    'narration' => $l['narration'] ?? null,
                ];
            }
        }

        try {
            if ($this->isEdit && $this->journalId) {
                $journal = JournalEntry::findOrFail($this->journalId);
                $this->authorize('update', $journal);
                $journal = $journalService->updateDraft($journal, $header, $formattedLines);
                $msg = 'Draft journal updated successfully.';
            } else {
                $this->authorize('create', JournalEntry::class);
                $journal = $journalService->createDraft($header, $formattedLines);
                $msg = 'Draft journal created successfully.';
            }

            if ($andPost) {
                $this->authorize('post', $journal);
                $journal = $journalService->post($journal);
                $msg = "Journal entry '{$journal->journal_number}' posted successfully.";
            }

            $this->showModal = false;
            $this->resetForm();

            $this->dispatch(
                'notify',
                type: 'success',
                title: 'Operation Successful',
                message: $msg,
            );
        } catch (DomainException $e) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Validation Error',
                message: $e->getMessage(),
            );
        } catch (\Throwable $e) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Error',
                message: 'An error occurred: ' . $e->getMessage(),
            );
        }
    }

    public function postJournal(int $id, JournalService $journalService): void
    {
        $journal = JournalEntry::findOrFail($id);
        $this->authorize('post', $journal);

        try {
            $journal = $journalService->post($journal);
            $this->dispatch(
                'notify',
                type: 'success',
                title: 'Journal Posted',
                message: "Journal entry '{$journal->journal_number}' has been posted.",
            );
        } catch (DomainException $e) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Posting Failed',
                message: $e->getMessage(),
            );
        } catch (\Throwable $e) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Posting Error',
                message: $e->getMessage(),
            );
        }
    }

    public function confirmDelete(int $id): void
    {
        $journal = JournalEntry::findOrFail($id);
        $this->authorize('delete', $journal);

        if (! $journal->isDraft()) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: 'Only draft journal entries can be deleted.',
            );
            return;
        }

        $this->journalToDeleteId = $journal->journal_id;
        $this->journalToDeleteNumber = $journal->journal_number ?: "#DRAFT-{$journal->journal_id}";
        $this->showDeleteModal = true;
    }

    public function deleteJournal(JournalService $journalService): void
    {
        if (! $this->journalToDeleteId) {
            return;
        }

        $journal = JournalEntry::findOrFail($this->journalToDeleteId);
        $this->authorize('delete', $journal);

        try {
            $num = $this->journalToDeleteNumber;
            $journalService->deleteDraft($journal);
            $this->showDeleteModal = false;
            $this->journalToDeleteId = null;

            $this->dispatch(
                'notify',
                type: 'success',
                title: 'Draft Deleted',
                message: "Journal entry '{$num}' deleted successfully.",
            );
        } catch (DomainException $e) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Deletion Failed',
                message: $e->getMessage(),
            );
        } catch (\Throwable $e) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Error',
                message: $e->getMessage(),
            );
        }
    }

    public function confirmReverse(int $id): void
    {
        $journal = JournalEntry::findOrFail($id);
        $this->authorize('reverse', $journal);

        if (! $journal->isPosted()) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Action Blocked',
                message: 'Only posted journal entries can be reversed.',
            );
            return;
        }

        $this->journalToReverseId = $journal->journal_id;
        $this->journalToReverseNumber = $journal->journal_number ?: "#{$journal->journal_id}";
        $this->reversal_date = now()->format('Y-m-d');
        $this->reversal_reason = '';
        $this->showReverseModal = true;
    }

    public function reverseJournal(JournalService $journalService): void
    {
        if (! $this->journalToReverseId) {
            return;
        }

        $journal = JournalEntry::findOrFail($this->journalToReverseId);
        $this->authorize('reverse', $journal);

        $this->validateWithToast([
            'reversal_date' => ['required', 'date'],
            'reversal_reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $reversing = $journalService->reverse(
                $journal,
                reversalDate: $this->reversal_date,
                reason: $this->reversal_reason ?: null
            );

            $this->showReverseModal = false;
            $this->journalToReverseId = null;

            $this->dispatch(
                'notify',
                type: 'success',
                title: 'Reversal Created',
                message: "Journal '{$journal->journal_number}' reversed. New reversing entry: '{$reversing->journal_number}'.",
            );
        } catch (DomainException $e) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Reversal Failed',
                message: $e->getMessage(),
            );
        } catch (\Throwable $e) {
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Error',
                message: $e->getMessage(),
            );
        }
    }

    public function openViewModal(int $id): void
    {
        $this->viewJournalId = $id;
        $this->showViewModal = true;
    }

    public function closeModals(): void
    {
        $this->showModal = false;
        $this->showDeleteModal = false;
        $this->showReverseModal = false;
        $this->showViewModal = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->isEdit = false;
        $this->journalId = null;
        $this->journal_date = now()->format('Y-m-d');
        $this->branch_id = auth()->user()?->default_branch_id ?: Branch::value('branch_id');
        $this->narration = '';
        $this->lines = [];
    }

    public function getAccountsProperty(): Collection
    {
        return ChartOfAccount::active()
            ->posting()
            ->orderBy('account_code')
            ->get(['account_id', 'account_code', 'account_name']);
    }

    public function getCurrenciesProperty(): Collection
    {
        return Currency::active()
            ->orderByDesc('is_base')
            ->orderBy('currency_code')
            ->get(['currency_code', 'currency_name', 'symbol', 'is_base']);
    }

    public function getBranchesProperty(): Collection
    {
        return Branch::where('is_active', true)
            ->orderBy('branch_name')
            ->get(['branch_id', 'branch_code', 'branch_name']);
    }

    public function getViewJournalProperty(): ?JournalEntry
    {
        if (! $this->viewJournalId) {
            return null;
        }

        return JournalEntry::with([
            'lines.account',
            'branch',
            'creator',
            'poster',
            'reversedOf',
            'reversingEntry',
            'fiscalPeriod',
        ])->find($this->viewJournalId);
    }

    public function render()
    {
        $this->authorize('viewAny', JournalEntry::class);

        $query = JournalEntry::with(['branch', 'creator', 'reversingEntry', 'reversedOf'])
            ->when($this->search, function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('journal_number', 'like', $term)
                        ->orWhere('narration', 'like', $term);
                });
            })
            ->when($this->status_filter !== '', function ($q) {
                $q->where('status', $this->status_filter);
            })
            ->when($this->source_filter !== '', function ($q) {
                $q->where('source_type', $this->source_filter);
            })
            ->when($this->date_from, function ($q) {
                $q->where('journal_date', '>=', $this->date_from);
            })
            ->when($this->date_to, function ($q) {
                $q->where('journal_date', '<=', $this->date_to);
            })
            ->orderByDesc('journal_date')
            ->orderByDesc('journal_id');

        $journals = $query->paginate(15);

        return view('livewire.finance.journal-entry-management', [
            'journals' => $journals,
            'accounts' => $this->accounts,
            'currencies' => $this->currencies,
            'branches' => $this->branches,
            'lineConversions' => $this->lineConversions,
            'baseCurrencyCode' => $this->baseCurrencyCode(),
            'sourceLabels' => CashBankDayBookService::SOURCE_LABELS,
            'viewJournal' => $this->viewJournal,
        ])->layout('layouts.app');
    }
}
