<div x-data="{ open: @entangle('showModal') }" class="space-y-6">
    <!-- Single Row Header Banner (Title, Search, Filters & Action Button) -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <!-- Title & Subtitle -->
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Branch & Counter Operations</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Multi-branch facilities, POS counters, and operational statuses</p>
        </div>

        <!-- Controls Group (Search, Filters, Button) -->
        <div class="flex items-center gap-2 shrink-0">
            <!-- Search Bar -->
            <div class="relative w-52">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search branch, city..." style="padding-left: 2.5rem !important;" class="w-52 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                @if($search)
                    <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                @endif
            </div>

            <!-- Type Filter -->
            <select wire:model.live="type_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Types</option>
                @foreach($branchTypes as $ft)
                    <option value="{{ $ft->type_code }}">{{ $ft->type_name }}</option>
                @endforeach
            </select>

            <!-- Status Filter -->
            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Status</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>

            <!-- Clear Filters Button -->
            @if($search || $type_filter || $status_filter !== '')
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Clear</span>
                </button>
            @endif

            <!-- Bulk Action Buttons -->
            <button wire:click="downloadTemplate('xlsx')"
                    type="button"
                    class="h-9 px-3 border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                <span>Template</span>
            </button>

            <button wire:click="exportMaster('xlsx')"
                    type="button"
                    class="h-9 px-3 border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Export</span>
            </button>

            <button wire:click="openImportModal"
                    type="button"
                    class="h-9 px-3 border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
                <span>Bulk Import</span>
            </button>

            <!-- Create Branch Button -->
            @can('create', App\Models\Branch::class)
            <button wire:click="openCreateModal" @click="open = true" type="button" class="h-9 px-3 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 shrink-0 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Add Branch</span>
            </button>
            @endcan
        </div>
    </div>

    <!-- Page-level flash messages -->
    @if(session()->has('message'))
        <div class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800 flex items-center justify-between">
            <span>{{ session('message') }}</span>
        </div>
    @endif
    @if(session()->has('error'))
        <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs font-semibold text-rmsc-red flex items-center justify-between">
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3">Branch Code</th>
                        <th class="px-4 py-3">Branch Name</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3 hidden sm:table-cell">City / Region</th>
                        <th class="px-4 py-3">POS Counters</th>
                        <th class="px-4 py-3">Status</th>
                        @if(auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin'))
                        <th class="px-4 py-3 text-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($branches as $b)
                        <tr wire:key="branch-{{ $b->branch_id }}" class="hover:bg-slate-50/60 transition">
                            <td class="px-4 py-3 font-mono font-bold text-slate-800 text-xs">{{ $b->branch_code }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-900">
                                <div>{{ $b->branch_name }}</div>
                                @if($b->address)
                                    <div class="text-[11px] text-slate-400 font-normal truncate max-w-xs">{{ $b->address }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $typeBadge = match($b->branch_type) {
                                        'RETAIL' => 'bg-purple-50 text-purple-700 border-purple-200',
                                        'WHOLESALE' => 'bg-blue-50 text-blue-700 border-blue-200',
                                        'WAREHOUSE' => 'bg-amber-50 text-amber-700 border-amber-200',
                                        'MIXED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        default => 'bg-slate-50 text-slate-700 border-slate-200',
                                    };
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold border {{ $typeBadge }}">
                                    {{ $b->branch_type }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-600 text-xs font-medium hidden sm:table-cell">
                                {{ $b->city ?? '-' }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-semibold text-[11px]">
                                    {{ $b->counters_count }} Counter(s)
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $statusClasses = $b->is_active
                                        ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                        : 'bg-slate-100 text-slate-600 border border-slate-200';
                                @endphp
                                @can('update', $b)
                                    <button type="button" wire:click="toggleStatus({{ $b->branch_id }})" title="Click to toggle status" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold cursor-pointer {{ $statusClasses }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $b->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        {{ $b->is_active ? 'Active' : 'Inactive' }}
                                    </button>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusClasses }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $b->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        {{ $b->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                @endcan
                            </td>
                            @if(auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin'))
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end space-x-1">
                                    @can('update', $b)
                                    <button type="button" wire:click="editBranch({{ $b->branch_id }})" @click="open = true" class="p-1.5 text-slate-500 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition" title="Edit Branch & Counters">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </button>
                                    @endcan
                                    @can('delete', $b)
                                    <button type="button" wire:click="confirmDeleteBranch({{ $b->branch_id }})" class="p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition" title="Delete Branch">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                    @endcan
                                </div>
                            </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-400">No branches found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200/80">
            {{ $branches->links() }}
        </div>
    </div>

    <!-- Create / Edit Modal -->
    @if(auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin'))
    <template x-teleport="body">
        <div x-show="open" 
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div 
                 class="bg-white rounded-2xl max-w-2xl w-full mx-auto shadow-2xl border border-slate-200 transform transition-all relative flex flex-col overflow-hidden"
                 style="max-width: 672px; max-height: calc(100vh - 2rem); max-height: calc(100dvh - 2rem);">
                <div class="px-5 py-3 bg-slate-50 border-b border-slate-100 flex items-center justify-between rounded-t-2xl shrink-0">
                    <h3 class="font-bold text-slate-900 text-base">{{ $isEdit ? 'Edit Branch' : 'Create Branch' }}</h3>
                    <button type="button" @click="open = false; $wire.closeModal()" class="text-slate-400 hover:text-slate-600 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="saveBranch" class="flex-1 min-h-0 flex flex-col">
                    <div class="p-4 sm:p-5 space-y-3 overflow-y-auto flex-1 min-h-0">
                    <!-- Code & Name -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Branch Code *</label>
                            <input type="text" wire:model="branch_code" readonly class="w-full h-9 px-3 rounded-xl border-slate-200 bg-slate-100/90 text-slate-600 font-mono text-sm cursor-not-allowed shadow-2xs focus:ring-0 focus:border-slate-200" placeholder="Auto-generated (e.g. BR-001)">
                            <p class="text-[11px] text-slate-400 mt-1 flex items-center">
                                <svg class="w-3.5 h-3.5 mr-1 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                <span>System Auto-Generated Code (Read-Only)</span>
                            </p>
                            @error('branch_code') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Branch Name *</label>
                            <input type="text" wire:model.blur="branch_name" class="w-full h-9 px-3 rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-sm font-semibold text-slate-900" placeholder="e.g. Muscat HQ, Salalah Depot">
                            @error('branch_name') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Type & City -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">Facility Type *</label>
                                <a href="{{ route('system.facility-types') }}" class="text-[11px] text-rmsc-red hover:underline font-semibold flex items-center gap-0.5">Manage types &rarr;</a>
                            </div>
                            <select wire:model="branch_type" class="min-w-0 w-full h-9 rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-sm font-medium text-slate-800 pl-3 pr-9 truncate">
                                @foreach($branchTypes as $ft)
                                    <option value="{{ $ft->type_code }}">
                                        {{ $ft->type_name }} ({{ $ft->type_code }}){{ !$ft->is_active ? ' - [Inactive]' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('branch_type') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">City / Region</label>
                            <input type="text" wire:model.blur="city" class="w-full h-9 px-3 rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-sm font-medium text-slate-800" placeholder="e.g. Muscat, Salalah, Sohar">
                            @error('city') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Address -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Full Address / Location Details</label>
                        <textarea wire:model.blur="address" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-sm text-slate-800" placeholder="Enter physical street address or GPS coordinates..."></textarea>
                        @error('address') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <!-- Status -->
                    <div class="pt-1">
                        <label class="inline-flex items-center cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                            <span class="ml-2 text-xs font-semibold text-slate-700">Active Status</span>
                        </label>
                    </div>

                    <!-- POS Counters (edit mode only) -->
                    @if($isEdit)
                        @if(in_array($branch_type, ['RETAIL', 'MIXED', 'GROCERY']))
                            <div class="pt-3 border-t border-slate-100 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">POS Counters</h4>
                                    <span class="text-[11px] font-mono font-semibold px-2 py-0.5 bg-slate-100 text-slate-600 rounded-md">{{ $counters->count() }} Registered</span>
                                </div>

                                @if(session()->has('counter_message'))
                                    <div class="p-2 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800">{{ session('counter_message') }}</div>
                                @endif
                                @if(session()->has('counter_error'))
                                    <div class="p-2 bg-red-50 border border-red-200 rounded-xl text-xs font-semibold text-rmsc-red">{{ session('counter_error') }}</div>
                                @endif

                                <div class="space-y-1.5 max-h-36 overflow-y-auto pr-1">
                                    @forelse($counters as $cnt)
                                        <div wire:key="counter-{{ $cnt->counter_id }}" class="px-3 py-2 bg-slate-50 rounded-xl border border-slate-200/60 flex items-center justify-between text-xs">
                                            <div>
                                                <span class="font-mono font-bold text-slate-800">{{ $cnt->counter_code }}</span>
                                                <span class="text-slate-500 font-medium ml-2">{{ $cnt->counter_name }}</span>
                                            </div>
                                            <div class="flex items-center gap-1.5">
                                                <button type="button" wire:click="toggleCounter({{ $cnt->counter_id }})" class="px-2 py-1 rounded text-[10px] font-bold uppercase tracking-wider cursor-pointer {{ $cnt->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                                    {{ $cnt->is_active ? 'Active' : 'Disabled' }}
                                                </button>
                                                @can('delete', $cnt)
                                                    <button type="button" wire:click="confirmDeleteCounter({{ $cnt->counter_id }})" class="p-1 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded transition" title="Delete Counter">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    </button>
                                                @endcan
                                            </div>
                                        </div>
                                    @empty
                                        <p class="text-xs text-slate-400 italic">No POS counters configured for this branch.</p>
                                    @endforelse
                                </div>

                                <!-- Quick Add Counter (Enter adds the counter, it does not submit the branch form) -->
                                <div class="p-2.5 bg-slate-50/70 border border-slate-200/70 rounded-xl space-y-2">
                                    <h5 class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Add New POS Counter</h5>
                                    <div class="flex flex-col sm:flex-row items-stretch sm:items-start gap-2">
                                        <div class="flex-1 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                            <div>
                                                <input type="text" wire:model="new_counter_code" wire:keydown.enter.prevent="addCounter" placeholder="Code (CNT-01)" class="w-full h-9 px-2.5 rounded-lg border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs font-mono">
                                                @error('new_counter_code') <span class="text-[11px] text-rmsc-red block mt-0.5">{{ $message }}</span> @enderror
                                            </div>
                                            <div>
                                                <input type="text" wire:model="new_counter_name" wire:keydown.enter.prevent="addCounter" placeholder="Name (Checkout 1)" class="w-full h-9 px-2.5 rounded-lg border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs">
                                                @error('new_counter_name') <span class="text-[11px] text-rmsc-red block mt-0.5">{{ $message }}</span> @enderror
                                            </div>
                                            <div>
                                                <input type="text" wire:model="new_counter_terminal_id" wire:keydown.enter.prevent="addCounter" placeholder="Terminal ID / IP" class="w-full h-9 px-2.5 rounded-lg border border-slate-200 focus:border-rmsc-red focus:ring-rmsc-red text-xs font-mono">
                                                @error('new_counter_terminal_id') <span class="text-[11px] text-rmsc-red block mt-0.5">{{ $message }}</span> @enderror
                                            </div>
                                        </div>
                                        <button type="button" wire:click="addCounter" class="h-9 px-3.5 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-lg transition cursor-pointer shrink-0 whitespace-nowrap">+ Add Counter</button>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="pt-3 border-t border-slate-100">
                                <div class="p-2.5 bg-slate-50 border border-slate-200/80 rounded-xl text-xs text-slate-500">
                                    <span class="font-semibold text-slate-700">Note:</span> POS counters can only be configured for <strong class="text-slate-800">Retail</strong>, <strong class="text-slate-800">Grocery</strong> or <strong class="text-slate-800">Mixed</strong> facilities.
                                </div>
                            </div>
                        @endif
                    @endif
                    </div>

                    <div class="px-5 py-3 border-t border-slate-100 bg-slate-50/50 flex justify-end space-x-3 shrink-0 rounded-b-2xl">
                        <button type="button" @click="open = false; $wire.closeModal()" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 transition cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-md transition cursor-pointer">{{ $isEdit ? 'Update Branch' : 'Save Branch' }}</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif

    <!-- Item Delete Confirmation Modal (Branch / Counter) -->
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

    <!-- Bulk Import Modal Component -->
    <x-bulk-import-modal masterLabel="Branches" />
</div>
