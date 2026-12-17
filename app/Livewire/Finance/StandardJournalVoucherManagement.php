<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\StandardJournalTemplate;
use App\Services\CurrencyService;
use App\Services\StandardJournalTemplateService;
use DomainException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class StandardJournalVoucherManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status_filter = '';

    // Create / Edit Template modal
    public bool $showTemplateModal = false;

    public bool $isEditTemplate = false;

    #[Locked]
    public ?int $editingTemplateId = null;

    public string $template_code = '';

    public string $template_name = '';

    public $template_branch_id = '';

    public string $template_narration = '';

    public bool $template_is_active = true;

    public array $templateLines = [];

    // Post from Template modal
    public bool $showPostModal = false;

    public $post_template_id = '';

    public string $post_date = '';

    public $post_branch_id = '';

    public string $post_narration = '';

    public array $postLines = [];

    // Confirmation modals (Toggle Active / Delete)
    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $templateToDeleteId = null;

    #[Locked]
    public string $templateToDeleteLabel = '';

    public bool $showToggleModal = false;

    #[Locked]
    public ?int $templateToToggleId = null;

    #[Locked]
    public string $templateToToggleLabel = '';

    #[Locked]
    public bool $templateToToggleNextActive = true;

    public function mount(): void
    {
        $this->authorize('viewAny', StandardJournalTemplate::class);
        $this->post_date = now()->format('Y-m-d');
        $this->post_branch_id = auth()->user()?->default_branch_id ?: (Branch::value('branch_id') ?? '');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPostTemplateId($value): void
    {
        $templateId = (int) $value;
        if ($templateId > 0) {
            $this->loadTemplateIntoPostForm($templateId);
        } else {
            $this->postLines = [];
            $this->post_narration = '';
        }
    }

    public function updatedPostDate(): void
    {
        $this->refreshPostLineRates();
    }

    protected function baseCurrencyCode(): string
    {
        return app(CurrencyService::class)->getBaseCurrencyCode();
    }

    public function openCreateTemplateModal(): void
    {
        $this->authorize('create', StandardJournalTemplate::class);

        $this->resetTemplateForm();
        $baseCode = $this->baseCurrencyCode();

        $this->templateLines = [
            ['account_id' => '', 'side' => 'DEBIT', 'currency_code' => $baseCode, 'default_amount' => '', 'narration' => ''],
            ['account_id' => '', 'side' => 'CREDIT', 'currency_code' => $baseCode, 'default_amount' => '', 'narration' => ''],
        ];
        $this->showTemplateModal = true;
    }

    public function openEditTemplateModal(int $id): void
    {
        $template = StandardJournalTemplate::with('lines')->findOrFail($id);
        $this->authorize('update', $template);

        $this->resetTemplateForm();
        $this->isEditTemplate = true;
        $this->editingTemplateId = $template->template_id;
        $this->template_code = $template->template_code;
        $this->template_name = $template->template_name;
        $this->template_branch_id = $template->branch_id ? (string) $template->branch_id : '';
        $this->template_narration = $template->narration ?? '';
        $this->template_is_active = (bool) $template->is_active;

        $baseCode = $this->baseCurrencyCode();
        $this->templateLines = $template->lines->map(function ($line) use ($baseCode) {
            return [
                'account_id' => (string) $line->account_id,
                'side' => $line->side,
                'currency_code' => strtoupper(trim((string) ($line->currency_code ?: $baseCode))) ?: $baseCode,
                'default_amount' => $line->default_amount !== null && (float) $line->default_amount > 0
                    ? number_format((float) $line->default_amount, 3, '.', '')
                    : '',
                'narration' => $line->narration ?? '',
            ];
        })->values()->all();

        while (count($this->templateLines) < 2) {
            $this->templateLines[] = [
                'account_id' => '',
                'side' => count($this->templateLines) === 0 ? 'DEBIT' : 'CREDIT',
                'currency_code' => $baseCode,
                'default_amount' => '',
                'narration' => '',
            ];
        }

        $this->showTemplateModal = true;
    }

    public function addTemplateLine(): void
    {
        $this->templateLines[] = [
            'account_id' => '',
            'side' => count($this->templateLines) % 2 === 0 ? 'DEBIT' : 'CREDIT',
            'currency_code' => $this->baseCurrencyCode(),
            'default_amount' => '',
            'narration' => '',
        ];
    }

    public function removeTemplateLine(int $index): void
    {
        if (count($this->templateLines) <= 2) {
            $this->notifyWarning('Minimum Lines Required', 'A standard journal template must have at least 2 lines.');
            return;
        }

        unset($this->templateLines[$index]);
        $this->templateLines = array_values($this->templateLines);
    }

    public function saveTemplate(StandardJournalTemplateService $service): void
    {
        if (! $this->showTemplateModal) {
            return;
        }

        $uniqueRule = Rule::unique('standard_journal_templates', 'template_code');
        if ($this->isEditTemplate && $this->editingTemplateId) {
            $uniqueRule->ignore($this->editingTemplateId, 'template_id');
        }

        $this->validateWithToast([
            'template_code' => ['required', 'string', 'max:30', $uniqueRule],
            'template_name' => ['required', 'string', 'max:150'],
            'template_branch_id' => ['nullable', 'integer', 'exists:branches,branch_id'],
            'template_narration' => ['nullable', 'string', 'max:1000'],
            'template_is_active' => ['boolean'],
            'templateLines' => ['required', 'array', 'min:2'],
            'templateLines.*.account_id' => ['required', 'integer', 'exists:chart_of_accounts,account_id'],
            'templateLines.*.side' => ['required', Rule::in(['DEBIT', 'CREDIT'])],
            'templateLines.*.currency_code' => [
                'nullable',
                'string',
                'size:3',
                Rule::exists('currencies', 'currency_code')->where('is_active', true),
            ],
            'templateLines.*.default_amount' => ['nullable', 'numeric', 'min:0'],
            'templateLines.*.narration' => ['nullable', 'string', 'max:255'],
        ], [
            'template_code.required' => 'Template code is required.',
            'template_name.required' => 'Template name is required.',
            'templateLines.min' => 'A template requires at least 2 lines.',
            'templateLines.*.account_id.required' => 'Account is required for every line.',
            'templateLines.*.side.in' => 'Line side must be DEBIT or CREDIT.',
        ]);

        try {
            $existing = null;
            if ($this->isEditTemplate && $this->editingTemplateId) {
                $existing = StandardJournalTemplate::findOrFail($this->editingTemplateId);
                $this->authorize('update', $existing);
            } else {
                $this->authorize('create', StandardJournalTemplate::class);
            }

            $saved = $service->saveTemplate($existing, [
                'template_code' => $this->template_code,
                'template_name' => $this->template_name,
                'branch_id' => $this->template_branch_id !== '' ? (int) $this->template_branch_id : null,
                'narration' => $this->template_narration,
                'is_active' => $this->template_is_active,
            ], $this->templateLines);

            $this->showTemplateModal = false;
            $this->resetTemplateForm();

            $this->notifySuccess(
                $existing ? 'Template Updated' : 'Template Created',
                "Standard Journal Template '{$saved->template_code}' saved successfully."
            );
        } catch (DomainException $e) {
            $this->notifyError('Validation Error', $e->getMessage());
        } catch (\Throwable $e) {
            $this->notifyError('Save Failed', 'Unable to save template: ' . $e->getMessage());
        }
    }

    public function openToggleModal(int $id): void
    {
        $template = StandardJournalTemplate::findOrFail($id);
        $this->authorize('update', $template);

        $this->templateToToggleId = $template->template_id;
        $this->templateToToggleLabel = "{$template->template_code} — {$template->template_name}";
        $this->templateToToggleNextActive = ! $template->is_active;
        $this->showToggleModal = true;
    }

    public function confirmToggleActive(StandardJournalTemplateService $service): void
    {
        if (! $this->templateToToggleId) {
            return;
        }

        $template = StandardJournalTemplate::findOrFail($this->templateToToggleId);
        $this->authorize('update', $template);

        try {
            $updated = $service->toggleActive($template);
            $this->showToggleModal = false;
            $this->templateToToggleId = null;

            $statusLabel = $updated->is_active ? 'activated' : 'deactivated';
            $this->notifySuccess('Template Updated', "Template '{$updated->template_code}' {$statusLabel}.");
        } catch (\Throwable $e) {
            $this->notifyError('Action Failed', $e->getMessage());
        }
    }

    public function openDeleteModal(int $id): void
    {
        $template = StandardJournalTemplate::findOrFail($id);
        if ($template->isUsed()) {
            $this->notifyError(
                'Delete Blocked',
                "Template '{$template->template_code}' has already been used to post journals and cannot be deleted. Deactivate it instead."
            );
            return;
        }

        $this->authorize('delete', $template);

        $this->templateToDeleteId = $template->template_id;
        $this->templateToDeleteLabel = "{$template->template_code} — {$template->template_name}";
        $this->showDeleteModal = true;
    }

    public function deleteTemplate(StandardJournalTemplateService $service, ?int $id = null): void
    {
        $targetId = $id ?: $this->templateToDeleteId;
        if (! $targetId) {
            return;
        }

        $template = StandardJournalTemplate::findOrFail($targetId);

        if ($template->isUsed()) {
            $this->showDeleteModal = false;
            $this->templateToDeleteId = null;
            $this->notifyError(
                'Delete Blocked',
                "Template '{$template->template_code}' has already been used to post journals and cannot be deleted. Deactivate it instead."
            );
            return;
        }

        $this->authorize('delete', $template);

        try {
            $code = $template->template_code;
            $service->deleteTemplate($template);

            $this->showDeleteModal = false;
            $this->templateToDeleteId = null;
            $this->notifySuccess('Template Deleted', "Template '{$code}' removed successfully.");
        } catch (DomainException $e) {
            $this->showDeleteModal = false;
            $this->notifyError('Delete Blocked', $e->getMessage());
        } catch (\Throwable $e) {
            $this->notifyError('Delete Failed', $e->getMessage());
        }
    }

    public function openPostModal(?int $templateId = null): void
    {
        $this->authorize('create', JournalEntry::class);

        $this->resetValidation();
        $this->post_date = now()->format('Y-m-d');
        $this->post_branch_id = auth()->user()?->default_branch_id ?: (Branch::value('branch_id') ?? '');
        $this->post_narration = '';
        $this->postLines = [];
        $this->post_template_id = '';

        if ($templateId) {
            $this->post_template_id = (string) $templateId;
            $this->loadTemplateIntoPostForm($templateId);
        }

        $this->showPostModal = true;
    }

    protected function loadTemplateIntoPostForm(int $templateId): void
    {
        $template = StandardJournalTemplate::with('lines.account')->find($templateId);
        if (! $template) {
            $this->postLines = [];
            return;
        }

        if (! $template->is_active) {
            $this->notifyWarning('Inactive Template', "Template '{$template->template_code}' is inactive and cannot be posted.");
            $this->postLines = [];
            return;
        }

        if ($template->branch_id) {
            $this->post_branch_id = (string) $template->branch_id;
        }
        $this->post_narration = $template->narration ?: "SJV {$template->template_code} — {$template->template_name}";

        $baseCode = $this->baseCurrencyCode();
        $this->postLines = $template->lines->map(function ($line) use ($baseCode) {
            $code = strtoupper(trim((string) ($line->currency_code ?: $baseCode))) ?: $baseCode;
            $acc = $line->account;

            return [
                'account_id' => (int) $line->account_id,
                'account_label' => $acc ? "{$acc->account_code} — {$acc->account_name}" : "#{$line->account_id}",
                'side' => $line->side,
                'currency_code' => $code,
                'exchange_rate' => '',
                'amount' => $line->default_amount !== null && (float) $line->default_amount > 0
                    ? number_format((float) $line->default_amount, 3, '.', '')
                    : '',
                'narration' => $line->narration ?? '',
            ];
        })->values()->all();

        $this->refreshPostLineRates();
    }

    protected function refreshPostLineRates(): void
    {
        if (empty($this->postLines)) {
            return;
        }

        $currencyService = app(CurrencyService::class);
        $baseCode = $currencyService->getBaseCurrencyCode();
        $date = $this->post_date ?: now()->format('Y-m-d');

        foreach ($this->postLines as $idx => $line) {
            $code = strtoupper(trim((string) ($line['currency_code'] ?? $baseCode))) ?: $baseCode;
            if ($code === $baseCode) {
                $this->postLines[$idx]['exchange_rate'] = '1.000000';
                continue;
            }
            try {
                $rate = $currencyService->getRate($code, $date);
                $this->postLines[$idx]['exchange_rate'] = number_format($rate, 6, '.', '');
            } catch (DomainException $e) {
                $this->postLines[$idx]['exchange_rate'] = '';
            }
        }
    }

    public function getTemplatePreviewProperty(): array
    {
        return $this->buildPreview($this->templateLines, 'default_amount', now()->format('Y-m-d'), allowEmpty: true);
    }

    public function getPostPreviewProperty(): array
    {
        $date = $this->post_date ?: now()->format('Y-m-d');

        return $this->buildPreview($this->postLines, 'amount', $date, allowEmpty: false);
    }

    protected function buildPreview(array $lines, string $amountKey, string $date, bool $allowEmpty): array
    {
        $currencyService = app(CurrencyService::class);
        $baseCode = $currencyService->getBaseCurrencyCode();
        $rateCache = [$baseCode => 1.0];

        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $hasAnyAmount = false;
        $hasMissingRates = false;
        $allPositive = count($lines) >= 2;
        $lineDetails = [];

        foreach ($lines as $idx => $line) {
            $code = strtoupper(trim((string) ($line['currency_code'] ?? $baseCode))) ?: $baseCode;
            $side = strtoupper(trim((string) ($line['side'] ?? 'DEBIT')));
            $raw = round((float) ($line[$amountKey] ?? 0), 3);

            if ($raw > 0) {
                $hasAnyAmount = true;
            } else {
                $allPositive = false;
            }

            if (isset($line['exchange_rate']) && $line['exchange_rate'] !== '' && (float) $line['exchange_rate'] > 0 && $code !== $baseCode) {
                $rate = round((float) $line['exchange_rate'], 6);
            } else {
                if (! array_key_exists($code, $rateCache)) {
                    try {
                        $rateCache[$code] = $currencyService->getRate($code, $date);
                    } catch (DomainException $e) {
                        $rateCache[$code] = null;
                    }
                }
                $rate = $rateCache[$code];
            }

            $hasRate = $rate !== null && $rate > 0;
            if (! $hasRate) {
                $hasMissingRates = true;
            }

            $baseAmount = ($hasRate && $raw > 0) ? round($raw * $rate, 3) : 0.0;
            if ($side === 'DEBIT') {
                $totalDebit += $baseAmount;
            } else {
                $totalCredit += $baseAmount;
            }

            $lineDetails[$idx] = [
                'currency_code' => $code,
                'is_foreign' => $code !== $baseCode,
                'has_rate' => $hasRate,
                'rate' => $rate,
                'raw_amount' => $raw,
                'base_amount' => $baseAmount,
            ];
        }

        $totalDebit = round($totalDebit, 3);
        $totalCredit = round($totalCredit, 3);
        $difference = round(abs($totalDebit - $totalCredit), 3);
        $isBalanced = ! $hasMissingRates
            && ($allowEmpty ? (! $hasAnyAmount || ($totalDebit > 0 && $difference < 0.001)) : ($allPositive && $totalDebit > 0 && $difference < 0.001));

        return [
            'base_currency' => $baseCode,
            'has_amounts' => $hasAnyAmount,
            'has_missing_rates' => $hasMissingRates,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'difference' => $difference,
            'is_balanced' => $isBalanced,
            'lines' => $lineDetails,
        ];
    }

    public function postFromTemplate(StandardJournalTemplateService $service): void
    {
        $this->authorize('create', JournalEntry::class);

        if (! $this->showPostModal) {
            return;
        }

        $this->validateWithToast([
            'post_template_id' => ['required', 'integer', 'exists:standard_journal_templates,template_id'],
            'post_date' => ['required', 'date'],
            'post_branch_id' => ['nullable', 'integer', 'exists:branches,branch_id'],
            'post_narration' => ['nullable', 'string', 'max:1000'],
            'postLines' => ['required', 'array', 'min:2'],
            'postLines.*.account_id' => ['required', 'integer', 'exists:chart_of_accounts,account_id'],
            'postLines.*.side' => ['required', Rule::in(['DEBIT', 'CREDIT'])],
            'postLines.*.amount' => ['required', 'numeric', 'gt:0'],
            'postLines.*.exchange_rate' => ['nullable', 'numeric', 'gt:0'],
        ], [
            'post_template_id.required' => 'Please select a standard journal template.',
            'post_date.required' => 'Journal date is required.',
            'postLines.min' => 'At least 2 lines are required.',
            'postLines.*.amount.required' => 'Amount is required for each line.',
            'postLines.*.amount.gt' => 'Every line amount must be greater than zero.',
        ]);

        try {
            $template = StandardJournalTemplate::findOrFail((int) $this->post_template_id);
            $draftCheck = new JournalEntry(['status' => 'DRAFT']);
            $this->authorize('post', $draftCheck);

            $posted = $service->postFromTemplate($template, [
                'journal_date' => $this->post_date,
                'branch_id' => $this->post_branch_id !== '' ? (int) $this->post_branch_id : null,
                'narration' => $this->post_narration,
            ], $this->postLines);

            $this->showPostModal = false;
            $this->post_template_id = '';
            $this->postLines = [];

            $this->notifySuccess(
                'SJV Posted',
                "Standard Journal Voucher '{$posted->journal_number}' posted successfully."
            );
        } catch (DomainException $e) {
            $this->notifyError('Posting Failed', $e->getMessage());
        } catch (\Throwable $e) {
            $this->notifyError('Error', 'Unable to post voucher: ' . $e->getMessage());
        }
    }

    public function closeModals(): void
    {
        $this->showTemplateModal = false;
        $this->showPostModal = false;
        $this->showDeleteModal = false;
        $this->showToggleModal = false;
        $this->resetTemplateForm();
    }

    protected function resetTemplateForm(): void
    {
        $this->resetValidation();
        $this->isEditTemplate = false;
        $this->editingTemplateId = null;
        $this->template_code = '';
        $this->template_name = '';
        $this->template_branch_id = '';
        $this->template_narration = '';
        $this->template_is_active = true;
        $this->templateLines = [];
    }

    public function getAccountOptionsProperty(): array
    {
        return ChartOfAccount::active()
            ->posting()
            ->orderBy('account_code')
            ->get(['account_id', 'account_code', 'account_name'])
            ->map(fn (ChartOfAccount $acc) => [
                'id' => (string) $acc->account_id,
                'label' => "{$acc->account_code} — {$acc->account_name}",
                'sublabel' => $acc->account_code,
            ])
            ->values()
            ->all();
    }

    public function getTemplateOptionsProperty(): array
    {
        return StandardJournalTemplate::active()
            ->orderBy('template_code')
            ->get(['template_id', 'template_code', 'template_name'])
            ->map(fn (StandardJournalTemplate $tpl) => [
                'id' => (string) $tpl->template_id,
                'label' => "{$tpl->template_code} — {$tpl->template_name}",
                'sublabel' => $tpl->template_code,
            ])
            ->values()
            ->all();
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

    public function render()
    {
        $this->authorize('viewAny', StandardJournalTemplate::class);

        $templates = StandardJournalTemplate::with(['lines.account', 'branch'])
            ->withCount('journals')
            ->when($this->search !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('template_code', 'like', $term)
                        ->orWhere('template_name', 'like', $term)
                        ->orWhere('narration', 'like', $term);
                });
            })
            ->when($this->status_filter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status_filter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('template_code')
            ->paginate(12);

        $recentPostings = JournalEntry::with(['branch', 'poster'])
            ->where('source_type', 'SJV')
            ->orderByDesc('journal_date')
            ->orderByDesc('journal_id')
            ->limit(10)
            ->get();

        $templateNamesById = StandardJournalTemplate::pluck('template_name', 'template_id');

        return view('livewire.finance.standard-journal-voucher-management', [
            'templates' => $templates,
            'recentPostings' => $recentPostings,
            'templateNamesById' => $templateNamesById,
            'accountOptions' => $this->accountOptions,
            'templateOptions' => $this->templateOptions,
            'currencies' => $this->currencies,
            'branches' => $this->branches,
            'baseCurrencyCode' => $this->baseCurrencyCode(),
            'templatePreview' => $this->templatePreview,
            'postPreview' => $this->postPreview,
        ])->layout('layouts.app');
    }
}
