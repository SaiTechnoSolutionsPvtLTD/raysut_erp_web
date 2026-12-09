@php
    $lines = collect($snapshot['unreconciled_lines'] ?? [])->values()->all();
    $selectedIds = array_map('strval', (array) $selectedLineIds);
    $allIds = array_map(fn ($l) => (string) $l['journal_line_id'], $lines);
    $totalLines = count($lines);
    $tickedCount = count(array_intersect($allIds, $selectedIds));
    $inCount = count(array_filter($lines, fn ($l) => (float) $l['debit'] > 0));
    $outCount = $totalLines - $inCount;
    $tickedPct = $totalLines > 0 ? round(($tickedCount / $totalLines) * 100) : 0;

    $detailsDone = !empty($bank_account_id) && !empty($statement_date) && $statement_balance !== '' && $statement_balance !== null;
    $matchDone = $snapshot && $tickedCount > 0;
    $balanced = $snapshot && !empty($snapshot['is_balanced']);

    $steps = [
        ['n' => 1, 'title' => 'Statement', 'sub' => 'Bank, date & closing balance', 'state' => $detailsDone ? 'done' : 'active'],
        ['n' => 2, 'title' => 'Match', 'sub' => 'Tick entries on the statement', 'state' => $matchDone ? 'done' : ($detailsDone ? 'active' : 'pending')],
        ['n' => 3, 'title' => 'Finalise', 'sub' => 'Difference must be 0.000', 'state' => $balanced ? 'active' : 'pending'],
    ];
@endphp

