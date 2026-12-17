<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\TaxVatRate;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class JournalService
{
    public function __construct(
        protected DocumentSequenceService $sequenceService,
        protected CurrencyService $currencyService
    ) {}

    /**
     * Create a draft journal entry with lines.
     *
     * @param array $header
     * @param array $lines
     * @param int|null $userId
     * @return JournalEntry
     */
    public function createDraft(array $header, array $lines, ?int $userId = null): JournalEntry
    {
        [$period, $validatedLines, $totalDebit, $totalCredit] = $this->validateEntryData($header, $lines);

        return DB::transaction(function () use ($header, $period, $validatedLines, $totalDebit, $totalCredit, $userId) {
            $journal = JournalEntry::create([
                'journal_number' => null,
                'journal_date' => $header['journal_date'],
                'fiscal_period_id' => $period->fiscal_period_id,
                'branch_id' => $header['branch_id'] ?? null,
                'source_type' => $header['source_type'] ?? 'MANUAL',
                'source_id' => $header['source_id'] ?? null,
                'narration' => $header['narration'] ?? null,
                'reference_no' => $header['reference_no'] ?? null,
                'payee_name' => $header['payee_name'] ?? null,
                'cheque_no' => $header['cheque_no'] ?? null,
                'cheque_date' => ! empty($header['cheque_date']) ? $header['cheque_date'] : null,
                'status' => 'DRAFT',
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'reversed_of_journal_id' => null,
                'created_by' => $userId ?? Auth::id(),
                'posted_by' => null,
                'posted_at' => null,
            ]);

            foreach ($validatedLines as $line) {
                JournalLine::create([
                    'journal_id' => $journal->journal_id,
                    'account_id' => $line['account_id'],
                    'supplier_id' => $line['supplier_id'] ?? null,
                    'customer_id' => $line['customer_id'] ?? null,
                    'currency_code' => $line['currency_code'],
                    'exchange_rate' => $line['exchange_rate'],
                    'foreign_debit' => $line['foreign_debit'],
                    'foreign_credit' => $line['foreign_credit'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'narration' => $line['narration'] ?? null,
                    'tax_rate_id' => $line['tax_rate_id'],
                    'tax_base' => $line['tax_base'],
                    'tax_amount' => $line['tax_amount'],
                    'vat_type' => $line['vat_type'],
                ]);
            }

            return $journal->fresh(['lines.account', 'fiscalPeriod', 'branch', 'creator']);
        });
    }

    /**
     * Update an existing draft journal entry and its lines.
     *
     * @param JournalEntry $journal
     * @param array $header
     * @param array $lines
     * @param int|null $userId
     * @return JournalEntry
     */
    public function updateDraft(JournalEntry $journal, array $header, array $lines, ?int $userId = null): JournalEntry
    {
        if ($journal->status !== 'DRAFT') {
            throw new DomainException("Only draft journal entries can be edited. This entry is {$journal->status}.");
        }

        [$period, $validatedLines, $totalDebit, $totalCredit] = $this->validateEntryData($header, $lines);

        return DB::transaction(function () use ($journal, $header, $period, $validatedLines, $totalDebit, $totalCredit) {
            $journal->lines()->delete();

            $journal->update([
                'journal_date' => $header['journal_date'],
                'fiscal_period_id' => $period->fiscal_period_id,
                'branch_id' => $header['branch_id'] ?? null,
                'source_type' => $header['source_type'] ?? $journal->source_type ?? 'MANUAL',
                'source_id' => $header['source_id'] ?? $journal->source_id,
                'narration' => $header['narration'] ?? null,
                'reference_no' => array_key_exists('reference_no', $header) ? $header['reference_no'] : $journal->reference_no,
                'payee_name' => array_key_exists('payee_name', $header) ? $header['payee_name'] : $journal->payee_name,
                'cheque_no' => array_key_exists('cheque_no', $header) ? $header['cheque_no'] : $journal->cheque_no,
                'cheque_date' => array_key_exists('cheque_date', $header) ? ($header['cheque_date'] ?: null) : $journal->cheque_date,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
            ]);

            foreach ($validatedLines as $line) {
                JournalLine::create([
                    'journal_id' => $journal->journal_id,
                    'account_id' => $line['account_id'],
                    'supplier_id' => $line['supplier_id'] ?? null,
                    'customer_id' => $line['customer_id'] ?? null,
                    'currency_code' => $line['currency_code'],
                    'exchange_rate' => $line['exchange_rate'],
                    'foreign_debit' => $line['foreign_debit'],
                    'foreign_credit' => $line['foreign_credit'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'narration' => $line['narration'] ?? null,
                    'tax_rate_id' => $line['tax_rate_id'],
                    'tax_base' => $line['tax_base'],
                    'tax_amount' => $line['tax_amount'],
                    'vat_type' => $line['vat_type'],
                ]);
            }

            return $journal->fresh(['lines.account', 'fiscalPeriod', 'branch', 'creator']);
        });
    }

    /**
     * Delete a draft journal entry.
     *
     * @param JournalEntry $journal
     * @return bool
     */
    public function deleteDraft(JournalEntry $journal): bool
    {
        if ($journal->status !== 'DRAFT') {
            throw new DomainException("Only draft journal entries can be deleted. This entry is {$journal->status}.");
        }

        return DB::transaction(function () use ($journal) {
            $journal->lines()->delete();
            return (bool) $journal->delete();
        });
    }

    /**
     * Post a draft journal entry using stored currency, rate, foreign amounts, and tax metadata.
     *
     * @param JournalEntry $journal
     * @param int|null $userId
     * @return JournalEntry
     */
    public function post(JournalEntry $journal, ?int $userId = null): JournalEntry
    {
        if ($journal->status !== 'DRAFT') {
            throw new DomainException("Only draft journal entries can be posted. This entry is {$journal->status}.");
        }

        $baseCode = $this->currencyService->getBaseCurrencyCode();

        // Re-validate lines and balance using stored currency, exchange_rate, foreign amounts, and tax fields
        $lines = $journal->lines()->get()->map(function ($line) use ($baseCode) {
            $code = strtoupper(trim((string) ($line->currency_code ?: $baseCode))) ?: $baseCode;
            $taxMeta = [
                'tax_rate_id' => $line->tax_rate_id,
                'tax_base' => $line->tax_base !== null ? (float) $line->tax_base : null,
                'tax_amount' => $line->tax_amount !== null ? (float) $line->tax_amount : null,
                'vat_type' => $line->vat_type,
            ];

            if ($code === $baseCode) {
                return array_merge([
                    'account_id' => $line->account_id,
                    'currency_code' => $baseCode,
                    'debit' => (float) $line->debit,
                    'credit' => (float) $line->credit,
                    'narration' => $line->narration,
                ], $taxMeta);
            }

            $fDebit = (float) ($line->foreign_debit ?? 0);
            $fCredit = (float) ($line->foreign_credit ?? 0);
            $bDebit = (float) $line->debit;
            $bCredit = (float) $line->credit;

            if ($fDebit == 0.0 && $fCredit == 0.0 && ($bDebit > 0 || $bCredit > 0)) {
                return array_merge([
                    'account_id' => $line->account_id,
                    'currency_code' => $code,
                    'exchange_rate' => (float) $line->exchange_rate,
                    'foreign_debit' => 0.0,
                    'foreign_credit' => 0.0,
                    'debit' => $bDebit,
                    'credit' => $bCredit,
                    'adjustment_only' => true,
                    'narration' => $line->narration,
                ], $taxMeta);
            }

            return array_merge([
                'account_id' => $line->account_id,
                'currency_code' => $code,
                'exchange_rate' => (float) $line->exchange_rate,
                'foreign_debit' => $fDebit,
                'foreign_credit' => $fCredit,
                'debit' => $bDebit,
                'credit' => $bCredit,
                'narration' => $line->narration,
            ], $taxMeta);
        })->toArray();

        $header = [
            'journal_date' => $journal->journal_date?->format('Y-m-d') ?: (string) $journal->journal_date,
            'branch_id' => $journal->branch_id,
            'narration' => $journal->narration,
        ];

        [$period, $validatedLines, $totalDebit, $totalCredit] = $this->validateEntryData($header, $lines);

        return DB::transaction(function () use ($journal, $period, $totalDebit, $totalCredit, $userId) {
            $prefix = match (strtoupper((string) $journal->source_type)) {
                'CASH_PAYMENT' => 'CPV',
                'BANK_PAYMENT' => 'BPV',
                'CASH_RECEIPT', 'BANK_RECEIPT' => 'RCV',
                'CONTRA' => 'CTR',
                'PETTY_CASH' => 'PCV',
                'OPENING_BALANCE' => 'OPB',
                'SJV' => 'SJV',
                'CUSTOMER_PAYMENT' => 'RCT',
                default => 'JV',
            };

            $journalNumber = $prefix === 'JV'
                ? $this->sequenceService->generateJournalNumber($journal->branch_id)
                : $this->sequenceService->generateVoucherNumber($prefix, $journal->branch_id);

            $journal->update([
                'journal_number' => $journalNumber,
                'fiscal_period_id' => $period->fiscal_period_id,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'status' => 'POSTED',
                'posted_by' => $userId ?? Auth::id(),
                'posted_at' => now(),
            ]);

            return $journal->fresh(['lines.account', 'fiscalPeriod', 'branch', 'creator', 'poster']);
        });
    }

    /**
     * Reverse a posted journal entry, preserving currency, rate, and VAT metadata while swapping debit/credit & foreign amounts.
     *
     * @param JournalEntry $journal
     * @param int|null $userId
     * @param string|null $reversalDate
     * @param string|null $reason
     * @return JournalEntry
     */
    public function reverse(JournalEntry $journal, ?int $userId = null, ?string $reversalDate = null, ?string $reason = null): JournalEntry
    {
        if ($journal->status !== 'POSTED') {
            throw new DomainException("Only posted journal entries can be reversed. This entry is {$journal->status}.");
        }

        // Check if already reversed
        $alreadyReversed = JournalEntry::where('reversed_of_journal_id', $journal->journal_id)->exists();
        if ($alreadyReversed) {
            throw new DomainException("Journal entry '{$journal->journal_number}' has already been reversed.");
        }

        $revDate = $reversalDate ?: now()->format('Y-m-d');
        $period = $this->resolveOpenPeriodForDate($revDate, 'reversal ');

        $baseCode = $this->currencyService->getBaseCurrencyCode();

        return DB::transaction(function () use ($journal, $revDate, $period, $reason, $userId, $baseCode) {
            $revNumber = $this->sequenceService->generateJournalNumber($journal->branch_id);

            $reversing = JournalEntry::create([
                'journal_number' => $revNumber,
                'journal_date' => $revDate,
                'fiscal_period_id' => $period->fiscal_period_id,
                'branch_id' => $journal->branch_id,
                'source_type' => 'REVERSAL',
                'source_id' => $journal->journal_id,
                'narration' => 'Reversal of ' . ($journal->journal_number ?: "#{$journal->journal_id}") . ($reason ? " - {$reason}" : ''),
                'status' => 'POSTED',
                'total_debit' => $journal->total_credit,
                'total_credit' => $journal->total_debit,
                'reversed_of_journal_id' => $journal->journal_id,
                'created_by' => $userId ?? Auth::id(),
                'posted_by' => $userId ?? Auth::id(),
                'posted_at' => now(),
            ]);

            foreach ($journal->lines as $line) {
                $lineCurrency = strtoupper(trim((string) ($line->currency_code ?: $baseCode))) ?: $baseCode;
                $isBase = $lineCurrency === $baseCode;

                JournalLine::create([
                    'journal_id' => $reversing->journal_id,
                    'account_id' => $line->account_id,
                    'supplier_id' => $line->supplier_id,
                    'customer_id' => $line->customer_id,
                    'currency_code' => $lineCurrency,
                    'exchange_rate' => $isBase ? 1.0 : ($line->exchange_rate ?: 1.0),
                    'foreign_debit' => $isBase ? null : $line->foreign_credit,
                    'foreign_credit' => $isBase ? null : $line->foreign_debit,
                    'debit' => $line->credit,
                    'credit' => $line->debit,
                    'narration' => 'Reversal: ' . ($line->narration ?: $journal->narration),
                    'tax_rate_id' => $line->tax_rate_id,
                    'tax_base' => $line->tax_base,
                    'tax_amount' => $line->tax_amount,
                    'vat_type' => $line->vat_type,
                ]);
            }

            $journal->update([
                'status' => 'REVERSED',
            ]);

            return $reversing->fresh(['lines.account', 'reversedOf', 'fiscalPeriod', 'branch']);
        });
    }

    /**
     * Validate journal entry header and lines (supporting base, foreign, adjustment_only, and tax capture fields).
     *
     * @param array $header
     * @param array $lines
     * @return array [$period, $validatedLines, $totalDebit, $totalCredit]
     */
    protected function validateEntryData(array $header, array $lines): array
    {
        $date = $header['journal_date'] ?? null;
        if (! $date) {
            throw new DomainException("Journal date is required.");
        }

        $dateStr = Carbon::parse($date)->format('Y-m-d');

        // Validate fiscal period
        $period = $this->resolveOpenPeriodForDate($dateStr);

        // Validate at least 2 lines
        if (count($lines) < 2) {
            throw new DomainException("A journal entry requires at least 2 lines.");
        }

        $baseCode = $this->currencyService->getBaseCurrencyCode();

        // Fetch accounts, currencies, and referenced tax rates
        $accountIds = array_filter(array_column($lines, 'account_id'));
        $accounts = ChartOfAccount::whereIn('account_id', $accountIds)->get()->keyBy('account_id');

        $taxRateIds = collect($lines)
            ->pluck('tax_rate_id')
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $taxRates = empty($taxRateIds)
            ? collect()
            : TaxVatRate::whereIn('tax_rate_id', $taxRateIds)->get()->keyBy('tax_rate_id');

        $currencyCodes = collect($lines)
            ->map(fn ($l) => strtoupper(trim((string) ($l['currency_code'] ?? $baseCode))) ?: $baseCode)
            ->push($baseCode)
            ->unique()
            ->values()
            ->all();
        $currencies = Currency::whereIn('currency_code', $currencyCodes)->get()->keyBy('currency_code');

        $validatedLines = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($lines as $index => $line) {
            $lineNum = $index + 1;
            $accountId = $line['account_id'] ?? null;

            if (! $accountId || ! isset($accounts[$accountId])) {
                throw new DomainException("Line {$lineNum}: Account is required and must exist.");
            }

            $account = $accounts[$accountId];

            if (! $account->is_active) {
                throw new DomainException("Line {$lineNum}: Account '{$account->account_code} - {$account->account_name}' is inactive and cannot be posted to.");
            }

            if ($account->is_group) {
                throw new DomainException("Line {$lineNum}: Account '{$account->account_code} - {$account->account_name}' is a header group account and cannot take journal lines.");
            }

            $currencyCode = strtoupper(trim((string) ($line['currency_code'] ?? $baseCode))) ?: $baseCode;
            $currency = $currencies->get($currencyCode);
            if (! $currency || ! $currency->is_active) {
                throw new DomainException("Line {$lineNum}: Currency '{$currencyCode}' is not configured or inactive.");
            }

            // Validate optional tax capture metadata
            $rawTaxRateId = $line['tax_rate_id'] ?? null;
            $taxRateId = ($rawTaxRateId !== null && $rawTaxRateId !== '') ? (int) $rawTaxRateId : null;
            $rawVatType = isset($line['vat_type']) ? strtoupper(trim((string) $line['vat_type'])) : '';
            $vatType = $rawVatType !== '' ? $rawVatType : null;

            if ($taxRateId !== null) {
                if (! $taxRates->has($taxRateId)) {
                    throw new DomainException("Line {$lineNum}: Tax rate ID {$taxRateId} does not exist.");
                }
                if (! in_array($vatType, ['OUTPUT', 'INPUT'], true)) {
                    throw new DomainException("Line {$lineNum}: VAT type must be OUTPUT or INPUT when tax_rate_id is provided.");
                }
            } elseif ($vatType !== null && ! in_array($vatType, ['OUTPUT', 'INPUT'], true)) {
                throw new DomainException("Line {$lineNum}: Invalid VAT type '{$vatType}'. Expected OUTPUT or INPUT.");
            }

            $taxBase = (isset($line['tax_base']) && $line['tax_base'] !== '')
                ? round((float) $line['tax_base'], 3)
                : null;
            $taxAmount = (isset($line['tax_amount']) && $line['tax_amount'] !== '')
                ? round((float) $line['tax_amount'], 3)
                : null;

            if (($taxBase !== null && $taxBase < 0) || ($taxAmount !== null && $taxAmount < 0)) {
                throw new DomainException("Line {$lineNum}: Tax base and tax amount must be stored as positive magnitudes.");
            }

            $supplierId = ! empty($line['supplier_id']) ? (int) $line['supplier_id'] : null;
            $customerId = ! empty($line['customer_id']) ? (int) $line['customer_id'] : null;

            $taxMeta = [
                'supplier_id' => $supplierId,
                'customer_id' => $customerId,
                'tax_rate_id' => $taxRateId,
                'tax_base' => $taxBase,
                'tax_amount' => $taxAmount,
                'vat_type' => $vatType,
            ];

            $isAdjustmentOnly = ! empty($line['adjustment_only']);

            if ($isAdjustmentOnly) {
                if ($currencyCode === $baseCode) {
                    throw new DomainException("Line {$lineNum}: Adjustment-only revaluation lines require a foreign currency.");
                }

                $rate = isset($line['exchange_rate']) ? round((float) $line['exchange_rate'], 6) : 0.0;
                if ($rate <= 0) {
                    throw new DomainException("Line {$lineNum}: Adjustment-only lines require a positive exchange rate.");
                }

                $fDebit = round((float) ($line['foreign_debit'] ?? 0), 3);
                $fCredit = round((float) ($line['foreign_credit'] ?? 0), 3);
                if (abs($fDebit) >= 0.0005 || abs($fCredit) >= 0.0005) {
                    throw new DomainException("Line {$lineNum}: Adjustment-only lines must have zero foreign amounts.");
                }

                $debit = round((float) ($line['debit'] ?? 0), 3);
                $credit = round((float) ($line['credit'] ?? 0), 3);
                if (($debit > 0 && $credit > 0) || ($debit <= 0 && $credit <= 0)) {
                    throw new DomainException("Line {$lineNum}: Adjustment-only line must have either a positive base debit OR credit.");
                }

                $totalDebit += $debit;
                $totalCredit += $credit;

                $validatedLines[] = array_merge([
                    'account_id' => $accountId,
                    'currency_code' => $currencyCode,
                    'exchange_rate' => $rate,
                    'foreign_debit' => 0.000,
                    'foreign_credit' => 0.000,
                    'debit' => $debit,
                    'credit' => $credit,
                    'narration' => $line['narration'] ?? null,
                ], $taxMeta);
                continue;
            }

            if ($currencyCode === $baseCode) {
                $debit = round((float) ($line['debit'] ?? 0), 3);
                $credit = round((float) ($line['credit'] ?? 0), 3);

                if (($debit > 0 && $credit > 0) || ($debit <= 0 && $credit <= 0)) {
                    throw new DomainException("Line {$lineNum}: Must have either a positive debit OR credit (not both, not zero).");
                }

                $totalDebit += $debit;
                $totalCredit += $credit;

                $validatedLines[] = array_merge([
                    'account_id' => $accountId,
                    'currency_code' => $baseCode,
                    'exchange_rate' => 1.0,
                    'foreign_debit' => null,
                    'foreign_credit' => null,
                    'debit' => $debit,
                    'credit' => $credit,
                    'narration' => $line['narration'] ?? null,
                ], $taxMeta);
                continue;
            }

            // Foreign currency line
            $fDebit = round((float) ($line['foreign_debit'] ?? 0), 3);
            $fCredit = round((float) ($line['foreign_credit'] ?? 0), 3);

            if (($fDebit > 0 && $fCredit > 0) || ($fDebit <= 0 && $fCredit <= 0)) {
                throw new DomainException("Line {$lineNum}: Must have either a positive foreign debit OR credit (not both, not zero).");
            }

            $hasOverrideRate = array_key_exists('exchange_rate', $line)
                && $line['exchange_rate'] !== null
                && $line['exchange_rate'] !== '';

            if ($hasOverrideRate) {
                $rate = round((float) $line['exchange_rate'], 6);
                if ($rate <= 0) {
                    throw new DomainException("Line {$lineNum}: Exchange rate must be greater than 0.");
                }
            } else {
                try {
                    $rate = $this->currencyService->getRate($currencyCode, $dateStr);
                } catch (DomainException $e) {
                    throw new DomainException("No active exchange rate for {$currencyCode} on or before {$dateStr}.", 0, $e);
                }
            }

            $calcDebit = $fDebit > 0 ? round($fDebit * $rate, 3) : 0.0;
            $calcCredit = $fCredit > 0 ? round($fCredit * $rate, 3) : 0.0;

            $explicitDebit = round((float) ($line['debit'] ?? 0), 3);
            $explicitCredit = round((float) ($line['credit'] ?? 0), 3);

            $debit = ($fDebit > 0 && $explicitDebit > 0 && abs($explicitDebit - $calcDebit) <= 0.05)
                ? $explicitDebit
                : $calcDebit;
            $credit = ($fCredit > 0 && $explicitCredit > 0 && abs($explicitCredit - $calcCredit) <= 0.05)
                ? $explicitCredit
                : $calcCredit;

            $totalDebit += $debit;
            $totalCredit += $credit;

            $validatedLines[] = array_merge([
                'account_id' => $accountId,
                'currency_code' => $currencyCode,
                'exchange_rate' => $rate,
                'foreign_debit' => $fDebit > 0 ? $fDebit : null,
                'foreign_credit' => $fCredit > 0 ? $fCredit : null,
                'debit' => $debit,
                'credit' => $credit,
                'narration' => $line['narration'] ?? null,
            ], $taxMeta);
        }

        $totalDebit = round($totalDebit, 3);
        $totalCredit = round($totalCredit, 3);

        if (abs($totalDebit - $totalCredit) >= 0.001) {
            $debitFmt = number_format($totalDebit, 3);
            $creditFmt = number_format($totalCredit, 3);
            $diffFmt = number_format(abs($totalDebit - $totalCredit), 3);
            throw new DomainException("Journal entry is not balanced. Total Debits: {$debitFmt}, Total Credits: {$creditFmt} (Difference: {$diffFmt}).");
        }

        return [$period, $validatedLines, $totalDebit, $totalCredit];
    }

    /**
     * Resolve an OPEN fiscal period covering the given date, throwing a clear error if closed or missing.
     *
     * @throws DomainException
     */
    protected function resolveOpenPeriodForDate(string $dateStr, string $dateLabelPrefix = ''): FiscalPeriod
    {
        $period = FiscalPeriod::with('fiscalYear')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->orderByRaw("CASE WHEN UPPER(status) = 'OPEN' THEN 0 ELSE 1 END")
            ->first();

        if (! $period) {
            throw new DomainException("No open fiscal period found for {$dateLabelPrefix}date {$dateStr} (no fiscal period covers this date).");
        }

        if (! $period->isOpen()) {
            throw new DomainException("No open fiscal period found for {$dateLabelPrefix}date {$dateStr}: period '{$period->period_name}' is {$period->status}.");
        }

        if ($period->fiscalYear && ! $period->fiscalYear->isOpen()) {
            throw new DomainException("No open fiscal period found for {$dateLabelPrefix}date {$dateStr}: fiscal year '{$period->fiscalYear->year_name}' is {$period->fiscalYear->status}.");
        }

        return $period;
    }
}
