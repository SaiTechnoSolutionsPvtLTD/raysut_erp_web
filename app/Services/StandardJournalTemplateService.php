<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\StandardJournalTemplate;
use App\Models\StandardJournalTemplateLine;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StandardJournalTemplateService
{
    public function __construct(
        protected JournalService $journalService,
        protected CurrencyService $currencyService
    ) {}

    /**
     * Validate and save (create or update) a Standard Journal Voucher template.
     *
     * @param  StandardJournalTemplate|null  $existing
     * @param  array<string, mixed>  $header
     * @param  array<int, array<string, mixed>>  $lines
     * @param  int|null  $userId
     */
    public function saveTemplate(
        ?StandardJournalTemplate $existing,
        array $header,
        array $lines,
        ?int $userId = null
    ): StandardJournalTemplate {
        $code = strtoupper(trim((string) ($header['template_code'] ?? '')));
        $name = trim((string) ($header['template_name'] ?? ''));

        if ($code === '') {
            throw new DomainException('Template code is required.');
        }

        if ($name === '') {
            throw new DomainException('Template name is required.');
        }

        $duplicateQuery = StandardJournalTemplate::where('template_code', $code);
        if ($existing) {
            $duplicateQuery->where('template_id', '!=', $existing->template_id);
        }
        if ($duplicateQuery->exists()) {
            throw new DomainException("Template code '{$code}' already exists.");
        }

        $validatedLines = $this->validateTemplateLines($lines);
        $actorId = $userId ?? Auth::id();
        $branchId = ! empty($header['branch_id']) ? (int) $header['branch_id'] : null;
        $isActive = array_key_exists('is_active', $header) ? (bool) $header['is_active'] : true;
        $narration = isset($header['narration']) && trim((string) $header['narration']) !== ''
            ? trim((string) $header['narration'])
            : null;

        return DB::transaction(function () use ($existing, $code, $name, $narration, $branchId, $isActive, $validatedLines, $actorId) {
            if ($existing) {
                $existing->lines()->delete();
                $existing->update([
                    'template_code' => $code,
                    'template_name' => $name,
                    'narration' => $narration,
                    'branch_id' => $branchId,
                    'is_active' => $isActive,
                    'updated_by' => $actorId,
                ]);
                $template = $existing;
            } else {
                $template = StandardJournalTemplate::create([
                    'template_code' => $code,
                    'template_name' => $name,
                    'narration' => $narration,
                    'branch_id' => $branchId,
                    'is_active' => $isActive,
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]);
            }

            foreach ($validatedLines as $index => $line) {
                StandardJournalTemplateLine::create([
                    'template_id' => $template->template_id,
                    'line_order' => $index + 1,
                    'account_id' => $line['account_id'],
                    'side' => $line['side'],
                    'currency_code' => $line['currency_code'],
                    'default_amount' => $line['default_amount'],
                    'narration' => $line['narration'],
                ]);
            }

            return $template->fresh(['lines.account', 'branch', 'creator', 'updater']);
        });
    }

    /**
     * Toggle template active status (deactivate instead of deleting used templates).
     */
    public function toggleActive(StandardJournalTemplate $template, ?int $userId = null): StandardJournalTemplate
    {
        $template->update([
            'is_active' => ! $template->is_active,
            'updated_by' => $userId ?? Auth::id(),
        ]);

        return $template->fresh(['lines.account', 'branch']);
    }

    /**
     * Delete a template only if no SJV journal entry has been generated from it.
     */
    public function deleteTemplate(StandardJournalTemplate $template): void
    {
        if ($template->isUsed()) {
            throw new DomainException("Template '{$template->template_code}' has already been used to post journal entries and cannot be deleted. Deactivate it instead.");
        }

        DB::transaction(function () use ($template) {
            $template->lines()->delete();
            $template->delete();
        });
    }

    /**
     * Create a draft and post an SJV journal entry through JournalService.
     *
     * @param  StandardJournalTemplate  $template
     * @param  array<string, mixed>  $header
     * @param  array<int, array<string, mixed>>  $lineInputs
     * @param  int|null  $userId
     */
    public function postFromTemplate(
        StandardJournalTemplate $template,
        array $header,
        array $lineInputs,
        ?int $userId = null
    ): JournalEntry {
        $template->loadMissing('lines');

        if (! $template->is_active) {
            throw new DomainException("Template '{$template->template_code}' is inactive and cannot be used for posting.");
        }

        $baseCode = $this->currencyService->getBaseCurrencyCode();
        $date = $header['journal_date'] ?? null;
        $branchId = array_key_exists('branch_id', $header)
            ? (! empty($header['branch_id']) ? (int) $header['branch_id'] : null)
            : $template->branch_id;

        $narration = trim((string) ($header['narration'] ?? ''));
        if ($narration === '') {
            $narration = $template->narration ?: "SJV {$template->template_code} — {$template->template_name}";
        }

        $journalLines = [];
        foreach ($lineInputs as $line) {
            $side = strtoupper(trim((string) ($line['side'] ?? 'DEBIT')));
            if (! in_array($side, ['DEBIT', 'CREDIT'], true)) {
                throw new DomainException("Invalid line side '{$side}'. Expected DEBIT or CREDIT.");
            }

            $code = strtoupper(trim((string) ($line['currency_code'] ?? $baseCode))) ?: $baseCode;
            $amount = round((float) ($line['amount'] ?? 0), 3);
            $lineNarration = isset($line['narration']) && trim((string) $line['narration']) !== ''
                ? trim((string) $line['narration'])
                : null;

            if ($code === $baseCode) {
                $journalLines[] = [
                    'account_id' => ! empty($line['account_id']) ? (int) $line['account_id'] : null,
                    'currency_code' => $baseCode,
                    'debit' => $side === 'DEBIT' ? $amount : 0.0,
                    'credit' => $side === 'CREDIT' ? $amount : 0.0,
                    'narration' => $lineNarration,
                ];
            } else {
                $payload = [
                    'account_id' => ! empty($line['account_id']) ? (int) $line['account_id'] : null,
                    'currency_code' => $code,
                    'foreign_debit' => $side === 'DEBIT' ? $amount : 0.0,
                    'foreign_credit' => $side === 'CREDIT' ? $amount : 0.0,
                    'narration' => $lineNarration,
                ];
                if (isset($line['exchange_rate']) && $line['exchange_rate'] !== '' && $line['exchange_rate'] !== null) {
                    $payload['exchange_rate'] = (float) $line['exchange_rate'];
                }
                $journalLines[] = $payload;
            }
        }

        $journalHeader = [
            'journal_date' => $date,
            'branch_id' => $branchId,
            'source_type' => 'SJV',
            'source_id' => $template->template_id,
            'reference_no' => $template->template_code,
            'narration' => $narration,
        ];

        $actorId = $userId ?? Auth::id();

        return DB::transaction(function () use ($journalHeader, $journalLines, $actorId) {
            $draft = $this->journalService->createDraft($journalHeader, $journalLines, $actorId);

            return $this->journalService->post($draft, $actorId);
        });
    }

    /**
     * Validate template lines; default amounts are checked for balance only when given.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function validateTemplateLines(array $lines): array
    {
        if (count($lines) < 2) {
            throw new DomainException('A standard journal template requires at least 2 lines.');
        }

        $baseCode = $this->currencyService->getBaseCurrencyCode();
        $accountIds = array_filter(array_column($lines, 'account_id'));
        $accounts = ChartOfAccount::whereIn('account_id', $accountIds)->get()->keyBy('account_id');

        $currencyCodes = collect($lines)
            ->map(fn ($l) => strtoupper(trim((string) ($l['currency_code'] ?? $baseCode))) ?: $baseCode)
            ->push($baseCode)
            ->unique()
            ->values()
            ->all();
        $currencies = Currency::whereIn('currency_code', $currencyCodes)->get()->keyBy('currency_code');

        $validated = [];
        $hasDebitSide = false;
        $hasCreditSide = false;
        $hasAnyDefaultAmount = false;
        $defaultedCurrencies = [];

        foreach ($lines as $index => $line) {
            $lineNum = $index + 1;
            $accountId = $line['account_id'] ?? null;

            if (! $accountId || ! isset($accounts[$accountId])) {
                throw new DomainException("Line {$lineNum}: Posting account is required and must exist.");
            }

            $account = $accounts[$accountId];
            if (! $account->is_active) {
                throw new DomainException("Line {$lineNum}: Account '{$account->account_code} - {$account->account_name}' is inactive.");
            }
            if ($account->is_group) {
                throw new DomainException("Line {$lineNum}: Account '{$account->account_code} - {$account->account_name}' is a header group account and cannot take journal lines.");
            }

            $side = strtoupper(trim((string) ($line['side'] ?? '')));
            if (! in_array($side, ['DEBIT', 'CREDIT'], true)) {
                throw new DomainException("Line {$lineNum}: Side must be DEBIT or CREDIT.");
            }
            if ($side === 'DEBIT') {
                $hasDebitSide = true;
            } else {
                $hasCreditSide = true;
            }

            $currencyCode = strtoupper(trim((string) ($line['currency_code'] ?? $baseCode))) ?: $baseCode;
            $currency = $currencies->get($currencyCode);
            if (! $currency || ! $currency->is_active) {
                throw new DomainException("Line {$lineNum}: Currency '{$currencyCode}' is not configured or inactive.");
            }

            $rawAmount = $line['default_amount'] ?? null;
            $defaultAmount = null;
            if ($rawAmount !== null && $rawAmount !== '') {
                $numeric = round((float) $rawAmount, 3);
                if ($numeric < 0) {
                    throw new DomainException("Line {$lineNum}: Default amount cannot be negative.");
                }
                if ($numeric > 0) {
                    $defaultAmount = $numeric;
                    $hasAnyDefaultAmount = true;
                    $defaultedCurrencies[] = $currencyCode;
                }
            }

            $lineNarration = isset($line['narration']) && trim((string) $line['narration']) !== ''
                ? trim((string) $line['narration'])
                : null;

            $validated[] = [
                'account_id' => (int) $accountId,
                'side' => $side,
                'currency_code' => $currencyCode,
                'default_amount' => $defaultAmount,
                'narration' => $lineNarration,
            ];
        }

        if (! $hasDebitSide || ! $hasCreditSide) {
            throw new DomainException('A standard journal template must include at least one Debit line and one Credit line.');
        }

        // Balance validation applies only when default amounts are provided.
        if ($hasAnyDefaultAmount) {
            $uniqueDefaultCurrencies = array_values(array_unique($defaultedCurrencies));
            $rateCache = [$baseCode => 1.0];
            $totalDebit = 0.0;
            $totalCredit = 0.0;

            foreach ($validated as $line) {
                if ($line['default_amount'] === null) {
                    continue;
                }

                $code = $line['currency_code'];
                if (! array_key_exists($code, $rateCache)) {
                    try {
                        $rateCache[$code] = $this->currencyService->getRate($code);
                    } catch (DomainException $e) {
                        if (count($uniqueDefaultCurrencies) === 1) {
                            // Single foreign currency with no rate yet: verify parity directly in that currency.
                            $rateCache[$code] = 1.0;
                        } else {
                            throw new DomainException("Cannot validate mixed-currency template balance: {$e->getMessage()}", 0, $e);
                        }
                    }
                }

                $baseAmount = round($line['default_amount'] * $rateCache[$code], 3);
                if ($line['side'] === 'DEBIT') {
                    $totalDebit += $baseAmount;
                } else {
                    $totalCredit += $baseAmount;
                }
            }

            $totalDebit = round($totalDebit, 3);
            $totalCredit = round($totalCredit, 3);

            if (abs($totalDebit - $totalCredit) >= 0.001) {
                $debitFmt = number_format($totalDebit, 3);
                $creditFmt = number_format($totalCredit, 3);
                $diffFmt = number_format(abs($totalDebit - $totalCredit), 3);
                throw new DomainException("Template default amounts must balance when provided. Total Debits: {$debitFmt}, Total Credits: {$creditFmt} (Difference: {$diffFmt}).");
            }
        }

        return $validated;
    }
}
