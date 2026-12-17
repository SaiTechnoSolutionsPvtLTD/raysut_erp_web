<div x-data="{
        open: @entangle('showModal'),

        // Confirmation dialog
        confirmDialog: { show: false, type: '', id: null, docNo: '', busy: false },
        confirmConfigs: {
            cancel: {
                method: 'confirmCancelOrder',
                title: 'Cancel Sales Order?',
                button: 'Yes, Cancel Order',
                tone: 'amber',
                hint: 'Any allocated duty-paid stock reservations will be released immediately.'
            }
        },
        askConfirm(type, id, docNo) {
            this.confirmDialog = { show: true, type: type, id: id, docNo: docNo, busy: false };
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
    @keydown.escape.window="if ($wire.showCancelModal) $wire.set('showCancelModal', false); if ($wire.showItemDeleteModal) $wire.set('showItemDeleteModal', false); if ($wire.showConfirmModal) $wire.set('showConfirmModal', false); confirmDialog.show = false"
    class="space-y-6">
    <!-- Single Row Header Banner (Title, Search, Filters & Action Button) -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <!-- Title & Subtitle -->
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Sales Orders</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Wholesale orders, stock allocations, credit checks, and delivery tracking</p>
        </div>

        <!-- Controls Group -->
        <div class="flex items-center gap-2 shrink-0 flex-wrap">
            <!-- Search Bar -->
            <div class="relative w-52">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search SO no, customer..." style="padding-left: 2.5rem !important;" class="w-52 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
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
                <option value="CONFIRMED">Confirmed</option>
                <option value="PARTIALLY_DISPATCHED">Partially Dispatched</option>
                <option value="DISPATCHED">Dispatched</option>
                <option value="INVOICED">Invoiced</option>
                <option value="CANCELLED">Cancelled</option>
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

            <!-- Add Sales Order Button -->
            @if(auth()->user()?->hasPermission('Retail & Wholesale Sales', 'CREATE') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
            <button wire:click="openCreateModal" @click="open = true" type="button" class="h-9 px-3 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 shrink-0 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Add Sales Order</span>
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
                        <th class="px-4 py-3">SO No</th>
                        <th class="px-4 py-3">Customer</th>
                        <th class="px-4 py-3">Branch & Warehouse</th>
                        <th class="px-4 py-3 text-center">Items</th>
                        <th class="px-4 py-3 text-right hidden xl:table-cell">Subtotal</th>
                        <th class="px-4 py-3 text-right">Grand Total</th>
                        <th class="px-4 py-3">Credit Status</th>
                        <th class="px-4 py-3">Order Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    @forelse($orders as $o)
                        <tr wire:key="sales-order-{{ $o->order_id }}" class="hover:bg-slate-50/60 transition group">
                            <td class="px-4 py-3">
                                <a href="{{ route('wholesale.orders.show', $o) }}" class="font-mono font-bold text-xs text-rmsc-red hover:underline block">
                                    {{ $o->so_no }}
                                </a>
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <span class="text-[10px] text-slate-400 font-mono">{{ $o->created_at->format('d M Y') }}</span>
                                    @if($o->order_channel === 'HARBOR')
                                        <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[9px] font-bold bg-cyan-50 text-cyan-800 border border-cyan-200">
                                            Ship supply
                                        </span>
                                    @elseif($o->order_channel === 'ECOMMERCE')
                                        <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[9px] font-bold bg-purple-50 text-purple-800 border border-purple-200">
                                            Online order
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 text-xs">{{ $o->customer?->customer_name ?? '-' }}</div>
                                <div class="text-[11px] font-mono text-slate-400">{{ $o->customer?->customer_code }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="text-xs text-slate-800 font-medium">{{ $o->branch?->branch_name ?? '-' }}</span>
                                <span class="text-[11px] font-mono text-slate-400 block">{{ $o->warehouse?->warehouse_name ?? '-' }}</span>
                            </td>
                            <td class="px-4 py-3 text-center font-mono text-xs text-slate-600">
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 font-semibold">{{ $o->items->count() }}</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-700 text-right hidden xl:table-cell">
                                {{ number_format($o->subtotal, 3) }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs font-bold text-slate-900 text-right">
                                <div>{{ number_format($o->grand_total, 3) }} <span class="text-[10px] font-sans font-normal text-slate-400">OMR</span></div>
                                <div class="text-[10px] font-mono font-normal text-slate-400 xl:hidden">Sub: {{ number_format($o->subtotal, 3) }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $creditBadge = match($o->credit_check_status) {
                                        'PASSED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'OVERRIDDEN' => 'bg-amber-50 text-amber-700 border-amber-200',
                                        'BLOCKED' => 'bg-rose-50 text-rose-700 border-rose-200',
                                        default => 'bg-slate-100 text-slate-600 border-slate-200',
                                    };
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold border {{ $creditBadge }}">
                                    {{ $o->credit_check_status }}
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                @php
                                    $statusPills = [
                                        'DRAFT' => 'bg-slate-100 text-slate-600 border-slate-200',
                                        'CONFIRMED' => 'bg-blue-50 text-blue-700 border-blue-200',
                                        'PARTIALLY_DISPATCHED' => 'bg-amber-50 text-amber-700 border-amber-200',
                                        'DISPATCHED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'INVOICED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'CANCELLED' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    ];
                                    $pillClass = $statusPills[$o->status] ?? 'bg-slate-100 text-slate-600 border-slate-200';
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ $pillClass }}">
                                    {{ $o->status }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end space-x-1">
                                    <!-- View Link -->
                                    <a href="{{ route('wholesale.orders.show', $o) }}" class="p-1.5 text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition" title="View Details">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </a>

                                    <!-- Status Actions -->
                                    @can('confirm', $o)
                                        @if($o->status === 'DRAFT')
                                            <!-- Confirm Button -->
                                            <button type="button"
                                                wire:click="openConfirmModal({{ $o->order_id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="openConfirmModal({{ $o->order_id }})"
                                                class="p-1.5 text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded-lg transition disabled:opacity-50"
                                                title="Confirm Order & Reserve Stock">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            </button>
                                        @endif
                                    @endcan

                                    @can('update', $o)
                                        @if($o->status === 'DRAFT')
                                            <!-- Edit Button -->
                                            <button type="button"
                                                wire:click="editOrder({{ $o->order_id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="editOrder({{ $o->order_id }})"
                                                class="p-1.5 text-slate-500 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition disabled:opacity-50"
                                                title="Edit Sales Order">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                        @endif
                                    @endcan

                                    @can('cancel', $o)
                                        @if(in_array($o->status, ['DRAFT', 'CONFIRMED']))
                                            <!-- Cancel Button -->
                                            <button type="button"
                                                wire:click="confirmCancelOrder({{ $o->order_id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="confirmCancelOrder({{ $o->order_id }})"
                                                class="p-1.5 text-amber-600 hover:text-amber-800 hover:bg-amber-50 rounded-lg transition disabled:opacity-50 cursor-pointer"
                                                title="Cancel Sales Order">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                            </button>
                                        @endif
                                    @endcan

                                    <!-- Delete Button -->
                                    @can('delete', $o)
                                        @if(in_array($o->status, ['DRAFT', 'CANCELLED']))
                                            <button type="button"
                                                wire:click="confirmDeleteItem({{ $o->order_id }}, '{{ $o->so_no }}')"
                                                wire:loading.attr="disabled"
                                                wire:target="confirmDeleteItem({{ $o->order_id }}, '{{ $o->so_no }}')"
                                                class="p-1.5 text-slate-400 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition disabled:opacity-50"
                                                title="Delete Order">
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
                                    <p class="text-sm font-semibold text-slate-700">No sales orders found.</p>
                                    <p class="text-xs text-slate-400 mt-1">Try adjusting your search criteria or create a new sales order.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200/80">
            {{ $orders->links() }}
        </div>
    </div>

    <!-- Wide Modal: Create / Edit Sales Order (max-w-5xl, scrollable body, sticky footer) -->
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
                 class="bg-white rounded-2xl w-full mx-auto shadow-2xl border border-slate-200 flex flex-col max-h-[90vh]"
                 style="max-width: 1180px; max-height: 90vh;">
                
                <!-- Modal Header -->
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between rounded-t-2xl shrink-0">
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">{{ $isEdit ? "Edit Wholesale Sales Order ({$so_no})" : 'Create Wholesale Sales Order' }}</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Direct sales order creation, warehouse fulfillment, and stock reservation</p>
                    </div>
                    <button type="button" @click="open = false; $wire.closeModal()" class="text-slate-400 hover:text-slate-600 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Body (Scrollable) -->
                <form wire:submit.prevent="saveSalesOrder" id="salesOrderForm" class="p-6 space-y-6 overflow-y-auto flex-1">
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
                        $warehouseSelectOptions = $warehouses->map(fn($w) => [
                            'id' => (string)$w->warehouse_id,
                            'label' => $w->warehouse_name,
                            'sublabel' => $w->warehouse_code,
                        ])->all();
                    @endphp
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <!-- Customer Select -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Customer *</label>
                            <x-searchable-select wire:model.live="customer_id" :options="$customerSelectOptions" placeholder="Select Wholesale Customer..." emptyText="No matching customers" class="w-full h-9 rounded-xl" />
                            @error('customer_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Origin Branch Select -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Branch *</label>
                            @if(auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin'))
                                <x-searchable-select wire:model.live="branch_id" :options="$branchSelectOptions" placeholder="Select Branch..." emptyText="No matching branches" class="w-full h-9 rounded-xl" />
                            @else
                                <input type="text" value="{{ auth()->user()?->defaultBranch?->branch_name ?? 'My Branch' }}" readonly class="w-full h-9 rounded-xl border border-slate-200 bg-slate-100 text-xs font-medium text-slate-600 cursor-not-allowed">
                            @endif
                            @error('branch_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Fulfilling Warehouse (Wholesale non-bonded only) -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Fulfillment Warehouse *</label>
                            <x-searchable-select wire:model="warehouse_id" :options="$warehouseSelectOptions" placeholder="Select Warehouse..." emptyText="No matching warehouses" class="w-full h-9 rounded-xl" />
                            @error('warehouse_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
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

                        <!-- Notes / Special Instructions -->
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Notes / Shipping Instructions</label>
                            <input type="text" wire:model="notes" placeholder="Delivery instructions, reference PO number..." class="w-full h-9 rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs text-slate-800">
                            @error('notes') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Customer Credit & Exposure Standing Panel -->
                        @if($customer_id)
                            @php
                                $exposure = (float) $customer_outstanding + (float) $grand_total;
                                $isExceeded = $customer_credit_limit > 0 && ($exposure > ($customer_credit_limit + 0.001));
                            @endphp
                            <div class="sm:col-span-3 p-3.5 bg-slate-50/80 rounded-xl border {{ $isExceeded ? 'border-red-300 bg-red-50/30' : 'border-slate-200' }}">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600 flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                        <span>Customer Credit &amp; Exposure Standing</span>
                                    </span>
                                    @if($customer_has_overdue)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-rose-100 text-rose-800 font-semibold text-[11px] border border-rose-200">
                                            <svg class="w-3 h-3 text-rose-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                                            <span>Warning: Customer has Overdue Invoices</span>
                                        </span>
                                    @endif
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                                    <div class="bg-white p-2.5 rounded-lg border border-slate-200/80">
                                        <div class="text-[10px] text-slate-500 uppercase font-semibold">Credit Limit</div>
                                        <div class="font-mono font-bold text-slate-900 mt-0.5">{{ number_format($customer_credit_limit, 3) }} <span class="text-[10px] text-slate-400">OMR</span></div>
                                    </div>
                                    <div class="bg-white p-2.5 rounded-lg border border-slate-200/80">
                                        <div class="text-[10px] text-slate-500 uppercase font-semibold">Outstanding Balance</div>
                                        <div class="font-mono font-bold text-slate-900 mt-0.5">{{ number_format($customer_outstanding, 3) }} <span class="text-[10px] text-slate-400">OMR</span></div>
                                    </div>
                                    <div class="bg-white p-2.5 rounded-lg border border-slate-200/80">
                                        <div class="text-[10px] text-slate-500 uppercase font-semibold">Available Credit</div>
                                        <div class="font-mono font-bold {{ $customer_available_credit > 0 ? 'text-emerald-700' : 'text-slate-700' }} mt-0.5">
                                            {{ number_format($customer_available_credit, 3) }} <span class="text-[10px] text-slate-400">OMR</span>
                                        </div>
                                    </div>
                                    <div class="bg-white p-2.5 rounded-lg border {{ $isExceeded ? 'border-red-300 bg-red-50/50' : 'border-slate-200/80' }}">
                                        <div class="text-[10px] {{ $isExceeded ? 'text-red-700 font-bold' : 'text-slate-500' }} uppercase font-semibold">Exposure After Order</div>
                                        <div class="font-mono font-bold {{ $isExceeded ? 'text-red-600' : 'text-slate-900' }} mt-0.5">
                                            {{ number_format($exposure, 3) }} <span class="text-[10px] text-slate-400">OMR</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Line Items Section -->
                    <div class="border-t border-slate-200/80 pt-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                                <span>Sales Order Line Items</span>
                                <span class="font-mono text-[10px] px-2 py-0.5 bg-slate-100 rounded-md text-slate-600">{{ count($items) }} Rows</span>
                            </h4>
                            <button type="button" wire:click="addItem" class="px-2.5 py-1 text-xs font-semibold text-rmsc-red hover:bg-red-50 border border-rmsc-red/30 rounded-lg transition flex items-center space-x-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span>Add Product</span>
                            </button>
                        </div>
                        @error('items') <span class="text-xs text-rmsc-red block">{{ $message }}</span> @enderror

                        <div class="overflow-x-auto rounded-xl border border-slate-200/80">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 uppercase text-[10px] font-semibold text-slate-500 border-b border-slate-200 tracking-wider">
                                    <tr>
                                        <th class="py-2.5 px-3">Product / Item *</th>
                                        <th class="py-2.5 px-2 w-32">Unit (Select) *</th>
                                        <th class="py-2.5 px-2 text-right w-20">Qty *</th>
                                        <th class="py-2.5 px-2 text-center w-36">Cartons / Loose</th>
                                        <th class="py-2.5 px-2 text-right w-20">Base Qty</th>
                                        <th class="py-2.5 px-2 text-right w-36">Unit Price (OMR) *</th>
                                        <th class="py-2.5 px-2 text-right w-16">VAT %</th>
                                        <th class="py-2.5 px-3 text-right w-24">Line Total</th>
                                        <th class="py-2.5 px-2 text-center w-8"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @php
                                        $productOptions = $products->map(fn($p) => [
                                            'id' => $p->product_id,
                                            'label' => $p->product_name,
                                            'sublabel' => $p->sku_code,
                                            'keywords' => $p->barcode,
                                        ])->all();
                                    @endphp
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
                                        @endphp
                                        <tr wire:key="line-item-{{ $idx }}" class="hover:bg-slate-50/50">
                                            <!-- Product Select -->
                                            <td class="px-3 py-2">
                                                <x-searchable-select wire:model.live="items.{{ $idx }}.product_id"
                                                                     :options="$productOptions"
                                                                     placeholder="Select Product..."
                                                                     class="w-full h-8" />
                                                @error("items.{$idx}.product_id") <span class="text-[10px] text-rmsc-red block mt-0.5">{{ $message }}</span> @enderror
                                            </td>

                                            <!-- Unit Selector -->
                                            <td class="px-2 py-2">
                                                @if(!empty($availUnits))
                                                    <select wire:model.live="items.{{ $idx }}.entered_uom_id" class="w-full rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs py-1.5 font-semibold text-slate-800 bg-white">
                                                        @foreach($availUnits as $u)
                                                            <option value="{{ $u['uom_id'] }}">
                                                                {{ $u['display_code'] ?? $u['uom_code'] }} (×{{ $u['conversion_factor'] }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <span class="text-[11px] text-slate-400 italic">Select Product</span>
                                                @endif
                                                @error("items.{$idx}.entered_uom_id") <span class="text-[10px] text-rmsc-red block mt-0.5">{{ $message }}</span> @enderror
                                            </td>

                                            <!-- Entered Qty -->
                                            <td class="px-2 py-2 text-right">
                                                <input type="number" step="1" min="1" inputmode="numeric" pattern="[0-9]*" data-whole-number wire:model.blur="items.{{ $idx }}.entered_quantity" class="w-full text-right font-mono rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs py-1.5 font-semibold text-slate-800" placeholder="">
                                                @error("items.{$idx}.entered_quantity") <span class="text-[10px] text-rmsc-red block mt-0.5">{{ $message }}</span> @enderror
                                                @error("items.{$idx}.quantity") <span class="text-[10px] text-rmsc-red block mt-0.5">{{ $message }}</span> @enderror
                                            </td>

                                            <!-- Cartons / Loose (Live Breakdown) -->
                                            <td class="px-2 py-2 text-center">
                                                @if(!empty($row['breakdown_formatted']))
                                                    <span class="font-mono text-[11px] text-indigo-800 font-semibold bg-indigo-50/80 border border-indigo-100 px-2 py-0.5 rounded-md inline-block">
                                                        {{ $row['breakdown_formatted'] }}
                                                    </span>
                                                @else
                                                    <span class="text-slate-400 font-mono text-[11px]">-</span>
                                                @endif
                                            </td>

                                            <!-- Total Base Quantity (Read-Only) -->
                                            <td class="px-2 py-2 text-right font-mono font-bold text-slate-800">
                                                <span>{{ number_format((int)round((float)($row['quantity'] ?? 0)), 0) }}</span>
                                            </td>

                                            <!-- Unit Price (Per Carton if CTN or Per Base Unit) -->
                                            <td class="px-2 py-2 text-right">
                                                <input type="number" step="0.001" min="0" wire:model.blur="items.{{ $idx }}.entered_unit_price" class="w-full text-right font-mono rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs py-1.5 font-semibold text-slate-800" placeholder="0.000">
                                                <div class="text-[10px] text-slate-400 font-mono mt-0.5 flex items-center justify-between">
                                                    <span class="text-slate-500 font-medium">/ {{ $isCarton ? $cartonUomCode : $baseUomCode }}</span>
                                                    @if($counterpartText)
                                                        <span class="text-indigo-600 font-medium">{{ $counterpartText }}</span>
                                                    @endif
                                                </div>
                                                @if(($row['price_source'] ?? '') === 'CUSTOMER')
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200 mt-1">Customer price</span>
                                                @elseif(($row['price_source'] ?? '') === 'TIER')
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200 mt-1">Standard</span>
                                                @endif
                                                @error("items.{$idx}.entered_unit_price") <span class="text-[10px] text-rmsc-red block mt-0.5">{{ $message }}</span> @enderror
                                                @error("items.{$idx}.unit_price") <span class="text-[10px] text-rmsc-red block mt-0.5">{{ $message }}</span> @enderror
                                            </td>

                                            <!-- VAT % -->
                                            <td class="px-2 py-2 text-right font-mono text-slate-600">
                                                {{ number_format($row['vat_rate'] ?? 5.0, 1) }}%
                                            </td>

                                            <!-- Line Total -->
                                            <td class="px-3 py-2 text-right font-mono font-semibold text-slate-900">
                                                {{ number_format($row['line_total'] ?? 0, 3) }}
                                            </td>

                                            <!-- Remove line -->
                                            <td class="px-2 py-2 text-center">
                                                @if(count($items) > 1)
                                                    <button type="button" wire:click="removeItem({{ $idx }})" class="text-slate-400 hover:text-rmsc-red p-1 rounded transition cursor-pointer" title="Remove line">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <!-- Other Charges (Packing Charge & VAT) - Directly After Products -->
                        <div class="p-3.5 bg-slate-50/90 rounded-xl border border-slate-200 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="block text-xs font-bold text-slate-800 uppercase tracking-wider">Other Charges</span>
                                @if($this->canOverridePacking)
                                    <label class="flex items-center space-x-1.5 text-[10px] text-slate-600 cursor-pointer">
                                        <input type="checkbox" wire:model.live="is_packing_manual" class="rounded border-slate-300 text-rmsc-red text-xs">
                                        <span class="font-semibold">Manual Override</span>
                                    </label>
                                @else
                                    <span class="text-[10px] font-medium text-slate-400">Auto-calculated (override requires APPROVE permission)</span>
                                @endif
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-[10px] font-semibold text-slate-600 uppercase tracking-wider">Packing charge (OMR)</label>
                                        @if(!$is_packing_manual)
                                            <span class="text-[9px] font-bold text-amber-700 bg-amber-50 px-1 rounded">Auto (Per Product &times; Qty)</span>
                                        @endif
                                    </div>
                                    <input type="number" step="0.001" min="0" wire:model.blur="packing_charge" @if(!$this->canOverridePacking) readonly @endif placeholder="0.000" class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono text-slate-800 {{ !$this->canOverridePacking ? 'bg-slate-100/70' : 'bg-white focus:border-rmsc-red focus:ring-rmsc-red' }}">
                                    @error('packing_charge') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-600 uppercase tracking-wider mb-1">VAT on Packing Charges (%)</label>
                                    <input type="number" step="0.01" min="0" wire:model.blur="packing_vat_rate" placeholder="5.00" class="w-full h-9 rounded-xl border border-slate-200 bg-white focus:border-rmsc-red focus:ring-rmsc-red text-xs font-mono text-slate-800">
                                    @error('packing_vat_rate') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            @if(!$is_packing_manual && !empty($this->packingBreakdown['lines']))
                                <div class="pt-2 border-t border-slate-200/70 space-y-1">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Per-Line Packing Breakdown</div>
                                    @foreach($this->packingBreakdown['lines'] as $pLine)
                                        <div class="flex items-center justify-between text-[11px] font-mono text-slate-600">
                                            <span class="truncate pr-2">{{ $pLine['product_name'] }} ({{ rtrim(rtrim(number_format($pLine['quantity'], 2, '.', ''), '0'), '.') }} &divide; {{ rtrim(rtrim(number_format($pLine['carton_factor'], 2, '.', ''), '0'), '.') }} &times; {{ number_format($pLine['rate_per_carton'], 3) }})</span>
                                            <span class="font-semibold text-slate-800 shrink-0">{{ number_format($pLine['packing_charge'], 3) }} OMR</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <!-- Live Totals Summary Card -->
                        <div class="flex justify-end pt-2">
                            <div class="w-80 bg-slate-50 p-4 rounded-xl border border-slate-200/80 space-y-2 text-xs">
                                <div class="flex justify-between text-slate-600">
                                    <span>Subtotal (products):</span>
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
                                    <span>VAT on Items:</span>
                                    <span class="font-mono font-medium">{{ number_format(max(0, $vat_total - $packing_vat_amount), 3) }} OMR</span>
                                </div>
                                <div class="flex justify-between text-slate-700 font-semibold border-t border-slate-100 pt-1">
                                    <span>VAT:</span>
                                    <span class="font-mono">{{ number_format($vat_total, 3) }} OMR</span>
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
                    <button type="button" @click="open = false; $wire.closeModal()" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" form="salesOrderForm" wire:loading.attr="disabled" wire:target="saveSalesOrder" class="px-5 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                        {{ $isEdit ? 'Save Changes' : 'Create Sales Order' }}
                    </button>
                </div>
            </div>
        </div>
    </template>
    @endif

    <!-- Confirm / Supervisor Override Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showConfirmModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 class="bg-white rounded-2xl max-w-lg w-full mx-auto shadow-2xl border border-slate-200 p-6 space-y-4"
                 style="max-width: 512px;">
                <div class="flex items-center space-x-3">
                    <div class="p-2.5 {{ $requiresOverride ? 'bg-amber-50 text-amber-600' : 'bg-blue-50 text-blue-600' }} rounded-xl">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-slate-900 text-sm">Confirm Sales Order & Reserve Stock</h3>
                        <p class="text-xs text-slate-500">
                            {{ $requiresOverride ? 'Credit check warning - supervisor override required' : 'Credit check passed - order ready for confirmation' }}
                        </p>
                    </div>
                </div>

                <!-- Credit Check Result Box -->
                @if($creditCheckResult)
                    <div class="p-3 rounded-xl border text-xs {{ $creditCheckResult['allowed'] ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-amber-50 border-amber-200 text-amber-800' }}">
                        <div class="font-semibold mb-1 flex items-center justify-between">
                            <span>Credit Check: {{ $creditCheckResult['allowed'] ? 'PASSED' : 'ACTION REQUIRED' }}</span>
                            <span class="font-mono text-[11px]">{{ number_format($confirmOrder?->grand_total ?? 0, 3) }} OMR</span>
                        </div>
                        <p class="text-[11px]">{{ $creditCheckResult['reason'] }}</p>
                    </div>
                @endif

                @if($requiresOverride)
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Supervisor Override Reason *</label>
                        <textarea wire:model="overrideReason" rows="3" placeholder="State reason for approving credit limit override (e.g. Bank guarantee provided, HQ exception granted)..." class="w-full rounded-xl border border-slate-200 text-xs focus:border-rmsc-red focus:ring-rmsc-red"></textarea>
                        @error('overrideReason') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                    </div>
                @endif

                <div class="flex items-center justify-end space-x-2 pt-2">
                    <button type="button" @click="$wire.set('showConfirmModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl transition">
                        Cancel
                    </button>
                    <button type="button" wire:click="executeConfirmOrder" wire:loading.attr="disabled" wire:target="executeConfirmOrder" class="px-4 py-2 text-xs font-semibold text-white {{ $requiresOverride ? 'bg-amber-600 hover:bg-amber-700' : 'bg-blue-600 hover:bg-blue-700' }} rounded-xl transition disabled:opacity-50">
                        {{ $requiresOverride ? 'Authorize & Confirm' : 'Confirm & Reserve Stock' }}
                    </button>
                </div>
            </div>
        </div>
    </template>

    <!-- Cancel Order Confirmation Modal (400px centered) -->
    <template x-teleport="body">
        <div x-show="$wire.showCancelModal"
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
                    <div class="w-12 h-12 rounded-full bg-amber-100 text-amber-600 mx-auto flex items-center justify-center mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">Cancel Sales Order?</h3>
                    <p class="text-xs text-slate-500 mb-6">
                        Are you sure you want to cancel this sales order? Any allocated duty-paid stock reservations will be released immediately back into warehouse available stock.
                    </p>
                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="$wire.set('showCancelModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 rounded-xl transition cursor-pointer">
                            Keep Order
                        </button>
                        <button type="button" wire:click="executeCancelOrder" wire:loading.attr="disabled" wire:target="executeCancelOrder" class="px-4 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50 flex items-center gap-1.5">
                            <svg wire:loading wire:target="executeCancelOrder" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24"><circle style="opacity:.25;" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path style="opacity:.85;" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <span wire:loading.remove wire:target="executeCancelOrder">Yes, Cancel Order</span>
                            <span wire:loading wire:target="executeCancelOrder">Cancelling...</span>
                        </button>
                    </div>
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
                    <h3 class="text-base font-bold text-slate-900 mb-1">Delete Sales Order?</h3>
                    <p class="text-xs text-slate-500 mb-6">
                        Are you sure you want to delete sales order <span class="font-bold text-slate-800">{{ $itemToDeleteName }}</span>? This action cannot be undone.
                    </p>
                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="$wire.set('showItemDeleteModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 rounded-xl transition cursor-pointer">
                            Cancel
                        </button>
                        <button type="button" wire:click="executeDeleteItem" wire:loading.attr="disabled" wire:target="executeDeleteItem" class="px-4 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                            Yes, Delete Order
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
