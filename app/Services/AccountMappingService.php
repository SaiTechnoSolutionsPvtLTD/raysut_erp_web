<?php

namespace App\Services;

use App\Models\AccountMapping;
use App\Models\ChartOfAccount;
use DomainException;

class AccountMappingService
{
    /**
     * Module definitions shared by seeding, lookup, and settings UI.
     */
    public const MODULES = [
        'RETAIL' => [
            'label' => 'Retail POS',
            'description' => 'Point-of-sale counter sales, cash till, and card/bank settlements',
            'keys' => ['SALES', 'RECEIVABLE', 'CASH', 'BANK'],
        ],
        'GROCERY' => [
            'label' => 'Grocery & E-Commerce',
            'description' => 'Grocery counter sales and e-commerce orders, customer receivables, cash and bank receipts',
            'keys' => ['SALES', 'RECEIVABLE', 'CASH', 'BANK'],
        ],
        'WHOLESALE' => [
            'label' => 'Wholesale Sales',
            'description' => 'Wholesale invoices, customer receivables, cash, and bank receipts',
            'keys' => ['SALES', 'RECEIVABLE', 'CASH', 'BANK'],
        ],
        'PURCHASE' => [
            'label' => 'Purchase & Import',
            'description' => 'Goods receipts into inventory, supplier payables, import charges, cash, and bank payments',
            'keys' => ['INVENTORY', 'PAYABLE', 'IMPORT_CHARGES_PAYABLE', 'CASH', 'BANK'],
        ],
        'GENERAL' => [
            'label' => 'General Ledger & Treasury',
            'description' => 'System-wide FX gain/loss and POS shift cash variance accounts',
            'keys' => ['EXCHANGE_GAIN_LOSS', 'CASH_OVER_SHORT'],
        ],
    ];

    /**
     * Allowed ChartOfAccount type codes for each mapping key.
     */
    public const KEY_ALLOWED_TYPES = [
        'SALES' => ['INCOME'],
        'RECEIVABLE' => ['ASSET'],
        'INVENTORY' => ['ASSET'],
        'CASH' => ['ASSET'],
        'BANK' => ['ASSET'],
        'PAYABLE' => ['LIABILITY'],
        'IMPORT_CHARGES_PAYABLE' => ['LIABILITY'],
        'EXCHANGE_GAIN_LOSS' => ['INCOME', 'EXPENSE'],
        'CASH_OVER_SHORT' => ['EXPENSE'],
    ];

    /**
     * Human labels for each mapping key.
     */
    public const KEY_LABELS = [
        'SALES' => 'Sales Revenue Account',
        'RECEIVABLE' => 'Accounts Receivable',
        'INVENTORY' => 'Inventory Asset',
        'CASH' => 'Cash Account',
        'BANK' => 'Bank Account',
        'PAYABLE' => 'Accounts Payable',
        'IMPORT_CHARGES_PAYABLE' => 'Import Charges Payable',
        'EXCHANGE_GAIN_LOSS' => 'Exchange Gain / Loss',
        'CASH_OVER_SHORT' => 'Cash Over / Short',
    ];

    /**
     * Per-request cache of resolved posting accounts keyed by MODULE:KEY.
     *
     * @var array<string, ChartOfAccount>
     */
    protected array $cache = [];

    /**
     * Normalize an operational order/sales channel to its accounting module code.
     * Harbor requisitions share Wholesale ledger mappings, and E-Commerce orders share Grocery mappings.
     */
    public function normalizeModule(string $channel): string
    {
        $normalized = strtoupper(trim($channel));

        if ($normalized === 'HARBOR') {
            return 'WHOLESALE';
        }

        if ($normalized === 'ECOMMERCE') {
            return 'GROCERY';
        }

        if (array_key_exists($normalized, self::MODULES)) {
            return $normalized;
        }

        return 'WHOLESALE';
    }

    /**
     * Resolve the active posting ChartOfAccount mapped to a module and key.
     *
     * @throws DomainException When mapping is missing, inactive, or points to a header account.
     */
    public function account(string $module, string $key): ChartOfAccount
    {
        $moduleCode = strtoupper(trim($module));
        if ($moduleCode === 'HARBOR') {
            $moduleCode = 'WHOLESALE';
        } elseif ($moduleCode === 'ECOMMERCE') {
            $moduleCode = 'GROCERY';
        }
        $mappingKey = strtoupper(trim($key));
        $cacheKey = "{$moduleCode}:{$mappingKey}";

        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $mapping = AccountMapping::with('account.accountType')
            ->where('module_code', $moduleCode)
            ->where('mapping_key', $mappingKey)
            ->first();

        if (! $mapping || ! $mapping->account) {
            throw new DomainException("Account mapping missing for {$moduleCode} / {$mappingKey}.");
        }

        $account = $mapping->account;

        if (! $account->is_active) {
            throw new DomainException("Mapped account '{$account->account_code} - {$account->account_name}' for {$moduleCode} / {$mappingKey} is inactive.");
        }

        if ($account->is_group) {
            throw new DomainException("Mapped account '{$account->account_code} - {$account->account_name}' for {$moduleCode} / {$mappingKey} is a header account and cannot be posted to.");
        }

        $this->cache[$cacheKey] = $account;

        return $account;
    }

    /**
     * Return distinct account IDs mapped to any of the given mapping keys across all modules.
     *
     * @param array<int, string> $keys
     * @return array<int, int>
     */
    public function accountIdsForKeys(array $keys): array
    {
        $normalized = array_values(array_unique(array_map(
            fn ($k) => strtoupper(trim((string) $k)),
            $keys
        )));

        if (empty($normalized)) {
            return [];
        }

        return AccountMapping::query()
            ->whereIn('mapping_key', $normalized)
            ->distinct()
            ->pluck('account_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Clear the per-request mapping cache (called after saving mappings).
     */
    public function clearCache(): void
    {
        $this->cache = [];
    }
}
