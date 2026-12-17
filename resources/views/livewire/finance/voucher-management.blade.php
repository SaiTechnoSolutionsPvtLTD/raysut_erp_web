<div class="space-y-5 min-w-0" style="padding-bottom: 5rem;" x-data="{ chequePrintModal: false, chequePrintNo: '', chequePrintUrl: '', chequePrintMode: 'LEAF', chequeReprint: false }">
    <!-- Header Banner & Filters -->
    <div class="space-y-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Payment &amp; Receipt Vouchers</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Cash Payment (CPV), Bank Payment (BPV), Receipt (RCV), Contra (CTR), and Petty Cash (PCV) vouchers</p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <div class="relative w-full sm:w-64">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Voucher no, payee, cheque..."
                       style="padding-left: 2.5rem !important;"
                       class="w-full h-9 pr-3 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
            </div>

            <select wire:model.live="type_filter" class="h-9 w-44 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Voucher Types</option>
                @foreach($voucherTypes as $k => $lbl)
                    <option value="{{ $k }}">{{ $lbl }}</option>
                @endforeach
            </select>

            <select wire:model.live="status_filter" class="h-9 w-32 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Status</option>
                <option value="POSTED">Posted</option>
                <option value="REVERSED">Reversed</option>
            </select>

            <input type="date" wire:model.live="date_from" title="From Date" class="h-9 w-36 rounded-xl border border-slate-200 bg-slate-50/60 px-2.5 text-xs font-medium text-slate-800">
            <input type="date" wire:model.live="date_to" title="To Date" class="h-9 w-36 rounded-xl border border-slate-200 bg-slate-50/60 px-2.5 text-xs font-medium text-slate-800">

            @if($search || $type_filter !== '' || $status_filter !== '' || $date_from || $date_to)
                <button wire:click="clearFilters" type="button" class="h-9 px-3 bg-slate-100 hover:bg-slate-200/80 border border-slate-200 text-slate-600 text-xs font-semibold rounded-xl cursor-pointer whitespace-nowrap shrink-0">Clear</button>
            @endif

            @can('create', App\Models\JournalEntry::class)
                <button wire:click="openCreateModal"
                        type="button"
                        class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer whitespace-nowrap shrink-0 sm:ml-auto">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Voucher</span>
                </button>
            @endcan
        </div>
    </div>

    <!-- Vouchers Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full table-fixed min-w-[920px] text-left border-collapse text-xs">
                <colgroup>
                    <col style="width: 14%">
                    <col style="width: 9%">
                    <col style="width: 11%">
                    <col style="width: 18%">
                    <col>
                    <col style="width: 10%">
                    <col style="width: 8%">
                    <col style="width: 168px">
                </colgroup>
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500 whitespace-nowrap">
                        <th class="py-3 px-3 pl-4">Voucher No</th>
                        <th class="py-3 px-3">Date</th>
                        <th class="py-3 px-3">Type</th>
                        <th class="py-3 px-3">Payee / Cheque</th>
                        <th class="py-3 px-3">Narration</th>
                        <th class="py-3 px-3 text-right">Amount (OMR)</th>
                        <th class="py-3 px-3 text-center">Status</th>
                        <th class="py-3 px-3 pr-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($vouchers as $v)
                        <tr wire:key="voucher-{{ $v->journal_id }}" class="hover:bg-slate-50/60 transition align-middle">
                            <td class="py-3 px-3 pl-4 font-mono font-bold text-slate-900 truncate">
                                <a href="{{ route('finance.journal-entries', ['search' => $v->journal_number]) }}" class="text-rmsc-red hover:underline">
                                    {{ $v->journal_number }}
                                </a>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap font-mono text-slate-600">{{ $v->journal_date?->format('d M Y') }}</td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="inline-block px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-[10px] font-bold uppercase text-slate-700 whitespace-nowrap">
                                    {{ $v->source_type }}
                                </span>
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-semibold text-slate-900 leading-snug break-words">{{ $v->payee_name ?: '—' }}</div>
                                @if($v->cheque_no)
                                    <div class="text-[10px] font-mono text-slate-400 mt-0.5 break-words">
                                        Chq: {{ $v->cheque_no }}{{ $v->cheque_date ? ' (' . $v->cheque_date->format('d M Y') . ')' : '' }}
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-3 truncate text-slate-600" title="{{ $v->narration }}">
                                {{ $v->narration ?: '—' }}
                            </td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-slate-900 whitespace-nowrap">
                                {{ number_format((float) $v->total_debit, 3) }}
                            </td>
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                @if($v->status === 'POSTED')
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">POSTED</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">{{ $v->status }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-3 pr-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    <a href="{{ route('finance.journal-entries', ['search' => $v->journal_number]) }}"
                                       title="View Journal" aria-label="View Journal"
                                       class="w-8 h-8 inline-flex items-center justify-center text-slate-500 hover:text-rmsc-red hover:border-rmsc-red/40 hover:bg-slate-50 border border-slate-200 rounded-lg transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                                    </a>
                                    <a href="{{ route('finance.vouchers.print', $v->journal_id) }}"
                                       target="_blank"
                                       rel="noopener"
                                       title="Print A4" aria-label="Print A4"
                                       class="w-8 h-8 inline-flex items-center justify-center text-slate-500 hover:text-slate-900 hover:bg-slate-50 border border-slate-200 rounded-lg transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    </a>
                                    @php
                                        $issuedChk = ($v->source_type === 'BANK_PAYMENT') ? ($issuedChequesByVoucher[$v->journal_id] ?? null) : null;
                                    @endphp
                                    @if($issuedChk && ! in_array($issuedChk->status, ['CANCELLED', 'BOUNCED'], true) && auth()->user()?->can('print', $issuedChk))
                                        @php
                                            $defaultChequeMode = strtoupper((string) ($issuedChk->bankAccount?->chequeTemplate?->default_print_mode ?? 'LEAF'));
                                        @endphp
                                        <button type="button"
                                                @click="chequePrintModal = true; chequePrintNo = '{{ $issuedChk->cheque_no }}'; chequePrintUrl = '{{ route('finance.cheques.print', $issuedChk->cheque_id) }}'; chequePrintMode = '{{ $defaultChequeMode }}'; chequeReprint = {{ $issuedChk->print_count > 0 ? 'true' : 'false' }}"
                                                title="{{ $issuedChk->print_count > 0 ? 'Reprint Cheque' : 'Print Cheque' }}" aria-label="Print Cheque"
                                                class="w-8 h-8 inline-flex items-center justify-center text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg cursor-pointer transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                        </button>
                                    @endif
                                    @if($v->status === 'POSTED' && $this->canCancel)
                                        <button type="button"
                                                wire:click="openCancelModal({{ $v->journal_id }})"
                                                title="Cancel &amp; Reverse" aria-label="Cancel and Reverse"
                                                class="w-8 h-8 inline-flex items-center justify-center text-rose-600 hover:bg-rose-50 border border-rose-200 rounded-lg cursor-pointer transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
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
            <div
                 style="width: 100%; max-width: 780px; max-height: calc(100vh - 2rem); display: flex; flex-direction: column;"
                 class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between shrink-0">
                    <h3 class="font-bold text-slate-900 text-base">Create Payment / Receipt / Contra Voucher</h3>
                    <button type="button" wire:click="closeModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="saveVoucher" style="flex: 1 1 auto; min-height: 0; overflow-y: auto;" class="p-6 space-y-4">
                    @if($formError)
                        <div class="p-3 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">
                            {{ $formError }}
                        </div>
                    @endif

                    <div class="grid gap-4" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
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
                        <div class="grid gap-4" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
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
                        @php
                            $isReceiptType = in_array($voucher_type, ['CASH_RECEIPT', 'BANK_RECEIPT'], true);
                            $isPaymentType = in_array($voucher_type, ['CASH_PAYMENT', 'BANK_PAYMENT', 'PETTY_CASH'], true);
                            $isBankType = in_array($voucher_type, ['BANK_PAYMENT', 'BANK_RECEIPT'], true);
                            $offsetLabel = match ($voucher_type) {
                                'BANK_PAYMENT' => 'Paid From Bank Account *',
                                'BANK_RECEIPT' => 'Received Into Bank Account *',
                                'CASH_RECEIPT' => 'Received Into Cash Account *',
                                'PETTY_CASH' => 'Petty Cash Account *',
                                default => 'Paid From Cash Account *',
                            };
                        @endphp

                        @if($isPaymentType)
                            <div class="grid gap-4 p-3 rounded-xl border border-slate-200 bg-slate-50/70" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Supplier (Optional — AP Ledger)</label>
                                    <x-searchable-select
                                        wire:model.live="supplier_id"
                                        :options="$supplierOptions"
                                        placeholder="Optional — select supplier (code / name)..."
                                        emptyText="No matching suppliers"
                                        class="w-full h-9 rounded-xl" />
                                    @error('supplier_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                @if($supplier_id !== '')
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Settle Open Bill (Optional)</label>
                                        <select wire:model.live="supplier_bill_id" class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-900">
                                            <option value="">-- On-Account / Advance Payment --</option>
                                            @foreach($openSupplierBills as $ob)
                                                <option value="{{ $ob['bill_id'] }}">
                                                    {{ $ob['bill_no'] }}{{ $ob['supplier_bill_ref'] ? ' (' . $ob['supplier_bill_ref'] . ')' : '' }} — Bal: {{ number_format((float) $ob['balance'], 3) }} OMR
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('supplier_bill_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                @else
                                    <div class="flex items-end text-[11px] text-slate-500 pb-1.5">
                                        Selecting a supplier posts to AP Control and updates the Supplier Ledger &amp; AP Ageing.
                                    </div>
                                @endif
                            </div>
                        @elseif($isReceiptType)
                            <div class="grid gap-4 p-3 rounded-xl border border-slate-200 bg-slate-50/70" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Customer (Optional — AR Ledger)</label>
                                    <x-searchable-select
                                        wire:model.live="customer_id"
                                        :options="$customerOptions"
                                        placeholder="Optional — select customer (code / name)..."
                                        emptyText="No matching customers"
                                        class="w-full h-9 rounded-xl" />
                                    @error('customer_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                @if($customer_id !== '')
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Allocate to Open Invoice (Optional)</label>
                                        <select wire:model.live="invoice_id" class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-900">
                                            <option value="">-- On-Account / Unallocated Receipt --</option>
                                            @foreach($openCustomerInvoices as $oi)
                                                <option value="{{ $oi['invoice_id'] }}">
                                                    {{ $oi['invoice_no'] }} — Due: {{ number_format((float) $oi['balance'], 3) }} OMR
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('invoice_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                @else
                                    <div class="flex items-end text-[11px] text-slate-500 pb-1.5">
                                        Selecting a customer posts to AR Control and updates the Customer Ledger &amp; AR Ageing.
                                    </div>
                                @endif
                            </div>
                        @endif

                        <div class="grid gap-4" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                    {{ $offsetLabel }}
                                </label>
                                <select wire:model="credit_account_id" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                    <option value="">-- Select Account --</option>
                                    @foreach($isBankType ? $bankAccountChoices : $cashChoices as $opt)
                                        <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('credit_account_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                    {{ $isReceiptType ? 'Received From / Payer *' : 'Payee Name *' }}
                                </label>
                                <input type="text" wire:model="payee_name" placeholder="{{ $isReceiptType ? 'Payer / customer name' : 'Recipient name' }}" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                @error('payee_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Reference No</label>
                                <input type="text" wire:model="reference_no" placeholder="Optional ref" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono text-slate-900">
                                @error('reference_no') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        @if($isBankType)
                            <div class="grid gap-4" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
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

                        <!-- Payment / Receipt Lines -->
                        <div class="border border-slate-200 rounded-xl p-3 space-y-2.5 bg-slate-50/50">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                                    {{ $isReceiptType ? 'Receipt Credit Lines' : 'Payment Debit Lines' }}
                                </span>
                                @if(! $partyControlLabel)
                                    <button type="button" wire:click="addLine" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-[11px] font-semibold text-rmsc-red hover:border-rmsc-red cursor-pointer">
                                        + Add Line
                                    </button>
                                @endif
                            </div>

                            @foreach($lines as $index => $line)
                                <div wire:key="vline-{{ $voucher_type }}-{{ $partyControlLabel ? 'party' : 'std' }}-{{ $index }}"
                                     class="grid gap-2 items-start"
                                     style="grid-template-columns: minmax(0, 5fr) minmax(0, 2fr) minmax(0, 3fr) 32px;">
                                    <div class="min-w-0">
                                        @if($partyControlLabel)
                                            <div class="h-9 px-3 rounded-xl border border-slate-200 bg-slate-100 flex items-center text-xs font-semibold text-slate-800 truncate" title="{{ $partyControlLabel }}">
                                                {{ $partyControlLabel }}
                                            </div>
                                        @else
                                            <x-searchable-select
                                                wire:model="lines.{{ $index }}.account_id"
                                                :options="$lineAccountOptions"
                                                placeholder="Select posting account..."
                                                emptyText="No matching posting accounts"
                                                class="w-full h-9 rounded-xl" />
                                        @endif
                                        @error("lines.{$index}.account_id") <span class="text-[11px] text-rose-600 mt-0.5 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="min-w-0">
                                        <input type="number" step="0.001" min="0.001" wire:model="lines.{{ $index }}.amount" placeholder="0.000" class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-mono font-bold text-slate-900 text-right">
                                        @error("lines.{$index}.amount") <span class="text-[11px] text-rose-600 mt-0.5 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="min-w-0">
                                        <input type="text" wire:model="lines.{{ $index }}.narration" placeholder="Line narration" class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800">
                                    </div>
                                    <div class="flex items-center justify-center h-9">
                                        @if(count($lines) > 1)
                                            <button type="button" wire:click="removeLine({{ $index }})" class="w-8 h-8 inline-flex items-center justify-center text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer" title="Remove line">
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
            <div
                 style="width: 100%; max-width: 460px;"
                 class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200 overflow-hidden">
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

    <!-- Cheque Pre-Print Verification Modal -->
    <template x-teleport="body">
        <div x-show="chequePrintModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div style="width: 100%; max-width: 460px;" class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base" x-text="(chequeReprint ? 'Reprint Cheque ' : 'Print Cheque ') + chequePrintNo"></h3>
                    <button type="button" @click="chequePrintModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="p-6 space-y-4 text-xs">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1.5">Print Mode</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex items-start gap-2 p-2.5 rounded-xl border cursor-pointer" :class="chequePrintMode === 'LEAF' ? 'border-indigo-500 bg-indigo-50/70' : 'border-slate-200 bg-white'">
                                <input type="radio" x-model="chequePrintMode" value="LEAF" class="mt-0.5 text-indigo-600">
                                <span>
                                    <strong class="block text-slate-900">Pre-printed Leaf (LEAF)</strong>
                                    <span class="text-[10px] text-slate-500">Variable text only</span>
                                </span>
                            </label>
                            <label class="flex items-start gap-2 p-2.5 rounded-xl border cursor-pointer" :class="chequePrintMode === 'FULL' ? 'border-indigo-500 bg-indigo-50/70' : 'border-slate-200 bg-white'">
                                <input type="radio" x-model="chequePrintMode" value="FULL" class="mt-0.5 text-indigo-600">
                                <span>
                                    <strong class="block text-slate-900">Full Cheque (FULL)</strong>
                                    <span class="text-[10px] text-slate-500">Template scan + fields</span>
                                </span>
                            </label>
                        </div>
                    </div>
                    <template x-if="chequePrintMode === 'LEAF'">
                        <div class="p-3.5 rounded-xl border border-amber-300 bg-amber-50 text-amber-900 font-semibold">
                            Check that the pre-printed number on the leaf matches cheque no. <span class="font-mono font-bold" x-text="chequePrintNo"></span>.
                        </div>
                    </template>
                    <template x-if="chequeReprint">
                        <div class="p-3 rounded-xl border border-indigo-200 bg-indigo-50 text-indigo-800 font-semibold">
                            Already printed earlier. This will be labeled as <strong>Reprint</strong>.
                        </div>
                    </template>
                    <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                        <button type="button" @click="chequePrintModal = false" class="px-4 py-2 border border-slate-200 rounded-xl font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <a :href="chequePrintUrl + '?mode=' + chequePrintMode"
                           target="_blank"
                           rel="noopener"
                           @click="chequePrintModal = false"
                           style="background-color: #4f46e5; color: #ffffff; border: 1px solid #4338ca; padding: 8px 18px; border-radius: 12px; font-weight: 600; display: inline-flex; align-items: center; text-decoration: none; cursor: pointer;"
                           x-text="chequeReprint ? 'Proceed to Reprint' : 'Proceed to Print'">
                            Proceed to Print
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>