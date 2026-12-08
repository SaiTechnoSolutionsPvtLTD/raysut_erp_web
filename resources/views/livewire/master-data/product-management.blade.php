<div x-data="{ open: @entangle('showModal') }"
     x-effect="document.body.style.overflow = open ? 'hidden' : ''"
     @keydown.escape.window="if (open && !$wire.showItemDeleteModal) { open = false; $wire.set('showModal', false); }"
     class="space-y-6">
    <!-- Header Banner -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Product Catalog & Master Data</h1>
            <p class="text-xs text-slate-500 mt-0.5">Manage RMSC beverage products, SKUs, classifications, and stock units</p>
        </div>

        <!-- Bulk Action Buttons & Add Product -->
        <div class="flex items-center flex-wrap gap-2 shrink-0">
            <!-- Template Button -->
            <button wire:click="downloadTemplate('xlsx')"
                    type="button"
                    class="h-9 px-3 border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                <span>Template</span>
            </button>

            <!-- Export Button -->
            <button wire:click="exportMaster('xlsx')"
                    type="button"
                    class="h-9 px-3 border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Export</span>
            </button>

            <!-- Bulk Import Button -->
            <button wire:click="openImportModal"
                    type="button"
                    class="h-9 px-3 border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
                <span>Bulk Import</span>
            </button>

            <!-- Add New Product Button -->
            @if(auth()->user()?->hasPermission('Master Data', 'CREATE'))
            <button wire:click="openCreateModal" @click="open = true" type="button" class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 shrink-0 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Add Product</span>
            </button>
            @endif
        </div>
    </div>

    <!-- Search & Filter Toolbar -->
    <div class="flex flex-wrap items-center gap-2.5 bg-white p-3 rounded-2xl border border-slate-200/80 shadow-xs">
        <!-- Search Bar -->
        <div class="relative min-w-[200px] flex-1">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search SKU, name, barcode..." class="w-full h-9 pl-9 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
            @if($search)
                <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            @endif
        </div>

        <!-- Category Filter -->
        <select wire:model.live="category_id" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
            <option value="">All Categories</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->category_id }}">{{ $cat->category_name }}</option>
            @endforeach
        </select>

        <!-- Group Filter -->
        <select wire:model.live="group_id" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
            <option value="">All Groups</option>
            @foreach($groups as $grp)
                <option value="{{ $grp->group_id }}">{{ $grp->group_name }}</option>
            @endforeach
        </select>

        <!-- Product Type Filter -->
        <select wire:model.live="product_type_id" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
            <option value="">All Types</option>
            @foreach($productTypes as $pt)
                <option value="{{ $pt->product_type_id }}">{{ $pt->type_name }}</option>
            @endforeach
        </select>

        <!-- Status Filter -->
        <select wire:model.live="statusFilter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
            <option value="">All Statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
        </select>

        <!-- Missing Packing Charge Filter -->
        <button wire:click="$toggle('missingPackingChargeFilter')" type="button" class="h-9 px-3 rounded-xl border text-xs font-semibold transition flex items-center gap-1.5 cursor-pointer {{ $missingPackingChargeFilter ? 'bg-amber-500 border-amber-600 text-white shadow-xs' : 'bg-slate-50/60 border-slate-200 text-slate-700 hover:bg-white' }}">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <span>Missing Packing Charge</span>
        </button>

        <!-- Clear Filters Button -->
        @if($search || $category_id || $brand_id || $group_id || $product_type_id || $statusFilter || $missingPackingChargeFilter)
            <button wire:click="clearFilters" type="button" class="h-9 px-3 bg-slate-100 hover:bg-slate-200 text-slate-600 hover:text-slate-900 text-xs font-semibold rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Clear</span>
            </button>
        @endif
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3">SKU / Code</th>
                        <th class="px-4 py-3">Product Name</th>
                        <th class="px-4 py-3 hidden md:table-cell">Category / Group</th>
                        <th class="px-4 py-3">Base UOM</th>
                        <th class="px-4 py-3">Retail Price</th>
                        <th class="px-4 py-3 text-right">Packing / CTN</th>
                        <th class="px-4 py-3 hidden xl:table-cell">Pack Size</th>
                        <th class="px-4 py-3">Available</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        @if(auth()->user()?->hasPermission('Master Data', 'EDIT') || auth()->user()?->hasPermission('Master Data', 'DELETE'))
                        <th class="px-4 py-3 text-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($products as $prod)
                        <tr class="hover:bg-slate-50/60 transition">
                            <td class="px-4 py-2.5">
                                <div class="font-mono font-bold text-slate-900">{{ $prod->sku_code }}</div>
                                @if($prod->barcode)
                                    <div class="font-mono text-[10px] text-slate-400">{{ $prod->barcode }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="font-semibold text-slate-900">{{ $prod->product_name }}</div>
                                @if($prod->alt_name)
                                    <div class="text-[11px] text-slate-500">{{ $prod->alt_name }}</div>
                                @endif
                                @if($prod->is_duty_free_eligible)
                                    <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[9px] font-semibold bg-blue-50 text-blue-700 mt-0.5">Duty Free</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 hidden md:table-cell text-slate-600">
                                <div>{{ $prod->category->category_name ?? '-' }}</div>
                                @if($prod->group)
                                    <div class="text-[10px] text-slate-400">{{ $prod->group->group_name }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 font-mono text-slate-700">
                                {{ $prod->baseUom->uom_code ?? '-' }}
                            </td>
                            <td class="px-4 py-2.5 font-mono font-semibold text-emerald-700">
                                @php
                                    $tier = $prod->pricingTiers->firstWhere('price_tier', 'RETAIL');
                                @endphp
                                {{ $tier ? number_format($tier->unit_price, 3) . ' OMR' : '-' }}
                            </td>
                            <td class="px-4 py-2.5 font-mono text-right {{ (float)($prod->packing_charge_per_carton ?? 0) > 0 ? 'text-slate-800' : 'text-amber-600 font-bold' }}">
                                {{ number_format((float)($prod->packing_charge_per_carton ?? 0), 3) }} OMR
                            </td>
                            <td class="px-4 py-2.5 hidden xl:table-cell text-slate-500">
                                {{ $prod->pack_size ?? '-' }}
                            </td>
                            <td class="px-4 py-2.5 font-mono">
                                @php
                                    $totAvail = (int) round((float) ($sellableTotals[$prod->product_id] ?? 0));
                                    $posAvail = (int) round((float) ($posTotals[$prod->product_id] ?? 0));
                                    $breakdowns = $locationBreakdowns[$prod->product_id] ?? [];
                                    $whWithStock = collect($breakdowns)->filter(fn($l) => !empty($l['warehouse_id']) && (((float)($l['available'] ?? 0)) > 0 || ((float)($l['sellable_available'] ?? 0)) > 0));
                                @endphp
                                <div x-data="{
                                        openBreakdown: false,
                                        panelStyle: '',
                                        toggleBreakdown() {
                                            if (this.openBreakdown) { this.openBreakdown = false; return; }
                                            this.openBreakdown = true;
                                            this.$nextTick(() => this.positionPanel());
                                        },
                                        positionPanel() {
                                            if (!this.openBreakdown || !this.$refs.trigger) return;
                                            const rect = this.$refs.trigger.getBoundingClientRect();
                                            const width = Math.min(288, window.innerWidth - 16);
                                            // Anchor to open leftwards from trigger while staying inside viewport
                                            let left = rect.right - width;
                                            if (left < 8) left = Math.min(rect.left, window.innerWidth - width - 8);
                                            if (left < 8) left = 8;
                                            if (left + width > window.innerWidth - 8) left = window.innerWidth - width - 8;
                                            const spaceBelow = window.innerHeight - rect.bottom;
                                            const spaceAbove = rect.top;
                                            const openUp = spaceBelow < 220 && spaceAbove > spaceBelow;
                                            const maxH = Math.max(120, Math.min(240, (openUp ? spaceAbove : spaceBelow) - 12));
                                            let pos = `position: fixed; z-index: 9999; width: ${width}px; left: ${Math.round(left)}px; max-height: ${Math.round(maxH)}px;`;
                                            if (openUp) {
                                                pos += ` bottom: ${Math.round(window.innerHeight - rect.top + 4)}px; top: auto;`;
                                            } else {
                                                pos += ` top: ${Math.round(rect.bottom + 4)}px; bottom: auto;`;
                                            }
                                            this.panelStyle = pos;
                                        }
                                     }"
                                     @scroll.window.capture="openBreakdown = false"
                                     @resize.window="if (openBreakdown) positionPanel()"
                                     @keydown.escape.window="openBreakdown = false"
                                     @click.window="if (openBreakdown && !$refs.trigger?.contains($event.target) && !$refs.panel?.contains($event.target)) openBreakdown = false"
                                     class="relative">
                                    <div class="flex items-center gap-1.5">
                                        <span class="{{ $prod->is_active ? 'font-bold text-slate-900' : 'font-semibold text-slate-400' }}" title="{{ $prod->is_active ? 'Total sellable across warehouses' : 'Product is Inactive' }}">
                                            {{ number_format($totAvail, 0) }}
                                        </span>
                                        @if($whWithStock->isNotEmpty())
                                            <button type="button"
                                                    x-ref="trigger"
                                                    @click.stop="toggleBreakdown()"
                                                    class="text-slate-400 hover:text-slate-700 p-0.5 rounded cursor-pointer"
                                                    title="View warehouse breakdown">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                            </button>
                                        @endif
                                    </div>
                                    <div class="text-[10px] text-slate-500 font-medium">
                                        POS: <span class="{{ $posAvail > 0 ? 'text-emerald-700 font-bold' : ($prod->is_active ? 'text-slate-500 font-semibold' : 'text-slate-400') }}">{{ number_format($posAvail, 0) }}</span>
                                    </div>

                                    @if($whWithStock->isNotEmpty())
                                        <!-- Warehouse Breakdown Popover -->
                                        <template x-teleport="body">
                                            <div x-show="openBreakdown"
                                                 x-ref="panel"
                                                 x-cloak
                                                 :style="panelStyle"
                                                 class="bg-white rounded-xl shadow-xl border border-slate-200 p-2.5 text-xs text-left flex flex-col overflow-hidden">
                                                <div class="font-bold text-slate-800 text-[11px] mb-1.5 pb-1 border-b border-slate-100 flex items-center justify-between shrink-0">
                                                    <span>Stock by Warehouse</span>
                                                    <span class="text-[10px] text-slate-400 font-normal">{{ $prod->baseUom?->uom_code ?? 'Units' }}</span>
                                                </div>
                                                <div class="space-y-1.5 overflow-y-auto flex-1 min-h-0">
                                                    @foreach($whWithStock as $loc)
                                                        <div class="flex items-center justify-between py-0.5 text-[11px]">
                                                            <div>
                                                                <div class="font-semibold text-slate-800">{{ $loc['warehouse_name'] }}</div>
                                                                <div class="text-[9px] text-slate-400 uppercase font-mono">{{ str_replace('_', ' ', $loc['warehouse_type']) }}</div>
                                                            </div>
                                                            <div class="text-right">
                                                                <x-qty-display :product="$prod" :base-qty="(int) round((float) ($loc['sellable_available'] > 0 ? $loc['sellable_available'] : $loc['available']))" :compact="true" />
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </template>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-2.5 text-center">
                                @if($prod->is_active)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        Inactive
                                    </span>
                                @endif
                            </td>
                            @if(auth()->user()?->hasPermission('Master Data', 'EDIT') || auth()->user()?->hasPermission('Master Data', 'DELETE'))
                            <td class="px-4 py-2.5 text-right">
                                <div class="flex items-center justify-end space-x-1">
                                    @if(auth()->user()?->hasPermission('Master Data', 'EDIT'))
                                    <button wire:click="editProduct({{ $prod->product_id }})" @click="open = true" class="p-1 text-slate-400 hover:text-slate-700 rounded-lg hover:bg-slate-100 transition" title="Edit">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </button>
                                    @endif
                                    @if(auth()->user()?->hasPermission('Master Data', 'DELETE'))
                                    <button type="button" wire:click="confirmDeleteItem('Product', {{ $prod->product_id }}, '{{ addslashes($prod->product_name) }}')" class="p-1 text-rose-400 hover:text-rose-700 rounded-lg hover:bg-rose-50 transition" title="Delete">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                    @endif
                                </div>
                            </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-8 text-center text-slate-400 text-xs">No products found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200/80">
            {{ $products->links() }}
        </div>
    </div>

    <!-- Create/Edit Modal -->
    @php
        $categoryOptions = $categories->map(fn($c) => [
            'id' => (string)$c->category_id,
            'label' => $c->category_name,
            'sublabel' => $c->category_code,
        ])->all();
        $groupOptions = $groups->map(fn($g) => [
            'id' => (string)$g->group_id,
            'label' => $g->group_name,
            'sublabel' => $g->group_code,
        ])->all();
        $uomSelectOptions = $uoms->map(fn($u) => [
            'id' => (string)$u->uom_id,
            'label' => $u->uom_name,
            'sublabel' => $u->uom_code,
        ])->all();
        $taxSelectOptions = $taxes->map(fn($t) => [
            'id' => (string)$t->tax_rate_id,
            'label' => $t->tax_name,
            'sublabel' => $t->tax_code . ' (' . $t->tax_rate . '%)',
        ])->all();

        // Shared field styles so every input/select has identical height & look
        $lbl = 'block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1';
        $inp = 'block w-full h-9 rounded-xl border border-slate-200 bg-white text-slate-800 text-xs py-0 px-3 focus:outline-none focus:ring-2 focus:ring-rmsc-red/20 focus:border-rmsc-red';
    @endphp

    <template x-teleport="body">
        <div x-show="open"
             x-cloak
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             style="display: none; position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 50; background: rgba(15, 23, 42, 0.6);">

            <!-- Centering wrapper -->
            <div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%; padding: 1rem; box-sizing: border-box;">

                <!-- Modal panel: fixed max width, header/footer pinned, body scrolls -->
                <div class="bg-white rounded-2xl shadow-2xl border border-slate-200"
                     style="display: flex; flex-direction: column; width: 100%; max-width: 48rem; max-height: calc(100vh - 2rem); overflow: hidden;">

                    <!-- Header -->
                    <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between" style="flex-shrink: 0;">
                        <h3 class="font-bold text-slate-900 text-base font-heading">{{ $isEdit ? 'Edit Product' : 'Create New Product' }}</h3>
                        <button type="button" @click="open = false; $wire.set('showModal', false)" class="text-slate-400 hover:text-slate-600 transition cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form wire:submit.prevent="saveProduct" style="display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0;">
                        <!-- Scrollable body -->
                        <div class="p-6 space-y-4" style="flex: 1 1 auto; min-height: 0; overflow-y: auto;">
                            <!-- Validation / save error summary (so failures are never silent) -->
                            @if ($errors->any())
                                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700">
                                    <div class="font-bold mb-1">Please fix the following:</div>
                                    <ul class="list-disc pl-4 space-y-0.5">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <!-- Row 1: SKU & Barcode -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="{{ $lbl }}">SKU Code *</label>
                                    <input type="text" wire:model="sku_code" class="{{ $inp }} font-mono" placeholder="e.g. SKU-0001">
                                    @error('sku_code') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="{{ $lbl }}">Barcode</label>
                                    <input type="text" wire:model.blur="barcode" class="{{ $inp }} font-mono" placeholder="e.g. 600123456789">
                                </div>
                            </div>

                            <!-- Row 2: Product Name & Alt Name -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="{{ $lbl }}">Product Name *</label>
                                    <input type="text" wire:model.blur="product_name" class="{{ $inp }}" placeholder="e.g. Chivas Regal 12YO 750ml">
                                    @error('product_name') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="{{ $lbl }}">Alternative Name</label>
                                    <input type="text" wire:model.blur="alt_name" class="{{ $inp }}" placeholder="Short or alternate name...">
                                </div>
                            </div>

                            <!-- Row 3: Category & Group -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="{{ $lbl }}">Category *</label>
                                    <x-searchable-select wire:model="cat_id" :options="$categoryOptions" placeholder="Select Category..." class="w-full h-9 rounded-xl" />
                                    @error('cat_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="{{ $lbl }}">Product Group</label>
                                    <x-searchable-select wire:model="modal_group_id" :options="$groupOptions" placeholder="Select Group (Optional)..." class="w-full h-9 rounded-xl" />
                                </div>
                            </div>

                            <!-- Row 4: Sub-Group & Product Type -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="{{ $lbl }}">Sub-Group / Brand</label>
                                    <select wire:model="modal_sub_group_id" class="{{ $inp }}">
                                        <option value="">Select Sub-Group</option>
                                        @foreach($subGroups as $sg)
                                            <option value="{{ $sg->sub_group_id }}">{{ $sg->sub_group_code }} - {{ $sg->sub_group_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $lbl }}">Product Type</label>
                                    <select wire:model="modal_product_type_id" class="{{ $inp }}">
                                        <option value="">Select Type</option>
                                        @foreach($productTypes as $pt)
                                            <option value="{{ $pt->product_type_id }}">{{ $pt->type_code }} - {{ $pt->type_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <!-- Row 5: Agency & Origin Country -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="{{ $lbl }}">Agency</label>
                                    <select wire:model="modal_agency_id" class="{{ $inp }}">
                                        <option value="">Select Agency</option>
                                        @foreach($agencies as $ag)
                                            <option value="{{ $ag->agency_id }}">{{ $ag->agency_code }} - {{ $ag->agency_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $lbl }}">Origin Country Code</label>
                                    <input type="text" wire:model="origin_country_code" maxlength="10" placeholder="e.g. GB, OM, FR" class="{{ $inp }} font-mono uppercase">
                                </div>
                            </div>

                            <!-- Row 6: Base UOM & Default UOM -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="{{ $lbl }}">Base UOM *</label>
                                    <x-searchable-select wire:model="base_uom_id" :options="$uomSelectOptions" placeholder="Select Base UOM..." class="w-full h-9 rounded-xl" />
                                    @error('base_uom_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="{{ $lbl }}">Default (Sales/PO) UOM</label>
                                    <x-searchable-select wire:model="default_uom_id" :options="$uomSelectOptions" placeholder="Same as Base UOM" class="w-full h-9 rounded-xl" />
                                </div>
                            </div>

                            <!-- Row 7: Retail Price & Tax Rate -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="{{ $lbl }}">Retail Price (OMR)</label>
                                    <input type="number" step="0.001" min="0" wire:model.blur="unit_price" class="{{ $inp }} font-mono font-bold text-emerald-700" placeholder="0.000">
                                </div>
                                <div>
                                    <label class="{{ $lbl }}">Tax / VAT Rate</label>
                                    <x-searchable-select wire:model="tax_rate_id" :options="$taxSelectOptions" placeholder="No Tax / Exempt" class="w-full h-9 rounded-xl" />
                                </div>
                            </div>

                            <!-- Row 8: Pack Size, Reorder Level & Opening Stock (on create) -->
                            <div class="grid grid-cols-1 {{ !$isEdit ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }} gap-4">
                                <div>
                                    <label class="{{ $lbl }}">Pack Size</label>
                                    <input type="text" wire:model.blur="pack_size" placeholder="e.g. 12x750ml" class="{{ $inp }}">
                                </div>
                                <div>
                                    <label class="{{ $lbl }}">Reorder Level</label>
                                    <input type="number" step="1" min="0" inputmode="numeric" pattern="[0-9]*" data-whole-number wire:model.blur="reorder_level" class="{{ $inp }} font-mono" placeholder="0">
                                </div>
                                @if(!$isEdit)
                                    <div>
                                        <label class="{{ $lbl }}">Opening Stock Qty</label>
                                        <input type="number" step="any" min="0" wire:model.blur="opening_stock" class="{{ $inp }} font-mono" placeholder="0">
                                        @error('opening_stock') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                @endif
                            </div>

                            <!-- Row 9: Customs Duty Rate & Packing Charge -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="{{ $lbl }}">Customs Duty Rate (%)</label>
                                    <input type="number" step="0.001" min="0" max="1000" wire:model.blur="customs_duty_rate_percent" placeholder="0.000" class="{{ $inp }} font-mono">
                                    <span class="text-[10px] text-slate-400 mt-1 block">ROP variable customs duty rate (e.g. 5.000% or 100.000%)</span>
                                </div>
                                <div>
                                    <label class="{{ $lbl }}">Packing Charge per Carton (OMR) <span class="text-rose-500">*</span></label>
                                    <input type="number" step="0.001" min="0" wire:model.blur="packing_charge_per_carton" placeholder="0.000" required class="{{ $inp }} font-mono font-bold text-amber-700">
                                    @error('packing_charge_per_carton') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                                    <span class="text-[10px] text-slate-400 mt-1 block">Auto packing charge per carton on sales/duty</span>
                                </div>
                            </div>

                            <!-- Checkboxes -->
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-3 border-t border-slate-100 text-xs">
                                <label class="flex items-center space-x-2 cursor-pointer">
                                    <input type="checkbox" wire:model="is_stock_item" class="rounded border-slate-300 text-rmsc-red">
                                    <span class="font-medium text-slate-700">Stock Item</span>
                                </label>
                                <label class="flex items-center space-x-2 cursor-pointer">
                                    <input type="checkbox" wire:model="has_expiry" class="rounded border-slate-300 text-rmsc-red">
                                    <span class="font-medium text-slate-700">Has Expiry</span>
                                </label>
                                <label class="flex items-center space-x-2 cursor-pointer">
                                    <input type="checkbox" wire:model="is_duty_free_eligible" class="rounded border-slate-300 text-rmsc-red">
                                    <span class="font-medium text-slate-700">Duty Free Eligible</span>
                                </label>
                                <label class="flex items-center space-x-2 cursor-pointer">
                                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-rmsc-red">
                                    <span class="font-medium text-slate-700">Active</span>
                                </label>
                            </div>
                        </div>

                        <!-- Pinned footer (always visible) -->
                        <div class="px-6 py-4 border-t border-slate-100 bg-white flex justify-end space-x-3" style="flex-shrink: 0;">
                            <button type="button" @click="open = false; $wire.set('showModal', false)" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition cursor-pointer">Cancel</button>
                            <button type="submit"
                                    wire:loading.attr="disabled"
                                    wire:target="saveProduct"
                                    class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer disabled:opacity-60">
                                <span wire:loading.remove wire:target="saveProduct">Save Product</span>
                                <span wire:loading wire:target="saveProduct">Saving...</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </template>

    <!-- Item Delete Confirmation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showItemDeleteModal"
             x-cloak
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             style="display: none; position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 60; background: rgba(15, 23, 42, 0.6);">
            <div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%; padding: 1rem; box-sizing: border-box;">
                <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden"
                     style="width: 100%; max-width: 400px;">
                    <div class="p-6 text-center">
                        <div class="w-12 h-12 rounded-full bg-red-100 text-red-600 flex items-center justify-center mx-auto mb-4">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </div>
                        <h3 class="text-base font-bold text-slate-900 mb-1">Delete {{ $itemToDeleteType }}?</h3>
                        <p class="text-xs text-slate-500 mb-6">Are you sure you want to delete <span class="font-semibold text-slate-800">"{{ $itemToDeleteName }}"</span>? This action cannot be undone.</p>

                        <div class="flex items-center justify-center space-x-3">
                            <button type="button" @click="$wire.set('showItemDeleteModal', false)" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition cursor-pointer">Cancel</button>
                            <button type="button" wire:click="executeDeleteItem" class="px-5 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">Delete {{ $itemToDeleteType }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- Bulk Import Modal Component -->
    <x-bulk-import-modal masterLabel="Products" />
</div>
</document_content>