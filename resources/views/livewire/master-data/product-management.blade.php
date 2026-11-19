<div x-data="{ open: @entangle('showModal') }" class="space-y-6">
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

        <!-- Clear Filters Button -->
        @if($search || $category_id || $brand_id || $group_id || $product_type_id || $statusFilter)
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
                            <td class="px-4 py-2.5 hidden xl:table-cell text-slate-500">
                                {{ $prod->pack_size ?? '-' }}
                            </td>
                            <td class="px-4 py-2.5 font-mono">
                                <span class="font-bold text-slate-900">{{ number_format($sellableTotals[$prod->product_id] ?? 0, 2) }}</span>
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
            <div @click.away="if (!$wire.showItemDeleteModal) { open = false; $wire.set('showModal', false); }" 
                 class="bg-white rounded-2xl max-w-3xl w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden transform transition-all relative">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between rounded-t-2xl">
                    <h3 class="font-bold text-slate-900 text-base font-heading">{{ $isEdit ? 'Edit Product' : 'Create New Product' }}</h3>
                    <button type="button" @click="open = false; $wire.set('showModal', false)" class="text-slate-400 hover:text-slate-600 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <form wire:submit.prevent="saveProduct" class="p-6 space-y-4 max-h-[80vh] overflow-y-auto">
                    <!-- Row 1: SKU & Barcode -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">SKU Code *</label>
                            <input type="text" wire:model="sku_code" class="w-full rounded-xl border border-slate-200 text-slate-800 font-mono text-xs py-2 px-3 focus:ring-2 focus:ring-rmsc-red/20 focus:border-rmsc-red" placeholder="e.g. SKU-0001">
                            @error('sku_code') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Barcode</label>
                            <input type="text" wire:model.blur="barcode" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs font-mono" placeholder="e.g. 600123456789">
                        </div>
                    </div>

                    <!-- Row 2: Product Name & Alt Name -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Product Name *</label>
                            <input type="text" wire:model.blur="product_name" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs" placeholder="e.g. Chivas Regal 12YO 750ml">
                            @error('product_name') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Alternative Name</label>
                            <input type="text" wire:model.blur="alt_name" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs" placeholder="Short or alternate name...">
                        </div>
                    </div>

                    <!-- Row 3: Category & Group -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Category *</label>
                            <select wire:model="cat_id" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs">
                                <option value="">Select Category</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->category_id }}">{{ $cat->category_code }} - {{ $cat->category_name }}</option>
                                @endforeach
                            </select>
                            @error('cat_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Product Group</label>
                            <select wire:model="modal_group_id" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs">
                                <option value="">Select Group (Optional)</option>
                                @foreach($groups as $g)
                                    <option value="{{ $g->group_id }}">{{ $g->group_code }} - {{ $g->group_name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Row 4: Sub-Group & Product Type -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Sub-Group / Brand</label>
                            <select wire:model="modal_sub_group_id" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs">
                                <option value="">Select Sub-Group</option>
                                @foreach($subGroups as $sg)
                                    <option value="{{ $sg->sub_group_id }}">{{ $sg->sub_group_code }} - {{ $sg->sub_group_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Product Type</label>
                            <select wire:model="modal_product_type_id" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs">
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
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Agency</label>
                            <select wire:model="modal_agency_id" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs">
                                <option value="">Select Agency</option>
                                @foreach($agencies as $ag)
                                    <option value="{{ $ag->agency_id }}">{{ $ag->agency_code }} - {{ $ag->agency_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Origin Country Code</label>
                            <input type="text" wire:model="origin_country_code" maxlength="10" placeholder="e.g. GB, OM, FR" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs font-mono uppercase">
                        </div>
                    </div>

                    <!-- Row 6: Base UOM & Default UOM -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Base UOM *</label>
                            <select wire:model="base_uom_id" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs">
                                <option value="">Select Base UOM</option>
                                @foreach($uoms as $u)
                                    <option value="{{ $u->uom_id }}">{{ $u->uom_code }} - {{ $u->uom_name }}</option>
                                @endforeach
                            </select>
                            @error('base_uom_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Default (Sales/PO) UOM</label>
                            <select wire:model="default_uom_id" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs">
                                <option value="">Same as Base UOM</option>
                                @foreach($uoms as $u)
                                    <option value="{{ $u->uom_id }}">{{ $u->uom_code }} - {{ $u->uom_name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Row 7: Retail Price & Tax Rate -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Retail Price (OMR)</label>
                            <input type="number" step="0.001" min="0" wire:model.blur="unit_price" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs font-mono font-bold text-emerald-700" placeholder="0.000">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Tax / VAT Rate</label>
                            <select wire:model="tax_rate_id" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs">
                                <option value="">No Tax / Exempt</option>
                                @foreach($taxes as $t)
                                    <option value="{{ $t->tax_rate_id }}">{{ $t->tax_code }} - {{ $t->tax_name }} ({{ $t->tax_rate }}%)</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Row 8: Pack Size & Reorder Level -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Pack Size</label>
                            <input type="text" wire:model.blur="pack_size" placeholder="e.g. 12x750ml" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Reorder Level</label>
                            <input type="number" step="0.01" wire:model.blur="reorder_level" class="w-full rounded-xl border border-slate-200 py-2 px-3 text-xs font-mono" placeholder="0.00">
                        </div>
                    </div>

                    <!-- Checkboxes -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-3 border-t border-slate-100 text-xs">
                        <label class="flex items-center space-x-2">
                            <input type="checkbox" wire:model="is_stock_item" class="rounded border-slate-300 text-rmsc-red">
                            <span class="font-medium text-slate-700">Stock Item</span>
                        </label>
                        <label class="flex items-center space-x-2">
                            <input type="checkbox" wire:model="has_expiry" class="rounded border-slate-300 text-rmsc-red">
                            <span class="font-medium text-slate-700">Has Expiry</span>
                        </label>
                        <label class="flex items-center space-x-2">
                            <input type="checkbox" wire:model="is_duty_free_eligible" class="rounded border-slate-300 text-rmsc-red">
                            <span class="font-medium text-slate-700">Duty Free Eligible</span>
                        </label>
                        <label class="flex items-center space-x-2">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-rmsc-red">
                            <span class="font-medium text-slate-700">Active</span>
                        </label>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" @click="open = false; $wire.set('showModal', false)" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">Save Product</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Item Delete Confirmation Modal -->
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
                        <button type="button" @click="$wire.set('showItemDeleteModal', false)" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition cursor-pointer">Cancel</button>
                        <button type="button" wire:click="executeDeleteItem" class="px-5 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">Delete {{ $itemToDeleteType }}</button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- Bulk Import Modal Component -->
    <x-bulk-import-modal masterLabel="Products" />
</div>
