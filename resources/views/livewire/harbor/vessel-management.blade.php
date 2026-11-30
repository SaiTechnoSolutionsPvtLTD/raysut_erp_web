<div x-data="{ open: @entangle('showModal') }" class="space-y-6">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Vessel Registry</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Commercial ships, cargo, tankers, call signs, and shipping agent relationships</p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <!-- Search -->
            <div class="relative w-56">
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search vessel, IMO, agent..." class="w-full h-9 pl-9 pr-8 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-800 focus:bg-white focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>

            <!-- Vessel Type Filter -->
            <select wire:model.live="vessel_type_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-700 px-3 focus:bg-white focus:border-rmsc-red">
                <option value="">All Types</option>
                @foreach($vesselTypes as $vt)
                    <option value="{{ $vt }}">{{ ucfirst(strtolower($vt)) }}</option>
                @endforeach
            </select>

            <!-- Status Filter -->
            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-700 px-3 focus:bg-white focus:border-rmsc-red">
                <option value="">All Statuses</option>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>

            @if($search || $vessel_type_filter || $status_filter !== '')
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Clear</span>
                </button>
            @endif

            @if(auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE'))
                <button wire:click="openCreateModal" @click="open = true" type="button" class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 shrink-0 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Register Vessel</span>
                </button>
            @endif
        </div>
    </div>

    <!-- Table -->
    <div class="border border-slate-200 rounded-xl overflow-hidden bg-white shadow-xs">
        <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50/80 border-b border-slate-200 text-slate-500 font-semibold">
                <tr>
                    <th class="py-3 px-4">Vessel Name</th>
                    <th class="py-3 px-4">IMO Number</th>
                    <th class="py-3 px-4">Call Sign</th>
                    <th class="py-3 px-4">Flag / Country</th>
                    <th class="py-3 px-4">Type</th>
                    <th class="py-3 px-4">Shipping Agent</th>
                    <th class="py-3 px-4 text-center">Status</th>
                    <th class="py-3 px-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-slate-700">
                @forelse($vessels as $v)
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="py-3 px-4 font-semibold text-slate-900">{{ $v->vessel_name }}</td>
                        <td class="py-3 px-4 font-mono text-slate-700">{{ $v->imo_number ?? '—' }}</td>
                        <td class="py-3 px-4 font-mono text-slate-700">{{ $v->call_sign ?? '—' }}</td>
                        <td class="py-3 px-4">{{ $v->flag_country ?? '—' }}</td>
                        <td class="py-3 px-4">
                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-slate-100 text-slate-800 border border-slate-200">
                                {{ $v->vessel_type }}
                            </span>
                        </td>
                        <td class="py-3 px-4">
                            @if($v->agentCustomer)
                                <span class="font-medium text-slate-900">{{ $v->agentCustomer->customer_name }}</span>
                                <span class="block text-[11px] text-slate-400 font-mono">{{ $v->agentCustomer->customer_code }}</span>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-center">
                            @if($v->is_active)
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200">Active</span>
                            @else
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-slate-100 text-slate-600 border border-slate-200">Inactive</span>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                @if(auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                    <button wire:click="openEditModal({{ $v->vessel_id }})" @click="open = true" type="button" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold rounded transition cursor-pointer">
                                        Edit
                                    </button>
                                @endif
                                @if(auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'DELETE'))
                                    <button wire:click="confirmDelete({{ $v->vessel_id }})" type="button" class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-semibold rounded border border-rose-200 transition cursor-pointer">
                                        Delete
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="py-8 text-center text-slate-400 font-medium">No registered vessels found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if($vessels->hasPages())
            <div class="p-3 border-t border-slate-200">
                {{ $vessels->links() }}
            </div>
        @endif
    </div>

    <!-- Create / Edit Modal -->
    <div x-show="open" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" @click="$wire.closeModal()"></div>

        <div class="flex min-h-screen items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl shadow-xl max-w-lg w-full p-6 text-left overflow-hidden border border-slate-200">
                <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                    <h3 class="font-heading font-bold text-base text-slate-900">{{ $isEdit ? 'Edit Vessel' : 'Register New Vessel' }}</h3>
                    <button wire:click="closeModal" type="button" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="mt-4 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Vessel Name <span class="text-red-500">*</span></label>
                        <input type="text" wire:model="vessel_name" placeholder="e.g. MV Al-Bustan Trader" class="w-full h-9 rounded-xl border border-slate-300 px-3 text-xs focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                        @error('vessel_name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">IMO Number</label>
                            <input type="text" wire:model="imo_number" placeholder="e.g. 9123456" class="w-full h-9 rounded-xl border border-slate-300 px-3 text-xs font-mono focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            @error('imo_number') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Call Sign</label>
                            <input type="text" wire:model="call_sign" placeholder="e.g. A4D8" class="w-full h-9 rounded-xl border border-slate-300 px-3 text-xs font-mono uppercase focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            @error('call_sign') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Flag Country</label>
                            <input type="text" wire:model="flag_country" placeholder="e.g. Oman / Panama" class="w-full h-9 rounded-xl border border-slate-300 px-3 text-xs focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            @error('flag_country') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Vessel Type <span class="text-red-500">*</span></label>
                            <select wire:model.live="vessel_type" class="w-full h-9 rounded-xl border border-slate-300 px-3 text-xs focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                                @foreach($vesselTypes as $vt)
                                    <option value="{{ $vt }}">{{ ucfirst(strtolower($vt)) }}</option>
                                @endforeach
                                <option value="ADD_NEW">+ Add New Vessel Type...</option>
                            </select>
                            @error('vessel_type') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror

                            @if($isCustomType)
                                <div class="mt-2">
                                    <input type="text" wire:model="custom_vessel_type" placeholder="Enter new vessel type (e.g. CONTAINER, YACHT)" class="w-full h-9 rounded-xl border border-slate-300 px-3 text-xs uppercase focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red font-medium">
                                    @error('custom_vessel_type') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                                </div>
                            @endif
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Shipping Agent (Customer)</label>
                        <x-searchable-select wire:model="agent_customer_id" :options="collect($agents)->map(fn($ag) => ['id' => $ag->customer_id, 'label' => $ag->customer_name . ' (' . $ag->customer_code . ')'])" placeholder="None / Direct Vessel" class="w-full h-9 text-xs" />
                        @error('agent_customer_id') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center gap-2 pt-2">
                        <input type="checkbox" id="vessel_active" wire:model="is_active" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                        <label for="vessel_active" class="text-xs font-semibold text-slate-700 cursor-pointer">Active Vessel</label>
                    </div>
                </div>

                <div class="mt-6 flex items-center justify-end gap-3 pt-3 border-t border-slate-200">
                    <button wire:click="closeModal" type="button" class="h-9 px-4 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold text-xs transition cursor-pointer">
                        Cancel
                    </button>
                    <button wire:click="saveVessel" type="button" class="h-9 px-4 rounded-xl bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs shadow-xs transition cursor-pointer">
                        {{ $isEdit ? 'Update Vessel' : 'Register Vessel' }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div x-show="$wire.showDeleteModal" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" @click="$wire.showDeleteModal = false"></div>
        <div class="flex min-h-screen items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl shadow-xl max-w-sm w-full p-6 text-left overflow-hidden border border-slate-200">
                <h3 class="font-heading font-bold text-base text-slate-900">Delete Vessel</h3>
                <p class="text-xs text-slate-600 mt-2">
                    Are you sure you want to delete <strong class="text-slate-900">{{ $deleting_vessel_name }}</strong>? If requisitions exist, it will be deactivated instead.
                </p>
                <div class="mt-6 flex items-center justify-end gap-3">
                    <button wire:click="$set('showDeleteModal', false)" type="button" class="h-9 px-4 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold text-xs transition cursor-pointer">
                        Cancel
                    </button>
                    <button wire:click="deleteVessel" type="button" class="h-9 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs shadow-xs transition cursor-pointer">
                        Confirm Delete
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
