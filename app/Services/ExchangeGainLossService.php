<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class ExchangeGainLossService
{
    public function __construct(
        protected CurrencyService $currencyService,
        protected JournalService $journalService,
        protected AccountMappingService $accountMappingService
    ) {}

    /**
     * Calculate realized exchange gain or loss upon settlement.
     *
     * RECEIVABLE: gain_loss = settlement_base - original_base (higher settlement rate = gain)
     * PAYABLE:    gain_loss = original_base - settlement_base (lower settlement rate = gain)
     *
     * @param string $kind
     * @param string $currency
     * @param float $foreignAmount
     * @param float $originalRate
     * @param float $settlementRate
     * @return array{original_base: float, settlement_base: float, gain_loss: float, is_gain: bool}
     */
    public function realized(
        string $kind,
        string $currency,
        float $foreignAmount,
        float $originalRate,
        float $settlementRate
    ): array {
        $normalizedKind = strtoupper(trim($kind));
        if (! in_array($normalizedKind, ['RECEIVABLE', 'PAYABLE'], true)) {
            throw new DomainException("Invalid realized gain/loss kind '{$kind}'. Expected RECEIVABLE or PAYABLE.");
        }

        if ($foreignAmount < 0 || $originalRate <= 0 || $settlementRate <= 0) {
            throw new DomainException('Foreign amount must be non-negative and exchange rates must be greater than zero.');
        }

        unset($currency);

        $originalBase = round($foreignAmount * $originalRate, 3);
        $settlementBase = round($foreignAmount * $settlementRate, 3);

        $rawDiff = $normalizedKind === 'RECEIVABLE'
            ? ($settlementBase - $originalBase)
            : ($originalBase - $settlementBase);

        $gainLoss = round($rawDiff, 3);
        if (abs($gainLoss) < 0.0005) {
            $gainLoss = 0.0;
        }

        return [
            'original_base' => $originalBase,
            'settlement_base' => $settlementBase,
            'gain_loss' => $gainLoss,
            'is_gain' => $gainLoss > 0,
        ];
    }

    /**
     * Build a single journal line for realized Exchange Gain/Loss (credit when gain, debit when loss).
     * Returns null when |gain_loss| < 0.0005.
     *
     * @param float $gainLoss
     * @param string|null $narration
     * @return array|null
     */
    public function realizedLine(float $gainLoss, ?string $narration = null): ?array
    {
        if (abs($gainLoss) < 0.0005) {
            return null;
        }

        $account = $this->resolveExchangeGainLossAccount();
        $amount = round(abs($gainLoss), 3);

        return [
            'account_id' => $account->account_id,
            'currency_code' => $this->currencyService->getBaseCurrencyCode(),
            'debit' => $gainLoss < 0 ? $amount : 0.0,
            'credit' => $gainLoss > 0 ? $amount : 0.0,
            'narration' => $narration ?? ($gainLoss > 0 ? 'Realized foreign exchange gain' : 'Realized foreign exchange loss'),
        ];
    }

    /**
     * Preview unrealized exchange gain/loss adjustments per monetary balance-sheet account as of a date.
     * Includes only foreign-currency accounts whose type is ASSET or LIABILITY AND mapped in account_mappings
     * as RECEIVABLE, PAYABLE, CASH, or BANK for any module.
     *
     * @param string $asOfDate
     * @return array<int, array>
     */
    public function revaluationPreview(string $asOfDate): array
    {
        $dateStr = Carbon::parse($asOfDate)->format('Y-m-d');
        $baseCode = $this->currencyService->getBaseCurrencyCode();

        $monetaryAccountIds = $this->accountMappingService->accountIdsForKeys([
            'RECEIVABLE',
            'PAYABLE',
            'CASH',
            'BANK',
        ]);

        if (empty($monetaryAccountIds)) {
            return [];
        }

        $groupedRows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
            ->whereIn('journal_entries.status', ['POSTED', 'REVERSED'])
            ->whereDate('journal_entries.journal_date', '<=', $dateStr)
            ->where('journal_lines.currency_code', '!=', $baseCode)
            ->whereIn('journal_lines.account_id', $monetaryAccountIds)
            ->groupBy('journal_lines.account_id', 'journal_lines.currency_code')
            ->selectRaw('
                journal_lines.account_id,
                journal_lines.currency_code,
                COALESCE(SUM(COALESCE(journal_lines.foreign_debit, 0)), 0) - COALESCE(SUM(COALESCE(journal_lines.foreign_credit, 0)), 0) as foreign_net,
                COALESCE(SUM(journal_lines.debit), 0) - COALESCE(SUM(journal_lines.credit), 0) as booked_base_net
            ')
            ->get();

        if ($groupedRows->isEmpty()) {
            return [];
        }

        $accounts = ChartOfAccount::with('accountType')
            ->whereIn('account_id', $groupedRows->pluck('account_id')->unique()->all())
            ->get()
            ->keyBy('account_id');

        $rateCache = [];
        $preview = [];

        foreach ($groupedRows as $row) {
            $account = $accounts->get($row->account_id);
            $typeCode = strtoupper((string) ($account?->accountType?->type_code ?? ''));
            if (! $account || ! in_array($typeCode, ['ASSET', 'LIABILITY'], true)) {
                continue;
            }

            $currencyCode = strtoupper(trim((string) $row->currency_code));
            if ($currencyCode === '' || $currencyCode === $baseCode) {
                continue;
            }

            if (! array_key_exists($currencyCode, $rateCache)) {
                $rateCache[$currencyCode] = $this->currencyService->getRate($currencyCode, $dateStr);
            }

            $rate = (float) $rateCache[$currencyCode];
            $foreignNet = round((float) $row->foreign_net, 3);
            $bookedBaseNet = round((float) $row->booked_base_net, 3);
            $revaluedBase = round($foreignNet * $rate, 3);
            $adjustment = round($revaluedBase - $bookedBaseNet, 3);

            if (abs($adjustment) < 0.0005) {
                continue;
            }

            $preview[] = [
                'account_id' => (int) $row->account_id,
                'account_code' => $account->account_code ?? '',
                'account_name' => $account->account_name ?? '',
                'normal_balance' => $account->accountType?->normal_balance ?? 'DEBIT',
                'currency_code' => $currencyCode,
                'exchange_rate' => $rate,
                'foreign_net' => $foreignNet,
                'booked_base_net' => $bookedBaseNet,
                'revalued_base' => $revaluedBase,
                'adjustment' => $adjustment,
                'is_gain' => $adjustment > 0,
            ];
        }

        usort($preview, function ($a, $b) {
            return [$a['account_code'], $a['currency_code']] <=> [$b['account_code'], $b['currency_code']];
        });

        return $preview;
    }

    /**
     * Create and post a revaluation journal entry as of the given date.
     * Returns null when there is nothing to adjust.
     *
     * @param string $asOfDate
     * @param int|null $userId
     * @param int|null $branchId
     * @return JournalEntry|null
     */
    public function postRevaluation(string $asOfDate, ?int $userId = null, ?int $branchId = null): ?JournalEntry
    {
        $dateStr = Carbon::parse($asOfDate)->format('Y-m-d');

        $alreadyExists = JournalEntry::where('source_type', 'REVALUATION')
            ->whereDate('journal_date', $dateStr)
            ->where('status', '!=', 'REVERSED')
            ->exists();

        if ($alreadyExists) {
            throw new DomainException("A revaluation journal for {$dateStr} already exists.");
        }

        $rows = $this->revaluationPreview($dateStr);
        if (empty($rows)) {
            return null;
        }

        return DB::transaction(function () use ($dateStr, $rows, $userId, $branchId) {
            $lines = [];
            $totalAdjustment = 0.0;

            foreach ($rows as $row) {
                $adj = round((float) $row['adjustment'], 3);
                $totalAdjustment += $adj;

                $lines[] = [
                    'account_id' => (int) $row['account_id'],
                    'currency_code' => $row['currency_code'],
                    'exchange_rate' => (float) $row['exchange_rate'],
                    'foreign_debit' => 0.0,
                    'foreign_credit' => 0.0,
                    'debit' => $adj > 0 ? $adj : 0.0,
                    'credit' => $adj < 0 ? abs($adj) : 0.0,
                    'adjustment_only' => true,
                    'narration' => "Revaluation {$row['currency_code']} @ " . number_format((float) $row['exchange_rate'], 6),
                ];
            }

            $netGainLoss = round($totalAdjustment, 3);
            if (abs($netGainLoss) >= 0.0005) {
                $gainLossAccount = $this->resolveExchangeGainLossAccount();
                $absAmount = round(abs($netGainLoss), 3);

                $lines[] = [
                    'account_id' => $gainLossAccount->account_id,
                    'currency_code' => $this->currencyService->getBaseCurrencyCode(),
                    'debit' => $netGainLoss < 0 ? $absAmount : 0.0,
                    'credit' => $netGainLoss > 0 ? $absAmount : 0.0,
                    'narration' => $netGainLoss > 0
                        ? "Unrealized exchange gain as at {$dateStr}"
                        : "Unrealized exchange loss as at {$dateStr}",
                ];
            }

            $draft = $this->journalService->createDraft([
                'journal_date' => $dateStr,
                'branch_id' => $branchId,
                'source_type' => 'REVALUATION',
                'narration' => "Unrealized exchange gain/loss revaluation as at {$dateStr}",
            ], $lines, $userId);

            return $this->journalService->post($draft, $userId);
        });
    }

    /**
     * Resolve the Exchange Gain/Loss posting account from AccountMappingService.
     */
    protected function resolveExchangeGainLossAccount(): ChartOfAccount
    {
        return $this->accountMappingService->account('GENERAL', 'EXCHANGE_GAIN_LOSS');
    }
}
