<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class AccountsDashboard extends Component
{
    use AuthorizesRequests, HasFinanceNotifications;

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
    }

    public function refreshDashboard(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->notifySuccess('Dashboard Refreshed', 'Accounts overview data has been updated.');
    }

    public function render()
    {
        $this->authorize('viewAny', JournalEntry::class);

        $today = now()->format('Y-m-d');

        // 1. Current open fiscal period containing today
        $currentPeriod = FiscalPeriod::where('status', 'OPEN')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->first();

        // 2. KPI Metrics (aggregate queries)
        $postedInPeriodCount = $currentPeriod
            ? JournalEntry::where('status', 'POSTED')
                ->where('fiscal_period_id', $currentPeriod->fiscal_period_id)
                ->count()
            : 0;

        $draftCount = JournalEntry::where('status', 'DRAFT')->count();

        $activePostingAccountsCount = ChartOfAccount::where('is_group', false)
            ->where('is_active', true)
            ->count();

        $bookTotals = DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_id', '=', 'journal_entries.journal_id')
            ->whereIn('journal_entries.status', ['POSTED', 'REVERSED'])
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as total_debit, COALESCE(SUM(journal_lines.credit), 0) as total_credit')
            ->first();

        $booksDebit = round((float) ($bookTotals->total_debit ?? 0), 3);
        $booksCredit = round((float) ($bookTotals->total_credit ?? 0), 3);
        $booksDiff = round(abs($booksDebit - $booksCredit), 3);
        $isBooksBalanced = $booksDiff < 0.001;

        // 3. Latest active exchange rates for GBP, EUR, USD
        $codes = ['GBP', 'EUR', 'USD'];
        $currencies = Currency::whereIn('currency_code', $codes)->get()->keyBy('currency_code');
        $exchangeRateCards = [];
        foreach ($codes as $code) {
            $latest = ExchangeRate::active()
                ->forCurrency($code)
                ->orderByDesc('rate_date')
                ->orderByDesc('exchange_rate_id')
                ->first();

            $curr = $currencies->get($code);

            $exchangeRateCards[] = [
                'currency_code' => $code,
                'currency_name' => $curr?->currency_name ?? $code,
                'rate_to_base' => $latest ? (float) $latest->rate_to_base : null,
                'rate_date' => $latest?->rate_date?->format('d M Y'),
            ];
        }

        // 4. Recent 8 journal entries
        $recentJournals = JournalEntry::orderByDesc('journal_date')
            ->orderByDesc('journal_id')
            ->limit(8)
            ->get();

        return view('livewire.finance.accounts-dashboard', [
            'currentPeriod' => $currentPeriod,
            'postedInPeriodCount' => $postedInPeriodCount,
            'draftCount' => $draftCount,
            'activePostingAccountsCount' => $activePostingAccountsCount,
            'booksDebit' => $booksDebit,
            'booksCredit' => $booksCredit,
            'booksDiff' => $booksDiff,
            'isBooksBalanced' => $isBooksBalanced,
            'exchangeRateCards' => $exchangeRateCards,
            'recentJournals' => $recentJournals,
        ])->layout('layouts.app');
    }
}
