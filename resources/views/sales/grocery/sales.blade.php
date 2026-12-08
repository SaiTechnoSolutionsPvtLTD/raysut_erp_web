<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Grocery Sales & Tax Invoices</h1>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold bg-green-100 text-green-800 border border-green-200">Grocery Channel</span>
                </div>
                <p class="text-sm text-slate-500 mt-1">Transaction ledger, walk-in B2B tax invoices, and thermal receipt retrieval for grocery counters.</p>
            </div>
            <a href="{{ route('grocery.terminal') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-xl shadow-xs transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                Grocery Terminal
            </a>
        </div>
    </x-slot>

    <div class="space-y-6">
        <!-- Search and Filter Bar -->
        <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
            <form method="GET" action="{{ route('grocery.sales.index') }}" class="flex-1 flex items-center gap-3 max-w-xl">
                <div class="relative flex-1">
                    <svg class="w-5 h-5 absolute left-3.5 top-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Search receipt number, buyer name, or VAT ID..." class="w-full pl-10 pr-4 py-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-emerald-500 font-mono">
                </div>
                <button type="submit" class="px-4 py-2.5 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl transition">
                    Search
                </button>
            </form>
            <div class="flex items-center gap-2 text-xs font-semibold px-3 py-1.5 bg-slate-100 text-slate-700 rounded-lg border border-slate-200">
                <span>Total Grocery Sales: {{ $sales->total() }}</span>
            </div>
        </div>

        <!-- Sales Table -->
        <div x-data="{ showVoidModal: false, voidAction: '', voidReceiptNo: '', voidReason: '', isSubmitting: false }"
             @keydown.escape.window="showVoidModal = false"
             class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-slate-600">
                    <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-500 tracking-wider border-b border-slate-100">
                        <tr>
                            <th class="py-3.5 px-5">Receipt No</th>
                            <th class="py-3.5 px-5">Branch / Counter</th>
                            <th class="py-3.5 px-5">Cashier</th>
                            <th class="py-3.5 px-5">Buyer / Customer</th>
                            <th class="py-3.5 px-5">Subtotal</th>
                            <th class="py-3.5 px-5">VAT Total</th>
                            <th class="py-3.5 px-5">Grand Total</th>
                            <th class="py-3.5 px-5">Method</th>
                            <th class="py-3.5 px-5">Date</th>
                            <th class="py-3.5 px-5 text-right">Invoices & Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($sales as $sale)
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="py-3.5 px-5 font-mono font-bold text-slate-900">
                                    <div>{{ $sale->receipt_no }}</div>
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-3xs font-bold bg-green-100 text-green-800 border border-green-200 mt-0.5">Grocery</span>
                                </td>
                                <td class="py-3.5 px-5">
                                    <div class="font-semibold text-slate-800">{{ $sale->branch->branch_name ?? 'Branch' }}</div>
                                    <div class="text-2xs font-mono text-slate-400">{{ $sale->counter->counter_code ?? 'CNT' }}</div>
                                </td>
                                <td class="py-3.5 px-5 text-slate-700">{{ $sale->cashier->full_name ?? 'Staff' }}</td>
                                <td class="py-3.5 px-5 text-xs">
                                    @if($sale->buyer_name)
                                        <div class="font-bold text-slate-900">{{ $sale->buyer_name }}</div>
                                        @if($sale->buyer_vat_no)
                                            <div class="text-2xs font-mono text-emerald-700">VAT: {{ $sale->buyer_vat_no }}</div>
                                        @endif
                                    @elseif($sale->customer)
                                        <div class="font-bold text-slate-900">{{ $sale->customer->customer_name }}</div>
                                    @else
                                        <span class="text-slate-400 italic">Walk-in Customer</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5 font-mono">
                                    OMR {{ number_format($sale->subtotal, 3) }}
                                    @if($sale->discount_total > 0)
                                        <span class="block text-3xs text-emerald-600 font-bold">-OMR {{ number_format($sale->discount_total, 3) }}</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5 font-mono text-amber-700 font-semibold">OMR {{ number_format($sale->vat_total, 3) }}</td>
                                <td class="py-3.5 px-5 font-mono font-bold text-slate-900">OMR {{ number_format($sale->grand_total, 3) }}</td>
                                <td class="py-3.5 px-5">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="px-2 py-0.5 rounded text-2xs font-bold uppercase {{ $sale->payment_method === 'CASH' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-700' }}">
                                            {{ $sale->payment_method }}
                                        </span>
                                        @if($sale->status === 'VOIDED')
                                            <span class="px-2 py-0.5 rounded text-2xs font-bold uppercase bg-rose-50 text-rose-700 border border-rose-200">
                                                VOIDED
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-5 text-xs text-slate-500 whitespace-nowrap">
                                    {{ $sale->created_at->format('d M Y, h:i A') }}
                                </td>
                                <td class="py-3.5 px-5 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <a href="{{ route('grocery.sales.invoice', $sale->id) }}" target="_blank" class="p-1.5 text-slate-600 hover:text-emerald-700 hover:bg-slate-100 rounded-lg transition" title="Print A4 Tax Invoice">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                        </a>
                                        <a href="{{ route('grocery.receipt', $sale->id) }}" target="_blank" class="p-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded-lg transition" title="Print 80mm Receipt">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                        </a>
                                        <a href="{{ route('grocery.sales.show', $sale->id) }}" class="p-1.5 text-slate-600 hover:text-indigo-600 hover:bg-slate-100 rounded-lg transition" title="View Sale Audit">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </a>
                                        @if($sale->status !== 'VOIDED' && auth()->user()->can('void', $sale))
                                            <button type="button" 
                                                    @click="showVoidModal = true; voidAction = '{{ route('grocery.sales.void', $sale->id) }}'; voidReceiptNo = '{{ $sale->receipt_no }}'" 
                                                    class="p-1.5 text-rose-500 hover:text-rose-700 hover:bg-rose-50 rounded-lg transition" 
                                                    title="Void Grocery Sale">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="py-12 text-center text-slate-400">
                                    <div class="flex flex-col items-center justify-center">
                                        <svg class="w-10 h-10 text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                        <p class="font-semibold">No grocery sales recorded yet.</p>
                                        <p class="text-xs text-slate-400 mt-0.5">Transactions from grocery counters will show here.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($sales->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $sales->links() }}
                </div>
            @endif

            <!-- Supervisor Void Modal -->
            <template x-teleport="body">
                <div x-show="showVoidModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" style="display: none;">
                    <div class="bg-white rounded-2xl max-w-md w-full mx-auto p-6 shadow-xl border border-slate-200 max-h-[calc(100dvh-2rem)] overflow-y-auto">
                        <h3 class="text-lg font-bold text-slate-900">Void Grocery Sale</h3>
                        <p class="text-sm text-slate-500 mt-1">Receipt <span class="font-mono font-bold text-slate-800" x-text="voidReceiptNo"></span></p>
                        <p class="text-xs text-amber-600 bg-amber-50 p-2.5 rounded-lg border border-amber-200 mt-3 font-semibold">
                            This action will immediately return deducted goods to the grocery warehouse and mark this sale as VOIDED.
                        </p>

                        <form :action="voidAction" method="POST" class="mt-4" @submit="isSubmitting = true">
                            @csrf
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 uppercase">Reason for Void</label>
                                    <textarea name="reason" x-model="voidReason" required rows="2" placeholder="e.g. Customer cancelled item or cashier mis-ring..." class="w-full mt-1 p-2.5 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-rose-500"></textarea>
                                </div>
                            </div>

                            <div class="mt-5 flex items-center justify-end gap-2.5">
                                <button type="button" @click="showVoidModal = false" class="h-9 px-4 inline-flex items-center justify-center bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl transition">
                                    Cancel
                                </button>
                                <button type="submit" :disabled="!voidReason || isSubmitting" class="h-9 px-4 inline-flex items-center justify-center bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-xs transition disabled:opacity-50">
                                    <span x-show="!isSubmitting">Confirm Void Sale</span>
                                    <span x-show="isSubmitting">Processing...</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </template>
        </div>
    </div>
</x-app-layout>
