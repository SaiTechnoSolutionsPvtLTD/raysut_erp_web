<div class="space-y-6" style="padding-bottom: 5rem;">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Fiscal Periods</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Manage accounting fiscal years and open or close monthly posting periods</p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if($this->canCreate)
                <button wire:click="openCreateYearModal"
                        type="button"
                        class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Create Fiscal Year</span>
                </button>
            @endif
        </div>
    </div>

    @if($actionError)
        <div class="p-3.5 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold flex items-center gap-2">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            <span>{{ $actionError }}</span>
        </div>
    @endif

    @forelse($fiscalYears as $fy)
        @php
            $openCount = $fy->periods->where('status', 'OPEN')->count();
            $closedCount = $fy->periods->where('status', 'CLOSED')->count();
        @endphp
        <div wire:key="fy-{{ $fy->fiscal_year_id }}" class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="px-5 py-3.5 bg-slate-50/75 border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <h2 class="font-heading font-bold text-sm text-slate-900">{{ $fy->year_name }}</h2>
                    <span class="font-mono text-[11px] text-slate-500">
                        {{ $fy->start_date?->format('d M Y') }} &mdash; {{ $fy->end_date?->format('d M Y') }}
                    </span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider {{ strtoupper((string) $fy->status) === 'OPEN' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                        {{ strtoupper((string) $fy->status) }}
                    </span>
                </div>

                <div class="flex items-center gap-3 text-[11px] font-semibold">
                    <span class="text-emerald-700">{{ $openCount }} OPEN</span>
                    <span class="text-slate-300">|</span>
                    <span class="text-slate-600">{{ $closedCount }} CLOSED</span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200/80 bg-slate-50/50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="py-2.5 px-4">Period</th>
                            <th class="py-2.5 px-4">Start Date</th>
                            <th class="py-2.5 px-4">End Date</th>
                            <th class="py-2.5 px-4 text-center">Draft Journals</th>
                            <th class="py-2.5 px-4 text-center">Status</th>
                            <th class="py-2.5 px-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                        @foreach($fy->periods as $period)
                            @php
                                $isOpen = strtoupper((string) $period->status) === 'OPEN';
                                $drafts = (int) ($draftCounts->get($period->fiscal_period_id) ?? 0);
                            @endphp
                            <tr wire:key="fp-{{ $period->fiscal_period_id }}" class="hover:bg-slate-50/60 transition">
                                <td class="py-2.5 px-4 font-semibold text-slate-900">{{ $period->period_name }}</td>
                                <td class="py-2.5 px-4 font-mono text-slate-600">{{ $period->start_date?->format('Y-m-d') }}</td>
                                <td class="py-2.5 px-4 font-mono text-slate-600">{{ $period->end_date?->format('Y-m-d') }}</td>
                                <td class="py-2.5 px-4 text-center font-mono">
                                    @if($drafts > 0)
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            {{ $drafts }}
                                        </span>
                                    @else
                                        <span class="text-slate-400">0</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-4 text-center">
                                    @if($isOpen)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            OPEN
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                            CLOSED
                                        </span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                    @if($isOpen)
                                        @if($this->canEdit)
                                            <button type="button"
                                                    wire:click="openCloseModal({{ $period->fiscal_period_id }})"
                                                    class="px-3 py-1.5 rounded-lg text-[11px] font-semibold border border-rose-200 text-rose-700 bg-rose-50/70 hover:bg-rose-100 transition cursor-pointer">
                                                Close Period
                                            </button>
                                        @else
                                            <span class="text-[11px] text-slate-400">EDIT required</span>
                                        @endif
                                    @else
                                        @if($this->canApprove)
                                            <button type="button"
                                                    wire:click="openReopenModal({{ $period->fiscal_period_id }})"
                                                    class="px-3 py-1.5 rounded-lg text-[11px] font-semibold border border-emerald-200 text-emerald-700 bg-emerald-50/70 hover:bg-emerald-100 transition cursor-pointer">
                                                Reopen Period
                                            </button>
                                        @else
                                            <span class="text-[11px] text-slate-400">APPROVE required</span>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center text-xs text-slate-400">
            No fiscal years configured yet.
        </div>
    @endforelse

    <!-- Create Fiscal Year Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showCreateYearModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="$wire.closeCreateYearModal()"
                 class="bg-white rounded-2xl max-w-md w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base">Create Fiscal Year</h3>
                    <button type="button" wire:click="closeCreateYearModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="createFiscalYear" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Calendar Year *</label>
                        <input type="number"
                               min="2000"
                               max="2100"
                               wire:model="newYear"
                               placeholder="e.g. 2028"
                               class="w-full h-10 rounded-xl border border-slate-200 px-3 text-sm font-mono font-bold text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red">
                        <p class="text-[11px] text-slate-500 mt-1.5">
                            Generates 12 monthly periods (January through December). Only the first month is set to <strong>OPEN</strong>; remaining months start <strong>CLOSED</strong>.
                        </p>
                        @error('newYear') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeCreateYearModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            Create Fiscal Year
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Reopen Period Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showReopenModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="$wire.closeReopenModal()"
                 class="bg-white rounded-2xl max-w-md w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base">Reopen Period: {{ $reopeningPeriodName }}</h3>
                    <button type="button" wire:click="closeReopenModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="reopenPeriod" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Reopen Reason *</label>
                        <textarea rows="3"
                                  wire:model="reopenReason"
                                  placeholder="Provide an audit reason for reopening this closed period..."
                                  class="w-full rounded-xl border border-slate-200 p-3 text-xs font-medium text-slate-900 focus:border-rmsc-red focus:ring-rmsc-red"></textarea>
                        @error('reopenReason') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeReopenModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            Confirm Reopen
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Close Period Confirmation Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showCloseModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div @click.away="$wire.closeCloseModal()"
                 class="bg-white rounded-2xl max-w-md w-full mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base">Close Fiscal Period</h3>
                    <button type="button" wire:click="closeCloseModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="p-6 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-full bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-slate-900">
                                Close <span class="font-bold text-rose-700">{{ $closingPeriodName }}</span>?
                            </p>
                            @if($closingPeriodDates)
                                <p class="text-[11px] font-mono text-slate-500 mt-0.5">{{ $closingPeriodDates }}</p>
                            @endif
                            <p class="text-xs text-slate-600 mt-2">
                                Once closed, no vouchers or journal entries can be posted or reversed into this period unless reopened by an approver.
                            </p>
                        </div>
                    </div>

                    @if($closingDraftCount > 0)
                        <div class="p-3 rounded-xl border border-amber-200 bg-amber-50 text-amber-800 text-xs font-semibold">
                            Warning: {{ $closingDraftCount }} {{ \Illuminate\Support\Str::plural('draft journal', $closingDraftCount) }} currently exists in this period and must be posted or deleted before closing.
                        </div>
                    @endif

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeCloseModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="button" wire:click="closePeriod" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            Confirm Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
