<div x-data="{ showSettings: false, showActionModal: @entangle('showActionModal') }" class="space-y-3">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-2.5 pb-3 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Near-Expiry Alerts &amp; Expiry Management</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">FEFO stock risk monitoring, threshold settings, and mitigation action plans</p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if($canEdit)
                <button @click="showSettings = !showSettings" type="button" class="h-9 px-3 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs rounded-xl transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span>Threshold Settings</span>
                </button>
            @endif

            <button wire:click="exportPdf" wire:loading.attr="disabled" type="button" class="h-9 px-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer disabled:opacity-50">
                <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-6 4h4"/></svg>
                <span>Export PDF</span>
            </button>

            <button wire:click="exportExcel" wire:loading.attr="disabled" type="button" class="h-9 px-3 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer disabled:opacity-50">
                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Export Excel</span>
            </button>
        </div>
    </div>

    <!-- Threshold Settings Box (for EDIT permission) -->
    @if($canEdit)
        <div x-show="showSettings" x-collapse style="display: none;">
            <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Expiry Threshold Days</h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Critical days must be strictly less than Warning days (both &ge; 1).</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">Warning Days (&le;)</label>
                        <input type="number" min="2" wire:model="warning_days" class="w-full h-9 rounded-lg border border-slate-300 px-3 text-xs font-mono font-medium focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                        @error('warning_days') <p class="text-[11px] text-red-600 mt-0.5">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">Critical Days (&le;)</label>
                        <input type="number" min="1" wire:model="critical_days" class="w-full h-9 rounded-lg border border-slate-300 px-3 text-xs font-mono font-medium focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                        @error('critical_days') <p class="text-[11px] text-red-600 mt-0.5">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <button wire:click="saveSettings" type="button" class="h-9 px-4 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-lg transition cursor-pointer">
                            Save Thresholds
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <!-- Expired -->
        <div class="p-3 rounded-xl bg-white border border-red-200 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold text-red-600 uppercase tracking-wider">Expired Batches</p>
                <p class="text-2xl font-bold font-mono text-slate-900 mt-1">{{ $summary['expired_count'] ?? 0 }}</p>
                <p class="text-xs text-slate-500 font-mono mt-0.5">OMR {{ number_format((float) ($summary['expired_value'] ?? 0), 3) }}</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-red-50 text-red-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
        </div>

        <!-- Critical -->
        <div class="p-3 rounded-xl bg-white border border-amber-200 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold text-amber-600 uppercase tracking-wider">Critical (&le; {{ $critical_days }}d)</p>
                <p class="text-2xl font-bold font-mono text-slate-900 mt-1">{{ $summary['critical_count'] ?? 0 }}</p>
                <p class="text-xs text-slate-500 font-mono mt-0.5">OMR {{ number_format((float) ($summary['critical_value'] ?? 0), 3) }}</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Warning -->
        <div class="p-3 rounded-xl bg-white border border-yellow-200 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold text-yellow-600 uppercase tracking-wider">Warning (&le; {{ $warning_days }}d)</p>
                <p class="text-2xl font-bold font-mono text-slate-900 mt-1">{{ $summary['warning_count'] ?? 0 }}</p>
                <p class="text-xs text-slate-500 font-mono mt-0.5">OMR {{ number_format((float) ($summary['warning_value'] ?? 0), 3) }}</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-yellow-50 text-yellow-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <!-- Total Value at Risk -->
        <div class="p-3 rounded-xl bg-white border border-slate-200 shadow-xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Value at Risk</p>
                <p class="text-2xl font-bold font-mono text-rmsc-red mt-1">OMR {{ number_format((float) ($summary['value_at_risk'] ?? 0), 3) }}</p>
                <p class="text-xs text-slate-500 mt-0.5">{{ $summary['total_count'] ?? 0 }} batches affected</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </div>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="p-2.5 bg-white border border-slate-200 rounded-xl flex flex-wrap items-center gap-2">
        <!-- Search -->
        <div class="relative flex-1 min-w-[200px]">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search batch, SKU, product..." style="padding-left: 2.5rem !important;" class="w-full h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
            @if($search)
                <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            @endif
        </div>

        <!-- Branch -->
        <select wire:model.live="branch_id" style="max-width: 170px;" class="h-9 py-0 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate shrink-0">
            <option value="">All Branches</option>
            @foreach($branches as $b)
                <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
            @endforeach
        </select>

        <!-- Warehouse -->
        <select wire:model.live="warehouse_id" style="max-width: 170px;" class="h-9 py-0 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate shrink-0">
            <option value="">All Warehouses</option>
            @foreach($warehouses as $w)
                <option value="{{ $w->warehouse_id }}">{{ $w->warehouse_name }}</option>
            @endforeach
        </select>

        <!-- Category -->
        <select wire:model.live="category_id" style="max-width: 170px;" class="h-9 py-0 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate shrink-0">
            <option value="">All Categories</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->category_id }}">{{ $cat->category_name }}</option>
            @endforeach
        </select>

        <!-- Brand -->
        <select wire:model.live="brand_id" style="max-width: 160px;" class="h-9 py-0 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate shrink-0">
            <option value="">All Brands</option>
            @foreach($brands as $br)
                <option value="{{ $br->brand_id }}">{{ $br->brand_name }}</option>
            @endforeach
        </select>

        <!-- Status -->
        <select wire:model.live="status" style="max-width: 150px;" class="h-9 py-0 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate shrink-0">
            <option value="">All Statuses</option>
            <option value="EXPIRED">Expired</option>
            <option value="CRITICAL">Critical</option>
            <option value="WARNING">Warning</option>
            <option value="OK">OK</option>
            <option value="NONE">No Expiry</option>
        </select>

        @if($search || $branch_id || $warehouse_id || $category_id || $brand_id || $status)
            <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                <span>Clear</span>
            </button>
        @endif
    </div>

    <!-- Batches Table -->
    <div class="border border-slate-200 rounded-xl overflow-hidden bg-white shadow-xs">
        <table class="w-full text-left border-collapse text-xs" style="table-layout: fixed;">
            <colgroup>
                <col style="width:23%"><col style="width:17%"><col style="width:12%">
                <col style="width:12%"><col style="width:11%"><col style="width:12%"><col style="width:13%">
            </colgroup>
            <thead class="bg-slate-50/80 border-b border-slate-200 text-slate-500 font-semibold">
                <tr>
                    <th class="py-3 px-2">Batch &amp; Product</th>
                    <th class="py-3 px-2">Location</th>
                    <th class="py-3 px-2 text-right">On Hand / Value (OMR)</th>
                    <th class="py-3 px-2">Expiry</th>
                    <th class="py-3 px-2 text-center">Status</th>
                    <th class="py-3 px-2">Action Planned</th>
                    <th class="py-3 px-2 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-slate-700">
                @forelse($rows as $row)
                    @php
                        $expiry = $row->expiry_date ? \Carbon\Carbon::parse($row->expiry_date) : null;
                        $endsOn = $expiry ? $expiry->copy()->subDay()->toDateString() : '';
                        $badge = [
                            'EXPIRED'  => 'bg-red-100 text-red-800 border-red-200',
                            'CRITICAL' => 'bg-amber-100 text-amber-800 border-amber-200',
                            'WARNING'  => 'bg-yellow-100 text-yellow-800 border-yellow-200',
                            'OK'       => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                        ][$row->status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
                    @endphp
                    <tr wire:key="batch-{{ $row->batch_id }}" class="hover:bg-slate-50/80 transition align-top" style="overflow-wrap:anywhere;">
                        <td class="py-2.5 px-2">
                            <div class="font-semibold text-slate-900">{{ $row->product?->product_name }}</div>
                            <div class="font-mono text-[11px] text-slate-500"><strong>{{ $row->batch_number }}</strong> · {{ $row->product?->sku_code }}</div>
                            <div class="text-[11px] text-slate-400">{{ $row->category?->category_name ?? '-' }} / {{ $row->brand?->brand_name ?? '-' }}</div>
                        </td>
                        <td class="py-2.5 px-2 text-slate-600">
                            <div>{{ $row->warehouse?->warehouse_name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $row->branch?->branch_name }}</div>
                        </td>
                        <td class="py-2.5 px-2 text-right font-mono">
                            <div class="font-bold text-slate-900">{{ number_format((float) $row->quantity_on_hand, 0) }}</div>
                            <div class="text-[11px] text-slate-500">{{ number_format((float) $row->value, 3) }}</div>
                        </td>
                        <td class="py-2.5 px-2 font-mono">
                            <div class="text-slate-800">{{ $expiry?->format('Y-m-d') ?? 'None' }}</div>
                            @if($row->days_left !== null)
                                <div class="text-[11px] {{ $row->days_left < 0 ? 'text-red-700 font-bold' : ($row->days_left <= $critical_days ? 'text-amber-700 font-bold' : 'text-slate-500') }}">
                                    {{ $row->days_left < 0 ? abs($row->days_left).'d ago' : $row->days_left.'d left' }}
                                </div>
                            @endif
                        </td>
                        <td class="py-2.5 px-2 text-center">
                            <span class="inline-block px-1.5 py-0.5 text-[10px] font-bold rounded-full border {{ $badge }}">{{ $row->status ?: 'NONE' }}</span>
                        </td>
                        <td class="py-2.5 px-2">
                            @if($row->action)
                                <div class="inline-block px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200">{{ str_replace('_', ' ', $row->action) }}</div>
                                @if($row->action_note)
                                    <p class="text-[10px] text-slate-500 truncate" title="{{ $row->action_note }}">{{ $row->action_note }}</p>
                                @endif
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="py-2.5 px-2">
                            <div class="flex flex-wrap items-center justify-end gap-1">
                                @if($canEdit)
                                    <button wire:click="openPlanActionModal({{ $row->batch_id }})" type="button" title="Plan action" aria-label="Plan action" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                                    </button>
                                @endif
                                <a href="{{ route('promotions.index', ['create' => 1, 'product_id' => $row->product_id, 'type' => 'PERCENT_OFF', 'ends_on' => $endsOn]) }}" title="Create discount promotion" aria-label="Create discount promotion" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5a2 2 0 011.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/></svg>
                                </a>
                                <a href="{{ route('warehouse-inventory.batches', ['search' => $row->batch_number]) }}" title="View batch details" aria-label="View batch details" class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5s8.268 2.943 9.542 7c-1.274 4.057-5.065 7-9.542 7S3.732 16.057 2.458 12z"/></svg>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="py-8 text-center text-slate-400 font-medium">No stock batch records matching the selected filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if($rows->hasPages())
            <div class="px-4 py-3 border-t border-slate-100 bg-slate-50/50">
                {{ $rows->links() }}
            </div>
        @endif
    </div>

    <!-- Plan Action Modal -->
    <div x-show="showActionModal" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>

        <div class="flex min-h-screen items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl shadow-xl max-w-md w-full p-6 text-left overflow-hidden border border-slate-200">
                <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                    <h3 class="font-heading font-bold text-base text-slate-900">Plan Mitigation Action</h3>
                    <button wire:click="closePlanActionModal" type="button" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="mt-4 space-y-4">
                    <div>
                        <p class="text-xs text-slate-500 font-medium">Batch Number</p>
                        <p class="font-mono font-bold text-slate-900 text-sm">{{ $selected_batch_number }}</p>
                        <p class="text-xs text-slate-700 font-semibold">{{ $selected_product_name }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Planned Action <span class="text-red-500">*</span></label>
                        <select wire:model="action_type" class="w-full h-9 rounded-xl border border-slate-300 px-3 text-xs focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            <option value="DISCOUNT_PLANNED">Discount Planned</option>
                            <option value="TRANSFER_PLANNED">Transfer Planned</option>
                            <option value="DISPOSAL_PLANNED">Disposal Planned</option>
                        </select>
                        @error('action_type') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Action Note</label>
                        <textarea wire:model="action_note" rows="3" placeholder="Enter notes or plan instructions..." class="w-full rounded-xl border border-slate-300 p-2.5 text-xs focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red"></textarea>
                        @error('action_note') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mt-6 flex items-center justify-end gap-3 pt-3 border-t border-slate-200">
                    <button wire:click="closePlanActionModal" type="button" class="h-9 px-4 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 font-semibold text-xs transition cursor-pointer">
                        Cancel
                    </button>
                    <button wire:click="saveAction" type="button" class="h-9 px-4 rounded-xl bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs shadow-xs transition cursor-pointer">
                        Save Action Plan
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
