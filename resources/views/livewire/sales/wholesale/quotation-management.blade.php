<div x-data="{
        open: @entangle('showModal'),

        // Confirmation dialog (Send / Accept)
        confirmDialog: { show: false, type: '', id: null, quoteNo: '', busy: false },
        confirmConfigs: {
            send: {
                method: 'sendQuotation',
                title: 'Send Quotation?',
                button: 'Yes, Mark as Sent',
                tone: 'blue',
                hint: 'The quotation status will change from DRAFT to SENT.'
            },
            accept: {
                method: 'acceptQuotation',
                title: 'Accept Quotation?',
                button: 'Yes, Mark as Accepted',
                tone: 'emerald',
                hint: 'You can convert an accepted quotation into a Sales Order.'
            }
        },
        askConfirm(type, id, quoteNo) {
            this.confirmDialog = { show: true, type: type, id: id, quoteNo: quoteNo, busy: false };
        },
        async runConfirmed() {
            if (this.confirmDialog.busy) return;
            const cfg = this.confirmConfigs[this.confirmDialog.type];
            if (!cfg) return;
            this.confirmDialog.busy = true;
            try {
                await $wire[cfg.method](this.confirmDialog.id);
            } finally {
                this.confirmDialog.show = false;
                this.confirmDialog.busy = false;
            }
        }
    }"
    @keydown.escape.window="confirmDialog.show = false"
    class="space-y-6">
    <!-- Single Row Header Banner (Title, Search, Filters & Action Button) -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <!-- Title & Subtitle -->
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Wholesale Quotations</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Manage wholesale price quotations, customer approvals, and sales order conversions</p>
        </div>

        <!-- Controls Group -->
        <div class="flex items-center gap-2 shrink-0 flex-wrap">
            
            <!-- Search Bar -->
            <div class="relative w-52">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search quote no, customer..." style="padding-left: 2.5rem !important;" class="w-52 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                @if($search)
                    <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                @endif
            </div>

            <!-- Status Filter -->
            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Statuses</option>
                <option value="DRAFT">Draft</option>
                <option value="SENT">Sent</option>
                <option value="ACCEPTED">Accepted</option>
                <option value="CONVERTED">Converted</option>
                <option value="REJECTED">Rejected</option>
                <option value="EXPIRED">Expired</option>
            </select>

            <!-- Branch Filter (HQ only) -->
            @if(auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin'))
            <select wire:model.live="branch_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Branches</option>
                @foreach($branches as $b)
                    <option value="{{ $b->branch_id }}">{{ $b->branch_code }} - {{ $b->branch_name }}</option>
                @endforeach
            </select>
            @endif

            <!-- Clear Filters Button -->
            @if($search || $status_filter !== '' || $branch_filter !== '' || $date_from || $date_to)
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Clear</span>
                </button>
            @endif

            <!-- Add Quotation Button -->
            @if(auth()->user()?->hasPermission('Retail & Wholesale Sales', 'CREATE') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
            <button wire:click="openCreateModal" wire:loading.attr="disabled" wire:target="openCreateModal" type="button" class="h-9 px-3 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 shrink-0 cursor-pointer disabled:opacity-50">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Add Quotation</span>
            </button>
            @endif
        </div>
    </div>

    <!-- Page-level Flash Alerts -->
    @if(session()->has('message'))
        <div class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800 flex items-center justify-between">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span>{{ session('message') }}</span>
            </div>
            <button type="button" @click="$el.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">&times;</button>
        </div>
    @endif
    @if(session()->has('error'))
        <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs font-semibold text-rmsc-red flex items-center justify-between">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-rmsc-red shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" @click="$el.parentElement.remove()" class="text-red-400 hover:text-red-600">&times;</button>
        </div>
    @endif

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-slate-50 uppercase text-xs font-semibold text-slate-500 border-b border-slate-200/80">
                    <tr>
                        <th class="px-4 py-3">Quote No</th>
                        <th class="px-4 py-3">Customer</th>
                        <th class="px-4 py-3">Branch</th>
                        <th class="px-4 py-3">Valid Until</th>
                        <th class="px-4 py-3 text-right hidden xl:table-cell">Subtotal</th>
                        <th class="px-4 py-3 text-right hidden xl:table-cell">VAT</th>
                        <th class="px-4 py-3 text-right">Grand Total</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    @forelse($quotations as $q)
                        <tr wire:key="quotation-{{ $q->quotation_id }}" class="hover:bg-slate-50/60 transition group">
                            <td class="px-4 py-3">
                                <a href="{{ route('wholesale.quotations.show', $q) }}" class="font-mono font-bold text-xs text-rmsc-red hover:underline block">
                                    {{ $q->quote_no }}
                                </a>
                                <span class="text-[10px] text-slate-400 font-mono">{{ $q->created_at->format('d M Y') }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 text-xs">{{ $q->customer?->customer_name ?? '-' }}</div>
                                <div class="text-[11px] font-mono text-slate-400">{{ $q->customer?->customer_code }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="text-xs text-slate-700 font-medium">{{ $q->branch?->branch_name ?? '-' }}</span>
                                <span class="text-[10px] font-mono text-slate-400 block">{{ $q->branch?->branch_code }}</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-600">
                                {{ $q->valid_until ? $q->valid_until->format('d M Y') : '-' }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-700 text-right hidden xl:table-cell">
                                {{ number_format($q->subtotal, 3) }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 text-right hidden xl:table-cell">
                                {{ number_format($q->vat_total, 3) }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs font-bold text-slate-900 text-right">
                                <div>{{ number_format($q->grand_total, 3) }} <span class="text-[10px] font-sans font-normal text-slate-400">OMR</span></div>
                                <div class="text-[10px] font-mono font-normal text-slate-400 xl:hidden">VAT: {{ number_format($q->vat_total, 3) }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $statusPills = [
                                        'DRAFT' => 'bg-slate-100 text-slate-600 border-slate-200',
                                        'SENT' => 'bg-blue-50 text-blue-700 border-blue-200',
                                        'ACCEPTED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'CONVERTED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'REJECTED' => 'bg-rose-50 text-rose-700 border-rose-200',
                                        'EXPIRED' => 'bg-amber-50 text-amber-700 border-amber-200',
                                    ];
                                    $pillClass = $statusPills[$q->status] ?? 'bg-slate-100 text-slate-600 border-slate-200';
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ $pillClass }}">
                                    {{ $q->status }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end space-x-1">
                                    <!-- View Link -->
                                    <a href="{{ route('wholesale.quotations.show', $q) }}" class="p-1.5 text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition" title="View Details">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </a>

                                    <!-- Print Link -->
                                    <a href="{{ route('wholesale.quotations.print', $q) }}" target="_blank" class="p-1.5 text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition" title="Print Quotation">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    </a>

                                    <!-- Status Action Buttons: Send / Edit / Convert -->
                                    @can('update', $q)
                                        @if($q->status === 'DRAFT')
                                            <!-- Send Button (opens confirmation dialog) -->
                                            <button type="button"
                                                @click="askConfirm('send', {{ $q->quotation_id }}, @js($q->quote_no))"
                                                class="p-1.5 text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded-lg transition"
                                                title="Send to Customer">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                            </button>

                                            <!-- Edit Button -->
                                            <button type="button"
                                                wire:click="editQuotation({{ $q->quotation_id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="editQuotation({{ $q->quotation_id }})"
                                                class="p-1.5 text-slate-500 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition disabled:opacity-50"
                                                title="Edit Quotation">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                        @endif

                                        @if($q->status === 'ACCEPTED')
                                            <!-- Convert to SO Button -->
                                            <button type="button"
                                                wire:click="openConvertModal({{ $q->quotation_id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="openConvertModal({{ $q->quotation_id }})"
                                                class="p-1.5 text-emerald-600 hover:text-emerald-800 hover:bg-emerald-50 rounded-lg transition disabled:opacity-50"
                                                title="Convert to Sales Order">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                                            </button>
                                        @endif
                                    @endcan

                                    <!-- Status Action Buttons: Accept / Reject -->
                                    @can('approve', $q)
                                        @if($q->status === 'SENT')
                                            <!-- Accept Button (opens confirmation dialog) -->
                                            <button type="button"
                                                @click="askConfirm('accept', {{ $q->quotation_id }}, @js($q->quote_no))"
                                                class="p-1.5 text-emerald-600 hover:text-emerald-800 hover:bg-emerald-50 rounded-lg transition"
                                                title="Customer Accepted">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                            </button>

                                            <!-- Reject Button -->
                                            <button type="button"
                                                wire:click="openRejectModal({{ $q->quotation_id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="openRejectModal({{ $q->quotation_id }})"
                                                class="p-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-lg transition disabled:opacity-50"
                                                title="Customer Rejected">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        @endif
                                    @endcan

                                    <!-- Delete Button -->
                                    @can('delete', $q)
                                        @if($q->status !== 'CONVERTED')
                                            <button type="button"
                                                wire:click="confirmDeleteItem({{ $q->quotation_id }}, '{{ $q->quote_no }}')"
                                                wire:loading.attr="disabled"
                                                wire:target="confirmDeleteItem({{ $q->quotation_id }}, '{{ $q->quote_no }}')"
                                                class="p-1.5 text-slate-400 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition disabled:opacity-50"
                                                title="Delete Quotation">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center text-slate-500">
                                <div class="flex flex-col items-center justify-center">
                                    <svg class="w-10 h-10 text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    <p class="text-sm font-semibold text-slate-700">No wholesale quotations found.</p>
                                    <p class="text-xs text-slate-400 mt-1">Try adjusting your search criteria or add a new quotation.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200/80">
            {{ $quotations->links() }}
        </div>
    </div>

    <!-- Modal: Create / Edit Wholesale Quotation (1024px wide, scrollable body, sticky footer) -->
    @if(auth()->user()?->hasPermission('Retail & Wholesale Sales', 'CREATE') || auth()->user()?->hasPermission('Retail & Wholesale Sales', 'EDIT') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
    <template x-teleport="body">
        <div x-show="open"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
             style="display: none;">
            <div
                 class="bg-white rounded-2xl w-full mx-auto shadow-2xl border border-slate-200 flex flex-col relative overflow-hidden"
                 style="max-width: min(1240px, 96vw); max-height: 90vh;">

                <!-- Blocking Modal Loader during Livewire data updates -->
                <div wire:loading.flex
                     wire:target.except="searchProducts, search, status_filter, branch_filter, date_from, date_to"
                     class="absolute inset-0 z-50 items-center justify-center rounded-2xl select-none"
                     style="display: none; background-color: rgba(255, 255, 255, 0.78); backdrop-filter: blur(2px); cursor: wait;">
                    <div class="flex flex-col items-center gap-2.5 px-6 py-4 bg-white rounded-2xl border border-slate-200 shadow-lg">
                        <svg class="w-6 h-6 animate-spin text-rmsc-red" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span class="text-xs font-semibold text-slate-700">Loading data, please wait...</span>
                    </div>
                </div>
                
                <!-- Modal Header -->
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between rounded-t-2xl shrink-0">
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">
                            {{ $isEdit ? 'Edit Wholesale Quotation: ' . $quote_no : 'Create Wholesale Quotation' }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Configure quotation header and dynamic wholesale line items</p>
                    </div>
                    <button type="button" @click="open = false; $wire.closeModal()" class="text-slate-400 hover:text-slate-600 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Body (Scrollable) -->
                <form wire:submit.prevent="saveQuotation" id="quotationForm" class="p-6 space-y-6 overflow-y-auto flex-1">
                    <!-- Session Banners inside form -->
                    @if(session()->has('message'))
                        <div class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800">{{ session('message') }}</div>
                    @endif
                    @if(session()->has('error'))
                        <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs font-semibold text-rmsc-red">{{ session('error') }}</div>
                    @endif

                    <!-- Header Details Grid -->
                    @php
                        $customerSelectOptions = $customers->map(fn($c) => [
                            'id' => (string)$c->customer_id,
                            'label' => $c->customer_name,
                            'sublabel' => $c->customer_code,
                        ])->all();
                        $branchSelectOptions = $branches->map(fn($b) => [
                            'id' => (string)$b->branch_id,
                            'label' => $b->branch_name,
                            'sublabel' => $b->branch_code,
                        ])->all();
                        $userSelectOptions = $users->map(fn($u) => [
                            'id' => (string)$u->user_id,
                            'label' => $u->full_name,
                            'sublabel' => $u->roles->first()?->role_name ?? $u->username,
                        ])->all();
                    @endphp
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <!-- Customer Select -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Customer *</label>
                            <x-searchable-select wire:model.live="customer_id" :options="$customerSelectOptions" placeholder="Select Wholesale Customer..." class="w-full h-9 rounded-xl" :disabled="$isEdit" />
                            @error('customer_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Branch Select -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Origin Branch *</label>
                            @if(auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin'))
                                <x-searchable-select wire:model="branch_id" :options="$branchSelectOptions" placeholder="Select Branch..." class="w-full h-9 rounded-xl" :disabled="$isEdit" />
                            @else
                                <input type="text" value="{{ auth()->user()?->defaultBranch?->branch_name ?? 'My Branch' }}" readonly class="w-full h-9 rounded-xl border border-slate-200 bg-slate-100 text-xs font-medium text-slate-600 cursor-not-allowed">
                            @endif
                            @error('branch_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Prepared By Select (Key Account Manager / Commercial Officer) -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Prepared By (Account Manager) *</label>
                            <x-searchable-select wire:model="prepared_by" :options="$userSelectOptions" placeholder="Select Prepared By..." class="w-full h-9 rounded-xl" />
                            @error('prepared_by') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Valid Until -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Valid Until *</label>
                            <input type="date" wire:model="valid_until" class="w-full h-9 rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs font-medium text-slate-800">
                            @error('valid_until') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Payment Terms Days -->
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">Payment Terms (Days)</label>
                                @if($payment_term_name)
                                    <span class="text-[10px] font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded">{{ $payment_term_name }}</span>
                                @endif
                            </div>
                            <input type="number" min="0" wire:model="payment_terms_days" placeholder="30" class="w-full h-9 rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs font-mono text-slate-800">
                            @error('payment_terms_days') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Notes (Span 2) -->
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Notes / Terms</label>
                            <input type="text" wire:model="notes" placeholder="Delivery terms, special customer instructions..." class="w-full h-9 rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs text-slate-800">
                            @error('notes') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Line Items Section -->
                    <div class="border-t border-slate-200/80 pt-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                                <span>Quotation Line Items</span>
                                <span class="font-mono text-[10px] px-2 py-0.5 bg-slate-100 rounded-md text-slate-600">{{ count($items) }} Rows</span>
                            </h4>
                            <button type="button" wire:click="addItem" wire:loading.attr="disabled" wire:target.except="searchProducts" class="px-2.5 py-1 text-xs font-semibold text-rmsc-red hover:bg-red-50 border border-rmsc-red/30 rounded-lg transition flex items-center space-x-1 cursor-pointer disabled:opacity-50">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span>Add Product</span>
                            </button>
                        </div>
                        @error('items') <span class="text-xs text-rmsc-red block">{{ $message }}</span> @enderror

                        <div class="overflow-x-auto rounded-xl border border-slate-200/80">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 uppercase text-[10px] font-semibold text-slate-500 border-b border-slate-200 tracking-wider">
                                    <tr>
                                        <th class="py-2.5 px-3" style="min-width: 240px;">Product / Item *</th>
                                        <th class="py-2.5 px-2" style="min-width: 145px;">Unit (Select) *</th>
                                        <th class="py-2.5 px-2 text-right" style="min-width: 90px;">Qty *</th>
                                        <th class="py-2.5 px-2 text-center" style="min-width: 130px;">Cartons / Loose</th>
                                        <th class="py-2.5 px-2 text-right" style="min-width: 75px;">Base Qty</th>
                                        <th class="py-2.5 px-2 text-right" style="min-width: 160px;">Unit Price (OMR) *</th>
                                        <th class="py-2.5 px-2 text-right" style="min-width: 65px;">VAT %</th>
                                        <th class="py-2.5 px-3 text-right" style="min-width: 95px;">Line Total</th>
                                        <th class="py-2.5 px-2 text-center w-10"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($items as $idx => $row)
                                        @php
                                            $factor = (float)($row['conversion_factor'] ?? 1.0);
                                            $isCarton = $factor > 1.0;
                                            $enteredPrice = (float)($row['entered_unit_price'] ?? 0);
                                            $availUnits = $row['available_units'] ?? [];
                                            $baseUomCode = !empty($row['uom_code']) ? $row['uom_code'] : 'PCS';
                                            $cartonUomCode = 'CTN';
                                            foreach ($availUnits as $u) {
                                                if (!empty($u['is_carton'])) {
                                                    $cartonUomCode = $u['uom_code'];
                                                    break;
                                                }
                                            }
                                            $counterpartText = '';
                                            if ($enteredPrice > 0) {
                                                if ($isCarton && $factor > 0) {
                                                    $calcBase = round($enteredPrice / $factor, 3);
                                                    $counterpartText = "= " . number_format($calcBase, 3) . " / {$baseUomCode}";
                                                } elseif (!$isCarton && $factor > 0) {
                                                    $cFactor = 1.0;
                                                    foreach ($availUnits as $u) {
                                                        if (!empty($u['is_carton'])) {
                                                            $cFactor = (float)$u['conversion_factor'];
                                                            break;
                                                        }
                                                    }
                                                    if ($cFactor > 1.0) {
                                                        $calcCarton = round($enteredPrice * $cFactor, 3);
                                                        $counterpartText = "= " . number_format($calcCarton, 3) . " / {$cartonUomCode}";
                                                    }
                                                }
                                            }

                                            $rowErrorMessages = collect([
                                                "items.{$idx}.product_id",
                                                "items.{$idx}.entered_uom_id",
                                                "items.{$idx}.entered_quantity",
                                                "items.{$idx}.quantity",
                                                "items.{$idx}.entered_unit_price",
                                                "items.{$idx}.unit_price",
                                            ])->flatMap(fn ($f) => $errors->get($f))->unique()->values()->all();
                                        @endphp
                                        <tr wire:key="line-item-{{ $idx }}" class="hover:bg-slate-50/50 align-top">
                                            <!-- Product Select -->
                                            <td class="px-3 py-2.5 align-top">
                                                <x-searchable-select wire:model.live="items.{{ $idx }}.product_id"
                                                                     remote="true"
                                                                     search-method="searchProducts"
                                                                     :selected-label="$row['product_name'] ?? ''"
                                                                     placeholder="Select Product..."
                                                                     class="w-full h-8" />
                                                @if(!empty($row['product_id']))
                                                    @php
                                                        $availStock = $row['available_stock'] ?? null;
                                                        $isStockItem = (bool)($row['is_stock_item'] ?? true);
                                                        $rowBaseQty = (float)($row['quantity'] ?? 0);
                                                        $overStock = $isStockItem && $availStock !== null && $rowBaseQty > (float)$availStock;
                                                    @endphp
                                                    <div class="mt-1 flex items-center gap-1.5 text-[10px] font-mono">
                                                        @if(!$isStockItem)
                                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-medium">Non-Stock Item</span>
                                                        @elseif($availStock !== null)
                                                            <span class="px-1.5 py-0.5 rounded font-semibold {{ $overStock || (float)$availStock <= 0 ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                                                Avail: {{ rtrim(rtrim(number_format((float)$availStock, 3, '.', ''), '0'), '.') }} {{ $baseUomCode }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>

                                            <!-- Unit Selector -->
                                            <td class="px-2 py-2.5 align-top">
                                                @if(!empty($availUnits))
                                                    <select wire:model.live="items.{{ $idx }}.entered_uom_id" class="w-full h-8 rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs px-2 font-semibold text-slate-800 bg-white">
                                                        @foreach($availUnits as $u)
                                                            <option value="{{ $u['uom_id'] }}">
                                                                {{ $u['display_code'] ?? $u['uom_code'] }} (×{{ $u['conversion_factor'] }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <span class="inline-block pt-1.5 text-[11px] text-slate-400 italic whitespace-nowrap">Select Product</span>
                                                @endif
                                            </td>

                                            <!-- Entered Qty -->
                                            <td class="px-2 py-2.5 text-right align-top">
                                                <input type="number" step="1" min="1" inputmode="numeric" pattern="[0-9]*" data-whole-number wire:model.live.debounce.300ms="items.{{ $idx }}.entered_quantity" class="w-full h-8 text-right font-mono rounded-xl border {{ ($row['is_stock_item'] ?? true) && ($row['available_stock'] ?? null) !== null && (float)($row['quantity'] ?? 0) > (float)$row['available_stock'] ? 'border-rose-300 bg-rose-50 text-rose-700' : 'border-slate-200 text-slate-800' }} focus:border-rmsc-red focus:ring-rmsc-red text-xs px-2 font-semibold" placeholder="1">
                                            </td>

                                            <!-- Cartons / Loose (Live Breakdown) -->
                                            <td class="px-2 py-2.5 text-center align-top whitespace-nowrap">
                                                @if(!empty($row['breakdown_formatted']))
                                                    <span class="mt-1 font-mono text-[11px] text-indigo-800 font-semibold bg-indigo-50/80 border border-indigo-100 px-2 py-0.5 rounded-md inline-block">
                                                        {{ $row['breakdown_formatted'] }}
                                                    </span>
                                                @else
                                                    <span class="inline-block pt-1.5 text-slate-400 font-mono text-[11px]">-</span>
                                                @endif
                                            </td>

                                            <!-- Total Base Quantity (Read-Only) -->
                                            <td class="px-2 py-2.5 text-right font-mono font-bold text-slate-800 align-top whitespace-nowrap">
                                                <span class="inline-block pt-1.5">{{ number_format((int)round((float)($row['quantity'] ?? 0)), 0) }}</span>
                                            </td>

                                            <!-- Unit Price (Per Carton if CTN or Per Base Unit) -->
                                            <td class="px-2 py-2.5 text-right align-top">
                                                <input type="number" step="0.001" min="0" wire:model.live.debounce.300ms="items.{{ $idx }}.entered_unit_price" class="w-full h-8 text-right font-mono rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs px-2 font-semibold text-slate-800" placeholder="0.000">
                                                <div class="text-[10px] text-slate-400 font-mono mt-1 flex items-center justify-between gap-2 whitespace-nowrap">
                                                    <span class="text-slate-500 font-medium">/ {{ $isCarton ? $cartonUomCode : $baseUomCode }}</span>
                                                    @if($counterpartText)
                                                        <span class="text-indigo-600 font-medium">{{ $counterpartText }}</span>
                                                    @endif
                                                </div>
                                                <div class="mt-0.5 flex justify-end">
                                                    @if(($row['price_source'] ?? '') === 'CUSTOMER')
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">Customer price</span>
                                                    @elseif(($row['price_source'] ?? '') === 'TIER')
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200 whitespace-nowrap">Standard</span>
                                                    @endif
                                                </div>
                                            </td>

                                            <!-- VAT % -->
                                            <td class="px-2 py-2.5 text-right font-mono text-slate-600 align-top whitespace-nowrap">
                                                <span class="inline-block pt-1.5">{{ number_format($row['vat_rate'] ?? 5.0, 1) }}%</span>
                                            </td>

                                            <!-- Line Total -->
                                            <td class="px-3 py-2.5 text-right font-mono font-semibold text-slate-900 align-top whitespace-nowrap">
                                                <span class="inline-block pt-1.5">{{ number_format($row['line_total'] ?? 0, 3) }}</span>
                                            </td>

                                            <!-- Remove line -->
                                            <td class="px-2 py-2.5 text-center align-top">
                                                @if(count($items) > 1)
                                                    <button type="button" wire:click="removeItem({{ $idx }})" class="mt-0.5 text-slate-400 hover:text-rmsc-red p-1 rounded transition cursor-pointer" title="Remove line">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                        @if(!empty($rowErrorMessages))
                                            <tr wire:key="line-item-error-{{ $idx }}" style="background-color: #fff1f2;">
                                                <td colspan="9" class="px-3 py-1.5 text-[11px] font-medium text-rmsc-red" style="white-space: normal;">
                                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-0.5">
                                                        @foreach($rowErrorMessages as $errMsg)
                                                            <span>{{ $errMsg }}</span>
                                                        @endforeach
                                                    </div>
                                                </td>
                                            </tr>
                                        @endif
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <!-- Other Charges directly after items table -->
                        <div class="p-3 bg-slate-50/80 rounded-xl border border-slate-200/70">
                            <div class="flex items-center justify-between mb-2">
                                <span class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider">Other Charges</span>
                                <label class="flex items-center space-x-1.5 text-[10px] text-slate-600 cursor-pointer">
                                    <input type="checkbox" wire:model.live="is_packing_manual" class="rounded border-slate-300 text-rmsc-red text-xs">
                                    <span class="font-semibold">Manual Override</span>
                                </label>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-[10px] font-semibold text-slate-600 uppercase tracking-wider">Packing Charges (OMR)</label>
                                        @if(!$is_packing_manual)
                                            <span class="text-[9px] font-bold text-amber-700 bg-amber-50 px-1 rounded">Auto (Cartons × Rate)</span>
                                        @endif
                                    </div>
                                    <input type="number" step="0.001" min="0" wire:model.live.debounce.300ms="packing_charge" @if(!$is_packing_manual) readonly @endif placeholder="0.000" class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono text-slate-800 @if(!$is_packing_manual) bg-slate-100/70 @else bg-white focus:border-rmsc-red focus:ring-rmsc-red @endif">
                                    @error('packing_charge') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-600 uppercase tracking-wider mb-1">VAT on Packing Charges (%)</label>
                                    <input type="number" step="0.01" min="0" wire:model.live.debounce.300ms="packing_vat_rate" placeholder="5.00" class="w-full h-9 rounded-xl border border-slate-200 bg-white focus:border-rmsc-red focus:ring-rmsc-red text-xs font-mono text-slate-800">
                                    @error('packing_vat_rate') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Live Totals Summary Card -->
                        <div class="flex justify-end pt-2">
                            <div class="w-72 bg-slate-50 p-4 rounded-xl border border-slate-200/80 space-y-2 text-xs">
                                <div class="flex justify-between text-slate-600">
                                    <span>Subtotal:</span>
                                    <span class="font-mono font-medium">{{ number_format($subtotal, 3) }} OMR</span>
                                </div>
                                @if((float)$packing_charge > 0)
                                <div class="flex justify-between text-slate-600">
                                    <span>Other Charges (Packing):</span>
                                    <span class="font-mono font-medium">{{ number_format((float)$packing_charge, 3) }} OMR</span>
                                </div>
                                <div class="flex justify-between text-slate-600">
                                    <span>VAT on Other Charges ({{ number_format((float)$packing_vat_rate, 1) }}%):</span>
                                    <span class="font-mono font-medium">{{ number_format($packing_vat_amount, 3) }} OMR</span>
                                </div>
                                @endif
                                <div class="flex justify-between text-slate-600">
                                    <span>VAT Total:</span>
                                    <span class="font-mono font-medium">{{ number_format($vat_total, 3) }} OMR</span>
                                </div>
                                <div class="border-t border-slate-200 pt-2 flex justify-between font-bold text-slate-900 text-sm">
                                    <span>Grand Total:</span>
                                    <span class="font-mono text-rmsc-red">{{ number_format($grand_total, 3) }} OMR</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>

                <!-- Modal Sticky Footer -->
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end space-x-3 rounded-b-2xl shrink-0">
                    <button type="button" @click="open = false; $wire.closeModal()" wire:loading.attr="disabled" wire:target.except="searchProducts" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition cursor-pointer disabled:opacity-50">
                        Cancel
                    </button>
                    <button type="submit" form="quotationForm" wire:loading.attr="disabled" wire:target.except="searchProducts" class="px-5 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50 inline-flex items-center gap-2">
                        <svg wire:loading wire:target="saveQuotation" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span>{{ $isEdit ? 'Update Quotation' : 'Save Quotation' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </template>
    @endif

    <!-- Confirmation Dialog: Send / Accept (400px centered) -->
    <template x-teleport="body">
        <div x-show="confirmDialog.show"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
                 style="max-width: 400px;">
                <div class="p-6 text-center">
                    <!-- Icon -->
                    <div class="w-12 h-12 rounded-full mx-auto flex items-center justify-center mb-4"
                         :class="confirmConfigs[confirmDialog.type]?.tone === 'emerald' ? 'bg-emerald-100 text-emerald-600' : 'bg-blue-100 text-blue-600'">
                        <svg x-show="confirmDialog.type === 'send'" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                        <svg x-show="confirmDialog.type === 'accept'" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>

                    <h3 class="text-base font-bold text-slate-900 mb-1" x-text="confirmConfigs[confirmDialog.type]?.title"></h3>
                    <p class="text-xs text-slate-500">
                        <template x-if="confirmDialog.type === 'send'">
                            <span>Mark quotation <span class="font-bold text-slate-800" x-text="confirmDialog.quoteNo"></span> as sent to the customer?</span>
                        </template>
                        <template x-if="confirmDialog.type === 'accept'">
                            <span>Record that the customer accepted quotation <span class="font-bold text-slate-800" x-text="confirmDialog.quoteNo"></span>?</span>
                        </template>
                    </p>
                    <p class="text-[11px] text-slate-400 mt-1 mb-6" x-text="confirmConfigs[confirmDialog.type]?.hint"></p>

                    <div class="flex items-center justify-center space-x-3">
                        <button type="button"
                                @click="confirmDialog.show = false"
                                :disabled="confirmDialog.busy"
                                class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 rounded-xl transition cursor-pointer disabled:opacity-50">
                            Cancel
                        </button>
                        <button type="button"
                                @click="runConfirmed()"
                                :disabled="confirmDialog.busy"
                                class="px-4 py-2 text-xs font-semibold text-white rounded-xl shadow-xs transition cursor-pointer disabled:opacity-60 flex items-center gap-1.5"
                                :class="confirmConfigs[confirmDialog.type]?.tone === 'emerald' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-blue-600 hover:bg-blue-700'">
                            <svg x-show="confirmDialog.busy" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24"><circle style="opacity:.25;" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path style="opacity:.85;" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <span x-text="confirmDialog.busy ? 'Processing...' : confirmConfigs[confirmDialog.type]?.button"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- Convert to Sales Order Modal (448px) -->
    <template x-teleport="body">
        <div x-show="$wire.showConvertModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 class="bg-white rounded-2xl w-full mx-auto shadow-2xl border border-slate-200 p-6 space-y-4"
                 style="max-width: 448px;">
                <div class="flex items-center space-x-3">
                    <div class="p-2.5 bg-emerald-50 rounded-xl text-emerald-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-slate-900 text-sm">Convert to Sales Order</h3>
                        <p class="text-xs text-slate-500">Select target warehouse to fulfill stock reservations</p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Target Warehouse *</label>
                    <select wire:model="targetWarehouseId" class="min-w-0 w-full h-9 rounded-xl border border-slate-200 pl-3 pr-9 truncate text-xs font-medium focus:border-rmsc-red focus:ring-rmsc-red">
                        @foreach($convertWarehouses as $wh)
                            <option value="{{ $wh['warehouse_id'] }}">{{ $wh['warehouse_name'] }} ({{ $wh['warehouse_code'] }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2">
                    <button type="button" @click="$wire.set('showConvertModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl transition">
                        Cancel
                    </button>
                    <button type="button" wire:click="confirmConvert" wire:loading.attr="disabled" wire:target="confirmConvert" class="px-4 py-2 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl transition disabled:opacity-50">
                        Confirm Conversion
                    </button>
                </div>
            </div>
        </div>
    </template>

    <!-- Reject Reason Modal (448px) -->
    <template x-teleport="body">
        <div x-show="$wire.showRejectModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 class="bg-white rounded-2xl w-full mx-auto shadow-2xl border border-slate-200 p-6 space-y-4"
                 style="max-width: 448px;">
                <div class="flex items-center space-x-3">
                    <div class="p-2.5 bg-rose-50 rounded-xl text-rose-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-slate-900 text-sm">Customer Rejection</h3>
                        <p class="text-xs text-slate-500">Record reason for quotation rejection</p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Rejection Reason</label>
                    <textarea wire:model="rejectReason" rows="3" placeholder="e.g. Price too high, customer canceled project..." class="w-full rounded-xl border border-slate-200 text-xs focus:border-rmsc-red focus:ring-rmsc-red"></textarea>
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2">
                    <button type="button" @click="$wire.set('showRejectModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl transition">
                        Cancel
                    </button>
                    <button type="button" wire:click="confirmReject" wire:loading.attr="disabled" wire:target="confirmReject" class="px-4 py-2 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-xl transition disabled:opacity-50">
                        Record Rejection
                    </button>
                </div>
            </div>
        </div>
    </template>

    <!-- Delete Confirmation Modal (400px centered) -->
    <template x-teleport="body">
        <div x-show="$wire.showItemDeleteModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
                 style="max-width: 400px;">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full bg-red-100 text-rmsc-red mx-auto flex items-center justify-center mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">Delete Wholesale Quotation?</h3>
                    <p class="text-xs text-slate-500 mb-6">
                        Are you sure you want to delete quotation <span class="font-bold text-slate-800">{{ $itemToDeleteName }}</span>? This action cannot be undone.
                    </p>
                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="$wire.set('showItemDeleteModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 rounded-xl transition cursor-pointer">
                            Cancel
                        </button>
                        <button type="button" wire:click="executeDeleteItem" wire:loading.attr="disabled" wire:target="executeDeleteItem" class="px-4 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                            Yes, Delete Quotation
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- Page-Level Blocking Loader when opening modals or running table row actions -->
    <template x-teleport="body">
        <div wire:loading.flex
             wire:target="openCreateModal, editQuotation, openConvertModal, openRejectModal, confirmDeleteItem, sendQuotation, acceptQuotation, convertToSalesOrder, confirmReject, executeDeleteItem"
             class="fixed inset-0 items-center justify-center select-none"
             style="display: none; z-index: 70; background-color: rgba(15, 23, 42, 0.25); backdrop-filter: blur(2px); cursor: wait;">
            <div class="flex flex-col items-center gap-2.5 px-6 py-4 bg-white rounded-2xl border border-slate-200 shadow-2xl">
                <svg class="w-6 h-6 animate-spin text-rmsc-red" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                </svg>
                <span class="text-xs font-semibold text-slate-700">Loading quotation data...</span>
            </div>
        </div>
    </template>
</div>