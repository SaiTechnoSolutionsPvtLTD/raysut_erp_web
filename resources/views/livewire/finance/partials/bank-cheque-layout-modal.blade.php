<template x-teleport="body">
    <div x-show="$wire.showLayoutModal"
         x-transition.opacity.duration.150ms
         class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
         style="display: none; overflow: hidden;">
        <div class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200"
             style="width: 100%; max-width: 980px; display: flex; flex-direction: column; max-height: calc(100vh - 2rem); overflow: hidden;"
             x-data="{
                previewWidthPx: 720,
                ro: null,
                init() {
                    if (window.ResizeObserver) {
                        this.ro = new ResizeObserver(() => this.syncPreviewWidth());
                    }
                    this.$nextTick(() => this.observePreviewCanvas());
                },
                observePreviewCanvas() {
                    const el = this.$refs.bankPreviewCanvas;
                    if (!el) return;
                    if (this.ro) {
                        this.ro.disconnect();
                        this.ro.observe(el);
                    }
                    this.syncPreviewWidth();
                },
                syncPreviewWidth() {
                    const el = this.$refs.bankPreviewCanvas;
                    if (!el) return;
                    const w = el.getBoundingClientRect().width;
                    if (w > 0) this.previewWidthPx = w;
                },
                scaledFontPx(fontPt, wMm) {
                    const pt = Math.max(5, parseFloat(fontPt || 10));
                    const widthMm = Math.max(1, parseFloat(wMm || 188));
                    const wPx = this.previewWidthPx > 0 ? this.previewWidthPx : 720;
                    return +(pt * 0.3528 * (wPx / widthMm)).toFixed(2);
                }
             }"
             x-effect="if ($wire.showLayoutModal) $nextTick(() => observePreviewCanvas())"
             @resize.window="syncPreviewWidth()">

            <!-- Fixed Header -->
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between" style="flex: 0 0 auto;">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Cheque Leaf Print Layout — {{ $layoutBankLabel }}</h3>
                    <p class="text-[11px] text-slate-500">
                        @if($layoutTemplateId)
                            Assigned template: <strong class="text-slate-700">{{ $layoutTemplateName }}</strong> (read-only preview)
                        @else
                            Coordinates are % of leaf width/height; prints ONLY variable fields on pre-printed bank stationery.
                        @endif
                    </p>
                </div>
                <button type="button" wire:click="closeLayoutModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            @if($layoutTemplateId)
                <!-- Read-Only Assigned Template Preview Body -->
                @php
                    $tplData = $layoutPrintData ?: [];
                    $prevW = max(80.0, (float) ($tplData['width_mm'] ?? $cheque_width_mm));
                    $prevH = max(40.0, (float) ($tplData['height_mm'] ?? $cheque_height_mm));
                    $isSingle = strtolower((string) ($tplData['amount_mode'] ?? $layout_amount_mode)) === 'single';
                    $tplFields = is_array($tplData['fields'] ?? null) ? $tplData['fields'] : [];
                @endphp
                <div class="p-6 space-y-4 text-xs" style="flex: 1 1 auto; min-height: 0; overflow-y: auto;">
                    <div class="p-3.5 rounded-xl border border-indigo-200 bg-indigo-50/70 flex flex-wrap items-center justify-between gap-3">
                        <div class="space-y-0.5">
                            <div class="font-bold text-indigo-950 text-xs">Template: {{ $layoutTemplateName }}</div>
                            <div class="text-[11px] text-indigo-900">
                                Size: <span class="font-mono font-bold">{{ number_format($prevW, 2) }}mm &times; {{ number_format($prevH, 2) }}mm</span>
                                &middot; Amount Box: <span class="font-mono font-bold">{{ strtoupper((string) ($tplData['amount_mode'] ?? $layout_amount_mode)) }}</span>
                                &middot; Default Print Mode: <span class="font-mono font-bold">{{ $layoutPrintMode }}</span>
                                @if((float) $nudge_x_mm !== 0.0 || (float) $nudge_y_mm !== 0.0)
                                    &middot; Nudge: <span class="font-mono font-bold">{{ number_format($nudge_x_mm, 2) }}, {{ number_format($nudge_y_mm, 2) }} mm</span>
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            @if($layoutBankId)
                                <a href="{{ route('finance.bank-accounts.cheque-test', $layoutBankId) }}" target="_blank" rel="noopener"
                                   class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 font-semibold">
                                    Alignment Test Print
                                </a>
                            @endif
                            <a href="{{ route('finance.cheque-templates') }}"
                               class="px-3.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold">
                                Edit template
                            </a>
                        </div>
                    </div>

                    <div class="border border-slate-300 rounded-xl p-3 bg-slate-100">
                        <div x-ref="bankPreviewCanvas"
                             class="relative mx-auto bg-white border border-slate-400 shadow-xs overflow-hidden"
                             style="width: 100%; max-width: 760px; aspect-ratio: {{ $prevW }} / {{ $prevH }};">
                            @if($layoutHasTemplateImage)
                                <img src="{{ route('finance.cheque-templates.image', $layoutTemplateId) }}"
                                     alt="Cheque template preview"
                                     class="absolute inset-0 w-full h-full object-fill pointer-events-none"
                                     style="opacity: 0.9;">
                            @else
                                <div class="absolute inset-0 flex items-center justify-center text-slate-300 font-semibold pointer-events-none">
                                    No template scan uploaded
                                </div>
                            @endif

                            @foreach($tplFields as $fk => $fcfg)
                                @php
                                    $skipBox = ($isSingle && in_array($fk, ['amount_rials', 'amount_baisa'], true))
                                        || (! $isSingle && $fk === 'amount_figures');
                                @endphp
                                @if(! $skipBox && ! empty($fcfg['enabled']) && ($fcfg['text'] ?? '') !== '')
                                    @php
                                        $leftPct = ($prevW > 0) ? (((float) ($fcfg['left_mm'] ?? 0) / $prevW) * 100.0) : 0.0;
                                        $topPct = ($prevH > 0) ? (((float) ($fcfg['top_mm'] ?? 0) / $prevH) * 100.0) : 0.0;
                                        $wPct = ($prevW > 0) ? (((float) ($fcfg['width_mm'] ?? 20) / $prevW) * 100.0) : 20.0;
                                    @endphp
                                    <div class="absolute text-slate-900 pointer-events-none whitespace-nowrap overflow-hidden"
                                         :style="`left: {{ number_format($leftPct, 3, '.', '') }}%; top: {{ number_format($topPct, 3, '.', '') }}%; width: {{ number_format($wPct, 3, '.', '') }}%; font-family: Arial, Helvetica, sans-serif; line-height: 1.15; padding: 0; font-weight: {{ ! empty($fcfg['bold']) ? '700' : '400' }}; text-align: {{ $fcfg['align'] ?? 'left' }}; font-size: ${scaledFontPx({{ (float) ($fcfg['font_size'] ?? 10) }}, {{ $prevW }})}px; background: transparent;`">{{ $fcfg['text'] }}</div>
                                @endif
                            @endforeach
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                        <button type="button" wire:click="closeLayoutModal" class="px-4 py-2 border border-slate-200 rounded-xl font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">Close</button>
                    </div>
                </div>
            @else
                <!-- Legacy Editor Body (when no template is assigned) -->
                <form wire:submit.prevent="saveLayout"
                      class="p-6 space-y-5 text-xs"
                      style="flex: 1 1 auto; min-height: 0; overflow-y: auto;">
                    <div class="p-3 rounded-xl border border-amber-200 bg-amber-50 text-amber-800 font-semibold">
                        Placeholder dimensions default to aspect-ratio estimates. Measure your physical cheque leaf in millimetres (mm) with a ruler and enter the exact Width &amp; Height before printing.
                    </div>

                    <!-- Template Link & Legacy Conversion -->
                    <div class="flex flex-wrap items-center justify-between gap-2 p-3 rounded-xl border border-indigo-200 bg-indigo-50/70">
                        <div class="text-xs text-indigo-900 font-medium">
                            Use <a href="{{ route('finance.cheque-templates') }}" class="font-bold underline">Cheque Templates</a> for visual drag-and-drop calibration, rotated/cropped scans, and sharing one layout across branches.
                        </div>
                        @if($layoutBankId)
                            <button type="button"
                                    wire:click="convertToTemplate({{ $layoutBankId }})"
                                    class="px-3 py-1.5 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-900 font-semibold cursor-pointer">
                                Convert to template
                            </button>
                        @endif
                    </div>

                    <!-- Dimensions, Mode & Nudge -->
                    <div class="grid grid-cols-2 sm:grid-cols-6 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Width (mm)</label>
                            <input type="number" step="0.5" wire:model.live="cheque_width_mm" class="w-full h-9 rounded-lg border border-slate-200 px-2.5 font-mono font-bold">
                            @error('cheque_width_mm') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Height (mm)</label>
                            <input type="number" step="0.5" wire:model.live="cheque_height_mm" class="w-full h-9 rounded-lg border border-slate-200 px-2.5 font-mono font-bold">
                            @error('cheque_height_mm') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Amount Box</label>
                            <select wire:model.live="layout_amount_mode" class="w-full h-9 rounded-lg border border-slate-200 px-2 font-semibold">
                                <option value="split">Split (Rials + Baisa)</option>
                                <option value="single">Single Amount Box</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Date Format</label>
                            <select wire:model="layout_date_format" class="w-full h-9 rounded-lg border border-slate-200 px-2 font-semibold">
                                @foreach($supportedDateFormats as $fmt => $fmtLabel)
                                    <option value="{{ $fmt }}">{{ $fmtLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Global Nudge (mm) — X: {{ number_format($nudge_x_mm, 1) }}, Y: {{ number_format($nudge_y_mm, 1) }}</label>
                            <div class="flex items-center gap-1 flex-wrap">
                                <button type="button" wire:click="nudgeLayout(-0.5, 0)" class="px-2 py-1 border border-slate-200 rounded bg-slate-50 hover:bg-slate-100 font-mono font-bold cursor-pointer">X -0.5</button>
                                <button type="button" wire:click="nudgeLayout(0.5, 0)" class="px-2 py-1 border border-slate-200 rounded bg-slate-50 hover:bg-slate-100 font-mono font-bold cursor-pointer">X +0.5</button>
                                <button type="button" wire:click="nudgeLayout(0, -0.5)" class="px-2 py-1 border border-slate-200 rounded bg-slate-50 hover:bg-slate-100 font-mono font-bold cursor-pointer">Y -0.5</button>
                                <button type="button" wire:click="nudgeLayout(0, 0.5)" class="px-2 py-1 border border-slate-200 rounded bg-slate-50 hover:bg-slate-100 font-mono font-bold cursor-pointer">Y +0.5</button>
                                <button type="button" wire:click="resetNudge" class="px-2 py-1 border border-slate-200 rounded text-slate-500 hover:text-slate-800 cursor-pointer">0</button>
                            </div>
                        </div>
                    </div>

                    <!-- Private Blank Cheque Scan Upload (Preview Only) -->
                    <div class="p-3 rounded-xl border border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <label class="block font-bold text-slate-800">Blank Cheque Scan (Preview only — stored privately, never printed)</label>
                            <input type="file" wire:model="chequeScanUpload" accept="image/*" class="mt-1 text-[11px] text-slate-600">
                            @error('chequeScanUpload') <span class="text-rose-600 text-[11px] block">{{ $message }}</span> @enderror
                        </div>
                        <div class="flex items-center gap-2">
                            @if($layout_scan_path)
                                <button type="button" wire:click="removeLayoutScan" class="px-2.5 py-1 border border-rose-200 text-rose-600 rounded-lg hover:bg-rose-50 font-semibold cursor-pointer">Remove Scan</button>
                            @endif
                            @if($layoutBankId)
                                <a href="{{ route('finance.bank-accounts.cheque-test', $layoutBankId) }}" target="_blank" rel="noopener"
                                   class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 font-semibold">
                                    Alignment Test Print
                                </a>
                            @endif
                        </div>
                    </div>

                    <!-- On-Screen Live Preview (Legacy + Uploaded Scan Behind Fields) -->
                    @php
                        $prevW = max(80.0, (float) $cheque_width_mm);
                        $prevH = max(40.0, (float) $cheque_height_mm);
                        $sampleTexts = [
                            'date' => '09/12/2026',
                            'payee' => 'AL NOOR TRADING LLC',
                            'amount_words_line1' => 'One Thousand Two Hundred Thirty Four and',
                            'amount_words_line2' => 'Five Hundred Sixty Seven Baisa Only',
                            'amount_rials' => '1,234',
                            'amount_baisa' => '567',
                            'amount_figures' => '1,234.567',
                            'crossing_text' => $layout_fields['crossing_text']['text'] ?? 'A/C PAYEE ONLY',
                            'strike_or_bearer' => $layout_fields['strike_or_bearer']['text'] ?? 'XXXX',
                        ];
                    @endphp
                    <div class="border border-slate-300 rounded-xl p-3 bg-slate-100">
                        <div x-ref="bankPreviewCanvas"
                             class="relative mx-auto bg-white border border-slate-400 shadow-xs overflow-hidden"
                             style="width: 100%; max-width: 720px; aspect-ratio: {{ $prevW }} / {{ $prevH }};">
                            @if($chequeScanUpload)
                                <img src="{{ $chequeScanUpload->temporaryUrl() }}" alt="Scan preview" class="absolute inset-0 w-full h-full object-fill pointer-events-none" style="opacity: 0.85;">
                            @elseif($layoutBankId && $layout_scan_path)
                                <img src="{{ route('finance.bank-accounts.cheque-scan', $layoutBankId) }}?t={{ md5((string) $layout_scan_path) }}" alt="Scan preview" class="absolute inset-0 w-full h-full object-fill pointer-events-none" style="opacity: 0.85;">
                            @endif

                            @foreach($layout_fields as $fk => $fcfg)
                                @php
                                    $isModeActive = match ($fk) {
                                        'amount_figures' => $layout_amount_mode === 'single',
                                        'amount_rials', 'amount_baisa' => $layout_amount_mode === 'split',
                                        default => ! empty($fcfg['enabled']),
                                    };
                                @endphp
                                @if($isModeActive)
                                    <div class="absolute text-slate-900 truncate pointer-events-none"
                                         :style="`left: calc({{ (float) ($fcfg['x'] ?? 0) }}% + {{ number_format(($nudge_x_mm / $prevW) * 100, 2, '.', '') }}%); top: calc({{ (float) ($fcfg['y'] ?? 0) }}% + {{ number_format(($nudge_y_mm / $prevH) * 100, 2, '.', '') }}%); width: {{ (float) ($fcfg['w'] ?? 20) }}%; font-family: Arial, Helvetica, sans-serif; line-height: 1.15; padding: 0; font-weight: {{ ! empty($fcfg['bold']) ? '700' : '400' }}; font-size: ${scaledFontPx({{ (float) ($fcfg['font_size'] ?? 10) }}, {{ $prevW }})}px; text-align: {{ $fcfg['align'] ?? 'left' }}; background: transparent;`">
                                        {{ $sampleTexts[$fk] ?? $fk }}
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>

                    <!-- Field Coordinates Table -->
                    <div class="overflow-x-auto border border-slate-200 rounded-xl">
                        <table class="w-full text-left border-collapse text-[11px]">
                            <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase">
                                <tr>
                                    <th class="py-2 px-3">Field</th>
                                    <th class="py-2 px-2 text-center">On</th>
                                    <th class="py-2 px-2">X (%)</th>
                                    <th class="py-2 px-2">Y (%)</th>
                                    <th class="py-2 px-2">W (%)</th>
                                    <th class="py-2 px-2">Font (pt)</th>
                                    <th class="py-2 px-2">Align</th>
                                    <th class="py-2 px-2">Static Text</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($layout_fields as $fk => $fcfg)
                                    <tr>
                                        <td class="py-1.5 px-3 font-mono font-semibold text-slate-800">{{ $fk }}</td>
                                        <td class="py-1.5 px-2 text-center">
                                            <input type="checkbox" wire:model.live="layout_fields.{{ $fk }}.enabled" class="rounded border-slate-300 text-rmsc-red">
                                        </td>
                                        <td class="py-1.5 px-2"><input type="number" step="0.5" wire:model.live="layout_fields.{{ $fk }}.x" class="w-16 h-7 rounded border border-slate-200 px-1.5 font-mono"></td>
                                        <td class="py-1.5 px-2"><input type="number" step="0.5" wire:model.live="layout_fields.{{ $fk }}.y" class="w-16 h-7 rounded border border-slate-200 px-1.5 font-mono"></td>
                                        <td class="py-1.5 px-2"><input type="number" step="0.5" wire:model.live="layout_fields.{{ $fk }}.w" class="w-16 h-7 rounded border border-slate-200 px-1.5 font-mono"></td>
                                        <td class="py-1.5 px-2"><input type="number" step="0.5" wire:model.live="layout_fields.{{ $fk }}.font_size" class="w-16 h-7 rounded border border-slate-200 px-1.5 font-mono"></td>
                                        <td class="py-1.5 px-2">
                                            <select wire:model.live="layout_fields.{{ $fk }}.align" class="h-7 rounded border border-slate-200 px-1">
                                                <option value="left">Left</option>
                                                <option value="center">Center</option>
                                                <option value="right">Right</option>
                                            </select>
                                        </td>
                                        <td class="py-1.5 px-2">
                                            @if(array_key_exists('text', $fcfg))
                                                <input type="text" wire:model.live="layout_fields.{{ $fk }}.text" class="w-28 h-7 rounded border border-slate-200 px-1.5">
                                            @else
                                                <span class="text-slate-300">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                        <button type="button" wire:click="closeLayoutModal" class="px-4 py-2 border border-slate-200 rounded-xl font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">Close</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white rounded-xl font-semibold cursor-pointer">Save Cheque Layout</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</template>
