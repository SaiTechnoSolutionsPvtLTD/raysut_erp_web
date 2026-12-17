<div class="space-y-6" style="padding-bottom: 5rem;">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Bank Accounts</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Configure bank accounts and link each one to an active posting Asset GL account</p>
        </div>

        <div class="flex items-center gap-2 shrink-0 flex-wrap">
            <div class="relative w-52">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search bank, account, GL..."
                       style="padding-left: 2.5rem !important;"
                       class="w-52 h-9 !pl-10 pr-8 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
            </div>

            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Status</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>

            @if($search || $status_filter !== '')
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200/80 text-slate-600 text-xs font-medium rounded-xl cursor-pointer">
                    Clear
                </button>
            @endif

            @can('create', App\Models\BankAccount::class)
                <button wire:click="openCreateModal"
                        type="button"
                        class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Add Bank Account</span>
                </button>
            @endcan
        </div>
    </div>

    @if($actionError)
        <div class="p-3.5 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">
            {{ $actionError }}
        </div>
    @endif

    <!-- Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Bank Name</th>
                        <th class="py-3 px-4">Branch</th>
                        <th class="py-3 px-4">Account No / IBAN</th>
                        <th class="py-3 px-4 text-center">Currency</th>
                        <th class="py-3 px-4">GL Account</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($banks as $b)
                        @php
                            $inUse = isset($inUseGlIds[$b->gl_account_id]);
                        @endphp
                        <tr wire:key="bank-{{ $b->bank_account_id }}" class="hover:bg-slate-50/60 transition">
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-900">{{ $b->bank_name }}</div>
                                @if($b->chequeTemplate)
                                    <span class="inline-flex items-center mt-0.5 px-2 py-0.5 rounded bg-indigo-50 border border-indigo-200 text-[10px] font-semibold text-indigo-700">
                                        Template: {{ $b->chequeTemplate->template_name }}
                                    </span>
                                @elseif(! empty($b->cheque_layout))
                                    <span class="inline-flex items-center mt-0.5 px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-[10px] font-semibold text-amber-800">
                                        Legacy layout
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-slate-600">{{ $b->branch_name ?: '—' }}</td>
                            <td class="py-3 px-4">
                                <div class="font-mono font-bold text-slate-800">{{ $b->account_no }}</div>
                                @if($b->iban)
                                    <div class="font-mono text-[10px] text-slate-400 mt-0.5">{{ $b->iban }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center font-mono font-bold">{{ $b->currency_code }}</td>
                            <td class="py-3 px-4">
                                @if($b->glAccount)
                                    <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[11px] font-bold text-slate-800">{{ $b->glAccount->account_code }}</span>
                                    <span class="ml-1 text-slate-700">{{ $b->glAccount->account_name }}</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                @can('update', $b)
                                    <button type="button"
                                            wire:click="confirmToggleStatus({{ $b->bank_account_id }})"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold cursor-pointer {{ $b->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $b->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        {{ $b->is_active ? 'Active' : 'Inactive' }}
                                    </button>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $b->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                        {{ $b->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                @endcan
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end space-x-1">
                                    @can('update', $b)
                                        @if(! empty($b->cheque_layout) && ! $b->cheque_template_id)
                                            <button type="button"
                                                    wire:click="convertToTemplate({{ $b->bank_account_id }})"
                                                    class="px-2 py-1 text-[10px] font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg transition cursor-pointer"
                                                    title="Convert legacy layout into a reusable Cheque Template">
                                                Convert to template
                                            </button>
                                        @endif
                                        <button type="button"
                                                wire:click="openLayoutModal({{ $b->bank_account_id }})"
                                                class="p-1.5 text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition cursor-pointer"
                                                title="Cheque Print Layout">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                        </button>
                                        <button type="button"
                                                wire:click="openEditModal({{ $b->bank_account_id }})"
                                                class="p-1.5 text-slate-500 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition cursor-pointer"
                                                title="Edit Bank Account">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                    @endcan
                                    @can('delete', $b)
                                        <button type="button"
                                                wire:click="confirmDelete({{ $b->bank_account_id }})"
                                                class="p-1.5 {{ $inUse ? 'text-slate-300 hover:text-slate-500' : 'text-slate-400 hover:text-red-600 hover:bg-red-50' }} rounded-lg transition cursor-pointer"
                                                title="{{ $inUse ? 'GL account has ledger lines' : 'Delete Bank Account' }}">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-slate-400">No bank accounts configured yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($banks->hasPages())
            <div class="p-4 border-t border-slate-200/80">{{ $banks->links() }}</div>
        @endif
    </div>

    <!-- Create / Edit Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 class="bg-white rounded-2xl max-w-lg w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base">{{ $isEdit ? 'Edit Bank Account' : 'Add Bank Account' }}</h3>
                    <button type="button" wire:click="closeModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="save" class="p-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Bank Name *</label>
                            {{-- Letters, spaces and . & ' - ( ) , only --}}
                            <input type="text" wire:model="bank_name"
                                   maxlength="100"
                                   autocomplete="off"
                                   x-data
                                   x-on:input="const v = $el.value.replace(/[^A-Za-z\s.&'\-(),]/g, ''); if (v !== $el.value) { $el.value = v; $el.dispatchEvent(new Event('input', { bubbles: true })); }"
                                   placeholder="e.g. Bank Muscat" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('bank_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Branch Name</label>
                            {{-- Letters, digits, spaces and . & ' - ( ) , only --}}
                            <input type="text" wire:model="branch_name"
                                   maxlength="100"
                                   autocomplete="off"
                                   x-data
                                   x-on:input="const v = $el.value.replace(/[^A-Za-z0-9\s.&'\-(),]/g, ''); if (v !== $el.value) { $el.value = v; $el.dispatchEvent(new Event('input', { bubbles: true })); }"
                                   placeholder="e.g. Ruwi Corporate" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('branch_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Account No *</label>
                            {{-- Digits only --}}
                            <input type="text" wire:model="account_no"
                                   inputmode="numeric"
                                   pattern="[0-9]*"
                                   maxlength="20"
                                   autocomplete="off"
                                   x-data
                                   x-on:keydown="if (event.key.length === 1 && !/[0-9]/.test(event.key) && !event.ctrlKey && !event.metaKey) event.preventDefault()"
                                   x-on:input="const v = $el.value.replace(/\D/g, ''); if (v !== $el.value) { $el.value = v; $el.dispatchEvent(new Event('input', { bubbles: true })); }"
                                   placeholder="e.g. 030101234567001" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono font-bold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('account_no') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">IBAN</label>
                            {{-- Letters + digits only, auto uppercase --}}
                            <input type="text" wire:model="iban"
                                   maxlength="34"
                                   autocomplete="off"
                                   style="text-transform: uppercase;"
                                   x-data
                                   x-on:keydown="if (event.key.length === 1 && !/[A-Za-z0-9]/.test(event.key) && !event.ctrlKey && !event.metaKey) event.preventDefault()"
                                   x-on:input="const v = $el.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase(); if (v !== $el.value) { $el.value = v; $el.dispatchEvent(new Event('input', { bubbles: true })); }"
                                   placeholder="e.g. OM23..." class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono font-bold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('iban') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Currency *</label>
                            <select wire:model="currency_code" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                                @foreach($currencies as $cur)
                                    <option value="{{ $cur->currency_code }}">{{ $cur->currency_code }} — {{ $cur->currency_name }}</option>
                                @endforeach
                            </select>
                            @error('currency_code') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">GL Account (Asset Posting) *</label>
                            <x-searchable-select
                                wire:model="gl_account_id"
                                :options="$glOptions"
                                placeholder="Select Asset GL Account..."
                                emptyText="No unused active posting asset accounts"
                                class="w-full h-9 rounded-xl" />
                            @error('gl_account_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">Cheque Print Template</label>
                            <a href="{{ route('finance.cheque-templates') }}" class="text-[11px] font-semibold text-indigo-600 hover:underline">Manage Templates</a>
                        </div>
                        <select wire:model="cheque_template_id" class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                            <option value="">— No Template Assigned (Legacy / Default) —</option>
                            @foreach($chequeTemplates as $tpl)
                                <option value="{{ $tpl->template_id }}">{{ $tpl->template_name }} ({{ $tpl->bank_name }}{{ $tpl->branch_name ? ' - ' . $tpl->branch_name : '' }})</option>
                            @endforeach
                        </select>
                        @error('cheque_template_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="inline-flex items-center cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                            <span class="ml-2 text-xs font-semibold text-slate-700">Active Status</span>
                        </label>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            {{ $isEdit ? 'Update Bank Account' : 'Save Bank Account' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Delete Confirmation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showDeleteModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden w-full mx-auto"
                 style="max-width: 400px;">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full bg-red-100 text-red-600 flex items-center justify-center mx-auto mb-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">Delete Bank Account?</h3>
                    <p class="text-xs text-slate-500 mb-6">Are you sure you want to delete <span class="font-semibold text-slate-800">{{ $deletingLabel }}</span>?</p>

                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="$wire.set('showDeleteModal', false)" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="button" wire:click="executeDelete" class="px-5 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold text-xs rounded-xl shadow-md cursor-pointer">Delete</button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- Status Change Confirmation Modal -->
    @include('livewire.finance.partials.bank-cheque-layout-modal')
    <template x-teleport="body">
        <div x-show="$wire.showToggleStatusModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden w-full mx-auto"
                 style="max-width: 400px;"
                 role="alertdialog" aria-modal="true">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-4 {{ $togglingNextActive ? 'bg-emerald-100 text-emerald-600' : 'bg-amber-100 text-amber-600' }}">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1">{{ $togglingNextActive ? 'Activate Bank Account?' : 'Deactivate Bank Account?' }}</h3>
                    <p class="text-xs text-slate-500 mb-6">Are you sure you want to {{ $togglingNextActive ? 'activate' : 'deactivate' }} <span class="font-semibold text-slate-800">{{ $togglingLabel }}</span>?</p>

                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" wire:click="closeToggleStatusModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="button" wire:click="executeToggleStatus" class="px-5 py-2 text-white font-semibold text-xs rounded-xl shadow-md cursor-pointer {{ $togglingNextActive ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-amber-600 hover:bg-amber-700' }}">
                            {{ $togglingNextActive ? 'Activate' : 'Deactivate' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>