<div class="space-y-5 pt-0" style="padding-bottom: 8rem;"
     x-data="{
        cf: { show: false, title: '', msg: '', btn: '', run: null },
        ask(title, msg, btn, run) { this.cf = { show: true, title: title, msg: msg, btn: btn, run: run } },
        go() { const r = this.cf.run; this.cf.show = false; if (r) r(); }
     }"
     @keydown.escape.window="if (cf.show) { cf.show = false }">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Account Mapping</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Configure default general ledger posting accounts per module and VAT tax rate</p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if(! $this->canEdit)
                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                    Read-only (EDIT permission required)
                </span>
            @endif
        </div>
    </div>

    <!-- Module Mapping Cards -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        @foreach($modules as $moduleCode => $meta)
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden flex flex-col justify-between">
                <div>
                    <!-- Card Header -->
                    <div class="px-5 py-3.5 bg-slate-50/75 border-b border-slate-200/80 flex items-center justify-between gap-3">
                        <div>
                            <h2 class="font-heading font-bold text-sm text-slate-900">{{ $meta['label'] }}</h2>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ $meta['description'] }}</p>
                        </div>
                        <span class="px-2 py-0.5 rounded-md font-mono text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200 shrink-0">
                            {{ $moduleCode }}
                        </span>
                    </div>

                    <!-- Card Body -->
                    <div class="p-5 space-y-4">
                        @foreach($meta['keys'] as $key)
                            @php
                                $options = $optionsForKey[$key] ?? collect();
                                $allowedTypesText = implode(' / ', $keyAllowedTypes[$key] ?? []);
                            @endphp
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-xs font-semibold text-slate-700">
                                        {{ $keyLabels[$key] ?? $key }}
                                    </label>
                                    <span class="text-[10px] font-mono font-semibold text-slate-400">
                                        {{ $key }} ({{ $allowedTypesText }})
                                    </span>
                                </div>
                                <select wire:model="moduleMappings.{{ $moduleCode }}.{{ $key }}"
                                        @if(! $this->canEdit) disabled @endif
                                        class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition disabled:bg-slate-50 disabled:text-slate-500">
                                    <option value="">-- Select Account --</option>
                                    @foreach($options as $acc)
                                        <option value="{{ $acc->account_id }}">
                                            {{ $acc->account_code }} — {{ $acc->account_name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error("moduleMappings.{$moduleCode}.{$key}")
                                    <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Card Footer -->
                @if($this->canEdit)
                    <div class="px-5 py-3 bg-slate-50/75 border-t border-slate-200/80 flex items-center justify-end">
                        <button type="button"
                                @click="ask(
                                    @js('Save ' . $meta['label'] . ' mappings?'),
                                    @js('Default general ledger posting accounts for ' . $meta['label'] . ' will be updated immediately.'),
                                    'Save Mappings',
                                    () => $wire.saveModule('{{ $moduleCode }}')
                                )"
                                wire:loading.attr="disabled"
                                wire:target="saveModule('{{ $moduleCode }}')"
                                class="h-9 px-4 bg-rmsc-red hover:bg-rmsc-red-dark disabled:opacity-60 disabled:cursor-not-allowed text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                            <svg wire:loading.remove wire:target="saveModule('{{ $moduleCode }}')" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <span wire:loading.remove wire:target="saveModule('{{ $moduleCode }}')">Save {{ $meta['label'] }}</span>
                            <span wire:loading.inline-flex wire:target="saveModule('{{ $moduleCode }}')" class="items-center space-x-1.5">Saving...</span>
                        </button>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <!-- VAT Rates Mapping Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50/75 border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-heading font-bold text-sm text-slate-900">VAT rates</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Map Output VAT (liability) and Input VAT (asset) ledger accounts per configured VAT rate; zero-rated and exempt rates can leave both blank</p>
            </div>
            <span class="px-2 py-0.5 rounded-md font-mono text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                TAX / VAT
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Tax Code</th>
                        <th class="py-3 px-4">VAT Rate Name</th>
                        <th class="py-3 px-4 text-right">Rate (%)</th>
                        <th class="py-3 px-4">Output VAT Account (Liability)</th>
                        <th class="py-3 px-4">Input VAT Account (Asset)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($vatRates as $rate)
                        <tr wire:key="vat-map-{{ $rate->tax_rate_id }}" class="hover:bg-slate-50/60 transition">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-md font-mono text-[11px] font-bold bg-slate-100 text-slate-800 border border-slate-200">
                                    {{ $rate->tax_code ?: 'VAT' }}
                                </span>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-900">{{ $rate->tax_name }}</div>
                                <div class="text-[11px] text-slate-400">
                                    {{ $rate->tax_type }}
                                    @if(! $rate->is_active)
                                        &middot; <span class="text-rose-600 font-semibold">Inactive</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap font-mono font-bold text-slate-900">
                                {{ number_format((float) $rate->rate_percent, 2) }}%
                            </td>
                            <td class="py-3 px-4 min-w-[16rem]">
                                <select wire:model="taxMappings.{{ $rate->tax_rate_id }}.output_account_id"
                                        @if(! $this->canEdit) disabled @endif
                                        class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition disabled:bg-slate-50 disabled:text-slate-500">
                                    <option value="">-- None (Zero-Rated / Exempt) --</option>
                                    @foreach($liabilityAccounts as $acc)
                                        <option value="{{ $acc->account_id }}">
                                            {{ $acc->account_code }} — {{ $acc->account_name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error("taxMappings.{$rate->tax_rate_id}.output_account_id")
                                    <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span>
                                @enderror
                            </td>
                            <td class="py-3 px-4 min-w-[16rem]">
                                <select wire:model="taxMappings.{{ $rate->tax_rate_id }}.input_account_id"
                                        @if(! $this->canEdit) disabled @endif
                                        class="w-full h-9 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-800 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition disabled:bg-slate-50 disabled:text-slate-500">
                                    <option value="">-- None (Zero-Rated / Exempt) --</option>
                                    @foreach($assetAccounts as $acc)
                                        <option value="{{ $acc->account_id }}">
                                            {{ $acc->account_code }} — {{ $acc->account_name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error("taxMappings.{$rate->tax_rate_id}.input_account_id")
                                    <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span>
                                @enderror
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-slate-400">No VAT rates configured.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($this->canEdit && $vatRates->count() > 0)
            <div class="px-5 py-3 bg-slate-50/75 border-t border-slate-200/80 flex items-center justify-end">
                <button type="button"
                        @click="ask(
                            'Save VAT rate mappings?',
                            'Output and Input VAT general ledger accounts will be updated for all configured VAT rates.',
                            'Save VAT Mappings',
                            () => $wire.saveTaxMappings()
                        )"
                        wire:loading.attr="disabled"
                        wire:target="saveTaxMappings"
                        class="h-9 px-4 bg-rmsc-red hover:bg-rmsc-red-dark disabled:opacity-60 disabled:cursor-not-allowed text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                    <svg wire:loading.remove wire:target="saveTaxMappings" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span wire:loading.remove wire:target="saveTaxMappings">Save VAT Mappings</span>
                    <span wire:loading.inline-flex wire:target="saveTaxMappings" class="items-center space-x-1.5">Saving...</span>
                </button>
            </div>
        @endif
    </div>

    <!-- Confirmation Dialog Modal -->
    <template x-teleport="body">
        <div x-show="cf.show"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none; z-index: 10000;">
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden w-full mx-auto"
                 style="max-width: 400px;"
                 role="alertdialog" aria-modal="true" aria-label="Confirm mapping save">
                <div class="p-6 text-center">
                    <div class="w-12 h-12 rounded-full bg-rose-50 text-rmsc-red flex items-center justify-center mx-auto mb-4 border border-rose-200">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-900 mb-1" x-text="cf.title"></h3>
                    <p class="text-xs text-slate-500 mb-6" x-text="cf.msg"></p>
                    <div class="flex items-center justify-center space-x-3">
                        <button type="button" @click="cf.show = false" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="button" @click="go()" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-md cursor-pointer" x-text="cf.btn"></button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>