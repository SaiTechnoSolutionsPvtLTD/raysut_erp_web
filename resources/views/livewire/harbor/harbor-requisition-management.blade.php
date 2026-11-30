<div x-data="{}" class="space-y-6">
    <!-- Header Banner -->
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
        <div>
            <h1 class="font-heading font-bold text-xl text-slate-900 leading-tight">Port Requisitions</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">Vessel supplies, port provisions, harbor approvals, and ship delivery tracking</p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <!-- Search -->
            <div class="relative w-56">
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search req #, vessel, port..." class="w-full h-9 pl-9 pr-8 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-800 focus:bg-white focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>

            <!-- Status Filter -->
            <select wire:model.live="status_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-700 px-3 focus:bg-white focus:border-rmsc-red">
                <option value="">All Statuses</option>
                <option value="DRAFT">Draft</option>
                <option value="SUBMITTED">Submitted</option>
                <option value="APPROVED">Approved</option>
                <option value="REJECTED">Rejected</option>
                <option value="CANCELLED">Cancelled</option>
            </select>

            <!-- Branch Filter -->
            <select wire:model.live="branch_filter" class="h-9 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-700 px-3 focus:bg-white focus:border-rmsc-red">
                <option value="">All Branches</option>
                @foreach($branches as $b)
                    <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                @endforeach
            </select>

            @if($search || $status_filter || $branch_filter)
                <button wire:click="clearFilters" type="button" class="h-9 px-2.5 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-medium rounded-xl transition flex items-center space-x-1 cursor-pointer">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Clear</span>
                </button>
            @endif

            @if(auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE'))
                <button wire:click="openCreateModal" type="button" class="h-9 px-3.5 bg-rmsc-red hover:bg-rmsc-red-dark text-white font-semibold text-xs rounded-xl shadow-xs transition flex items-center space-x-1.5 shrink-0 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Requisition</span>
                </button>
            @endif
        </div>
    </div>

    <!-- Requisitions Table -->
    <div class="border border-slate-200 rounded-xl overflow-hidden bg-white shadow-xs">
        <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50/80 border-b border-slate-200 text-slate-500 font-semibold">
                <tr>
                    <th class="py-3 px-4">Requisition No</th>
                    <th class="py-3 px-4">Vessel</th>
                    <th class="py-3 px-4">Shipping Agent</th>
                    <th class="py-3 px-4">Port / Berth</th>
                    <th class="py-3 px-4">ETA</th>
                    <th class="py-3 px-4 text-center">Status</th>
                    <th class="py-3 px-4 text-center">Items</th>
                    <th class="py-3 px-4 text-right">Grand Total (OMR)</th>
                    <th class="py-3 px-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-slate-700">
                @forelse($requisitions as $req)
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="py-3 px-4 font-mono font-bold text-slate-900">
                            <a href="{{ route('harbor.requisitions.show', $req->requisition_id) }}" class="text-rmsc-red hover:underline">
                                {{ $req->requisition_no }}
                            </a>
                        </td>
                        <td class="py-3 px-4">
                            <span class="font-semibold text-slate-900">{{ $req->vessel->vessel_name ?? '—' }}</span>
                            @if($req->vessel?->imo_number)
                                <span class="block text-[11px] text-slate-400 font-mono">IMO: {{ $req->vessel->imo_number }}</span>
                            @endif
                        </td>
                        <td class="py-3 px-4">
                            <span class="font-medium text-slate-900">{{ $req->agentCustomer->customer_name ?? '—' }}</span>
                            @if($req->agentCustomer?->customer_code)
                                <span class="block text-[11px] text-slate-400 font-mono">{{ $req->agentCustomer->customer_code }}</span>
                            @endif
                        </td>
                        <td class="py-3 px-4">
                            <span class="font-medium text-slate-900">{{ $req->port_name }}</span>
                            @if($req->berth)
                                <span class="block text-[11px] text-slate-500">Berth: {{ $req->berth }}</span>
                            @endif
                        </td>
                        <td class="py-3 px-4 font-mono text-slate-700">
                            {{ $req->eta_date ? $req->eta_date->format('d M Y') : '—' }}
                        </td>
                        <td class="py-3 px-4 text-center">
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
                                $badgeClass = $statusClasses[$req->status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
                            @endphp
                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full border {{ $badgeClass }}">
                                {{ $req->status }}
                            </span>
                        </td>
                        <td class="py-3 px-4 text-center font-mono">
                            {{ $req->items->count() }}
                        </td>
                        <td class="py-3 px-4 text-right font-mono font-bold text-slate-900">
                            {{ number_format($req->grand_total, 3) }}
                        </td>
                        <td class="py-3 px-4 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <a href="{{ route('harbor.requisitions.show', $req->requisition_id) }}" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold rounded transition cursor-pointer">
                                    View
                                </a>

                                @if($req->status === 'DRAFT' && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                    <button wire:click="openEditModal({{ $req->requisition_id }})" type="button" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold rounded transition cursor-pointer">
                                        Edit
                                    </button>
                                @endif

                                @if(in_array($req->status, ['DRAFT', 'REJECTED']) && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                    <button wire:click="submitRequisition({{ $req->requisition_id }})" type="button" class="px-2 py-1 bg-amber-50 hover:bg-amber-100 text-amber-700 text-[11px] font-semibold rounded border border-amber-200 transition cursor-pointer">
                                        Submit
                                    </button>
                                @endif

                                @if($req->status === 'SUBMITTED' && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'APPROVE'))
                                    <button wire:click="approveRequisition({{ $req->requisition_id }})" type="button" class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-semibold rounded border border-emerald-200 transition cursor-pointer">
                                        Approve
                                    </button>
                                    <button wire:click="openRejectModal({{ $req->requisition_id }})" type="button" class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-semibold rounded border border-rose-200 transition cursor-pointer">
                                        Reject
                                    </button>
                                @endif

                                @if(in_array($req->status, ['DRAFT', 'SUBMITTED']) && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                    <button wire:click="cancelRequisition({{ $req->requisition_id }})" type="button" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-500 text-[11px] font-semibold rounded transition cursor-pointer" onclick="return confirm('Cancel this requisition?')">
                                        Cancel
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="py-8 text-center text-slate-400">
                            <p class="font-medium text-slate-500">No harbor requisitions found</p>
                            <p class="text-[11px] text-slate-400 mt-1">Create a new vessel requisition to initiate port supply orders.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if($requisitions->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 bg-slate-50/50">
                {{ $requisitions->links() }}
            </div>
        @endif
    </div>

    <!-- Create / Edit Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showModal"
             x-effect="document.body.style.overflow = ($wire.showModal || $wire.showRejectModal) ? 'hidden' : ''"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @keydown.escape.window="$wire.showModal && $wire.closeModal()"
             class="flex items-center justify-center bg-slate-900/60 backdrop-blur-xs"
             style="display: none; position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 9999; padding: 1.5rem;">

            <!-- Modal shell: centered, fixed max size -->
            <div @click.away="$wire.closeModal()"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200"
                 style="display: flex; flex-direction: column; width: 100%; max-width: 64rem; max-height: 90vh; margin: auto; overflow: hidden;">

                <!-- Modal Header (pinned) -->
                <div class="px-6 border-b border-slate-200 bg-slate-50/60"
                     style="flex: 0 0 auto; height: 4rem; display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <h3 class="font-heading font-bold text-lg text-slate-900 leading-tight">
                            {{ $isEdit ? 'Edit Harbor Requisition' : 'Create Harbor Requisition' }}
                        </h3>
                        <p class="text-xs text-slate-500">Specify vessel details, port berth, schedule, and requested provisions</p>
                    </div>
                    <button wire:click="closeModal" type="button" class="p-2 rounded-lg hover:bg-slate-200 text-slate-400 hover:text-slate-600 transition cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Modal Body (scrollable) -->
                <div class="px-6 py-5 space-y-5 text-sm"
                     style="flex: 1 1 auto; min-height: 0; overflow-y: auto;">

                    <!-- General Details Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <!-- Vessel -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Vessel <span class="text-rose-500">*</span></label>
                            <x-searchable-select wire:model.live="vessel_id" :options="collect($vessels)->map(fn($v) => ['id' => $v->vessel_id, 'label' => $v->vessel_name . ($v->imo_number ? ' (' . $v->imo_number . ')' : '')])" placeholder="Select Vessel..." class="w-full h-10 text-sm" />
                            @error('vessel_id') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Shipping Agent Customer -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Shipping Agent <span class="text-rose-500">*</span></label>
                            <x-searchable-select wire:model.live="agent_customer_id" :options="collect($agents)->map(fn($a) => ['id' => $a->customer_id, 'label' => $a->customer_name . ' (' . $a->customer_code . ')'])" placeholder="Select Agent Customer..." class="w-full h-10 text-sm" />
                            @error('agent_customer_id') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Branch -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Harbor Branch <span class="text-rose-500">*</span></label>
                            <x-searchable-select wire:model="branch_id" :options="collect($branches)->map(fn($b) => ['id' => $b->branch_id, 'label' => $b->branch_name . ' (' . $b->branch_code . ')'])" placeholder="Select Branch..." class="w-full h-10 text-sm" />
                            @error('branch_id') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Port Name -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Port Name <span class="text-rose-500">*</span></label>
                            <input type="text" wire:model="port_name" placeholder="e.g. Port of Salalah" class="w-full h-10 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 px-3 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            @error('port_name') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Berth -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Berth / Anchorage</label>
                            <input type="text" wire:model="berth" placeholder="e.g. Berth 5 or General Cargo 2" class="w-full h-10 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 px-3 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            @error('berth') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Delivery Location -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Delivery Location</label>
                            <input type="text" wire:model="delivery_location" placeholder="e.g. Berth Quay Side, Jetty 1" class="w-full h-10 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 px-3 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            @error('delivery_location') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- ETA Date -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">ETA Date <span class="text-rose-500">*</span></label>
                            <input type="date" wire:model="eta_date" class="w-full h-10 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 px-3 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            @error('eta_date') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- ETD Date -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">ETD Date</label>
                            <input type="date" wire:model="etd_date" class="w-full h-10 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 px-3 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            @error('etd_date') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Remarks -->
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Remarks / Master Notes</label>
                            <input type="text" wire:model="remarks" placeholder="Optional notes or instructions" class="w-full h-10 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 px-3 focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                            @error('remarks') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Line Items Section -->
                    <div class="border-t border-slate-200/80 pt-4">
                        <div class="flex items-center justify-between gap-3 mb-3">
                            <div>
                                <h4 class="font-bold text-slate-900 text-xs uppercase tracking-wider">Requisition Items</h4>
                                <p class="text-xs text-slate-500 mt-0.5">Prices auto-fill from wholesale/agent pricing tier. Vessel provisions default to zero-rated VAT (0%).</p>
                            </div>
                            <button wire:click="addItem" type="button" class="shrink-0 h-9 px-3 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-lg transition flex items-center gap-1 cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span>Add Product</span>
                            </button>
                        </div>

                        <div class="border border-slate-200 rounded-xl bg-slate-50/30" style="overflow-x: auto;">
                            <table class="text-left text-xs" style="width: 100%; min-width: 46rem; table-layout: fixed; border-collapse: collapse;">
                                <thead class="bg-slate-100 border-b border-slate-200 text-slate-600 font-semibold">
                                    <tr>
                                        <th class="py-2.5 px-3" style="width: 38%;">Product</th>
                                        <th class="py-2.5 px-3 text-right" style="width: 14%;">Quantity</th>
                                        <th class="py-2.5 px-3 text-right" style="width: 17%;">Unit Price (OMR)</th>
                                        <th class="py-2.5 px-3 text-center" style="width: 10%;">VAT (%)</th>
                                        <th class="py-2.5 px-3 text-right" style="width: 15%;">Line Total (OMR)</th>
                                        <th class="py-2.5 px-2 text-center" style="width: 3rem;"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200/70 bg-white">
                                    @foreach($items as $idx => $it)
                                        <tr wire:key="req-item-{{ $idx }}">
                                            <td class="p-2" style="vertical-align: top;">
                                                <x-searchable-select wire:model.live="items.{{ $idx }}.product_id" :options="$products" placeholder="Select product..." class="w-full h-9 text-xs" />
                                                @error("items.{$idx}.product_id") <span class="text-[11px] text-rose-500 block mt-0.5">{{ $message }}</span> @enderror
                                            </td>
                                            <td class="p-2" style="vertical-align: top;">
                                                <input type="number" step="1" min="1" inputmode="numeric" pattern="[0-9]*" data-whole-number wire:model.live.debounce.300ms="items.{{ $idx }}.quantity" class="w-full h-9 rounded-lg border border-slate-200 px-2 text-xs text-right font-mono focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                                                @error("items.{$idx}.quantity") <span class="text-[11px] text-rose-500 block mt-0.5">{{ $message }}</span> @enderror
                                            </td>
                                            <td class="p-2" style="vertical-align: top;">
                                                <input type="number" step="0.001" min="0" wire:model.live.debounce.300ms="items.{{ $idx }}.unit_price" class="w-full h-9 rounded-lg border border-slate-200 px-2 text-xs text-right font-mono focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                                                @error("items.{$idx}.unit_price") <span class="text-[11px] text-rose-500 block mt-0.5">{{ $message }}</span> @enderror
                                            </td>
                                            <td class="p-2" style="vertical-align: top;">
                                                <input type="number" step="0.01" min="0" max="100" wire:model.live.debounce.300ms="items.{{ $idx }}.vat_rate" class="w-full h-9 rounded-lg border border-slate-200 px-1 text-xs text-center font-mono focus:border-rmsc-red focus:ring-1 focus:ring-rmsc-red">
                                            </td>
                                            <td class="p-2 text-right font-mono font-semibold text-slate-800" style="vertical-align: top; padding-top: 0.85rem;">
                                                {{ number_format($it['line_total'] ?? 0, 3) }}
                                            </td>
                                            <td class="p-2 text-center" style="vertical-align: top;">
                                                @if(count($items) > 1)
                                                    <button wire:click="removeItem({{ $idx }})" type="button" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded transition cursor-pointer" title="Remove">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <!-- Totals Summary Card -->
                        <div class="mt-4 flex justify-end">
                            <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-2 text-xs" style="width: 18rem; max-width: 100%;">
                                <div class="flex justify-between text-slate-600">
                                    <span>Subtotal:</span>
                                    <span class="font-mono font-medium text-slate-900">OMR {{ number_format($subtotal, 3) }}</span>
                                </div>
                                <div class="flex justify-between text-slate-600">
                                    <span>VAT Total:</span>
                                    <span class="font-mono font-medium text-slate-900">OMR {{ number_format($vat_total, 3) }}</span>
                                </div>
                                <div class="pt-2 border-t border-slate-200 flex justify-between font-bold text-sm text-slate-900">
                                    <span>Grand Total:</span>
                                    <span class="font-mono text-rmsc-red">OMR {{ number_format($grand_total, 3) }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Spacer so searchable-select dropdowns have room at the bottom -->
                        <div style="height: 6rem;"></div>
                    </div>
                </div>

                <!-- Modal Footer (pinned) -->
                <div class="px-6 py-4 border-t border-slate-200 bg-slate-50/60 flex items-center justify-end gap-2"
                     style="flex: 0 0 auto;">
                    <button wire:click="closeModal" type="button" class="h-10 px-5 border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 rounded-xl text-sm font-semibold transition cursor-pointer">
                        Cancel
                    </button>
                    <button wire:click="saveRequisition" wire:loading.attr="disabled" wire:target="saveRequisition" type="button" class="h-10 px-5 bg-rmsc-red hover:bg-rmsc-red-dark text-white rounded-xl text-sm font-semibold shadow-xs transition flex items-center gap-1.5 cursor-pointer disabled:opacity-60">
                        <svg wire:loading wire:target="saveRequisition" class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <span>{{ $isEdit ? 'Save Changes' : 'Save as Draft' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </template>

    <!-- Reject Reason Modal -->
    <template x-teleport="body">
        <div x-show="$wire.showRejectModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @keydown.escape.window="$wire.showRejectModal && $wire.set('showRejectModal', false)"
             class="flex items-center justify-center bg-slate-900/60 backdrop-blur-xs"
             style="display: none; position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 10000; padding: 1.5rem;">

            <div @click.away="$wire.set('showRejectModal', false)"
                 class="bg-white rounded-2xl shadow-2xl border border-slate-200 p-6 space-y-4"
                 style="width: 100%; max-width: 28rem; margin: auto;">
                <div class="flex items-center gap-3 text-rose-600">
                    <div class="w-10 h-10 rounded-full bg-rose-100 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <div>
                        <h3 class="font-heading font-bold text-base text-slate-900">Reject Harbor Requisition</h3>
                        <p class="text-xs text-slate-500">Provide a mandatory reason for rejecting this requisition</p>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1.5">Rejection Reason <span class="text-rose-500">*</span></label>
                    <textarea wire:model="reject_reason" rows="3" placeholder="Enter reason (e.g. invalid vessel ETA, item unavailable, agent credit limit)..." class="w-full rounded-xl border border-slate-200 text-sm p-3 resize-none focus:border-rose-500 focus:ring-1 focus:ring-rose-500"></textarea>
                    @error('reject_reason') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button wire:click="$set('showRejectModal', false)" type="button" class="h-10 px-4 border border-slate-200 text-slate-700 hover:bg-slate-100 rounded-xl text-sm font-semibold transition cursor-pointer">
                        Cancel
                    </button>
                    <button wire:click="confirmReject" type="button" class="h-10 px-4 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-sm font-semibold transition cursor-pointer">
                        Confirm Rejection
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>