<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LedgerService
{
    public function __construct(
        protected CurrencyService $currencyService
    ) {}

    /**
     * Calculate general ledger movements, opening, running, and closing balances for an account.
     *
     * @param int $accountId
     * @param string|\DateTimeInterface $from
     * @param string|\DateTimeInterface $to
     * @return array
     */
    public function accountLedger(int $accountId, string|\DateTimeInterface $from, string|\DateTimeInterface $to): array
    {
        $account = ChartOfAccount::with('accountType')->findOrFail($accountId);
        $normalBalance = strtoupper((string) ($account->accountType?->normal_balance ?? 'DEBIT'));
        $baseCode = $this->currencyService->getBaseCurrencyCode();

        $fromDate = Carbon::parse($from)->format('Y-m-d');
        $toDate = Carbon::parse($to)->format('Y-m-d');

        // Include POSTED and REVERSED entries; exclude DRAFT entries.
        // A REVERSED original and its POSTED reversing entry both appear and net to zero.
        $postedStatuses = ['POSTED', 'REVERSED'];

        $openingRow = DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
            ->where('journal_lines.account_id', $accountId)
            ->whereIn('journal_entries.status', $postedStatuses)
            ->whereDate('journal_entries.journal_date', '<', $fromDate)
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as total_debit, COALESCE(SUM(journal_lines.credit), 0) as total_credit')
            ->first();

        $openingDebit = round((float) ($openingRow->total_debit ?? 0), 3);
        $openingCredit = round((float) ($openingRow->total_credit ?? 0), 3);
        $openingBalance = $this->computeSignedBalance($openingDebit, $openingCredit, $normalBalance);
        $openingSide = $this->balanceSide($openingBalance, $normalBalance);

        $rows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
            ->where('journal_lines.account_id', $accountId)
            ->whereIn('journal_entries.status', $postedStatuses)
            ->whereDate('journal_entries.journal_date', '>=', $fromDate)
            ->whereDate('journal_entries.journal_date', '<=', $toDate)
            ->orderBy('journal_entries.journal_date')
            ->orderBy('journal_entries.journal_id')
            ->orderBy('journal_lines.journal_line_id')
            ->select([
                'journal_lines.journal_line_id',
                'journal_lines.journal_id',
                'journal_lines.currency_code',
                'journal_lines.exchange_rate',
                'journal_lines.foreign_debit',
                'journal_lines.foreign_credit',
                'journal_lines.debit',
                'journal_lines.credit',
                'journal_lines.narration as line_narration',
                'journal_entries.journal_number',
                'journal_entries.journal_date',
                'journal_entries.source_type',
                'journal_entries.status',
                'journal_entries.narration as entry_narration',
            ])
            ->get();

        $running = $openingBalance;
        $periodDebit = 0.0;
        $periodCredit = 0.0;
        $lines = [];

        foreach ($rows as $row) {
            $debit = round((float) $row->debit, 3);
            $credit = round((float) $row->credit, 3);

            $periodDebit = round($periodDebit + $debit, 3);
            $periodCredit = round($periodCredit + $credit, 3);

            $delta = $normalBalance === 'CREDIT' ? ($credit - $debit) : ($debit - $credit);
            $running = $this->normalizeZero(round($running + $delta, 3));

            $narration = trim((string) ($row->line_narration ?: $row->entry_narration ?: ''));
            if ($narration === '') {
                $narration = '—';
            }

            $currencyCode = strtoupper(trim((string) ($row->currency_code ?: $baseCode))) ?: $baseCode;
            $exchangeRate = round((float) ($row->exchange_rate ?? 1.0), 6);
            $foreignAmount = null;
            if ($currencyCode !== $baseCode) {
                $fDebit = round((float) ($row->foreign_debit ?? 0), 3);
                $fCredit = round((float) ($row->foreign_credit ?? 0), 3);
                $foreignAmount = $fDebit > 0 ? $fDebit : ($fCredit > 0 ? $fCredit : 0.0);
            }

            $lines[] = [
                'journal_line_id' => (int) $row->journal_line_id,
                'journal_id' => (int) $row->journal_id,
                'journal_date' => Carbon::parse($row->journal_date)->format('Y-m-d'),
                'journal_number' => $row->journal_number,
                'source_type' => $row->source_type,
                'status' => $row->status,
                'narration' => $narration,
                'entry_narration' => $row->entry_narration,
                'line_narration' => $row->line_narration,
                'currency_code' => $currencyCode,
                'foreign_amount' => $foreignAmount,
                'exchange_rate' => $exchangeRate,
                'debit' => $debit,
                'credit' => $credit,
                'running_balance' => $running,
                'running_side' => $this->balanceSide($running, $normalBalance),
            ];
        }

        $closingBalance = $this->normalizeZero(
            $normalBalance === 'CREDIT'
                ? round($openingBalance + $periodCredit - $periodDebit, 3)
                : round($openingBalance + $periodDebit - $periodCredit, 3)
        );
        $closingSide = $this->balanceSide($closingBalance, $normalBalance);

        return [
            'account' => $account,
            'base_currency' => $baseCode,
            'normal_balance' => $normalBalance,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'opening_debit' => $openingDebit,
            'opening_credit' => $openingCredit,
            'opening_balance' => $openingBalance,
            'opening_side' => $openingSide,
            'lines' => $lines,
            'period_debit' => $periodDebit,
            'period_credit' => $periodCredit,
            'closing_balance' => $closingBalance,
            'closing_side' => $closingSide,
        ];
    }

    protected function computeSignedBalance(float $debit, float $credit, string $normalBalance): float
    {
        $val = $normalBalance === 'CREDIT'
            ? round($credit - $debit, 3)
            : round($debit - $credit, 3);

        return $this->normalizeZero($val);
    }

    protected function balanceSide(float $signedBalance, string $normalBalance): string
    {
        if ($normalBalance === 'CREDIT') {
            return $signedBalance >= 0 ? 'Cr' : 'Dr';
        }

        return $signedBalance >= 0 ? 'Dr' : 'Cr';
    }

    protected function normalizeZero(float $value): float
    {
        return abs($value) < 0.0005 ? 0.0 : $value;
    }
}
