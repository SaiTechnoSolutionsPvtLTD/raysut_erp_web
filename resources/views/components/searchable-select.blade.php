@props([
    'options' => [],
    'placeholder' => 'Select Product...',
    'emptyText' => 'No matching results',
    'disabled' => false,
    'clearable' => true,
    'maxResults' => 50,
    'triggerClass' => '',
    'remote' => false,
    'searchMethod' => 'searchProducts',
    'selectedLabel' => '',
    'extraParams' => [],
])

@php
    $wireModel = $attributes->wire('model');
    $wireProp = $wireModel ? $wireModel->value() : null;
    $isLive = $wireModel ? $wireModel->hasModifier('live') : false;

    // Normalize options into array of ['id' => string, 'label' => string, 'sublabel' => string|null, 'keywords' => string|null]
    $formattedOptions = collect($options)->map(function ($opt) {
        if (is_array($opt)) {
            return [
                'id' => (string) ($opt['id'] ?? ''),
                'label' => (string) ($opt['label'] ?? ''),
                'sublabel' => isset($opt['sublabel']) && $opt['sublabel'] !== null ? (string) $opt['sublabel'] : null,
                'keywords' => isset($opt['keywords']) && $opt['keywords'] !== null ? (string) $opt['keywords'] : null,
            ];
        }
        if (is_object($opt)) {
            return [
                'id' => (string) ($opt->id ?? $opt->product_id ?? ''),
                'label' => (string) ($opt->label ?? $opt->product_name ?? ''),
                'sublabel' => (string) ($opt->sublabel ?? $opt->sku_code ?? $opt->sku ?? ''),
                'keywords' => (string) ($opt->keywords ?? $opt->barcode ?? ''),
            ];
        }
        return [
            'id' => (string) $opt,
            'label' => (string) $opt,
            'sublabel' => null,
            'keywords' => null,
        ];
    })->values()->all();

    $currentValue = null;
    if ($wireProp) {
        try {
            $currentValue = data_get($this, $wireProp);
        } catch (\Throwable $e) {
            $currentValue = null;
        }
    }

    $customClass = $attributes->get('class') ?: $triggerClass;
    $heightClass = str_contains($customClass, 'h-9') ? 'h-9' : (str_contains($customClass, 'h-8') ? 'h-8' : 'h-8');
    $roundedClass = str_contains($customClass, 'rounded-xl') ? 'rounded-xl' : 'rounded-lg';
    $textSizeClass = str_contains($customClass, 'text-sm') ? 'text-sm' : 'text-xs';
    $bgClass = str_contains($customClass, 'bg-slate-50') ? 'bg-slate-50/60' : 'bg-white';
@endphp

