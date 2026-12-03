<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\TaxAccountMapping;
use App\Models\TaxVatRate;
use DomainException;
use Illuminate\Support\Facades\Schema;

class VatAccountResolver
{
    /**
     * Resolve Output VAT posting account for a tax rate, or null when zero-rated/exempt.
     * Priority: 0%/Exempt -> null; rate's output_account_id -> tax_account_mappings -> default VAT mapping.
     *
     * @throws DomainException
     */
    public function output(TaxVatRate $rate): ?ChartOfAccount
    {
        return $this->resolve($rate, 'OUTPUT');
    }

    /**
     * Resolve Input VAT posting account for a tax rate, or null when zero-rated/exempt.
     * Priority: 0%/Exempt -> null; rate's input_account_id -> tax_account_mappings -> default VAT mapping.
     *
     * @throws DomainException
     */
    public function input(TaxVatRate $rate): ?ChartOfAccount
    {
        return $this->resolve($rate, 'INPUT');
    }

    protected function resolve(TaxVatRate $rate, string $direction): ?ChartOfAccount
    {
        $type = strtoupper((string) ($rate->tax_type ?? ''));
        if ((float) ($rate->rate_percent ?? 0) <= 0.0005 || in_array($type, ['ZERO_RATED', 'EXEMPT'], true)) {
            return null;
        }

        $column = $direction === 'OUTPUT' ? 'output_account_id' : 'input_account_id';
        $rateAccountId = Schema::hasColumn('tax_vat_rates', $column) ? $rate->{$column} : null;

        if ($rateAccountId) {
            return $this->validateAccount((int) $rateAccountId, $direction, $rate);
        }

        $rateMapping = TaxAccountMapping::where('tax_rate_id', $rate->tax_rate_id)->first();
        if ($rateMapping !== null) {
            if (! $rateMapping->{$column}) {
                return null;
            }

            return $this->validateAccount((int) $rateMapping->{$column}, $direction, $rate);
        }

        // Fall back to default VAT account configured in mapping settings
        $defaultRateId = TaxVatRate::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('is_default', true)->orWhere('tax_code', 'VAT-STD');
            })
            ->orderByDesc('is_default')
            ->value('tax_rate_id');

        $defaultMapping = $defaultRateId
            ? TaxAccountMapping::where('tax_rate_id', $defaultRateId)->first()
            : null;

        $fallbackId = $defaultMapping?->{$column}
            ?: TaxAccountMapping::whereNotNull($column)->value($column)
            ?: ChartOfAccount::where('account_code', $direction === 'OUTPUT' ? '2120' : '1150')->value('account_id');

        if (! $fallbackId) {
            return null;
        }

        return $this->validateAccount((int) $fallbackId, $direction, $rate);
    }

    protected function validateAccount(int $accountId, string $direction, TaxVatRate $rate): ChartOfAccount
    {
        $account = ChartOfAccount::find($accountId);

        if (! $account || ! $account->is_active || $account->is_group) {
            throw new DomainException(
                "Mapped {$direction} VAT account for tax rate '{$rate->tax_code}' ({$rate->tax_name}) is missing, inactive, or a header account."
            );
        }

        return $account;
    }
}
