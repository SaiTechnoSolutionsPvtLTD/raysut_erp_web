@php
    $rows        = collect($previewRows);
    $maxAbs      = max(0.0005, (float) ($rows->map(fn ($r) => abs((float) $r['adjustment']))->max() ?? 0));
    $gainTotal   = (float) $rows->filter(fn ($r) => (float) $r['adjustment'] > 0)->sum(fn ($r) => (float) $r['adjustment']);
    $lossTotal   = abs((float) $rows->filter(fn ($r) => (float) $r['adjustment'] < 0)->sum(fn ($r) => (float) $r['adjustment']));
    $splitTotal  = $gainTotal + $lossTotal;
    $gainPct     = $splitTotal > 0 ? ($gainTotal / $splitTotal) * 100 : 50;
    $byCurrency  = $rows->groupBy('currency_code')->map(fn ($g) => (float) $g->sum(fn ($r) => (float) $r['adjustment']));
    $state       = abs($netGainLoss) >= 0.0005 ? ($netGainLoss > 0 ? 'gain' : 'loss') : 'flat';
    $asOfLabel   = \Carbon\Carbon::parse($as_of_date ?: now())->format('d M Y');
    $canPost     = ! $previewError && count($previewRows) > 0;
    $netClass    = $state === 'gain' ? 'text-emerald-700' : ($state === 'loss' ? 'text-rose-700' : 'text-slate-900');
@endphp

