<div class="space-y-3">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-200/80 pb-3">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Master Data Lookups</h1>
            <p class="text-xs text-slate-500 mt-0.5">Manage classification codes, product categories, groups, agencies, and operational terms</p>
        </div>
        <div class="flex items-center flex-wrap gap-2">
            <!-- Download Template -->
            <button wire:click="downloadTemplate('xlsx')"
                    type="button"
                    class="h-9 px-3 border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                <span>Template</span>
            </button>

            <!-- Export -->
            <button wire:click="exportMaster('xlsx')"
                    type="button"
                    class="h-9 px-3 border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Export</span>
            </button>

            <!-- Bulk Import -->
            <button wire:click="openImportModal"
                    type="button"
                    class="h-9 px-3 border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
                <span>Bulk Import</span>
            </button>

            <!-- New Record -->
            <button wire:click="openCreateModal"
                    type="button"
                    class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                <span>Add Record</span>
            </button>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex items-center space-x-1 overflow-x-auto pb-1 border-b border-slate-200">
        @foreach($availableTabs as $key => $label)
            <button type="button"
                    wire:click="switchTab('{{ $key }}')"
                    class="px-3.5 py-2 text-xs font-semibold rounded-lg whitespace-nowrap transition cursor-pointer {{ $activeMasterType === $key ? 'bg-rmsc-red text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="flex flex-wrap items-center justify-between gap-2.5 bg-white p-2.5 rounded-2xl border border-slate-200/80 shadow-xs">
        <div class="relative flex-1 min-w-[200px] max-w-md">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
            <input type="text"
                   wire:model.live.debounce.300ms="search"
                   placeholder="Search by code or name..."
                   style="padding-left: 2.5rem !important;"
                   class="w-full h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition" />
            @if($search)
                <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            @endif
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <select wire:model.live="statusFilter"
                    class="h-9 py-0 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Statuses</option>
                <option value="active">Active Only</option>
                <option value="inactive">Inactive Only</option>
            </select>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 bg-slate-50/75 text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                        <th class="py-3 px-4">Code</th>
                        <th class="py-3 px-4">Name / Description</th>
                        @if($activeMasterType === 'categories')
                            <th class="py-3 px-4">Tax Code</th>
                            <th class="py-3 px-4">Inv GL</th>
                            <th class="py-3 px-4">Cost GL</th>
                            <th class="py-3 px-4">Sales GL</th>
                            <th class="py-3 px-4 text-right">POS Charge</th>
                            <th class="py-3 px-4 text-right">On-Trade Charge</th>
                        @elseif($activeMasterType === 'additional_expenses')
                            <th class="py-3 px-4">GL Code</th>
                            <th class="py-3 px-4 text-right">Percent</th>
                            <th class="py-3 px-4 text-center">Type</th>
                        @endif
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($records as $row)
                        <tr class="hover:bg-slate-50/60 transition">
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-800">
                                {{ $row->{$codeCol} }}
                            </td>
                            <td class="py-2.5 px-4 font-medium text-slate-900">
                                {{ $row->{$nameCol} }}
                            </td>
                            @if($activeMasterType === 'categories')
                                <td class="py-2.5 px-4">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-700">
                                        {{ $row->tax_code ?? '-' }}
                                    </span>
                                </td>
                                <td class="py-2.5 px-4 font-mono text-[11px] text-slate-600">{{ $row->inv_gl_code ?? '-' }}</td>
                                <td class="py-2.5 px-4 font-mono text-[11px] text-slate-600">{{ $row->cost_gl_code ?? '-' }}</td>
                                <td class="py-2.5 px-4 font-mono text-[11px] text-slate-600">{{ $row->sales_gl_code ?? '-' }}</td>
                                <td class="py-2.5 px-4 text-right font-mono text-[11px] text-slate-600">{{ number_format((float)($row->service_charge_pos_rate ?? 0), 4) }}</td>
                                <td class="py-2.5 px-4 text-right font-mono text-[11px] text-slate-600">{{ number_format((float)($row->service_charge_ontrade_rate ?? 0), 4) }}</td>
                            @elseif($activeMasterType === 'additional_expenses')
                                <td class="py-2.5 px-4 font-mono text-[11px] text-slate-600">{{ $row->gl_code ?? '-' }}</td>
                                <td class="py-2.5 px-4 text-right font-mono text-[11px] text-slate-600">{{ number_format((float)($row->percent_value ?? 0), 3) }}%</td>
                                <td class="py-2.5 px-4 text-center">
                                    @if($row->is_percentage)
                                        <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-semibold bg-blue-50 text-blue-700">Pct</span>
                                    @else
                                        <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">Fixed</span>
                                    @endif
                                </td>
                            @endif
                            <td class="py-2.5 px-4 text-center">
                                <button type="button"
                                        wire:click="toggleStatus({{ $row->{$pk} }})"
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold cursor-pointer transition {{ $row->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100' : 'bg-slate-100 text-slate-600 border border-slate-200 hover:bg-slate-200' }}">
                                    <span class="w-1.5 h-1.5 rounded-full mr-1.5 {{ $row->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                    {{ $row->is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </td>
                            <td class="py-2.5 px-4 text-right space-x-1">
                                <button type="button"
                                        wire:click="openEditModal({{ $row->{$pk} }})"
                                        class="p-1 text-slate-400 hover:text-slate-700 rounded-lg hover:bg-slate-100 transition cursor-pointer"
                                        title="Edit">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                    </svg>
                                </button>
                                <button type="button"
                                        wire:click="promptDelete({{ $row->{$pk} }}, '{{ $row->{$codeCol} }}', '{{ addslashes($row->{$nameCol}) }}')"
                                        class="p-1 text-rose-400 hover:text-rose-700 rounded-lg hover:bg-rose-50 transition cursor-pointer"
                                        title="Delete">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="py-8 text-center text-slate-400 text-xs">
                                No records found matching the criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($records->hasPages())
            <div class="p-3 border-t border-slate-200">
                {{ $records->links() }}
            </div>
        @endif
    </div>

    <!-- Create / Edit Modal -->
    <div x-data="{ open: @entangle('showModal') }"
         x-show="open"
         class="fixed inset-0 z-50 overflow-y-auto"
         style="display: none;"
         x-cloak>
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>

        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative w-full max-w-xl rounded-2xl bg-white shadow-2xl transition-all border border-slate-200">
                <!-- Modal Header -->
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-base font-bold text-slate-900 font-heading">
                        {{ $isEdit ? 'Edit ' . $availableTabs[$activeMasterType] : 'Add New ' . $availableTabs[$activeMasterType] }}
                    </h3>
                    <button type="button"
                            @click="open = false; $wire.set('showModal', false)"
                            class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 transition">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Modal Form -->
                <form wire:submit="save">
                    <div class="px-6 py-5 space-y-4 max-h-[75vh] overflow-y-auto">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Code *</label>
                                <input type="text"
                                       wire:model="form.code"
                                       class="w-full text-xs font-mono rounded-xl border border-slate-200 py-2 px-3 focus:outline-hidden focus:ring-2 focus:ring-rmsc-red/20 focus:border-rmsc-red transition"
                                       placeholder="e.g. 01" />
                                @if($currentDef->getCodeWidth() > 0)
                                    <p class="text-[10px] text-slate-400 mt-0.5">Numeric codes will be padded to {{ $currentDef->getCodeWidth() }} digits.</p>
                                @endif
                                @error('form.code')
                                    <span class="text-xs text-rose-600">{{ $message }}</span>
                                @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                                <div class="pt-2">
                                    <label class="inline-flex items-center cursor-pointer">
                                        <input type="checkbox" wire:model="form.is_active" class="sr-only peer">
                                        <div class="w-9 h-5 bg-slate-200 peer-focus:outline-hidden rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-500"></div>
                                        <span class="ml-2 text-xs font-medium text-slate-700">Active</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Name / Description *</label>
                            <input type="text"
                                   wire:model="form.name"
                                   class="w-full text-xs rounded-xl border border-slate-200 py-2 px-3 focus:outline-hidden focus:ring-2 focus:ring-rmsc-red/20 focus:border-rmsc-red transition"
                                   placeholder="Description..." />
                            @error('form.name')
                                <span class="text-xs text-rose-600">{{ $message }}</span>
                            @enderror
                        </div>

                        <!-- Categories Specific Fields -->
                        @if($activeMasterType === 'categories')
                            <div class="pt-2 border-t border-slate-100 space-y-3">
                                <div class="text-xs font-bold text-slate-600 uppercase tracking-wider">Accounting & Tax Mapping</div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Tax Code</label>
                                        <select wire:model="form.tax_code"
                                                class="w-full text-xs rounded-xl border border-slate-200 py-2 px-3 focus:outline-hidden focus:ring-2 focus:ring-rmsc-red/20 focus:border-rmsc-red transition">
                                            <option value="">None / Default</option>
                                            @foreach($taxRates as $tr)
                                                <option value="{{ $tr->tax_code }}">{{ $tr->tax_code }} ({{ $tr->tax_name }} - {{ $tr->rate_percent }}%)</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Inventory GL Code</label>
                                        <input type="text" wire:model="form.inv_gl_code" class="w-full text-xs font-mono rounded-xl border border-slate-200 py-2 px-3" placeholder="530001" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Cost GL Code</label>
                                        <input type="text" wire:model="form.cost_gl_code" class="w-full text-xs font-mono rounded-xl border border-slate-200 py-2 px-3" placeholder="150001" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Sales GL Code</label>
                                        <input type="text" wire:model="form.sales_gl_code" class="w-full text-xs font-mono rounded-xl border border-slate-200 py-2 px-3" placeholder="100100" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">POS Service Charge</label>
                                        <input type="number" step="0.0001" wire:model="form.service_charge_pos_rate" class="w-full text-xs font-mono rounded-xl border border-slate-200 py-2 px-3" placeholder="0.1500" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">On-Trade Service Charge</label>
                                        <input type="number" step="0.0001" wire:model="form.service_charge_ontrade_rate" class="w-full text-xs font-mono rounded-xl border border-slate-200 py-2 px-3" placeholder="0.1500" />
                                    </div>
                                </div>
                            </div>
                        @endif

                        <!-- Additional Expenses Specific Fields -->
                        @if($activeMasterType === 'additional_expenses')
                            <div class="pt-2 border-t border-slate-100 space-y-3">
                                <div class="text-xs font-bold text-slate-600 uppercase tracking-wider">Expense Calculation Settings</div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">GL Code</label>
                                        <input type="text" wire:model="form.gl_code" class="w-full text-xs font-mono rounded-xl border border-slate-200 py-2 px-3" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Percent Value (%)</label>
                                        <input type="number" step="0.001" wire:model="form.percent_value" class="w-full text-xs font-mono rounded-xl border border-slate-200 py-2 px-3" />
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2 pt-2 text-xs text-slate-700">
                                    <label class="flex items-center space-x-2">
                                        <input type="checkbox" wire:model="form.is_percentage" class="rounded border-slate-300 text-rmsc-red">
                                        <span>Is Percentage</span>
                                    </label>
                                    <label class="flex items-center space-x-2">
                                        <input type="checkbox" wire:model="form.is_reversal" class="rounded border-slate-300 text-rmsc-red">
                                        <span>Is Reversal</span>
                                    </label>
                                    <label class="flex items-center space-x-2">
                                        <input type="checkbox" wire:model="form.is_gross" class="rounded border-slate-300 text-rmsc-red">
                                        <span>Is Gross</span>
                                    </label>
                                    <label class="flex items-center space-x-2">
                                        <input type="checkbox" wire:model="form.is_distributed" class="rounded border-slate-300 text-rmsc-red">
                                        <span>Is Distributed</span>
                                    </label>
                                    <label class="flex items-center space-x-2">
                                        <input type="checkbox" wire:model="form.is_sales" class="rounded border-slate-300 text-rmsc-red">
                                        <span>Is Sales</span>
                                    </label>
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Modal Footer -->
                    <div class="flex items-center justify-end space-x-3 border-t border-slate-100 bg-slate-50/50 px-6 py-4 rounded-b-2xl">
                        <button type="button"
                                @click="open = false; $wire.set('showModal', false)"
                                class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-100 transition cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit"
                                class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">
                            Save Record
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div x-data="{ open: @entangle('showDeleteModal') }"
         x-show="open"
         class="fixed inset-0 z-50 overflow-y-auto"
         style="display: none;"
         x-cloak>
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"></div>

        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative w-full max-w-md rounded-2xl bg-white shadow-2xl transition-all border border-slate-200 p-6 space-y-4">
                <div class="w-10 h-10 rounded-full bg-rose-50 text-rose-600 flex items-center justify-center">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900 font-heading">Delete {{ $availableTabs[$activeMasterType] }} Record?</h3>
                    <p class="text-xs text-slate-500 mt-1">
                        Are you sure you want to delete <span class="font-bold text-slate-800">{{ $deletingCode }} - {{ $deletingName }}</span>? This action cannot be undone.
                    </p>
                </div>
                <div class="flex items-center justify-end space-x-2 pt-2">
                    <button type="button"
                            @click="open = false; $wire.set('showDeleteModal', false)"
                            class="px-3.5 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-100 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="button"
                            wire:click="confirmDelete"
                            class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">
                        Yes, Delete
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Import Modal Component -->
    <x-bulk-import-modal :masterLabel="$availableTabs[$activeMasterType]" />
</div>
