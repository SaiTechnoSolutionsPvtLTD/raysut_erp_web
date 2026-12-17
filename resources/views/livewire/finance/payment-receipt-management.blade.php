<div class="space-y-5" style="padding-bottom: 5rem;">
    <style>
        .rct-overlay { position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(15, 23, 42, .55); backdrop-filter: blur(4px); overflow-y: auto; }
        .rct-dialog { position: relative; background: #fff; border-radius: 1rem; border: 1px solid #e2e8f0; box-shadow: 0 25px 50px -12px rgba(15, 23, 42, .25); width: 100%; max-width: 38rem; max-height: calc(100vh - 2rem); display: flex; flex-direction: column; overflow: hidden; }
        .rct-head { flex: none; display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.5rem; border-bottom: 1px solid #e2e8f0; background: #f8fafc; }
        .rct-body { flex: 1 1 auto; overflow-y: auto; padding: 1.25rem 1.5rem; }
        .rct-foot { flex: none; display: flex; align-items: center; justify-content: flex-end; gap: .75rem; padding: .9rem 1.5rem; border-top: 1px solid #e2e8f0; background: #f8fafc; }
    </style>

    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Payment Receipts</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Customer cash, bank transfer, card, and cheque receipts applied to sales invoices (RCT)</p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if($this->canCreate)
                <button wire:click="openCreateModal" type="button"
                        class="h-9 px-3.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Payment Receipt</span>
                </button>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Search</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Receipt no, ref, customer, invoice..."
                       class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 bg-slate-50/75 focus:bg-white focus:border-rmsc-red outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Method</label>
                <select wire:model.live="methodFilter"
                        class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 bg-slate-50/75 focus:bg-white focus:border-rmsc-red outline-none">
                    <option value="">All Methods</option>
                    @foreach($methods as $code => $lbl)
                        <option value="{{ $code }}">{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">From Date</label>
                <input type="date" wire:model.live="date_from" class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 bg-slate-50/75">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">To Date</label>
                <input type="date" wire:model.live="date_to" class="w-full h-9 px-3 text-xs rounded-xl border border-slate-200 bg-slate-50/75">
            </div>
            <div>
                <button wire:click="clearFilters" type="button"
                        class="w-full h-9 px-3 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:text-rmsc-red hover:border-rmsc-red transition cursor-pointer">
                    Reset Filters
                </button>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/70 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-2.5 px-4">Receipt No</th>
                        <th class="py-2.5 px-4">Date</th>
                        <th class="py-2.5 px-4">Customer</th>
                        <th class="py-2.5 px-4">Invoice</th>
                        <th class="py-2.5 px-4">Method</th>
                        <th class="py-2.5 px-4">Reference</th>
                        <th class="py-2.5 px-4 text-right">Amount ({{ $baseCode }})</th>
                        <th class="py-2.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($receipts as $pmt)
                        <tr wire:key="rct-{{ $pmt->payment_id }}" class="hover:bg-slate-50/60 transition">
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-900 whitespace-nowrap">{{ $pmt->displayReceiptNo() }}</td>
                            <td class="py-2.5 px-4 font-mono text-slate-600 whitespace-nowrap">{{ $pmt->received_at?->format('Y-m-d') ?? $pmt->created_at?->format('Y-m-d') }}</td>
                            <td class="py-2.5 px-4 text-slate-900">{{ $pmt->customer?->customer_name }}</td>
                            <td class="py-2.5 px-4 font-mono text-slate-600">{{ $pmt->invoice?->invoice_no }}</td>
                            <td class="py-2.5 px-4">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border bg-emerald-50 text-emerald-700 border-emerald-200">
                                    {{ str_replace('_', ' ', (string) $pmt->method) }}
                                </span>
                            </td>
                            <td class="py-2.5 px-4 font-mono text-slate-600">{{ $pmt->reference ?: '—' }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-emerald-700">{{ number_format((float) $pmt->amount, 3) }}</td>
                            <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" wire:click="openViewModal({{ $pmt->payment_id }})"
                                            title="View Receipt" aria-label="View Receipt"
                                            class="w-8 h-8 inline-flex items-center justify-center text-slate-500 hover:text-rmsc-red hover:border-rmsc-red/40 hover:bg-slate-50 border border-slate-200 rounded-lg cursor-pointer transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </button>
                                    <a href="{{ route('finance.payment-receipts.print', $pmt->payment_id) }}" target="_blank" rel="noopener"
                                       title="Print Payment Receipt" aria-label="Print Payment Receipt"
                                       class="w-8 h-8 inline-flex items-center justify-center text-slate-500 hover:text-slate-900 hover:bg-slate-50 border border-slate-200 rounded-lg transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 px-4 text-center text-slate-400">No payment receipts found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($receipts->hasPages())
            <div class="px-5 py-3 border-t border-slate-200 bg-slate-50/50">
                {{ $receipts->links() }}
            </div>
        @endif
    </div>

    @if($showCreateModal)
        <template x-teleport="body">
            <div class="rct-overlay">
                <div class="rct-dialog" role="dialog" aria-modal="true" aria-label="Record Payment Receipt">
                    <div class="rct-head">
                        <div>
                            <h3 class="font-heading font-bold text-base text-slate-900">Record Payment Receipt ({{ $baseCode }})</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Settles a posted sales invoice and posts a Customer Payment Receipt journal</p>
                        </div>
                        <button type="button" wire:click="closeModals" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="rct-body space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Customer <span class="text-rose-500">*</span></label>
                                <x-searchable-select
                                    wire:model.live="customer_id"
                                    :options="$customerOptions"
                                    placeholder="Select customer..."
                                    emptyText="No active customers"
                                    class="w-full h-9 rounded-xl" />
                                @error('customer_id') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Receipt Date <span class="text-rose-500">*</span></label>
                                <input type="date" wire:model="received_date" class="w-full h-9 px-3 rounded-xl border border-slate-200 text-xs text-slate-800">
                                @error('received_date') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Open Sales Invoice <span class="text-rose-500">*</span></label>
                            <select wire:model.live="invoice_id" class="w-full h-9 px-3 rounded-xl border border-slate-200 text-xs text-slate-800">
                                <option value="">Select open invoice...</option>
                                @foreach($openInvoices as $inv)
                                    <option value="{{ $inv->invoice_id }}">
                                        {{ $inv->invoice_no }} — Open: {{ number_format((float) $inv->balance_due, 3) }} {{ $baseCode }}
                                    </option>
                                @endforeach
                            </select>
                            @error('invoice_id') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Amount ({{ $baseCode }}) <span class="text-rose-500">*</span></label>
                                <input type="number" step="0.001" min="0.001" wire:model="amount" placeholder="0.000"
                                       class="w-full h-9 px-3 rounded-xl border border-slate-200 text-xs font-mono font-bold text-right text-slate-900">
                                @error('amount') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Payment Method <span class="text-rose-500">*</span></label>
                                <select wire:model="method" class="w-full h-9 px-3 rounded-xl border border-slate-200 text-xs font-semibold text-slate-800">
                                    @foreach($methods as $code => $lbl)
                                        <option value="{{ $code }}">{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">External Reference / Cheque No</label>
                            <input type="text" wire:model="reference" placeholder="Optional bank transfer ref or cheque no..."
                                   class="w-full h-9 px-3 rounded-xl border border-slate-200 text-xs text-slate-800">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Notes</label>
                            <input type="text" wire:model="notes" placeholder="Optional notes..."
                                   class="w-full h-9 px-3 rounded-xl border border-slate-200 text-xs text-slate-800">
                        </div>
                    </div>

                    <div class="rct-foot" x-data="{ submitting: false }">
                        <button type="button" wire:click="closeModals" class="h-9 px-4 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                        <button type="button"
                                :disabled="submitting"
                                @click.prevent="if (submitting) return; submitting = true; $wire.saveReceipt().finally(() => { submitting = false; })"
                                class="h-9 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white text-xs font-semibold cursor-pointer">
                            Save Payment Receipt
                        </button>
                    </div>
                </div>
            </div>
        </template>
    @endif

    @if($showViewModal && $viewingPayment)
        <template x-teleport="body">
            <div class="rct-overlay">
                <div class="rct-dialog" role="dialog" aria-modal="true" aria-label="Payment Receipt Details">
                    <div class="rct-head">
                        <div>
                            <h3 class="font-heading font-bold text-base text-slate-900">Payment Receipt {{ $viewingPayment->displayReceiptNo() }}</h3>
                            <p class="text-xs text-slate-500 mt-0.5">{{ $viewingPayment->customer?->customer_name }}</p>
                        </div>
                        <button type="button" wire:click="closeModals" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="rct-body space-y-3 text-xs">
                        <div class="grid grid-cols-2 gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div><span class="text-slate-500">Receipt No:</span> <strong class="font-mono">{{ $viewingPayment->displayReceiptNo() }}</strong></div>
                            <div><span class="text-slate-500">Date:</span> <strong>{{ $viewingPayment->received_at?->format('Y-m-d') }}</strong></div>
                            <div><span class="text-slate-500">Invoice:</span> <strong class="font-mono">{{ $viewingPayment->invoice?->invoice_no }}</strong></div>
                            <div><span class="text-slate-500">Method:</span> <strong>{{ str_replace('_', ' ', (string) $viewingPayment->method) }}</strong></div>
                            <div><span class="text-slate-500">Reference:</span> <strong class="font-mono">{{ $viewingPayment->reference ?: '—' }}</strong></div>
                            <div><span class="text-slate-500">Amount:</span> <strong class="font-mono text-emerald-700">{{ number_format((float) $viewingPayment->amount, 3) }} {{ $baseCode }}</strong></div>
                            <div><span class="text-slate-500">GL Journal:</span> <strong class="font-mono">{{ $viewingJournal?->journal_number ?: '—' }}</strong></div>
                            <div><span class="text-slate-500">Received By:</span> <strong>{{ $viewingPayment->receivedBy?->full_name ?: 'System' }}</strong></div>
                        </div>
                        @if($viewingPayment->notes)
                            <div class="p-3 rounded-xl border border-slate-200 text-slate-600">{{ $viewingPayment->notes }}</div>
                        @endif
                    </div>

                    <div class="rct-foot">
                        <a href="{{ route('finance.payment-receipts.print', $viewingPayment->payment_id) }}" target="_blank" rel="noopener"
                           class="h-9 px-4 inline-flex items-center rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:border-rmsc-red hover:text-rmsc-red">
                            Print Payment Receipt
                        </a>
                        <button type="button" wire:click="closeModals" class="h-9 px-4 rounded-xl bg-slate-900 text-white text-xs font-semibold cursor-pointer">Close</button>
                    </div>
                </div>
            </div>
        </template>
    @endif
</div>