<div class="space-y-5 min-w-0" style="padding-bottom: 8rem;"
     x-data="{
        cf: { show: false, title: '', msg: '', btn: '', tone: 'emerald', run: null },
        ask(title, msg, btn, tone, run) { this.cf = { show: true, title: title, msg: msg, btn: btn, tone: tone || 'emerald', run: run } },
        go() { const r = this.cf.run; this.cf.show = false; if (r) r(); }
     }"
     @keydown.escape.window="if (cf.show) { cf.show = false }">
    <style>
        .recon-grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 1.25rem; align-items: start; }
        .recon-side { position: sticky; top: 1rem; }
        @media (max-width: 1100px) { .recon-grid { grid-template-columns: minmax(0, 1fr); } .recon-side { position: static; } }
        .recon-row { display: grid; grid-template-columns: 28px minmax(0, 1fr) auto; gap: .875rem; align-items: center; padding: .75rem 1.25rem; cursor: pointer; transition: background .12s; border-bottom: 1px solid #f1f5f9; }
        .recon-row:hover { background: #f8fafc; }
        .recon-row:has(input:checked) { background: #fff1f2; box-shadow: inset 3px 0 0 #e11d2e; }
        .recon-num::-webkit-outer-spin-button, .recon-num::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        .recon-num { -moz-appearance: textfield; }
        .recon-dash { border-top: 1px dashed #cbd5e1; }
        .recon-hist { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 1rem; }
    </style>

    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Bank Reconciliation</h1>
                @if($activeReconciliationId)
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border bg-amber-50 text-amber-700 border-amber-200">DRAFT #{{ $activeReconciliationId }}</span>
                @endif
            </div>
            <p class="text-[11px] text-slate-500 mt-0.5">Match your bank statement against the ledger. Ledger rows are never altered.</p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            @if($lastFinalisedId)
                <a href="{{ route('finance.bank-reconciliation.print', $lastFinalisedId) }}" target="_blank" rel="noopener"
                   class="h-9 px-3.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Last Statement</span>
                </a>
            @endif
            @if($this->canCreate)
                <button wire:click="startNew" type="button"
                        wire:loading.attr="disabled" wire:target="startNew"
                        class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer whitespace-nowrap disabled:opacity-60">
                    <svg wire:loading.remove wire:target="startNew" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <svg wire:loading wire:target="startNew" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
                    <span>New Reconciliation</span>
                </button>
            @endif
        </div>
    </div>

    <!-- Stepper -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs px-5 py-4">
        <div class="flex items-center gap-3">
            @foreach($steps as $i => $step)
                <div class="flex items-center gap-3 {{ $i < 2 ? 'flex-1' : '' }} min-w-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        @if($step['state'] === 'done')
                            <span class="w-8 h-8 rounded-full bg-emerald-500 text-white inline-flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                            </span>
                        @elseif($step['state'] === 'active')
                            <span class="w-8 h-8 rounded-full bg-rmsc-red text-white text-xs font-bold inline-flex items-center justify-center shrink-0 ring-4 ring-rmsc-red/15">{{ $step['n'] }}</span>
                        @else
                            <span class="w-8 h-8 rounded-full bg-slate-100 text-slate-400 text-xs font-bold inline-flex items-center justify-center shrink-0 border border-slate-200">{{ $step['n'] }}</span>
                        @endif
                        <div class="min-w-0">
                            <div class="text-xs font-bold {{ $step['state'] === 'pending' ? 'text-slate-400' : 'text-slate-900' }}">{{ $step['title'] }}</div>
                            <div class="text-[10px] text-slate-400 truncate">{{ $step['sub'] }}</div>
                        </div>
                    </div>
                    @if($i < 2)
                        <div class="flex-1 h-0.5 rounded {{ $step['state'] === 'done' ? 'bg-emerald-300' : 'bg-slate-200' }}"></div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    @if($formError || $errors->has('reconciliation'))
        <div class="p-3 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold flex items-center gap-2">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            <span>{{ $formError ?: $errors->first('reconciliation') }}</span>
        </div>
    @endif

    <!-- Step 1: Statement details -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5">
        <div class="flex items-center gap-2" style="margin-bottom: 1.25rem;">
            <span class="w-5 h-5 rounded-full bg-slate-900 text-white text-[10px] font-bold inline-flex items-center justify-center">1</span>
            <h2 class="font-heading font-bold text-sm text-slate-900">Statement details</h2>
        </div>
        <div class="grid gap-4 items-start" style="grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1.4fr);">
            <div class="min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Bank Account *</label>
                <select wire:model.live="bank_account_id"
                        class="w-full h-10 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 px-3 text-xs font-semibold text-slate-900 transition cursor-pointer">
                    <option value="">Select bank account...</option>
                    @foreach($bankAccounts as $bank)
                        <option value="{{ $bank->bank_account_id }}">{{ $bank->bank_name }} — {{ $bank->account_no }}</option>
                    @endforeach
                </select>
                @error('bank_account_id') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
            </div>
            <div class="min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Statement Date *</label>
                <input type="date" wire:model.live="statement_date"
                       class="w-full h-10 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 px-3 text-xs font-semibold text-slate-900 transition">
                @error('statement_date') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
            </div>
            <div class="min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Closing Balance *</label>
                <div style="position: relative;">
                    <input type="number" step="0.001" wire:model.live="statement_balance" placeholder="0.000"
                           style="padding-left: 0.75rem; padding-right: 3.5rem; text-align: left;"
                           class="recon-num w-full h-10 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-sm font-mono font-bold text-slate-900 transition">
                    <span style="position: absolute; top: 0; bottom: 0; right: 0.875rem; display: flex; align-items: center; pointer-events: none;"
                          class="text-[10px] font-bold text-slate-400">OMR</span>
                </div>
                @error('statement_balance') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
            </div>
            <div class="min-w-0">
                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Reference Note</label>
                <input type="text" wire:model="notes" placeholder="Optional statement reference..."
                       class="w-full h-10 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 px-3 text-xs font-medium text-slate-900 transition">
            </div>
        </div>
    </div>

    @if($snapshot)
        <!-- Step 2: Matching workspace -->
        <div class="recon-grid">
            <!-- Entries list -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden min-w-0"
                 x-data="{ tab: 'all', q: '' }"
                 x-on:reconciliation-started.window="tab = 'all'; q = ''">
                <div class="px-5 pt-4 pb-3 border-b border-slate-200/80 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="w-5 h-5 rounded-full bg-slate-900 text-white text-[10px] font-bold inline-flex items-center justify-center">2</span>
                            <div>
                                <h2 class="font-heading font-bold text-sm text-slate-900 leading-tight">Match ledger entries</h2>
                                <p class="text-[11px] text-slate-500">Tick everything that appears on the statement up to {{ $snapshot['statement_date'] }}</p>
                            </div>
                        </div>
                        @if($totalLines > 0)
                            <div class="flex items-center gap-1.5">
                                <button type="button" @click="$wire.$set('selectedLineIds', @js($allIds), true)"
                                        class="h-8 px-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-700 cursor-pointer transition">Tick all</button>
                                <button type="button" @click="$wire.$set('selectedLineIds', [], true)"
                                        class="h-8 px-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-500 cursor-pointer transition">Clear</button>
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative flex-1" style="min-width: 200px;">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            </div>
                            <input type="text" x-model="q" placeholder="Find voucher, cheque or narration..."
                                   style="padding-left: 2.5rem !important;"
                                   class="w-full h-9 pr-3 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                        </div>
                        <div class="inline-flex p-0.5 rounded-xl bg-slate-100 border border-slate-200">
                            <button type="button" @click="tab = 'all'"
                                    :class="tab === 'all' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-700'"
                                    class="h-8 px-3 rounded-lg text-[11px] font-bold cursor-pointer transition">All <span class="text-slate-400">{{ $totalLines }}</span></button>
                            <button type="button" @click="tab = 'in'"
                                    :class="tab === 'in' ? 'bg-white text-emerald-700 shadow-xs' : 'text-slate-500 hover:text-slate-700'"
                                    class="h-8 px-3 rounded-lg text-[11px] font-bold cursor-pointer transition">Money In <span class="text-slate-400">{{ $inCount }}</span></button>
                            <button type="button" @click="tab = 'out'"
                                    :class="tab === 'out' ? 'bg-white text-rose-700 shadow-xs' : 'text-slate-500 hover:text-slate-700'"
                                    class="h-8 px-3 rounded-lg text-[11px] font-bold cursor-pointer transition">Money Out <span class="text-slate-400">{{ $outCount }}</span></button>
                        </div>
                    </div>

                    <!-- Progress -->
                    <div>
                        <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">
                            <span>{{ $tickedCount }} of {{ $totalLines }} ticked</span>
                            <span>{{ $tickedPct }}%</span>
                        </div>
                        <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-full rounded-full bg-rmsc-red transition-all" style="width: {{ $tickedPct }}%;"></div>
                        </div>
                    </div>
                </div>

                <div>
                    @forelse($lines as $line)
                        @php
                            $isIn = (float) $line['debit'] > 0;
                            $kind = $isIn ? 'in' : 'out';
                            $amount = $isIn ? (float) $line['debit'] : (float) $line['credit'];
                            $haystack = strtolower(($line['journal_number'] ?? '') . ' ' . ($line['cheque_no'] ?? '') . ' ' . ($line['narration'] ?? ''));
                        @endphp
                        <label wire:key="rec-line-{{ $line['journal_line_id'] }}"
                               class="recon-row"
                               x-show="(tab === 'all' || tab === '{{ $kind }}') && (q === '' || @js($haystack).includes(q.toLowerCase()))">
                            <input type="checkbox"
                                   wire:model.live="selectedLineIds"
                                   value="{{ $line['journal_line_id'] }}"
                                   class="w-5 h-5 rounded-md border-slate-300 text-rmsc-red focus:ring-rmsc-red cursor-pointer">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-mono font-bold text-xs text-slate-900">{{ $line['journal_number'] }}</span>
                                    @if($line['status'] === 'REVERSED')
                                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-500">REVERSED</span>
                                    @endif
                                    @if(!empty($line['cheque_no']))
                                        <span class="text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded bg-slate-50 border border-slate-200 text-slate-600">Chq {{ $line['cheque_no'] }}</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5 truncate" title="{{ $line['narration'] }}">
                                    <span class="font-mono text-slate-400">{{ $line['journal_date'] }}</span>
                                    <span class="mx-1 text-slate-300">•</span>{{ $line['narration'] ?: 'No narration' }}
                                </div>
                            </div>
                            <div class="text-right whitespace-nowrap">
                                <div class="font-mono font-extrabold text-sm {{ $isIn ? 'text-emerald-700' : 'text-rose-700' }}">
                                    {{ $isIn ? '+' : '−' }}{{ number_format($amount, 3) }}
                                </div>
                                <span class="inline-block mt-0.5 text-[9px] font-bold px-1.5 py-0.5 rounded border {{ $isIn ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' }}">
                                    {{ $isIn ? 'DEPOSIT' : 'PAYMENT' }}
                                </span>
                            </div>
                        </label>
                    @empty
                        <div class="px-5 py-12 text-center">
                            <div class="mx-auto w-10 h-10 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-600 inline-flex items-center justify-center">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            </div>
                            <div class="mt-2 text-sm font-bold text-slate-900">Nothing left to reconcile</div>
                            <div class="text-[11px] text-slate-500">No unreconciled bank entries up to {{ $snapshot['statement_date'] }}.</div>
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Balance receipt -->
            <div class="recon-side space-y-3 min-w-0">
                <div class="bg-white rounded-2xl border {{ $balanced ? 'border-emerald-300' : 'border-slate-200/80' }} shadow-xs overflow-hidden">
                    <div class="px-5 py-3.5 flex items-center justify-between {{ $balanced ? 'bg-emerald-50' : 'bg-slate-50' }} border-b border-slate-200/80">
                        <div class="flex items-center gap-2">
                            <span class="w-5 h-5 rounded-full bg-slate-900 text-white text-[10px] font-bold inline-flex items-center justify-center">3</span>
                            <h2 class="font-heading font-bold text-sm text-slate-900">Balance proof</h2>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $balanced ? 'bg-emerald-100 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' }}">
                            {{ $balanced ? 'BALANCED' : 'OUT OF BALANCE' }}
                        </span>
                    </div>

                    <div class="px-5 py-4 font-mono text-xs text-slate-700 space-y-2">
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="font-sans font-semibold text-slate-500">Statement balance</span>
                            <span class="font-bold text-slate-900">{{ number_format((float) $snapshot['statement_balance'], 3) }}</span>
                        </div>
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="font-sans font-semibold text-slate-500">Cleared balance</span>
                            <span class="font-bold text-slate-900">− {{ number_format((float) $snapshot['cleared_balance'], 3) }}</span>
                        </div>
                        <div class="flex items-baseline justify-between gap-3 text-[10px] text-slate-400">
                            <span class="font-sans">prior {{ number_format((float) $snapshot['prior_cleared_balance'], 3) }} + ticked {{ number_format((float) $snapshot['ticked_net'], 3) }}</span>
                        </div>

                        <div class="recon-dash my-3"></div>

                        <div class="flex items-end justify-between gap-3">
                            <span class="font-sans text-[11px] font-bold uppercase tracking-wider text-slate-500">Difference</span>
                            <span class="text-2xl font-extrabold {{ $balanced ? 'text-emerald-600' : 'text-rose-600' }}">
                                {{ number_format((float) $snapshot['difference'], 3) }}
                            </span>
                        </div>
                        <p class="font-sans text-[11px] leading-snug {{ $balanced ? 'text-emerald-700' : 'text-slate-500' }}">
                            {{ $balanced ? 'Everything matches. You can finalise this reconciliation.' : 'Keep ticking entries that appear on the statement until the difference reaches 0.000.' }}
                        </p>
                    </div>

                    <div class="px-5 py-4 bg-slate-50/70 border-t border-slate-200/80 font-mono text-xs text-slate-700 space-y-1.5">
                        <div class="font-sans text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Book proof</div>
                        <div class="flex justify-between gap-3"><span class="font-sans text-slate-500">Book balance</span><span class="font-bold text-slate-900">{{ number_format((float) $snapshot['book_balance'], 3) }}</span></div>
                        <div class="flex justify-between gap-3"><span class="font-sans text-slate-500">Outstanding deposits</span><span class="font-bold text-emerald-700">+{{ number_format((float) $snapshot['outstanding_deposits'], 3) }}</span></div>
                        <div class="flex justify-between gap-3"><span class="font-sans text-slate-500">Unpresented payments</span><span class="font-bold text-rose-700">−{{ number_format((float) $snapshot['unpresented_payments'], 3) }}</span></div>
                        <div class="recon-dash my-1.5"></div>
                        <div class="flex justify-between items-center gap-3">
                            <span class="font-sans text-slate-500">Adjusted bank balance</span>
                            <span class="font-bold text-slate-900">{{ number_format((float) $snapshot['adjusted_bank_balance'], 3) }}</span>
                        </div>
                        @php $matchesBook = abs((float) $snapshot['adjusted_bank_balance'] - (float) $snapshot['book_balance']) < 0.0005; @endphp
                        <div class="flex justify-between items-center gap-3">
                            <span class="font-sans text-slate-500">Matches book balance</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold font-sans border {{ $matchesBook ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' }}">{{ $matchesBook ? 'YES' : 'NO' }}</span>
                        </div>
                    </div>

                    <div class="px-5 py-4 border-t border-slate-200/80 space-y-2">
                        @if($this->canEdit)
                            <button @click="ask(
                                        'Finalise this bank reconciliation?',
                                        'Selected entries will be locked as reconciled and any matching pending issued cheques will be marked cleared.',
                                        'Finalise Reconciliation',
                                        'emerald',
                                        () => $wire.finalise()
                                    )"
                                    type="button"
                                    @if(! $balanced) disabled @endif
                                    class="w-full h-10 rounded-xl text-xs font-bold transition inline-flex items-center justify-center gap-1.5 {{ $balanced ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs cursor-pointer' : 'bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed' }}">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                Finalise Reconciliation
                            </button>
                        @endif
                        @if($this->canCreate || ($activeReconciliationId && $this->canEdit))
                            <button @click="ask(
                                        'Save reconciliation as draft?',
                                        'Your selected entries and statement closing balance will be saved as a draft reconciliation.',
                                        'Save Draft',
                                        'slate',
                                        () => $wire.saveDraft()
                                    )"
                                    type="button"
                                    class="w-full h-9 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs transition cursor-pointer">
                                Save as Draft
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @else
        <!-- Empty state -->
        <div class="rounded-2xl border-2 border-dashed border-slate-200 bg-white/60 px-6 py-14 text-center">
            <div class="mx-auto w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 inline-flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 10h18M5 6l7-3 7 3M4 10v8m4-8v8m4-8v8m4-8v8m4-8v8M3 21h18"/></svg>
            </div>
            <div class="mt-3 text-sm font-bold text-slate-900">Ready when you are</div>
            <p class="text-[11px] text-slate-500 mt-1 max-w-sm mx-auto">Choose a bank account, statement date and closing balance above to load the ledger entries you need to match.</p>
        </div>
    @endif

    <!-- History -->
    <div x-data="{ open: true }" class="space-y-3">
        <button type="button" @click="open = !open" class="w-full flex items-center justify-between cursor-pointer">
            <div class="flex items-center gap-2">
                <h2 class="font-heading font-bold text-sm text-slate-900">Reconciliation history</h2>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 border border-slate-200 text-slate-500">{{ count($pastReconciliations) }}</span>
            </div>
            <svg class="w-4 h-4 text-slate-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        </button>

        <div x-show="open" x-transition.opacity.duration.150ms>
            @if(count($pastReconciliations) === 0)
                <div class="rounded-2xl border border-slate-200/80 bg-white px-5 py-8 text-center text-xs text-slate-400">No bank reconciliations recorded yet.</div>
            @else
                <div class="recon-hist">
                    @foreach($pastReconciliations as $rec)
                        @php
                            $recBalanced = abs((float) $rec->difference) < 0.0005;
                        @endphp
                        <div wire:key="past-rec-{{ $rec->id }}" class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden flex flex-col">
                            <div style="height: 3px;" class="{{ $rec->isFinal() ? 'bg-emerald-400' : 'bg-amber-400' }}"></div>
                            <div class="p-4 flex-1 space-y-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="font-mono font-bold text-xs text-slate-400">#{{ $rec->id }}</div>
                                        <div class="text-sm font-bold text-slate-900 truncate" title="{{ $rec->bankAccount?->bank_name }}">{{ $rec->bankAccount?->bank_name ?: '—' }}</div>
                                        <div class="text-[11px] font-mono text-slate-500">{{ $rec->statement_date?->format('d M Y') }}</div>
                                    </div>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border shrink-0 {{ $rec->isFinal() ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200' }}">{{ $rec->status }}</span>
                                </div>

                                <div class="rounded-xl bg-slate-50 border border-slate-200/80 px-3 py-2.5 font-mono text-[11px] space-y-1">
                                    <div class="flex justify-between"><span class="font-sans text-slate-500">Statement</span><span class="font-bold text-slate-900">{{ number_format((float) $rec->statement_balance, 3) }}</span></div>
                                    <div class="flex justify-between"><span class="font-sans text-slate-500">Book</span><span class="font-bold text-slate-900">{{ number_format((float) $rec->book_balance, 3) }}</span></div>
                                    <div class="flex justify-between border-t border-dashed border-slate-300 pt-1">
                                        <span class="font-sans text-slate-500">Difference</span>
                                        <span class="font-extrabold {{ $recBalanced ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format((float) $rec->difference, 3) }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="px-4 py-2.5 border-t border-slate-100 bg-slate-50/50 flex items-center justify-end gap-1.5">
                                @if(! $rec->isFinal() && ($this->canCreate || $this->canEdit))
                                    <button type="button" wire:click="loadDraft({{ $rec->id }})"
                                            class="h-8 px-2.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-700 inline-flex items-center gap-1 cursor-pointer transition">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664zM21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        Resume
                                    </button>
                                    <button type="button" wire:click="confirmDeleteDraft({{ $rec->id }})"
                                            title="Delete draft" aria-label="Delete draft"
                                            class="w-8 h-8 inline-flex items-center justify-center text-rose-600 hover:bg-rose-50 border border-rose-200 bg-white rounded-lg cursor-pointer transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                @endif
                                <a href="{{ route('finance.bank-reconciliation.print', $rec->id) }}" target="_blank" rel="noopener"
                                   title="Print statement" aria-label="Print statement"
                                   class="w-8 h-8 inline-flex items-center justify-center text-slate-500 hover:text-slate-900 hover:bg-slate-50 border border-slate-200 bg-white rounded-lg transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <!-- New Reconciliation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showNewModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 style="width: 100%; max-width: 560px;"
                 class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">New Bank Reconciliation</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Select the bank account and enter your statement closing details</p>
                    </div>
                    <button type="button" wire:click="closeNewModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="confirmStartNew" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Bank Account *</label>
                        <select wire:model="new_bank_account_id"
                                class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                            <option value="">Select bank account...</option>
                            @foreach($bankAccounts as $bank)
                                <option value="{{ $bank->bank_account_id }}">{{ $bank->bank_name }} — {{ $bank->account_no }}</option>
                            @endforeach
                        </select>
                        @error('new_bank_account_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid gap-4" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Statement Date *</label>
                            <input type="date" wire:model="new_statement_date"
                                   class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                            @error('new_statement_date') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Closing Balance (OMR) *</label>
                            <input type="number" step="0.001" wire:model="new_statement_balance" placeholder="0.000"
                                   class="recon-num w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono font-bold text-slate-900">
                            @error('new_statement_balance') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Reference Note</label>
                        <input type="text" wire:model="new_notes" placeholder="Optional statement reference..."
                               class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900">
                        @error('new_notes') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeNewModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            Start Reconciliation
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Action Confirmation Modal (Finalise / Save Draft) -->
    <template x-teleport="body">
        <div x-show="cf.show"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none; z-index: 10000;">
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden w-full mx-auto"
                 style="max-width: 400px;"
                 role="alertdialog" aria-modal="true" aria-label="Confirm reconciliation action">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-4"
                         :class="cf.tone === 'emerald' ? 'bg-emerald-50 text-emerald-600 border border-emerald-200' : 'bg-slate-100 text-slate-700 border border-slate-200'">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1" x-text="cf.title"></h3>
                    <p class="text-xs text-slate-500 mb-6" x-text="cf.msg"></p>
                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="cf.show = false" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="button" @click="go()"
                                class="px-5 py-2 text-white font-semibold text-xs rounded-xl shadow-md cursor-pointer"
                                :class="cf.tone === 'emerald' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-rmsc-red hover:bg-rmsc-red-dark'"
                                x-text="cf.btn"></button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- Delete Draft Confirmation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showDeleteDraftModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden w-full mx-auto"
                 style="max-width: 400px;"
                 role="alertdialog" aria-modal="true" aria-label="Delete draft reconciliation">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full bg-red-100 text-red-600 flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">Delete Draft Reconciliation?</h3>
                    <p class="text-xs text-slate-500 mb-6">Are you sure you want to delete draft <span class="font-semibold text-slate-800">{{ $deletingDraftLabel }}</span>? This action cannot be undone.</p>
                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" wire:click="closeDeleteDraftModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="button" wire:click="executeDeleteDraft" class="px-5 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold text-xs rounded-xl shadow-md cursor-pointer">Delete Draft</button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>