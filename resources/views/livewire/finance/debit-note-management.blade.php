<div class="space-y-5" style="padding-bottom: 5rem;">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Supplier Debit Notes</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Accounting debit notes adjusting open supplier bills, payable balances, and input VAT</p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if($this->canCreate)
                <button wire:click="openCreateModal" type="button"
                        class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Debit Note</span>
                </button>
            @endif
        </div>
    </div>

    @if($actionError || $errors->has('debitNote'))
        <div class="p-3.5 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">
            {{ $actionError ?: $errors->first('debitNote') }}
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4">
        <div class="flex flex-wrap gap-3" style="align-items: flex-end;">
            <div class="flex-1 min-w-[210px]">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Search</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Note no, supplier, bill no..."
                       class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 bg-slate-50/75 hover:bg-white focus:bg-white focus:border-rmsc-red outline-none transition">
            </div>
            <div class="w-40">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Status</label>
                <select wire:model.live="statusFilter"
                        class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 bg-slate-50/75 hover:bg-white focus:bg-white focus:border-rmsc-red outline-none transition cursor-pointer">
                    <option value="">All Statuses</option>
                    @foreach(\App\Models\SupplierDebitNote::STATUSES as $st)
                        <option value="{{ $st }}">{{ $st }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-36">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">From Date</label>
                <input type="date" wire:model.live="date_from" class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 bg-slate-50/75 hover:bg-white focus:bg-white focus:border-rmsc-red outline-none transition">
            </div>
            <div class="w-36">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">To Date</label>
                <input type="date" wire:model.live="date_to" class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 bg-slate-50/75 hover:bg-white focus:bg-white focus:border-rmsc-red outline-none transition">
            </div>
            <div class="shrink-0">
                {{-- Invisible label keeps the button on the same baseline as the inputs --}}
                <label class="block text-[11px] font-semibold mb-1" style="visibility: hidden;" aria-hidden="true">&nbsp;</label>
                <button wire:click="clearFilters" type="button"
                        style="display: inline-flex; align-items: center; justify-content: center; gap: 0.375rem; white-space: nowrap;"
                        class="h-9 px-3.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 hover:text-rmsc-red hover:border-rmsc-red transition cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Reset Filters</span>
                </button>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/70 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-2.5 px-4">Note No</th>
                        <th class="py-2.5 px-4">Date</th>
                        <th class="py-2.5 px-4">Supplier</th>
                        <th class="py-2.5 px-4">Bill</th>
                        <th class="py-2.5 px-4 text-right">Taxable (OMR)</th>
                        <th class="py-2.5 px-4 text-right">VAT (OMR)</th>
                        <th class="py-2.5 px-4 text-right">Total (OMR)</th>
                        <th class="py-2.5 px-4 text-center">Status</th>
                        <th class="py-2.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($notes as $note)
                        <tr wire:key="dn-{{ $note->note_id }}" class="hover:bg-slate-50/60 transition">
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-900">{{ $note->note_no }}</td>
                            <td class="py-2.5 px-4 font-mono text-slate-600">{{ $note->note_date?->format('Y-m-d') }}</td>
                            <td class="py-2.5 px-4 text-slate-900">{{ $note->supplier?->supplier_name }}</td>
                            <td class="py-2.5 px-4 font-mono text-slate-600">{{ $note->bill?->bill_no }}</td>
                            <td class="py-2.5 px-4 text-right font-mono">{{ number_format((float) $note->taxable_amount, 3) }}</td>
                            <td class="py-2.5 px-4 text-right font-mono">{{ number_format((float) $note->vat_amount, 3) }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-slate-900">{{ number_format((float) $note->total_amount, 3) }}</td>
                            <td class="py-2.5 px-4 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $note->status === 'POSTED' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' }}">
                                    {{ $note->status }}
                                </span>
                            </td>
                            <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" wire:click="openViewModal({{ $note->note_id }})"
                                            title="View Details" aria-label="View Details"
                                            class="w-8 h-8 inline-flex items-center justify-center text-slate-500 hover:text-rmsc-red hover:border-rmsc-red/40 hover:bg-slate-50 border border-slate-200 rounded-lg cursor-pointer transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </button>
                                    <a href="{{ route('finance.debit-notes.print', $note->note_id) }}" target="_blank" rel="noopener"
                                       title="Print Debit Note" aria-label="Print Debit Note"
                                       class="w-8 h-8 inline-flex items-center justify-center text-slate-500 hover:text-slate-900 hover:bg-slate-50 border border-slate-200 rounded-lg transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    </a>
                                    @if($this->canApprove && $note->status === 'POSTED')
                                        <button type="button" wire:click="openCancelModal({{ $note->note_id }})"
                                                title="Cancel Debit Note" aria-label="Cancel Debit Note"
                                                class="w-8 h-8 inline-flex items-center justify-center text-rose-600 hover:bg-rose-50 border border-rose-200 rounded-lg cursor-pointer transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-10 px-4 text-center text-slate-400">No debit notes found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($notes->hasPages())
            <div class="px-4 py-3 border-t border-slate-100">{{ $notes->links() }}</div>
        @endif
    </div>

    {{-- Create Modal --}}
    @if($showCreateModal)
        @php $prev = $this->preview; @endphp
        <template x-teleport="body">
            <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                <div
                     style="width: 100%; max-width: 640px;"
                     class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                    <!-- Header -->
                    <div class="px-6 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h3 class="font-heading font-bold text-base text-slate-900">Issue Supplier Debit Note</h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border bg-slate-100 text-slate-600 border-slate-200">
                                OMR
                            </span>
                        </div>
                        <button type="button" wire:click="closeCreateModal" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer transition" title="Close">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form wire:submit.prevent="saveDebitNote">
                        <!-- Body -->
                        <div class="p-5 space-y-4 text-xs">
                            @if($actionError || $errors->has('debitNote'))
                                <div class="p-3 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">
                                    {{ $actionError ?: $errors->first('debitNote') }}
                                </div>
                            @endif

                            <div class="grid gap-3.5" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                                <div class="min-w-0">
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1">Supplier *</label>
                                    <select wire:model.live="supplier_id"
                                            class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-semibold text-slate-900 outline-none transition">
                                        <option value="">Select supplier...</option>
                                        @foreach($suppliers as $sup)
                                            <option value="{{ $sup->supplier_id }}">{{ $sup->supplier_code }} — {{ $sup->supplier_name }}</option>
                                        @endforeach
                                    </select>
                                    @error('supplier_id') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div class="min-w-0">
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1">Note Date *</label>
                                    <input type="date" wire:model="note_date"
                                           class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-semibold text-slate-900 outline-none transition">
                                    @error('note_date') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1">Open Supplier Bill *</label>
                                <select wire:model.live="bill_id"
                                        class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-semibold text-slate-900 outline-none transition">
                                    <option value="">
                                        {{ $supplier_id ? ($openBills->isEmpty() ? 'No open supplier bills found...' : 'Select open bill...') : 'Select a supplier first...' }}
                                    </option>
                                    @foreach($openBills as $b)
                                        <option value="{{ $b->bill_id }}">
                                            {{ $b->bill_no }} ({{ $b->bill_date?->format('Y-m-d') }}) — Open: {{ number_format((float) $b->balance_amount, 3) }} OMR
                                        </option>
                                    @endforeach
                                </select>
                                @error('bill_id') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div class="grid gap-3.5" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                                <div class="min-w-0">
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1">Taxable Amount (OMR) *</label>
                                    <input type="number" step="0.001" min="0.001" wire:model.live="taxable_amount" placeholder="0.000"
                                           class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-mono font-bold text-slate-900 outline-none transition">
                                    @error('taxable_amount') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div class="min-w-0">
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1">VAT Rate</label>
                                    <select wire:model.live="tax_rate_id"
                                            class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-semibold text-slate-900 outline-none transition">
                                        <option value="">No VAT (0%)</option>
                                        @foreach($taxRates as $tr)
                                            <option value="{{ $tr->tax_rate_id }}">{{ $tr->tax_name }} ({{ number_format((float) $tr->rate_percent, 2) }}%)</option>
                                        @endforeach
                                    </select>
                                    @error('tax_rate_id') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1">Reason *</label>
                                <input type="text" wire:model="reason" placeholder="Reason for debit adjustment..."
                                       class="w-full h-9 px-3 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-900 outline-none transition">
                                @error('reason') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <!-- Live Summary Preview -->
                            <div class="grid gap-3" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                                <div class="p-3 rounded-xl border border-slate-200/80 bg-slate-50/70">
                                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Taxable</div>
                                    <div class="mt-0.5 font-mono font-bold text-sm text-slate-900">{{ number_format($prev['taxable'], 3) }} <span class="text-[10px] text-slate-400">OMR</span></div>
                                </div>
                                <div class="p-3 rounded-xl border border-slate-200/80 bg-slate-50/70">
                                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Input VAT ({{ number_format($prev['rate_percent'], 2) }}%)</div>
                                    <div class="mt-0.5 font-mono font-bold text-sm text-slate-900">{{ number_format($prev['vat'], 3) }} <span class="text-[10px] text-slate-400">OMR</span></div>
                                </div>
                                <div class="p-3 rounded-xl border {{ $prev['exceeds'] ? 'border-rose-200 bg-rose-50/80' : 'border-emerald-200/80 bg-emerald-50/50' }}">
                                    <div class="text-[10px] font-bold uppercase tracking-wider {{ $prev['exceeds'] ? 'text-rose-700' : 'text-emerald-700' }}">Total Debit Note</div>
                                    <div class="mt-0.5 font-mono font-extrabold text-sm {{ $prev['exceeds'] ? 'text-rose-700' : 'text-emerald-800' }}">{{ number_format($prev['total'], 3) }} <span class="text-[10px] font-bold">OMR</span></div>
                                </div>
                            </div>

                            @if($bill_id)
                                <div class="px-3.5 py-2 rounded-xl border text-[11px] flex items-center justify-between font-mono {{ $prev['exceeds'] ? 'border-rose-200 bg-rose-50 text-rose-700 font-bold' : 'border-slate-200 bg-slate-50 text-slate-600' }}">
                                    <span>{{ $prev['exceeds'] ? 'Exceeds Bill Open Balance' : 'Bill Open Balance' }}</span>
                                    <span>{{ number_format($prev['open_balance'], 3) }} OMR</span>
                                </div>
                            @endif
                        </div>

                        <!-- Footer -->
                        <div class="px-6 py-3 border-t border-slate-200 bg-slate-50/75 flex items-center justify-end gap-2">
                            <button type="button" wire:click="closeCreateModal"
                                    class="h-9 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs cursor-pointer transition">
                                Cancel
                            </button>
                            <button type="submit"
                                    class="h-9 px-4 rounded-xl bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs shadow-xs cursor-pointer transition">
                                Post Debit Note
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif

    {{-- View Modal --}}
    @if($showViewModal && $viewingNote)
        <template x-teleport="body">
            <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                <div
                     style="width: 100%; max-width: 780px;"
                     class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                    <!-- Header -->
                    <div class="px-6 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h3 class="font-heading font-bold text-base text-slate-900 font-mono">{{ $viewingNote->note_no }}</h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $viewingNote->status === 'POSTED' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' }}">
                                {{ $viewingNote->status }}
                            </span>
                            <span class="text-xs text-slate-500">Supplier Debit Note</span>
                        </div>
                        <button type="button" wire:click="closeViewModal" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer transition" title="Close">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Body -->
                    <div class="p-5 space-y-4 text-xs">
                        @if($viewingNote->status === 'CANCELLED' || $viewingNote->cancel_reason)
                            <div class="p-3.5 rounded-xl border border-rose-200 bg-rose-50 text-rose-800 flex items-start justify-between gap-3">
                                <div>
                                    <div class="font-bold">Debit Note Cancelled</div>
                                    @if($viewingNote->cancel_reason)
                                        <div class="mt-0.5">{{ $viewingNote->cancel_reason }}</div>
                                    @endif
                                </div>
                                @if($viewingNote->journal?->reversingEntry)
                                    <a href="{{ route('finance.journal-entries', ['search' => $viewingNote->journal->reversingEntry->journal_number]) }}"
                                       class="shrink-0 font-mono font-bold underline text-rose-900 hover:text-rose-700">
                                        Rev: {{ $viewingNote->journal->reversingEntry->journal_number }}
                                    </a>
                                @endif
                            </div>
                        @endif

                        <!-- Summary Stats -->
                        <div class="grid gap-3" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                            <div class="p-3 rounded-xl border border-slate-200/80 bg-slate-50/70">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Taxable Amount</div>
                                <div class="mt-0.5 font-mono font-bold text-sm text-slate-900">{{ number_format((float) $viewingNote->taxable_amount, 3) }} <span class="text-[10px] text-slate-400">OMR</span></div>
                            </div>
                            <div class="p-3 rounded-xl border border-slate-200/80 bg-slate-50/70">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    Input VAT
                                    @if($viewingNote->taxRate)
                                        ({{ number_format((float) $viewingNote->taxRate->rate_percent, 2) }}%)
                                    @endif
                                </div>
                                <div class="mt-0.5 font-mono font-bold text-sm text-slate-900">{{ number_format((float) $viewingNote->vat_amount, 3) }} <span class="text-[10px] text-slate-400">OMR</span></div>
                            </div>
                            <div class="p-3 rounded-xl border border-emerald-200/80 bg-emerald-50/50">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">Total Debit</div>
                                <div class="mt-0.5 font-mono font-extrabold text-sm text-emerald-800">{{ number_format((float) $viewingNote->total_amount, 3) }} <span class="text-[10px] font-bold text-emerald-600">OMR</span></div>
                            </div>
                        </div>

                        <!-- Metadata Grid -->
                        <div class="grid gap-3.5 bg-slate-50 p-3.5 rounded-xl border border-slate-200/70" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
                            <div>
                                <span class="text-slate-400 block text-[11px]">Supplier</span>
                                <span class="font-bold text-slate-900">{{ $viewingNote->supplier?->supplier_name ?? '—' }}</span>
                                @if($viewingNote->supplier?->supplier_code)
                                    <span class="block text-[10px] font-mono text-slate-500">{{ $viewingNote->supplier->supplier_code }}</span>
                                @endif
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[11px]">Supplier Bill</span>
                                <span class="font-mono font-bold text-slate-900">{{ $viewingNote->bill?->bill_no ?? '—' }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[11px]">Note Date</span>
                                <span class="font-mono font-semibold text-slate-800">{{ $viewingNote->note_date?->format('d M Y') ?? '—' }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[11px]">Issued By</span>
                                <span class="font-semibold text-slate-800">{{ $viewingNote->creator?->full_name ?? $viewingNote->creator?->username ?? 'System' }}</span>
                            </div>
                            <div style="grid-column: 1 / -1;" class="border-t border-slate-200/70 pt-2.5">
                                <span class="text-slate-400 block text-[11px]">Reason</span>
                                <span class="font-medium text-slate-800">{{ $viewingNote->reason ?: '—' }}</span>
                            </div>
                        </div>

                        <!-- Posted Journal & Lines -->
                        @if($viewingNote->journal)
                            <div class="space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Posted Journal Entry</span>
                                    <a href="{{ route('finance.journal-entries', ['search' => $viewingNote->journal->journal_number]) }}"
                                       class="inline-flex items-center gap-1.5 font-mono font-bold text-xs text-rmsc-red hover:underline">
                                        <span>{{ $viewingNote->journal->journal_number }} ({{ $viewingNote->journal->status }})</span>
                                    </a>
                                </div>
                                <div class="border border-slate-200 rounded-xl overflow-hidden">
                                    <table class="w-full text-left text-xs">
                                        <thead>
                                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase tracking-wider text-[10px]">
                                                <th class="py-2 px-3">Account</th>
                                                <th class="py-2 px-3">Line Memo</th>
                                                <th class="py-2 px-3 text-right">Debit (OMR)</th>
                                                <th class="py-2 px-3 text-right">Credit (OMR)</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @foreach($viewingNote->journal->lines as $jLine)
                                                <tr>
                                                    <td class="py-1.5 px-3">
                                                        <span class="font-mono font-semibold text-slate-900">{{ $jLine->account?->account_code }}</span>
                                                        <span class="text-slate-600 ml-1">{{ $jLine->account?->account_name }}</span>
                                                    </td>
                                                    <td class="py-1.5 px-3 text-slate-500">{{ $jLine->narration ?: '—' }}</td>
                                                    <td class="py-1.5 px-3 text-right font-mono {{ (float) $jLine->debit > 0 ? 'font-bold text-slate-900' : 'text-slate-400' }}">
                                                        {{ number_format((float) $jLine->debit, 3) }}
                                                    </td>
                                                    <td class="py-1.5 px-3 text-right font-mono {{ (float) $jLine->credit > 0 ? 'font-bold text-slate-900' : 'text-slate-400' }}">
                                                        {{ number_format((float) $jLine->credit, 3) }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Footer -->
                    <div class="px-6 py-3 border-t border-slate-200 bg-slate-50/75 flex items-center justify-end gap-2">
                        <a href="{{ route('finance.debit-notes.print', $viewingNote->note_id) }}" target="_blank" rel="noopener"
                           class="h-9 px-3.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs inline-flex items-center gap-1.5 transition">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            <span>Print</span>
                        </a>
                        @if($this->canApprove && $viewingNote->status === 'POSTED')
                            <button type="button" wire:click="openCancelModal({{ $viewingNote->note_id }})"
                                    class="h-9 px-3.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 font-semibold text-xs cursor-pointer transition">
                                Cancel Note
                            </button>
                        @endif
                        <button type="button" wire:click="closeViewModal"
                                class="h-9 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs cursor-pointer transition">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </template>
    @endif

    {{-- Cancel Modal --}}
    @if($showCancelModal)
        <template x-teleport="body">
            <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                <div
                     style="width: 100%; max-width: 580px;"
                     class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                    <!-- Header -->
                    <div class="px-6 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h3 class="font-heading font-bold text-base text-slate-900 font-mono">{{ $cancellingNoteNo }}</h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border bg-rose-50 text-rose-700 border-rose-200">
                                CANCEL &amp; REVERSE
                            </span>
                            <span class="text-xs text-slate-500">Supplier Debit Note</span>
                        </div>
                        <button type="button" wire:click="closeCancelModal" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer transition" title="Close">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form wire:submit.prevent="confirmCancel">
                        <!-- Body -->
                        <div class="p-5 space-y-4 text-xs">
                            <div class="p-3.5 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 flex items-start gap-2.5">
                                <svg class="w-4 h-4 shrink-0 mt-0.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                                <div>
                                    <div class="font-bold">Reversing Ledger Entry</div>
                                    <div class="mt-0.5 text-amber-800">Cancelling this debit note posts a reversing journal entry, restores the supplier bill balance, and reverses the Input VAT adjustment.</div>
                                </div>
                            </div>

                            @if($cancellingNote)
                                <div class="grid gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200/70" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Supplier</span>
                                        <span class="font-bold text-slate-900">{{ $cancellingNote->supplier?->supplier_name ?? '—' }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Supplier Bill</span>
                                        <span class="font-mono font-bold text-slate-900">{{ $cancellingNote->bill?->bill_no ?? '—' }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Total Debit</span>
                                        <span class="font-mono font-extrabold text-rose-700">{{ number_format((float) $cancellingNote->total_amount, 3) }} OMR</span>
                                    </div>
                                    @if($cancellingNote->reason)
                                        <div style="grid-column: 1 / -1;" class="border-t border-slate-200/70 pt-2">
                                            <span class="text-slate-400 block text-[11px]">Original Reason</span>
                                            <span class="font-medium text-slate-700">{{ $cancellingNote->reason }}</span>
                                        </div>
                                    @endif
                                </div>
                            @endif

                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">Cancellation Reason *</label>
                                <textarea rows="3" wire:model="cancelReason" placeholder="Required reason for cancelling and reversing this debit note..."
                                          class="w-full rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 p-3 text-xs font-medium text-slate-900 outline-none transition"></textarea>
                                @error('cancelReason') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="px-6 py-3 border-t border-slate-200 bg-slate-50/75 flex items-center justify-end gap-2">
                            <button type="button" wire:click="closeCancelModal"
                                    class="h-9 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs cursor-pointer transition">
                                Close
                            </button>
                            <button type="submit"
                                    class="h-9 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs shadow-xs cursor-pointer transition">
                                Confirm Cancel &amp; Reverse
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>