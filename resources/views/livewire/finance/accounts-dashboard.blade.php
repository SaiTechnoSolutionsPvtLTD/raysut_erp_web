<div class="space-y-6" style="padding-bottom: 5rem;">
@php
    $debitTotal  = (float) $booksDebit;
    $creditTotal = (float) $booksCredit;
    $barMax      = max($debitTotal, $creditTotal);
    $debitPct    = $barMax > 0 ? ($debitTotal / $barMax) * 100 : 0;
    $creditPct   = $barMax > 0 ? ($creditTotal / $barMax) * 100 : 0;
@endphp

    <!-- Page Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="font-heading font-bold text-2xl text-slate-900 tracking-tight">Accounts Dashboard</h1>
            <p class="text-xs text-slate-500 mt-1 font-medium">General ledger overview in OMR — Raysut Marketing &amp; Supply Co. LLC</p>
        </div>
        <div class="flex items-center space-x-3">
            <div class="inline-flex items-center gap-2 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs text-slate-600 font-medium shadow-2xs">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span>Live as of {{ now()->format('d M Y · H:i:s') }}</span>
            </div>
            <button type="button"
                    wire:click="refreshDashboard"
                    wire:loading.attr="disabled"
                    wire:target="refreshDashboard"
                    class="px-3 py-1.5 bg-white hover:bg-slate-50 disabled:opacity-60 text-slate-700 text-xs font-semibold rounded-lg transition flex items-center space-x-1.5 border border-slate-200 shadow-2xs cursor-pointer">
                <svg wire:loading.class="animate-spin" wire:target="refreshDashboard" class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                <span wire:loading.remove wire:target="refreshDashboard">Refresh</span>
                <span wire:loading wire:target="refreshDashboard">Refreshing...</span>
            </button>
        </div>
    </div>

    <!-- Top KPI Row (5 Stat Cards) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">

        <!-- Stat 1: Current Period -->
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-2xs flex flex-col justify-between hover:border-slate-300 transition">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Current Period</span>
                <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </div>
            </div>
            <div class="mt-2">
                @if($currentPeriod)
                    <div class="font-heading font-extrabold text-xl text-slate-900 truncate" title="{{ $currentPeriod->period_name }}">
                        {{ $currentPeriod->period_name }}
                    </div>
                    <p class="text-[11px] font-bold text-emerald-600 mt-1">Open for posting</p>
                @else
                    <div class="font-heading font-extrabold text-xl text-slate-900">None</div>
                    <p class="text-[11px] font-bold text-amber-600 mt-1">No open period</p>
                @endif
            </div>
        </div>

        <!-- Stat 2: Posted in Current Period -->
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-2xs flex flex-col justify-between hover:border-slate-300 transition">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Posted Journals</span>
                <div class="w-8 h-8 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
            </div>
            <div class="mt-2">
                <div class="font-heading font-extrabold text-2xl text-slate-900">
                    {{ $postedInPeriodCount }}
                </div>
                <p class="text-[11px] text-slate-500 font-medium mt-1">{{ $currentPeriod ? $currentPeriod->period_name : 'No active period' }}</p>
            </div>
        </div>

        <!-- Stat 3: Draft Journals -->
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-2xs flex flex-col justify-between hover:border-slate-300 transition">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Draft Journals</span>
                <div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                </div>
            </div>
            <div class="mt-2">
                <div class="font-heading font-extrabold text-2xl {{ $draftCount > 0 ? 'text-amber-600' : 'text-slate-900' }}">
                    {{ $draftCount }}
                </div>
                <p class="text-[11px] text-slate-500 font-medium mt-1">Pending review &amp; posting</p>
            </div>
        </div>

        <!-- Stat 4: Active Posting Accounts -->
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-2xs flex flex-col justify-between hover:border-slate-300 transition">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Posting Accounts</span>
                <div class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                </div>
            </div>
            <div class="mt-2">
                <div class="font-heading font-extrabold text-2xl text-slate-900">
                    {{ $activePostingAccountsCount }}
                </div>
                <p class="text-[11px] text-slate-500 font-medium mt-1">Non-header ledger accounts</p>
            </div>
        </div>

        <!-- Stat 5: Books Check -->
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-2xs flex flex-col justify-between hover:border-slate-300 transition">
            <div class="flex items-center justify-between">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Books Check</span>
                @if($isBooksBalanced)
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    </div>
                @else
                    <div class="w-8 h-8 rounded-lg bg-rose-50 text-rmsc-red flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                @endif
            </div>
            <div class="mt-2">
                @if($isBooksBalanced)
                    <div class="font-heading font-extrabold text-xl text-slate-900">Balanced</div>
                    <p class="text-[11px] text-slate-500 font-medium mt-1">Debits equal credits</p>
                @else
                    <div class="font-heading font-extrabold text-xl text-rmsc-red truncate" title="{{ number_format($booksDiff, 3) }}">{{ number_format($booksDiff, 3) }}</div>
                    <p class="text-[11px] font-bold text-amber-600 mt-1">Out of balance (OMR)</p>
                @endif
            </div>
        </div>

    </div>

    <!-- Main Structured Grid (2 Columns: Left ~2/3, Right ~1/3) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Left Main Column (~2/3 width) -->
        <div class="lg:col-span-2 space-y-6">

            <!-- 1. Journals & General Ledger Panel -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <div class="flex items-center space-x-3">
                        <div class="w-8 h-8 rounded-lg bg-rmsc-red/10 text-rmsc-red flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </div>
                        <div>
                            <h3 class="font-heading font-bold text-slate-900 text-base">Journals &amp; General Ledger</h3>
                            <p class="text-xs text-slate-500 font-medium">Debit and credit totals, plus the latest vouchers across all statuses</p>
                        </div>
                    </div>
                    @if(Route::has('finance.journal-entries'))
                        <a href="{{ route('finance.journal-entries') }}" class="text-xs font-bold text-rmsc-red hover:underline flex items-center space-x-1">
                            <span>View all journals</span>
                            <span>→</span>
                        </a>
                    @endif
                </div>

                <div class="p-6 space-y-6">

                    <!-- Debit vs Credit Snapshot -->
                    <div>
                        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block mb-3">Debit vs Credit (OMR)</span>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 flex flex-col justify-between space-y-3 hover:bg-white hover:border-slate-300 transition">
                                <div class="flex items-center justify-between">
                                    <span class="font-mono text-[10px] font-bold px-2 py-0.5 border border-slate-200 rounded text-slate-700 bg-white">DR</span>
                                    @if($isBooksBalanced)
                                        <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800">Balanced</span>
                                    @else
                                        <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-100 text-rmsc-red">Out of balance</span>
                                    @endif
                                </div>
                                <div>
                                    <h4 class="font-bold text-xs text-slate-900">Total Debit</h4>
                                    <div class="mt-2 flex items-baseline justify-between">
                                        <span class="text-xs text-slate-500 font-medium">Amount:</span>
                                        <span class="font-mono font-bold text-slate-900 text-sm">{{ number_format($booksDebit, 3) }}</span>
                                    </div>
                                    <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden mt-2">
                                        <div class="h-full bg-rmsc-red rounded-full" style="width: {{ min(100, max(5, $debitPct)) }}%"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 flex flex-col justify-between space-y-3 hover:bg-white hover:border-slate-300 transition">
                                <div class="flex items-center justify-between">
                                    <span class="font-mono text-[10px] font-bold px-2 py-0.5 border border-slate-200 rounded text-slate-700 bg-white">CR</span>
                                    @if($isBooksBalanced)
                                        <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800">Balanced</span>
                                    @else
                                        <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-100 text-rmsc-red">Out by {{ number_format($booksDiff, 3) }}</span>
                                    @endif
                                </div>
                                <div>
                                    <h4 class="font-bold text-xs text-slate-900">Total Credit</h4>
                                    <div class="mt-2 flex items-baseline justify-between">
                                        <span class="text-xs text-slate-500 font-medium">Amount:</span>
                                        <span class="font-mono font-bold text-slate-900 text-sm">{{ number_format($booksCredit, 3) }}</span>
                                    </div>
                                    <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden mt-2">
                                        <div class="h-full bg-rmsc-red rounded-full" style="width: {{ min(100, max(5, $creditPct)) }}%"></div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- Recent Journal Entries -->
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block">Recent Journal Entries</span>
                            @if(Route::has('finance.general-ledger'))
                                <a href="{{ route('finance.general-ledger') }}" class="text-xs text-rmsc-red hover:underline font-semibold">General Ledger →</a>
                            @endif
                        </div>
                        <div class="border border-slate-200 rounded-xl overflow-hidden overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-slate-50/80 border-b border-slate-200 text-slate-500 font-semibold">
                                    <tr>
                                        <th class="py-2.5 px-4">Journal Number</th>
                                        <th class="py-2.5 px-4">Date</th>
                                        <th class="py-2.5 px-4">Narration</th>
                                        <th class="py-2.5 px-4 text-right">Total Debit (OMR)</th>
                                        <th class="py-2.5 px-4">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-slate-700">
                                    @forelse($recentJournals as $j)
                                        <tr class="hover:bg-slate-50/80 transition">
                                            <td class="py-2.5 px-4 whitespace-nowrap">
                                                @if($j->journal_number)
                                                    <span class="font-mono font-bold text-rmsc-red">{{ $j->journal_number }}</span>
                                                @else
                                                    <span class="font-mono font-bold text-amber-600">Draft #{{ $j->journal_id }}</span>
                                                @endif
                                            </td>
                                            <td class="py-2.5 px-4 whitespace-nowrap font-mono font-semibold text-slate-800">
                                                {{ $j->journal_date ? $j->journal_date->format('Y-m-d') : '-' }}
                                            </td>
                                            <td class="py-2.5 px-4 max-w-xs truncate font-medium text-slate-700" title="{{ $j->narration }}">
                                                {{ $j->narration ?: '-' }}
                                            </td>
                                            <td class="py-2.5 px-4 text-right whitespace-nowrap font-mono font-bold text-slate-900">
                                                {{ number_format((float) $j->total_debit, 3) }}
                                            </td>
                                            <td class="py-2.5 px-4 whitespace-nowrap">
                                                @if($j->status === 'POSTED')
                                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800">Posted</span>
                                                @elseif($j->status === 'REVERSED')
                                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-100 text-rmsc-red">Reversed</span>
                                                @else
                                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-amber-100 text-amber-800">Draft</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="py-4 text-center text-slate-400 font-medium">No journal entries yet.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

        </div>

        <!-- Right Companion Column (~1/3 width) -->
        <div class="space-y-6">

            <!-- 2. Exchange Rates Panel -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <div class="flex items-center space-x-3">
                        <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <div>
                            <h3 class="font-heading font-bold text-slate-900 text-base">Exchange Rates</h3>
                            <p class="text-xs text-slate-500 font-medium">Active rates to OMR base currency</p>
                        </div>
                    </div>
                    @if(Route::has('finance.exchange-rates'))
                        <a href="{{ route('finance.exchange-rates') }}" class="text-xs font-bold text-rmsc-red hover:underline">Manage →</a>
                    @endif
                </div>

                <div class="p-6 space-y-4">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block">Latest Rates (GBP, EUR, USD)</span>
                    <div class="space-y-2">
                        @forelse($exchangeRateCards as $card)
                            <div class="flex items-center justify-between p-3 rounded-xl border border-slate-200 bg-white text-xs hover:border-slate-300 transition">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono text-[10px] font-bold px-2 py-0.5 border border-slate-200 rounded text-slate-700 bg-slate-50">{{ $card['currency_code'] }}</span>
                                        <span class="font-bold text-slate-900">{{ $card['currency_name'] }}</span>
                                    </div>
                                    <div class="font-mono text-[10px] text-slate-500 font-medium mt-1">
                                        {{ $card['rate_date'] ? $card['rate_date'] : 'No active rate' }}
                                    </div>
                                </div>
                                <div class="text-right">
                                    @if($card['rate_to_base'] !== null)
                                        <div class="font-mono font-bold text-sm text-slate-900">{{ number_format($card['rate_to_base'], 6) }}</div>
                                        <span class="text-[10px] font-bold text-emerald-600">OMR</span>
                                    @else
                                        <div class="font-mono text-sm text-slate-400">—</div>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="text-xs text-slate-400 py-2 text-center font-medium">No exchange rates available.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <!-- 3. Quick Access Panel -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <div class="flex items-center space-x-3">
                        <div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        </div>
                        <div>
                            <h3 class="font-heading font-bold text-slate-900 text-base">Quick Access</h3>
                            <p class="text-xs text-slate-500 font-medium">Jump straight into accounting work</p>
                        </div>
                    </div>
                </div>

                <div class="p-6 space-y-4">
                    @if($draftCount > 0)
                        <div class="p-3 bg-slate-50/80 rounded-xl border border-slate-200 text-xs flex items-center justify-between">
                            <span class="font-bold text-slate-900">Drafts waiting</span>
                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-amber-100 text-amber-800">{{ $draftCount }}</span>
                        </div>
                    @endif

                    <div class="grid grid-cols-2 gap-2">
                        @if(Route::has('finance.journal-entries'))
                            <a href="{{ route('finance.journal-entries') }}" class="p-2.5 bg-slate-50 hover:bg-slate-100 rounded-xl border border-slate-200 text-center text-xs font-semibold text-slate-700 transition">
                                Journal entries
                            </a>
                        @endif
                        @if(Route::has('finance.general-ledger'))
                            <a href="{{ route('finance.general-ledger') }}" class="p-2.5 bg-slate-50 hover:bg-slate-100 rounded-xl border border-slate-200 text-center text-xs font-semibold text-slate-700 transition">
                                General ledger
                            </a>
                        @endif
                        @if(Route::has('finance.chart-of-accounts'))
                            <a href="{{ route('finance.chart-of-accounts') }}" class="p-2.5 bg-slate-50 hover:bg-slate-100 rounded-xl border border-slate-200 text-center text-xs font-semibold text-slate-700 transition">
                                Chart of accounts
                            </a>
                        @endif
                        @if(Route::has('finance.exchange-rates'))
                            <a href="{{ route('finance.exchange-rates') }}" class="p-2.5 bg-slate-50 hover:bg-slate-100 rounded-xl border border-slate-200 text-center text-xs font-semibold text-slate-700 transition">
                                Exchange rates
                            </a>
                        @endif
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>