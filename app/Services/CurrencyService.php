<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Currency;
use App\Models\ExchangeRate;
use Carbon\Carbon;
use DomainException;

class CurrencyService
{
    /**
     * Get the effective base currency code (defaults to OMR).
     */
    public function getBaseCurrencyCode(): string
    {
        $base = Currency::where('is_base', true)
            ->where('is_active', true)
            ->value('currency_code');

        if ($base) {
            return strtoupper(trim($base));
        }

        $companyBase = Company::where('is_active', true)->value('base_currency_code')
            ?? Company::value('base_currency_code');

        return strtoupper(trim((string) ($companyBase ?: 'OMR')));
    }

    /**
     * Get exchange rate to base currency for a currency on or before a date.
     * Returns 1.0 for the base currency.
     *
     * @param string $currencyCode
     * @param string|\DateTimeInterface|null $date
     * @return float
     */
    public function getRate(string $currencyCode, string|\DateTimeInterface|null $date = null): float
    {
        $code = strtoupper(trim($currencyCode));
        $dateStr = $date ? Carbon::parse($date)->format('Y-m-d') : now()->format('Y-m-d');

        if ($code === '') {
            throw new DomainException('Currency code is required.');
        }

        $baseCode = $this->getBaseCurrencyCode();
        if ($code === $baseCode) {
            return 1.0;
        }

        $currency = Currency::where('currency_code', $code)->first();
        if (! $currency || ! $currency->is_active) {
            throw new DomainException("Currency '{$code}' is not configured or inactive.");
        }

        if ($currency->is_base) {
            return 1.0;
        }

        $rate = ExchangeRate::active()
            ->forCurrency($code)
            ->onOrBefore($dateStr)
            ->orderByDesc('rate_date')
            ->orderByDesc('exchange_rate_id')
            ->first();

        if (! $rate) {
            throw new DomainException("No active exchange rate found for currency '{$code}' on or before {$dateStr}.");
        }

        return (float) $rate->rate_to_base;
    }

    /**
     * Convert a foreign amount to base currency (OMR, rounded to 3 decimals).
     *
     * @param float $amount
     * @param string $currencyCode
     * @param string|\DateTimeInterface|null $date
     * @return float
     */
    public function convertToBase(float $amount, string $currencyCode, string|\DateTimeInterface|null $date = null): float
    {
        $rate = $this->getRate($currencyCode, $date);
        return round($amount * $rate, 3);
    }
}
