<div class="space-y-5 min-w-0" style="padding-bottom: 8rem;">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Cheque Register</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Track received and issued cheques through deposit, clearance, bounce, and cancellation</p>
        </div>
        @if($this->canCreate)
                <button wire:click="openCreateModal"
                        type="button"
                        class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer whitespace-nowrap">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Record Received Cheque</span>
                </button>
        @endif
    </div>

    @if($actionError || $errors->has('chequeAction'))
        <div class="p-3 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold flex items-center gap-2">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            <span>{{ $actionError ?: $errors->first('chequeAction') }}</span>
        </div>
    @endif

    <!-- Filters -->
    <div class="pb-4 border-b border-slate-200/80">
        <div class="flex items-center gap-2 flex-wrap">
            <div class="relative w-full sm:w-72">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400 z-10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Cheque no or party..."
                       style="padding-left: 2.5rem !important;"
                       class="w-full h-9 pr-3 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition">
            </div>

            <select wire:model.live="filterDirection" class="h-9 w-40 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Directions</option>
                @foreach(\App\Models\Cheque::DIRECTIONS as $dir)
                    <option value="{{ $dir }}">{{ $dir }}</option>
                @endforeach
            </select>

            <select wire:model.live="filterStatus" class="h-9 w-36 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Statuses</option>
                @foreach(\App\Models\Cheque::STATUSES as $st)
                    <option value="{{ $st }}">{{ $st }}</option>
                @endforeach
            </select>

            <select wire:model.live="filterBankId" class="h-9 w-52 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white focus:bg-white focus:border-rmsc-red focus:ring-2 focus:ring-rmsc-red/10 text-xs font-medium text-slate-800 transition pl-3 pr-8 cursor-pointer">
                <option value="">All Banks</option>
                @foreach($bankAccounts as $bank)
                    <option value="{{ $bank->bank_account_id }}">{{ $bank->bank_name }} ({{ $bank->account_no }})</option>
                @endforeach
            </select>

            <input type="date" wire:model.live="date_from" title="From Date" class="h-9 w-36 rounded-xl border border-slate-200 bg-slate-50/60 px-2.5 text-xs font-medium text-slate-800">
            <input type="date" wire:model.live="date_to" title="To Date" class="h-9 w-36 rounded-xl border border-slate-200 bg-slate-50/60 px-2.5 text-xs font-medium text-slate-800">

            @if(!empty($search) || !empty($filterDirection) || !empty($filterStatus) || !empty($filterBankId) || !empty($date_from) || !empty($date_to))
                <button wire:click="clearFilters" type="button" class="h-9 px-3 bg-slate-100 hover:bg-slate-200/80 text-slate-600 text-xs font-medium rounded-xl cursor-pointer">Clear</button>
            @endif

        </div>
    </div>

    <!-- Cheques Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div>
            <table class="w-full table-fixed text-left border-collapse text-xs">
                <colgroup>
                    <col style="width: 12%">
                    <col style="width: 9%">
                    <col style="width: 9%">
                    <col style="width: 16%">
                    <col style="width: 14%">
                    <col style="width: 10%">
                    <col>
                    <col style="width: 10%">
                    <col style="width: 160px">
                </colgroup>
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/75 text-[11px] font-bold uppercase tracking-wider text-slate-500 whitespace-nowrap">
                        <th class="py-3 px-3 pl-4">Cheque No</th>
                        <th class="py-3 px-3">Direction</th>
                        <th class="py-3 px-3">Date</th>
                        <th class="py-3 px-3">Party</th>
                        <th class="py-3 px-3">Bank</th>
                        <th class="py-3 px-3 text-right">Amount (OMR)</th>
                        <th class="py-3 px-3">Voucher</th>
                        <th class="py-3 px-3 text-center">Status</th>
                        <th class="py-3 px-3 pr-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($cheques as $cheque)
                        @php
                            $dirClass = $cheque->direction === 'ISSUED'
                                ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                : 'bg-sky-50 text-sky-700 border-sky-200';
                            $stClass = match ($cheque->status) {
                                'CLEARED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'DEPOSITED' => 'bg-blue-50 text-blue-700 border-blue-200',
                                'BOUNCED' => 'bg-rose-50 text-rose-700 border-rose-200',
                                'CANCELLED' => 'bg-slate-100 text-slate-600 border-slate-200',
                                default => 'bg-amber-50 text-amber-700 border-amber-200',
                            };
                        @endphp
                        <tr wire:key="cheque-{{ $cheque->cheque_id }}" class="hover:bg-slate-50/60 transition align-middle">
                            <td class="py-3 px-3 pl-4 font-mono font-bold text-slate-900 truncate" title="{{ $cheque->cheque_no }}">{{ $cheque->cheque_no }}</td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $dirClass }}">{{ $cheque->direction }}</span>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap font-mono text-slate-600">{{ $cheque->cheque_date?->format('d M Y') }}</td>
                            <td class="py-3 px-3">
                                <div class="font-semibold text-slate-900 leading-snug break-words">{{ $cheque->party_name ?: '—' }}</div>
                            </td>
                            <td class="py-3 px-3 text-slate-600">
                                <div class="leading-snug break-words">{{ $cheque->bankAccount?->bank_name ?: ($cheque->bank_name ?: '—') }}</div>
                                @if($cheque->bankAccount)
                                    <div class="text-[10px] font-mono text-slate-400 mt-0.5 break-words">{{ $cheque->bankAccount->account_no }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-slate-900 whitespace-nowrap">{{ number_format((float) $cheque->amount, 3) }}</td>
                            <td class="py-3 px-3 font-mono text-[11px] text-slate-600 truncate">
                                @if($cheque->voucher)
                                    <a href="{{ route('finance.vouchers.print', $cheque->voucher_id) }}" target="_blank" rel="noopener" class="text-rmsc-red hover:underline" title="{{ $cheque->voucher->journal_number }}">
                                        {{ $cheque->voucher->journal_number }}
                                    </a>
                                @else
                                    <span class="text-slate-400">Register only</span>
                                @endif
                            </td>
                            <td class="py-3 px-3 text-center">
                                <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $stClass }}">{{ $cheque->status }}</span>
                                @if($cheque->cleared_on)
                                    <span class="block text-[10px] font-mono text-slate-400 mt-0.5">{{ $cheque->cleared_on->format('d M Y') }}</span>
                                @elseif($cheque->deposited_on && $cheque->status === 'DEPOSITED')
                                    <span class="block text-[10px] font-mono text-slate-400 mt-0.5">Dep {{ $cheque->deposited_on->format('d M Y') }}</span>
                                @elseif($cheque->reason)
                                    <span class="block text-[10px] text-rose-600 mt-0.5 truncate" title="{{ $cheque->reason }}">{{ $cheque->reason }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-3 pr-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    @if($this->canEdit && $cheque->status === 'PENDING')
                                        <button type="button" wire:click="openEditModal({{ $cheque->cheque_id }})"
                                                title="Edit" aria-label="Edit"
                                                class="w-8 h-8 inline-flex items-center justify-center text-slate-500 hover:text-slate-900 hover:bg-slate-50 border border-slate-200 rounded-lg cursor-pointer transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                    @endif
                                    @if($this->canEdit && $cheque->direction === 'RECEIVED' && $cheque->status === 'PENDING')
                                        <button type="button" wire:click="openTransitionModal({{ $cheque->cheque_id }}, 'DEPOSIT')"
                                                title="Deposit" aria-label="Deposit"
                                                class="w-8 h-8 inline-flex items-center justify-center text-blue-600 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg cursor-pointer transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                        </button>
                                    @endif
                                    @if($this->canEdit && (($cheque->direction === 'RECEIVED' && $cheque->status === 'DEPOSITED') || ($cheque->direction === 'ISSUED' && $cheque->status === 'PENDING')))
                                        <button type="button" wire:click="openTransitionModal({{ $cheque->cheque_id }}, 'CLEAR')"
                                                title="Clear" aria-label="Clear"
                                                class="w-8 h-8 inline-flex items-center justify-center text-emerald-600 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg cursor-pointer transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        </button>
                                    @endif
                                    @if($this->canApprove && (($cheque->direction === 'RECEIVED' && in_array($cheque->status, ['PENDING', 'DEPOSITED'], true)) || ($cheque->direction === 'ISSUED' && $cheque->status === 'PENDING')))
                                        <button type="button" wire:click="openTransitionModal({{ $cheque->cheque_id }}, 'BOUNCE')"
                                                title="Bounce" aria-label="Bounce"
                                                class="w-8 h-8 inline-flex items-center justify-center text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg cursor-pointer transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                                        </button>
                                    @endif
                                    @if($this->canEdit && $cheque->status === 'PENDING')
                                        <button type="button" wire:click="openTransitionModal({{ $cheque->cheque_id }}, 'CANCEL')"
                                                title="Cancel" aria-label="Cancel"
                                                class="w-8 h-8 inline-flex items-center justify-center text-slate-500 hover:text-rose-600 hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-10 text-center text-slate-400">No cheques match your filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($cheques->hasPages())
            <div class="p-4 border-t border-slate-200/80">{{ $cheques->links() }}</div>
        @endif
    </div>

    <!-- Create / Edit Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showFormModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 style="width: 100%; max-width: 600px;"
                 class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="font-bold text-slate-900 text-base">
                        {{ $editingChequeId ? "Edit Cheque ({$editingDirection})" : 'Record Received Cheque' }}
                    </h3>
                    <button type="button" wire:click="closeFormModal" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="saveCheque" class="p-6 space-y-4 max-h-[82vh] overflow-y-auto">
                    <div class="grid gap-4" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Cheque No *</label>
                            <input type="text" wire:model="cheque_no" @if($editingDirection === 'ISSUED') disabled @endif
                                   class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono font-bold text-slate-900 disabled:bg-slate-50 disabled:text-slate-500">
                            @error('cheque_no') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Cheque Date *</label>
                            <input type="date" wire:model="cheque_date"
                                   class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                            @error('cheque_date') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid gap-4" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Party Name *</label>
                            <input type="text" wire:model="party_name"
                                   class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                            @error('party_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Amount (OMR) *</label>
                            <input type="number" step="0.001" wire:model="amount" placeholder="0.000" @if($editingDirection === 'ISSUED') disabled @endif
                                   class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-mono font-bold text-slate-900 disabled:bg-slate-50 disabled:text-slate-500">
                            @error('amount') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    @if($editingDirection !== 'ISSUED')
                        <div class="grid gap-4" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Deposit Bank (Optional)</label>
                                <select wire:model="bank_account_id"
                                        class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                    <option value="">Not Yet Assigned</option>
                                    @foreach($bankAccounts as $bank)
                                        <option value="{{ $bank->bank_account_id }}">{{ $bank->bank_name }} ({{ $bank->account_no }})</option>
                                    @endforeach
                                </select>
                                @error('bank_account_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Drawer / Issuer Bank</label>
                                <input type="text" wire:model="bank_name" placeholder="e.g. Bank Muscat"
                                       class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                            </div>
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Notes</label>
                        <textarea wire:model="notes" rows="2" placeholder="Optional notes..."
                                  class="w-full rounded-xl border border-slate-200 p-3 text-xs font-medium text-slate-900"></textarea>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeFormModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            Save Cheque
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    <!-- Transition Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showTransitionModal"
             x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div
                 style="width: 100%; max-width: 460px;"
                 class="bg-white rounded-2xl mx-auto shadow-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between gap-3">
                    <h3 class="font-bold text-slate-900 text-base">
                        {{ ucfirst(strtolower((string) $transitionAction)) }} Cheque {{ $transitionChequeNo }}
                        <span class="text-[11px] font-semibold text-slate-500">({{ $transitionDirection }})</span>
                    </h3>
                    <button type="button" wire:click="closeTransitionModal" class="text-slate-400 hover:text-slate-600 cursor-pointer shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="executeTransition" class="p-6 space-y-4">
                    @if($transitionAction === 'DEPOSIT')
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Deposit Bank Account *</label>
                            <select wire:model="transition_bank_account_id"
                                    class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                                <option value="">Select bank account...</option>
                                @foreach($bankAccounts as $bank)
                                    <option value="{{ $bank->bank_account_id }}">{{ $bank->bank_name }} ({{ $bank->account_no }})</option>
                                @endforeach
                            </select>
                            @error('transition_bank_account_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    @endif

                    @if(in_array($transitionAction, ['DEPOSIT', 'CLEAR', 'BOUNCE'], true))
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                {{ $transitionAction === 'DEPOSIT' ? 'Deposit Date *' : ($transitionAction === 'CLEAR' ? 'Cleared Date *' : 'Bounced Date') }}
                            </label>
                            <input type="date" wire:model="transition_date"
                                   class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                            @error('transition_date') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    @endif

                    @if(in_array($transitionAction, ['BOUNCE', 'CANCEL'], true))
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                                Reason {{ $transitionAction === 'BOUNCE' ? '*' : '(Optional)' }}
                            </label>
                            <input type="text" wire:model="transition_reason" placeholder="Enter reason..."
                                   class="w-full h-9 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-900">
                            @error('transition_reason') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        @if($transitionDirection === 'ISSUED')
                            <p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-3">
                                This issued cheque is linked to a posted payment voucher. Confirming will reverse the voucher through JournalService.
                            </p>
                        @endif
                    @endif

                    <div class="pt-4 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" wire:click="closeTransitionModal" class="px-4 py-2 border border-slate-200 text-slate-700 font-semibold text-xs rounded-xl hover:bg-slate-50 cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs cursor-pointer">
                            Confirm {{ ucfirst(strtolower((string) $transitionAction)) }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>