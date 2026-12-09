<div class="jm-page space-y-6"
     x-data="{
        cf: { show: false, title: '', msg: '', btn: '', run: null },
        ask(title, msg, btn, run) { this.cf = { show: true, title: title, msg: msg, btn: btn, run: run } },
        go() { const r = this.cf.run; this.cf.show = false; if (r) r(); }
     }"
     @keydown.escape.window="if (cf.show) { cf.show = false } else if ($wire.showModal || $wire.showViewModal || $wire.showReverseModal || $wire.showDeleteModal) { $wire.closeModals() }">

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
            background: rgba(15, 23, 42, .62);
            -webkit-backdrop-filter: blur(4px);
            backdrop-filter: blur(4px);
            animation: jm-fade .18s ease-out both;
        }
        .jm-dialog {
            position: relative;
            display: flex;
            flex-direction: column;
            width: 100%;
            max-height: calc(100vh - 2rem);
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            box-shadow: 0 30px 60px -15px rgba(15, 23, 42, .5);
            overflow: hidden;
            animation: jm-pop .28s cubic-bezier(.2, 1.2, .35, 1) both;
        }
        .jm-w-4xl { max-width: 56rem; }
        .jm-w-3xl { max-width: 48rem; }
        .jm-w-md  { max-width: 28rem; }
        .jm-w-sm  { max-width: 24rem; }

        .jm-dialog > .jm-head,
        .jm-dialog > .jm-foot { flex: none; }
        .jm-dialog > .jm-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; padding: 1.5rem; }

        .jm-scroll { overflow-x: auto; }
        .jm-scroll > table { min-width: 44rem; }

        @keyframes jm-fade { from { opacity: 0; } to { opacity: 1; } }
        @keyframes jm-pop  { from { opacity: 0; transform: translateY(14px) scale(.97); } to { opacity: 1; transform: none; } }

        @media (max-width: 640px) {
            .jm-overlay { padding: .5rem; align-items: flex-end; }
            .jm-dialog { max-height: calc(100vh - 1rem); border-radius: 1rem 1rem .75rem .75rem; }
            .jm-dialog > .jm-body { padding: 1rem; }
        }
        @media (prefers-reduced-motion: reduce) {
            .jm-overlay, .jm-dialog { animation: none !important; }
        }
    </style>

    <!-- Header Banner (Title, Search, Filters & Action Button) -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Manual Journal Entries</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">General ledger journal vouchers, manual adjustments, and reversing entries</p>
        </div>

        <!-- Controls Group -->
        <div class="flex items-center gap-2 flex-wrap shrink-0">
            <!-- Search Bar -->
            <div class="relative w-52">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search number, narration..."
                       style="padding-left: 2.5rem !important;"
                       class="w-52 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                @if($search)
                    <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                @endif
            </div>

            <!-- Status Filter -->
            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Status</option>
                <option value="DRAFT">Draft</option>
                <option value="POSTED">Posted</option>
                <option value="REVERSED">Reversed</option>
            </select>

            <!-- Source Filter -->
            <select wire:model.live="source_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Sources</option>
                @foreach(($sourceLabels ?? []) as $code => $lbl)
                    <option value="{{ $code }}">{{ $lbl }}</option>
                @endforeach
            </select>

            <!-- Date From -->
            <input type="date"
                   wire:model.live="date_from"
                   title="From Date"
                   class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition px-2.5 cursor-pointer">

            <!-- Date To -->
            <input type="date"
                   wire:model.live="date_to"
                   title="To Date"
                   class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition px-2.5 cursor-pointer">

            <!-- Clear Filters Button -->
            @if($search || $status_filter !== '' || $source_filter !== '' || $date_from || $date_to)
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Clear</span>
                </button>
            @endif

            <!-- Create Button -->
            @can('create', App\Models\JournalEntry::class)
                <button wire:click="openCreateModal"
                        type="button"
                        class="h-9 px-4 bg-rmsc-red hover:bg-rose-700 active:bg-rose-800 text-white font-semibold text-xs rounded-xl shadow-xs hover:shadow transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Journal Entry</span>
                </button>
            @endcan
        </div>
    </div>

    <!-- Journals Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/75 border-b border-slate-200 text-slate-600 font-semibold uppercase tracking-wider text-[11px]">
                        <th class="py-3 px-4">Journal Number</th>
                        <th class="py-3 px-4">Date</th>
                        <th class="py-3 px-4">Branch</th>
                        <th class="py-3 px-4">Source</th>
                        <th class="py-3 px-4">Narration</th>
                        <th class="py-3 px-4 text-right">Debit (OMR)</th>
                        <th class="py-3 px-4 text-right">Credit (OMR)</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-normal text-slate-700">
                    @forelse($journals as $j)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="py-3 px-4 whitespace-nowrap font-medium text-slate-900">
                                @if($j->journal_number)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md font-mono text-[11px] font-semibold bg-slate-100 text-slate-800 border border-slate-200">
                                        {{ $j->journal_number }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium bg-amber-50 text-amber-700 border border-amber-200">
                                        Draft #{{ $j->journal_id }}
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap text-slate-600">
                                {{ $j->journal_date ? $j->journal_date->format('d M Y') : '—' }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap text-slate-600">
                                {{ $j->branch?->branch_name ?? 'Headquarters' }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase tracking-wider {{ $j->source_type === 'REVERSAL' ? 'bg-purple-50 text-purple-700 border border-purple-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                                    {{ ($sourceLabels[$j->source_type ?? 'MANUAL'] ?? ($j->source_type ?? 'MANUAL')) }}
                                </span>
                            </td>
                            <td class="py-3 px-4 max-w-xs truncate text-slate-600" title="{{ $j->narration }}">
                                {{ $j->narration ?: '—' }}
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap font-mono font-medium text-slate-900">
                                {{ number_format((float) $j->total_debit, 3) }}
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap font-mono font-medium text-slate-900">
                                {{ number_format((float) $j->total_credit, 3) }}
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                @if($j->status === 'POSTED')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5"></span>
                                        POSTED
                                    </span>
                                @elseif($j->status === 'REVERSED')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 mr-1.5"></span>
                                        REVERSED
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 mr-1.5"></span>
                                        DRAFT
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end space-x-1.5">
                                    <!-- View Action -->
                                    <button wire:click="openViewModal({{ $j->journal_id }})"
                                            type="button"
                                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition cursor-pointer"
                                            title="View Details">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </button>

                                    @if($j->isDraft())
                                        <!-- Edit Action -->
                                        @can('update', $j)
                                            <button wire:click="openEditModal({{ $j->journal_id }})"
                                                    type="button"
                                                    class="p-1.5 rounded-lg text-blue-600 hover:text-blue-800 hover:bg-blue-50 transition cursor-pointer"
                                                    title="Edit Draft">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                        @endcan

                                        <!-- Post Action (styled confirmation dialog) -->
                                        @can('post', $j)
                                            <button @click="ask(
                                                        'Post this journal entry?',
                                                        @js('Draft entry ' . ($j->journal_number ?: '#' . $j->journal_id) . ' will be posted to the general ledger. Posted entries are locked and can no longer be edited.'),
                                                        'Post Entry',
                                                        () => $wire.postJournal({{ $j->journal_id }})
                                                    )"
                                                    type="button"
                                                    class="p-1.5 rounded-lg text-emerald-600 hover:text-emerald-800 hover:bg-emerald-50 transition cursor-pointer"
                                                    title="Post Journal">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            </button>
                                        @endcan

                                        <!-- Delete Action -->
                                        @can('delete', $j)
                                            <button wire:click="confirmDelete({{ $j->journal_id }})"
                                                    type="button"
                                                    class="p-1.5 rounded-lg text-rose-600 hover:text-rose-800 hover:bg-rose-50 transition cursor-pointer"
                                                    title="Delete Draft">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        @endcan
                                    @endif

                                    @if($j->isPosted())
                                        <!-- Reverse Action -->
                                        @can('reverse', $j)
                                            @if(! $j->reversingEntry)
                                                <button wire:click="confirmReverse({{ $j->journal_id }})"
                                                        type="button"
                                                        class="p-1.5 rounded-lg text-amber-600 hover:text-amber-800 hover:bg-amber-50 transition cursor-pointer"
                                                        title="Reverse Journal">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                                </button>
                                            @else
                                                <span class="text-[10px] text-slate-400 font-medium px-1.5 py-0.5 bg-slate-100 rounded" title="Reversed by {{ $j->reversingEntry->journal_number }}">
                                                    Reversed
                                                </span>
                                            @endif
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-12 text-center text-slate-500">
                                <svg class="w-10 h-10 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <p class="font-medium text-slate-600">No journal entries found</p>
                                <p class="text-xs text-slate-400 mt-0.5">Try adjusting your search criteria or create a new journal entry.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($journals->hasPages())
            <div class="p-4 border-t border-slate-200">
                {{ $journals->links() }}
            </div>
        @endif
    </div>

    <!-- Create / Edit Modal -->
    @if($showModal)
        <template x-teleport="body">
        <div class="jm-overlay">
            <div class="jm-dialog jm-w-4xl" role="dialog" aria-modal="true" aria-label="{{ $isEdit ? 'Edit draft journal entry' : 'New journal entry' }}">
                <!-- Modal Header -->
                <div class="jm-head flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-slate-50/75">
                    <div>
                        <h3 class="font-heading font-bold text-lg text-slate-900">
                            {{ $isEdit ? 'Edit Draft Journal Entry' : 'New Journal Entry' }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Enter general ledger lines ensuring total debits equal total credits</p>
                    </div>
                    <button wire:click="closeModals" type="button" class="text-slate-400 hover:text-slate-600 transition p-1 rounded-lg" title="Close">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Body -->
                <div class="jm-body space-y-6">
                    <!-- Header Fields -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Journal Date <span class="text-rose-500">*</span></label>
                            <input type="date"
                                   wire:model.live="journal_date"
                                   class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition">
                            @error('journal_date') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Branch (Optional)</label>
                            <select wire:model.live="branch_id"
                                    class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition">
                                <option value="">Headquarters / General</option>
                                @foreach($branches as $b)
                                    <option value="{{ $b->branch_id }}">{{ $b->branch_code }} - {{ $b->branch_name }}</option>
                                @endforeach
                            </select>
                            @error('branch_id') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Narration / Memo</label>
                            <input type="text"
                                   wire:model.live="narration"
                                   placeholder="Reason or notes for entry"
                                   class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition">
                            @error('narration') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Line Items Table -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="font-heading font-semibold text-sm text-slate-900">Journal Lines (Min. 2)</h4>
                            <button wire:click="addLine"
                                    type="button"
                                    class="h-7 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-700 font-semibold text-xs rounded-lg transition flex items-center space-x-1 cursor-pointer">
                                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span>Add Line</span>
                            </button>
                        </div>

                        <div class="border border-slate-200 rounded-xl jm-scroll">
                            <table class="w-full text-left text-xs">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase tracking-wider text-[11px]">
                                        <th class="py-2.5 px-3 w-10 text-center">#</th>
                                        <th class="py-2.5 px-3 w-56">Posting Account <span class="text-rose-500">*</span></th>
                                        <th class="py-2.5 px-3 w-24">Currency</th>
                                        <th class="py-2.5 px-3">Line Memo / Narration</th>
                                        <th class="py-2.5 px-3 w-36 text-right">Debit</th>
                                        <th class="py-2.5 px-3 w-36 text-right">Credit</th>
                                        <th class="py-2.5 px-3 w-12 text-center"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 font-normal">
                                    @foreach($lines as $index => $line)
                                        @php
                                            $conv = $lineConversions[$index] ?? [
                                                'currency_code' => $baseCurrencyCode ?? 'OMR',
                                                'is_foreign' => false,
                                                'has_rate' => true,
                                                'rate' => 1.0,
                                                'raw_debit' => 0.0,
                                                'raw_credit' => 0.0,
                                                'base_debit' => 0.0,
                                                'base_credit' => 0.0,
                                            ];
                                        @endphp
                                        <tr class="hover:bg-slate-50/50">
                                            <td class="py-2 px-3 text-center text-slate-400 font-mono text-xs align-top pt-3">
                                                {{ $index + 1 }}
                                            </td>
                                            <td class="py-2 px-3 align-top">
                                                <select wire:model.live="lines.{{ $index }}.account_id"
                                                        class="w-full h-8 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red/20 px-2">
                                                    <option value="">-- Select Account --</option>
                                                    @foreach($accounts as $acc)
                                                        <option value="{{ $acc->account_id }}">{{ $acc->account_code }} - {{ $acc->account_name }}</option>
                                                    @endforeach
                                                </select>
                                                @error("lines.{$index}.account_id")
                                                    <span class="text-[10px] text-rose-500 mt-0.5 block">{{ $message }}</span>
                                                @enderror
                                            </td>
                                            <td class="py-2 px-3 align-top">
                                                <select wire:model.live="lines.{{ $index }}.currency_code"
                                                        class="w-full h-8 rounded-lg border border-slate-200 bg-white text-xs font-mono font-semibold text-slate-800 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red/20 px-2">
                                                    @foreach($currencies as $curr)
                                                        <option value="{{ $curr->currency_code }}">{{ $curr->currency_code }}</option>
                                                    @endforeach
                                                </select>
                                                @if($conv['is_foreign'] && ! $conv['has_rate'])
                                                    <span class="text-[10px] font-semibold text-rose-600 mt-0.5 block">No rate</span>
                                                @endif
                                                @error("lines.{$index}.currency_code")
                                                    <span class="text-[10px] text-rose-500 mt-0.5 block">{{ $message }}</span>
                                                @enderror
                                            </td>
                                            <td class="py-2 px-3 align-top">
                                                <input type="text"
                                                       wire:model.live="lines.{{ $index }}.narration"
                                                       placeholder="Optional memo"
                                                       class="w-full h-8 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red/20 px-2">
                                            </td>
                                            <td class="py-2 px-3 align-top">
                                                <input type="number"
                                                       step="0.001"
                                                       min="0"
                                                       wire:model.live.debounce.250ms="lines.{{ $index }}.debit"
                                                       placeholder="0.000"
                                                       class="w-full h-8 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 text-right font-mono focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red/20 px-2">
                                                @if($conv['is_foreign'] && $conv['has_rate'] && $conv['raw_debit'] > 0)
                                                    <span class="text-[10px] text-slate-500 font-mono mt-0.5 block text-right">
                                                        = {{ number_format($conv['base_debit'], 3) }} {{ $baseCurrencyCode ?? 'OMR' }} @ {{ number_format((float) $conv['rate'], 6) }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="py-2 px-3 align-top">
                                                <input type="number"
                                                       step="0.001"
                                                       min="0"
                                                       wire:model.live.debounce.250ms="lines.{{ $index }}.credit"
                                                       placeholder="0.000"
                                                       class="w-full h-8 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 text-right font-mono focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red/20 px-2">
                                                @if($conv['is_foreign'] && $conv['has_rate'] && $conv['raw_credit'] > 0)
                                                    <span class="text-[10px] text-slate-500 font-mono mt-0.5 block text-right">
                                                        = {{ number_format($conv['base_credit'], 3) }} {{ $baseCurrencyCode ?? 'OMR' }} @ {{ number_format((float) $conv['rate'], 6) }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="py-2 px-3 text-center align-top pt-2.5">
                                                @if(count($lines) > 2)
                                                    <button wire:click="removeLine({{ $index }})"
                                                            type="button"
                                                            class="p-1 text-slate-400 hover:text-rose-600 transition rounded"
                                                            title="Remove line">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="bg-slate-50/80 border-t border-slate-200 font-semibold text-slate-800">
                                        <td colspan="4" class="py-2.5 px-3 text-right">Totals ({{ $baseCurrencyCode ?? 'OMR' }}):</td>
                                        <td class="py-2.5 px-3 text-right font-mono text-xs {{ $this->isBalanced ? 'text-emerald-700' : 'text-slate-900' }}">
                                            {{ number_format($this->totalDebit, 3) }}
                                        </td>
                                        <td class="py-2.5 px-3 text-right font-mono text-xs {{ $this->isBalanced ? 'text-emerald-700' : 'text-slate-900' }}">
                                            {{ number_format($this->totalCredit, 3) }}
                                        </td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- Balanced / Difference Status Card -->
                    <div class="rounded-xl p-3.5 border flex items-center justify-between {{ $this->isBalanced ? 'bg-emerald-50/60 border-emerald-200 text-emerald-900' : 'bg-rose-50/60 border-rose-200 text-rose-900' }}">
                        <div class="flex items-center space-x-2">
                            @if($this->isBalanced)
                                <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <div>
                                    <p class="font-semibold text-xs text-emerald-800">Balanced Journal Entry</p>
                                    <p class="text-[11px] text-emerald-600">Total debits and credits match exactly.</p>
                                </div>
                            @else
                                <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                <div>
                                    <p class="font-semibold text-xs text-rose-800">Unbalanced Journal Entry</p>
                                    <p class="text-[11px] text-rose-600">Debits and credits must balance before saving or posting.</p>
                                </div>
                            @endif
                        </div>

                        <div class="text-right">
                            <span class="text-[11px] uppercase tracking-wider font-semibold text-slate-500 block">Out of Balance</span>
                            <span class="font-mono font-bold text-sm {{ $this->isBalanced ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ number_format($this->difference, 3) }} OMR
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="jm-foot px-6 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-between">
                    <button wire:click="closeModals"
                            type="button"
                            class="h-9 px-4 border border-slate-200 hover:bg-white text-slate-700 font-semibold text-xs rounded-xl transition cursor-pointer">
                        Cancel
                    </button>

                    <div class="flex items-center space-x-2">
                        <!-- Save Draft Button -->
                        <button @click="ask(
                                    'Save draft journal entry?',
                                    'This journal entry will be saved as a draft so you can review or post it later.',
                                    'Save Draft',
                                    () => $wire.saveDraft()
                                )"
                                type="button"
                                @if(! $this->isBalanced) disabled @endif
                                class="h-9 px-4 border border-slate-200 bg-white hover:bg-slate-100 text-slate-800 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/></svg>
                            <span>Save Draft</span>
                        </button>

                        <!-- Save & Post Button (styled confirmation dialog) -->
                        <button @click="ask(
                                    'Save and post this entry?',
                                    'The journal entry will be saved and posted to the general ledger. Posted entries are locked and can no longer be edited.',
                                    'Save & Post',
                                    () => $wire.saveAndPost()
                                )"
                                type="button"
                                @if(! $this->isBalanced) disabled @endif
                                class="h-9 px-4 bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white font-semibold text-xs rounded-xl shadow-xs hover:shadow transition flex items-center space-x-1.5 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Save &amp; Post</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        </template>
    @endif

    <!-- View Mode Modal (Read Only) -->
    @if($showViewModal && $viewJournal)
        <template x-teleport="body">
        <div class="jm-overlay">
            <div class="jm-dialog jm-w-3xl" role="dialog" aria-modal="true" aria-label="Journal entry details">
                <!-- Header -->
                <div class="jm-head flex items-center justify-between px-6 py-4 border-b border-slate-200 bg-slate-50/75">
                    <div class="flex items-center space-x-3">
                        <h3 class="font-heading font-bold text-lg text-slate-900">
                            {{ $viewJournal->journal_number ?: "Draft #{$viewJournal->journal_id}" }}
                        </h3>
                        @if($viewJournal->status === 'POSTED')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                POSTED
                            </span>
                        @elseif($viewJournal->status === 'REVERSED')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                REVERSED
                            </span>
                        @else
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                DRAFT
                            </span>
                        @endif
                    </div>
                    <button wire:click="closeModals" type="button" class="text-slate-400 hover:text-slate-600 transition p-1 rounded-lg" title="Close">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Body -->
                <div class="jm-body space-y-6">
                    <!-- Reversal Link Notice -->
                    @if($viewJournal->reversedOf)
                        <div class="p-3 bg-purple-50 border border-purple-200 rounded-xl flex items-center justify-between text-xs text-purple-900">
                            <div>
                                <span class="font-semibold">Reversal Entry:</span>
                                <span>This entry reverses <strong>{{ $viewJournal->reversedOf->journal_number ?: "#{$viewJournal->reversedOf->journal_id}" }}</strong>.</span>
                            </div>
                            <button wire:click="openViewModal({{ $viewJournal->reversedOf->journal_id }})" type="button" class="text-purple-700 hover:text-purple-900 font-semibold underline cursor-pointer">
                                View Original
                            </button>
                        </div>
                    @endif

                    @if($viewJournal->reversingEntry)
                        <div class="p-3 bg-rose-50 border border-rose-200 rounded-xl flex items-center justify-between text-xs text-rose-900">
                            <div>
                                <span class="font-semibold">Reversed:</span>
                                <span>This entry has been reversed by <strong>{{ $viewJournal->reversingEntry->journal_number ?: "#{$viewJournal->reversingEntry->journal_id}" }}</strong>.</span>
                            </div>
                            <button wire:click="openViewModal({{ $viewJournal->reversingEntry->journal_id }})" type="button" class="text-rose-700 hover:text-rose-900 font-semibold underline cursor-pointer">
                                View Reversal
                            </button>
                        </div>
                    @endif

                    <!-- Header Information Grid -->
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-100 text-xs">
                        <div>
                            <span class="text-slate-400 block text-[11px]">Date</span>
                            <span class="font-semibold text-slate-800">{{ $viewJournal->journal_date ? $viewJournal->journal_date->format('d M Y') : '—' }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block text-[11px]">Fiscal Period</span>
                            <span class="font-semibold text-slate-800">{{ $viewJournal->fiscalPeriod?->period_name ?? '—' }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block text-[11px]">Branch</span>
                            <span class="font-semibold text-slate-800">{{ $viewJournal->branch?->branch_name ?? 'Headquarters' }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block text-[11px]">Source</span>
                            <span class="font-semibold text-slate-800">{{ ($sourceLabels[$viewJournal->source_type ?? 'MANUAL'] ?? ($viewJournal->source_type ?? 'MANUAL')) }}</span>
                        </div>
                        <div class="col-span-2 md:col-span-4 border-t border-slate-200/60 pt-2">
                            <span class="text-slate-400 block text-[11px]">Narration</span>
                            <span class="text-slate-800 font-medium">{{ $viewJournal->narration ?: '—' }}</span>
                        </div>
                        @if($viewJournal->posted_at)
                            <div>
                                <span class="text-slate-400 block text-[11px]">Posted By</span>
                                <span class="text-slate-800 font-medium">{{ $viewJournal->poster?->full_name ?? 'System' }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[11px]">Posted At</span>
                                <span class="text-slate-800 font-medium">{{ $viewJournal->posted_at->format('d M Y H:i') }}</span>
                            </div>
                        @endif
                    </div>

                    <!-- Lines Table -->
                    <div class="border border-slate-200 rounded-xl jm-scroll">
                        <table class="w-full text-left text-xs" style="min-width: 38rem;">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase tracking-wider text-[11px]">
                                    <th class="py-2.5 px-3">Account</th>
                                    <th class="py-2.5 px-3">Line Memo</th>
                                    <th class="py-2.5 px-3 text-center">Currency</th>
                                    <th class="py-2.5 px-3 text-right">Foreign Amt</th>
                                    <th class="py-2.5 px-3 text-right">Rate</th>
                                    <th class="py-2.5 px-3 text-right">Debit ({{ $baseCurrencyCode ?? 'OMR' }})</th>
                                    <th class="py-2.5 px-3 text-right">Credit ({{ $baseCurrencyCode ?? 'OMR' }})</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-normal">
                                @foreach($viewJournal->lines as $line)
                                    @php
                                        $lineCode = strtoupper(trim((string) ($line->currency_code ?: ($baseCurrencyCode ?? 'OMR'))));
                                        $isForeignLine = $lineCode !== ($baseCurrencyCode ?? 'OMR');
                                        $foreignAmt = (float) ($line->foreign_debit ?? 0) > 0
                                            ? (float) $line->foreign_debit
                                            : ((float) ($line->foreign_credit ?? 0) > 0 ? (float) $line->foreign_credit : 0.0);
                                    @endphp
                                    <tr class="hover:bg-slate-50/50">
                                        <td class="py-2 px-3">
                                            <span class="font-mono font-semibold text-slate-900">{{ $line->account?->account_code }}</span>
                                            <span class="text-slate-600 ml-1.5">{{ $line->account?->account_name }}</span>
                                        </td>
                                        <td class="py-2 px-3 text-slate-600">
                                            {{ $line->narration ?: '—' }}
                                        </td>
                                        <td class="py-2 px-3 text-center font-mono font-semibold text-slate-700">
                                            {{ $lineCode }}
                                        </td>
                                        <td class="py-2 px-3 text-right font-mono text-slate-700">
                                            @if($isForeignLine)
                                                {{ number_format($foreignAmt, 3) }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="py-2 px-3 text-right font-mono text-slate-600">
                                            {{ number_format((float) ($line->exchange_rate ?? 1), 6) }}
                                        </td>
                                        <td class="py-2 px-3 text-right font-mono font-medium text-slate-900">
                                            {{ (float) $line->debit > 0 ? number_format((float) $line->debit, 3) : '—' }}
                                        </td>
                                        <td class="py-2 px-3 text-right font-mono font-medium text-slate-900">
                                            {{ (float) $line->credit > 0 ? number_format((float) $line->credit, 3) : '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="bg-slate-50/80 border-t border-slate-200 font-semibold text-slate-900">
                                    <td colspan="5" class="py-2.5 px-3 text-right">Totals:</td>
                                    <td class="py-2.5 px-3 text-right font-mono text-xs">
                                        {{ number_format((float) $viewJournal->total_debit, 3) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono text-xs">
                                        {{ number_format((float) $viewJournal->total_credit, 3) }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- Footer -->
                <div class="jm-foot px-6 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-end">
                    <button wire:click="closeModals"
                            type="button"
                            class="h-9 px-4 border border-slate-200 hover:bg-white text-slate-700 font-semibold text-xs rounded-xl transition cursor-pointer">
                        Close
                    </button>
                </div>
            </div>
        </div>
        </template>
    @endif

    <!-- Reverse Confirmation Modal -->
    @if($showReverseModal)
        <template x-teleport="body">
        <div class="jm-overlay">
            <div class="jm-dialog jm-w-md" role="dialog" aria-modal="true" aria-label="Reverse journal entry">
                <div class="jm-body space-y-4">
                    <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-200">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                    </div>

                    <div>
                        <h3 class="font-heading font-bold text-base text-slate-900">Reverse Journal Entry</h3>
                        <p class="text-xs text-slate-500 mt-1">
                            This will create an equal and opposite posted journal entry to cancel <strong>{{ $journalToReverseNumber }}</strong>, marking the original as reversed.
                        </p>
                    </div>

                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Reversal Date <span class="text-rose-500">*</span></label>
                            <input type="date"
                                   wire:model="reversal_date"
                                   class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition">
                            @error('reversal_date') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Reason for Reversal (Optional)</label>
                            <input type="text"
                                   wire:model="reversal_reason"
                                   placeholder="e.g. Inadvertent double posting"
                                   class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition">
                            @error('reversal_reason') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </div>

                <div class="jm-foot px-6 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-end space-x-2">
                    <button wire:click="closeModals"
                            type="button"
                            class="h-9 px-4 border border-slate-200 hover:bg-white text-slate-700 font-semibold text-xs rounded-xl transition cursor-pointer">
                        Cancel
                    </button>
                    <button wire:click="reverseJournal"
                            type="button"
                            class="h-9 px-4 bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">
                        Confirm Reversal
                    </button>
                </div>
            </div>
        </div>
        </template>
    @endif

    <!-- Delete Confirmation Modal -->
    @if($showDeleteModal)
        <template x-teleport="body">
        <div class="jm-overlay">
            <div class="jm-dialog jm-w-sm" role="dialog" aria-modal="true" aria-label="Delete draft entry">
                <div class="jm-body space-y-4">
                    <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center border border-rose-200">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>

                    <div>
                        <h3 class="font-heading font-bold text-base text-slate-900">Delete Draft Entry</h3>
                        <p class="text-xs text-slate-500 mt-1">
                            Are you sure you want to delete draft journal entry <strong>{{ $journalToDeleteNumber }}</strong>? This action cannot be undone.
                        </p>
                    </div>
                </div>

                <div class="jm-foot px-6 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-end space-x-2">
                    <button wire:click="closeModals"
                            type="button"
                            class="h-9 px-4 border border-slate-200 hover:bg-white text-slate-700 font-semibold text-xs rounded-xl transition cursor-pointer">
                        Cancel
                    </button>
                    <button wire:click="deleteJournal"
                            type="button"
                            class="h-9 px-4 bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">
                        Delete Draft
                    </button>
                </div>
            </div>
        </div>
        </template>
    @endif

    <!-- Generic Action Confirmation Dialog (used by Post and Save & Post) -->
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
                    <button @click="cf.show = false"
                            type="button"
                            class="h-9 px-4 border border-slate-200 hover:bg-white text-slate-700 font-semibold text-xs rounded-xl transition cursor-pointer">
                        Cancel
                    </button>
                    <button @click="go()"
                            type="button"
                            class="h-9 px-4 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer"
                            x-text="cf.btn">
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>