<div x-data
     wire:loading.class="is-busy" wire:target="as_of_date"
     @keydown.escape.window="if ($wire.showConfirmModal) { $wire.closeConfirmModal() }"
     class="fx space-y-6">

    <style>
        /* Only what Tailwind utilities can't express: animation + grid track layout + timeline rail */
        @keyframes fx-rise  { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
        @keyframes fx-slide { from { opacity: 0; transform: translateX(-10px); } to { opacity: 1; transform: none; } }
        @keyframes fx-grow  { from { transform: scaleX(0); } to { transform: scaleX(1); } }
        @keyframes fx-sweep { 0% { transform: translateX(-100%); } 100% { transform: translateX(260%); } }
        @keyframes fx-glow  { 0% { box-shadow: 0 0 0 0 rgba(225,29,46,.4); } 100% { box-shadow: 0 0 0 .8rem rgba(225,29,46,0); } }

        /* page spacing: pull content up under the top bar, leave breathing room at the bottom */
        .fx { margin-top: -1rem; padding-bottom: 3rem; }
        @media (max-width: 640px) { .fx { margin-top: -.5rem; padding-bottom: 2.5rem; } }

        .fx .fx-in { animation: fx-rise .5s cubic-bezier(.2,1,.3,1) both; animation-delay: calc(var(--i, 0) * 70ms); }
        .fx.is-busy .fx-dim { opacity: .55; transition: opacity .2s ease; }
        .fx .fx-dim { transition: opacity .2s ease; }

        .fx .fx-progress { position: absolute; left: 0; right: 0; top: 0; height: 2px; overflow: hidden; background: #f1f5f9; }
        .fx .fx-progress::after { content: ""; display: block; width: 40%; height: 100%; background: #e11d2e; animation: fx-sweep 1s ease-in-out infinite; }

        .fx .fx-post:not([disabled]) { animation: fx-glow 1.8s ease-out 1 .9s; }

        .fx .fx-seg { display: block; height: 100%; animation: fx-grow 1s cubic-bezier(.3,.9,.2,1) both .35s; }
        .fx .fx-seg.is-loss { transform-origin: left; }
        .fx .fx-seg.is-gain { transform-origin: right; animation-delay: .5s; }

        .fx .fx-cols, .fx .fx-row { display: grid; grid-template-columns: minmax(0, 1.5fr) 8rem 8.5rem 11rem minmax(13rem, 1.5fr); align-items: center; gap: 1rem; padding-left: 1.5rem; padding-right: 1.5rem; }
        .fx .fx-cols { padding-top: .65rem; padding-bottom: .65rem; }
        .fx .fx-row { position: relative; padding-top: .8rem; padding-bottom: .8rem; animation: fx-slide .45s cubic-bezier(.2,1,.3,1) both; animation-delay: calc(min(var(--n, 0), 12) * 50ms + 250ms); }
        .fx .fx-row::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--tone, transparent); transform: scaleY(0); transition: transform .2s ease; }
        .fx .fx-row:hover::before { transform: scaleY(1); }
        .fx .fx-row.is-gain { --tone: #10b981; }
        .fx .fx-row.is-loss { --tone: #f43f5e; }
        .fx .fx-r { text-align: right; }
        .fx .fx-axis { display: flex; justify-content: space-between; }

        .fx .fx-diverge { position: relative; }
        .fx .fx-diverge::before { content: ""; position: absolute; left: 50%; top: -2px; bottom: -2px; width: 1px; background: #94a3b8; z-index: 1; }
        .fx .fx-bar { position: absolute; top: 0; bottom: 0; width: calc(var(--p) * .5%); animation: fx-grow .8s cubic-bezier(.3,.9,.2,1) both; animation-delay: calc(min(var(--n, 0), 12) * 50ms + 400ms); }
        .fx .fx-bar.is-gain { left: 50%; transform-origin: left; border-radius: 0 9999px 9999px 0; }
        .fx .fx-bar.is-loss { right: 50%; transform-origin: right; border-radius: 9999px 0 0 9999px; }

        .fx .fx-tl { position: relative; list-style: none; margin: 0; padding: 1.25rem 1.5rem 1.25rem 2.75rem; }
        .fx .fx-tl::before { content: ""; position: absolute; left: 1.85rem; top: 1.6rem; bottom: 1.6rem; width: 2px; background: repeating-linear-gradient(to bottom, #cbd5e1 0 4px, transparent 4px 8px); }
        .fx .fx-tl li { position: relative; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: .2rem 1rem; padding: .7rem .9rem; margin-bottom: .35rem; animation: fx-slide .45s cubic-bezier(.2,1,.3,1) both; animation-delay: calc(var(--n, 0) * 70ms + 300ms); }
        .fx .fx-tl li:last-child { margin-bottom: 0; }
        .fx .fx-dot { position: absolute; left: -1.25rem; top: 1.1rem; width: .75rem; height: .75rem; border-radius: 9999px; background: #10b981; box-shadow: 0 0 0 4px #fff; }
        .fx .fx-tl li.is-rev .fx-dot { background: #f43f5e; }
        .fx .fx-narr { grid-column: 1; margin: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .fx .fx-amt { grid-row: 1 / span 2; grid-column: 2; text-align: right; }

        @media (max-width: 960px) {
            .fx .fx-cols { display: none; }
            .fx .fx-row { grid-template-columns: 1fr 1fr; row-gap: .75rem; }
            .fx .fx-row > :first-child, .fx .fx-row > :last-child { grid-column: 1 / -1; }
            .fx .fx-row .fx-r { text-align: left; }
        }
        @media (prefers-reduced-motion: reduce) {
            .fx *, .fx *::before, .fx *::after { animation: none !important; transition: none !important; }
        }
    </style>

    <!-- Page Header -->
    <div class="fx-in flex flex-col md:flex-row md:items-center md:justify-between gap-4" style="--i: 0">
        <div>
            <h1 class="font-heading font-bold text-2xl text-slate-900 tracking-tight">Currency Revaluation</h1>
            <p class="text-xs text-slate-500 mt-1 font-medium">Preview and post unrealized foreign exchange gain/loss adjustments as at closing date</p>
        </div>

        <div class="flex items-center gap-3 flex-wrap">
            <span wire:loading wire:target="as_of_date" class="text-[11px] font-semibold text-slate-500">Recalculating…</span>

            <div class="inline-flex items-center gap-2 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs text-slate-600 font-medium shadow-2xs">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <label for="reval-as-of" class="font-semibold text-slate-600">As of Date</label>
                <input id="reval-as-of"
                       type="date"
                       wire:model.live="as_of_date"
                       class="h-7 rounded-lg border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition px-2 cursor-pointer">
            </div>

            @if($this->canPostRevaluation)
                <button type="button"
                        wire:click="openConfirmModal"
                        @if(! $canPost) disabled @endif
                        class="fx-post h-9 px-4 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-lg shadow-2xs transition flex items-center space-x-1.5 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>Post Revaluation</span>
                </button>
            @endif
        </div>
    </div>

    @if($previewError)
        <div class="fx-in p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 text-xs font-semibold flex items-center space-x-2 shadow-2xs" style="--i: 1">
            <svg class="w-4 h-4 text-rmsc-red shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <span>{{ $previewError }}</span>
        </div>
    @endif

    <!-- Hero: Net Unrealized Gain / Loss -->
    <div class="fx-in fx-dim relative bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden" style="--i: 1"
         wire:key="hero-{{ md5($as_of_date . '|' . $netGainLoss) }}"
         x-data="{
            v: 0,
            t: {{ round((float) $netGainLoss, 3) }},
            init() {
                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { this.v = this.t; return; }
                const s = performance.now(), d = 900;
                const f = (n) => {
                    const p = Math.min(1, (n - s) / d);
                    this.v = this.t * (1 - Math.pow(1 - p, 3));
                    if (p < 1) { requestAnimationFrame(f); } else { this.v = this.t; }
                };
                requestAnimationFrame(f);
            },
            get txt() {
                return (this.v >= 0 ? '+' : '-') + Math.abs(this.v).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
            }
         }">
        <div class="fx-progress" wire:loading.block wire:target="as_of_date"></div>

        <div class="p-6 grid grid-cols-1 lg:grid-cols-2 gap-6">

            <!-- Left: Net figure -->
            <div>
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Net Unrealized Gain / Loss</span>
                    @if($state === 'gain')
                        <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800">Unrealized Gain</span>
                    @elseif($state === 'loss')
                        <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-100 text-rmsc-red">Unrealized Loss</span>
                    @else
                        <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-slate-200 text-slate-700">No Adjustment Needed</span>
                    @endif
                </div>

                <p class="font-mono font-bold mt-2 {{ $netClass }}" style="font-size: 2.25rem; line-height: 1.1; letter-spacing: -0.02em;">
                    <span x-text="txt">{{ $netGainLoss >= 0 ? '+' : '' }}{{ number_format($netGainLoss, 3) }}</span><span class="text-sm font-medium text-slate-400" style="margin-left: .5rem; letter-spacing: 0;">{{ $baseCurrencyCode }}</span>
                </p>
                <p class="text-[11px] text-slate-500 font-medium mt-1">As at {{ $asOfLabel }}</p>

                <div class="grid grid-cols-2 divide-x divide-slate-200 border border-slate-200 rounded-xl overflow-hidden bg-slate-50/50 mt-4">
                    <div class="p-3 text-center">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">Accounts to Adjust</span>
                        <span class="font-heading font-extrabold text-xl text-slate-900 mt-1 block">{{ count($previewRows) }}</span>
                    </div>
                    <div class="p-3 text-center">
                        <span class="text-[10px] font-bold text-slate-400 uppercase block">Currencies</span>
                        <span class="font-heading font-extrabold text-xl text-slate-900 mt-1 block">{{ $byCurrency->count() }}</span>
                    </div>
                </div>
            </div>

            <!-- Right: Gains vs Losses meter -->
            <div class="flex flex-col justify-center">
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block mb-3">Gains vs Losses ({{ $baseCurrencyCode }})</span>

                @if($splitTotal > 0)
                    <div class="flex w-full bg-slate-200 rounded-full overflow-hidden" style="height: .625rem;">
                        <i class="fx-seg is-loss bg-rose-500" style="width: {{ round(100 - $gainPct, 2) }}%"></i>
                        <i class="fx-seg is-gain bg-emerald-500" style="width: {{ round($gainPct, 2) }}%"></i>
                    </div>
                    <div class="flex items-start justify-between mt-3 text-xs">
                        <div>
                            <div class="font-mono font-bold text-rose-700">-{{ number_format($lossTotal, 3) }}</div>
                            <div class="text-[11px] text-slate-500 font-medium">Total losses</div>
                        </div>
                        <div class="text-right">
                            <div class="font-mono font-bold text-emerald-700">+{{ number_format($gainTotal, 3) }}</div>
                            <div class="text-[11px] text-slate-500 font-medium">Total gains</div>
                        </div>
                    </div>
                @else
                    <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden"></div>
                    <p class="text-xs text-slate-400 font-medium mt-3">Gains and losses will be compared here once balances need revaluing.</p>
                @endif
            </div>
        </div>
    </div>

    <!-- Net by Currency -->
    @if($byCurrency->count() > 0)
        <div class="fx-in flex flex-wrap items-center gap-2" style="--i: 2">
            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider mr-1">Net by Currency</span>
            @foreach($byCurrency as $code => $sum)
                <span class="inline-flex items-center gap-2 px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-medium shadow-2xs hover:border-slate-300 transition">
                    <span class="font-mono text-[10px] font-bold px-2 py-0.5 border border-slate-200 rounded text-slate-700 bg-slate-50">{{ $code }}</span>
                    <span class="font-mono font-bold {{ $sum > 0.0005 ? 'text-emerald-700' : ($sum < -0.0005 ? 'text-rose-700' : 'text-slate-900') }}">
                        {{ $sum >= 0 ? '+' : '' }}{{ number_format($sum, 3) }}
                    </span>
                </span>
            @endforeach
        </div>
    @endif

    <!-- Revaluation Preview -->
    <div class="fx-in fx-dim bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden" style="--i: 3">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
            <div class="flex items-center space-x-3">
                <div class="w-8 h-8 rounded-lg bg-rmsc-red/10 text-rmsc-red flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div>
                    <h3 class="font-heading font-bold text-slate-900 text-base">Revaluation Preview</h3>
                    <p class="text-xs text-slate-500 font-medium">Foreign-currency balances on posted journals up to {{ $asOfLabel }}</p>
                </div>
            </div>
            @if(Route::has('finance.exchange-rates'))
                <a href="{{ route('finance.exchange-rates') }}" class="text-xs font-bold text-rmsc-red hover:underline flex items-center space-x-1">
                    <span>Exchange rates</span>
                    <span>→</span>
                </a>
            @endif
        </div>

        @if(count($previewRows) > 0)
            <div class="fx-cols bg-slate-50/80 border-b border-slate-200 text-[11px] text-slate-500 font-semibold">
                <span>Account</span>
                <span>Currency &amp; Rate</span>
                <span class="fx-r">Foreign Balance</span>
                <span class="fx-r">Value in {{ $baseCurrencyCode }}</span>
                <span class="fx-axis"><span>Loss</span><span>Adjustment</span><span>Gain</span></span>
            </div>

            <div class="divide-y divide-slate-100 text-xs text-slate-700">
                @foreach($previewRows as $row)
                    @php
                        $adj = (float) $row['adjustment'];
                        $dir = $adj > 0 ? 'gain' : ($adj < 0 ? 'loss' : 'flat');
                        $pct = min(100, (abs($adj) / $maxAbs) * 100);
                    @endphp
                    <div class="fx-row is-{{ $dir }} hover:bg-slate-50/80 transition" style="--n: {{ $loop->index }}">
                        <div class="min-w-0">
                            <span class="font-mono font-bold text-slate-900">{{ $row['account_code'] }}</span>
                            <span class="block font-medium text-slate-600 truncate" title="{{ $row['account_name'] }}">{{ $row['account_name'] }}</span>
                        </div>

                        <div>
                            <span class="font-mono text-[10px] font-bold px-2 py-0.5 border border-slate-200 rounded text-slate-700 bg-slate-50">{{ $row['currency_code'] }}</span>
                            <span class="block font-mono text-[11px] text-slate-500 mt-1">@ {{ number_format((float) $row['exchange_rate'], 6) }}</span>
                        </div>

                        <div class="fx-r font-mono font-bold text-slate-900">{{ number_format((float) $row['foreign_net'], 3) }}</div>

                        <div class="font-mono space-y-1">
                            <div class="flex items-center justify-between gap-2 text-slate-500 font-medium">
                                <span class="text-[10px] font-sans">Booked</span><span>{{ number_format((float) $row['booked_base_net'], 3) }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-slate-900 font-bold">
                                <span class="text-[10px] font-sans font-medium text-slate-400">Revalued</span><span>{{ number_format((float) $row['revalued_base'], 3) }}</span>
                            </div>
                        </div>

                        <div>
                            <div class="fx-diverge w-full h-1.5 bg-slate-200 rounded-full">
                                @if($dir === 'gain')
                                    <span class="fx-bar is-gain bg-emerald-500" style="--p: {{ round($pct, 2) }}"></span>
                                @elseif($dir === 'loss')
                                    <span class="fx-bar is-loss bg-rose-500" style="--p: {{ round($pct, 2) }}"></span>
                                @endif
                            </div>
                            <div class="text-right font-mono font-bold mt-2 {{ $adj > 0 ? 'text-emerald-700' : ($adj < 0 ? 'text-rose-700' : 'text-slate-900') }}">
                                {{ $adj >= 0 ? '+' : '' }}{{ number_format($adj, 3) }}
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="px-6 py-3 bg-slate-50/80 border-t border-slate-200 flex items-center justify-end gap-4">
                <span class="text-[11px] font-bold text-slate-500">Total Gain / Loss ({{ $baseCurrencyCode }}):</span>
                <span class="font-mono font-bold text-sm {{ $netClass }}">{{ $netGainLoss >= 0 ? '+' : '' }}{{ number_format($netGainLoss, 3) }}</span>
            </div>
        @else
            <div class="py-10 text-center">
                <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                </div>
                <p class="text-sm font-bold text-slate-800">Nothing to revalue</p>
                <p class="text-xs text-slate-400 font-medium mt-1">No unrealized exchange gain/loss adjustments due as at {{ $asOfLabel }}.</p>
            </div>
        @endif
    </div>

    <!-- Recent Revaluation Journals (timeline) -->
    <div class="fx-in bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden" style="--i: 4">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
            <div class="flex items-center space-x-3">
                <div class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
                <div>
                    <h3 class="font-heading font-bold text-slate-900 text-base">Recent Revaluation Journals</h3>
                    <p class="text-xs text-slate-500 font-medium">Last 5 posted or reversed currency revaluation vouchers</p>
                </div>
            </div>
            @if(Route::has('finance.journal-entries'))
                <a href="{{ route('finance.journal-entries') }}" class="text-xs font-bold text-rmsc-red hover:underline flex items-center space-x-1">
                    <span>Journal Entries</span>
                    <span>→</span>
                </a>
            @endif
        </div>

        @if(collect($recentRevaluations)->count() > 0)
            <ul class="fx-tl">
                @foreach($recentRevaluations as $j)
                    <li class="{{ $j->status === 'REVERSED' ? 'is-rev' : '' }} rounded-xl hover:bg-slate-50/80 transition text-xs" style="--n: {{ $loop->index }}">
                        <span class="fx-dot"></span>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-bold text-rmsc-red">{{ $j->journal_number ?: "#{$j->journal_id}" }}</span>
                            <span class="font-mono text-[11px] text-slate-500 font-medium">{{ $j->journal_date ? $j->journal_date->format('Y-m-d') : '-' }}</span>
                        </div>
                        <p class="fx-narr font-medium text-slate-700" title="{{ $j->narration }}">{{ $j->narration ?: '—' }}</p>
                        <div class="fx-amt">
                            <div class="font-mono font-bold text-slate-900">{{ number_format((float) $j->total_debit, 3) }} {{ $baseCurrencyCode }}</div>
                            @if($j->status === 'REVERSED')
                                <span class="inline-block mt-1 px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-100 text-rmsc-red">Reversed</span>
                            @else
                                <span class="inline-block mt-1 px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800">{{ ucfirst(strtolower((string) $j->status)) }}</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <div class="py-8 text-center text-xs text-slate-400 font-medium">No revaluation journals posted yet.</div>
        @endif
    </div>

    <!-- Confirm Revaluation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showConfirmModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="$wire.closeConfirmModal()"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
                 style="max-width: 420px;">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full {{ $state === 'loss' ? 'bg-rose-100 text-rmsc-red' : 'bg-emerald-100 text-emerald-600' }} flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">Post Currency Revaluation?</h3>
                    <p class="text-xs text-slate-500 mb-4">
                        This will post a general ledger journal as at <strong class="text-slate-800">{{ $as_of_date }}</strong> adjusting {{ count($previewRows) }} foreign balance(s) for a net {{ $netGainLoss >= 0 ? 'gain' : 'loss' }} of <strong class="font-mono text-slate-800">{{ number_format(abs($netGainLoss), 3) }} {{ $baseCurrencyCode }}</strong>.
                    </p>

                    <div class="p-3 bg-slate-50/80 rounded-xl border border-slate-200 text-xs text-left space-y-1.5 mb-6">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500 font-medium">As at</span>
                            <span class="font-mono font-bold text-slate-900">{{ $asOfLabel }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500 font-medium">Balances adjusted</span>
                            <span class="font-mono font-bold text-slate-900">{{ count($previewRows) }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500 font-medium">Net {{ $netGainLoss >= 0 ? 'gain' : 'loss' }}</span>
                            <span class="font-mono font-bold {{ $netClass }}">{{ number_format(abs($netGainLoss), 3) }} {{ $baseCurrencyCode }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="$wire.closeConfirmModal()" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition cursor-pointer">Cancel</button>
                        <button type="button" wire:click="postRevaluation" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-md transition cursor-pointer">Confirm &amp; Post</button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>