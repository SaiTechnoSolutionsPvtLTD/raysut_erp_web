<div x-data="{
        openUom: @entangle('showUomModal'),
        openConv: @entangle('showConvModal'),
        confirmDialog: { show: false, type: '', id: null, itemName: '', busy: false },
        confirmConfigs: {
            deactivate_uom: {
                method: 'toggleUomStatus',
                title: 'Deactivate Unit of Measure?',
                button: 'Yes, Deactivate Unit',
                tone: 'amber',
                hint: 'Inactive measurement units cannot be assigned to new products or used in new packaging conversions.'
            },
            activate_uom: {
                method: 'toggleUomStatus',
                title: 'Activate Unit of Measure?',
                button: 'Yes, Activate Unit',
                tone: 'emerald',
                hint: 'The measurement unit will immediately become available across all inventory and catalog dropdowns.'
            },
            deactivate_conv: {
                method: 'toggleConvStatus',
                title: 'Deactivate Conversion Rule?',
                button: 'Yes, Deactivate Rule',
                tone: 'amber',
                hint: 'Transactions will no longer automatically convert between these units using this multiplier.'
            },
            activate_conv: {
                method: 'toggleConvStatus',
                title: 'Activate Conversion Rule?',
                button: 'Yes, Activate Rule',
                tone: 'emerald',
                hint: 'The conversion factor will immediately apply to packaging calculations and stock lookups.'
            }
        },
        askConfirm(type, id, itemName) {
            this.confirmDialog = { show: true, type: type, id: id, itemName: itemName, busy: false };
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
    @keydown.escape.window="if (!confirmDialog.busy) confirmDialog.show = false"
    class="space-y-6">

    <!-- Top Navigation Tabs (Units of Measure vs Conversions) -->
    <div class="flex items-center justify-between border-b border-slate-200/80 pb-4">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Units of Measure &amp; Packaging</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Manage stock measurement standards, piece counts, and packaging multiplier rules</p>
        </div>

        <div class="inline-flex p-1 bg-slate-100 rounded-xl border border-slate-200/80">
            <button type="button"
                    wire:click="switchTab('uom')"
                    class="px-4 py-1.5 text-xs font-semibold rounded-lg transition-all cursor-pointer {{ $activeTab === 'uom' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                Units of Measure
            </button>
            <button type="button"
                    wire:click="switchTab('conversions')"
                    class="px-4 py-1.5 text-xs font-semibold rounded-lg transition-all cursor-pointer {{ $activeTab === 'conversions' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                Conversion Rules
            </button>
        </div>
    </div>

    <!-- Page-level Flash Alerts -->
    @if(session()->has('message'))
        <div class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800 flex items-center justify-between">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span>{{ session('message') }}</span>
            </div>
            <button type="button" @click="$el.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700 cursor-pointer">&times;</button>
        </div>
    @endif
    @if(session()->has('error'))
        <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-xs font-semibold text-rmsc-red flex items-center justify-between">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-rmsc-red shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" @click="$el.parentElement.remove()" class="text-red-400 hover:text-red-600 cursor-pointer">&times;</button>
        </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- TAB A: UNITS OF MEASURE                                                   --}}
    {{-- ========================================================================= --}}
    @if($activeTab === 'uom')
        <!-- Header Controls Row -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-800">Master Measurement Units</h2>
                <p class="text-[11px] text-slate-500">Physical stock keeping units recognized across warehouse and sales operations</p>
            </div>

            <!-- Controls Group -->
            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                <!-- Search Bar -->
                <div class="relative w-52">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text"
                           wire:model.live.debounce.300ms="search"
                           placeholder="Search code or name..."
                           style="padding-left: 2.5rem !important;"
                           class="w-52 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                    @if($search)
                        <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    @endif
                </div>

                <!-- Type Filter -->
                <select wire:model.live="typeFilter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                    <option value="">All Categories</option>
                    <option value="COUNT">Count / Units</option>
                    <option value="WEIGHT">Weight</option>
                    <option value="VOLUME">Volume</option>
                    <option value="LENGTH">Length</option>
                    <option value="AREA">Area</option>
                    <option value="OTHER">Other</option>
                </select>

                <!-- Status Filter -->
                <select wire:model.live="statusFilter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                    <option value="">All Statuses</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>

                <!-- Clear Filters Button -->
                @if($search || $typeFilter !== '' || $statusFilter !== '')
                    <button wire:click="clearUomFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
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

                <!-- Add UOM Button -->
                @if(auth()->user()?->hasPermission('Master Data', 'CREATE') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
                    <button wire:click="openCreateUomModal" type="button" class="h-9 px-3 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 shrink-0 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Add Unit of Measure</span>
                    </button>
                @endif
            </div>
        </div>

        <!-- Table Card -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 uppercase text-xs font-semibold text-slate-500 border-b border-slate-200/80">
                        <tr>
                            <th class="px-6 py-3.5">Code</th>
                            <th class="px-6 py-3.5">Unit Name</th>
                            <th class="px-6 py-3.5">Category</th>
                            <th class="px-6 py-3.5">Description</th>
                            <th class="px-6 py-3.5 text-center">Products Linked</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        @forelse($uoms as $uom)
                            <tr wire:key="uom-row-{{ $uom->uom_id }}" class="hover:bg-slate-50/60 transition group">
                                <td class="px-6 py-4 font-mono font-bold text-xs text-slate-900">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 border border-slate-200 font-mono text-xs">
                                        {{ $uom->uom_code }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 font-semibold text-slate-800 text-xs">
                                    {{ $uom->uom_name }}
                                </td>
                                <td class="px-6 py-4">
                                    @php
                                        $typeStyles = [
                                            'COUNT' => 'bg-blue-50 text-blue-700 border-blue-200',
                                            'WEIGHT' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                            'VOLUME' => 'bg-purple-50 text-purple-700 border-purple-200',
                                            'LENGTH' => 'bg-amber-50 text-amber-700 border-amber-200',
                                            'AREA' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                            'OTHER' => 'bg-slate-50 text-slate-700 border-slate-200',
                                        ];
                                        $badge = $typeStyles[$uom->uom_type] ?? 'bg-slate-50 text-slate-700 border-slate-200';
                                    @endphp
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ $badge }}">
                                        {{ $uom->uom_type }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-xs text-slate-500 max-w-xs truncate">
                                    {{ $uom->description ?: '—' }}
                                </td>
                                <td class="px-6 py-4 text-center">
                                    @if($uom->products_count > 0)
                                        <span class="inline-flex items-center gap-1 font-mono text-xs font-bold text-slate-800 bg-slate-100 px-2 py-0.5 rounded-full">
                                            {{ $uom->products_count }}
                                        </span>
                                    @else
                                        <span class="font-mono text-xs text-slate-400">0</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    @if($uom->is_active)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Active
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-500 border border-slate-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                            Inactive
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end space-x-1">
                                        <!-- Status Toggle with Confirmation Dialog -->
                                        @if(auth()->user()?->hasPermission('Master Data', 'EDIT') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
                                            <button type="button"
                                                    @click="askConfirm('{{ $uom->is_active ? 'deactivate_uom' : 'activate_uom' }}', {{ $uom->uom_id }}, @js($uom->uom_code . ' (' . $uom->uom_name . ')'))"
                                                    class="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition cursor-pointer"
                                                    title="{{ $uom->is_active ? 'Deactivate UOM' : 'Activate UOM' }}">
                                                @if($uom->is_active)
                                                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                @else
                                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                @endif
                                            </button>

                                            <!-- Edit Button -->
                                            <button type="button"
                                                    wire:click="editUom({{ $uom->uom_id }})"
                                                    class="p-1.5 text-slate-400 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition cursor-pointer"
                                                    title="Edit Unit">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                        @endif

                                        <!-- Delete Button -->
                                        @if(auth()->user()?->hasPermission('Master Data', 'DELETE') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
                                            <button type="button"
                                                    wire:click="confirmDeleteUom({{ $uom->uom_id }})"
                                                    class="p-1.5 text-slate-400 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition cursor-pointer"
                                                    title="Delete Unit">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                    <div class="flex flex-col items-center justify-center">
                                        <svg class="w-10 h-10 text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                        <p class="text-sm font-semibold text-slate-700">No units of measure found.</p>
                                        <p class="text-xs text-slate-400 mt-1">Try adjusting search parameters or create a new measurement unit.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-200/80">
                {{ $uoms->links() }}
            </div>
        </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- TAB B: CONVERSIONS                                                        --}}
    {{-- ========================================================================= --}}
    @if($activeTab === 'conversions')
        <!-- Header Controls Row -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-800">Packaging & Unit Conversion Rules</h2>
                <p class="text-[11px] text-slate-500">Formulas to convert between packaging sizes (e.g. 1 Case = 24 Bottles)</p>
            </div>

            <!-- Controls Group -->
            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                <!-- Search Bar -->
                <div class="relative w-56">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text"
                           wire:model.live.debounce.300ms="convSearch"
                           placeholder="Search unit or product..."
                           style="padding-left: 2.5rem !important;"
                           class="w-56 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                    @if($convSearch)
                        <button wire:click="$set('convSearch', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    @endif
                </div>

                <!-- Scope / Product Filter -->
                <select wire:model.live="convProductFilter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate max-w-xs">
                    <option value="">All Scopes</option>
                    <option value="GLOBAL">Global Rules (All Products)</option>
                    @foreach($products as $prod)
                        <option value="{{ $prod->product_id }}">{{ $prod->product_name }} ({{ $prod->sku_code }})</option>
                    @endforeach
                </select>

                <!-- Status Filter -->
                <select wire:model.live="convStatusFilter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                    <option value="">All Statuses</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>

                <!-- Clear Filters Button -->
                @if($convSearch || $convProductFilter !== '' || $convStatusFilter !== '')
                    <button wire:click="clearConvFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        <span>Clear</span>
                    </button>
                @endif

                <!-- Add Conversion Button -->
                @if(auth()->user()?->hasPermission('Master Data', 'CREATE') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
                    <button wire:click="openCreateConvModal" type="button" class="h-9 px-3 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 shrink-0 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Add Conversion Rule</span>
                    </button>
                @endif
            </div>
        </div>

        <!-- Table Card -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 uppercase text-xs font-semibold text-slate-500 border-b border-slate-200/80">
                        <tr>
                            <th class="px-6 py-3.5">Scope / Product</th>
                            <th class="px-6 py-3.5">Origin Unit (From)</th>
                            <th class="px-6 py-3.5 text-center">Multiplier</th>
                            <th class="px-6 py-3.5">Target Unit (To)</th>
                            <th class="px-6 py-3.5">Formula Equivalent</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        @forelse($conversions as $conv)
                            <tr wire:key="conv-row-{{ $conv->conversion_id }}" class="hover:bg-slate-50/60 transition group">
                                <td class="px-6 py-4">
                                    @if($conv->product)
                                        <div class="font-semibold text-slate-800 text-xs">{{ $conv->product->product_name }}</div>
                                        <div class="text-[11px] font-mono text-slate-400">{{ $conv->product->sku_code }}</div>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-purple-50 text-purple-700 border border-purple-200">
                                            Global (All Items)
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 border border-slate-200 font-mono text-xs font-bold">
                                        {{ $conv->fromUom?->uom_code }}
                                    </span>
                                    <span class="text-xs text-slate-500 ml-1.5">{{ $conv->fromUom?->uom_name }}</span>
                                </td>
                                <td class="px-6 py-4 text-center font-mono font-bold text-xs text-slate-900">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200">
                                        <svg class="w-3 h-3 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                        {{ (float) $conv->conversion_factor }}
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 border border-slate-200 font-mono text-xs font-bold">
                                        {{ $conv->toUom?->uom_code }}
                                    </span>
                                    <span class="text-xs text-slate-500 ml-1.5">{{ $conv->toUom?->uom_name }}</span>
                                </td>
                                <td class="px-6 py-4 text-xs font-mono text-slate-600">
                                    1 {{ $conv->fromUom?->uom_code }} = {{ (float)$conv->conversion_factor }} {{ $conv->toUom?->uom_code }}
                                </td>
                                <td class="px-6 py-4">
                                    @if($conv->is_active)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Active
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-500 border border-slate-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                            Inactive
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end space-x-1">
                                        <!-- Status Toggle with Confirmation Dialog -->
                                        @if(auth()->user()?->hasPermission('Master Data', 'EDIT') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
                                            <button type="button"
                                                    @click="askConfirm('{{ $conv->is_active ? 'deactivate_conv' : 'activate_conv' }}', {{ $conv->conversion_id }}, @js('1 ' . $conv->fromUom?->uom_code . ' = ' . (float)$conv->conversion_factor . ' ' . $conv->toUom?->uom_code . ($conv->product ? ' (' . $conv->product->sku_code . ')' : ' [Global]')))"
                                                    class="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition cursor-pointer"
                                                    title="{{ $conv->is_active ? 'Deactivate Rule' : 'Activate Rule' }}">
                                                @if($conv->is_active)
                                                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                @else
                                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                @endif
                                            </button>

                                            <!-- Edit Button -->
                                            <button type="button"
                                                    wire:click="editConversion({{ $conv->conversion_id }})"
                                                    class="p-1.5 text-slate-400 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition cursor-pointer"
                                                    title="Edit Conversion Rule">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                        @endif

                                        <!-- Delete Button -->
                                        @if(auth()->user()?->hasPermission('Master Data', 'DELETE') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
                                            <button type="button"
                                                    wire:click="confirmDeleteConversion({{ $conv->conversion_id }})"
                                                    class="p-1.5 text-slate-400 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition cursor-pointer"
                                                    title="Delete Conversion Rule">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                    <div class="flex flex-col items-center justify-center">
                                        <svg class="w-10 h-10 text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                                        <p class="text-sm font-semibold text-slate-700">No conversion rules defined.</p>
                                        <p class="text-xs text-slate-400 mt-1">Configure conversion multipliers between packaging sizes or add a new rule.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-200/80">
                {{ $conversions->links() }}
            </div>
        </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- MODAL: CREATE / EDIT UOM (Tab A)                                          --}}
    {{-- ========================================================================= --}}
    <template x-teleport="body">
        <div x-show="openUom"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
             style="display: none;">
            <div @click.away="openUom = false"
                 class="bg-white rounded-2xl w-full mx-auto shadow-2xl border border-slate-200 flex flex-col"
                 style="max-width: 520px; max-height: 90vh;">

                <!-- Modal Header -->
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between rounded-t-2xl shrink-0">
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">
                            {{ $uom_id ? 'Edit Unit of Measure' : 'Create Unit of Measure' }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Define unit symbol, descriptive name, and classification</p>
                    </div>
                    <button type="button" @click="openUom = false" class="text-slate-400 hover:text-slate-600 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Form Body -->
                <form wire:submit.prevent="saveUom" id="uomForm" class="p-6 space-y-4 overflow-y-auto flex-1">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <!-- UOM Code -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">UOM Code *</label>
                            <input type="text"
                                   wire:model="uom_code"
                                   placeholder="e.g. PCS, BTL, CTN"
                                   maxlength="10"
                                   class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 font-mono uppercase text-xs font-bold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('uom_code') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- UOM Type / Category -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Category *</label>
                            <select wire:model="uom_type" class="min-w-0 w-full h-9 rounded-xl border border-slate-200 bg-white pl-3 pr-9 truncate text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                                <option value="COUNT">Count / Quantity (PCS, BTL, CTN)</option>
                                <option value="WEIGHT">Weight (KG, GM, TON)</option>
                                <option value="VOLUME">Volume (LTR, ML)</option>
                                <option value="LENGTH">Length (M, CM)</option>
                                <option value="AREA">Area (SQM)</option>
                                <option value="OTHER">Other</option>
                            </select>
                            @error('uom_type') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Unit Name -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Unit Display Name *</label>
                        <input type="text"
                               wire:model="uom_name"
                               placeholder="e.g. Pieces, Standard Bottle 750ml, Carton 24x"
                               class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                        @error('uom_name') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <!-- Description -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Description / Notes</label>
                        <textarea wire:model="description"
                                  rows="2"
                                  placeholder="Optional description of the unit packaging standards..."
                                  class="w-full rounded-xl border border-slate-200 bg-white p-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red"></textarea>
                        @error('description') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <!-- Active Toggle -->
                    <div class="pt-2 flex items-center gap-2">
                        <input type="checkbox" id="uom_is_active" wire:model="is_active" class="w-4 h-4 text-rmsc-red rounded border-slate-300 focus:ring-rmsc-red">
                        <label for="uom_is_active" class="text-xs font-semibold text-slate-700 cursor-pointer">
                            Active Unit (available in product dropdowns & transactions)
                        </label>
                    </div>
                </form>

                <!-- Modal Sticky Footer -->
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end space-x-3 rounded-b-2xl shrink-0">
                    <button type="button" @click="openUom = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" form="uomForm" wire:loading.attr="disabled" wire:target="saveUom" class="px-5 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                        {{ $uom_id ? 'Update Unit' : 'Save Unit' }}
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- ========================================================================= --}}
    {{-- MODAL: CREATE / EDIT CONVERSION RULE (Tab B)                              --}}
    {{-- ========================================================================= --}}
    <template x-teleport="body">
        <div x-show="openConv"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
             style="display: none;">
            <div @click.away="openConv = false"
                 class="bg-white rounded-2xl w-full mx-auto shadow-2xl border border-slate-200 flex flex-col"
                 style="max-width: 540px; max-height: 90vh;">

                <!-- Modal Header -->
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between rounded-t-2xl shrink-0">
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">
                            {{ $conversion_id ? 'Edit Conversion Rule' : 'Add UOM Conversion Rule' }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Define packaging multipliers (e.g. 1 Carton = 24 Bottles)</p>
                    </div>
                    <button type="button" @click="openConv = false" class="text-slate-400 hover:text-slate-600 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Form Body -->
                <form wire:submit.prevent="saveConversion" id="convForm" class="p-6 space-y-4 overflow-y-auto flex-1">
                    @php
                        $productPickerOptions = $products->map(fn($p) => [
                            'id' => (string) $p->product_id,
                            'label' => $p->product_name,
                            'sublabel' => $p->sku_code,
                            'keywords' => $p->barcode,
                        ])->all();
                    @endphp

                    <!-- Product Scope (Optional: Null = Global) -->
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">Product Scope</label>
                            <span class="text-[11px] text-slate-400">Leave blank for Global (applies to all products)</span>
                        </div>
                        <x-searchable-select wire:model="product_id"
                                             :options="$productPickerOptions"
                                             placeholder="Global Default (All Products)..."
                                             emptyText="No matching product found"
                                             class="w-full h-9 rounded-xl border border-slate-200 bg-white" />
                        @error('product_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <!-- From & To UOM Pickers -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <!-- From UOM -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">From Unit (Packaging) *</label>
                            <select wire:model="from_uom_id" class="min-w-0 w-full h-9 rounded-xl border border-slate-200 bg-white pl-3 pr-9 truncate text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                                <option value="">Select Origin Unit...</option>
                                @foreach($allUoms as $u)
                                    <option value="{{ $u->uom_id }}">{{ $u->uom_code }} - {{ $u->uom_name }}</option>
                                @endforeach
                            </select>
                            @error('from_uom_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- To UOM -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">To Unit (Base / Sub-unit) *</label>
                            <select wire:model="to_uom_id" class="min-w-0 w-full h-9 rounded-xl border border-slate-200 bg-white pl-3 pr-9 truncate text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-rmsc-red">
                                <option value="">Select Destination Unit...</option>
                                @foreach($allUoms as $u)
                                    <option value="{{ $u->uom_id }}">{{ $u->uom_code }} - {{ $u->uom_name }}</option>
                                @endforeach
                            </select>
                            @error('to_uom_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Multiplier Factor -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Conversion Multiplier *</label>
                        <div class="relative">
                            <input type="number"
                                   step="0.000001"
                                   min="0.000001"
                                   wire:model="conversion_factor"
                                   placeholder="e.g. 24 (1 Case = 24 Bottles)"
                                   class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 font-mono text-xs font-bold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1">Rule interpretation: 1 [From Unit] = [Multiplier] [To Unit]</p>
                        @error('conversion_factor') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <!-- Auto-Create Reverse Rule Checkbox (on create only) -->
                    @if(!$conversion_id)
                        <div class="p-3 bg-slate-50 border border-slate-200/80 rounded-xl space-y-2">
                            <div class="flex items-center gap-2">
                                <input type="checkbox" id="also_create_reverse" wire:model="also_create_reverse" class="w-4 h-4 text-rmsc-red rounded border-slate-300 focus:ring-rmsc-red">
                                <label for="also_create_reverse" class="text-xs font-semibold text-slate-700 cursor-pointer">
                                    Also create inverse conversion rule automatically
                                </label>
                            </div>
                            <p class="text-[11px] text-slate-400 pl-6">
                                If checked, saves the inverse multiplier (1 / Factor) automatically so calculations in both directions are pre-cached.
                            </p>
                        </div>
                    @endif

                    <!-- Active Toggle -->
                    <div class="pt-2 flex items-center gap-2">
                        <input type="checkbox" id="conv_is_active" wire:model="conv_is_active" class="w-4 h-4 text-rmsc-red rounded border-slate-300 focus:ring-rmsc-red">
                        <label for="conv_is_active" class="text-xs font-semibold text-slate-700 cursor-pointer">
                            Active Rule (enabled for warehouse receipts and wholesale orders)
                        </label>
                    </div>
                </form>

                <!-- Modal Sticky Footer -->
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end space-x-3 rounded-b-2xl shrink-0">
                    <button type="button" @click="openConv = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" form="convForm" wire:loading.attr="disabled" wire:target="saveConversion" class="px-5 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                        {{ $conversion_id ? 'Update Rule' : 'Save Rule' }}
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- ========================================================================= --}}
    {{-- MODAL: CONFIRMATION DIALOG (Deactivate / Activate UOM & Conversions)       --}}
    {{-- ========================================================================= --}}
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
            <div @click.away="if (!confirmDialog.busy) confirmDialog.show = false"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
                 style="max-width: 400px;">
                <div class="p-6 text-center">
                    <!-- Icon -->
                    <div class="w-12 h-12 rounded-full mx-auto flex items-center justify-center mb-4"
                         :class="{
                             'bg-emerald-100 text-emerald-600': confirmConfigs[confirmDialog.type]?.tone === 'emerald',
                             'bg-amber-100 text-amber-600': confirmConfigs[confirmDialog.type]?.tone === 'amber'
                         }">
                        <svg x-show="confirmDialog.type === 'deactivate_uom' || confirmDialog.type === 'deactivate_conv'" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                        <svg x-show="confirmDialog.type === 'activate_uom' || confirmDialog.type === 'activate_conv'" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>

                    <h3 class="text-base font-bold text-slate-900 mb-1" x-text="confirmConfigs[confirmDialog.type]?.title"></h3>
                    <p class="text-xs text-slate-500">
                        <template x-if="confirmDialog.type === 'deactivate_uom'">
                            <span>Are you sure you want to deactivate <span class="font-bold text-slate-800" x-text="confirmDialog.itemName"></span>?</span>
                        </template>
                        <template x-if="confirmDialog.type === 'activate_uom'">
                            <span>Are you sure you want to activate <span class="font-bold text-slate-800" x-text="confirmDialog.itemName"></span>?</span>
                        </template>
                        <template x-if="confirmDialog.type === 'deactivate_conv'">
                            <span>Are you sure you want to deactivate conversion rule <span class="font-bold text-slate-800" x-text="confirmDialog.itemName"></span>?</span>
                        </template>
                        <template x-if="confirmDialog.type === 'activate_conv'">
                            <span>Are you sure you want to activate conversion rule <span class="font-bold text-slate-800" x-text="confirmDialog.itemName"></span>?</span>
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
                                :class="{
                                    'bg-emerald-600 hover:bg-emerald-700': confirmConfigs[confirmDialog.type]?.tone === 'emerald',
                                    'bg-amber-600 hover:bg-amber-700': confirmConfigs[confirmDialog.type]?.tone === 'amber'
                                }">
                            <svg x-show="confirmDialog.busy" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24"><circle style="opacity:.25;" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path style="opacity:.85;" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <span x-text="confirmDialog.busy ? 'Processing...' : confirmConfigs[confirmDialog.type]?.button"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- ========================================================================= --}}
    {{-- MODAL: DELETE UOM CONFIRMATION (400px centered)                           --}}
    {{-- ========================================================================= --}}
    <template x-teleport="body">
        <div x-show="$wire.showDeleteUomModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="$wire.set('showDeleteUomModal', false)"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
                 style="max-width: 400px;">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full {{ $uomToDeleteHasDependencies ? 'bg-amber-100 text-amber-600' : 'bg-red-100 text-rmsc-red' }} mx-auto flex items-center justify-center mb-4">
                        @if($uomToDeleteHasDependencies)
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        @else
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        @endif
                    </div>

                    <h3 class="text-base font-bold text-slate-900 mb-1">
                        {{ $uomToDeleteHasDependencies ? 'Cannot Delete Unit of Measure' : 'Delete Unit of Measure?' }}
                    </h3>

                    @if($uomToDeleteHasDependencies)
                        <p class="text-xs text-slate-600 mb-2">
                            Unit <span class="font-bold text-slate-800">{{ $uomToDeleteName }}</span> cannot be deleted because it is currently assigned to existing products, conversion rules, or transactions.
                        </p>
                        <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2.5 mb-6">
                            Recommendation: Deactivate this UOM instead to prevent future assignments while preserving transactional history.
                        </p>
                        <div class="flex items-center justify-center space-x-3">
                            <button type="button" @click="$wire.set('showDeleteUomModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 rounded-xl transition cursor-pointer">
                                Close
                            </button>
                            <button type="button" wire:click="deactivateUom({{ $uomToDeleteId }})" wire:loading.attr="disabled" class="px-4 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                                Deactivate Unit
                            </button>
                        </div>
                    @else
                        <p class="text-xs text-slate-500 mb-6">
                            Are you sure you want to delete unit <span class="font-bold text-slate-800">{{ $uomToDeleteName }}</span>? This action cannot be undone.
                        </p>
                        <div class="flex items-center justify-center space-x-3">
                            <button type="button" @click="$wire.set('showDeleteUomModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 rounded-xl transition cursor-pointer">
                                Cancel
                            </button>
                            <button type="button" wire:click="executeDeleteUom" wire:loading.attr="disabled" class="px-4 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                                Yes, Delete Unit
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </template>

    {{-- ========================================================================= --}}
    {{-- MODAL: DELETE CONVERSION RULE CONFIRMATION (400px centered)               --}}
    {{-- ========================================================================= --}}
    <template x-teleport="body">
        <div x-show="$wire.showDeleteConvModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="$wire.set('showDeleteConvModal', false)"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
                 style="max-width: 400px;">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full bg-red-100 text-rmsc-red mx-auto flex items-center justify-center mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">Delete Conversion Rule?</h3>
                    <p class="text-xs text-slate-500 mb-6">
                        Are you sure you want to remove conversion rule <span class="font-bold text-slate-800">{{ $convToDeleteDesc }}</span>? This may affect packaging calculations for associated items.
                    </p>
                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="$wire.set('showDeleteConvModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 rounded-xl transition cursor-pointer">
                            Cancel
                        </button>
                        <button type="button" wire:click="executeDeleteConversion" wire:loading.attr="disabled" class="px-4 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                            Yes, Delete Rule
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- Bulk Import Modal Component -->
    <x-bulk-import-modal masterLabel="Units of Measure (UOM)" />
</div>
