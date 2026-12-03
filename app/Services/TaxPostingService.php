<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\TaxVatRate;
use Carbon\Carbon;
use DomainException;

class TaxPostingService
{
    /**
     * Tax types representing VAT rates in tax_vat_rates (including MasterDataSeeder's STANDARD, ZERO_RATED, EXEMPT and explicit VAT).
     */
    public const VAT_TAX_TYPES = ['VAT', 'STANDARD', 'ZERO_RATED', 'EXEMPT'];

    public function __construct(
        protected CurrencyService $currencyService
    ) {}

    /**
     * Resolve an active VAT TaxVatRate effective on the given date matching the requested rate_percent.
     * Prefers default rates and canonical VAT-STD / VAT-ZERO codes.
     *
     * @throws DomainException
     */
    public function resolveTaxRate(float $ratePercent, string $date): TaxVatRate
    {
        $dateStr = Carbon::parse($date)->format('Y-m-d');

        $candidates = TaxVatRate::query()
            ->where('is_active', true)
            ->whereIn('tax_type', self::VAT_TAX_TYPES)
            ->whereDate('effective_from', '<=', $dateStr)
            ->where(function ($q) use ($dateStr) {
                $q->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $dateStr);
            })
            ->get()
            ->filter(fn (TaxVatRate $rate) => abs((float) $rate->rate_percent - $ratePercent) < 0.0005)
            ->values();

        if ($candidates->isEmpty()) {
            $rateLabel = rtrim(rtrim(number_format($ratePercent, 3, '.', ''), '0'), '.');
            if ($rateLabel === '' || $rateLabel === '-0') {
                $rateLabel = '0';
            }
            throw new DomainException("No VAT rate configured for {$rateLabel}%");
        }

        $sorted = $candidates->sort(function (TaxVatRate $a, TaxVatRate $b) {
            $aDefault = $a->is_default ? 1 : 0;
            $bDefault = $b->is_default ? 1 : 0;
            if ($aDefault !== $bDefault) {
                return $bDefault <=> $aDefault;
            }

            $aCanonical = in_array(strtoupper((string) $a->tax_code), ['VAT-STD', 'VAT-ZERO'], true) ? 1 : 0;
            $bCanonical = in_array(strtoupper((string) $b->tax_code), ['VAT-STD', 'VAT-ZERO'], true) ? 1 : 0;
            if ($aCanonical !== $bCanonical) {
                return $bCanonical <=> $aCanonical;
            }

            $aExplicitVat = strtoupper((string) $a->tax_type) === 'VAT' ? 1 : 0;
            $bExplicitVat = strtoupper((string) $b->tax_type) === 'VAT' ? 1 : 0;
            if ($aExplicitVat !== $bExplicitVat) {
                return $bExplicitVat <=> $aExplicitVat;
            }

            $dateCmp = strcmp(
                $b->effective_from?->format('Y-m-d') ?? '0000-00-00',
                $a->effective_from?->format('Y-m-d') ?? '0000-00-00'
            );
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            return $a->tax_rate_id <=> $b->tax_rate_id;
        });

        return $sorted->first();
    }

    /**
     * Build a VAT journal line posting the VAT amount to the mapped Output/Input VAT account.
     *
     * @throws DomainException
     */
    public function vatLine(TaxVatRate $rate, string $type, float $base, float $vat, string $side): array
    {
        $vatType = $this->normalizeVatType($type);
        $normSide = $this->normalizeSide($side);

        $resolver = app(VatAccountResolver::class);
        $account = $vatType === 'OUTPUT'
            ? $resolver->output($rate)
            : $resolver->input($rate);

        if (! $account) {
            throw new DomainException("No {$vatType} VAT account mapped for tax rate '{$rate->tax_code}' ({$rate->tax_name}).");
        }

        $baseAmt = round(abs($base), 3);
        $vatAmt = round(abs($vat), 3);

        return [
            'account_id' => (int) $account->account_id,
            'currency_code' => $this->currencyService->getBaseCurrencyCode(),
            'debit' => $normSide === 'DEBIT' ? $vatAmt : 0.0,
            'credit' => $normSide === 'CREDIT' ? $vatAmt : 0.0,
            'tax_rate_id' => (int) $rate->tax_rate_id,
            'tax_base' => $baseAmt,
            'tax_amount' => $vatAmt,
            'vat_type' => $vatType,
            'narration' => "{$rate->tax_name} ({$vatType})",
        ];
    }

    /**
     * Build a zero-rated or exempt journal line on the given sales/purchase account (tax_amount = 0, tax_base = base).
     */
    public function zeroRatedLine(
        TaxVatRate $rate,
        string $type,
        int $accountId,
        float $base,
        string $side,
        ?string $narration = null
    ): array {
        $vatType = $this->normalizeVatType($type);
        $normSide = $this->normalizeSide($side);
        $baseAmt = round(abs($base), 3);

        return [
            'account_id' => $accountId,
            'currency_code' => $this->currencyService->getBaseCurrencyCode(),
            'debit' => $normSide === 'DEBIT' ? $baseAmt : 0.0,
            'credit' => $normSide === 'CREDIT' ? $baseAmt : 0.0,
            'tax_rate_id' => (int) $rate->tax_rate_id,
            'tax_base' => $baseAmt,
            'tax_amount' => 0.000,
            'vat_type' => $vatType,
            'narration' => $narration ?? "{$rate->tax_name} ({$vatType})",
        ];
    }

    protected function normalizeVatType(string $type): string
    {
        $vatType = strtoupper(trim($type));
        if (! in_array($vatType, ['OUTPUT', 'INPUT'], true)) {
            throw new DomainException("Invalid VAT type '{$type}'. Expected OUTPUT or INPUT.");
        }

        return $vatType;
    }

    protected function normalizeSide(string $side): string
    {
        return match (strtoupper(trim($side))) {
            'DEBIT', 'DR' => 'DEBIT',
            'CREDIT', 'CR' => 'CREDIT',
            default => throw new DomainException("Invalid journal side '{$side}'. Expected DEBIT or CREDIT."),
        };
    }
}
