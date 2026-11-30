<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-4 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Category Channel Settings</h1>
            <p class="text-xs text-slate-500 mt-0.5">Control product category eligibility across Grocery{{ config('ecommerce.enabled', false) ? ' and Online (E-Commerce)' : '' }} sales channels</p>
        </div>

        <div class="flex items-center gap-3">
            <!-- Search -->
            <div class="relative w-64">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search categories..." style="padding-left: 2.25rem !important;" class="w-full h-9 !pl-9 pr-4 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red text-xs font-medium text-slate-800 transition">
            </div>
        </div>
    </div>

    <!-- Categories Channel Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/75 text-slate-500 font-semibold uppercase tracking-wider text-[11px]">
                        <th class="px-5 py-3">Category Code</th>
                        <th class="px-5 py-3">Category Name</th>
                        <th class="px-5 py-3">Parent Category</th>
                        <th class="px-5 py-3 text-center">Grocery Channel</th>
                        @if(config('ecommerce.enabled', false))
                            <th class="px-5 py-3 text-center">Online (E-Commerce)</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($categories as $cat)
                        @php
                            $groceryInherited = (! $cat->grocery_allowed) && ($cat->parent?->isGroceryAllowed() ?? false);
                            $ecommerceInherited = (! $cat->ecommerce_allowed) && ($cat->parent?->isEcommerceAllowed() ?? false);
                        @endphp
                        <tr wire:key="cat-channel-{{ $cat->category_id }}" class="hover:bg-slate-50/60 transition">
                            <td class="px-5 py-3 font-mono font-bold text-slate-800">{{ $cat->category_code ?: ('CAT-' . $cat->category_id) }}</td>
                            <td class="px-5 py-3">
                                <div class="font-semibold text-slate-900">{{ $cat->category_name }}</div>
                            </td>
                            <td class="px-5 py-3 text-slate-600">
                                @if($cat->parent)
                                    <span class="inline-flex items-center gap-1 font-medium text-slate-700">
                                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                                        {{ $cat->parent->category_name }}
                                    </span>
                                @else
                                    <span class="text-slate-400 italic">None (Root Category)</span>
                                @endif
                            </td>
                            <!-- Grocery Toggle -->
                            <td class="px-5 py-3 text-center">
                                <div class="inline-flex items-center gap-2">
                                    <button type="button" wire:click="toggleGrocery({{ $cat->category_id }})" class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-hidden {{ $cat->grocery_allowed ? 'bg-emerald-600' : 'bg-slate-200' }}" role="switch" aria-checked="{{ $cat->grocery_allowed ? 'true' : 'false' }}">
                                        <span class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow-sm ring-0 transition duration-200 ease-in-out {{ $cat->grocery_allowed ? 'translate-x-4' : 'translate-x-0' }}"></span>
                                    </button>
                                    @if($cat->grocery_allowed)
                                        <span class="text-[11px] font-bold text-emerald-700">Allowed</span>
                                    @elseif($groceryInherited)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-200" title="Inherited from parent category: {{ $cat->parent->category_name }}">
                                             Inherited
                                        </span>
                                    @else
                                        <span class="text-[11px] font-medium text-slate-400">Off</span>
                                    @endif
                                </div>
                            </td>
                            @if(config('ecommerce.enabled', false))
                                <!-- Online Toggle -->
                                <td class="px-5 py-3 text-center">
                                    <div class="inline-flex items-center gap-2">
                                        <button type="button" wire:click="toggleEcommerce({{ $cat->category_id }})" class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-hidden {{ $cat->ecommerce_allowed ? 'bg-blue-600' : 'bg-slate-200' }}" role="switch" aria-checked="{{ $cat->ecommerce_allowed ? 'true' : 'false' }}">
                                            <span class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow-sm ring-0 transition duration-200 ease-in-out {{ $cat->ecommerce_allowed ? 'translate-x-4' : 'translate-x-0' }}"></span>
                                        </button>
                                        @if($cat->ecommerce_allowed)
                                            <span class="text-[11px] font-bold text-blue-700">Allowed</span>
                                        @elseif($ecommerceInherited)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-blue-50 text-blue-700 border border-blue-200" title="Inherited from parent category: {{ $cat->parent->category_name }}">
                                                Inherited
                                            </span>
                                        @else
                                            <span class="text-[11px] font-medium text-slate-400">Off</span>
                                        @endif
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ config('ecommerce.enabled', false) ? 5 : 4 }}" class="px-5 py-8 text-center text-slate-400 italic">No categories found matching your query.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($categories->hasPages())
            <div class="px-5 py-3 border-t border-slate-100 bg-slate-50/50">
                {{ $categories->links() }}
            </div>
        @endif
    </div>
</div>
