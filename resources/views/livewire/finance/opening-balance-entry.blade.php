@php
    $obDebit  = (float) $totals['debit'];
    $obCredit = (float) $totals['credit'];
    $obDiff   = $obDebit - $obCredit;
    $obLines  = (int) $totals['line_count'];
    $obErrors = ! empty($previewRows) ? collect($previewRows)->where('valid', false)->count() : 0;
@endphp

<div class="jm-page space-y-6"
     x-data="{
        open: false,
        q: '',
        st: '',
        aq: '',
        cf: { show: false, title: '', msg: '', btn: '', run: null },
        onlyFilled: false,
        ask(title, msg, btn, run) { this.cf = { show: true, title: title, msg: msg, btn: btn, run: run } },
        go() { const r = this.cf.run; this.cf.show = false; if (r) r(); },
        filled(id) {
            const a = $wire.amounts ? $wire.amounts[id] : null;
            return !!a && ((parseFloat(a.debit) || 0) > 0 || (parseFloat(a.credit) || 0) > 0);
        },
        matches(text) {
            const s = this.aq.trim().toLowerCase();
            return s === '' || text.includes(s);
        }
     }"
     @keydown.escape.window="if (cf.show) { cf.show = false } else if ($wire.showCancelModal) { $wire.closeCancelModal() } else if (open) { open = false }">

    <style>
        /* ---- Page spacing: tighter at the top, roomy at the bottom ---- */
        .jm-page { margin-top: -.75rem; padding-bottom: 5rem; }

        /* ---- Modal system (self-contained: does not depend on compiled Tailwind classes) ---- */
        .jm-overlay {
            position: fixed;
            top: 0; right: 0; bottom: 0; left: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            overflow-y: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
            background: rgba(15, 23, 42, .62);
            -webkit-backdrop-filter: blur(4px);
            backdrop-filter: blur(4px);
            animation: jm-fade .18s ease-out both;
        }
        .jm-overlay::-webkit-scrollbar { display: none; }
        .jm-dialog {
            position: relative;
            display: flex;
            flex-direction: column;
            width: 100%;
            margin: auto;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            box-shadow: 0 30px 60px -15px rgba(15, 23, 42, .5);
            overflow: hidden;
            animation: jm-pop .28s cubic-bezier(.2, 1.2, .35, 1) both;
        }
        .jm-w-4xl { max-width: 56rem; }
        .jm-w-md  { max-width: 28rem; }
        .jm-w-sm  { max-width: 24rem; }

        /* Fixed-size New Opening Balance dialog: header + footer stay put, only the body scrolls */
        .jm-dialog.jm-fixed {
            width: min(56rem, 100%);
            height: min(46rem, calc(100vh - 2rem));
        }
        .jm-dialog.jm-fixed .jm-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
        }

        .jm-dialog .jm-head,
        .jm-dialog .jm-foot { flex: none; }
        .jm-dialog .jm-body { padding: 1.5rem; }
        .jm-dialog form .jm-foot {
            padding: .875rem 1.5rem;
            border-top: 1px solid #e2e8f0;
            background: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: .5rem;
        }

        .jm-scroll { overflow-x: auto; scrollbar-width: none; -ms-overflow-style: none; }
        .jm-scroll::-webkit-scrollbar { display: none; }
        .jm-scroll > table { min-width: 40rem; }
        /* Fixed height (not max-height) so the grid never shrinks or grows while searching */
        .jm-grid-wrap { height: clamp(11rem, 34vh, 17.5rem); overflow-y: auto; scrollbar-width: none; -ms-overflow-style: none; }
        .jm-grid-wrap::-webkit-scrollbar { display: none; }
        .jm-grid-wrap thead th { position: sticky; top: 0; z-index: 1; background: #f8fafc; }

        @keyframes jm-fade { from { opacity: 0; } to { opacity: 1; } }
        @keyframes jm-pop  { from { opacity: 0; transform: translateY(14px) scale(.97); } to { opacity: 1; transform: none; } }

        @media (max-width: 640px) {
            .jm-overlay { padding: .5rem; }
            .jm-dialog { border-radius: 1rem 1rem .75rem .75rem; }
            .jm-dialog .jm-body { padding: 1rem; }
            .jm-dialog.jm-fixed { height: calc(100vh - 1rem); }
        }
        @media (prefers-reduced-motion: reduce) {
            .jm-overlay, .jm-dialog { animation: none !important; }
        }
    </style>

    <!-- Header Banner (Title, Search, Filters & Action Buttons) -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Opening Balances</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Load balanced general ledger opening balances or import from CSV ({{ $baseCode }})</p>
        </div>

        <!-- Controls Group -->
        <div class="flex items-center gap-2 flex-wrap shrink-0">
            <!-- Search Bar (filters the vouchers listed below) -->
            <div class="relative w-52">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text"
                       x-model="q"
                       placeholder="Search voucher, narration..."
                       style="padding-left: 2.5rem !important;"
                       class="w-52 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                <button x-show="q !== ''" x-cloak @click="q = ''" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Status Filter -->
            <select x-model="st" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Status</option>
                <option value="POSTED">Posted</option>
                <option value="REVERSED">Reversed</option>
            </select>

            <!-- Clear Filters -->
            <button x-show="q !== '' || st !== ''" x-cloak @click="q = ''; st = ''" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Clear</span>
            </button>

            <!-- CSV Template -->
            <button type="button"
                    wire:click="downloadTemplate"
                    class="h-9 px-3 rounded-xl border border-slate-200 bg-white hover:border-rmsc-red hover:text-rmsc-red text-slate-700 font-semibold text-xs transition flex items-center space-x-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>CSV Template</span>
            </button>

            @if($this->canCreate)
                <!-- Import CSV (opens the entry form so the preview is visible) -->
                <label class="h-9 px-3 rounded-xl border border-slate-200 bg-white hover:border-rmsc-red hover:text-rmsc-red text-slate-700 font-semibold text-xs transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <span>Import CSV</span>
                    <input type="file" wire:model="csvFile" accept=".csv,text/csv" class="hidden" @change="open = true">
                </label>

                <!-- Create Button -->
                <button @click="open = true"
                        type="button"
                        class="h-9 px-4 bg-rmsc-red hover:bg-rose-700 active:bg-rose-800 text-white font-semibold text-xs rounded-xl shadow-xs hover:shadow transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Opening Balance</span>
                </button>
            @endif
        </div>
    </div>

    @if($formError && ! $this->canCreate)
        <div class="p-3.5 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">{{ $formError }}</div>
    @endif

    <div class="p-3.5 rounded-xl border border-sky-200 bg-sky-50 text-sky-900 text-xs font-medium flex items-start gap-2.5">
        <svg class="w-4 h-4 text-sky-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <span>Customer and supplier opening balances are loaded with outstanding invoices and bills in the data migration step</span>
    </div>

    <!-- Posted Opening Balance Vouchers Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/75 border-b border-slate-200 text-slate-600 font-semibold uppercase tracking-wider text-[11px]">
                        <th class="py-3 px-4">Voucher Number</th>
                        <th class="py-3 px-4">Date</th>
                        <th class="py-3 px-4">Branch</th>
                        <th class="py-3 px-4">Narration</th>
                        <th class="py-3 px-4 text-right">Total ({{ $baseCode }})</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-normal text-slate-700">
                    @forelse($postedVouchers as $v)
                        <tr class="hover:bg-slate-50/80 transition-colors"
                            x-show="(st === '' || st === @js($v->status)) && (q === '' || @js(strtolower($v->journal_number . ' ' . $v->narration . ' ' . ($v->branch?->branch_name ?? ''))).includes(q.toLowerCase()))">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md font-mono text-[11px] font-semibold bg-slate-100 text-slate-800 border border-slate-200">
                                    {{ $v->journal_number }}
                                </span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap text-slate-600">
                                {{ $v->journal_date ? $v->journal_date->format('d M Y') : '—' }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap text-slate-600">
                                {{ $v->branch?->branch_name ?? '—' }}
                            </td>
                            <td class="py-3 px-4 max-w-xs truncate text-slate-600" title="{{ $v->narration }}">
                                {{ $v->narration ?: '—' }}
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap font-mono font-medium text-slate-900">
                                {{ number_format((float) $v->total_debit, 3) }}
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                @if($v->status === 'POSTED')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5"></span>
                                        POSTED
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 mr-1.5"></span>
                                        {{ $v->status }}
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end space-x-1.5">
                                    @if($v->status === 'POSTED' && $this->canApprove)
                                        <button type="button"
                                                wire:click="openCancelModal({{ $v->journal_id }})"
                                                class="p-1.5 rounded-lg text-amber-600 hover:text-amber-800 hover:bg-amber-50 transition cursor-pointer"
                                                title="Cancel / Reverse">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                        </button>
                                    @elseif($v->reversingEntry)
                                        <span class="text-[10px] text-slate-400 font-medium px-1.5 py-0.5 bg-slate-100 rounded" title="Reversed by {{ $v->reversingEntry->journal_number }}">
                                            Reversed
                                        </span>
                                    @else
                                        <span class="text-[11px] text-slate-400">—</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-500">
                                <svg class="w-10 h-10 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <p class="font-medium text-slate-600">No opening balance vouchers posted yet</p>
                                <p class="text-xs text-slate-400 mt-0.5">Use New Opening Balance or Import CSV to load your starting balances.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- New Opening Balance Modal -->
    @if($this->canCreate)
        <template x-teleport="body">
        <div x-show="open" x-cloak style="display: none;" class="jm-overlay">
            <div class="jm-dialog jm-w-4xl jm-fixed" role="dialog" aria-modal="true" aria-label="New opening balance">
                <!-- Modal Header -->
                <div class="jm-head flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-slate-50/75">
                    <div>
                        <h3 class="font-heading font-bold text-lg text-slate-900">New Opening Balance</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Enter each account's balance on the start date, ensuring total debits equal total credits</p>
                    </div>
                    <button @click="open = false" type="button" class="text-slate-400 hover:text-slate-600 transition p-1 rounded-lg" title="Close">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Body -->
                <div class="jm-body space-y-4">
                    @if($formError)
                        <div class="p-3.5 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">{{ $formError }}</div>
                    @endif

                    <!-- Header Fields -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">As-of Date <span class="text-rose-500">*</span></label>
                            <input type="date" wire:model.live="as_of_date"
                                   class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition">
                            @error('as_of_date') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Branch <span class="text-rose-500">*</span></label>
                            <select wire:model="branch_id"
                                    class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition">
                                @foreach($branches as $b)
                                    <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                                @endforeach
                            </select>
                            @error('branch_id') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Narration / Memo</label>
                            <input type="text" wire:model="narration" placeholder="Opening Balances"
                                   class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition">
                        </div>
                    </div>

                    <!-- CSV Import Preview -->
                    @if(! empty($previewRows))
                        <div class="rounded-xl border border-amber-200 overflow-hidden">
                            <div class="px-4 py-3 bg-amber-50/70 border-b border-amber-200 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h4 class="font-heading font-semibold text-sm text-slate-900">CSV Import Preview ({{ count($previewRows) }} rows)</h4>
                                    <p class="text-[11px] text-slate-600">
                                        Debit <span class="font-mono font-bold">{{ number_format($previewTotalDebit, 3) }}</span>
                                        &middot; Credit <span class="font-mono font-bold">{{ number_format($previewTotalCredit, 3) }}</span>
                                        &middot; Nothing is saved until you post.
                                    </p>
                                    @if($previewHasErrors)
                                        <p class="text-[11px] font-semibold text-rose-700 mt-0.5">
                                            {{ $obErrors }} {{ \Illuminate\Support\Str::plural('row', $obErrors) }} need fixing. Correct the file and import it again.
                                        </p>
                                    @endif
                                </div>
                                <div class="flex items-center space-x-2">
                                    <button type="button" wire:click="clearCsvPreview"
                                            class="h-8 px-3 rounded-lg border border-slate-200 bg-white text-slate-600 text-xs font-semibold hover:bg-slate-50 cursor-pointer">
                                        Discard
                                    </button>
                                    @if(! $previewHasErrors)
                                        <button type="button"
                                                @click="ask(
                                                    'Apply CSV preview to grid?',
                                                    'Accounts in this CSV preview will overwrite matching amounts currently entered in the opening balance grid.',
                                                    'Apply to Grid',
                                                    () => $wire.applyCsvPreview()
                                                )"
                                                class="h-8 px-3.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold cursor-pointer">
                                            Apply to Grid
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <div class="overflow-x-auto max-h-56 overflow-y-auto">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase tracking-wider text-[11px]">
                                            <th class="py-2 px-3 w-14">Row</th>
                                            <th class="py-2 px-3">Account</th>
                                            <th class="py-2 px-3 text-right">Debit</th>
                                            <th class="py-2 px-3 text-right">Credit</th>
                                            <th class="py-2 px-3">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach($previewRows as $r)
                                            <tr class="{{ $r['valid'] ? '' : 'bg-rose-50/60' }}">
                                                <td class="py-2 px-3 font-mono text-slate-400">{{ $r['row_no'] }}</td>
                                                <td class="py-2 px-3">
                                                    <span class="font-mono font-semibold text-slate-900">{{ $r['account_code'] ?: '—' }}</span>
                                                    <span class="text-slate-600 ml-1.5">{{ $r['account_name'] }}</span>
                                                </td>
                                                <td class="py-2 px-3 text-right font-mono">{{ number_format((float) $r['debit'], 3) }}</td>
                                                <td class="py-2 px-3 text-right font-mono">{{ number_format((float) $r['credit'], 3) }}</td>
                                                <td class="py-2 px-3">
                                                    @if($r['valid'])
                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Valid</span>
                                                    @else
                                                        <span class="text-rose-700 font-semibold">{{ $r['error'] }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    <!-- Account Lines -->
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h4 class="font-heading font-semibold text-sm text-slate-900">Account Balances</h4>

                            <div class="flex items-center gap-2 flex-wrap">
                                {{-- Client-side search: filters rows in the browser, no server round trip per keystroke --}}
                                <div class="relative w-56">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                    </div>
                                    <input type="text" x-model="aq" placeholder="Search code or account name..."
                                           style="padding-left: 2.25rem !important;"
                                           class="w-56 h-8 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red/20">
                                </div>

                                <label class="h-8 px-2.5 rounded-lg border border-slate-200 bg-white flex items-center gap-1.5 text-xs font-medium text-slate-700 cursor-pointer select-none">
                                    <input type="checkbox" x-model="onlyFilled" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                                    Filled only
                                </label>

                                <button type="button"
                                        @click="ask(
                                            'Clear opening balance grid?',
                                            'All unsaved Debit and Credit amounts entered in the grid will be cleared.',
                                            'Clear Grid',
                                            () => $wire.clearGrid()
                                        )"
                                        class="h-8 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-700 font-semibold text-xs rounded-lg transition cursor-pointer">
                                    Clear Grid
                                </button>
                            </div>
                        </div>

                        <div class="border border-slate-200 rounded-xl jm-scroll">
                            <div class="jm-grid-wrap">
                                <table class="w-full text-left text-xs">
                                    <thead>
                                        <tr class="border-b border-slate-200 text-slate-600 font-semibold uppercase tracking-wider text-[11px]">
                                            <th class="py-2.5 px-3 w-28">Code</th>
                                            <th class="py-2.5 px-3">Account Name</th>
                                            <th class="py-2.5 px-3 w-28">Type</th>
                                            <th class="py-2.5 px-3 w-40 text-right">Debit</th>
                                            <th class="py-2.5 px-3 w-40 text-right">Credit</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 font-normal">
                                        @forelse($accounts as $acc)
                                            <tr wire:key="ob-acc-{{ $acc->account_id }}"
                                                x-show="(!onlyFilled || filled({{ $acc->account_id }})) && matches(@js(strtolower($acc->account_code . ' ' . $acc->account_name)))"
                                                class="hover:bg-slate-50/50">
                                                <td class="py-2 px-3 font-mono font-semibold text-slate-900">{{ $acc->account_code }}</td>
                                                <td class="py-2 px-3 text-slate-700">{{ $acc->account_name }}</td>
                                                <td class="py-2 px-3">
                                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                                        {{ $acc->accountType?->type_code ?? '' }}
                                                    </span>
                                                </td>
                                                <td class="py-1.5 px-3">
                                                    <input type="number" step="0.001" min="0"
                                                           wire:model.blur="amounts.{{ $acc->account_id }}.debit"
                                                           placeholder="0.000"
                                                           aria-label="Debit for {{ $acc->account_name }}"
                                                           class="w-full h-8 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 text-right font-mono focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red/20 px-2">
                                                </td>
                                                <td class="py-1.5 px-3">
                                                    <input type="number" step="0.001" min="0"
                                                           wire:model.blur="amounts.{{ $acc->account_id }}.credit"
                                                           placeholder="0.000"
                                                           aria-label="Credit for {{ $acc->account_name }}"
                                                           class="w-full h-8 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 text-right font-mono focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red/20 px-2">
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="py-8 text-center text-slate-400">No matching active posting accounts.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            <!-- Totals -->
                            <table class="w-full text-left text-xs border-t border-slate-200">
                                <tfoot>
                                    <tr class="bg-slate-50/80 font-semibold text-slate-800">
                                        <td class="py-2.5 px-3 text-right">Totals ({{ $baseCode }}):</td>
                                        <td class="py-2.5 px-3 w-40 text-right font-mono text-xs {{ $totals['is_balanced'] ? 'text-emerald-700' : 'text-slate-900' }}">{{ number_format($obDebit, 3) }}</td>
                                        <td class="py-2.5 px-3 w-40 text-right font-mono text-xs {{ $totals['is_balanced'] ? 'text-emerald-700' : 'text-slate-900' }}">{{ number_format($obCredit, 3) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- Balanced / Difference Status Card -->
                    <div class="rounded-xl p-3.5 border flex items-center justify-between {{ $totals['is_balanced'] ? 'bg-emerald-50/60 border-emerald-200 text-emerald-900' : 'bg-rose-50/60 border-rose-200 text-rose-900' }}">
                        <div class="flex items-center space-x-2">
                            @if($totals['is_balanced'])
                                <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <div>
                                    <p class="font-semibold text-xs text-emerald-800">Balanced Opening Entry</p>
                                    <p class="text-[11px] text-emerald-600">Total debits and credits match exactly. {{ $obLines }} {{ \Illuminate\Support\Str::plural('line', $obLines) }} filled.</p>
                                </div>
                            @else
                                <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                <div>
                                    <p class="font-semibold text-xs text-rose-800">Unbalanced Opening Entry</p>
                                    <p class="text-[11px] text-rose-600">{{ $obDiff > 0 ? 'Credits are short.' : 'Debits are short.' }} Debits and credits must balance before posting.</p>
                                </div>
                            @endif
                        </div>

                        <div class="text-right">
                            <span class="text-[11px] uppercase tracking-wider font-semibold text-slate-500 block">Out of Balance</span>
                            <span class="font-mono font-bold text-sm {{ $totals['is_balanced'] ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ number_format(abs($obDiff), 3) }} {{ $baseCode }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="jm-foot px-6 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-between">
                    <button @click="open = false" type="button"
                            class="h-9 px-4 border border-slate-200 hover:bg-white text-slate-700 font-semibold text-xs rounded-xl transition cursor-pointer">
                        Cancel
                    </button>

                    <button @click="ask(
                                'Post opening balances?',
                                'The opening balances will be posted to the general ledger as of the date you chose. You can reverse the voucher later if needed.',
                                'Post Opening Balances',
                                () => $wire.postOpeningBalances().then(() => { if (!$wire.formError) open = false })
                            )"
                            type="button"
                            @if(! $totals['is_balanced']) disabled @endif
                            class="h-9 px-4 bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white font-semibold text-xs rounded-xl shadow-xs hover:shadow transition flex items-center space-x-1.5 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Post Opening Balances</span>
                    </button>
                </div>
            </div>
        </div>
        </template>
    @endif

    <!-- Cancel / Reverse Opening Balance Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showCancelModal"
             x-transition.opacity.duration.150ms
             class="jm-overlay"
             style="display: none;">
            <div class="jm-dialog jm-w-md" role="dialog" aria-modal="true" aria-label="Reverse opening balance">
                <form wire:submit.prevent="cancelOpeningVoucher" style="display: contents">
                    <div class="jm-body" style="display: flex; flex-direction: column; gap: 1rem;">
                        <div style="display: flex; align-items: flex-start; gap: .875rem;">
                            <div style="width: 2.75rem; height: 2.75rem; flex: none;"
                                 class="rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-200">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                            </div>

                            <div style="min-width: 0; flex: 1 1 auto;">
                                <h3 class="font-heading font-bold text-base text-slate-900" style="margin: 0; line-height: 1.3;">Reverse Opening Balance</h3>
                                <p class="text-xs text-slate-500" style="margin: .35rem 0 0; line-height: 1.45;">
                                    This will create an equal and opposite entry to cancel <strong class="font-mono text-slate-800">{{ $cancellingVoucherNumber }}</strong>. You can then post corrected balances.
                                </p>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700" style="margin-bottom: .375rem;">Reason for Reversal <span class="text-rose-500">*</span></label>
                            <textarea rows="3" wire:model="cancelReason" placeholder="e.g. Wrong as-of date or incorrect amounts"
                                      style="padding: .65rem .85rem;"
                                      class="w-full rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition"></textarea>
                            @error('cancelReason') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="jm-foot px-6 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-end space-x-2">
                        <button type="button" wire:click="closeCancelModal"
                                class="h-9 px-4 border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl transition cursor-pointer">
                            Back
                        </button>
                        <button type="submit"
                                class="h-9 px-4 bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">
                            Confirm Reversal
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Generic Action Confirmation Dialog (used by Post) -->
    <template x-teleport="body">
        <div x-show="cf.show"
             x-transition.opacity.duration.150ms
             class="jm-overlay"
             style="display: none; z-index: 10000;">
            <div class="jm-dialog jm-w-sm" role="alertdialog" aria-modal="true" aria-label="Confirm action">
                <div class="jm-body space-y-4">
                    <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center border border-emerald-200">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>

                    <div>
                        <h3 class="font-heading font-bold text-base text-slate-900" x-text="cf.title"></h3>
                        <p class="text-xs text-slate-500 mt-1" x-text="cf.msg"></p>
                    </div>
                </div>

                <div class="jm-foot px-6 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-end space-x-2">
                    <button @click="cf.show = false" type="button"
                            class="h-9 px-4 border border-slate-200 hover:bg-white text-slate-700 font-semibold text-xs rounded-xl transition cursor-pointer">
                        Cancel
                    </button>
                    <button @click="go()" type="button"
                            class="h-9 px-4 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer"
                            x-text="cf.btn">
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>