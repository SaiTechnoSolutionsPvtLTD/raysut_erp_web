<div x-data="{ open: @entangle('showModal') }" class="space-y-6">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Promotions Master</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Retail POS promotional rules, discounts, BOGO, bundles, and branch validity</p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <!-- Search Bar -->
            <div class="relative w-56">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search code, name..." style="padding-left: 2.5rem !important;" class="w-56 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                @if($search)
                    <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                @endif
            </div>

            <!-- Type Filter -->
            <select wire:model.live="type_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Types</option>
                @foreach($promotionTypes as $typeKey => $typeInfo)
                    <option value="{{ $typeKey }}">{{ $typeInfo['short'] ?? $typeInfo['name'] }}</option>
                @endforeach
            </select>

            <!-- Status Filter -->
            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Status</option>
                <option value="Active now">Active now</option>
                <option value="Scheduled">Scheduled</option>
                <option value="Expired">Expired</option>
                <option value="Inactive">Inactive</option>
            </select>

            <!-- Clear Filters Button -->
            @if($search || $status_filter !== '' || $type_filter !== '')
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Clear</span>
                </button>
            @endif

            <!-- Add Promotion Button -->
            @can('create', App\Models\Promotion::class)
            <button wire:click="openCreateModal" @click="open = true" type="button" class="h-9 px-3 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 shrink-0 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Add Promotion</span>
            </button>
            @endcan
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider">
                    <tr>
                        <th class="px-5 py-3.5">Code</th>
                        <th class="px-5 py-3.5">Name</th>
                        <th class="px-5 py-3.5">Type</th>
                        <th class="px-5 py-3.5">Rule Summary</th>
                        <th class="px-5 py-3.5">Validity</th>
                        <th class="px-5 py-3.5 text-center">Priority</th>
                        <th class="px-5 py-3.5 text-center">Status</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($promotions as $promo)
                        <tr class="hover:bg-slate-50/60 transition">
                            <!-- Code -->
                            <td class="px-5 py-3 font-mono font-bold text-slate-900 whitespace-nowrap">
                                {{ $promo->promo_code }}
                            </td>

                            <!-- Name & Description -->
                            <td class="px-5 py-3 min-w-[180px]">
                                <div class="font-semibold text-slate-900">{{ $promo->promo_name }}</div>
                                @if($promo->description)
                                    <div class="text-[11px] text-slate-500 truncate max-w-xs">{{ $promo->description }}</div>
                                @endif
                            </td>

                            <!-- Type Badge -->
                            <td class="px-5 py-3 whitespace-nowrap">
                                @php
                                    $typeBadge = $promotionTypes[$promo->promo_type] ?? [
                                        'badge' => 'bg-slate-50 text-slate-700 border-slate-200',
                                        'short' => $promo->promo_type,
                                    ];
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $typeBadge['badge'] }}">
                                    {{ $typeBadge['short'] }}
                                </span>
                            </td>

                            <!-- Rule Summary -->
                            <td class="px-5 py-3 text-slate-700 font-medium max-w-sm">
                                <span class="inline-block bg-slate-100/80 px-2 py-1 rounded text-slate-800 text-[11px] border border-slate-200/50">
                                    {{ $promo->rule_summary }}
                                </span>
                            </td>

                            <!-- Validity -->
                            <td class="px-5 py-3 whitespace-nowrap font-mono text-[11px] text-slate-600">
                                <div>{{ $promo->starts_on ? $promo->starts_on->format('d-M-Y') : '—' }}</div>
                                <div class="text-[10px] text-slate-400">to {{ $promo->ends_on ? $promo->ends_on->format('d-M-Y') : 'No expiry' }}</div>
                            </td>

                            <!-- Priority -->
                            <td class="px-5 py-3 text-center font-mono font-bold text-slate-700 whitespace-nowrap">
                                {{ $promo->priority }}
                            </td>

                            <!-- Computed Status -->
                            <td class="px-5 py-3 text-center whitespace-nowrap">
                                @php
                                    $st = $promo->computed_status;
                                    $badge = match($st) {
                                        'Active now' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'Scheduled'  => 'bg-blue-50 text-blue-700 border-blue-200',
                                        'Expired'    => 'bg-amber-50 text-amber-700 border-amber-200',
                                        default      => 'bg-slate-100 text-slate-600 border-slate-200',
                                    };
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $badge }}">
                                    {{ $st }}
                                </span>
                            </td>

                            <!-- Actions -->
                            <td class="px-5 py-3 text-right whitespace-nowrap space-x-1.5">
                                @can('update', $promo)
                                    <button wire:click="toggleActive({{ $promo->promotion_id }})"
                                            type="button"
                                            class="p-1 rounded-lg {{ $promo->is_active ? 'text-emerald-600 hover:bg-emerald-50' : 'text-slate-400 hover:bg-slate-100' }} transition cursor-pointer"
                                            title="{{ $promo->is_active ? 'Deactivate Promotion' : 'Activate Promotion' }}">
                                        @if($promo->is_active)
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        @else
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        @endif
                                    </button>

                                    <button wire:click="editPromotion({{ $promo->promotion_id }})"
                                            type="button"
                                            class="p-1 rounded-lg text-slate-500 hover:text-rmsc-red hover:bg-slate-100 transition cursor-pointer"
                                            title="Edit Promotion">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </button>
                                @endcan

                                @can('delete', $promo)
                                    <button wire:click="confirmDelete({{ $promo->promotion_id }})"
                                            type="button"
                                            class="p-1 rounded-lg text-slate-400 hover:text-red-600 hover:bg-red-50 transition cursor-pointer"
                                            title="Delete Promotion">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-8 text-center text-xs text-slate-400">
                                No promotions found matching the criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($promotions->hasPages())
            <div class="px-5 py-3 border-t border-slate-200">
                {{ $promotions->links() }}
            </div>
        @endif
    </div>

    <!-- Create / Edit Modal
         FIX: teleported to <body> with a very high z-index so the sidebar and top bar
         can no longer paint over the backdrop. -->
    <template x-teleport="body">
    <div x-show="$wire.showModal"
         x-effect="document.body.style.overflow = $wire.showModal ? 'hidden' : ''"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="$wire.showModal && $wire.closeModal()"
         class="flex items-center justify-center bg-slate-900/60 backdrop-blur-xs fixed inset-0 p-4 sm:p-6 overflow-y-auto"
         style="display: none; z-index: 9999;"
         role="dialog"
         aria-modal="true">

            <!-- Modal shell: centered, fixed max size -->
            <div @click.away="$wire.closeModal()"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200"
                 style="display: flex; flex-direction: column; width: 100%; max-width: 56rem; max-height: 90vh; margin: auto; overflow: hidden;">

                <!-- Modal Header (pinned) -->
                <div class="px-6 py-3 border-b border-slate-200/80 bg-slate-50/70"
                     style="flex: 0 0 auto; min-height: 4.5rem; display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <h3 class="font-heading font-bold text-lg text-slate-900 leading-tight">
                            {{ $isEdit ? 'Edit Promotion' : 'Create Promotion' }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Configure promotion rules, discounts, and eligibility</p>
                    </div>
                    <button type="button" @click="$wire.closeModal()" class="text-slate-400 hover:text-slate-600 p-2 rounded-lg hover:bg-slate-100 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Form -->
                <form wire:submit="savePromotion" class="text-sm"
                      style="display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0;">

                    <!-- Scrollable Body -->
                    <div class="px-6 py-5 space-y-5"
                         style="flex: 1 1 auto; min-height: 0; overflow-y: auto;">

                        <!-- General Details -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Promo Code *</label>
                                <input type="text" wire:model="promo_code" readonly class="w-full h-10 rounded-xl border border-slate-200 bg-slate-100/90 text-slate-600 font-mono text-sm cursor-not-allowed shadow-2xs focus:ring-0 focus:border-slate-200" placeholder="Auto-generated (e.g. PROMO-0001)">
                                <p class="text-[11px] text-slate-400 mt-1 flex items-center">
                                    <svg class="w-3.5 h-3.5 mr-1 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                    <span>System Auto-Generated Code (Read-Only)</span>
                                </p>
                                @error('promo_code') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Promotion Name *</label>
                                <input type="text" wire:model="promo_name" class="w-full h-10 rounded-xl border border-slate-200 font-semibold text-sm text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red" placeholder="e.g. Buy 6 Heineken 330ml, get 1 free">
                                @error('promo_name') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <!-- Type Selection -->
                        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Promotion Type *</label>
                                    <select wire:model.live="promo_type" class="w-full h-10 rounded-xl border border-slate-200 font-semibold text-sm text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red bg-white cursor-pointer">
                                        @foreach($promotionTypes as $typeKey => $typeInfo)
                                            <option value="{{ $typeKey }}">{{ $typeInfo['name'] }}</option>
                                        @endforeach
                                        <option value="ADD_NEW">+ Add New Promotion Type...</option>
                                    </select>
                                    @error('promo_type') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror

                                    @if($isCustomType)
                                        <div class="mt-2" wire:key="custom-promo-type-input">
                                            <input type="text" wire:model="custom_promo_type" placeholder="Enter new promotion type (e.g. FLASH_SALE, CLEARANCE)" class="w-full h-10 rounded-xl border border-slate-200 px-3 text-xs uppercase focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red font-medium bg-white">
                                            @error('custom_promo_type') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                    @endif
                                </div>

                                <div wire:key="discount-inputs-for-{{ $promo_type }}">
                                    @if($promo_type === 'PERCENT_OFF')
                                        <div>
                                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Discount Percentage (%) *</label>
                                            <div class="relative">
                                                <input type="number" step="0.01" min="0.01" max="100" wire:model="discount_value" class="w-full h-10 rounded-xl border border-slate-200 font-mono font-bold text-sm text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red bg-white pr-8" placeholder="10.00">
                                                <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 font-bold">%</span>
                                            </div>
                                            @error('discount_value') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                    @elseif($promo_type === 'AMOUNT_OFF')
                                        <div>
                                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Discount Amount (OMR) *</label>
                                            <div class="relative">
                                                <input type="number" step="0.001" min="0.001" wire:model="discount_value" class="w-full h-10 rounded-xl border border-slate-200 font-mono font-bold text-sm text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red bg-white pr-14" placeholder="1.500">
                                                <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 font-bold">OMR</span>
                                            </div>
                                            @error('discount_value') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                    @elseif($promo_type === 'BUNDLE_PRICE')
                                        <div>
                                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Bundle Set Price (OMR) *</label>
                                            <div class="relative">
                                                <input type="number" step="0.001" min="0.001" wire:model="bundle_price" class="w-full h-10 rounded-xl border border-slate-200 font-mono font-bold text-sm text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red bg-white pr-14" placeholder="25.000">
                                                <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 font-bold">OMR</span>
                                            </div>
                                            @error('bundle_price') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                    @elseif($isCustomType || !in_array($promo_type, ['BUY_X_GET_Y']))
                                        <div>
                                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Discount Value (Optional)</label>
                                            <div class="relative">
                                                <input type="number" step="0.001" min="0.001" wire:model="discount_value" class="w-full h-10 rounded-xl border border-slate-200 font-mono font-bold text-sm text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red bg-white pr-14" placeholder="0.000">
                                                <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 font-bold">OMR</span>
                                            </div>
                                            @error('discount_value') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                    @endif
                                </div>
                            </div>

                            @if(in_array($promo_type, ['PERCENT_OFF', 'AMOUNT_OFF']) || $isCustomType || !in_array($promo_type, ['BUY_X_GET_Y', 'BUNDLE_PRICE']))
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-3 border-t border-slate-200/80" wire:key="promo-min-qty-{{ $promo_type }}">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Min. Qualifying Quantity</label>
                                        <input type="number" step="1" min="1" wire:model="min_quantity" class="w-full h-10 rounded-xl border border-slate-200 font-mono text-sm text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red bg-white" placeholder="1">
                                        <p class="text-[11px] text-slate-400 mt-1">Minimum units customer must buy to qualify.</p>
                                        @error('min_quantity') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="flex items-center sm:pt-6">
                                        <label class="inline-flex items-center cursor-pointer">
                                            <input type="checkbox" wire:model="repeatable" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                                            <span class="ml-2 font-medium text-slate-700">Repeatable on multiples</span>
                                        </label>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <!-- 1. TARGET Items (PERCENT_OFF & AMOUNT_OFF & Custom) -->
                        @if(in_array($promo_type, ['PERCENT_OFF', 'AMOUNT_OFF']) || $isCustomType || !in_array($promo_type, ['BUY_X_GET_Y', 'BUNDLE_PRICE']))
                            <div class="border border-slate-200 rounded-xl p-4 space-y-3" wire:key="promo-target-items-section">
                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <h4 class="font-bold text-slate-900">Qualifying Targets</h4>
                                        <p class="text-xs text-slate-500">Specify products, categories, or brands (leave empty to apply to all products).</p>
                                    </div>
                                    <button type="button" wire:click="addTargetItem" class="shrink-0 px-3 py-1.5 text-xs font-semibold text-rmsc-red hover:bg-red-50 border border-rmsc-red/30 rounded-lg transition cursor-pointer">
                                        + Add Target Rule
                                    </button>
                                </div>

                                @if(count($target_items) > 0)
                                    <div class="space-y-2">
                                        @foreach($target_items as $tIdx => $tItem)
                                            <div class="flex items-center gap-2 p-2 rounded-lg bg-slate-50 border border-slate-200" wire:key="target-{{ $tIdx }}">
                                                <select wire:model.live="target_items.{{ $tIdx }}.target_type" class="h-10 w-32 shrink-0 rounded-lg border border-slate-200 text-sm font-semibold text-slate-700 bg-white">
                                                    <option value="PRODUCT">Product</option>
                                                    <option value="CATEGORY">Category</option>
                                                    <option value="BRAND">Brand</option>
                                                </select>

                                                <div class="flex-1 min-w-0">
                                                    @if(($tItem['target_type'] ?? 'PRODUCT') === 'PRODUCT')
                                                        <x-searchable-select wire:model="target_items.{{ $tIdx }}.product_id" :options="$productOptions" placeholder="Select Product..." class="w-full h-10" />
                                                    @elseif(($tItem['target_type'] ?? '') === 'CATEGORY')
                                                        <select wire:model="target_items.{{ $tIdx }}.category_id" class="w-full h-10 rounded-lg border border-slate-200 text-sm font-medium text-slate-800 bg-white">
                                                            <option value="">Select Category...</option>
                                                            @foreach($categories as $cat)
                                                                <option value="{{ $cat->category_id }}">{{ $cat->category_name }}</option>
                                                            @endforeach
                                                        </select>
                                                    @elseif(($tItem['target_type'] ?? '') === 'BRAND')
                                                        <select wire:model="target_items.{{ $tIdx }}.brand_id" class="w-full h-10 rounded-lg border border-slate-200 text-sm font-medium text-slate-800 bg-white">
                                                            <option value="">Select Brand...</option>
                                                            @foreach($brands as $b)
                                                                <option value="{{ $b->brand_id }}">{{ $b->brand_name }}</option>
                                                            @endforeach
                                                        </select>
                                                    @endif
                                                </div>

                                                <button type="button" wire:click="removeTargetItem({{ $tIdx }})" class="shrink-0 p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded transition cursor-pointer" title="Remove">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif

                        <!-- 2. BUY_X_GET_Y Items Editor -->
                        @if($promo_type === 'BUY_X_GET_Y')
                            <div class="space-y-4" wire:key="promo-bogo-items-section">
                                <!-- Buy Conditions -->
                                <div class="border border-purple-200 bg-purple-50/20 rounded-xl p-4 space-y-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <div>
                                            <h4 class="font-bold text-slate-900">1. Customer Buys (BUY X) *</h4>
                                            <p class="text-xs text-slate-500">Products or category required to trigger the free reward.</p>
                                        </div>
                                        <button type="button" wire:click="addBuyItem" class="shrink-0 px-3 py-1.5 text-xs font-semibold text-purple-700 hover:bg-purple-100 border border-purple-300 rounded-lg transition cursor-pointer">
                                            + Add Buy Item
                                        </button>
                                    </div>

                                    @error('buy_items') <span class="text-xs text-rmsc-red block">{{ $message }}</span> @enderror

                                    <div class="space-y-2">
                                        @foreach($buy_items as $bIdx => $bItem)
                                            <div class="flex items-center gap-2 p-2 rounded-lg bg-white border border-purple-200" wire:key="buy-{{ $bIdx }}">
                                                <select wire:model.live="buy_items.{{ $bIdx }}.buy_type" class="h-10 w-32 shrink-0 rounded-lg border border-slate-200 text-sm font-semibold text-slate-700 bg-slate-50">
                                                    <option value="PRODUCT">Product</option>
                                                    <option value="CATEGORY">Category</option>
                                                </select>

                                                <div class="flex-1 min-w-0">
                                                    @if(($bItem['buy_type'] ?? 'PRODUCT') === 'PRODUCT')
                                                        <x-searchable-select wire:model="buy_items.{{ $bIdx }}.product_id" :options="$productOptions" placeholder="Select Qualifying Product..." class="w-full h-10" />
                                                    @else
                                                        <select wire:model="buy_items.{{ $bIdx }}.category_id" class="w-full h-10 rounded-lg border border-slate-200 text-sm font-medium text-slate-800 bg-white">
                                                            <option value="">Select Category...</option>
                                                            @foreach($categories as $cat)
                                                                <option value="{{ $cat->category_id }}">{{ $cat->category_name }}</option>
                                                            @endforeach
                                                        </select>
                                                    @endif
                                                </div>

                                                <div class="w-24 shrink-0">
                                                    <input type="number" step="1" min="1" wire:model="buy_items.{{ $bIdx }}.quantity" class="w-full h-10 rounded-lg border border-slate-200 font-mono text-center text-sm" placeholder="Qty X">
                                                </div>

                                                <button type="button" wire:click="removeBuyItem({{ $bIdx }})" class="shrink-0 p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded transition cursor-pointer" title="Remove">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>

                                <!-- Get Conditions -->
                                <div class="border border-emerald-200 bg-emerald-50/20 rounded-xl p-4 space-y-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <div>
                                            <h4 class="font-bold text-slate-900">2. Customer Gets Free (GET Y) *</h4>
                                            <p class="text-xs text-slate-500">Specific product granted free of charge.</p>
                                        </div>
                                        <button type="button" wire:click="addGetItem" class="shrink-0 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 border border-emerald-300 rounded-lg transition cursor-pointer">
                                            + Add Free Item
                                        </button>
                                    </div>

                                    @error('get_items') <span class="text-xs text-rmsc-red block">{{ $message }}</span> @enderror

                                    <div class="space-y-2">
                                        @foreach($get_items as $gIdx => $gItem)
                                            <div class="flex items-center gap-2 p-2 rounded-lg bg-white border border-emerald-200" wire:key="get-{{ $gIdx }}">
                                                <div class="flex-1 min-w-0">
                                                    <x-searchable-select wire:model="get_items.{{ $gIdx }}.product_id" :options="$productOptions" placeholder="Select Free Product..." class="w-full h-10" />
                                                </div>

                                                <div class="w-24 shrink-0">
                                                    <input type="number" step="1" min="1" wire:model="get_items.{{ $gIdx }}.quantity" class="w-full h-10 rounded-lg border border-slate-200 font-mono text-center text-sm" placeholder="Qty Y">
                                                </div>

                                                <button type="button" wire:click="removeGetItem({{ $gIdx }})" class="shrink-0 p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded transition cursor-pointer" title="Remove">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>

                                    <div class="pt-2">
                                        <label class="inline-flex items-center cursor-pointer">
                                            <input type="checkbox" wire:model="repeatable" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                                            <span class="ml-2 font-medium text-slate-700">Repeatable (each multiple of X earns Y free)</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <!-- 3. BUNDLE_PRICE Items Editor -->
                        @if($promo_type === 'BUNDLE_PRICE')
                            <div class="border border-amber-200 bg-amber-50/20 rounded-xl p-4 space-y-3" wire:key="promo-bundle-items-section">
                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <h4 class="font-bold text-slate-900">Bundle Package Items *</h4>
                                        <p class="text-xs text-slate-500">Products that together form the discounted bundle package.</p>
                                    </div>
                                    <button type="button" wire:click="addBundleItem" class="shrink-0 px-3 py-1.5 text-xs font-semibold text-amber-700 hover:bg-amber-100 border border-amber-300 rounded-lg transition cursor-pointer">
                                        + Add Bundle Item
                                    </button>
                                </div>

                                @error('bundle_items') <span class="text-xs text-rmsc-red block">{{ $message }}</span> @enderror

                                <div class="space-y-2">
                                    @foreach($bundle_items as $bdIdx => $bdItem)
                                        <div class="flex items-center gap-2 p-2 rounded-lg bg-white border border-amber-200" wire:key="bundle-{{ $bdIdx }}">
                                            <div class="flex-1 min-w-0">
                                                <x-searchable-select wire:model="bundle_items.{{ $bdIdx }}.product_id" :options="$productOptions" placeholder="Select Bundle Item..." class="w-full h-10" />
                                            </div>

                                            <div class="w-24 shrink-0">
                                                <input type="number" step="1" min="1" wire:model="bundle_items.{{ $bdIdx }}.quantity" class="w-full h-10 rounded-lg border border-slate-200 font-mono text-center text-sm" placeholder="Qty">
                                            </div>

                                            <button type="button" wire:click="removeBundleItem({{ $bdIdx }})" class="shrink-0 p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded transition cursor-pointer" title="Remove">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <!-- Validity & Priority -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-4 border-t border-slate-100">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Starts On *</label>
                                <input type="date" wire:model="starts_on" class="w-full h-10 rounded-xl border border-slate-200 text-sm font-semibold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                                @error('starts_on') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Ends On (Optional)</label>
                                <input type="date" wire:model="ends_on" class="w-full h-10 rounded-xl border border-slate-200 text-sm font-semibold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                                <p class="text-[11px] text-slate-400 mt-1">Leave blank for indefinite validity.</p>
                                @error('ends_on') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Priority</label>
                                <input type="number" min="0" wire:model="priority" class="w-full h-10 rounded-xl border border-slate-200 font-mono text-sm text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red" placeholder="100">
                                <p class="text-[11px] text-slate-400 mt-1">Higher number wins conflicts.</p>
                                @error('priority') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <!-- Applicable Branches -->
                        <div class="pt-4 border-t border-slate-100">
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-2">
                                Applicable Branches (Leave blank for all branches)
                            </label>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 bg-slate-50 p-3 rounded-xl border border-slate-200"
                                 style="max-height: 10rem; overflow-y: auto;">
                                @foreach($branches as $b)
                                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                                        <input type="checkbox" value="{{ $b->branch_id }}" wire:model="selected_branches" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                                        <span class="truncate">{{ $b->branch_code }} - {{ $b->branch_name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <!-- Stackable & Active Toggles -->
                        <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-4">
                            <label class="inline-flex items-center cursor-pointer">
                                <input type="checkbox" wire:model="is_stackable" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                                <span class="ml-2 font-medium text-slate-700">Allow stacking with other promotions</span>
                            </label>

                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" wire:model="is_active" class="sr-only peer">
                                <div class="w-10 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-4 peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-600"></div>
                                <span class="ml-2 font-medium text-slate-700">{{ $is_active ? 'Active' : 'Inactive' }}</span>
                            </label>
                        </div>

                        <!-- Description -->
                        <div class="pt-4 border-t border-slate-100">
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Description / Campaign Notes</label>
                            <textarea wire:model="description" rows="3" class="w-full rounded-xl border border-slate-200 text-sm text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red resize-none" placeholder="Internal notes about the campaign or conditions..."></textarea>
                        </div>
                    </div>

                    <!-- Modal Actions (pinned) -->
                    <div class="px-6 py-4 border-t border-slate-200 bg-slate-50/70 flex items-center justify-end gap-2"
                         style="flex: 0 0 auto;">
                        <button type="button" @click="$wire.closeModal()" class="h-10 px-5 text-sm font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="savePromotion" class="h-10 px-5 text-sm font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer disabled:opacity-60">
                            <svg wire:loading wire:target="savePromotion" class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <span>{{ $isEdit ? 'Update Promotion' : 'Save Promotion' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Delete Confirmation Modal (Standard 400px)
         FIX: teleported to <body> with a very high z-index, same as the create/edit modal. -->
    <template x-teleport="body">
    <div x-show="$wire.showDeleteModal"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         class="fixed inset-0 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
         style="display: none; z-index: 9999;"
         role="dialog"
         aria-modal="true">
        <div @click.away="$wire.set('showDeleteModal', false)"
             class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
             style="max-width: 400px;">
            <div class="p-6 text-center">
                <div class="w-12 h-12 rounded-full bg-red-100 text-rmsc-red mx-auto flex items-center justify-center mb-4">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <h3 class="text-base font-bold text-slate-900 mb-1">Confirm Deletion</h3>
                <p class="text-xs text-slate-500 mb-4">
                    Are you sure you want to delete promotion <span class="font-semibold text-slate-800">{{ $itemToDeleteCode }}</span>? This action cannot be undone.
                </p>
                <div class="flex items-center justify-center space-x-2">
                    <button type="button" wire:click="$set('showDeleteModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="button" wire:click="executeDeleteItem" class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl shadow-xs transition cursor-pointer">
                        Yes, Delete
                    </button>
                </div>
            </div>
        </div>
    </div>
    </template>
</div>