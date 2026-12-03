<div x-data="{
        open: @entangle('showModal'),
        confirmDialog: { show: false, type: '', id: null, itemName: '', busy: false },
        confirmConfigs: {
            deactivate_tax: {
                method: 'toggleTaxStatus',
                title: 'Deactivate Tax Rate?',
                button: 'Yes, Deactivate Rate',
                tone: 'amber',
                hint: 'Inactive tax rates will no longer be selectable when creating products or issuing quotations and invoices.'
            },
            activate_tax: {
                method: 'toggleTaxStatus',
                title: 'Activate Tax Rate?',
                button: 'Yes, Activate Rate',
                tone: 'emerald',
                hint: 'The tax rate will immediately become active and available for product assignments and calculation.'
            },
            set_default: {
                method: 'setAsDefault',
                title: 'Set as Default VAT Rate?',
                button: 'Yes, Set as Default',
                tone: 'amber',
                hint: 'This tax rate will automatically apply as the system default across the ERP. Any current default rate will be replaced.'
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

    <!-- Single Row Header Banner (Title, Search, Filters & Action Button) -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <!-- Title & Subtitle -->
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Tax & VAT Setup</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Configure Sultanate of Oman VAT (5%), Zero-Rated supplies, exemptions, and excise duties</p>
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
                       placeholder="Search name, code..."
                       style="padding-left: 2.5rem !important;"
                       class="w-52 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
                @if($search)
                    <button wire:click="$set('search', '')" type="button" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer" title="Clear search">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                @endif
            </div>

            <!-- Tax Type Filter -->
            <select wire:model.live="typeFilter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Categories</option>
                <option value="STANDARD">Standard VAT</option>
                <option value="ZERO_RATED">Zero-Rated VAT</option>
                <option value="EXEMPT">Exempt</option>
                <option value="EXCISE">Excise Tax</option>
                <option value="CUSTOMS_DUTY">Customs Duty</option>
            </select>

            <!-- Status Filter -->
            <select wire:model.live="statusFilter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-9 cursor-pointer truncate">
                <option value="">All Statuses</option>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>

            <!-- Clear Filters Button -->
            @if($search || $typeFilter !== '' || $statusFilter !== '')
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 hover:text-slate-900 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer shrink-0" title="Clear filters">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Clear</span>
                </button>
            @endif

            <!-- Add Tax Rate Button -->
            @if(auth()->user()?->hasPermission('Master Data', 'CREATE') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
                <button wire:click="openCreateModal" type="button" class="h-9 px-3 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1 shrink-0 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Add Tax Rate</span>
                </button>
            @endif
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

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-slate-50 uppercase text-xs font-semibold text-slate-500 border-b border-slate-200/80">
                    <tr>
                        <th class="px-6 py-3.5">Tax Name & Code</th>
                        <th class="px-6 py-3.5">Category</th>
                        <th class="px-6 py-3.5 text-right">Rate %</th>
                        <th class="px-6 py-3.5">VAT Accounts</th>
                        <th class="px-6 py-3.5">Effective Period</th>
                        <th class="px-6 py-3.5 text-center">Default</th>
                        <th class="px-6 py-3.5 text-center">Products Linked</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    @forelse($taxRates as $tax)
                        <tr wire:key="tax-row-{{ $tax->tax_rate_id }}" class="hover:bg-slate-50/60 transition group">
                            <!-- Name & Code -->
                            <td class="px-6 py-4">
                                <div class="font-semibold text-slate-900 text-xs flex items-center gap-2">
                                    <span>{{ $tax->tax_name }}</span>
                                    @if($tax->is_default)
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200" title="System Default VAT Rate">
                                            <svg class="w-3 h-3 fill-current text-amber-500" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                                            DEFAULT
                                        </span>
                                    @endif
                                </div>
                                <div class="text-[11px] font-mono text-slate-400 mt-0.5">
                                    {{ $tax->tax_code ?: 'NO-CODE' }}
                                    @if($tax->description)
                                        <span class="text-slate-300 font-sans mx-1">•</span>
                                        <span class="text-slate-500 font-sans">{{ Str::limit($tax->description, 40) }}</span>
                                    @endif
                                </div>
                            </td>

                            <!-- Category Pill -->
                            <td class="px-6 py-4">
                                @php
                                    $typeStyles = [
                                        'STANDARD' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'VAT' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'ZERO_RATED' => 'bg-blue-50 text-blue-700 border-blue-200',
                                        'EXEMPT' => 'bg-slate-100 text-slate-700 border-slate-200',
                                        'EXCISE' => 'bg-amber-50 text-amber-800 border-amber-200',
                                        'CUSTOMS_DUTY' => 'bg-purple-50 text-purple-700 border-purple-200',
                                    ];
                                    $typeLabels = [
                                        'STANDARD' => 'Standard VAT',
                                        'VAT' => 'Standard VAT',
                                        'ZERO_RATED' => 'Zero-Rated VAT',
                                        'EXEMPT' => 'Exempt',
                                        'EXCISE' => 'Excise Tax',
                                        'CUSTOMS_DUTY' => 'Customs Duty',
                                    ];
                                    $badge = $typeStyles[$tax->tax_type] ?? 'bg-slate-50 text-slate-700 border-slate-200';
                                    $label = $typeLabels[$tax->tax_type] ?? $tax->tax_type;
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ $badge }}">
                                    {{ $label }}
                                </span>
                            </td>

                            <!-- Rate % -->
                            <td class="px-6 py-4 font-mono font-bold text-xs text-slate-900 text-right">
                                {{ number_format($tax->rate_percent, 2) }}%
                            </td>

                            <!-- VAT Output / Input Accounts -->
                            <td class="px-6 py-4 text-[11px] text-slate-600">
                                <div>
                                    <span class="font-semibold text-slate-500">Out:</span>
                                    @if($tax->outputAccount)
                                        <span class="font-mono text-slate-800">{{ $tax->outputAccount->account_code }}</span>
                                        <span class="text-slate-500">{{ Str::limit($tax->outputAccount->account_name, 22) }}</span>
                                    @else
                                        <span class="text-slate-400">Default</span>
                                    @endif
                                </div>
                                <div class="mt-0.5">
                                    <span class="font-semibold text-slate-500">In:</span>
                                    @if($tax->inputAccount)
                                        <span class="font-mono text-slate-800">{{ $tax->inputAccount->account_code }}</span>
                                        <span class="text-slate-500">{{ Str::limit($tax->inputAccount->account_name, 22) }}</span>
                                    @else
                                        <span class="text-slate-400">Default</span>
                                    @endif
                                </div>
                            </td>

                            <!-- Effective Period -->
                            <td class="px-6 py-4 font-mono text-xs text-slate-600">
                                <div>From: {{ $tax->effective_from ? $tax->effective_from->format('d M Y') : '—' }}</div>
                                <div class="text-[10px] text-slate-400">
                                    To: {{ $tax->effective_to ? $tax->effective_to->format('d M Y') : 'Indefinite' }}
                                </div>
                            </td>

                            <!-- Default Star / Set Default Button -->
                            <td class="px-6 py-4 text-center">
                                @if($tax->is_default)
                                    <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-amber-50 text-amber-600 border border-amber-200" title="System default rate">
                                        <svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                                    </span>
                                @elseif($tax->is_active && (auth()->user()?->hasPermission('Master Data', 'EDIT') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin')))
                                    <button type="button"
                                            @click="askConfirm('set_default', {{ $tax->tax_rate_id }}, @js($tax->tax_name . ' (' . number_format($tax->rate_percent, 2) . '%)'))"
                                            class="inline-flex items-center justify-center w-6 h-6 rounded-full text-slate-300 hover:text-amber-500 hover:bg-amber-50 border border-transparent hover:border-amber-200 transition cursor-pointer"
                                            title="Click to set as system default VAT rate">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>
                                    </button>
                                @else
                                    <span class="text-slate-300 font-mono text-xs">—</span>
                                @endif
                            </td>

                            <!-- Products Count -->
                            <td class="px-6 py-4 text-center">
                                @if($tax->products_count > 0)
                                    <span class="inline-flex items-center gap-1 font-mono text-xs font-bold text-slate-800 bg-slate-100 px-2 py-0.5 rounded-full">
                                        {{ $tax->products_count }}
                                    </span>
                                @else
                                    <span class="font-mono text-xs text-slate-400">0</span>
                                @endif
                            </td>

                            <!-- Status Pill -->
                            <td class="px-6 py-4">
                                @if($tax->is_active)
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

                            <!-- Actions -->
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end space-x-1">
                                    <!-- Status Toggle with Confirmation Dialog -->
                                    @if(auth()->user()?->hasPermission('Master Data', 'EDIT') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
                                        <button type="button"
                                                @click="askConfirm('{{ $tax->is_active ? 'deactivate_tax' : 'activate_tax' }}', {{ $tax->tax_rate_id }}, @js($tax->tax_name . ' (' . number_format($tax->rate_percent, 2) . '%)'))"
                                                class="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition cursor-pointer"
                                                title="{{ $tax->is_active ? 'Deactivate Tax Rate' : 'Activate Tax Rate' }}">
                                            @if($tax->is_active)
                                                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            @else
                                                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            @endif
                                        </button>

                                        <!-- Edit Button -->
                                        <button type="button"
                                                wire:click="editTax({{ $tax->tax_rate_id }})"
                                                class="p-1.5 text-slate-400 hover:text-slate-800 hover:bg-slate-100 rounded-lg transition cursor-pointer"
                                                title="Edit Tax Rate">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                    @endif

                                    <!-- Delete Button -->
                                    @if(auth()->user()?->hasPermission('Master Data', 'DELETE') || auth()->user()?->hasRole('Super Admin') || auth()->user()?->hasRole('HQ Admin') || auth()->user()?->hasRole('Branch Admin'))
                                        <button type="button"
                                                wire:click="confirmDeleteTax({{ $tax->tax_rate_id }})"
                                                class="p-1.5 text-slate-400 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition cursor-pointer"
                                                title="Delete Tax Rate">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center text-slate-500">
                                <div class="flex flex-col items-center justify-center">
                                    <svg class="w-10 h-10 text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                    <p class="text-sm font-semibold text-slate-700">No tax rates defined.</p>
                                    <p class="text-xs text-slate-400 mt-1">Configure statutory VAT, Zero-Rated, or Exempt classifications.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-slate-200/80">
            {{ $taxRates->links() }}
        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- MODAL: CREATE / EDIT TAX RATE                                             --}}
    {{-- ========================================================================= --}}
    <template x-teleport="body">
        <div x-show="open"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
             style="display: none;">
            <div @click.away="open = false"
                 class="bg-white rounded-2xl w-full mx-auto shadow-2xl border border-slate-200 flex flex-col"
                 style="max-width: 540px; max-height: 90vh;">

                <!-- Modal Header -->
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between rounded-t-2xl shrink-0">
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">
                            {{ $tax_rate_id ? 'Edit Tax / VAT Rate' : 'Create Tax / VAT Rate' }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Configure statutory percentage and applicable validity window</p>
                    </div>
                    <button type="button" @click="open = false" class="text-slate-400 hover:text-slate-600 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Form Body -->
                <form wire:submit.prevent="saveTax" id="taxForm" class="p-6 space-y-4 overflow-y-auto flex-1">
                    @if($tax_rate_id && $products_linked_count > 0)
                        <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 flex items-start space-x-2">
                            <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            <div>
                                <span class="font-bold">Rate currently assigned to {{ $products_linked_count }} product(s).</span>
                                Changing the percentage rate will affect future tax calculations on new transactions for these items. Existing finalized sales orders and invoices retain historical calculations.
                            </div>
                        </div>
                    @endif

                    <!-- Tax Name & Code -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                Tax Name <span class="text-rmsc-red">*</span>
                            </label>
                            <input type="text"
                                   wire:model="tax_name"
                                   placeholder="e.g. Standard VAT 5%"
                                   class="w-full h-9 rounded-xl border border-slate-200 text-xs font-medium focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                            @error('tax_name') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                Tax Code
                            </label>
                            <input type="text"
                                   wire:model="tax_code"
                                   placeholder="e.g. VAT5"
                                   class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono uppercase focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                            @error('tax_code') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Category & Rate % -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                Category <span class="text-rmsc-red">*</span>
                            </label>
                            <select wire:model="tax_type" class="min-w-0 w-full h-9 rounded-xl border border-slate-200 pl-3 pr-9 truncate text-xs font-medium focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                                <option value="STANDARD">Standard VAT</option>
                                <option value="ZERO_RATED">Zero-Rated VAT (0%)</option>
                                <option value="EXEMPT">Exempt (0%)</option>
                                <option value="EXCISE">Excise Tax</option>
                                <option value="CUSTOMS_DUTY">Customs Duty</option>
                                <option value="OTHER">Other Surcharge</option>
                            </select>
                            @error('tax_type') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                Rate Percentage (%) <span class="text-rmsc-red">*</span>
                            </label>
                            <div class="relative">
                                <input type="number"
                                       step="0.01"
                                       min="0"
                                       max="100"
                                       wire:model="rate_percent"
                                       placeholder="5.00"
                                       class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono font-semibold focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 pr-8">
                                <span class="absolute inset-y-0 right-0 pr-3 flex items-center text-xs font-mono text-slate-400 pointer-events-none">%</span>
                            </div>
                            @error('rate_percent') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- VAT Output & Input Accounts -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                VAT Output Account
                            </label>
                            <x-searchable-select
                                wire:model="output_account_id"
                                :options="$accountOptions"
                                placeholder="Use Default VAT Account"
                                emptyText="No matching active accounts"
                                class="w-full h-9 rounded-xl" />
                            @error('output_account_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                VAT Input Account
                            </label>
                            <x-searchable-select
                                wire:model="input_account_id"
                                :options="$accountOptions"
                                placeholder="Use Default VAT Account"
                                emptyText="No matching active accounts"
                                class="w-full h-9 rounded-xl" />
                            @error('input_account_id') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Effective From & To Dates -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                Effective From <span class="text-rmsc-red">*</span>
                            </label>
                            <input type="date"
                                   wire:model="effective_from"
                                   class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                            @error('effective_from') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                Effective To <span class="text-slate-400 font-normal text-[10px]">(Optional)</span>
                            </label>
                            <input type="date"
                                   wire:model="effective_to"
                                   class="w-full h-9 rounded-xl border border-slate-200 text-xs font-mono focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                            <span class="text-[10px] text-slate-400 mt-0.5 block">Leave empty for indefinite validity.</span>
                            @error('effective_to') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Description -->
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                            Description / Regulatory Reference
                        </label>
                        <input type="text"
                               wire:model="description"
                               placeholder="e.g. Oman VAT Royal Decree No. 121/2020"
                               class="w-full h-9 rounded-xl border border-slate-200 text-xs focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                        @error('description') <span class="text-xs text-rmsc-red mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <!-- Toggles: Is Default & Is Active -->
                    <div class="pt-2 space-y-2.5 border-t border-slate-100">
                        <div class="flex items-center gap-2.5">
                            <input type="checkbox" id="tax_is_default" wire:model="is_default" class="w-4 h-4 text-rmsc-red rounded border-slate-300 focus:ring-rmsc-red">
                            <label for="tax_is_default" class="text-xs font-semibold text-slate-700 cursor-pointer">
                                Set as Default VAT Rate (automatically applied to new products)
                            </label>
                        </div>
                        <div class="flex items-center gap-2.5">
                            <input type="checkbox" id="tax_is_active" wire:model="is_active" class="w-4 h-4 text-rmsc-red rounded border-slate-300 focus:ring-rmsc-red">
                            <label for="tax_is_active" class="text-xs font-semibold text-slate-700 cursor-pointer">
                                Active Tax Rate (eligible for product assignment and document calculations)
                            </label>
                        </div>
                    </div>
                </form>

                <!-- Modal Sticky Footer -->
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end space-x-3 rounded-b-2xl shrink-0">
                    <button type="button" @click="open = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" form="taxForm" wire:loading.attr="disabled" wire:target="saveTax" class="px-5 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                        {{ $tax_rate_id ? 'Update Tax Rate' : 'Save Tax Rate' }}
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- ========================================================================= --}}
    {{-- MODAL: CONFIRMATION DIALOG (Deactivate, Activate, Set Default - 400px)     --}}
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
                             'bg-amber-100 text-amber-600': confirmConfigs[confirmDialog.type]?.tone === 'amber',
                             'bg-red-100 text-rmsc-red': confirmConfigs[confirmDialog.type]?.tone === 'rose'
                         }">
                        <svg x-show="confirmDialog.type === 'deactivate_tax'" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                        <svg x-show="confirmDialog.type === 'activate_tax'" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <svg x-show="confirmDialog.type === 'set_default'" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>
                    </div>

                    <h3 class="text-base font-bold text-slate-900 mb-1" x-text="confirmConfigs[confirmDialog.type]?.title"></h3>
                    <p class="text-xs text-slate-500">
                        <template x-if="confirmDialog.type === 'deactivate_tax'">
                            <span>Are you sure you want to deactivate <span class="font-bold text-slate-800" x-text="confirmDialog.itemName"></span>?</span>
                        </template>
                        <template x-if="confirmDialog.type === 'activate_tax'">
                            <span>Are you sure you want to activate <span class="font-bold text-slate-800" x-text="confirmDialog.itemName"></span>?</span>
                        </template>
                        <template x-if="confirmDialog.type === 'set_default'">
                            <span>Are you sure you want to set <span class="font-bold text-slate-800" x-text="confirmDialog.itemName"></span> as the system default tax rate?</span>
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
                                    'bg-amber-600 hover:bg-amber-700': confirmConfigs[confirmDialog.type]?.tone === 'amber',
                                    'bg-rmsc-red hover:bg-rmsc-red-dark': confirmConfigs[confirmDialog.type]?.tone === 'rose'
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
    {{-- MODAL: DELETE CONFIRMATION (400px centered)                               --}}
    {{-- ========================================================================= --}}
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
            <div @click.away="$wire.set('showDeleteModal', false)"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden transform transition-all w-full mx-auto"
                 style="max-width: 400px;">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full {{ $taxToDeleteInUse ? 'bg-amber-100 text-amber-600' : 'bg-red-100 text-rmsc-red' }} mx-auto flex items-center justify-center mb-4">
                        @if($taxToDeleteInUse)
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        @else
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        @endif
                    </div>

                    <h3 class="text-base font-bold text-slate-900 mb-1">
                        {{ $taxToDeleteInUse ? 'Cannot Delete Tax Rate' : 'Delete Tax Rate?' }}
                    </h3>

                    @if($taxToDeleteInUse)
                        <p class="text-xs text-slate-600 mb-2">
                            Rate <span class="font-bold text-slate-800">{{ $taxToDeleteName }}</span> is assigned to <span class="font-bold text-slate-800">{{ $taxToDeleteCount }} product(s)</span> and cannot be deleted.
                        </p>
                        <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2.5 mb-6">
                            Recommendation: Deactivate this tax rate instead. Inactive rates are hidden from new product dropdowns but preserve financial audit trails.
                        </p>
                        <div class="flex items-center justify-center space-x-3">
                            <button type="button" @click="$wire.set('showDeleteModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 rounded-xl transition cursor-pointer">
                                Close
                            </button>
                            <button type="button" wire:click="deactivateTax({{ $taxToDeleteId }})" wire:loading.attr="disabled" class="px-4 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                                Deactivate Tax Rate
                            </button>
                        </div>
                    @else
                        <p class="text-xs text-slate-500 mb-6">
                            Are you sure you want to delete <span class="font-bold text-slate-800">{{ $taxToDeleteName }}</span>? This action cannot be undone.
                        </p>
                        <div class="flex items-center justify-center space-x-3">
                            <button type="button" @click="$wire.set('showDeleteModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200/80 rounded-xl transition cursor-pointer">
                                Cancel
                            </button>
                            <button type="button" wire:click="executeDeleteTax" wire:loading.attr="disabled" class="px-4 py-2 text-xs font-semibold text-white bg-rmsc-red hover:bg-rmsc-red-dark rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50">
                                Yes, Delete
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </template>
</div>
