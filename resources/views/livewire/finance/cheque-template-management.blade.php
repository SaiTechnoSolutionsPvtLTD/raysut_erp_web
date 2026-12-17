<div class="space-y-6" style="padding-bottom: 5rem;">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Cheque Templates</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Upload blank cheque scans, calibrate draggable variable fields in mm, and assign templates to bank accounts</p>
        </div>

        <div class="flex items-center gap-2 shrink-0 flex-wrap">
            <div class="relative w-56">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search template, bank, branch..."
                       style="padding-left: 2.5rem !important;"
                       class="w-56 h-9 pr-3 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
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

            @can('create', App\Models\ChequeTemplate::class)
                <button wire:click="openCreateModal"
                        type="button"
                        class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Cheque Template</span>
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
                        <th class="py-3 px-4">Template</th>
                        <th class="py-3 px-4">Bank &amp; Branch</th>
                        <th class="py-3 px-4 text-center">Size (mm)</th>
                        <th class="py-3 px-4 text-center">Print Defaults</th>
                        <th class="py-3 px-4 text-center">Accounts</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($templates as $tpl)
                        <tr wire:key="tpl-{{ $tpl->template_id }}" class="hover:bg-slate-50/60 transition">
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-900">{{ $tpl->template_name }}</div>
                                <div class="text-[10px] text-slate-400 mt-0.5">
                                    {{ $tpl->image_path ? 'Scan attached (' . ($tpl->image_width_px ?? '?') . 'x' . ($tpl->image_height_px ?? '?') . ' px)' : 'Coordinates only (no scan image)' }}
                                </div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-800">{{ $tpl->bank_name }}</div>
                                <div class="text-[10px] text-slate-400">{{ $tpl->branch_name ?: 'All branches' }}</div>
                            </td>
                            <td class="py-3 px-4 text-center font-mono font-bold text-slate-800">
                                {{ number_format((float) $tpl->width_mm, 1) }} &times; {{ number_format((float) $tpl->height_mm, 1) }}
                            </td>
                            <td class="py-3 px-4 text-center">
                                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10px] font-bold text-slate-700">{{ $tpl->amount_mode }}</span>
                                <span class="ml-1 px-2 py-0.5 rounded {{ $tpl->default_print_mode === 'FULL' ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }} font-mono text-[10px] font-bold">{{ $tpl->default_print_mode }}</span>
                            </td>
                            <td class="py-3 px-4 text-center font-mono font-bold text-slate-700">
                                {{ $tpl->bank_accounts_count }}
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                @can('update', $tpl)
                                    <button type="button"
                                            wire:click="confirmToggleStatus({{ $tpl->template_id }})"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold cursor-pointer {{ $tpl->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $tpl->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        {{ $tpl->is_active ? 'Active' : 'Inactive' }}
                                    </button>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $tpl->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                        {{ $tpl->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                @endcan
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end space-x-1">
                                    <a href="{{ route('finance.cheque-templates.test', $tpl->template_id) }}"
                                       target="_blank"
                                       rel="noopener"
                                       class="p-1.5 text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition"
                                       title="Alignment Test Print">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    </a>
                                    @can('create', App\Models\ChequeTemplate::class)
                                        <button type="button"
                                                wire:click="openDuplicateModal({{ $tpl->template_id }})"
                                                class="p-1.5 text-slate-500 hover:text-sky-600 hover:bg-sky-50 rounded-lg transition cursor-pointer"
                                                title="Duplicate Template for Branch">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    @endcan
                                    @can('update', $tpl)
                                        <button type="button"
                                                wire:click="openEditModal({{ $tpl->template_id }})"
                                                class="p-1.5 text-slate-500 hover:text-rmsc-red hover:bg-red-50 rounded-lg transition cursor-pointer"
                                                title="Open Visual Designer">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                    @endcan
                                    @can('delete', $tpl)
                                        <button type="button"
                                                wire:click="confirmDelete({{ $tpl->template_id }})"
                                                class="p-1.5 {{ $tpl->bank_accounts_count > 0 ? 'text-slate-300' : 'text-slate-400 hover:text-red-600 hover:bg-red-50' }} rounded-lg transition cursor-pointer"
                                                title="{{ $tpl->bank_accounts_count > 0 ? 'Assigned to bank account(s)' : 'Delete Template' }}">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-slate-400">No cheque templates configured yet. Click "New Cheque Template" to upload a scan and calibrate fields.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($templates->hasPages())
            <div class="p-4 border-t border-slate-200/80">{{ $templates->links() }}</div>
        @endif
    </div>

    <!-- Visual Template Designer Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showDesignerModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-start justify-center p-4"
             style="display: none;">
            <div style="width: 100%; max-width: 1080px;"
                 class="bg-white rounded-2xl mx-auto my-4 shadow-2xl border border-slate-200 overflow-hidden"
                 x-data="{
                    sampleValues: {
                        date: '09/12/2026',
                        payee: 'AL NOOR TRADING & CONTRACTING LLC',
                        amount_words_line1: 'One Thousand Two Hundred Thirty Four',
                        amount_words_line2: 'And Baisa 567 Only',
                        amount_rials: '1,234',
                        amount_baisa: '567',
                        amount_figures: '1,234.567',
                        crossing_text: 'A/C PAYEE ONLY',
                        strike_or_bearer: 'XXXX'
                    },
                    draggingKey: null,
                    resizingKey: null,
                    startClientX: 0,
                    startClientY: 0,
                    startBoxX: 0,
                    startBoxY: 0,
                    startBoxW: 0,
                    startBoxH: 0,
                    canvasRect: null,
                    previewWidthPx: 780,
                    cropMode: false,
                    cropBox: { x: 5, y: 5, w: 90, h: 90 },
                    cropActive: false,
                    cropStartX: 0,
                    cropStartY: 0,
                    init() {
                        this.syncCanvasWidth();
                        this.$watch('$wire.showDesignerModal', (open) => {
                            if (open) {
                                this.$nextTick(() => this.syncCanvasWidth());
                            }
                        });
                        if (window.ResizeObserver) {
                            const ro = new ResizeObserver(() => this.syncCanvasWidth());
                            this.$nextTick(() => {
                                if (this.$refs.designerCanvas) ro.observe(this.$refs.designerCanvas);
                            });
                        }
                    },
                    syncCanvasWidth() {
                        const c = this.$refs.designerCanvas;
                        if (!c) return;
                        const w = c.getBoundingClientRect().width;
                        if (w > 0) this.previewWidthPx = w;
                    },
                    previewFontPx(fontPt) {
                        const pt = Math.max(5, parseFloat(fontPt || 10));
                        const wMm = Math.max(1, parseFloat(this.$wire.width_mm || 188));
                        const wPx = this.previewWidthPx > 0 ? this.previewWidthPx : 780;
                        return +(pt * 0.3528 * (wPx / wMm)).toFixed(2);
                    },
                    startDrag(e, key) {
                        if (this.cropMode) return;
                        this.$wire.selectedFieldKey = key;
                        const canvas = this.$refs.designerCanvas;
                        if (!canvas) return;
                        this.canvasRect = canvas.getBoundingClientRect();
                        this.draggingKey = key;
                        this.startClientX = e.clientX;
                        this.startClientY = e.clientY;
                        this.startBoxX = parseFloat(this.$wire.fields[key]?.x ?? 0);
                        this.startBoxY = parseFloat(this.$wire.fields[key]?.y ?? 0);
                        e.currentTarget.setPointerCapture(e.pointerId);
                    },
                    startResize(e, key) {
                        e.stopPropagation();
                        if (this.cropMode) return;
                        this.$wire.selectedFieldKey = key;
                        const canvas = this.$refs.designerCanvas;
                        if (!canvas) return;
                        this.canvasRect = canvas.getBoundingClientRect();
                        this.resizingKey = key;
                        this.startClientX = e.clientX;
                        this.startClientY = e.clientY;
                        this.startBoxW = parseFloat(this.$wire.fields[key]?.w ?? 10);
                        this.startBoxH = parseFloat(this.$wire.fields[key]?.h ?? 6);
                        e.currentTarget.setPointerCapture(e.pointerId);
                    },
                    onPointerMove(e) {
                        if (this.draggingKey && this.canvasRect) {
                            const dxPct = ((e.clientX - this.startClientX) / this.canvasRect.width) * 100;
                            const dyPct = ((e.clientY - this.startClientY) / this.canvasRect.height) * 100;
                            const boxW = parseFloat(this.$wire.fields[this.draggingKey]?.w ?? 10);
                            const boxH = parseFloat(this.$wire.fields[this.draggingKey]?.h ?? 6);
                            const nx = Math.max(0, Math.min(100 - boxW, +(this.startBoxX + dxPct).toFixed(2)));
                            const ny = Math.max(0, Math.min(100 - boxH, +(this.startBoxY + dyPct).toFixed(2)));
                            this.$wire.fields[this.draggingKey].x = nx;
                            this.$wire.fields[this.draggingKey].y = ny;
                        } else if (this.resizingKey && this.canvasRect) {
                            const dwPct = ((e.clientX - this.startClientX) / this.canvasRect.width) * 100;
                            const dhPct = ((e.clientY - this.startClientY) / this.canvasRect.height) * 100;
                            const boxX = parseFloat(this.$wire.fields[this.resizingKey]?.x ?? 0);
                            const boxY = parseFloat(this.$wire.fields[this.resizingKey]?.y ?? 0);
                            const nw = Math.max(3, Math.min(100 - boxX, +(this.startBoxW + dwPct).toFixed(2)));
                            const nh = Math.max(3, Math.min(100 - boxY, +(this.startBoxH + dhPct).toFixed(2)));
                            this.$wire.fields[this.resizingKey].w = nw;
                            this.$wire.fields[this.resizingKey].h = nh;
                        } else if (this.cropActive && this.canvasRect) {
                            const curX = Math.max(0, Math.min(100, ((e.clientX - this.canvasRect.left) / this.canvasRect.width) * 100));
                            const curY = Math.max(0, Math.min(100, ((e.clientY - this.canvasRect.top) / this.canvasRect.height) * 100));
                            const x = Math.min(this.cropStartX, curX);
                            const y = Math.min(this.cropStartY, curY);
                            this.cropBox = {
                                x: +x.toFixed(2),
                                y: +y.toFixed(2),
                                w: +Math.max(5, Math.abs(curX - this.cropStartX)).toFixed(2),
                                h: +Math.max(5, Math.abs(curY - this.cropStartY)).toFixed(2),
                            };
                        }
                    },
                    onPointerUp() {
                        const activeKey = this.draggingKey || this.resizingKey;
                        this.draggingKey = null;
                        this.resizingKey = null;
                        this.cropActive = false;
                        if (activeKey && this.$wire.fields?.[activeKey]) {
                            this.$wire.set('selectedFieldKey', activeKey);
                        }
                    },
                    startCropDrag(e) {
                        if (!this.cropMode) return;
                        const canvas = this.$refs.designerCanvas;
                        if (!canvas) return;
                        this.canvasRect = canvas.getBoundingClientRect();
                        this.cropStartX = Math.max(0, Math.min(100, ((e.clientX - this.canvasRect.left) / this.canvasRect.width) * 100));
                        this.cropStartY = Math.max(0, Math.min(100, ((e.clientY - this.canvasRect.top) / this.canvasRect.height) * 100));
                        this.cropBox = { x: this.cropStartX, y: this.cropStartY, w: 5, h: 5 };
                        this.cropActive = true;
                    },
                    rotateImage(deg) {
                        const img = this.$refs.previewImg;
                        if (!img || !img.naturalWidth) return;
                        const canvas = document.createElement('canvas');
                        const ctx = canvas.getContext('2d');
                        if (Math.abs(deg) === 90) {
                            canvas.width = img.naturalHeight;
                            canvas.height = img.naturalWidth;
                        } else {
                            canvas.width = img.naturalWidth;
                            canvas.height = img.naturalHeight;
                        }
                        ctx.translate(canvas.width / 2, canvas.height / 2);
                        ctx.rotate((deg * Math.PI) / 180);
                        ctx.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);
                        const dataUrl = canvas.toDataURL('image/png');
                        this.$wire.applyClientImageData(dataUrl, canvas.width, canvas.height);
                    },
                    applyCrop() {
                        const img = this.$refs.previewImg;
                        if (!img || !img.naturalWidth) return;
                        const sx = Math.round((this.cropBox.x / 100) * img.naturalWidth);
                        const sy = Math.round((this.cropBox.y / 100) * img.naturalHeight);
                        const sw = Math.max(10, Math.round((this.cropBox.w / 100) * img.naturalWidth));
                        const sh = Math.max(10, Math.round((this.cropBox.h / 100) * img.naturalHeight));
                        const canvas = document.createElement('canvas');
                        canvas.width = sw;
                        canvas.height = sh;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(img, sx, sy, sw, sh, 0, 0, sw, sh);
                        const dataUrl = canvas.toDataURL('image/png');
                        this.$wire.applyClientImageData(dataUrl, sw, sh);
                        this.cropMode = false;
                    }
                 }"
                 x-effect="if ($wire.showDesignerModal) $nextTick(() => syncCanvasWidth())"
                 @resize.window="syncCanvasWidth()"
                 @pointermove.window="onPointerMove($event)"
                 @pointerup.window="onPointerUp()">

                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">{{ $isEdit ? 'Edit Cheque Template' : 'Create Cheque Template' }}</h3>
                        <p class="text-[11px] text-slate-500">Upload bank cheque scan, adjust orientation &amp; crop, enter physical leaf width/height in mm, and drag fields into position</p>
                    </div>
                    <button type="button" wire:click="closeDesignerModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="save" class="p-6 space-y-5 text-xs">
                    <!-- Ruler Warning -->
                    <div class="p-3 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 font-semibold">
                        Measure the physical pre-printed cheque leaf with a ruler and enter its exact width &amp; height in mm. Uploading a scan auto-computes height from the image aspect ratio once width is entered.
                    </div>

                    <!-- Basic Metadata Row -->
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Template Name *</label>
                            <input type="text" wire:model="template_name" placeholder="e.g. Corporate Current Account Leaf" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-semibold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('template_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Bank Name *</label>
                            <input type="text" wire:model="bank_name" placeholder="e.g. Bank Name" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-semibold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                            @error('bank_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Branch Name</label>
                            <input type="text" wire:model="branch_name" placeholder="Optional" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-semibold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                        </div>
                    </div>

                    <!-- Print Settings Row -->
                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Width (mm) *</label>
                            <input type="number" step="0.01" wire:model.live.debounce.300ms="width_mm" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-mono font-bold text-slate-900">
                            @error('width_mm') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Height (mm) *</label>
                            <input type="number" step="0.01" wire:model="height_mm" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-mono font-bold text-slate-900">
                            @error('height_mm') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Amount Box Mode *</label>
                            <select wire:model.live="amount_mode" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-semibold text-slate-900">
                                <option value="SPLIT">Split (OMR + Bz.)</option>
                                <option value="SINGLE">Single Box (OMR)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Date Format *</label>
                            <select wire:model="date_format" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-semibold text-slate-900">
                                @foreach($supportedDateFormats as $fmt => $lbl)
                                    <option value="{{ $fmt }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Default Print Mode *</label>
                            <select wire:model="default_print_mode" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-semibold text-slate-900">
                                <option value="LEAF">LEAF (Pre-printed paper)</option>
                                <option value="FULL">FULL (Blank paper + scan)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Upload + Image Tools -->
                    @php
                        $previewSrc = null;
                        if ($processedImageDataUrl) {
                            $previewSrc = $processedImageDataUrl;
                        } elseif ($imageUpload && method_exists($imageUpload, 'temporaryUrl')) {
                            try {
                                $previewSrc = $imageUpload->temporaryUrl();
                            } catch (\Throwable $e) {
                                $previewSrc = null;
                            }
                        } elseif ($image_path && $editingTemplateId) {
                            $previewSrc = route('finance.cheque-templates.image', $editingTemplateId) . '?v=' . md5((string) $image_path);
                        }
                    @endphp

                    <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-3">
                            <div>
                                <label class="block font-semibold text-slate-700 mb-1">Cheque Scan Image (PNG / JPG / WEBP, max 10 MB)</label>
                                <input type="file" wire:model="imageUpload" accept="image/png,image/jpeg,image/webp" class="text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-slate-200 file:text-slate-700 hover:file:bg-slate-300 cursor-pointer">
                                @error('imageUpload') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5">
                            @if($previewSrc)
                                <button type="button" @click="rotateImage(-90)" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 font-semibold cursor-pointer">Rotate -90&deg;</button>
                                <button type="button" @click="rotateImage(90)" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 font-semibold cursor-pointer">Rotate +90&deg;</button>
                                <button type="button" @click="cropMode = !cropMode" :class="cropMode ? 'bg-amber-600 text-white border-amber-600' : 'bg-white text-slate-700 border-slate-200'" class="px-2.5 py-1.5 rounded-lg border font-semibold cursor-pointer">
                                    <span x-text="cropMode ? 'Cancel Crop' : 'Crop Area'"></span>
                                </button>
                                <button type="button" x-show="cropMode" @click="applyCrop()" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer">Apply Crop</button>
                            @endif
                            <span class="mx-1 text-slate-300">|</span>
                            <span class="font-semibold text-slate-600">Nudge:</span>
                            <button type="button" wire:click="nudge(-0.5, 0)" class="px-2 py-1 rounded bg-white border border-slate-200 hover:bg-slate-100 font-mono font-bold cursor-pointer">X -0.5</button>
                            <button type="button" wire:click="nudge(0.5, 0)" class="px-2 py-1 rounded bg-white border border-slate-200 hover:bg-slate-100 font-mono font-bold cursor-pointer">X +0.5</button>
                            <button type="button" wire:click="nudge(0, -0.5)" class="px-2 py-1 rounded bg-white border border-slate-200 hover:bg-slate-100 font-mono font-bold cursor-pointer">Y -0.5</button>
                            <button type="button" wire:click="nudge(0, 0.5)" class="px-2 py-1 rounded bg-white border border-slate-200 hover:bg-slate-100 font-mono font-bold cursor-pointer">Y +0.5</button>
                            <button type="button" wire:click="resetNudge" class="px-2 py-1 rounded bg-white border border-slate-200 hover:bg-slate-100 font-semibold cursor-pointer">Reset ({{ number_format($nudge_x_mm, 1) }}, {{ number_format($nudge_y_mm, 1) }} mm)</button>
                        </div>
                    </div>

                    <!-- Visual Interactive Designer Canvas -->
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="font-bold text-slate-700 uppercase tracking-wider">Visual Field Placement Preview (Drag boxes to move, drag bottom-right corner to resize)</span>
                            <span class="text-[11px] text-slate-500">Selected: <strong x-text="$wire.selectedFieldKey"></strong></span>
                        </div>

                        <div class="p-4 rounded-xl bg-slate-100 border border-slate-200 flex justify-center overflow-auto">
                            <div x-ref="designerCanvas"
                                 @pointerdown="startCropDrag($event)"
                                 class="relative bg-white border border-slate-400 shadow-md select-none overflow-hidden"
                                 style="width: 100%; max-width: 780px; aspect-ratio: {{ max(80, (float) $width_mm) }} / {{ max(40, (float) $height_mm) }};">

                                @if($previewSrc)
                                    <img x-ref="previewImg"
                                         src="{{ $previewSrc }}"
                                         alt="Cheque template scan"
                                         class="absolute inset-0 w-full h-full object-fill pointer-events-none select-none">
                                @else
                                    <div class="absolute inset-0 flex items-center justify-center text-slate-300 font-semibold pointer-events-none">
                                        No scan uploaded — upload a PNG/JPG/WEBP scan above to align boxes visually
                                    </div>
                                @endif

                                <!-- Crop selection overlay -->
                                <div x-show="cropMode"
                                     class="absolute border-2 border-amber-500 bg-amber-400/20 pointer-events-none z-30"
                                     :style="`left:${cropBox.x}%; top:${cropBox.y}%; width:${cropBox.w}%; height:${cropBox.h}%;`"></div>

                                @foreach($fields as $key => $f)
                                    @php
                                        $hideForMode = ($amount_mode === 'SINGLE' && in_array($key, ['amount_rials', 'amount_baisa'], true))
                                            || ($amount_mode === 'SPLIT' && $key === 'amount_figures');
                                    @endphp
                                    @if(! $hideForMode && ! empty($f['enabled']))
                                        <div @pointerdown="startDrag($event, '{{ $key }}')"
                                             :class="$wire.selectedFieldKey === '{{ $key }}' ? 'border-rmsc-red ring-2 ring-rmsc-red/40 z-20' : 'border-indigo-600/80 hover:border-indigo-700 z-10'"
                                             class="absolute border border-dashed cursor-move overflow-hidden bg-transparent transition-colors"
                                             :style="`left:${$wire.fields['{{ $key }}'].x}%; top:${$wire.fields['{{ $key }}'].y}%; width:${$wire.fields['{{ $key }}'].w}%; height:${$wire.fields['{{ $key }}'].h || 6}%; text-align:${$wire.fields['{{ $key }}'].align}; font-family: Arial, Helvetica, sans-serif; line-height: 1.15; padding: 0; font-size:${previewFontPx($wire.fields['{{ $key }}'].font_size)}px; font-weight:${$wire.fields['{{ $key }}'].bold ? '700' : '400'};`">
                                            <span class="block w-full truncate text-slate-900 pointer-events-none"
                                                  :class="$wire.fields['{{ $key }}'].uppercase ? 'uppercase' : ''"
                                                  x-text="(['crossing_text','strike_or_bearer'].includes('{{ $key }}') && $wire.fields['{{ $key }}'].text) ? $wire.fields['{{ $key }}'].text : (sampleValues['{{ $key }}'] || '{{ $key }}')"></span>
                                            <div @pointerdown="startResize($event, '{{ $key }}')"
                                                 class="absolute right-0 bottom-0 w-3 h-3 bg-indigo-600 cursor-nwse-resize"
                                                 title="Resize"></div>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <!-- Field Inspector Bar -->
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-3">
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach($fieldLabels as $key => $label)
                                <button type="button"
                                        wire:click="$set('selectedFieldKey', '{{ $key }}')"
                                        class="px-2.5 py-1 rounded-lg border text-[11px] font-semibold cursor-pointer {{ $selectedFieldKey === $key ? 'bg-slate-900 text-white border-slate-900' : (! empty($fields[$key]['enabled']) ? 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100' : 'bg-slate-100 text-slate-400 border-slate-200 line-through') }}">
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>

                        @php $sf = $fields[$selectedFieldKey] ?? []; @endphp
                        <div class="grid grid-cols-2 sm:grid-cols-8 gap-2 items-end pt-2 border-t border-slate-200">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">X (%)</label>
                                <input type="number" step="any" wire:model.live="fields.{{ $selectedFieldKey }}.x" class="w-full h-8 rounded-lg border border-slate-200 px-2 font-mono text-xs">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Y (%)</label>
                                <input type="number" step="any" wire:model.live="fields.{{ $selectedFieldKey }}.y" class="w-full h-8 rounded-lg border border-slate-200 px-2 font-mono text-xs">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Width (%)</label>
                                <input type="number" step="any" wire:model.live="fields.{{ $selectedFieldKey }}.w" class="w-full h-8 rounded-lg border border-slate-200 px-2 font-mono text-xs">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Height (%)</label>
                                <input type="number" step="any" wire:model.live="fields.{{ $selectedFieldKey }}.h" class="w-full h-8 rounded-lg border border-slate-200 px-2 font-mono text-xs">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Font (pt)</label>
                                <input type="number" step="any" wire:model.live="fields.{{ $selectedFieldKey }}.font_size" class="w-full h-8 rounded-lg border border-slate-200 px-2 font-mono text-xs">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Align</label>
                                <select wire:model.live="fields.{{ $selectedFieldKey }}.align" class="w-full h-8 rounded-lg border border-slate-200 px-2 text-xs">
                                    <option value="left">Left</option>
                                    <option value="center">Center</option>
                                    <option value="right">Right</option>
                                </select>
                            </div>
                            <div class="sm:col-span-2 flex flex-wrap items-center gap-3 pb-1.5">
                                <label class="inline-flex items-center gap-1 cursor-pointer">
                                    <input type="checkbox" wire:model.live="fields.{{ $selectedFieldKey }}.enabled" class="rounded border-slate-300 text-rmsc-red">
                                    <span class="font-semibold">Enabled</span>
                                </label>
                                <label class="inline-flex items-center gap-1 cursor-pointer">
                                    <input type="checkbox" wire:model.live="fields.{{ $selectedFieldKey }}.bold" class="rounded border-slate-300 text-rmsc-red">
                                    <span class="font-semibold">Bold</span>
                                </label>
                                <label class="inline-flex items-center gap-1 cursor-pointer">
                                    <input type="checkbox" wire:model.live="fields.{{ $selectedFieldKey }}.uppercase" class="rounded border-slate-300 text-rmsc-red">
                                    <span class="font-semibold">Uppercase</span>
                                </label>
                            </div>
                        </div>

                        @if(in_array($selectedFieldKey, ['crossing_text', 'strike_or_bearer'], true))
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Stamp Text</label>
                                <input type="text" wire:model.live="fields.{{ $selectedFieldKey }}.text" class="w-64 h-8 rounded-lg border border-slate-200 px-2.5 text-xs font-semibold">
                            </div>
                        @endif
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-slate-100">
                        <label class="inline-flex items-center cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                            <span class="ml-2 font-semibold text-slate-700">Template Active</span>
                        </label>
                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="closeDesignerModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                            <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold rounded-xl shadow-xs cursor-pointer">
                                {{ $isEdit ? 'Update Template' : 'Save Template' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Duplicate Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showDuplicateModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div class="bg-white rounded-2xl max-w-md w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base">Duplicate Cheque Template</h3>
                    <button type="button" wire:click="closeDuplicateModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <form wire:submit.prevent="executeDuplicate" class="p-6 space-y-4 text-xs">
                    <div>
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">New Template Name *</label>
                        <input type="text" wire:model="duplicate_template_name" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-semibold text-slate-900">
                        @error('duplicate_template_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 uppercase tracking-wider mb-1">Target Branch Name</label>
                        <input type="text" wire:model="duplicate_branch_name" placeholder="Optional branch label" class="w-full h-9 rounded-xl border border-slate-200 px-3 font-semibold text-slate-900">
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" wire:click="closeDuplicateModal" class="px-4 py-2 border border-slate-200 rounded-xl font-semibold text-slate-700 cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold rounded-xl cursor-pointer">Create Copy</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Toggle Status Confirmation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showToggleModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div class="bg-white rounded-2xl max-w-md w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="p-6 text-center space-y-3">
                    <h3 class="font-bold text-slate-900 text-base">{{ $togglingNextActive ? 'Activate' : 'Deactivate' }} Cheque Template?</h3>
                    <p class="text-xs text-slate-600">Confirm changing status for <strong class="text-slate-900">{{ $togglingLabel }}</strong>.</p>
                </div>
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex justify-center gap-3">
                    <button type="button" wire:click="closeToggleModal" class="px-4 py-2 border border-slate-200 bg-white text-slate-700 font-semibold text-xs rounded-xl cursor-pointer">Cancel</button>
                    <button type="button" wire:click="executeToggleStatus" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs rounded-xl cursor-pointer">Confirm</button>
                </div>
            </div>
        </div>
    </template>

    <!-- Delete Confirmation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showDeleteModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div class="bg-white rounded-2xl max-w-md w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="p-6 text-center space-y-3">
                    <h3 class="font-bold text-slate-900 text-base">Delete Cheque Template?</h3>
                    <p class="text-xs text-slate-600">Are you sure you want to delete <strong class="text-slate-900">{{ $deletingLabel }}</strong>? This action cannot be undone.</p>
                </div>
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex justify-center gap-3">
                    <button type="button" wire:click="closeDeleteModal" class="px-4 py-2 border border-slate-200 bg-white text-slate-700 font-semibold text-xs rounded-xl cursor-pointer">Cancel</button>
                    <button type="button" wire:click="executeDelete" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs rounded-xl cursor-pointer">Delete Template</button>
                </div>
            </div>
        </div>
    </template>
</div>
