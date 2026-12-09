<div x-data="{ open: @entangle('showModal') }" class="space-y-6">
    <!-- Single Row Header Banner (Title, Search, Filters & Action Button) -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <!-- Title & Subtitle -->
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Currency Master</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Configure active trading currencies, decimal precision, and base reporting currency</p>
        </div>

        <!-- Controls Group (Search, Filters, Button) -->
        <div class="flex items-center gap-2 shrink-0 flex-wrap">
            <!-- Search by Code or Name -->
            <div class="relative w-48">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search code or name..."
                       style="padding-left: 2.5rem !important;"
                       class="w-48 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                @if($search)
                    <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                @endif
            </div>

            <!-- Type Filter -->
            <select wire:model.live="type_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Types</option>
                <option value="base">Base</option>
                <option value="foreign">Foreign</option>
            </select>

            <!-- Status Filter -->
            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Status</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>

            <!-- Clear Filters Button -->
            @if($search || $type_filter !== '' || $status_filter !== '')
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Clear</span>
                </button>
            @endif

            <!-- Add Currency Button -->
            @can('create', App\Models\Currency::class)
                <button wire:click="openCreateModal"
                        @click="open = true"
                        type="button"
                        class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 shrink-0 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Add Currency</span>
                </button>
            @endcan
        </div>
    </div>

    <!-- Currencies Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Code</th>
                        <th class="py-3 px-4">Currency Name</th>
                        <th class="py-3 px-4">Symbol</th>
                        <th class="py-3 px-4 text-center">Decimals</th>
                        <th class="py-3 px-4 text-center">Type</th>
                        <th class="py-3 px-4">Latest Active Rate</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs text-slate-700 font-medium">
                    @forelse($currencies as $c)
                        @php
                            $latest = $latestRates->get($c->currency_code);
                            $inUse = isset($inUseMap[$c->currency_code]);
                            $statusClasses = $c->is_active
                                ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                : 'bg-slate-100 text-slate-600 border border-slate-200';
                        @endphp
                        <tr wire:key="currency-{{ $c->currency_code }}" class="hover:bg-slate-50/60 transition">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-md font-mono text-[11px] font-bold bg-slate-100 text-slate-800 border border-slate-200">
                                    {{ $c->currency_code }}
                                </span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-semibold text-slate-900">
                                {{ $c->currency_name }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono font-bold text-slate-700">
                                {{ $c->symbol }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap text-center font-mono text-slate-700">
                                {{ $c->decimal_places }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap text-center">
                                @if($c->is_base)
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-indigo-50 text-indigo-700 border border-indigo-200">
                                        BASE
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-slate-100 text-slate-700 border border-slate-200">
                                        FOREIGN
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                @if($c->is_base)
                                    <span class="font-mono font-semibold text-slate-500">1.000000</span>
                                    <span class="text-[11px] text-slate-400 ml-1">(Base)</span>
                                @elseif($latest)
                                    <span class="font-mono font-bold text-slate-900">{{ number_format((float) $latest->rate_to_base, 6) }}</span>
                                    <span class="text-[11px] text-slate-400 ml-1.5">{{ $latest->rate_date?->format('d M Y') }}</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                @if($c->is_base)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusClasses }}" title="Base currency is always active">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Active
                                    </span>
                                @else
                                    @can('update', $c)
                                        <button type="button"
                                                wire:click="confirmToggleStatus('{{ $c->currency_code }}')"
                                                title="Click to toggle status"
                                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold cursor-pointer {{ $statusClasses }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ $c->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                            {{ $c->is_active ? 'Active' : 'Inactive' }}
                                        </button>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusClasses }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ $c->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                            {{ $c->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    @endcan
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end space-x-1">
                                    @can('update', $c)
                                        <button type="button"
                                                wire:click="openEditModal('{{ $c->currency_code }}')"
                                                @click="open = true"
                                                class="p-1.5 text-slate-500 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition cursor-pointer"
                                                title="Edit Currency">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                    @endcan
                                    @can('delete', $c)
                                        <button type="button"
                                                wire:click="confirmDelete('{{ $c->currency_code }}')"
                                                class="p-1.5 {{ ($c->is_base || $inUse) ? 'text-slate-300 hover:text-slate-500' : 'text-slate-400 hover:text-red-600 hover:bg-red-50' }} rounded-lg transition cursor-pointer"
                                                title="{{ $c->is_base ? 'Base currency cannot be deleted' : ($inUse ? 'In-use currency cannot be deleted' : 'Delete Currency') }}">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-10 text-center text-slate-400">No currencies found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($currencies->hasPages())
            <div class="p-4 border-t border-slate-200/80">
                {{ $currencies->links() }}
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
            <div
                 class="bg-white rounded-2xl max-w-lg w-full mx-auto shadow-2xl border border-slate-200 transform transition-all relative">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between rounded-t-2xl">
                    <div class="flex items-center gap-2">
                        <h3 class="font-bold text-slate-900 text-base">{{ $isEdit ? 'Edit Currency' : 'Add Currency' }}</h3>
                        @if($isEdit && $editingIsBase)
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-indigo-50 text-indigo-700 border border-indigo-200">
                                BASE
                            </span>
                        @endif
                    </div>
                    <button type="button" @click="open = false; $wire.closeModal()" class="text-slate-400 hover:text-slate-600 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="save" class="p-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Currency Code *</label>
                            <input type="text"
                                   maxlength="3"
                                   wire:model.blur="currency_code"
                                   x-on:input="$el.value = $el.value.toUpperCase()"
                                   {{ ($isEdit && ($editingIsBase || $editingIsInUse)) ? 'readonly' : '' }}
                                   placeholder="e.g. AED"
                                   class="w-full rounded-xl border border-slate-200 text-sm font-mono font-bold uppercase {{ ($isEdit && ($editingIsBase || $editingIsInUse)) ? 'bg-slate-100/90 text-slate-500 cursor-not-allowed focus:ring-0 focus:border-slate-200' : 'focus:border-rmsc-red focus:ring-rmsc-red text-slate-900' }}">
                            @if($isEdit && ($editingIsBase || $editingIsInUse))
                                <p class="text-[10px] text-slate-400 mt-1">Code locked while in use.</p>
                            @endif
                            @error('currency_code') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Currency Name *</label>
                            <input type="text"
                                   wire:model="currency_name"
                                   placeholder="e.g. UAE Dirham"
                                   class="w-full rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-sm font-semibold text-slate-900">
                            @error('currency_name') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Symbol *</label>
                            <input type="text"
                                   wire:model="symbol"
                                   placeholder="e.g. د.إ or AED"
                                   class="w-full rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-sm font-mono font-bold text-slate-900">
                            @error('symbol') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Decimal Places *</label>
                            <input type="number"
                                   min="0"
                                   max="4"
                                   step="1"
                                   wire:model="decimal_places"
                                   {{ ($isEdit && $editingIsInUse) ? 'readonly' : '' }}
                                   class="w-full rounded-xl border border-slate-200 text-sm font-mono font-bold {{ ($isEdit && $editingIsInUse) ? 'bg-slate-100/90 text-slate-500 cursor-not-allowed focus:ring-0 focus:border-slate-200' : 'focus:border-rmsc-red focus:ring-rmsc-red text-slate-900' }}">
                            @if($isEdit && $editingIsInUse)
                                <p class="text-[10px] text-slate-400 mt-1">Decimals locked while in use.</p>
                            @endif
                            @error('decimal_places') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="pt-2 flex items-center justify-between">
                        <div>
                            @if($isEdit && $editingIsBase)
                                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    Active (Base currency cannot be deactivated)
                                </span>
                            @else
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                                    <span class="ml-2 text-xs font-semibold text-slate-700">Active Status</span>
                                </label>
                            @endif
                        </div>

                        <span class="text-[11px] text-slate-400">
                            Type: <strong>{{ ($isEdit && $editingIsBase) ? 'BASE' : 'FOREIGN' }}</strong> (read-only)
                        </span>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" @click="open = false; $wire.closeModal()" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-md transition cursor-pointer">
                            {{ $isEdit ? 'Update Currency' : 'Save Currency' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Delete Confirmation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showDeleteModal"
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
                    <div class="w-12 h-12 rounded-full bg-red-100 text-red-600 flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">Delete Currency?</h3>
                    <p class="text-xs text-slate-500 mb-6">Are you sure you want to delete <span class="font-semibold text-slate-800 font-mono">{{ $currencyToDeleteLabel }}</span>? This action cannot be undone.</p>

                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="$wire.set('showDeleteModal', false)" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition cursor-pointer">Cancel</button>
                        <button type="button" wire:click="executeDelete" class="px-5 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold text-xs rounded-xl shadow-md transition cursor-pointer">Delete Currency</button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- Status Change Confirmation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showToggleStatusModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
                 style="max-width: 400px;"
                 role="alertdialog" aria-modal="true">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-4 {{ $currencyToToggleNextActive ? 'bg-emerald-100 text-emerald-600' : 'bg-amber-100 text-amber-600' }}">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">{{ $currencyToToggleNextActive ? 'Activate Currency?' : 'Deactivate Currency?' }}</h3>
                    <p class="text-xs text-slate-500 mb-6">Are you sure you want to {{ $currencyToToggleNextActive ? 'activate' : 'deactivate' }} <span class="font-semibold text-slate-800 font-mono">{{ $currencyToToggleLabel }}</span>?</p>

                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" wire:click="closeToggleStatusModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition cursor-pointer">Cancel</button>
                        <button type="button" wire:click="executeToggleStatus" class="px-5 py-2 text-white font-semibold text-xs rounded-xl shadow-md transition cursor-pointer {{ $currencyToToggleNextActive ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-amber-600 hover:bg-amber-700' }}">
                            {{ $currencyToToggleNextActive ? 'Activate' : 'Deactivate' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
