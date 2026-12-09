<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\BankReconciliation;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BankReconciliationService
{
    /**
     * Compute book balance, prior cleared balance, ticked lines, difference, and outstanding proof
     * for a given bank account as of $statementDate.
     *
     * @param  array<int, int|string>  $tickedLineIds
     * @return array<string, mixed>
     */
    public function computeSnapshot(
        BankAccount $bankAccount,
        string $statementDate,
        float $statementBalance,
        array $tickedLineIds = [],
        ?BankReconciliation $existingReconciliation = null
    ): array {
        $asOf = Carbon::parse($statementDate)->toDateString();
        $stmtBal = $this->cleanZero(round($statementBalance, 3));
        $tickedSet = array_values(array_unique(array_map('intval', $tickedLineIds)));

        $isViewingFinal = $existingReconciliation !== null && $existingReconciliation->isFinal();

        $earlierFinalIds = DB::table('bank_reconciliation_items as bri')
            ->join('bank_reconciliations as br', 'br.id', '=', 'bri.reconciliation_id')
            ->where('br.status', 'FINAL')
            ->where('br.bank_account_id', $bankAccount->bank_account_id)
            ->when($isViewingFinal, fn ($q) => $q->where('br.id', '<', $existingReconciliation->id))
            ->pluck('bri.journal_line_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allLedgerLines = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.journal_id', '=', 'jl.journal_id')
            ->where('jl.account_id', $bankAccount->gl_account_id)
            ->whereIn('je.status', ['POSTED', 'REVERSED'])
            ->whereDate('je.journal_date', '<=', $asOf)
            ->select([
                'jl.journal_line_id',
                'jl.journal_id',
                'jl.debit',
                'jl.credit',
                'jl.narration as line_narration',
                'je.journal_date',
                'je.journal_number',
                'je.source_type',
                'je.status',
                'je.cheque_no',
                'je.payee_name',
                'je.narration as entry_narration',
            ])
            ->orderBy('je.journal_date')
            ->orderBy('je.journal_id')
            ->orderBy('jl.journal_line_id')
            ->get();

        $bookBalance = 0.0;
        $priorCleared = 0.0;
        $tickedNet = 0.0;
        $outstandingDeposits = 0.0;
        $unpresentedPayments = 0.0;

        $unreconciledRows = collect();
        $clearedThisTimeRows = collect();
        $outstandingDepositRows = collect();
        $unpresentedPaymentRows = collect();

        foreach ($allLedgerLines as $row) {
            $lineId = (int) $row->journal_line_id;
            $debit = round((float) $row->debit, 3);
            $credit = round((float) $row->credit, 3);
            $signed = round($debit - $credit, 3);

            $bookBalance = round($bookBalance + $signed, 3);

            if (in_array($lineId, $earlierFinalIds, true)) {
                $priorCleared = round($priorCleared + $signed, 3);

                continue;
            }

            $item = [
                'journal_line_id' => $lineId,
                'journal_id' => (int) $row->journal_id,
                'journal_date' => Carbon::parse($row->journal_date)->format('Y-m-d'),
                'journal_number' => $row->journal_number ?: ("#{$row->journal_id}"),
                'source_type' => $row->source_type,
                'status' => $row->status,
                'cheque_no' => $row->cheque_no,
                'payee_name' => $row->payee_name,
                'narration' => $row->line_narration ?: $row->entry_narration ?: '',
                'debit' => $debit,
                'credit' => $credit,
                'signed_amount' => $signed,
            ];

            $unreconciledRows->push($item);

            if (in_array($lineId, $tickedSet, true)) {
                $tickedNet = round($tickedNet + $signed, 3);
                $clearedThisTimeRows->push($item);
            } else {
                if ($debit >= 0.0005) {
                    $outstandingDeposits = round($outstandingDeposits + $debit, 3);
                    $outstandingDepositRows->push($item);
                }
                if ($credit >= 0.0005) {
                    $unpresentedPayments = round($unpresentedPayments + $credit, 3);
                    $unpresentedPaymentRows->push($item);
                }
            }
        }

        $bookBalance = $this->cleanZero($bookBalance);
        $priorCleared = $this->cleanZero($priorCleared);
        $tickedNet = $this->cleanZero($tickedNet);
        $clearedBalance = $this->cleanZero(round($priorCleared + $tickedNet, 3));
        $difference = $this->cleanZero(round($stmtBal - $clearedBalance, 3));
        $outstandingDeposits = $this->cleanZero($outstandingDeposits);
        $unpresentedPayments = $this->cleanZero($unpresentedPayments);
        $adjustedBankBalance = $this->cleanZero(round($stmtBal + $outstandingDeposits - $unpresentedPayments, 3));

        return [
            'statement_date' => $asOf,
            'statement_balance' => $stmtBal,
            'book_balance' => $bookBalance,
            'prior_cleared_balance' => $priorCleared,
            'ticked_net' => $tickedNet,
            'cleared_balance' => $clearedBalance,
            'difference' => $difference,
            'is_balanced' => abs($difference) < 0.0005,
            'outstanding_deposits' => $outstandingDeposits,
            'unpresented_payments' => $unpresentedPayments,
            'adjusted_bank_balance' => $adjustedBankBalance,
            'unreconciled_lines' => $unreconciledRows,
            'cleared_lines' => $clearedThisTimeRows,
            'outstanding_deposit_rows' => $outstandingDepositRows,
            'unpresented_payment_rows' => $unpresentedPaymentRows,
        ];
    }

    protected function cleanZero(float $value): float
    {
        return abs($value) < 0.0005 ? 0.0 : round($value, 3);
    }
}
