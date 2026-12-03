<?php

namespace App\Livewire\Finance;

use App\Models\AccountMapping;
use App\Models\ChartOfAccount;
use App\Models\TaxAccountMapping;
use App\Models\TaxVatRate;
use App\Services\AccountMappingService;
use App\Services\TaxPostingService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

class AccountMappingSettings extends Component
{
    use AuthorizesRequests;

    /**
     * Module account selections: [module_code => [mapping_key => account_id|string]]
     *
     * @var array<string, array<string, string|int|null>>
     */
    public array $moduleMappings = [];

    /**
     * VAT rate account selections: [tax_rate_id => ['output_account_id' => ..., 'input_account_id' => ...]]
     *
     * @var array<int|string, array<string, string|int|null>>
     */
    public array $taxMappings = [];

    public function mount(): void
    {
        $this->authorize('viewAny', AccountMapping::class);
        $this->loadSelections();
    }

    protected function loadSelections(): void
    {
        $existingModuleMappings = AccountMapping::all()->groupBy('module_code');

        $this->moduleMappings = [];
        foreach (AccountMappingService::MODULES as $moduleCode => $meta) {
            $moduleRows = ($existingModuleMappings->get($moduleCode) ?? collect())->keyBy('mapping_key');
            $this->moduleMappings[$moduleCode] = [];
            foreach ($meta['keys'] as $key) {
                $row = $moduleRows->get($key);
                $this->moduleMappings[$moduleCode][$key] = $row ? (string) $row->account_id : '';
            }
        }

        $existingTaxMappings = TaxAccountMapping::all()->keyBy('tax_rate_id');

        $this->taxMappings = [];
        foreach ($this->vatRates as $rate) {
            $row = $existingTaxMappings->get($rate->tax_rate_id);
            $this->taxMappings[$rate->tax_rate_id] = [
                'output_account_id' => $row && $row->output_account_id ? (string) $row->output_account_id : '',
                'input_account_id' => $row && $row->input_account_id ? (string) $row->input_account_id : '',
            ];
        }
    }

    public function getCanEditProperty(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('Super Admin')
            || $user->hasPermission('Finance — Core Accounting', 'EDIT');
    }

    public function saveModule(string $moduleCode, AccountMappingService $mappingService): void
    {
        $this->authorize('update', AccountMapping::class);
        $this->resetValidation();

        $moduleCode = strtoupper(trim($moduleCode));
        $modules = AccountMappingService::MODULES;
        if (! array_key_exists($moduleCode, $modules)) {
            abort(404, "Unknown module '{$moduleCode}'.");
        }

        $moduleMeta = $modules[$moduleCode];
        $submitted = $this->moduleMappings[$moduleCode] ?? [];
        $allowedMap = AccountMappingService::KEY_ALLOWED_TYPES;

        $selectedAccountIds = array_values(array_filter(array_map(
            fn ($v) => ($v !== null && $v !== '') ? (int) $v : null,
            $submitted
        )));
        $accountsById = empty($selectedAccountIds)
            ? collect()
            : ChartOfAccount::with('accountType')
                ->whereIn('account_id', $selectedAccountIds)
                ->get()
                ->keyBy('account_id');

        $hasErrors = false;
        $errorCount = 0;
        $toSave = [];

        foreach ($moduleMeta['keys'] as $key) {
            $rawId = $submitted[$key] ?? '';
            if ($rawId === '' || $rawId === null) {
                $this->addError("moduleMappings.{$moduleCode}.{$key}", 'Please select an account.');
                $hasErrors = true;
                $errorCount++;
                continue;
            }

            $accountId = (int) $rawId;
            $account = $accountsById->get($accountId);

            if (! $account) {
                $this->addError("moduleMappings.{$moduleCode}.{$key}", 'Selected account does not exist.');
                $hasErrors = true;
                $errorCount++;
                continue;
            }

            if (! $account->is_active || $account->is_group) {
                $this->addError("moduleMappings.{$moduleCode}.{$key}", 'Selected account must be an active posting account.');
                $hasErrors = true;
                $errorCount++;
                continue;
            }

            $allowedTypes = $allowedMap[$key] ?? [];
            $actualType = strtoupper((string) ($account->accountType?->type_code ?? ''));
            if (! in_array($actualType, $allowedTypes, true)) {
                $expectedLabel = implode(' or ', $allowedTypes);
                $this->addError("moduleMappings.{$moduleCode}.{$key}", "Account must be of type {$expectedLabel}.");
                $hasErrors = true;
                $errorCount++;
                continue;
            }

            $toSave[$key] = $accountId;
        }

        if ($hasErrors) {
            $issueLabel = $errorCount === 1 ? '1 account needs attention' : "{$errorCount} accounts need attention";
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Save Failed',
                message: "{$moduleMeta['label']}: {$issueLabel}.",
            );
            return;
        }

