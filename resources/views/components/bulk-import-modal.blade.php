@props([
    'masterLabel' => 'Master Data',
])

@php
    $preview = $this->importPreview ?? null;
    $errToken = $this->importErrorToken ?? null;
@endphp

<div x-data="{ open: @entangle('showImportModal') }"
     x-show="open"
     class="fixed inset-0 z-50 overflow-y-auto"
     style="display: none;"
     x-cloak>
    <!-- Backdrop -->
    <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity"
         @click="open = false; $wire.closeImportModal()"></div>

    <!-- Modal Content -->
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-[640px] rounded-2xl bg-white shadow-2xl transition-all border border-slate-200">
            <!-- Header -->
            <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                <div>
                    <h3 class="text-base font-bold text-slate-900 font-heading">
                        Bulk Import — {{ $masterLabel }}
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">Upload an Excel (.xlsx) or CSV file to import or update records.</p>
                </div>
                <button type="button"
                        wire:click="closeImportModal"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 transition">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Body -->
            <div class="px-6 py-5 space-y-5">
                <!-- Template hint & download -->
                <div class="flex items-center justify-between gap-3 p-3.5 bg-slate-50 rounded-xl border border-slate-200/80">
                    <div class="flex items-center space-x-3">
                        <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold text-sm shrink-0">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </div>
                        <div>
                            <div class="text-xs font-semibold text-slate-800">Need a starting template?</div>
                            <div class="text-[11px] text-slate-500">Includes correct headers, example row, and valid lookup values.</div>
                        </div>
                    </div>
                    <button type="button"
                            wire:click="downloadTemplate('xlsx')"
                            class="inline-flex items-center shrink-0 px-3 py-1.5 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg border border-emerald-200 transition cursor-pointer">
                        <svg class="w-3.5 h-3.5 mr-1.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                        </svg>
                        Download Template
                    </button>
                </div>

                <!-- File Upload Box -->
                <div class="space-y-2">
                    <label class="block text-xs font-semibold text-slate-700">Select File (.xlsx, .csv)</label>
                    <div class="relative border-2 border-dashed border-slate-300 hover:border-slate-400 rounded-xl p-6 text-center bg-slate-50/50 transition">
                        <input type="file"
                               wire:model="bulkImportFile"
                               accept=".xlsx,.xls,.csv"
                               class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10" />

                        <div class="space-y-1">
                            <svg class="mx-auto h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                            </svg>
                            <div class="text-xs text-slate-600 font-medium">
                                <span class="text-rmsc-red font-semibold hover:underline">Click to browse</span> or drag and drop
                            </div>
                            <p class="text-[11px] text-slate-400">Excel (.xlsx) or CSV up to 10MB</p>
                        </div>
                    </div>

                    <div wire:loading wire:target="bulkImportFile" class="text-xs text-rmsc-red font-semibold flex items-center mt-1">
                        <svg class="animate-spin -ml-1 mr-2 h-3.5 w-3.5 text-rmsc-red" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        Uploading and analyzing file...
                    </div>
                    @error('bulkImportFile')
                        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
                    @enderror
                </div>

                <!-- Preview Results (if available) -->
                @if($preview)
                    <div class="space-y-4 pt-2 border-t border-slate-100">
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-500">File Analysis & Preview</div>

                        <!-- 4 Stat Cards -->
                        <div class="grid grid-cols-4 gap-3">
                            <div class="p-3 bg-blue-50/70 border border-blue-100 rounded-xl text-center">
                                <div class="text-lg font-bold text-blue-700">{{ number_format($preview['total'] ?? 0) }}</div>
                                <div class="text-[10px] font-semibold uppercase text-blue-600 tracking-wide mt-0.5">Total Rows</div>
                            </div>
                            <div class="p-3 bg-emerald-50/70 border border-emerald-100 rounded-xl text-center">
                                <div class="text-lg font-bold text-emerald-700">{{ number_format($preview['will_create'] ?? 0) }}</div>
                                <div class="text-[10px] font-semibold uppercase text-emerald-600 tracking-wide mt-0.5">New Records</div>
                            </div>
                            <div class="p-3 bg-amber-50/70 border border-amber-100 rounded-xl text-center">
                                <div class="text-lg font-bold text-amber-700">{{ number_format($preview['will_update'] ?? 0) }}</div>
                                <div class="text-[10px] font-semibold uppercase text-amber-600 tracking-wide mt-0.5">Will Update</div>
                            </div>
                            <div class="p-3 bg-rose-50/70 border border-rose-100 rounded-xl text-center">
                                <div class="text-lg font-bold text-rose-700">{{ number_format(count($preview['errors'] ?? [])) }}</div>
                                <div class="text-[10px] font-semibold uppercase text-rose-600 tracking-wide mt-0.5">Errors / Skipped</div>
                            </div>
                        </div>

                        <!-- Errors Box -->
                        @if(!empty($preview['errors']))
                            <div class="p-3.5 bg-rose-50/80 border border-rose-200 rounded-xl space-y-2">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center text-xs font-bold text-rose-800">
                                        <svg class="w-4 h-4 mr-1.5 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        {{ count($preview['errors']) }} row(s) contain validation errors:
                                    </div>
                                    @if($errToken)
                                        <button type="button"
                                                wire:click="downloadImportErrors"
                                                class="text-xs font-semibold text-rose-700 hover:text-rose-900 underline flex items-center cursor-pointer">
                                            <svg class="w-3.5 h-3.5 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                            </svg>
                                            Download Error List (.csv)
                                        </button>
                                    @endif
                                </div>
                                <div class="max-h-36 overflow-y-auto border border-rose-200/60 rounded-lg bg-white">
                                    <table class="w-full text-left text-xs">
                                        <thead class="bg-rose-100/50 text-rose-800 sticky top-0">
                                            <tr>
                                                <th class="py-1.5 px-3 font-semibold">Row</th>
                                                <th class="py-1.5 px-3 font-semibold">Field</th>
                                                <th class="py-1.5 px-3 font-semibold">Reason</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-rose-100 text-slate-700">
                                            @foreach(array_slice($preview['errors'], 0, 20) as $err)
                                                <tr>
                                                    <td class="py-1 px-3 font-mono font-bold text-rose-700">{{ $err['row'] ?? '-' }}</td>
                                                    <td class="py-1 px-3 font-mono text-[11px] text-slate-600">{{ $err['column'] ?? '-' }}</td>
                                                    <td class="py-1 px-3 text-rose-600 text-[11px]">{{ $err['message'] ?? '-' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @if(count($preview['errors']) > 20)
                                    <div class="text-[10px] text-slate-500 italic text-right">Showing first 20 errors. Download CSV for full list.</div>
                                @endif
                            </div>
                        @endif

                        <!-- Warnings Box -->
                        @if(!empty($preview['warnings']))
                            <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl space-y-1">
                                <div class="text-xs font-bold text-amber-800 flex items-center">
                                    <svg class="w-4 h-4 mr-1.5 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    {{ count($preview['warnings']) }} warning(s):
                                </div>
                                <ul class="text-[11px] text-amber-700 list-disc list-inside space-y-0.5 max-h-20 overflow-y-auto">
                                    @foreach(array_slice($preview['warnings'], 0, 5) as $warn)
                                        <li>{{ $warn }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            <!-- Footer -->
            <div class="flex items-center justify-end space-x-3 border-t border-slate-100 bg-slate-50/50 px-6 py-4 rounded-b-2xl">
                <button type="button"
                        wire:click="closeImportModal"
                        class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-100 transition cursor-pointer">
                    Cancel
                </button>
                <button type="button"
                        wire:click="confirmImport"
                        wire:loading.attr="disabled"
                        @if(!$preview || (($preview['will_create'] ?? 0) === 0 && ($preview['will_update'] ?? 0) === 0)) disabled @endif
                        class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark disabled:bg-slate-300 disabled:cursor-not-allowed text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center cursor-pointer">
                    <span wire:loading.remove wire:target="confirmImport">
                        Confirm & Import Records
                    </span>
                    <span wire:loading wire:target="confirmImport" class="flex items-center">
                        <svg class="animate-spin -ml-1 mr-2 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        Importing...
                    </span>
                </button>
            </div>
        </div>
    </div>
</div>