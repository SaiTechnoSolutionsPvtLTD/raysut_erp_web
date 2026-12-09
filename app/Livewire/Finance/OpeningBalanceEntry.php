<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Services\AccountMappingService;
use App\Services\CurrencyService;
use App\Services\JournalService;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OpeningBalanceEntry extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithFileUploads;

    public string $as_of_date = '';

    public ?int $branch_id = null;

    public string $narration = 'Opening Balances';

    public string $search = '';

    /** @var array<int|string, array{debit: string, credit: string}> */
    public array $amounts = [];

    public string $formError = '';

    // CSV Import Preview
    public $csvFile = null;

    /** @var array<int, array<string, mixed>> */
    public array $previewRows = [];

    public bool $previewHasErrors = false;

    public float $previewTotalDebit = 0.0;

    public float $previewTotalCredit = 0.0;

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

        $openPeriod = FiscalPeriod::query()
            ->where('status', 'OPEN')
            ->whereDate('start_date', '<=', now()->toDateString())
            ->whereDate('end_date', '>=', now()->toDateString())
            ->first()
            ?? FiscalPeriod::query()->where('status', 'OPEN')->orderBy('start_date')->first();

        $this->as_of_date = $openPeriod
            ? (now()->between($openPeriod->start_date, $openPeriod->end_date)
                ? now()->toDateString()
                : $openPeriod->start_date->toDateString())
            : now()->toDateString();

        $this->branch_id = auth()->user()?->default_branch_id ?: Branch::value('branch_id');
    }

    public function getCanCreateProperty(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasRole('Super Admin') || $user->hasPermission('Finance — Core Accounting', 'CREATE'));
    }

    public function getCanApproveProperty(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasRole('Super Admin') || $user->hasPermission('Finance — Core Accounting', 'APPROVE'));
    }

    public function updatedCsvFile(): void
    {
        $this->authorize('create', JournalEntry::class);
        $this->resetValidation('csvFile');
        $this->formError = '';
        $this->parseCsvUpload();
    }

    public function clearCsvPreview(): void
    {
        $this->csvFile = null;
        $this->previewRows = [];
        $this->previewHasErrors = false;
        $this->previewTotalDebit = 0.0;
        $this->previewTotalCredit = 0.0;
    }

    public function applyCsvPreview(): void
    {
        $this->authorize('create', JournalEntry::class);
        $this->formError = '';

        if (empty($this->previewRows)) {
            $msg = 'Upload a CSV file first to preview opening balances.';
            $this->formError = $msg;
            $this->notifyError('Preview Missing', $msg);

            return;
        }

        if ($this->previewHasErrors) {
            $msg = 'Fix the validation errors in the CSV preview before applying to the grid.';
            $this->formError = $msg;
            $this->notifyError('CSV Errors Found', $msg);

            return;
        }

        foreach ($this->previewRows as $row) {
            $accId = (int) ($row['account_id'] ?? 0);
            if ($accId <= 0) {
                continue;
            }
            $dr = round((float) ($row['debit'] ?? 0), 3);
            $cr = round((float) ($row['credit'] ?? 0), 3);
            $this->amounts[$accId] = [
                'debit' => $dr > 0 ? number_format($dr, 3, '.', '') : '',
                'credit' => $cr > 0 ? number_format($cr, 3, '.', '') : '',
            ];
        }

        $this->clearCsvPreview();
        $this->dispatch('notify', type: 'success', title: 'Preview Applied', message: 'CSV opening balances loaded into the grid. Review totals and click Post when ready.');
    }

    public function clearGrid(): void
    {
        $this->amounts = [];
        $this->formError = '';
        $this->resetValidation();
        $this->notifyInfo('Grid Cleared', 'All entered opening balance amounts were cleared.');
    }

    public function downloadTemplate(AccountMappingService $mappingService): StreamedResponse
    {
        $this->authorize('viewAny', JournalEntry::class);

        $controlIds = $mappingService->accountIdsForKeys(['RECEIVABLE', 'PAYABLE']);
        $accounts = ChartOfAccount::query()
            ->active()
            ->posting()
            ->when(! empty($controlIds), fn ($q) => $q->whereNotIn('account_id', $controlIds))
            ->orderBy('account_code')
            ->get(['account_code', 'account_name']);

        return response()->streamDownload(function () use ($accounts) {
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['account_code', 'debit', 'credit']);
            foreach ($accounts as $acc) {
                fputcsv($out, [$acc->account_code, '0.000', '0.000']);
            }
            fclose($out);
        }, 'opening_balances_template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function postOpeningBalances(
        JournalService $journalService,
        CurrencyService $currencyService,
        AccountMappingService $mappingService
    ): void {
        $this->authorize('create', JournalEntry::class);
        $this->resetValidation();
        $this->formError = '';

        $this->narration = trim($this->narration);

        $this->validateWithToast([
            'as_of_date' => ['required', 'date'],
            'branch_id' => ['required', 'integer', 'exists:branches,branch_id'],
            'narration' => ['nullable', 'string', 'max:500'],
        ]);

        // Must fall in an OPEN fiscal period
        $period = FiscalPeriod::query()
            ->whereDate('start_date', '<=', $this->as_of_date)
            ->whereDate('end_date', '>=', $this->as_of_date)
            ->first();

        if (! $period || ! $period->isOpen()) {
            $msg = "As-of date {$this->as_of_date} does not fall in an OPEN fiscal period.";
            $this->formError = $msg;
            $this->addError('as_of_date', $msg);
            $this->notifyError('Posting Blocked', $msg);

            return;
        }

        // Block a second posted opening voucher for the same date
        $alreadyPosted = JournalEntry::query()
            ->where('source_type', 'OPENING_BALANCE')
            ->whereDate('journal_date', $this->as_of_date)
            ->where('status', 'POSTED')
            ->exists();

        if ($alreadyPosted) {
            $msg = "A posted Opening Balance voucher already exists for {$this->as_of_date}. Reverse the existing voucher first before posting another.";
            $this->formError = $msg;
            $this->addError('as_of_date', $msg);
            $this->notifyError('Posting Blocked', $msg);

            return;
        }

        $controlIds = $mappingService->accountIdsForKeys(['RECEIVABLE', 'PAYABLE']);
        $allowedAccounts = ChartOfAccount::query()
            ->active()
            ->posting()
            ->when(! empty($controlIds), fn ($q) => $q->whereNotIn('account_id', $controlIds))
            ->get()
            ->keyBy('account_id');

        $baseCode = $currencyService->getBaseCurrencyCode();
        $lines = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($this->amounts as $accId => $pair) {
            $id = (int) $accId;
            $rawDr = trim((string) ($pair['debit'] ?? ''));
            $rawCr = trim((string) ($pair['credit'] ?? ''));

            if ($rawDr === '' && $rawCr === '') {
                continue;
            }

            if (($rawDr !== '' && ! is_numeric($rawDr)) || ($rawCr !== '' && ! is_numeric($rawCr))) {
                $msg = 'All Debit and Credit values must be valid numbers.';
                $this->formError = $msg;
                $this->notifyError('Validation Error', $msg);

                return;
            }

            $dr = round((float) ($rawDr === '' ? 0 : $rawDr), 3);
            $cr = round((float) ($rawCr === '' ? 0 : $rawCr), 3);

            if ($dr < 0 || $cr < 0) {
                $msg = 'Negative amounts are not allowed in Opening Balances.';
                $this->formError = $msg;
                $this->notifyError('Validation Error', $msg);

                return;
            }

            if ($dr < 0.0005 && $cr < 0.0005) {
                continue;
            }

            if ($dr >= 0.0005 && $cr >= 0.0005) {
                $acc = $allowedAccounts->get($id);
                $label = $acc ? "{$acc->account_code} {$acc->account_name}" : "Account #{$id}";
                $msg = "{$label} cannot have both Debit and Credit amounts on the same opening balance.";
                $this->formError = $msg;
                $this->notifyError('Validation Error', $msg);

                return;
            }

            $account = $allowedAccounts->get($id);
            if (! $account) {
                $msg = 'One or more entered accounts are inactive, group headers, or excluded AR/AP control accounts.';
                $this->formError = $msg;
                $this->notifyError('Posting Blocked', $msg);

                return;
            }

            $totalDebit = round($totalDebit + $dr, 3);
            $totalCredit = round($totalCredit + $cr, 3);

            $lines[] = [
                'account_id' => $id,
                'currency_code' => $baseCode,
                'debit' => $dr,
                'credit' => $cr,
                'narration' => "Opening balance — {$account->account_code} {$account->account_name}",
            ];
        }

        if (empty($lines)) {
            $msg = 'Enter at least one opening balance amount before posting.';
            $this->formError = $msg;
            $this->notifyError('Validation Error', $msg);

            return;
        }

        $diff = round($totalDebit - $totalCredit, 3);
        if (abs($diff) >= 0.0005) {
            $msg = 'Opening balances are not balanced. Difference is ' . number_format($diff, 3) . " {$baseCode}.";
            $this->formError = $msg;
            $this->notifyError('Unbalanced Entry', $msg);

            return;
        }

        try {
            $posted = DB::transaction(function () use ($journalService, $lines) {
                $draft = $journalService->createDraft([
                    'journal_date' => $this->as_of_date,
                    'branch_id' => (int) $this->branch_id,
                    'source_type' => 'OPENING_BALANCE',
                    'narration' => $this->narration !== '' ? $this->narration : "Opening Balances as of {$this->as_of_date}",
                ], $lines, auth()->id());

                return $journalService->post($draft, auth()->id());
            });

            $this->amounts = [];
            $this->clearCsvPreview();
            $this->dispatch('notify', type: 'success', title: 'Opening Balances Posted', message: "Opening balance voucher {$posted->journal_number} posted.");
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
            $this->notifyError('Posting Blocked', $e->getMessage());
        } catch (\Throwable $e) {
            $this->formError = $e->getMessage();
            $this->notifyError('Posting Failed', 'Could not post opening balances: ' . $e->getMessage());
        }
    }

    public function openCancelModal(int $journalId): void
    {
        $user = auth()->user();
        if (! $user || (! $user->hasRole('Super Admin') && ! $user->hasPermission('Finance — Core Accounting', 'APPROVE'))) {
            abort(403, 'APPROVE permission is required to cancel an Opening Balance voucher.');
        }

        $journal = JournalEntry::where('source_type', 'OPENING_BALANCE')->findOrFail($journalId);
        $this->cancellingJournalId = $journal->journal_id;
        $this->cancellingVoucherNumber = $journal->journal_number ?: ("OB #{$journal->journal_id}");
        $this->cancelReason = '';
        $this->resetValidation();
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

    public function cancelOpeningVoucher(JournalService $journalService): void
    {
        $user = auth()->user();
        if (! $user || (! $user->hasRole('Super Admin') && ! $user->hasPermission('Finance — Core Accounting', 'APPROVE'))) {
            abort(403, 'APPROVE permission is required to cancel an Opening Balance voucher.');
        }

        $this->cancelReason = trim($this->cancelReason);
        $this->validateWithToast([
            'cancelReason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'cancelReason.required' => 'Please enter a cancellation reason.',
            'cancelReason.min' => 'Reason must be at least 3 characters.',
        ]);

        $journal = JournalEntry::where('source_type', 'OPENING_BALANCE')->findOrFail((int) $this->cancellingJournalId);

        try {
            $reversal = $journalService->reverse($journal, auth()->id(), null, $this->cancelReason);
            $this->closeCancelModal();
            $this->dispatch('notify', type: 'success', title: 'Opening Balance Cancelled', message: "Reversal voucher {$reversal->journal_number} posted.");
        } catch (DomainException $e) {
            $this->addError('cancelReason', $e->getMessage());
            $this->notifyError('Reversal Blocked', $e->getMessage());
        } catch (\Throwable $e) {
            $this->addError('cancelReason', $e->getMessage());
            $this->notifyError('Reversal Failed', 'Could not reverse opening balance voucher: ' . $e->getMessage());
        }
    }

    /**
     * Compute live totals across the full $amounts grid (regardless of search filter).
     *
     * @return array{debit: float, credit: float, difference: float, is_balanced: bool, line_count: int}
     */
    protected function computeGridTotals(): array
    {
        $debit = 0.0;
        $credit = 0.0;
        $lineCount = 0;

        foreach ($this->amounts as $pair) {
            $dr = is_numeric($pair['debit'] ?? null) ? round((float) $pair['debit'], 3) : 0.0;
            $cr = is_numeric($pair['credit'] ?? null) ? round((float) $pair['credit'], 3) : 0.0;
            if ($dr > 0 || $cr > 0) {
                $lineCount++;
            }
            $debit = round($debit + max(0.0, $dr), 3);
            $credit = round($credit + max(0.0, $cr), 3);
        }

        $diff = round($debit - $credit, 3);
        if (abs($diff) < 0.0005) {
            $diff = 0.0;
        }

        return [
            'debit' => $debit,
            'credit' => $credit,
            'difference' => $diff,
            'is_balanced' => $lineCount > 0 && abs($diff) < 0.0005,
            'line_count' => $lineCount,
        ];
    }

    protected function parseCsvUpload(): void
    {
        $this->previewRows = [];
        $this->previewHasErrors = false;
        $this->previewTotalDebit = 0.0;
        $this->previewTotalCredit = 0.0;

        if (! $this->csvFile) {
            return;
        }

        $path = $this->csvFile->getRealPath();
        if (! $path || ! is_readable($path)) {
            $msg = 'Uploaded CSV file could not be read.';
            $this->formError = $msg;
            $this->notifyError('CSV Error', $msg);

            return;
        }

        $handle = fopen($path, 'r');
        if (! $handle) {
            $msg = 'Unable to open uploaded CSV file.';
            $this->formError = $msg;
            $this->notifyError('CSV Error', $msg);

            return;
        }

        $controlIds = app(AccountMappingService::class)->accountIdsForKeys(['RECEIVABLE', 'PAYABLE']);
        $allAccountsByCode = ChartOfAccount::with('accountType')->get()->keyBy(fn (ChartOfAccount $a) => strtoupper(trim($a->account_code)));

        $header = fgetcsv($handle);
        if (! is_array($header)) {
            fclose($handle);
            $msg = 'CSV file is empty.';
            $this->formError = $msg;
            $this->notifyError('CSV Error', $msg);

            return;
        }

        // Strip UTF-8 BOM on first header cell
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $normalizedHeader = array_map(fn ($col) => strtolower(trim((string) $col)), $header);

        $codeIdx = array_search('account_code', $normalizedHeader, true);
        $drIdx = array_search('debit', $normalizedHeader, true);
        $crIdx = array_search('credit', $normalizedHeader, true);

        if ($codeIdx === false || $drIdx === false || $crIdx === false) {
            fclose($handle);
            $msg = 'CSV header must include columns: account_code, debit, credit.';
            $this->formError = $msg;
            $this->notifyError('CSV Error', $msg);

            return;
        }

        $seenCodes = [];
        $rowNo = 1;
        $rows = [];
        $hasErrors = false;
        $sumDr = 0.0;
        $sumCr = 0.0;

        while (($cols = fgetcsv($handle)) !== false) {
            $rowNo++;
            if (count($cols) === 1 && trim((string) $cols[0]) === '') {
                continue;
            }

            $code = strtoupper(trim((string) ($cols[$codeIdx] ?? '')));
            $rawDr = trim((string) ($cols[$drIdx] ?? '0'));
            $rawCr = trim((string) ($cols[$crIdx] ?? '0'));

            $errors = [];
            $acc = $code !== '' ? $allAccountsByCode->get($code) : null;

            if ($code === '' || ! $acc) {
                $errors[] = 'Unknown account code';
            } elseif (! $acc->is_active || $acc->is_group) {
                $errors[] = $acc->is_group ? 'Group header account cannot be posted' : 'Inactive account';
            } elseif (in_array((int) $acc->account_id, $controlIds, true)) {
                $errors[] = 'AR/AP control account excluded';
            }

            if ($code !== '' && isset($seenCodes[$code])) {
                $errors[] = 'Duplicate account_code in CSV';
            } elseif ($code !== '') {
                $seenCodes[$code] = true;
            }

            $drVal = 0.0;
            $crVal = 0.0;
            if ($rawDr !== '' && ! is_numeric($rawDr)) {
                $errors[] = 'Invalid debit amount';
            } else {
                $drVal = round((float) ($rawDr === '' ? 0 : $rawDr), 3);
                if ($drVal < 0) {
                    $errors[] = 'Negative debit not allowed';
                }
            }

            if ($rawCr !== '' && ! is_numeric($rawCr)) {
                $errors[] = 'Invalid credit amount';
            } else {
                $crVal = round((float) ($rawCr === '' ? 0 : $rawCr), 3);
                if ($crVal < 0) {
                    $errors[] = 'Negative credit not allowed';
                }
            }

            if ($drVal >= 0.0005 && $crVal >= 0.0005) {
                $errors[] = 'Cannot have both debit and credit on same row';
            }

            $isValid = empty($errors);
            if (! $isValid) {
                $hasErrors = true;
            } else {
                $sumDr = round($sumDr + $drVal, 3);
                $sumCr = round($sumCr + $crVal, 3);
            }

            $rows[] = [
                'row_no' => $rowNo,
                'account_id' => $acc?->account_id,
                'account_code' => $code,
                'account_name' => $acc?->account_name ?? '—',
                'debit' => $drVal,
                'credit' => $crVal,
                'valid' => $isValid,
                'error' => implode('; ', $errors),
            ];
        }

        fclose($handle);

        $this->previewRows = $rows;
        $this->previewHasErrors = $hasErrors;
        $this->previewTotalDebit = $sumDr;
        $this->previewTotalCredit = $sumCr;
    }

    public function render(AccountMappingService $mappingService, CurrencyService $currencyService)
    {
        $this->authorize('viewAny', JournalEntry::class);

        $controlIds = $mappingService->accountIdsForKeys(['RECEIVABLE', 'PAYABLE']);
        $term = strtolower(trim($this->search));

        /** @var Collection<int, ChartOfAccount> $accounts */
        $accounts = ChartOfAccount::query()
            ->with(['accountType', 'group'])
            ->active()
            ->posting()
            ->when(! empty($controlIds), fn ($q) => $q->whereNotIn('account_id', $controlIds))
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($sub) use ($term) {
                    $sub->whereRaw('LOWER(account_code) like ?', ["%{$term}%"])
                        ->orWhereRaw('LOWER(account_name) like ?', ["%{$term}%"]);
                });
            })
            ->orderBy('account_code')
            ->get();

        $branches = Branch::where('is_active', true)->orderBy('branch_name')->get();
        $totals = $this->computeGridTotals();

        $postedVouchers = JournalEntry::query()
            ->with(['branch', 'creator', 'reversingEntry'])
            ->where('source_type', 'OPENING_BALANCE')
            ->orderByDesc('journal_date')
            ->orderByDesc('journal_id')
            ->limit(25)
            ->get();

        return view('livewire.finance.opening-balance-entry', [
            'accounts' => $accounts,
            'branches' => $branches,
            'totals' => $totals,
            'baseCode' => $currencyService->getBaseCurrencyCode(),
            'postedVouchers' => $postedVouchers,
        ])->layout('layouts.app');
    }
}
