<div x-data="{ open: @entangle('showModal') }" class="space-y-6">
    <!-- Header Banner: Title, Tabs, Search, Filters & Action Button -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 pb-4 border-b border-slate-200/80">
        <!-- Title & Tabs -->
        <div class="space-y-2">
            <div>
                <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Price Master Management</h1>
                <p class="text-[11px] text-slate-500 mt-0.5">Customer wholesale contracted rates, supplier import price lists &amp; quantity breaks</p>
            </div>

            <!-- Tab Buttons -->
            <div class="inline-flex p-1 bg-slate-100 rounded-xl space-x-1">
                <button type="button"
                    wire:click="switchTab('customer')"
                    class="px-4 py-1.5 text-xs font-semibold rounded-lg transition {{ $active_tab === 'customer' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                    Customer Prices
                </button>
                <button type="button"
                    wire:click="switchTab('supplier')"
                    class="px-4 py-1.5 text-xs font-semibold rounded-lg transition {{ $active_tab === 'supplier' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                    Supplier Prices
                </button>
            </div>
        </div>

        <!-- Controls Group (Search, Filters, Action Button) -->
        <div class="flex flex-wrap items-center gap-2">
            <!-- Search Bar -->
            <div class="relative w-48">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search..." style="padding-left: 2.25rem !important;" class="w-full h-9 !pl-9 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                @if($search)
                    <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                @endif
            </div>

            <!-- Party Filter (Customer or Supplier) -->
            <select wire:model.live="party_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All {{ $active_tab === 'customer' ? 'Customers' : 'Suppliers' }}</option>
                @if($active_tab === 'customer')
                    @foreach($customers as $c)
                        <option value="{{ $c->customer_id }}">{{ $c->customer_name }}</option>
                    @endforeach
                @else
                    @foreach($suppliers as $s)
                        <option value="{{ $s->supplier_id }}">{{ $s->supplier_name }}</option>
                    @endforeach
                @endif
            </select>

            <!-- Product Filter -->
            <select wire:model.live="product_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Products</option>
                @foreach($products as $p)
                    <option value="{{ $p->product_id }}">{{ $p->product_name }}</option>
                @endforeach
            </select>

            <!-- Status Filter -->
            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Status</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>

            <!-- Clear Filters Button -->
            @if($search || $party_filter || $product_filter || $status_filter !== '')
                <button wire:click="resetFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Clear</span>
                </button>
            @endif

            <!-- Add Price Button -->
            @if(auth()->user()?->hasPermission('Master Data', 'CREATE'))
            <button wire:click="openCreateModal" @click="open = true" type="button" class="h-9 px-3 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 shrink-0 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Add {{ $active_tab === 'customer' ? 'Customer Price' : 'Supplier Price' }}</span>
            </button>
            @endif
        </div>
    </div>

    <!-- Table Section -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50/80 uppercase text-[11px] font-semibold text-slate-500 border-b border-slate-200/80">
                    <tr>
                        @if($active_tab === 'customer')
                            <th class="px-5 py-3.5">Customer</th>
                            <th class="px-5 py-3.5">Product</th>
                            <th class="px-5 py-3.5 text-right">Unit Price</th>
                            <th class="px-5 py-3.5 text-right">Custom Price</th>
                            <th class="px-5 py-3.5 text-right">Difference</th>
                            <th class="px-5 py-3.5">Effective Dates</th>
                            <th class="px-5 py-3.5 text-center">Status</th>
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        @else
                            <th class="px-6 py-3.5">Supplier</th>
                            <th class="px-6 py-3.5">Product</th>
                            <th class="px-6 py-3.5 text-center">Min Qty</th>
                            <th class="px-6 py-3.5 text-right">Unit Price</th>
                            <th class="px-6 py-3.5">Effective Range</th>
                            <th class="px-6 py-3.5 text-center">Status</th>
                            <th class="px-6 py-3.5 text-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($prices as $row)
                        @php
                            $rowId = $active_tab === 'customer' ? $row->customer_price_id : $row->supplier_price_id;
                            $partyName = $active_tab === 'customer' ? ($row->customer?->customer_name ?? '-') : ($row->supplier?->supplier_name ?? '-');
                            $partyCode = $active_tab === 'customer' ? ($row->customer?->customer_code ?? '') : ($row->supplier?->supplier_code ?? '');
                            $prodName = $row->product?->product_name ?? '-';
                            $skuCode = $row->product?->sku_code ?? '';
                            $currency = $active_tab === 'customer' ? 'OMR' : ($row->currency_code ?? 'OMR');
                            $stdPrice = (float)($row->product?->pricingTiers?->firstWhere('price_tier', 'RETAIL')?->unit_price ?? $row->product?->pricingTiers?->firstWhere('price_tier', 'WHOLESALE')?->unit_price ?? $row->product?->pricingTiers?->first()?->unit_price ?? 0.0);
                            $custPrice = (float)$row->unit_price;
                            $diff = $custPrice - $stdPrice;
                            $diffPct = $stdPrice > 0 ? round(($diff / $stdPrice) * 100, 1) : 0;
                        @endphp
                        <tr wire:key="price-row-{{ $rowId }}" class="hover:bg-slate-50/60 transition">
                            <!-- Party -->
                            <td class="px-5 py-4">
                                <div class="font-semibold text-slate-900 text-xs">{{ $partyName }}</div>
                                @if($partyCode)
                                    <div class="text-[11px] font-mono text-slate-400">{{ $partyCode }}</div>
                                @endif
                            </td>

                            <!-- Product -->
                            <td class="px-5 py-4">
                                <div class="font-medium text-slate-800 text-xs">{{ $prodName }}</div>
                                @if($skuCode)
                                    <div class="text-[11px] font-mono text-slate-400">SKU: {{ $skuCode }}</div>
                                @endif
                            </td>

                            @if($active_tab === 'customer')
                                <!-- Unit Price (Standard) -->
                                <td class="px-5 py-4 text-right font-mono text-xs text-slate-500">
                                    {{ number_format($stdPrice, 3) }} OMR
                                </td>

                                <!-- Custom Price -->
                                <td class="px-5 py-4 text-right font-mono text-xs font-bold text-slate-900">
                                    {{ number_format($custPrice, 3) }} OMR
                                </td>

                                <!-- Difference -->
                                <td class="px-5 py-4 text-right font-mono text-xs">
                                    @if(abs($diff) < 0.0005)
                                        <span class="text-slate-400">Same as standard</span>
                                    @elseif($diff > 0)
                                        <span class="text-emerald-700 font-semibold">+{{ number_format($diff, 3) }} (+{{ $diffPct }}%)</span>
                                    @else
                                        <span class="text-rose-600 font-semibold">{{ number_format($diff, 3) }} ({{ $diffPct }}%)</span>
                                    @endif
                                </td>
                            @else
                                <!-- Min Qty -->
                                <td class="px-6 py-4 text-center font-mono text-xs text-slate-700">
                                    {{ number_format($row->min_quantity, 0) }}
                                </td>

                                <!-- Unit Price -->
                                <td class="px-6 py-4 text-right">
                                    <span class="font-mono text-xs font-bold text-slate-900">{{ number_format($row->unit_price, 3) }}</span>
                                    <span class="text-[10px] font-mono text-slate-500 ml-1">{{ $currency }}</span>
                                </td>
                            @endif

                            <!-- Effective Range -->
                            <td class="px-5 py-4 text-xs font-mono text-slate-600">
                                <div>{{ $row->effective_from ? $row->effective_from->format('d M Y') : '-' }}</div>
                                <div class="text-[11px] text-slate-400">
                                    to {{ $row->effective_to ? $row->effective_to->format('d M Y') : 'Open (No End)' }}
                                </div>
                            </td>

                            <!-- Status -->
                            <td class="px-5 py-4 text-center">
                                @if($row->is_active)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-500 border border-slate-200">
                                        Inactive
                                    </span>
                                @endif
                            </td>

                            <!-- Actions -->
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end space-x-1">
                                    <!-- Toggle Active -->
                                    @if(auth()->user()?->hasPermission('Master Data', 'EDIT'))
                                    <button type="button"
                                        wire:click="toggleStatus({{ $rowId }})"
                                        class="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition"
                                        title="{{ $row->is_active ? 'Deactivate' : 'Activate' }}">
                                        @if($row->is_active)
                                            <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        @else
                                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        @endif
                                    </button>

                                    <!-- Edit -->
                                    <button type="button"
                                        wire:click="editPrice({{ $rowId }})"
                                        class="p-1.5 text-slate-500 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition"
                                        title="Edit Price">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </button>
                                    @endif

                                    <!-- Delete -->
                                    @if(auth()->user()?->hasPermission('Master Data', 'DELETE'))
                                    <button type="button"
                                        wire:click="confirmDelete({{ $rowId }}, '{{ addslashes($prodName) }} ({{ addslashes($partyName) }})')"
                                        class="p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition"
                                        title="Delete Price">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-slate-400">
                                <div class="flex flex-col items-center justify-center space-y-2">
                                    <svg class="w-8 h-8 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    <p class="text-xs font-medium">No {{ $active_tab === 'customer' ? 'customer' : 'supplier' }} prices found matching your criteria.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($prices->hasPages())
            <div class="px-6 py-3 border-t border-slate-200/80 bg-slate-50/50">
                {{ $prices->links() }}
            </div>
        @endif
    </div>

    <!-- Create / Edit Modal -->
    <template x-teleport="body">
        <div x-show="open"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="open = false; $wire.closeModal()"
                 class="bg-white rounded-2xl max-w-lg w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden transform transition-all flex flex-col max-h-[90vh]">
                <!-- Modal Header -->
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="font-heading font-bold text-base text-slate-900">
                            {{ $isEdit ? 'Edit' : 'Add' }} {{ $active_tab === 'customer' ? 'Customer Price' : 'Supplier Price' }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Specify party, product, unit price, and effective date range</p>
                    </div>
                    <button type="button" @click="open = false; $wire.closeModal()" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg hover:bg-slate-100 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Body Form -->
                <form wire:submit.prevent="savePrice" class="overflow-y-auto p-6 space-y-4 text-xs">
                    <!-- Party Selection -->
                    <div>
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">
                            {{ $active_tab === 'customer' ? 'Customer *' : 'Supplier *' }}
                        </label>
                        <select wire:model.live="party_id" class="min-w-0 w-full h-9 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red pl-3 pr-9 truncate">
                            <option value="">Select {{ $active_tab === 'customer' ? 'Customer' : 'Supplier' }}...</option>
                            @if($active_tab === 'customer')
                                @foreach($customers as $c)
                                    <option value="{{ $c->customer_id }}">{{ $c->customer_name }} ({{ $c->customer_code }})</option>
                                @endforeach
                            @else
                                @foreach($suppliers as $s)
                                    <option value="{{ $s->supplier_id }}">{{ $s->supplier_name }} ({{ $s->supplier_code }})</option>
                                @endforeach
                            @endif
                        </select>
                        @error('party_id') <span class="text-rmsc-red block mt-1">{{ $message }}</span> @enderror
                    </div>

                    <!-- Product Selection with Searchable Select -->
                    <div>
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Product *</label>
                        @php
                            $productOpts = $products->map(fn($p) => [
                                'id' => $p->product_id,
                                'label' => $p->product_name,
                                'sublabel' => $p->sku_code,
                                'keywords' => $p->barcode,
                            ])->all();
                        @endphp
                        <x-searchable-select wire:model.live="product_id"
                                             :options="$productOpts"
                                             placeholder="Search or Select Product..."
                                             class="w-full h-9" />
                        @error('product_id') <span class="text-rmsc-red block mt-1">{{ $message }}</span> @enderror
                    </div>

                    <!-- Price & Currency / Min Qty Row -->
                    @if($active_tab === 'customer')
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <!-- Standard Unit Price (Read-only) -->
                            <div>
                                <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Unit Price (Standard) <span class="text-slate-400 font-normal text-[10px] lowercase">(read-only)</span></label>
                                <div class="relative">
                                    <input type="text" readonly disabled value="{{ $standard_unit_price !== null ? number_format($standard_unit_price, 3) . ' OMR' : 'Select a product' }}" class="w-full h-9 rounded-xl border border-slate-200 bg-slate-100 text-xs font-mono text-slate-500 pr-4 cursor-not-allowed">
                                </div>
                                <span class="text-[10px] text-slate-400">Standard catalogue base price</span>
                            </div>

                            <!-- Custom Price (Editable) -->
                            <div>
                                <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Custom Price *</label>
                                <div class="relative">
                                    <input type="number" step="0.001" min="0" wire:model.live="unit_price" placeholder="0.000" class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono font-bold text-slate-900 pr-12 focus:border-rmsc-red focus:ring-rmsc-red">
                                    <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 font-mono text-xs pointer-events-none">OMR</span>
                                </div>
                                @error('unit_price') <span class="text-rmsc-red block mt-1 text-xs">{{ $message }}</span> @enderror

                                @php
                                    $customVal = is_numeric($unit_price) ? (float)$unit_price : null;
                                    $diffText = '';
                                    $diffClass = 'text-slate-500';
                                    if ($standard_unit_price !== null && $customVal !== null) {
                                        $diff = $customVal - $standard_unit_price;
                                        if (abs($diff) < 0.0005) {
                                            $diffText = 'Same as standard';
                                            $diffClass = 'text-slate-500 font-medium';
                                        } elseif ($diff > 0) {
                                            $pct = $standard_unit_price > 0 ? round(($diff / $standard_unit_price) * 100, 1) : 0;
                                            $diffText = '+' . number_format($diff, 3) . ' OMR (+' . $pct . '%)';
                                            $diffClass = 'text-emerald-700 font-semibold';
                                        } else {
                                            $pct = $standard_unit_price > 0 ? round((abs($diff) / $standard_unit_price) * 100, 1) : 0;
                                            $diffText = number_format($diff, 3) . ' OMR (-' . $pct . '%)';
                                            $diffClass = 'text-rose-600 font-semibold';
                                        }
                                    }
                                @endphp
                                @if($diffText)
                                    <div class="mt-1 text-xs font-mono {{ $diffClass }}">
                                        Difference: {{ $diffText }}
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Min Quantity for Customer -->
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Minimum Qty *</label>
                            <input type="number" step="1" min="1" inputmode="numeric" pattern="[0-9]*" data-whole-number wire:model="min_quantity" placeholder="1" class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('min_quantity') <span class="text-rmsc-red block mt-1">{{ $message }}</span> @enderror
                        </div>
                    @else
                        <!-- Original Supplier Unit Price & Min Qty -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Unit Price *</label>
                                <div class="relative">
                                    <input type="number" step="0.001" min="0" wire:model="unit_price" placeholder="0.000" class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono text-slate-800 pr-12 focus:border-rmsc-red focus:ring-rmsc-red">
                                    <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 font-mono text-xs pointer-events-none">
                                        {{ $currency_code }}
                                    </span>
                                </div>
                                @error('unit_price') <span class="text-rmsc-red block mt-1">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Minimum Qty *</label>
                                <input type="number" step="1" min="1" inputmode="numeric" pattern="[0-9]*" data-whole-number wire:model="min_quantity" placeholder="1" class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                                @error('min_quantity') <span class="text-rmsc-red block mt-1">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    @endif

                    @if($active_tab === 'supplier')
                        <!-- Currency for Supplier -->
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Currency Code (3 letters) *</label>
                            <input type="text" maxlength="3" wire:model="currency_code" placeholder="USD" class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono uppercase text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('currency_code') <span class="text-rmsc-red block mt-1">{{ $message }}</span> @enderror
                        </div>
                    @endif

                    <!-- Effective Dates Row -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <!-- Effective From -->
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Effective From *</label>
                            <input type="date" wire:model="effective_from" class="w-full h-9 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('effective_from') <span class="text-rmsc-red block mt-1">{{ $message }}</span> @enderror
                        </div>

                        <!-- Effective To -->
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Effective To (Optional)</label>
                            <input type="date" wire:model="effective_to" class="w-full h-9 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('effective_to') <span class="text-rmsc-red block mt-1">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Notes -->
                    <div>
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Notes / Terms</label>
                        <input type="text" wire:model="notes" placeholder="Contract reference, volume agreement, etc." class="w-full h-9 rounded-xl border border-slate-200 text-xs text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                        @error('notes') <span class="text-rmsc-red block mt-1">{{ $message }}</span> @enderror
                    </div>

                    <!-- Active Checkbox -->
                    <div class="pt-1">
                        <label class="inline-flex items-center cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                            <span class="ml-2 text-xs font-semibold text-slate-700">Is Active</span>
                        </label>
                    </div>

                    <!-- Modal Footer -->
                    <div class="pt-4 border-t border-slate-100 flex items-center justify-end space-x-3">
                        <button type="button" @click="open = false; $wire.closeModal()" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition">
                            Cancel
                        </button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition">
                            Save Price Master
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Delete Confirmation Modal -->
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
            <div @click.away="$wire.set('showItemDeleteModal', false)"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
                 style="max-width: 400px;">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full bg-red-100 text-red-600 flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">Delete {{ $itemToDeleteType }}?</h3>
                    <p class="text-xs text-slate-500 mb-6">Are you sure you want to delete <span class="font-semibold text-slate-800">"{{ $itemToDeleteName }}"</span>? This action cannot be undone.</p>

                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="$wire.set('showItemDeleteModal', false)" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition">Cancel</button>
                        <button type="button" wire:click="executeDeleteItem" class="px-5 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold text-xs rounded-xl shadow-md transition">Delete {{ $itemToDeleteType }}</button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

