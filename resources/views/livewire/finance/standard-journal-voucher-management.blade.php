<div class="space-y-6" style="padding-bottom: 5rem;">
    <style>
        .sjv-overlay { position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(15, 23, 42, .55); backdrop-filter: blur(4px); overflow-y: auto; }
        .sjv-dialog { position: relative; background: #fff; border-radius: 1rem; border: 1px solid #e2e8f0; box-shadow: 0 25px 50px -12px rgba(15, 23, 42, .25); width: 100%; max-height: calc(100vh - 2rem); display: flex; flex-direction: column; overflow: hidden; }
        .sjv-dialog.sjv-w-4xl { max-width: 56rem; }
        .sjv-dialog.sjv-w-md { max-width: 28rem; }
        .sjv-head { flex: none; display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.5rem; border-bottom: 1px solid #e2e8f0; background: #f8fafc; }
        .sjv-body { flex: 1 1 auto; overflow-y: auto; padding: 1.25rem 1.5rem; }
        .sjv-foot { flex: none; display: flex; align-items: center; justify-content: flex-end; gap: .75rem; padding: .9rem 1.5rem; border-top: 1px solid #e2e8f0; background: #f8fafc; }

        /* Grid classes missing from the compiled CSS */
        @media (min-width: 768px) {
            .sjv-dialog .md\:grid-cols-12 { grid-template-columns: repeat(12, minmax(0, 1fr)); }
            .sjv-dialog .md\:col-span-1 { grid-column: span 1 / span 1; }
            .sjv-dialog .md\:col-span-2 { grid-column: span 2 / span 2; }
            .sjv-dialog .md\:col-span-3 { grid-column: span 3 / span 3; }
            .sjv-dialog .md\:col-span-4 { grid-column: span 4 / span 4; }
        }
    </style>

    <!-- Masthead -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="font-heading font-bold text-2xl text-slate-900 tracking-tight">Standard Journal Vouchers</h1>
            <p class="text-xs text-slate-500 mt-1 font-medium">Reusable journal voucher templates (SJV) for recurring postings via General Ledger</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            @can('create', \App\Models\JournalEntry::class)
                <button type="button"
                        wire:click="openPostModal"
                        class="h-9 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Post from Template</span>
                </button>
            @endcan
            @can('create', \App\Models\StandardJournalTemplate::class)
                <button type="button"
                        wire:click="openCreateTemplateModal"
                        class="h-9 px-4 rounded-xl bg-rmsc-red hover:brightness-95 text-white text-xs font-semibold transition flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Template</span>
                </button>
            @endcan
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs flex flex-wrap items-center gap-3">
        <div class="relative flex-1 min-w-[220px]">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
            <input type="text"
                   wire:model.live.debounce.300ms="search"
                   placeholder="Search template code, name, or narration..."
                   style="padding-left: 2.5rem !important;"
                   class="w-full h-9 pr-3 rounded-xl border border-slate-200 bg-slate-50/60 focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs text-slate-800 transition">
        </div>

        <select wire:model.live="status_filter"
                class="h-9 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 pl-3 pr-8 cursor-pointer">
            <option value="">All Statuses</option>
            <option value="active">Active Only</option>
            <option value="inactive">Inactive Only</option>
        </select>

        @if($search !== '' || $status_filter !== '')
            <button type="button"
                    wire:click="$set('search', ''); $set('status_filter', '')"
                    class="h-9 px-3 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:text-rmsc-red hover:border-rmsc-red transition cursor-pointer">
                Reset
            </button>
        @endif
    </div>

    <!-- Templates Directory -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between">
            <div>
                <h2 class="font-heading font-bold text-sm text-slate-900">SJV Templates</h2>
                <p class="text-[11px] text-slate-500">Create reusable account splits and post balanced SJV journals</p>
            </div>
            <span class="text-xs font-semibold text-slate-500">{{ $templates->total() }} {{ \Illuminate\Support\Str::plural('template', $templates->total()) }}</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Code</th>
                        <th class="py-3 px-4">Template Name &amp; Narration</th>
                        <th class="py-3 px-4">Default Branch</th>
                        <th class="py-3 px-4">Lines Preview</th>
                        <th class="py-3 px-4 text-center">Postings</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($templates as $tpl)
                        @php
                            $usedCount = (int) ($tpl->journals_count ?? 0);
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="py-3 px-4 font-mono font-bold text-slate-900 whitespace-nowrap">{{ $tpl->template_code }}</td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-900">{{ $tpl->template_name }}</div>
                                @if($tpl->narration)
                                    <div class="text-[11px] text-slate-500 mt-0.5 line-clamp-1">{{ $tpl->narration }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-slate-600 whitespace-nowrap">
                                {{ $tpl->branch ? "{$tpl->branch->branch_code} — {$tpl->branch->branch_name}" : 'Any / HQ' }}
                            </td>
                            <td class="py-3 px-4">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($tpl->lines->take(4) as $tline)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold border {{ $tline->side === 'DEBIT' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-sky-50 text-sky-700 border-sky-200' }}">
                                            <span>{{ $tline->side === 'DEBIT' ? 'DR' : 'CR' }}</span>
                                            <span>{{ $tline->account?->account_code ?? '#' . $tline->account_id }}</span>
                                            @if($tline->default_amount !== null && (float) $tline->default_amount > 0)
                                                <span class="font-mono">({{ $tline->currency_code }} {{ number_format((float) $tline->default_amount, 3) }})</span>
                                            @endif
                                        </span>
                                    @endforeach
                                    @if($tpl->lines->count() > 4)
                                        <span class="text-[10px] font-semibold text-slate-400">+{{ $tpl->lines->count() - 4 }} more</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 px-4 text-center font-mono font-semibold text-slate-700">{{ $usedCount }}</td>
                            <td class="py-3 px-4 text-center">
                                @if($tpl->is_active)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Active</span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">Inactive</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @if($tpl->is_active)
                                        @can('create', \App\Models\JournalEntry::class)
                                            <button type="button"
                                                    wire:click="openPostModal({{ $tpl->template_id }})"
                                                    class="px-2.5 py-1 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-semibold transition cursor-pointer">
                                                Post
                                            </button>
                                        @endcan
                                    @endif

                                    @can('update', $tpl)
                                        <button type="button"
                                                wire:click="openEditTemplateModal({{ $tpl->template_id }})"
                                                class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:border-slate-300 text-slate-700 text-[11px] font-semibold transition cursor-pointer">
                                            Edit
                                        </button>
                                        <button type="button"
                                                wire:click="openToggleModal({{ $tpl->template_id }})"
                                                class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:border-amber-300 text-amber-700 text-[11px] font-semibold transition cursor-pointer">
                                            {{ $tpl->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    @endcan

                                    @if($usedCount === 0)
                                        @can('delete', $tpl)
                                            <button type="button"
                                                    wire:click="openDeleteModal({{ $tpl->template_id }})"
                                                    class="px-2.5 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-semibold transition cursor-pointer">
                                                Delete
                                            </button>
                                        @endcan
                                    @else
                                        <span class="px-2 py-1 rounded-lg bg-slate-100 text-slate-400 text-[10px] font-semibold cursor-not-allowed"
                                              title="Used templates cannot be deleted; deactivate instead">
                                            In Use
                                        </span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 px-4 text-center text-slate-400">
                                No standard journal templates found. Click <strong>New Template</strong> to create one.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($templates->hasPages())
            <div class="px-5 py-3 border-t border-slate-200 bg-slate-50/50">
                {{ $templates->links() }}
            </div>
        @endif
    </div>

    <!-- Recent SJV Postings -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between">
            <div>
                <h2 class="font-heading font-bold text-sm text-slate-900">Recent SJV Postings</h2>
                <p class="text-[11px] text-slate-500">Posted General Ledger journals generated from Standard Journal Templates</p>
            </div>
            @if(Route::has('finance.journal-entries'))
                <a href="{{ route('finance.journal-entries', ['source_filter' => 'SJV']) }}"
                   class="text-xs font-semibold text-rmsc-red hover:underline">
                    View all in Journal Entries &rarr;
                </a>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-2.5 px-4">Journal No</th>
                        <th class="py-2.5 px-4">Date</th>
                        <th class="py-2.5 px-4">Template</th>
                        <th class="py-2.5 px-4">Branch</th>
                        <th class="py-2.5 px-4">Narration</th>
                        <th class="py-2.5 px-4 text-right">Amount ({{ $baseCurrencyCode }})</th>
                        <th class="py-2.5 px-4 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($recentPostings as $je)
                        <tr class="hover:bg-slate-50/60">
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-900 whitespace-nowrap">{{ $je->journal_number }}</td>
                            <td class="py-2.5 px-4 text-slate-600 whitespace-nowrap">{{ $je->journal_date?->format('Y-m-d') }}</td>
                            <td class="py-2.5 px-4 text-slate-700 font-medium">
                                {{ $je->reference_no ? "{$je->reference_no}" : '' }}
                                @if($je->source_id && isset($templateNamesById[$je->source_id]))
                                    <span class="text-slate-500">— {{ $templateNamesById[$je->source_id] }}</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-4 text-slate-600">{{ $je->branch?->branch_name ?? 'HQ' }}</td>
                            <td class="py-2.5 px-4 text-slate-600">{{ $je->narration }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-slate-900">{{ number_format((float) $je->total_debit, 3) }}</td>
                            <td class="py-2.5 px-4 text-center">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold {{ $je->status === 'POSTED' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $je->status }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 px-4 text-center text-slate-400">No SJV journals posted yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Create / Edit Template Modal -->
    @if($showTemplateModal)
        <template x-teleport="body">
            <div class="sjv-overlay">
                <div class="sjv-dialog sjv-w-4xl" role="dialog" aria-modal="true" aria-label="{{ $isEditTemplate ? 'Edit SJV Template' : 'New SJV Template' }}">
                    <div class="sjv-head">
                        <div>
                            <h3 class="font-heading font-bold text-base text-slate-900">
                                {{ $isEditTemplate ? 'Edit Standard Journal Template' : 'New Standard Journal Template' }}
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">Define reusable accounts &amp; sides. Default amounts are optional and checked for balance only when given.</p>
                        </div>
                        <button type="button" wire:click="closeModals" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="sjv-body space-y-5">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Template Code <span class="text-rose-500">*</span></label>
                                <input type="text"
                                       wire:model="template_code"
                                       placeholder="e.g. RENT-MTH"
                                       class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono font-semibold uppercase text-slate-900 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                                @error('template_code') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Template Name <span class="text-rose-500">*</span></label>
                                <input type="text"
                                       wire:model="template_name"
                                       placeholder="e.g. Monthly Office Rent Accrual"
                                       class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                                @error('template_name') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Default Branch (Optional)</label>
                                <select wire:model="template_branch_id"
                                        class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                                    <option value="">Any / Headquarters</option>
                                    @foreach($branches as $b)
                                        <option value="{{ $b->branch_id }}">{{ $b->branch_code }} — {{ $b->branch_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                            <div class="md:col-span-3">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Default Narration</label>
                                <input type="text"
                                       wire:model="template_narration"
                                       placeholder="Standard memo pre-filled when posting from this template"
                                       class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                            </div>
                            <label class="inline-flex items-center gap-2 h-9 px-3 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer" style="align-self: end;">
                                <input type="checkbox" wire:model="template_is_active" class="rounded border-slate-300 text-rmsc-red focus:ring-rmsc-red">
                                <span class="text-xs font-semibold text-slate-700">Active Template</span>
                            </label>
                        </div>

                        <!-- Template Lines -->
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <h4 class="font-heading font-bold text-xs uppercase tracking-wider text-slate-700">Template Lines (Min. 2)</h4>
                                <button type="button"
                                        wire:click="addTemplateLine"
                                        class="h-7 px-2.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer">
                                    + Add Line
                                </button>
                            </div>

                            <div class="space-y-2.5">
                                @foreach($templateLines as $index => $line)
                                    <div wire:key="sjv-tline-{{ $index }}"
                                         class="grid grid-cols-1 md:grid-cols-12 gap-2 items-start p-3 rounded-xl border border-slate-200 bg-slate-50/60">
                                        <div class="md:col-span-4 min-w-0">
                                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Account <span class="text-rose-500">*</span></label>
                                            <x-searchable-select
                                                wire:model="templateLines.{{ $index }}.account_id"
                                                :options="$accountOptions"
                                                placeholder="Select posting account..."
                                                emptyText="No matching posting accounts"
                                                class="w-full h-9 rounded-xl" />
                                            @error("templateLines.{$index}.account_id") <span class="text-[11px] text-rose-600 mt-0.5 block">{{ $message }}</span> @enderror
                                        </div>

                                        <div class="md:col-span-2">
                                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Side <span class="text-rose-500">*</span></label>
                                            <select wire:model.live="templateLines.{{ $index }}.side"
                                                    class="w-full h-9 rounded-xl border border-slate-200 bg-white px-2.5 text-xs font-bold text-slate-800">
                                                <option value="DEBIT">DEBIT (DR)</option>
                                                <option value="CREDIT">CREDIT (CR)</option>
                                            </select>
                                        </div>

                                        <div class="md:col-span-2">
                                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Currency</label>
                                            <select wire:model.live="templateLines.{{ $index }}.currency_code"
                                                    class="w-full h-9 rounded-xl border border-slate-200 bg-white px-2.5 text-xs font-mono font-semibold text-slate-800">
                                                @foreach($currencies as $cur)
                                                    <option value="{{ $cur->currency_code }}">{{ $cur->currency_code }}</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="md:col-span-2">
                                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Default Amt</label>
                                            <input type="number"
                                                   step="0.001"
                                                   min="0"
                                                   wire:model.live.debounce.250ms="templateLines.{{ $index }}.default_amount"
                                                   placeholder="Optional"
                                                   class="w-full h-9 rounded-xl border border-slate-200 bg-white px-2.5 text-xs font-mono font-bold text-right text-slate-900">
                                        </div>

                                        <div class="md:col-span-2 flex items-end gap-1.5">
                                            <div class="flex-1 min-w-0">
                                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Memo</label>
                                                <input type="text"
                                                       wire:model="templateLines.{{ $index }}.narration"
                                                       placeholder="Optional"
                                                       class="w-full h-9 rounded-xl border border-slate-200 bg-white px-2.5 text-xs text-slate-800">
                                            </div>
                                            @if(count($templateLines) > 2)
                                                <button type="button"
                                                        wire:click="removeTemplateLine({{ $index }})"
                                                        class="h-9 w-8 inline-flex items-center justify-center rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer"
                                                        title="Remove line">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <!-- Template Default Balance Preview -->
                            <div class="p-3 rounded-xl border {{ !$templatePreview['has_amounts'] ? 'bg-slate-50 border-slate-200 text-slate-600' : ($templatePreview['is_balanced'] ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800') }} flex flex-wrap items-center justify-between gap-3 text-xs">
                                @if(! $templatePreview['has_amounts'])
                                    <span>No default amounts set — users will enter amounts at posting time.</span>
                                @else
                                    <div class="flex items-center gap-4 font-mono font-bold">
                                        <span>Default DR: {{ number_format($templatePreview['total_debit'], 3) }} {{ $baseCurrencyCode }}</span>
                                        <span>Default CR: {{ number_format($templatePreview['total_credit'], 3) }} {{ $baseCurrencyCode }}</span>
                                        @if($templatePreview['difference'] >= 0.001)
                                            <span>Diff: {{ number_format($templatePreview['difference'], 3) }} {{ $baseCurrencyCode }}</span>
                                        @endif
                                    </div>
                                    <span class="font-bold">
                                        {{ $templatePreview['is_balanced'] ? 'Default Amounts Balanced' : 'Default Amounts Unbalanced' }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="sjv-foot" x-data="{ submitting: false }">
                        <button type="button" wire:click="closeModals" class="h-9 px-4 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Cancel
                        </button>
                        <button type="button"
                                :disabled="submitting"
                                @click.prevent="if (submitting) return; submitting = true; $wire.saveTemplate().finally(() => { submitting = false; })"
                                class="h-9 px-4 rounded-xl bg-rmsc-red hover:brightness-95 disabled:opacity-60 text-white text-xs font-semibold cursor-pointer">
                            {{ $isEditTemplate ? 'Update Template' : 'Save Template' }}
                        </button>
                    </div>
                </div>
            </div>
        </template>
    @endif

    <!-- Post from Template Modal -->
    @if($showPostModal)
        <template x-teleport="body">
            <div class="sjv-overlay">
                <div class="sjv-dialog sjv-w-4xl" role="dialog" aria-modal="true" aria-label="Post from Standard Journal Template">
                    <div class="sjv-head">
                        <div>
                            <h3 class="font-heading font-bold text-base text-slate-900">Post from Standard Journal Template (SJV)</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Select template, adjust amounts &amp; date, verify balance, and post via General Ledger</p>
                        </div>
                        <button type="button" wire:click="closeModals" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="sjv-body space-y-5">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="md:col-span-1">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Template <span class="text-rose-500">*</span></label>
                                <x-searchable-select
                                    wire:model.live="post_template_id"
                                    :options="$templateOptions"
                                    placeholder="Pick active template..."
                                    emptyText="No active templates"
                                    class="w-full h-9 rounded-xl" />
                                @error('post_template_id') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Journal Date <span class="text-rose-500">*</span></label>
                                <input type="date"
                                       wire:model.live="post_date"
                                       class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                                @error('post_date') <span class="text-[11px] text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Branch</label>
                                <select wire:model="post_branch_id"
                                        class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                                    <option value="">Headquarters / General</option>
                                    @foreach($branches as $b)
                                        <option value="{{ $b->branch_id }}">{{ $b->branch_code }} — {{ $b->branch_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Journal Narration</label>
                            <input type="text"
                                   wire:model="post_narration"
                                   placeholder="Journal entry description"
                                   class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-medium text-slate-900 focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10">
                        </div>

                        @if(! empty($postLines))
                            <div class="border border-slate-200 rounded-xl overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                            <th class="py-2.5 px-3">Account</th>
                                            <th class="py-2.5 px-3 w-20 text-center">Side</th>
                                            <th class="py-2.5 px-3 w-24">Curr / Rate</th>
                                            <th class="py-2.5 px-3">Line Narration</th>
                                            <th class="py-2.5 px-3 w-36 text-right">Amount</th>
                                            <th class="py-2.5 px-3 w-32 text-right">Base ({{ $baseCurrencyCode }})</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach($postLines as $idx => $pline)
                                            @php
                                                $conv = $postPreview['lines'][$idx] ?? ['is_foreign' => false, 'has_rate' => true, 'rate' => 1.0, 'base_amount' => 0.0];
                                            @endphp
                                            <tr wire:key="sjv-pline-{{ $idx }}">
                                                <td class="py-2.5 px-3 font-medium text-slate-900">{{ $pline['account_label'] }}</td>
                                                <td class="py-2.5 px-3 text-center">
                                                    <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold {{ $pline['side'] === 'DEBIT' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-sky-50 text-sky-700 border border-sky-200' }}">
                                                        {{ $pline['side'] === 'DEBIT' ? 'DR' : 'CR' }}
                                                    </span>
                                                </td>
                                                <td class="py-2.5 px-3 font-mono text-[11px] text-slate-600">
                                                    <div>{{ $pline['currency_code'] }}</div>
                                                    @if($conv['is_foreign'])
                                                        <div class="text-[10px] {{ $conv['has_rate'] ? 'text-slate-400' : 'text-rose-600 font-bold' }}">
                                                            {{ $conv['has_rate'] ? '@' . number_format((float) $conv['rate'], 4) : 'No rate' }}
                                                        </div>
                                                    @endif
                                                </td>
                                                <td class="py-2.5 px-3">
                                                    <input type="text"
                                                           wire:model="postLines.{{ $idx }}.narration"
                                                           placeholder="Optional line memo"
                                                           class="w-full h-8 rounded-lg border border-slate-200 px-2.5 text-xs text-slate-800">
                                                </td>
                                                <td class="py-2.5 px-3">
                                                    <input type="number"
                                                           step="0.001"
                                                           min="0"
                                                           wire:model.live.debounce.200ms="postLines.{{ $idx }}.amount"
                                                           placeholder="0.000"
                                                           class="w-full h-8 rounded-lg border border-slate-200 px-2.5 text-xs font-mono font-bold text-right text-slate-900">
                                                    @error("postLines.{$idx}.amount") <span class="text-[10px] text-rose-600 block mt-0.5">{{ $message }}</span> @enderror
                                                </td>
                                                <td class="py-2.5 px-3 text-right font-mono font-semibold text-slate-700">
                                                    {{ number_format((float) $conv['base_amount'], 3) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <!-- Balance Preview Banner -->
                            <div class="p-3.5 rounded-xl border {{ $postPreview['is_balanced'] ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800' }} flex flex-wrap items-center justify-between gap-3 text-xs">
                                <div class="flex flex-wrap items-center gap-5 font-mono font-bold">
                                    <span>Total Debit: {{ number_format($postPreview['total_debit'], 3) }} {{ $baseCurrencyCode }}</span>
                                    <span>Total Credit: {{ number_format($postPreview['total_credit'], 3) }} {{ $baseCurrencyCode }}</span>
                                    <span>Difference: {{ number_format($postPreview['difference'], 3) }} {{ $baseCurrencyCode }}</span>
                                </div>
                                <span class="font-bold uppercase tracking-wider text-[11px]">
                                    @if($postPreview['has_missing_rates'])
                                        Missing Exchange Rate
                                    @elseif($postPreview['is_balanced'])
                                        Balanced &amp; Ready to Post
                                    @else
                                        Unbalanced Entry
                                    @endif
                                </span>
                            </div>
                        @else
                            <div class="p-8 rounded-xl border border-dashed border-slate-300 text-center text-xs text-slate-500">
                                Select an active template above to load its accounts and enter amounts.
                            </div>
                        @endif
                    </div>

                    <div class="sjv-foot" x-data="{ submitting: false }">
                        <button type="button" wire:click="closeModals" class="h-9 px-4 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                            Cancel
                        </button>
                        <button type="button"
                                :disabled="submitting"
                                @click.prevent="if (submitting) return; submitting = true; $wire.postFromTemplate().finally(() => { submitting = false; })"
                                class="h-9 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-60 text-white text-xs font-semibold cursor-pointer">
                            Post Journal Voucher (SJV)
                        </button>
                    </div>
                </div>
            </div>
        </template>
    @endif

    <!-- Toggle Active Confirmation Modal -->
    @if($showToggleModal)
        <template x-teleport="body">
            <div class="sjv-overlay">
                <div class="sjv-dialog sjv-w-md" role="dialog" aria-modal="true" aria-label="Confirm Template Status Change">
                    <div class="sjv-head">
                        <h3 class="font-heading font-bold text-base text-slate-900">
                            {{ $templateToToggleNextActive ? 'Activate Template' : 'Deactivate Template' }}
                        </h3>
                        <button type="button" wire:click="closeModals" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="sjv-body text-xs text-slate-600 space-y-2">
                        <p>
                            Are you sure you want to {{ $templateToToggleNextActive ? 'activate' : 'deactivate' }}
                            <strong class="text-slate-900">{{ $templateToToggleLabel }}</strong>?
                        </p>
                        @if(! $templateToToggleNextActive)
                            <p class="text-slate-500">Existing posted SJV journals remain intact, but users will not be able to post new vouchers from an inactive template.</p>
                        @endif
                    </div>
                    <div class="sjv-foot">
                        <button type="button" wire:click="closeModals" class="h-9 px-4 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                        <button type="button" wire:click="confirmToggleActive" class="h-9 px-4 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold cursor-pointer">
                            Confirm {{ $templateToToggleNextActive ? 'Activation' : 'Deactivation' }}
                        </button>
                    </div>
                </div>
            </div>
        </template>
    @endif

    <!-- Delete Confirmation Modal -->
    @if($showDeleteModal)
        <template x-teleport="body">
            <div class="sjv-overlay">
                <div class="sjv-dialog sjv-w-md" role="dialog" aria-modal="true" aria-label="Confirm Delete Template">
                    <div class="sjv-head">
                        <h3 class="font-heading font-bold text-base text-slate-900">Delete Template</h3>
                        <button type="button" wire:click="closeModals" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="sjv-body text-xs text-slate-600">
                        <p>Are you sure you want to permanently delete template <strong class="text-slate-900">{{ $templateToDeleteLabel }}</strong>? This action cannot be undone.</p>
                    </div>
                    <div class="sjv-foot">
                        <button type="button" wire:click="closeModals" class="h-9 px-4 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                        <button type="button" wire:click="deleteTemplate" class="h-9 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold cursor-pointer">
                            Confirm Delete
                        </button>
                    </div>
                </div>
            </div>
        </template>
    @endif
</div>