<div class="space-y-6">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div class="flex items-center space-x-3">
            <a href="{{ route('harbor.requisitions.index') }}" class="p-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            </a>
            <div>
                <div class="flex items-center space-x-2">
                    <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">
                        Requisition {{ $requisition->requisition_no }}
                    </h1>
                    @php
                        $statusClasses = [
                            'DRAFT' => 'bg-slate-100 text-slate-700 border-slate-200',
                            'SUBMITTED' => 'bg-amber-100 text-amber-800 border-amber-200',
                            'APPROVED' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                            'REJECTED' => 'bg-rose-100 text-rose-800 border-rose-200',
                            'CANCELLED' => 'bg-slate-200 text-slate-600 border-slate-300',
                            'ISSUED' => 'bg-blue-100 text-blue-800 border-blue-200',
                            'INVOICED' => 'bg-purple-100 text-purple-800 border-purple-200',
                        ];
                        $badgeClass = $statusClasses[$requisition->status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
                    @endphp
                    <span class="px-2.5 py-0.5 text-xs font-bold rounded-full border {{ $badgeClass }}">
                        {{ $requisition->status }}
                    </span>
                </div>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Created {{ $requisition->created_at->format('d M Y, h:i A') }} by {{ $requisition->requestedBy->name ?? 'User' }} &bull; Branch: {{ $requisition->branch->branch_name ?? 'Branch' }}
                </p>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="flex items-center gap-2 shrink-0">
            @if(in_array($requisition->status, ['DRAFT', 'REJECTED']) && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                <button wire:click="submitRequisition" type="button" class="px-3.5 py-1.5 bg-amber-500 hover:bg-amber-600 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">
                    Submit for Approval
                </button>
            @endif

            @if($requisition->status === 'SUBMITTED' && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'APPROVE'))
                <button wire:click="approveRequisition" type="button" class="px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">
                    Approve Requisition
                </button>
                <button wire:click="openRejectModal" type="button" class="px-3.5 py-1.5 bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">
                    Reject
                </button>
            @endif

            @if($requisition->status === 'APPROVED' && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'APPROVE'))
                <button wire:click="issueRequisition" type="button" class="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer flex items-center space-x-1">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    <span>Issue to vessel</span>
                </button>
            @endif

            @if($requisition->salesOrder)
                <a href="{{ route('wholesale.orders.show', $requisition->salesOrder) }}" class="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs rounded-xl transition flex items-center space-x-1">
                    <span>View Order {{ $requisition->salesOrder->so_no }} &rarr;</span>
                </a>
            @endif

            @if(in_array($requisition->status, ['DRAFT', 'SUBMITTED']) && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                <button wire:click="cancelRequisition" type="button" class="px-3.5 py-1.5 border border-slate-200 hover:bg-slate-100 text-slate-600 font-semibold text-xs rounded-xl transition cursor-pointer" onclick="return confirm('Are you sure you want to cancel this requisition?')">
                    Cancel
                </button>
            @endif
        </div>
    </div>

    <!-- Rejection Alert if REJECTED -->
    @if($requisition->status === 'REJECTED' && $requisition->reject_reason)
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start space-x-3">
            <svg class="w-5 h-5 text-rose-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <div>
                <h4 class="font-bold text-rose-900">Requisition Rejected</h4>
                <p class="mt-0.5 text-rose-700">{{ $requisition->reject_reason }}</p>
                <p class="mt-1 text-[11px] text-rose-500">You may edit the requisition or re-submit once the issue is addressed.</p>
            </div>
        </div>
    @endif

    <!-- Status Lifecycle Timeline -->
    <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-xs">
        <h3 class="text-xs font-semibold text-slate-700 uppercase tracking-wider mb-3">Requisition Lifecycle</h3>
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-center text-xs">
            @php
                $stages = ['DRAFT', 'SUBMITTED', 'APPROVED', 'ISSUED', 'INVOICED'];
                $currentIdx = array_search($requisition->status, $stages);
                if ($currentIdx === false) $currentIdx = -1;
            @endphp
            @foreach($stages as $idx => $stage)
                @php
                    $isPassed = $currentIdx >= $idx;
                    $isCurrent = $requisition->status === $stage;
                @endphp
                <div class="p-2.5 rounded-lg border {{ $isCurrent ? 'bg-rmsc-red text-white font-bold border-rmsc-red' : ($isPassed ? 'bg-emerald-50 text-emerald-800 font-semibold border-emerald-200' : 'bg-slate-50 text-slate-400 border-slate-200') }}">
                    <div class="text-[10px] uppercase tracking-wider opacity-75">Step {{ $idx + 1 }}</div>
                    <div class="mt-0.5">{{ $stage }}</div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Details Grid -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <!-- Vessel Details -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-xs space-y-3">
            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center justify-between">
                <span>Vessel Information</span>
                <span class="px-2 py-0.5 text-[10px] rounded-full bg-slate-100 text-slate-700">{{ $requisition->vessel->vessel_type ?? 'OTHER' }}</span>
            </h3>
            <div class="space-y-2 text-xs">
                <div class="flex justify-between">
                    <span class="text-slate-500">Vessel Name:</span>
                    <span class="font-bold text-slate-900">{{ $requisition->vessel->vessel_name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">IMO Number:</span>
                    <span class="font-mono text-slate-800">{{ $requisition->vessel->imo_number ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Call Sign:</span>
                    <span class="font-mono text-slate-800">{{ $requisition->vessel->call_sign ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Flag Country:</span>
                    <span class="text-slate-800">{{ $requisition->vessel->flag_country ?? '—' }}</span>
                </div>
            </div>
        </div>

        <!-- Voyage & Port Schedule -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-xs space-y-3">
            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider border-b border-slate-100 pb-2">
                Port & Voyage Details
            </h3>
            <div class="space-y-2 text-xs">
                <div class="flex justify-between">
                    <span class="text-slate-500">Port Name:</span>
                    <span class="font-semibold text-slate-900">{{ $requisition->port_name }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Berth / Quay:</span>
                    <span class="text-slate-800">{{ $requisition->berth ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">ETA Date:</span>
                    <span class="font-mono font-medium text-slate-900">{{ $requisition->eta_date ? $requisition->eta_date->format('d M Y') : '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">ETD Date:</span>
                    <span class="font-mono text-slate-700">{{ $requisition->etd_date ? $requisition->etd_date->format('d M Y') : '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Delivery Location:</span>
                    <span class="text-slate-800">{{ $requisition->delivery_location ?? '—' }}</span>
                </div>
            </div>
        </div>

        <!-- Shipping Agent & Workflow -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-xs space-y-3">
            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider border-b border-slate-100 pb-2">
                Shipping Agent & Approvals
            </h3>
            <div class="space-y-2 text-xs">
                <div class="flex justify-between">
                    <span class="text-slate-500">Agent Customer:</span>
                    <span class="font-bold text-slate-900">{{ $requisition->agentCustomer->customer_name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Agent Code:</span>
                    <span class="font-mono text-slate-800">{{ $requisition->agentCustomer->customer_code ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Requested By:</span>
                    <span class="text-slate-800">{{ $requisition->requestedBy->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Approved By:</span>
                    <span class="font-medium text-slate-800">{{ $requisition->approvedBy->name ?? '—' }}</span>
                </div>
                @if($requisition->approved_at)
                    <div class="flex justify-between">
                        <span class="text-slate-500">Approved At:</span>
                        <span class="font-mono text-slate-700">{{ $requisition->approved_at->format('d M Y, h:i A') }}</span>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Requisition Items Table -->
    <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-xs">
        <div class="px-5 py-3 border-b border-slate-200 bg-slate-50/60 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-xs text-slate-900 uppercase tracking-wider">Line Items (Provisions & Supplies)</h3>
                <p class="text-[11px] text-slate-500">All supplies zero-rated for marine vessel delivery</p>
            </div>
            <span class="text-xs font-mono font-semibold text-slate-600">{{ $requisition->items->count() }} items</span>
        </div>

        <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-100/70 border-b border-slate-200 text-slate-500 font-semibold">
                <tr>
                    <th class="py-2.5 px-4 w-12 text-center">#</th>
                    <th class="py-2.5 px-4">Product / Item</th>
                    <th class="py-2.5 px-4 text-right">Quantity (CTN | Base)</th>
                    <th class="py-2.5 px-4 text-right">Unit Price (OMR)</th>
                    <th class="py-2.5 px-4 text-center">VAT (%)</th>
                    <th class="py-2.5 px-4 text-right">Line Total (OMR)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-slate-700">
                @foreach($requisition->items as $idx => $item)
                    <tr class="hover:bg-slate-50/50">
                        <td class="py-2.5 px-4 text-center font-mono text-slate-400">{{ $idx + 1 }}</td>
                        <td class="py-2.5 px-4">
                            <span class="font-semibold text-slate-900">{{ $item->product->product_name ?? '—' }}</span>
                        </td>
                        <td class="py-2.5 px-4 text-right">
                            <x-qty-display :product="$item->product" :base-qty="$item->quantity" />
                        </td>
                        <td class="py-2.5 px-4 text-right font-mono">
                            {{ number_format($item->unit_price, 3) }}
                        </td>
                        <td class="py-2.5 px-4 text-center font-mono text-slate-500">
                            {{ number_format($item->vat_rate, 2) }}%
                        </td>
                        <td class="py-2.5 px-4 text-right font-mono font-bold text-slate-900">
                            {{ number_format($item->line_total, 3) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- Summary Footer -->
        <div class="px-5 py-4 border-t border-slate-200 bg-slate-50/60 flex justify-end">
            <div class="w-80 space-y-2 text-xs">
                <div class="flex justify-between text-slate-600">
                    <span>Subtotal:</span>
                    <span class="font-mono font-semibold text-slate-900">OMR {{ number_format($requisition->subtotal, 3) }}</span>
                </div>
                <div class="flex justify-between text-slate-600">
                    <span>VAT Total (0% Zero-Rated):</span>
                    <span class="font-mono font-semibold text-slate-900">OMR {{ number_format($requisition->vat_total, 3) }}</span>
                </div>
                <div class="pt-2 border-t border-slate-200 flex justify-between font-bold text-sm text-slate-900">
                    <span>Grand Total:</span>
                    <span class="font-mono text-rmsc-red text-base">OMR {{ number_format($requisition->grand_total, 3) }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Reject Reason Modal -->
    @if($showRejectModal)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-md p-6 space-y-4 animate-in fade-in zoom-in duration-150">
                <div class="flex items-center space-x-3 text-rose-600">
                    <div class="w-9 h-9 rounded-full bg-rose-100 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <div>
                        <h3 class="font-heading font-bold text-base text-slate-900">Reject Harbor Requisition</h3>
                        <p class="text-xs text-slate-500">Provide a mandatory reason for rejecting this requisition</p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Rejection Reason <span class="text-rose-500">*</span></label>
                    <textarea wire:model="reject_reason" rows="3" placeholder="Enter reason (e.g. invalid vessel ETA, item unavailable, agent credit limit)..." class="w-full rounded-xl border border-slate-200 text-xs p-3 focus:border-rose-500 focus:ring-1 focus:ring-rose-500"></textarea>
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2">
                    <button wire:click="$set('showRejectModal', false)" type="button" class="px-3.5 py-1.5 border border-slate-200 text-slate-700 hover:bg-slate-100 rounded-xl text-xs font-semibold transition cursor-pointer">
                        Cancel
                    </button>
                    <button wire:click="confirmReject" type="button" class="px-3.5 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold transition cursor-pointer">
                        Confirm Rejection
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