        try {
            DB::transaction(function () use ($moduleCode, $toSave) {
                foreach ($toSave as $key => $accountId) {
                    AccountMapping::updateOrCreate(
                        [
                            'module_code' => $moduleCode,
                            'mapping_key' => $key,
                        ],
                        [
                            'account_id' => $accountId,
                        ]
                    );
                }
            });

            $mappingService->clearCache();

            $this->dispatch(
                'notify',
                type: 'success',
                title: 'Mappings Saved',
                message: "{$moduleMeta['label']} account mappings updated successfully.",
            );
        } catch (\Throwable $e) {
            Log::error('Failed to save module account mappings: ' . $e->getMessage(), [
                'module_code' => $moduleCode,
                'exception' => $e,
            ]);

            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Save Failed',
                message: "Could not save {$moduleMeta['label']} account mappings. Please try again.",
            );
        }
    }

    public function saveTaxMappings(): void
    {
        $this->authorize('update', AccountMapping::class);
        $this->resetValidation();

        $vatRates = $this->vatRates;
        $accountIds = [];
        foreach ($vatRates as $rate) {
            $row = $this->taxMappings[$rate->tax_rate_id] ?? [];
            if (! empty($row['output_account_id'])) {
                $accountIds[] = (int) $row['output_account_id'];
            }
            if (! empty($row['input_account_id'])) {
                $accountIds[] = (int) $row['input_account_id'];
            }
        }

        $accountsById = empty($accountIds)
            ? collect()
            : ChartOfAccount::with('accountType')
                ->whereIn('account_id', array_unique($accountIds))
                ->get()
                ->keyBy('account_id');

        $hasErrors = false;
        $errorCount = 0;
        $toSave = [];

        foreach ($vatRates as $rate) {
            $id = (int) $rate->tax_rate_id;
            $row = $this->taxMappings[$id] ?? [];

            $outRaw = $row['output_account_id'] ?? '';
            $inRaw = $row['input_account_id'] ?? '';

            $outId = ($outRaw !== '' && $outRaw !== null) ? (int) $outRaw : null;
            $inId = ($inRaw !== '' && $inRaw !== null) ? (int) $inRaw : null;

            if ($outId !== null) {
                $outAcc = $accountsById->get($outId);
                $outType = strtoupper((string) ($outAcc?->accountType?->type_code ?? ''));
                if (! $outAcc || ! $outAcc->is_active || $outAcc->is_group || $outType !== 'LIABILITY') {
                    $this->addError("taxMappings.{$id}.output_account_id", 'Output VAT account must be an active posting LIABILITY account.');
                    $hasErrors = true;
                    $errorCount++;
                }
            }

            if ($inId !== null) {
                $inAcc = $accountsById->get($inId);
                $inType = strtoupper((string) ($inAcc?->accountType?->type_code ?? ''));
                if (! $inAcc || ! $inAcc->is_active || $inAcc->is_group || $inType !== 'ASSET') {
                    $this->addError("taxMappings.{$id}.input_account_id", 'Input VAT account must be an active posting ASSET account.');
                    $hasErrors = true;
                    $errorCount++;
                }
            }

            $toSave[$id] = [
                'output_account_id' => $outId,
                'input_account_id' => $inId,
            ];
        }

        if ($hasErrors) {
            $issueLabel = $errorCount === 1 ? '1 VAT account needs attention' : "{$errorCount} VAT accounts need attention";
            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Save Failed',
                message: "VAT rates: {$issueLabel}.",
            );
            return;
        }

        try {
            DB::transaction(function () use ($toSave) {
                foreach ($toSave as $taxRateId => $payload) {
                    TaxAccountMapping::updateOrCreate(
                        ['tax_rate_id' => $taxRateId],
                        $payload
                    );
                }
            });

            $this->dispatch(
                'notify',
                type: 'success',
                title: 'VAT Mappings Saved',
                message: 'VAT rate account mappings updated successfully.',
            );
        } catch (\Throwable $e) {
            Log::error('Failed to save VAT account mappings: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            $this->dispatch(
                'notify',
                type: 'error',
                title: 'Save Failed',
                message: 'Could not save VAT rate account mappings. Please try again.',
            );
        }
    }

    public function getVatRatesProperty(): Collection
    {
        return TaxVatRate::query()
            ->whereIn('tax_type', TaxPostingService::VAT_TAX_TYPES)
            ->orderByDesc('rate_percent')
            ->orderBy('tax_code')
            ->orderBy('tax_rate_id')
            ->get();
    }

    public function getPostingAccountsByTypeProperty(): array
    {
        $accounts = ChartOfAccount::with('accountType')
            ->active()
            ->posting()
            ->orderBy('account_code')
            ->get();

        $grouped = [
            'ASSET' => collect(),
            'LIABILITY' => collect(),
            'EQUITY' => collect(),
            'INCOME' => collect(),
            'EXPENSE' => collect(),
        ];

        foreach ($accounts as $acc) {
            $typeCode = strtoupper((string) ($acc->accountType?->type_code ?? ''));
            if (isset($grouped[$typeCode])) {
                $grouped[$typeCode]->push($acc);
            }
        }

        return $grouped;
    }

    public function render()
    {
        $this->authorize('viewAny', AccountMapping::class);

        $accountsByType = $this->postingAccountsByType;

        $optionsForKey = [];
        foreach (AccountMappingService::KEY_ALLOWED_TYPES as $key => $allowedTypes) {
            $merged = collect();
            foreach ($allowedTypes as $typeCode) {
                $merged = $merged->concat($accountsByType[$typeCode] ?? collect());
            }
            $optionsForKey[$key] = $merged->sortBy('account_code')->values();
        }

        return view('livewire.finance.account-mapping-settings', [
            'modules' => AccountMappingService::MODULES,
            'keyLabels' => AccountMappingService::KEY_LABELS,
            'keyAllowedTypes' => AccountMappingService::KEY_ALLOWED_TYPES,
            'optionsForKey' => $optionsForKey,
            'vatRates' => $this->vatRates,
            'liabilityAccounts' => $accountsByType['LIABILITY'] ?? collect(),
            'assetAccounts' => $accountsByType['ASSET'] ?? collect(),
        ])->layout('layouts.app');
    }
}
