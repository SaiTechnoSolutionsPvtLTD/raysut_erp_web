<div>
    <x-slot name="header">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight">Online Orders & Fulfilment</h1>
                <p class="text-xs text-slate-500 mt-1">Fulfill, track, dispatch, and manage orders from web storefronts, mobile apps, marketplaces, phone, and WhatsApp.</p>
            </div>
            @if(auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'CREATE'))
                <button type="button" wire:click="openNewOrderModal" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-rmsc-red hover:bg-red-700 shadow-xs transition" style="background:#ED1C24;">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>New Order (Phone / WhatsApp)</span>
                </button>
            @endif
        </div>
    </x-slot>

    <div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        @if(session('success'))
            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between">
                <span>{{ session('success') }}</span>
            </div>
        @endif
        @if(session('error'))
            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center justify-between">
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <!-- KPI Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5">
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">New</span>
                    <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                </div>
                <div class="mt-2 text-2xl font-bold text-slate-900">{{ $kpiNew }}</div>
                <p class="text-[10px] text-slate-400 mt-0.5">Awaiting confirmation</p>
            </div>

            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">To Pack</span>
                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                </div>
                <div class="mt-2 text-2xl font-bold text-amber-600">{{ $kpiToPack }}</div>
                <p class="text-[10px] text-slate-400 mt-0.5">Confirmed, stock reserved</p>
            </div>

            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Out for Delivery</span>
                    <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                </div>
                <div class="mt-2 text-2xl font-bold text-indigo-600">{{ $kpiOutForDelivery }}</div>
                <p class="text-[10px] text-slate-400 mt-0.5">Dispatched with driver</p>
            </div>

            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Delivered Today</span>
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                </div>
                <div class="mt-2 text-2xl font-bold text-emerald-600">{{ $kpiDeliveredToday }}</div>
                <p class="text-[10px] text-slate-400 mt-0.5">Delivered or collected</p>
            </div>

            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs col-span-2 sm:col-span-1">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">COD to Collect</span>
                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                </div>
                <div class="mt-2 text-2xl font-bold text-rose-600">{{ number_format($kpiCodToCollect, 3) }} <span class="text-xs font-semibold text-slate-400">OMR</span></div>
                <p class="text-[10px] text-slate-400 mt-0.5">Pending cash/card on delivery</p>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs space-y-3">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search order no, customer, phone, ref..." class="h-9 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:ring-2 focus:ring-slate-900 focus:outline-hidden transition">

                <select wire:model.live="statusFilter" class="h-9 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl text-slate-700 focus:bg-white focus:outline-hidden">
                    <option value="ALL">All Statuses</option>
                    <option value="NEW">New</option>
                    <option value="CONFIRMED">Confirmed</option>
                    <option value="PACKED">Packed</option>
                    <option value="OUT_FOR_DELIVERY">Out for Delivery</option>
                    <option value="DELIVERED">Delivered</option>
                    <option value="COLLECTED">Collected</option>
                    <option value="CANCELLED">Cancelled</option>
                </select>

                <select wire:model.live="sourceFilter" class="h-9 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl text-slate-700 focus:bg-white focus:outline-hidden">
                    <option value="ALL">All Sources</option>
                    <option value="WEB">Web</option>
                    <option value="APP">App</option>
                    <option value="MARKETPLACE">Marketplace</option>
                    <option value="PHONE">Phone</option>
                    <option value="WHATSAPP">WhatsApp</option>
                </select>

                <select wire:model.live="paymentStatusFilter" class="h-9 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl text-slate-700 focus:bg-white focus:outline-hidden">
                    <option value="ALL">All Payment Statuses</option>
                    <option value="PENDING">Pending Payment</option>
                    <option value="PAID">Paid</option>
                    <option value="REFUNDED">Refunded</option>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-4 gap-2.5 pt-1 border-t border-slate-100">
                <select wire:model.live="deliveryMethodFilter" class="h-9 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl text-slate-700 focus:bg-white focus:outline-hidden">
                    <option value="ALL">All Delivery Methods</option>
                    <option value="DELIVERY">Delivery</option>
                    <option value="PICKUP">Pickup</option>
                </select>

                <select wire:model.live="branchFilter" class="h-9 px-3 text-xs bg-slate-50 border border-slate-200 rounded-xl text-slate-700 focus:bg-white focus:outline-hidden">
                    <option value="ALL">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-1.5 sm:col-span-1 lg:col-span-2">
                    <input type="date" wire:model.live="dateFrom" class="h-9 px-2 text-xs bg-slate-50 border border-slate-200 rounded-xl text-slate-700 flex-1">
                    <span class="text-xs text-slate-400">to</span>
                    <input type="date" wire:model.live="dateTo" class="h-9 px-2 text-xs bg-slate-50 border border-slate-200 rounded-xl text-slate-700 flex-1">
                </div>
            </div>
        </div>

        <!-- Orders Table -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/75 border-b border-slate-200/80 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                        <th class="py-3 px-4">Order No</th>
                        <th class="py-3 px-4">Source</th>
                        <th class="py-3 px-4">Customer</th>
                        <th class="py-3 px-4">Method</th>
                        <th class="py-3 px-4">Location</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4">Payment</th>
                        <th class="py-3 px-4 text-right">Total (OMR)</th>
                        <th class="py-3 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($orders as $o)
                        @php
                            $statusBadge = match($o->status) {
                                'NEW' => 'bg-blue-50 text-blue-700 border-blue-200',
                                'CONFIRMED' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                'PACKED' => 'bg-amber-50 text-amber-700 border-amber-200',
                                'OUT_FOR_DELIVERY' => 'bg-purple-50 text-purple-700 border-purple-200',
                                'DELIVERED', 'COLLECTED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'CANCELLED' => 'bg-rose-50 text-rose-700 border-rose-200',
                                default => 'bg-slate-100 text-slate-700 border-slate-200',
                            };
                            $payBadge = match($o->payment_status) {
                                'PAID' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'REFUNDED' => 'bg-purple-50 text-purple-700 border-purple-200',
                                default => 'bg-amber-50 text-amber-700 border-amber-200',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/50 transition">
                            <td class="py-3 px-4">
                                <button type="button" wire:click="openDetailDrawer({{ $o->online_order_id }})" class="font-mono font-bold text-slate-900 hover:text-rmsc-red text-left block">
                                    {{ $o->order_no }}
                                </button>
                                <div class="text-[10px] text-slate-400 mt-0.5">
                                    {{ $o->placed_at ? $o->placed_at->diffForHumans() : $o->created_at->diffForHumans() }}
                                    @if($o->external_ref)
                                        <span class="text-slate-500 font-mono"> &bull; {{ $o->external_ref }}</span>
                                    @endif
                                </div>
                            </td>

                            <td class="py-3 px-4">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                    {{ $o->source }}
                                </span>
                            </td>

                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900">{{ $o->customer_name }}</div>
                                <div class="text-[11px] text-slate-500 font-mono">{{ $o->customer_phone }}</div>
                                @if($o->city)
                                    <div class="text-[10px] text-slate-400">{{ $o->city }}</div>
                                @endif
                            </td>

                            <td class="py-3 px-4">
                                @if($o->delivery_method === 'DELIVERY')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                        Delivery
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                        Pickup
                                    </span>
                                @endif
                            </td>

                            <td class="py-3 px-4 text-slate-600">
                                @if($o->fulfilmentWarehouse)
                                    <div class="font-medium text-slate-800">{{ $o->fulfilmentWarehouse->warehouse_name }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $o->fulfilmentBranch?->branch_name }}</div>
                                @else
                                    <span class="text-slate-400 italic">Unassigned</span>
                                @endif
                            </td>

                            <td class="py-3 px-4">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $statusBadge }}">
                                    {{ $o->statusLabel() }}
                                </span>
                            </td>

                            <td class="py-3 px-4">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $payBadge }}">
                                    {{ $o->payment_status }}
                                </span>
                                <div class="text-[10px] text-slate-400 mt-0.5 font-mono">{{ $o->payment_method }}</div>
                            </td>

                            <td class="py-3 px-4 text-right font-mono font-bold text-slate-900">
                                {{ number_format($o->grand_total, 3) }}
                            </td>

                            <td class="py-3 px-4 text-right">
                                <button type="button" wire:click="openDetailDrawer({{ $o->online_order_id }})" class="px-2.5 py-1 text-[11px] font-bold rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 transition shadow-2xs">
                                    Manage &rarr;
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-12 text-center text-slate-400">
                                No online orders found matching the filter criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            @if($orders->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $orders->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- Detail Drawer (Slide-Over) -->
    @if($showDetailDrawer && $selectedOrder)
        <div class="fixed inset-0 z-50 overflow-hidden" aria-labelledby="slide-over-title" role="dialog" aria-modal="true">
            <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-xs transition-opacity" wire:click="closeDetailDrawer"></div>

            <div class="pointer-events-none fixed inset-y-0 right-0 flex max-w-full pl-10">
                <div class="pointer-events-auto w-screen max-w-2xl bg-white shadow-2xl flex flex-col">
                    <!-- Drawer Header -->
                    <div class="p-6 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-lg font-bold text-slate-900">{{ $selectedOrder->order_no }}</h2>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                    {{ $selectedOrder->source }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Placed {{ $selectedOrder->placed_at ? $selectedOrder->placed_at->format('d/m/Y H:i') : $selectedOrder->created_at->format('d/m/Y H:i') }}
                                @if($selectedOrder->external_ref)
                                    &bull; External Ref: <span class="font-mono text-slate-700">{{ $selectedOrder->external_ref }}</span>
                                @endif
                            </p>
                        </div>
                        <button type="button" wire:click="closeDetailDrawer" class="p-2 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-100 transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Drawer Body -->
                    <div class="flex-1 overflow-y-auto p-6 space-y-6 text-xs">
                        <!-- Status and Payment Badges -->
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 flex items-center justify-between">
                            <div>
                                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Order Status</span>
                                <span class="text-sm font-bold text-slate-900">{{ $selectedOrder->statusLabel() }}</span>
                            </div>
                            <div class="text-right">
                                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Payment ({{ $selectedOrder->payment_method }})</span>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold {{ $selectedOrder->payment_status === 'PAID' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $selectedOrder->payment_status }}
                                </span>
                            </div>
                        </div>

                        <!-- Customer & Delivery Info -->
                        <div class="space-y-2">
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Customer & Delivery Details</h3>
                            <div class="bg-white p-4 rounded-xl border border-slate-200 space-y-2">
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Customer Name:</span>
                                        <span class="font-bold text-slate-900">{{ $selectedOrder->customer_name }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Phone:</span>
                                        <span class="font-mono text-slate-900">{{ $selectedOrder->customer_phone }}</span>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-4 pt-2 border-t border-slate-100">
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Delivery Method:</span>
                                        <span class="font-bold text-slate-900">{{ $selectedOrder->delivery_method }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">City / Area:</span>
                                        <span class="text-slate-800">{{ $selectedOrder->city ?: 'N/A' }}</span>
                                    </div>
                                </div>
                                @if($selectedOrder->delivery_address)
                                    <div class="pt-2 border-t border-slate-100">
                                        <span class="text-slate-400 block text-[11px]">Delivery Address:</span>
                                        <span class="text-slate-800">{{ $selectedOrder->delivery_address }}</span>
                                    </div>
                                @endif
                                @if($selectedOrder->delivery_notes)
                                    <div class="pt-2 border-t border-slate-100">
                                        <span class="text-slate-400 block text-[11px]">Delivery Notes:</span>
                                        <span class="text-slate-600 italic">{{ $selectedOrder->delivery_notes }}</span>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Order Line Items -->
                        <div class="space-y-2">
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Ordered Items</h3>
                            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold">
                                        <tr>
                                            <th class="py-2.5 px-3">Item</th>
                                            <th class="py-2.5 px-3 text-center">Qty</th>
                                            <th class="py-2.5 px-3 text-right">Price</th>
                                            <th class="py-2.5 px-3 text-right">VAT</th>
                                            <th class="py-2.5 px-3 text-right">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach($selectedOrder->items as $item)
                                            <tr>
                                                <td class="py-2.5 px-3">
                                                    <div class="font-bold text-slate-900">{{ $item->product_name }}</div>
                                                    <div class="text-[10px] font-mono text-slate-400">{{ $item->sku_code }}</div>
                                                </td>
                                                <td class="py-2.5 px-3 text-center font-mono font-bold">{{ (int)$item->quantity }}</td>
                                                <td class="py-2.5 px-3 text-right font-mono">{{ number_format($item->unit_price, 3) }}</td>
                                                <td class="py-2.5 px-3 text-right font-mono text-slate-500">{{ number_format($item->vat_amount, 3) }}</td>
                                                <td class="py-2.5 px-3 text-right font-mono font-bold">{{ number_format($item->line_total, 3) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                <div class="bg-slate-50/75 p-3 border-t border-slate-200 space-y-1 text-right font-mono">
                                    <div class="flex justify-between text-slate-600">
                                        <span>Subtotal:</span>
                                        <span>{{ number_format($selectedOrder->subtotal, 3) }} OMR</span>
                                    </div>
                                    <div class="flex justify-between text-slate-600">
                                        <span>Delivery Fee:</span>
                                        <span>{{ number_format($selectedOrder->delivery_fee, 3) }} OMR</span>
                                    </div>
                                    <div class="flex justify-between text-slate-600">
                                        <span>VAT Total:</span>
                                        <span>{{ number_format($selectedOrder->vat_total, 3) }} OMR</span>
                                    </div>
                                    <div class="flex justify-between font-bold text-slate-900 text-sm pt-1 border-t border-slate-200">
                                        <span>Grand Total:</span>
                                        <span>{{ number_format($selectedOrder->grand_total, 3) }} OMR</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Candidate Fulfilment Locations (When NEW) -->
                        @if($selectedOrder->status === 'NEW')
                            <div class="space-y-2 p-4 rounded-xl bg-blue-50/50 border border-blue-200">
                                <h3 class="text-xs font-bold text-blue-900 uppercase tracking-wider flex items-center justify-between">
                                    <span>Choose Fulfilment Warehouse</span>
                                    <span class="text-[11px] font-normal text-blue-700">Stock coverage verified across lines</span>
                                </h3>

                                <div class="space-y-2 mt-2">
                                    @forelse($candidateWarehouses as $cand)
                                        <label class="flex items-start gap-3 p-3 rounded-lg border cursor-pointer transition {{ $selectedWarehouseId === $cand['warehouse_id'] ? 'bg-white border-blue-600 shadow-2xs' : 'bg-white/70 border-slate-200 hover:bg-white' }}">
                                            <input type="radio" wire:model.live="selectedWarehouseId" value="{{ $cand['warehouse_id'] }}" class="mt-0.5 text-rmsc-red focus:ring-rmsc-red">
                                            <div class="flex-1">
                                                <div class="flex items-center justify-between">
                                                    <span class="font-bold text-slate-900">{{ $cand['warehouse_name'] }} ({{ $cand['warehouse_code'] }})</span>
                                                    @if($cand['covers_all'])
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">100% Stock Available</span>
                                                    @else
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">Insufficient Stock</span>
                                                    @endif
                                                </div>
                                                <div class="text-[11px] text-slate-500">Branch: {{ $cand['branch_name'] }} &bull; Channel: {{ $cand['sales_channel'] }}</div>
                                                <div class="mt-1 flex flex-wrap gap-2 text-[10px] text-slate-600 font-mono">
                                                    @foreach($cand['items'] as $ci)
                                                        <span class="{{ $ci['covers'] ? 'text-slate-600' : 'text-rose-600 font-bold' }}">
                                                            {{ $ci['sku_code'] }}: {{ (int)$ci['available_quantity'] }}/{{ (int)$ci['required_quantity'] }}
                                                        </span>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </label>
                                    @empty
                                        <div class="p-3 text-center text-slate-400 bg-white rounded-lg border border-slate-200">
                                            No active candidate warehouses found.
                                        </div>
                                    @endforelse
                                </div>
                            </div>
                        @endif

                        <!-- Linked ERP Documents -->
                        @if($selectedOrder->salesOrder || $selectedOrder->invoice)
                            <div class="space-y-2">
                                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Linked ERP Documents</h3>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    @if($selectedOrder->salesOrder)
                                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                            <span class="text-[10px] font-bold text-slate-400 block">Sales Order</span>
                                            <a href="{{ route('wholesale.orders.show', $selectedOrder->salesOrder) }}" class="font-mono font-bold text-rmsc-red hover:underline block text-xs mt-0.5">
                                                {{ $selectedOrder->salesOrder->so_no }}
                                            </a>
                                            <span class="text-[10px] text-slate-500 font-bold">{{ $selectedOrder->salesOrder->status }}</span>
                                        </div>
                                    @endif

                                    @if($selectedOrder->salesOrder && $selectedOrder->salesOrder->deliveryNotes->isNotEmpty())
                                        @php $dn = $selectedOrder->salesOrder->deliveryNotes->first(); @endphp
                                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                            <span class="text-[10px] font-bold text-slate-400 block">Delivery Note</span>
                                            <a href="{{ route('wholesale.delivery-notes.show', $dn) }}" class="font-mono font-bold text-rmsc-red hover:underline block text-xs mt-0.5">
                                                {{ $dn->dn_no }}
                                            </a>
                                            <span class="text-[10px] text-slate-500 font-bold">{{ $dn->status }}</span>
                                        </div>
                                    @endif

                                    @if($selectedOrder->invoice)
                                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                            <span class="text-[10px] font-bold text-slate-400 block">Sales Invoice</span>
                                            <a href="{{ route('wholesale.invoices.show', $selectedOrder->invoice) }}" class="font-mono font-bold text-rmsc-red hover:underline block text-xs mt-0.5">
                                                {{ $selectedOrder->invoice->invoice_no }}
                                            </a>
                                            <span class="text-[10px] text-slate-500 font-bold">{{ $selectedOrder->invoice->status }}</span>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endif

                        <!-- Dispatch inputs (If PACKED & DELIVERY) -->
                        @if($selectedOrder->status === 'PACKED' && $selectedOrder->delivery_method === 'DELIVERY')
                            <div class="p-4 rounded-xl bg-indigo-50/50 border border-indigo-200 space-y-3">
                                <h3 class="text-xs font-bold text-indigo-900 uppercase tracking-wider">Dispatch Information</h3>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Driver Name</label>
                                        <input type="text" wire:model="driverName" placeholder="e.g. Salim Al-Balushi" class="w-full h-8 px-2 text-xs bg-white border border-slate-200 rounded-lg">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Vehicle No</label>
                                        <input type="text" wire:model="vehicleNo" placeholder="e.g. 12345-B" class="w-full h-8 px-2 text-xs bg-white border border-slate-200 rounded-lg">
                                    </div>
                                </div>
                            </div>
                        @endif

                        <!-- Payment Collection Input (If OUT_FOR_DELIVERY or PICKUP and unpaid) -->
                        @if(($selectedOrder->status === 'OUT_FOR_DELIVERY' || ($selectedOrder->status === 'PACKED' && $selectedOrder->delivery_method === 'PICKUP')) && $selectedOrder->payment_status !== 'PAID')
                            <div class="p-4 rounded-xl bg-amber-50/50 border border-amber-200 space-y-2">
                                <h3 class="text-xs font-bold text-amber-900 uppercase tracking-wider">Payment Collection</h3>
                                <div class="flex items-center gap-3">
                                    <label class="text-[11px] font-bold text-slate-700">Payment Received Via:</label>
                                    <select wire:model="paymentMethodForDelivery" class="h-8 px-2 text-xs bg-white border border-slate-200 rounded-lg font-bold">
                                        <option value="CASH">Cash</option>
                                        <option value="CARD">Card</option>
                                    </select>
                                    <span class="text-xs font-mono font-bold text-slate-900">Amount: {{ number_format($selectedOrder->grand_total, 3) }} OMR</span>
                                </div>
                            </div>
                        @endif

                        <!-- Status Timeline -->
                        <div class="space-y-2">
                            <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Order Timeline</h3>
                            <div class="border-l-2 border-slate-200 pl-4 space-y-3">
                                @forelse($selectedOrder->statusLogs as $log)
                                    <div class="relative">
                                        <div class="absolute -left-[21px] top-1 w-2.5 h-2.5 rounded-full bg-slate-400 border-2 border-white"></div>
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-slate-800">{{ $log->to_status }}</span>
                                            <span class="text-[10px] text-slate-400 font-mono">{{ $log->created_at->format('d/m/Y H:i') }}</span>
                                        </div>
                                        @if($log->note)
                                            <p class="text-[11px] text-slate-500 mt-0.5">{{ $log->note }}</p>
                                        @endif
                                    </div>
                                @empty
                                    <div class="text-slate-400 text-xs">No status logs recorded.</div>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <!-- Drawer Footer / Actions -->
                    <div class="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-3">
                        <div>
                            @if(in_array($selectedOrder->status, ['NEW', 'CONFIRMED', 'PACKED']) && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                <button type="button" wire:click="openCancelModal" class="px-3 py-2 text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl transition">
                                    Cancel Order
                                </button>
                            @endif
                        </div>

                        <div class="flex items-center gap-2">
                            @if($selectedOrder->status === 'NEW' && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                <button type="button" wire:click="confirmOrder" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-xs transition">
                                    Confirm Order &rarr;
                                </button>
                            @elseif($selectedOrder->status === 'CONFIRMED' && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                <button type="button" wire:click="packOrder" class="px-4 py-2 text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 rounded-xl shadow-xs transition">
                                    Mark as Packed &rarr;
                                </button>
                            @elseif($selectedOrder->status === 'PACKED' && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                @if($selectedOrder->delivery_method === 'DELIVERY')
                                    <button type="button" wire:click="dispatchOrder" class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-xs transition">
                                        Dispatch for Delivery &rarr;
                                    </button>
                                @else
                                    <button type="button" wire:click="handoverOrder" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-xs transition">
                                        Handover to Customer &rarr;
                                    </button>
                                @endif
                            @elseif($selectedOrder->status === 'OUT_FOR_DELIVERY' && auth()->user()?->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT'))
                                <button type="button" wire:click="deliverOrder" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-xs transition">
                                    Mark Delivered &rarr;
                                </button>
                            @endif

                            <button type="button" wire:click="closeDetailDrawer" class="px-4 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-xl transition">
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Cancel Modal -->
    @if($showCancelModal)
        <div class="fixed inset-0 z-60 overflow-y-auto" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4">
                <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" wire:click="$set('showCancelModal', false)"></div>
                <div class="relative bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
                    <h3 class="text-base font-bold text-slate-900">Cancel Online Order</h3>
                    <p class="text-xs text-slate-500">Cancelling will release any reserved inventory back to warehouse stock. If order was paid, status will change to REFUNDED.</p>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Cancellation Reason</label>
                        <textarea wire:model="cancelReason" rows="3" placeholder="Reason for cancellation..." class="w-full p-2.5 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-hidden"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showCancelModal', false)" class="px-3.5 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-xl transition">
                            Back
                        </button>
                        <button type="button" wire:click="cancelOrder" class="px-3.5 py-2 text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-xl transition">
                            Confirm Cancellation
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- New Order Modal (Phone / WhatsApp) -->
    @if($showNewOrderModal)
        <div class="fixed inset-0 z-60 overflow-y-auto" aria-modal="true">
            <div class="flex items-center justify-center min-h-screen px-4 py-8">
                <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs transition-opacity" wire:click="$set('showNewOrderModal', false)"></div>
                <div class="relative bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl border border-slate-200 space-y-4 max-h-[90vh] overflow-y-auto">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h3 class="text-base font-bold text-slate-900">New Phone / WhatsApp Order</h3>
                        <button type="button" wire:click="$set('showNewOrderModal', false)" class="text-slate-400 hover:text-slate-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Order Source *</label>
                            <select wire:model="newSource" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                                <option value="PHONE">Phone</option>
                                <option value="WHATSAPP">WhatsApp</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Payment Method *</label>
                            <select wire:model="newPaymentMethod" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                                <option value="COD">Cash on Delivery (COD)</option>
                                <option value="CARD_ON_DELIVERY">Card on Delivery</option>
                                <option value="PREPAID">Prepaid (Bank/Payment Link)</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Customer Name *</label>
                            <input type="text" wire:model="newCustomerName" placeholder="Full name" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                            @error('newCustomerName') <span class="text-[10px] text-rose-600 font-semibold">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Customer Phone *</label>
                            <input type="text" wire:model="newCustomerPhone" placeholder="968xxxxxxx" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                            @error('newCustomerPhone') <span class="text-[10px] text-rose-600 font-semibold">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Customer Email (optional)</label>
                            <input type="email" wire:model="newCustomerEmail" placeholder="customer@domain.com" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Delivery Method *</label>
                            <select wire:model.live="newDeliveryMethod" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                                <option value="DELIVERY">Delivery</option>
                                <option value="PICKUP">Pickup</option>
                            </select>
                        </div>
                    </div>

                    @if($newDeliveryMethod === 'DELIVERY')
                        <div class="grid grid-cols-3 gap-3 text-xs">
                            <div class="col-span-2">
                                <label class="block font-bold text-slate-700 mb-1">Delivery Address *</label>
                                <input type="text" wire:model="newDeliveryAddress" placeholder="Building, Street, Area" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                                @error('newDeliveryAddress') <span class="text-[10px] text-rose-600 font-semibold">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">City / Region</label>
                                <input type="text" wire:model="newCity" placeholder="City" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                            </div>
                        </div>
                    @endif

                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Delivery Fee (OMR)</label>
                            <input type="number" step="0.500" wire:model="newDeliveryFee" placeholder="0.000" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Delivery Notes (optional)</label>
                            <input type="text" wire:model="newDeliveryNotes" placeholder="Landmark or special instructions" class="w-full h-8 px-2 bg-slate-50 border border-slate-200 rounded-lg">
                        </div>
                    </div>

                    <!-- Items selection -->
                    <div class="space-y-2 pt-2 border-t border-slate-100">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-900 uppercase tracking-wider">Line Items</span>
                            <button type="button" wire:click="addItemRow" class="text-xs text-rmsc-red font-bold hover:underline">
                                + Add Product
                            </button>
                        </div>

                        <div class="space-y-2">
                            @foreach($newItems as $idx => $item)
                                <div class="flex items-center gap-2">
                                    <div class="flex-1">
                                        <select wire:model="newItems.{{ $idx }}.product_id" class="w-full h-8 px-2 text-xs bg-slate-50 border border-slate-200 rounded-lg">
                                            <option value="">-- Select Product --</option>
                                            @foreach($availableProducts as $ap)
                                                <option value="{{ $ap->product_id }}">{{ $ap->product_name }} ({{ $ap->sku_code }}) - {{ number_format($ap->selling_price, 3) }} OMR</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="w-24">
                                        <input type="number" step="1" min="1" wire:model="newItems.{{ $idx }}.quantity" placeholder="Qty" class="w-full h-8 px-2 text-xs bg-slate-50 border border-slate-200 rounded-lg font-mono text-center">
                                    </div>
                                    @if(count($newItems) > 1)
                                        <button type="button" wire:click="removeItemRow({{ $idx }})" class="p-1 text-slate-400 hover:text-rose-600">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
                        <button type="button" wire:click="$set('showNewOrderModal', false)" class="px-3.5 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 rounded-xl transition">
                            Cancel
                        </button>
                        <button type="button" wire:click="saveNewOrder" class="px-4 py-2 text-xs font-bold text-white bg-rmsc-red hover:bg-red-700 rounded-xl shadow-xs transition" style="background:#ED1C24;">
                            Create Order
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