<div data-searchable-select
     x-data="{
         open: false,
         search: '',
         selectedId: @js((string)($currentValue ?? '')),
         selectedLabel: @js((string)($selectedLabel ?? '')),
         options: @js($formattedOptions),
         placeholder: @js($placeholder),
         emptyText: @js($emptyText),
         disabled: @js((bool)$disabled),
         clearable: @js((bool)$clearable),
         maxResults: @js((int)$maxResults),
         remote: @js((bool)$remote),
         searchMethod: @js($searchMethod),
         extraParams: @js($extraParams),
         loading: false,
         highlightedIndex: 0,
         panelStyle: {},
         id: Math.random().toString(36).substr(2, 9),
         wireProp: @js($wireProp),
         debounceTimer: null,

         init() {
             this.syncFromNative();

             if (this.wireProp && this.$wire) {
                 this.$wire.$watch(this.wireProp, (val) => {
                     this.selectedId = (val !== null && val !== undefined) ? String(val) : '';
                     if (!this.selectedId) {
                         this.selectedLabel = '';
                     }
                 });
             }

             this.$watch('selectedLabel', (val) => {
                 if (this.selectedId && val && !this.options.some(o => String(o.id) === String(this.selectedId))) {
                     this.options.unshift({
                         id: String(this.selectedId),
                         label: String(val),
                         sublabel: null,
                         keywords: null
                     });
                 }
             });

             if (this.remote && this.selectedId && this.selectedLabel) {
                 if (!this.options.some(o => String(o.id) === String(this.selectedId))) {
                     this.options.push({
                         id: String(this.selectedId),
                         label: String(this.selectedLabel),
                         sublabel: null,
                         keywords: null
                     });
                 }
             }

             if (this.$refs.nativeSelect) {
                 const observer = new MutationObserver(() => this.syncFromNative());
                 observer.observe(this.$refs.nativeSelect, { attributes: true, childList: true, subtree: true });
             }

             window.addEventListener('scroll', () => {
                 if (this.open) this.updatePosition();
             }, true);

             window.addEventListener('resize', () => {
                 if (this.open) this.updatePosition();
             });
         },

         syncFromNative() {
             if (this.$refs.nativeSelect) {
                 this.disabled = !!this.$refs.nativeSelect.disabled;
                 if (!this.remote) {
                     this.options = Array.from(this.$refs.nativeSelect.options)
                         .filter(o => String(o.value) !== '')
                         .map(o => ({
                             id: String(o.value),
                             label: (o.textContent || '').trim(),
                             sublabel: o.dataset.sublabel || null,
                             keywords: o.dataset.keywords || null,
                         }));
                 }
                 const val = this.$refs.nativeSelect.value;
                 if (val !== this.selectedId) {
                     this.selectedId = (val !== null && val !== undefined) ? String(val) : '';
                 }
             }
         },

         get selectedOption() {
             if (!this.selectedId && this.selectedId !== 0) return null;
             const found = this.options.find(opt => String(opt.id) === String(this.selectedId));
             if (found) return found;
             if (this.selectedLabel) {
                 return { id: String(this.selectedId), label: this.selectedLabel, sublabel: null, keywords: null };
             }
             return null;
         },

         get filteredOptions() {
             if (this.remote) {
                 return this.options;
             }
             const q = (this.search || '').trim().toLowerCase();
             if (!q) return this.options;
             return this.options.filter(opt => {
                 const l = (opt.label || '').toLowerCase();
                 const s = (opt.sublabel || '').toLowerCase();
                 const k = (opt.keywords || '').toLowerCase();
                 return l.includes(q) || s.includes(q) || k.includes(q);
             });
         },

         get displayedOptions() {
             return this.filteredOptions.slice(0, this.maxResults);
         },

         get hasMoreResults() {
             return this.filteredOptions.length > this.maxResults;
         },

         onSearchInput() {
             this.highlightedIndex = 0;
             if (!this.remote) return;

             clearTimeout(this.debounceTimer);
             const q = (this.search || '').trim();
             if (q.length < 2) {
                 this.loading = false;
                 return;
             }

             this.loading = true;
             this.debounceTimer = setTimeout(() => {
                 if (this.$wire && typeof this.$wire[this.searchMethod] === 'function') {
                     const params = [q, ...(this.extraParams || [])];
                     this.$wire[this.searchMethod](...params)
                         .then(results => {
                             this.options = Array.isArray(results) ? results.map(opt => ({
                                 id: String(opt.id ?? opt.product_id ?? ''),
                                 label: String(opt.label ?? opt.product_name ?? ''),
                                 sublabel: opt.sublabel !== undefined && opt.sublabel !== null ? String(opt.sublabel) : null,
                                 keywords: opt.keywords !== undefined && opt.keywords !== null ? String(opt.keywords) : null,
                             })) : [];
                             this.loading = false;
                             this.$nextTick(() => this.updatePosition());
                         })
                         .catch(() => {
                             this.loading = false;
                         });
                 } else {
                     this.loading = false;
                 }
             }, 250);
         },

         toggle() {
             if (this.disabled) return;
             if (this.open) {
                 this.close();
             } else {
                 this.openPanel();
             }
         },

         openPanel() {
             if (this.disabled) return;
             this.open = true;
             this.search = '';
             this.highlightedIndex = 0;
             this.$nextTick(() => {
                 this.updatePosition();
                 if (this.$refs.searchInput) {
                     this.$refs.searchInput.focus();
                 }
             });
         },

         close() {
             this.open = false;
         },

         updatePosition() {
             if (!this.open || !this.$refs.trigger) return;
             const rect = this.$refs.trigger.getBoundingClientRect();
             if (rect.bottom < 0 || rect.top > window.innerHeight) {
                 this.close();
                 return;
             }

             const panelMaxHeight = 280;
             const spaceBelow = window.innerHeight - rect.bottom;
             const spaceAbove = rect.top;
             const openUp = spaceBelow < panelMaxHeight && spaceAbove > spaceBelow;
             const width = Math.max(rect.width, 260);

             let left = rect.left;
             if (left + width > window.innerWidth - 8) {
                 left = window.innerWidth - width - 8;
             }
             if (left < 8) {
                 left = 8;
             }

             const style = {
                 position: 'fixed',
                 left: `${left}px`,
                 width: `${width}px`,
                 zIndex: '99999',
             };

             if (openUp) {
                 style.bottom = `${window.innerHeight - rect.top + 4}px`;
                 style.top = 'auto';
                 style.maxHeight = `${Math.min(panelMaxHeight, spaceAbove - 8)}px`;
             } else {
                 style.top = `${rect.bottom + 4}px`;
                 style.bottom = 'auto';
                 style.maxHeight = `${Math.min(panelMaxHeight, spaceBelow - 8)}px`;
             }

             this.panelStyle = style;
         },

         selectOption(opt) {
             if (this.disabled) return;
             this.selectedId = opt ? String(opt.id) : '';
             this.selectedLabel = opt ? String(opt.label) : '';
             if (this.$refs.nativeSelect) {
                 this.$refs.nativeSelect.value = this.selectedId;
                 this.$refs.nativeSelect.dispatchEvent(new Event('input', { bubbles: true }));
                 this.$refs.nativeSelect.dispatchEvent(new Event('change', { bubbles: true }));
             }
             if (this.wireProp && this.$wire) {
                 this.$wire.set(this.wireProp, this.selectedId);
             }
             this.close();
             this.$nextTick(() => {
                 if (this.$refs.trigger) {
                     this.$refs.trigger.focus();
                 }
             });
         },

         clear() {
             if (this.disabled) return;
             this.selectedId = '';
             this.selectedLabel = '';
             this.search = '';
             if (this.remote) {
                 this.options = [];
             }
             if (this.$refs.nativeSelect) {
                 this.$refs.nativeSelect.value = '';
                 this.$refs.nativeSelect.dispatchEvent(new Event('input', { bubbles: true }));
                 this.$refs.nativeSelect.dispatchEvent(new Event('change', { bubbles: true }));
             }
             if (this.wireProp && this.$wire) {
                 this.$wire.set(this.wireProp, '');
             }
             this.close();
         },

         onArrowDown() {
             if (this.displayedOptions.length === 0) return;
             if (this.highlightedIndex < this.displayedOptions.length - 1) {
                 this.highlightedIndex++;
             } else {
                 this.highlightedIndex = 0;
             }
             this.scrollHighlightedIntoView();
         },

         onArrowUp() {
             if (this.displayedOptions.length === 0) return;
             if (this.highlightedIndex > 0) {
                 this.highlightedIndex--;
             } else {
                 this.highlightedIndex = this.displayedOptions.length - 1;
             }
             this.scrollHighlightedIntoView();
         },

         selectHighlighted() {
             if (this.displayedOptions.length > 0 && this.highlightedIndex >= 0 && this.highlightedIndex < this.displayedOptions.length) {
                 this.selectOption(this.displayedOptions[this.highlightedIndex]);
             }
         },

         scrollHighlightedIntoView() {
             this.$nextTick(() => {
                 const el = document.getElementById(`option-${this.id}-${this.highlightedIndex}`);
                 if (el && this.$refs.optionsList) {
                     el.scrollIntoView({ block: 'nearest' });
                 }
             });
         },

         handleClickOutside(event) {
             if (!this.open) return;
             if (this.$refs.trigger && this.$refs.trigger.contains(event.target)) return;
             if (this.$refs.panel && this.$refs.panel.contains(event.target)) return;
             this.close();
         }
     }"
     @click.window="handleClickOutside($event)"
     class="relative w-full">

    <!-- Native select for wire:model passthrough and test visibility -->
    <select x-ref="nativeSelect"
            {{ $attributes->wire('model') }}
            class="sr-only pointer-events-none absolute -top-[9999px] -left-[9999px] w-1 h-1 opacity-0"
            tabindex="-1"
            aria-hidden="true"
            @disabled($disabled)>
        <option value="">{{ $placeholder }}</option>
        @if($remote && !empty($selectedLabel) && !empty($currentValue))
            <option value="{{ $currentValue }}" selected>{{ $selectedLabel }}</option>
        @else
            @foreach($formattedOptions as $opt)
                <option value="{{ $opt['id'] }}"
                        data-sublabel="{{ $opt['sublabel'] ?? '' }}"
                        data-keywords="{{ $opt['keywords'] ?? '' }}"
                        @selected((string)($currentValue ?? '') === (string)$opt['id'])>
                    {{ $opt['label'] }}
                </option>
            @endforeach
        @endif
    </select>

    <!-- Trigger Button -->
    <button type="button"
            x-ref="trigger"
            @click="toggle()"
            @keydown.down.prevent="openPanel()"
            @keydown.enter.prevent="openPanel()"
            @keydown.space.prevent="openPanel()"
            :disabled="disabled"
            :class="[
                disabled ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : '{{ $bgClass }} hover:bg-white cursor-pointer',
                open ? 'border-rmsc-red ring-2 ring-rmsc-red/10' : 'border-slate-200'
            ]"
            class="w-full {{ $heightClass }} {{ $roundedClass }} {{ $textSizeClass }} border px-2.5 flex items-center justify-between gap-1.5 text-left focus:outline-none focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 transition">
        <div class="flex items-center gap-1.5 min-w-0 truncate flex-1">
            <template x-if="selectedOption">
                <div class="flex items-center gap-1.5 min-w-0 truncate">
                    <span class="truncate text-slate-800 font-medium" x-text="selectedOption.label"></span>
                </div>
            </template>
            <template x-if="!selectedOption">
                <span class="truncate text-slate-400" x-text="placeholder"></span>
            </template>
        </div>

        <div class="flex items-center gap-1 shrink-0 text-slate-400">
            <template x-if="clearable && selectedId && !disabled">
                <span @click.stop="clear()" class="p-0.5 hover:text-slate-600 rounded transition cursor-pointer" title="Clear selection">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </span>
            </template>
            <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="{ 'rotate-180 text-rmsc-red': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        </div>
    </button>

    <!-- Dropdown Panel teleported to body -->
    <template x-teleport="body">
        <div x-show="open"
             x-transition:enter="transition ease-out duration-100"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-75"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             x-ref="panel"
             :style="panelStyle"
             class="bg-white border border-slate-200 rounded-xl shadow-2xl flex flex-col overflow-hidden text-xs"
             @click.stop
             style="display: none;">
             
            <!-- Search Filter Bar -->
            <div class="p-2 border-b border-slate-100 bg-slate-50/70">
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <template x-if="!loading">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </template>
                        <template x-if="loading">
                            <svg class="w-3.5 h-3.5 animate-spin text-rmsc-red" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        </template>
                    </div>
                    <input type="text"
                           x-ref="searchInput"
                           x-model="search"
                           @input="onSearchInput()"
                           @keydown.down.prevent="onArrowDown()"
                           @keydown.up.prevent="onArrowUp()"
                           @keydown.enter.prevent="selectHighlighted()"
                           @keydown.escape.prevent="close()"
                           @keydown.tab="close()"
                           @keydown.backspace="if (!search) clear()"
                           @keydown.delete="if (!search) clear()"
                           placeholder="{{ $remote ? 'Type min 2 chars to search name or SKU...' : 'Search name, SKU, barcode...' }}"
                           class="w-full h-8 pl-10 pr-7 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red/20 text-slate-800 placeholder-slate-400">
                    <button type="button"
                            x-show="search"
                            @click="search = ''; onSearchInput(); $refs.searchInput.focus()"
                            class="absolute inset-y-0 right-0 pr-2 flex items-center text-slate-400 hover:text-slate-600">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>

            <!-- Options List -->
            <div class="overflow-y-auto flex-1 max-h-56 divide-y divide-slate-50" x-ref="optionsList">
                <template x-for="(opt, idx) in displayedOptions" :key="opt.id">
                    <div @click="selectOption(opt)"
                         @mouseenter="highlightedIndex = idx"
                         :id="'option-' + id + '-' + idx"
                         :class="{
                             'bg-red-50/70 text-rmsc-red': highlightedIndex === idx,
                             'bg-slate-50/60 font-semibold': String(opt.id) === String(selectedId) && highlightedIndex !== idx,
                             'text-slate-700': highlightedIndex !== idx
                         }"
                         class="px-3 py-2 cursor-pointer transition flex items-center justify-between gap-2 hover:bg-red-50/70">
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium text-slate-800 text-xs" x-text="opt.label"></div>
                            <template x-if="opt.sublabel">
                                <div class="text-[10.5px] text-slate-400 font-mono mt-0.5 truncate" x-text="opt.sublabel"></div>
                            </template>
                        </div>
                        <template x-if="String(opt.id) === String(selectedId)">
                            <svg class="w-4 h-4 text-rmsc-red shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        </template>
                    </div>
                </template>

                <!-- Remote Hint when no search yet -->
                <template x-if="remote && search.trim().length < 2 && options.length === 0">
                    <div class="px-3 py-6 text-center text-slate-400 text-xs font-medium">
                        Type at least 2 characters to search products...
                    </div>
                </template>

                <!-- Empty State -->
                <template x-if="displayedOptions.length === 0 && (!remote || search.trim().length >= 2)">
                    <div class="px-3 py-6 text-center text-slate-400 text-xs font-medium" x-text="emptyText"></div>
                </template>
            </div>

            <!-- Footer / Results limit hint -->
            <template x-if="hasMoreResults">
                <div class="px-3 py-1.5 text-[10.5px] text-slate-500 bg-slate-50 border-t border-slate-100 text-center font-medium">
                    Showing <span x-text="maxResults"></span> results. Narrow your search for more.
                </div>
            </template>
        </div>
    </template>
</div>
