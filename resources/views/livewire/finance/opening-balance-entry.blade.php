<div class="space-y-6" style="padding-bottom: 5rem;">
    <!-- Masthead -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Opening Balances</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Load balanced general ledger opening balances or import from CSV ({{ $baseCode }})</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <button type="button"
                    wire:click="downloadTemplate"
                    class="h-9 px-3.5 rounded-xl border border-slate-200 bg-white hover:border-rmsc-red hover:text-rmsc-red text-slate-700 font-semibold text-xs transition flex items-center gap-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Download CSV Template</span>
            </button>

            @if($this->canCreate)
                <label class="h-9 px-3.5 rounded-xl border border-slate-200 bg-white hover:border-rmsc-red hover:text-rmsc-red text-slate-700 font-semibold text-xs transition flex items-center gap-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <span>Import CSV</span>
                    <input type="file" wire:model="csvFile" accept=".csv,text/csv" class="hidden">
                </label>
            @endif
        </div>
    </div>

    <!-- Excluded AR/AP Control Account Notice -->
    <div class="p-3.5 rounded-xl border border-sky-200 bg-sky-50 text-sky-900 text-xs font-medium flex items-start gap-2.5">
        <svg class="w-4 h-4 text-sky-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <span>Customer and supplier opening balances are loaded with outstanding invoices and bills in the data migration step</span>
    </div>

    @if($formError)
        <div class="p-3.5 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">
            {{ $formError }}
        </div>
    @endif

    <!-- CSV Preview Panel -->
    @if(! empty($previewRows))
        <div class="bg-white rounded-2xl border border-amber-200 shadow-xs overflow-hidden">
            <div class="px-5 py-3.5 bg-amber-50/70 border-b border-amber-200 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-heading font-bold text-sm text-slate-900">CSV Import Preview ({{ count($previewRows) }} rows)</h2>
                    <p class="text-[11px] text-slate-600">
                        Total Debit: <span class="font-mono font-bold">{{ number_format($previewTotalDebit, 3) }}</span>
                        &middot; Total Credit: <span class="font-mono font-bold">{{ number_format($previewTotalCredit, 3) }}</span>
                        &middot; Nothing is saved until you click Post.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" wire:click="clearCsvPreview" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 text-xs font-semibold hover:bg-slate-50 cursor-pointer">
                        Discard Preview
                    </button>
                    @if(! $previewHasErrors)
                        <button type="button" wire:click="applyCsvPreview" class="px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold cursor-pointer">
                            Apply to Grid
                        </button>
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto max-h-72 overflow-y-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="py-2 px-4">Row</th>
                            <th class="py-2 px-4">Account Code</th>
                            <th class="py-2 px-4">Account Name</th>
                            <th class="py-2 px-4 text-right">Debit ({{ $baseCode }})</th>
                            <th class="py-2 px-4 text-right">Credit ({{ $baseCode }})</th>
                            <th class="py-2 px-4">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($previewRows as $r)
                            <tr class="{{ $r['valid'] ? '' : 'bg-rose-50/60' }}">
                                <td class="py-2 px-4 font-mono text-slate-500">{{ $r['row_no'] }}</td>
                                <td class="py-2 px-4 font-mono font-bold text-slate-900">{{ $r['account_code'] ?: '—' }}</td>
                                <td class="py-2 px-4 text-slate-700">{{ $r['account_name'] }}</td>
                                <td class="py-2 px-4 text-right font-mono">{{ number_format((float) $r['debit'], 3) }}</td>
                                <td class="py-2 px-4 text-right font-mono">{{ number_format((float) $r['credit'], 3) }}</td>
                                <td class="py-2 px-4">
                                    @if($r['valid'])
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">VALID</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">{{ $r['error'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- Header Controls + Running Totals -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">As-of Date (OPEN Period) *</label>
                <input type="date" wire:model.live="as_of_date" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                @error('as_of_date') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Branch *</label>
                <select wire:model="branch_id" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>
                @error('branch_id') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Narration</label>
                <input type="text" wire:model="narration" placeholder="Opening Balances" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900">
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Filter Accounts</label>
                <input type="text" wire:model.live.debounce.250ms="search" placeholder="Search code or account name..." class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900">
            </div>
        </div>

        <!-- Running totals strip -->
        <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-100">
            <div class="flex flex-wrap items-center gap-6 text-xs">
                <div>
                    <span class="text-slate-500 font-semibold">Total Debit:</span>
                    <span class="font-mono font-bold text-slate-900 ml-1">{{ number_format($totals['debit'], 3) }} {{ $baseCode }}</span>
                </div>
                <div>
                    <span class="text-slate-500 font-semibold">Total Credit:</span>
                    <span class="font-mono font-bold text-slate-900 ml-1">{{ number_format($totals['credit'], 3) }} {{ $baseCode }}</span>
                </div>
                <div>
                    <span class="text-slate-500 font-semibold">Difference:</span>
                    <span class="font-mono font-bold ml-1 {{ abs($totals['difference']) < 0.0005 ? 'text-emerald-700' : 'text-rose-700' }}">
                        {{ number_format($totals['difference'], 3) }} {{ $baseCode }}
                    </span>
                </div>
                <span class="text-[11px] text-slate-400">({{ $totals['line_count'] }} active lines)</span>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" wire:click="clearGrid" class="h-9 px-3.5 rounded-xl border border-slate-200 text-slate-600 text-xs font-semibold hover:bg-slate-50 cursor-pointer">
                    Clear Grid
                </button>
                @if($this->canCreate)
                    <button type="button"
                            wire:click="postOpeningBalances"
                            @if(! $totals['is_balanced']) disabled @endif
                            class="h-9 px-5 rounded-xl font-semibold text-xs text-white transition {{ $totals['is_balanced'] ? 'bg-rmsc-red hover:bg-rmsc-red-dark cursor-pointer' : 'bg-slate-300 cursor-not-allowed' }}">
                        Post Opening Balances
                    </button>
                @endif
            </div>
        </div>
    </div>

    <!-- Active Posting Accounts Grid -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/70 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-2.5 px-4">Code</th>
                        <th class="py-2.5 px-4">Account Name</th>
                        <th class="py-2.5 px-4">Type</th>
                        <th class="py-2.5 px-4 text-right w-44">Debit ({{ $baseCode }})</th>
                        <th class="py-2.5 px-4 text-right w-44">Credit ({{ $baseCode }})</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($accounts as $acc)
                        <tr wire:key="ob-acc-{{ $acc->account_id }}" class="hover:bg-slate-50/60">
                            <td class="py-2 px-4 font-mono font-bold text-slate-900">{{ $acc->account_code }}</td>
                            <td class="py-2 px-4 font-medium text-slate-800">{{ $acc->account_name }}</td>
                            <td class="py-2 px-4">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">
                                    {{ $acc->accountType?->type_code ?? '' }}
                                </span>
                            </td>
                            <td class="py-1.5 px-4 text-right">
                                <input type="number"
                                       step="0.001"
                                       min="0"
                                       wire:model.live.debounce.300ms="amounts.{{ $acc->account_id }}.debit"
                                       placeholder="0.000"
                                       class="w-36 h-8 rounded-lg border border-slate-200 px-2.5 text-right font-mono text-xs text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                            </td>
                            <td class="py-1.5 px-4 text-right">
                                <input type="number"
                                       step="0.001"
                                       min="0"
                                       wire:model.live.debounce.300ms="amounts.{{ $acc->account_id }}.credit"
                                       placeholder="0.000"
                                       class="w-36 h-8 rounded-lg border border-slate-200 px-2.5 text-right font-mono text-xs text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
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
    </div>

    <!-- Posted Opening Balance Vouchers History -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50/70 border-b border-slate-200/80">
            <h2 class="font-heading font-bold text-sm text-slate-900">Posted Opening Balance Vouchers</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-2.5 px-4">Voucher No</th>
                        <th class="py-2.5 px-4">Date</th>
                        <th class="py-2.5 px-4">Branch</th>
                        <th class="py-2.5 px-4">Narration</th>
                        <th class="py-2.5 px-4 text-right">Total ({{ $baseCode }})</th>
                        <th class="py-2.5 px-4 text-center">Status</th>
                        <th class="py-2.5 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($postedVouchers as $v)
                        <tr>
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-900">{{ $v->journal_number }}</td>
                            <td class="py-2.5 px-4 font-mono text-slate-600">{{ $v->journal_date?->toDateString() }}</td>
                            <td class="py-2.5 px-4 text-slate-600">{{ $v->branch?->branch_name ?? '—' }}</td>
                            <td class="py-2.5 px-4 text-slate-700">{{ $v->narration ?: '—' }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-slate-900">{{ number_format((float) $v->total_debit, 3) }}</td>
                            <td class="py-2.5 px-4 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $v->status === 'POSTED' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                                    {{ $v->status }}
                                </span>
                            </td>
                            <td class="py-2.5 px-4 text-right">
                                @if($v->status === 'POSTED' && $this->canApprove)
                                    <button type="button"
                                            wire:click="openCancelModal({{ $v->journal_id }})"
                                            class="px-3 py-1 rounded-lg border border-rose-200 bg-rose-50 text-rose-700 text-[11px] font-semibold hover:bg-rose-100 cursor-pointer">
                                        Cancel / Reverse
                                    </button>
                                @elseif($v->reversingEntry)
                                    <span class="text-[11px] font-mono text-slate-400">Rev: {{ $v->reversingEntry->journal_number }}</span>
                                @else
                                    <span class="text-[11px] text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-6 text-center text-slate-400">No opening balance vouchers posted yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Cancel / Reverse Opening Balance Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showCancelModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="$wire.closeCancelModal()"
                 class="bg-white rounded-2xl max-w-md w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base">Cancel Opening Balance: {{ $cancellingVoucherNumber }}</h3>
                    <button type="button" wire:click="closeCancelModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="cancelOpeningVoucher" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Reversal Reason *</label>
                        <textarea rows="3" wire:model="cancelReason" placeholder="Reason for reversing this opening balance voucher..." class="w-full rounded-xl border border-slate-200 p-3 text-xs font-medium text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red"></textarea>
                        @error('cancelReason') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeCancelModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Back</button>
                        <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            Confirm Cancel &amp; Reverse
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>
