<div class="space-y-6" style="padding-bottom: 5rem;">
    <!-- Header Banner & Filters -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Payment &amp; Contra Vouchers</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Cash Payment (CPV), Bank Payment (BPV), Contra (CTR), and Petty Cash (PCV) vouchers</p>
        </div>

        <div class="flex items-center gap-2 flex-wrap shrink-0">
            <div class="relative w-48">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Voucher no, payee, cheque..."
                       style="padding-left: 2.5rem !important;"
                       class="w-48 h-9 !pl-10 pr-6 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
            </div>

            <select wire:model.live="type_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Voucher Types</option>
                @foreach($voucherTypes as $k => $lbl)
                    <option value="{{ $k }}">{{ $lbl }}</option>
                @endforeach
            </select>

            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Status</option>
                <option value="POSTED">Posted</option>
                <option value="REVERSED">Reversed</option>
            </select>

            <input type="date" wire:model.live="date_from" title="From Date" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 px-2.5 text-xs font-medium text-slate-800">
            <input type="date" wire:model.live="date_to" title="To Date" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 px-2.5 text-xs font-medium text-slate-800">

            @if($search || $type_filter !== '' || $status_filter !== '' || $date_from || $date_to)
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 text-xs font-medium rounded-xl cursor-pointer">Clear</button>
            @endif

            @can('create', App\Models\JournalEntry::class)
                <button wire:click="openCreateModal"
                        type="button"
                        class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Voucher</span>
                </button>
            @endcan
        </div>
    </div>

    <!-- Vouchers Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Voucher No</th>
                        <th class="py-3 px-4">Date</th>
                        <th class="py-3 px-4">Type</th>
                        <th class="py-3 px-4">Payee / Cheque</th>
                        <th class="py-3 px-4">Narration</th>
                        <th class="py-3 px-4 text-right">Amount (OMR)</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($vouchers as $v)
                        <tr wire:key="voucher-{{ $v->journal_id }}" class="hover:bg-slate-50/60 transition">
                            <td class="py-3 px-4 font-mono font-bold text-slate-900 whitespace-nowrap">
                                <a href="{{ route('finance.journal-entries', ['search' => $v->journal_number]) }}" class="text-rmsc-red hover:underline">
                                    {{ $v->journal_number }}
                                </a>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono text-slate-600">{{ $v->journal_date?->format('d M Y') }}</td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-[10px] font-bold uppercase text-slate-700">
                                    {{ $v->source_type }}
                                </span>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-900">{{ $v->payee_name ?: '—' }}</div>
                                @if($v->cheque_no)
                                    <div class="text-[10px] font-mono text-slate-400">
                                        Chq: {{ $v->cheque_no }}{{ $v->cheque_date ? ' (' . $v->cheque_date->format('d M Y') . ')' : '' }}
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-4 max-w-xs truncate text-slate-600" title="{{ $v->narration }}">
                                {{ $v->narration ?: '—' }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-slate-900 whitespace-nowrap">
                                {{ number_format((float) $v->total_debit, 3) }}
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                @if($v->status === 'POSTED')
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">POSTED</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">{{ $v->status }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end space-x-2">
                                    <a href="{{ route('finance.journal-entries', ['search' => $v->journal_number]) }}"
                                       class="px-2 py-1 text-[11px] font-semibold text-slate-600 hover:text-rmsc-red border border-slate-200 rounded-lg">
                                        Journal
                                    </a>
                                    <a href="{{ route('finance.vouchers.print', $v->journal_id) }}"
                                       target="_blank"
                                       rel="noopener"
                                       class="px-2 py-1 text-[11px] font-semibold text-slate-700 hover:text-slate-900 border border-slate-200 rounded-lg">
                                        Print A4
                                    </a>
                                    @if($v->status === 'POSTED' && $this->canCancel)
                                        <button type="button"
                                                wire:click="openCancelModal({{ $v->journal_id }})"
                                                class="px-2 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 border border-rose-200 rounded-lg cursor-pointer">
                                            Cancel
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-10 text-center text-slate-400">No payment or contra vouchers found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($vouchers->hasPages())
            <div class="p-4 border-t border-slate-200/80">{{ $vouchers->links() }}</div>
        @endif
    </div>

    <!-- Create Voucher Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="$wire.closeModal()"
                 class="bg-white rounded-2xl max-w-3xl w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base">Create Payment / Contra Voucher</h3>
                    <button type="button" wire:click="closeModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="saveVoucher" class="p-6 space-y-4 max-h-[82vh] overflow-y-auto">
                    @if($formError)
                        <div class="p-3 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">
                            {{ $formError }}
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Voucher Type *</label>
                            <select wire:model.live="voucher_type" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                @foreach($voucherTypes as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                            @error('voucher_type') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Voucher Date *</label>
                            <input type="date" wire:model="voucher_date" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                            @error('voucher_date') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Branch *</label>
                            <select wire:model="branch_id" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                @foreach($branches as $b)
                                    <option value="{{ $b->branch_id }}">{{ $b->branch_code }} — {{ $b->branch_name }}</option>
                                @endforeach
                            </select>
                            @error('branch_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    @if($voucher_type === 'CONTRA')
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">From Account (Credit) *</label>
                                <select wire:model="from_account_id" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                    <option value="">-- Select Cash / Bank --</option>
                                    @foreach($contraChoices as $opt)
                                        <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('from_account_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">To Account (Debit) *</label>
                                <select wire:model="to_account_id" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                    <option value="">-- Select Cash / Bank --</option>
                                    @foreach($contraChoices as $opt)
                                        <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('to_account_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Amount (OMR) *</label>
                                <input type="number" step="0.001" min="0.001" wire:model="contra_amount" placeholder="0.000" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono font-bold text-slate-900">
                                @error('contra_amount') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                    {{ $voucher_type === 'BANK_PAYMENT' ? 'Paid From Bank Account *' : ($voucher_type === 'PETTY_CASH' ? 'Petty Cash Account *' : 'Paid From Cash Account *') }}
                                </label>
                                <select wire:model="credit_account_id" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                    <option value="">-- Select Account --</option>
                                    @foreach($voucher_type === 'BANK_PAYMENT' ? $bankAccountChoices : $cashChoices as $opt)
                                        <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('credit_account_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Payee Name *</label>
                                <input type="text" wire:model="payee_name" placeholder="Recipient name" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                @error('payee_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Reference No</label>
                                <input type="text" wire:model="reference_no" placeholder="Optional ref" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono text-slate-900">
                                @error('reference_no') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        @if($voucher_type === 'BANK_PAYMENT')
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Cheque No</label>
                                    <input type="text" wire:model="cheque_no" placeholder="e.g. CHQ-448901" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono font-bold text-slate-900">
                                    @error('cheque_no') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Cheque Date</label>
                                    <input type="date" wire:model="cheque_date" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                    @error('cheque_date') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>
                        @endif

                        <!-- Payment Debit Lines -->
                        <div class="border border-slate-200 rounded-xl p-3 space-y-2.5 bg-slate-50/50">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-700">Payment Lines</span>
                                <button type="button" wire:click="addLine" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-[11px] font-semibold text-rmsc-red hover:border-rmsc-red cursor-pointer">
                                    + Add Line
                                </button>
                            </div>

                            @foreach($lines as $index => $line)
                                <div wire:key="vline-{{ $voucher_type }}-{{ $index }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-start">
                                    <div class="sm:col-span-5">
                                        <x-searchable-select
                                            wire:model="lines.{{ $index }}.account_id"
                                            :options="$lineAccountOptions"
                                            placeholder="Select posting account..."
                                            emptyText="No matching posting accounts"
                                            class="w-full h-9 rounded-xl" />
                                        @error("lines.{$index}.account_id") <span class="text-[11px] text-rose-600 mt-0.5 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="sm:col-span-3">
                                        <input type="number" step="0.001" min="0.001" wire:model="lines.{{ $index }}.amount" placeholder="0.000" class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-mono font-bold text-slate-900">
                                        @error("lines.{$index}.amount") <span class="text-[11px] text-rose-600 mt-0.5 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="sm:col-span-3">
                                        <input type="text" wire:model="lines.{{ $index }}.narration" placeholder="Line narration" class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800">
                                    </div>
                                    <div class="sm:col-span-1 flex justify-end pt-1">
                                        @if(count($lines) > 1)
                                            <button type="button" wire:click="removeLine({{ $index }})" class="p-1.5 text-slate-400 hover:text-rose-600 cursor-pointer" title="Remove line">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Narration</label>
                        <input type="text" wire:model="narration" placeholder="Overall voucher narration" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900">
                        @error('narration') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            Post Voucher
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Cancel / Reverse Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showCancelModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="$wire.closeCancelModal()"
                 class="bg-white rounded-2xl max-w-md w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base">Cancel Voucher {{ $cancellingVoucherNumber }}</h3>
                    <button type="button" wire:click="closeCancelModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="cancelVoucher" class="p-6 space-y-4">
                    <p class="text-xs text-slate-600">Cancelling a posted voucher creates a reversing journal entry through the ledger reversal workflow.</p>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Cancellation Reason *</label>
                        <textarea rows="3" wire:model="cancelReason" placeholder="Required reason for cancelling..." class="w-full rounded-xl border border-slate-200 p-3 text-xs font-medium text-slate-900"></textarea>
                        @error('cancelReason') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>
                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeCancelModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Close</button>
                        <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            Confirm Cancel &amp; Reverse
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>
