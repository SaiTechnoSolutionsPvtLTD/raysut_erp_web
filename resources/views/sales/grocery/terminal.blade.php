<x-app-layout>
<link rel="stylesheet" href="{{ asset('css/pos-terminal.css') }}?v={{ file_exists(public_path('css/pos-terminal.css')) ? filemtime(public_path('css/pos-terminal.css')) : time() }}">
<x-slot name="header">
<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; width:100%; min-width:0;">
    <div class="flex items-center gap-3" style="min-width:0; flex:0 1 auto;">
        <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shadow-xs shrink-0">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
        </div>
        <div style="min-width:0;">
            <div class="flex items-center flex-wrap gap-2">
                <h1 class="text-xl font-bold text-slate-900 tracking-tight leading-tight">Grocery Billing Terminal</h1>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold bg-green-100 text-green-800 border border-green-200">Grocery</span>
            </div>
            <p class="text-xs text-slate-500">Calculated Oman VAT &bull; Dynamic Oman VAT &bull; Grocery Items &bull; Tax Invoices</p>
        </div>
    </div>

    <div class="bg-white px-3 py-2 rounded-xl border border-slate-200/80 shadow-xs" style="display:flex; flex-wrap:wrap; align-items:center; gap:8px; max-width:100%; min-width:0; flex:0 1 auto;">
        @if(isset($saleWarehouse) && $saleWarehouse)
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-800 border border-slate-200" style="max-width:100%; min-width:0;" title="Stock location: {{ $saleWarehouse->warehouse_name }} ({{ $saleWarehouse->warehouse_code }})">
                <svg class="w-3.5 h-3.5 text-slate-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                <span class="truncate">Stock location: <strong class="font-semibold text-slate-900">{{ $saleWarehouse->warehouse_name }}</strong></span>
            </span>
        @endif

        @if($currentShift)
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                SHIFT #{{ $currentShift->shift_id }} OPEN
            </span>
            <span class="text-xs text-slate-600">Counter <strong class="text-slate-800 font-mono">{{ $currentShift->counter?->counter_code }} - {{ $currentShift->counter?->counter_name }}</strong></span>
            <span class="text-xs text-slate-600 whitespace-nowrap">Float <strong class="text-emerald-700 font-mono">OMR {{ number_format($currentShift->opening_float, 3) }}</strong></span>
            <a href="{{ route('shifts.index', ['close' => $currentShift->shift_id]) }}" class="px-2.5 py-1 text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg transition whitespace-nowrap">Close Shift</a>
        @else
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 whitespace-nowrap">NO OPEN SHIFT</span>
            @if(isset($counter) && $counter)
                <span class="text-xs text-slate-600">Counter <strong class="text-slate-800 font-mono">{{ $counter->counter_code }}</strong></span>
            @endif
            <a href="{{ route('shifts.index') }}" class="inline-flex items-center h-7 px-3 text-xs font-semibold text-white rounded-lg transition whitespace-nowrap leading-none bg-emerald-600 hover:bg-emerald-700">+ Open Shift</a>
        @endif
    </div>
</div>
</x-slot>

<div x-data="posBillingSystem({ 
    csrfToken: '{{ csrf_token() }}', 
    checkoutUrl: '{{ route('grocery.checkout') }}', 
    extractUrl: '{{ route('pos.permit.extract') }}', 
    permitLookupUrl: '{{ route('pos.permit-lookup') }}', 
    minConfidence: 0.8, 
    blockWhenExceeds: false, 
    counterId: {{ $currentShift?->counter_id ?? 'null' }}, 
    branchId: {{ $currentShift?->counter?->branch_id ?? 'null' }}, 
    stockAvailabilityUrl: '{{ route('grocery.stock-availability') }}', 
    promotionsPreviewUrl: '{{ route('grocery.promotions.preview') }}', 
    searchUrl: '{{ route('grocery.products.search') }}', 
    barcodeUrl: '{{ url('/grocery/products/barcode') }}', 
    customerSearchUrl: '{{ route('grocery.customers.search') }}', 
    customerQuickCreateUrl: '{{ route('grocery.customers.quick-create') }}', 
    isGrocery: true,
    categories: {{ Js::from($categories ?? []) }} 
})" 
@click="handlePageClick($event)" 
@keydown.f4.window.prevent="openPaymentModal()" 
@keydown.f6.window.prevent="openStockModal()" 
@keydown.escape.window="customerDropdownOpen = false; showPaymentModal = false; showStockModal = false; showNewCustomerModal = false" 
@close-overlays.window="if ($event.detail !== 'customer') customerDropdownOpen = false"
class="pos-root">

<div class="pos-shell">
<section class="pos-catalog">
<div class="pos-toolbar" style="display:flex; flex-direction:column; gap:10px;">
    <div class="pos-toolbar-inputs">
        <div>
            <div class="pos-flex-8">
                <div class="pos-scan" style="flex:1;">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                    <input type="text" x-ref="barcodeInput" x-model="barcodeScanText" @keydown.enter.prevent="handleBarcodeScan()" @input="setBarcodeError(null)" placeholder="Scan barcode (scanner ready)..." class="pos-mono" autofocus>
                    <button type="button" x-show="barcodeScanText" @click="barcodeScanText = ''; setBarcodeError(null); focusBarcodeInput(true)" class="pos-scan-clear" title="Clear">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <button type="button" @click="openStockModal()" class="pos-btn pos-check-stock-btn" title="Check stock across all locations (F6)">
                    <svg style="width:16px; height:16px; color:#64748B;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span>Check stock</span>
                    <span class="pos-kbd" style="font-size:10px; padding:2px 5px; background:#F1F5F9; border-radius:4px; color:#64748B;">F6</span>
                </button>
            </div>
            <div x-show="barcodeError && String(barcodeError).trim().length > 0" x-cloak style="margin-top:6px; font-size:12px; font-weight:700; color:#BE123C; display:flex; align-items:center; gap:6px;">
                <svg style="width:14px; height:14px; flex-shrink:0;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span x-text="barcodeError"></span>
            </div>
        </div>
        <div>
            <div class="pos-scan">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input type="text" x-ref="searchInput" x-model="searchQuery" @input="onSearchInput()" placeholder="Search name, SKU or barcode (min 2 chars)..." class="pos-input" style="height:48px; border-radius:14px; padding-left:46px; padding-right:44px; background:var(--pos-soft);">
                <button type="button" x-show="searchQuery" @click="searchQuery = ''; selectedCategory = 'ALL'; searchResults = []; focusBarcodeInput(true)" class="pos-scan-clear" title="Clear search">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Category Chips: Always visible & loaded directly with categories -->
    <div class="pos-chips">
        <button type="button" @click="selectCategory('ALL')" :class="selectedCategory === 'ALL' ? 'is-active' : ''" class="pos-chip">All Categories</button>
        @foreach($categories as $cat)
            @php $catName = is_string($cat) ? $cat : ($cat['category_name'] ?? $cat->category_name ?? ''); @endphp
            @if($catName)
                <button type="button" @click="selectCategory(@js($catName))" :class="selectedCategory === @js($catName) ? 'is-active' : ''" class="pos-chip">{{ $catName }}</button>
            @endif
        @endforeach
    </div>
</div>

<template x-if="lastScannedProduct">
    <div style="margin-top:12px; margin-bottom:4px; padding:12px 14px; background:#F8FAFC; border:1.5px solid #CBD5E1; border-radius:16px; display:flex; align-items:center; justify-content:space-between; gap:12px;">
        <div style="display:flex; align-items:center; gap:12px; min-width:0;">
            <div style="width:40px; height:40px; border-radius:12px; background:#ECFDF5; border:1px solid #A7F3D0; color:#047857; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                <svg style="width:20px; height:20px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            </div>
            <div class="min-w-0">
                <div class="pos-flex-6">
                    <span style="font-size:10px; font-weight:800; letter-spacing:0.05em; text-transform:uppercase; color:#047857; background:#D1FAE5; padding:1px 6px; border-radius:4px;">Last Scanned</span>
                    <span class="pos-sku" x-text="lastScannedProduct.sku"></span>
                    <span class="pos-uom" x-text="lastScannedProduct.uom_code"></span>
                </div>
                <div style="font-size:13.5px; font-weight:700; color:#0F172A; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-top:2px;" x-text="lastScannedProduct.name"></div>
            </div>
        </div>
        <div style="text-align:right; flex-shrink:0;">
            <div style="display:flex; align-items:center; justify-content:flex-end; gap:8px;">
                <template x-if="lastScannedProduct.is_stock_item === false">
                    <span style="font-size:10px; font-weight:700; color:#475569; background:#F1F5F9; padding:2px 6px; border-radius:4px;">Non-stock</span>
                </template>
                <template x-if="lastScannedProduct.is_stock_item !== false">
                    <div class="pos-flex-6">
                        <div style="font-size:11px; font-weight:700; color:#475569;" x-text="'Stock: ' + (lastScannedProduct.stock_formatted || lastScannedProduct.stock || 0)"></div>
                        <template x-if="(lastScannedProduct.stock || 0) === 0 && (lastScannedProduct.other_stock || 0) > 0">
                            <button type="button" @click.stop="openStockModal(lastScannedProduct)" class="pos-other-pill" title="Click to view locations (F6)">
                                <span x-text="'Not in this shop - ' + (lastScannedProduct.other_stock_formatted || lastScannedProduct.other_stock) + (lastScannedProduct.other_stock_warehouse ? ' in ' + lastScannedProduct.other_stock_warehouse : '')"></span>
                                <span class="pos-badge-warn">Transfer needed</span>
                            </button>
                        </template>
                    </div>
                </template>
                <button type="button" @click="openStockModal(lastScannedProduct)" class="pos-btn" style="height:24px; padding:0 8px; font-size:10.5px; font-weight:700; border-radius:6px; border:1px solid #CBD5E1; background:#fff; color:#0284C7; display:inline-flex; align-items:center; gap:4px; cursor:pointer;" title="Check stock across all locations">
                    <svg style="width:12px; height:12px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span>Check stock</span>
                </button>
            </div>
            <div style="font-size:10px; font-weight:600; color:#94A3B8; text-transform:uppercase; margin-top:2px;">Price</div>
            <div class="pos-price" style="font-size:16px; color:#0F172A;" x-text="'OMR ' + lastScannedProduct.price.toFixed(3)"></div>
        </div>
    </div>
</template>

<div class="pos-grid">
    <template x-if="searchQuery.trim().length < 2 && (selectedCategory === 'ALL' || !selectedCategory) && filteredProducts.length === 0 && !isSearching">
        <div class="pos-empty-grid" style="display:flex; flex-direction:column; align-items:center; justify-content:center; gap:8px; padding:48px 16px;">
            <svg style="width:36px; height:36px; color:#94A3B8;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
            <span style="font-size:13.5px; font-weight:700; color:#475569;">Scan a barcode or search to find a grocery product</span>
            <span style="font-size:11.5px; color:#94A3B8;">Type at least 2 characters or select a category to browse products</span>
        </div>
    </template>

    <template x-for="product in filteredProducts" :key="product.id">
        <button type="button" @click="addToCart(product)" class="pos-card">
            <template x-if="cart.find(i => i.id === product.id && i.qty)">
                <span class="pos-incart" x-text="cart.find(i => i.id === product.id).qty"></span>
            </template>
            <div>
                <div class="pos-card-top">
                    <span class="pos-sku" x-text="product.sku"></span>
                    <div style="display:flex; align-items:center; gap:4px;">
                        <span class="pos-uom" x-text="product.uom_code"></span>
                        <template x-if="product.has_carton">
                            <button type="button" 
                                    @click.stop="addToCart(product, 'CARTON')" 
                                    :disabled="product.is_stock_item !== false && product.stock !== undefined && (product.carton_factor || 1) > Number(product.stock)"
                                    :style="(product.is_stock_item !== false && product.stock !== undefined && (product.carton_factor || 1) > Number(product.stock)) ? 'opacity:0.4; cursor:not-allowed;' : ''"
                                    style="padding:1px 5px; font-size:9.5px; font-weight:700; background:#EEF2FF; color:#4338CA; border:1px solid #C7D2FE; border-radius:4px; cursor:pointer;" 
                                    :title="(product.is_stock_item !== false && product.stock !== undefined && (product.carton_factor || 1) > Number(product.stock)) ? 'Insufficient stock for 1 case' : 'Add 1 Case directly'">
                                <span x-text="'+ ' + (product.carton_display_code || 'CAS')"></span>
                            </button>
                        </template>
                    </div>
                </div>
                <div class="pos-name" x-text="product.name"></div>
                <div class="pos-cat" x-text="product.category"></div>
            </div>
            <div class="pos-card-bottom">
                <div>
                    <template x-if="product.is_stock_item === false">
                        <div style="font-size:10px; font-weight:700; color:#64748B;">Non-stock</div>
                    </template>
                    <template x-if="product.is_stock_item !== false">
                        <div>
                            <div style="font-size:11px; font-weight:700; color:#475569;" x-text="'Stock: ' + (product.stock_formatted || product.stock || 0)"></div>
                            <template x-if="(product.stock || 0) === 0 && (product.other_stock || 0) > 0">
                                <button type="button" @click.stop="openStockModal(product)" style="display:inline-flex; align-items:center; gap:4px; margin-top:2px; font-size:10px; font-weight:700; color:#92400E; background:#FEF3C7; border:1px solid #FCD34D; padding:2px 6px; border-radius:4px; cursor:pointer;" title="Click to check locations (F6)">
                                    <span x-text="'Not in this shop - ' + (product.other_stock_formatted || product.other_stock) + (product.other_stock_warehouse ? ' in ' + product.other_stock_warehouse : '')"></span>
                                    <span class="pos-badge-warn">Transfer needed</span>
                                </button>
                            </template>
                        </div>
                    </template>
                    <div class="pos-price-label">Price</div>
                    <div class="pos-price" x-text="'OMR ' + product.price.toFixed(3)"></div>
                </div>
                <div style="display:flex; flex-direction:column; align-items:flex-end; gap:4px;">
                    <span class="pos-pill" :class="product.tax_percent > 0 ? 'pos-pill-vat' : 'pos-pill-zero'" x-text="product.tax_percent + '% VAT'"></span>
                </div>
            </div>
        </button>
    </template>

    <template x-if="hasMoreProducts">
        <div style="grid-column: 1 / -1; display:flex; justify-content:center; padding: 12px 0;">
            <button type="button" @click="loadMoreProducts()" :disabled="isLoadingMore" class="pos-btn" style="height:36px; padding:0 20px; font-size:12px; font-weight:700; background:#F8FAFC; border:1px solid #CBD5E1; color:#334155; border-radius:10px;">
                <span x-text="isLoadingMore ? 'Loading more products...' : 'Load more products'"></span>
            </button>
        </div>
    </template>

    <template x-if="(searchQuery.trim().length >= 2 || (selectedCategory && selectedCategory !== 'ALL')) && filteredProducts.length === 0 && !isSearching">
        <div class="pos-empty-grid">No grocery products match your search.</div>
    </template>

    <template x-if="isSearching">
        <div class="pos-empty-grid" style="grid-column:1/-1; display:flex; align-items:center; justify-content:center; gap:8px; padding:32px 12px; color:#64748B;">
            <svg class="pos-spin" style="width:20px;height:20px;color:#059669;" fill="none" viewBox="0 0 24 24"><circle style="opacity:.25;" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path style="opacity:.85;" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
            <span>Searching products...</span>
        </div>
    </template>
</div>
</section>

<aside class="pos-ticket">
<div class="pos-ticket-head">
    <div>
        <div class="pos-ticket-title">Current Sale</div>
        <div class="pos-ticket-sub" x-text="cart.length + ' item(s)'">0 item(s)</div>
    </div>
    <button type="button" @click="clearCart()" x-show="cart.length > 0" class="pos-remove">Clear all</button>
</div>

<div style="padding: 8px 12px; background: #F8FAFC; border-bottom: 1px solid #E2E8F0; display:flex; flex-direction:column; gap:6px;">
    <div class="pos-between">
        <span style="font-size:10.5px; font-weight:700; text-transform:uppercase; color:#64748B; letter-spacing:0.025em;">Customer</span>
        <button type="button" @click="openNewCustomerModal()" style="font-size:11px; font-weight:700; color:#059669; background:transparent; border:none; cursor:pointer; display:inline-flex; align-items:center; gap:2px;">
            <span>+ New</span>
        </button>
    </div>
    <div style="position:relative;">
        <div @click="window.dispatchEvent(new CustomEvent('close-overlays', { detail: 'customer' })); customerDropdownOpen = !customerDropdownOpen" 
             style="display:flex; align-items:center; justify-content:space-between; background:#fff; border:1px solid #CBD5E1; border-radius:8px; padding:6px 10px; cursor:pointer; font-size:12px;">
            <span class="font-bold text-slate-800" x-text="selectedCustomer ? selectedCustomer.name : 'Walk-in Customer'">Walk-in Customer</span>
            <span style="color:#94A3B8; font-size:10px;">▼</span>
        </div>
        <div x-show="customerDropdownOpen" 
             @click.away="customerDropdownOpen = false" 
             x-cloak 
             style="position:absolute; top:calc(100% + 4px); left:0; right:0; z-index:40; background:#fff; border:1px solid #CBD5E1; border-radius:8px; box-shadow:0 10px 15px -3px rgba(0,0,0,0.1); max-height:220px; overflow-y:auto; padding:6px;">
            <input type="text" x-model="customerSearchQuery" @input="debouncedSearchCustomers()" placeholder="Search customer name, code or phone..." style="width:100%; padding:6px 8px; font-size:11px; border:1px solid #E2E8F0; border-radius:6px; margin-bottom:6px;">
            <div @click="selectCustomer({id: null, name: 'Walk-in Customer', code: ''})" style="padding:6px 8px; border-radius:4px; cursor:pointer; font-size:11px; font-weight:600; color:#475569;" class="hover:bg-slate-50">
                Walk-in Customer
            </div>
            <template x-for="cust in customerSearchResults" :key="cust.customer_id">
                <div @click="selectCustomer({id: cust.customer_id, name: cust.customer_name, code: cust.customer_code, phone: cust.phone})" style="padding:6px 8px; border-radius:4px; cursor:pointer; font-size:11px; border-top:1px solid #F1F5F9;" class="hover:bg-slate-50">
                    <div class="font-bold text-slate-800" x-text="cust.customer_name"></div>
                    <div class="text-[10px] text-slate-400 font-mono" x-text="(cust.customer_code || '') + (cust.phone ? ' • ' + cust.phone : '')"></div>
                </div>
            </template>
        </div>
    </div>
</div>

<div class="pos-ticket-items">
    <template x-if="cart.length === 0">
        <div class="pos-ticket-empty">
            <svg style="width:40px;height:40px;color:#CBD5E1;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
            <strong>Cart is empty</strong>
            <span>Scan a barcode or tap a grocery product to add it</span>
        </div>
    </template>
    <template x-for="(item, index) in cart" :key="item.key || (item.id + '_' + (item.unit || 'BASE'))">
        <div class="pos-line">
            <div class="min-w-0">
                <div class="pos-line-name">
                    <span style="overflow:hidden;text-overflow:ellipsis;" x-text="item.name"></span>
                </div>
                <div class="pos-line-meta">
                    <span class="pos-mono" x-text="'OMR ' + (item.unit_price || item.price).toFixed(3)"></span>
                    <template x-if="item.unit === 'CARTON'">
                        <span style="font-size:10px; font-weight:700; color:#4338CA;" x-text="' / ' + (item.carton_display_code || 'CAS')"></span>
                    </template>
                    &bull; <span x-text="item.tax_percent + '% VAT'"></span>
                    <template x-if="item.is_stock_item !== false">
                        <span> &bull; <strong x-text="'Stock: ' + (item.stock !== undefined ? (item.stock_formatted || item.stock) : 0)"></strong></span>
                    </template>
                </div>
                <template x-if="item.unit === 'CARTON'">
                    <div style="font-size:10.5px; font-weight:700; color:#3730A3; margin-top:2px;" x-text="item.qty_display"></div>
                </template>
            </div>
            <div class="pos-line-total" x-text="'OMR ' + getLineTotal(item)"></div>
            <div class="pos-line-actions">
                <select @change="setLineUnit(item, $event.target.value, $event.target)" 
                        :value="item.unit || 'BASE'" 
                        :disabled="!item.has_carton"
                        class="pos-unit-select"
                        :title="item.has_carton ? 'Select packaging unit' : (item.uom_code || 'Base Unit')">
                    <option value="BASE" x-text="item.uom_code || 'PCS'"></option>
                    <option x-show="item.has_carton" 
                            value="CARTON" 
                            :disabled="item.is_stock_item !== false && item.stock !== undefined && (item.carton_factor || 1) > Number(item.stock)"
                            x-text="(item.carton_display_code || 'CAS') + ' (' + (item.carton_factor || 1) + ' ' + (item.uom_code || 'units') + ')' + (item.is_stock_item !== false && item.stock !== undefined && (item.carton_factor || 1) > Number(item.stock) ? ' [No Stock]' : '')">
                    </option>
                </select>
                <div class="pos-stepper">
                    <button type="button" @click="decrementLine(item)">&minus;</button>
                    <span x-text="item.entered_qty || item.qty"></span>
                    <button type="button" @click="incrementLine(item)">+</button>
                </div>
                <div class="pos-flex-8">
                    <button type="button" @click="openStockModal(item)" class="pos-remove" style="color:#0284C7; font-weight:700; display:inline-flex; align-items:center; gap:3px;" title="Check stock across all locations">
                        <svg style="width:12px; height:12px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                        <span>Check stock</span>
                    </button>
                    <button type="button" @click="removeLine(item)" class="pos-remove">Remove</button>
                </div>
            </div>
            <template x-if="getLineDiscount(item) > 0">
                <div style="grid-column:1/-1; display:flex; justify-content:space-between; align-items:center; font-size:11px; font-weight:700; color:#059669; padding-top:2px;">
                    <span>Promotion discount</span>
                    <span class="pos-mono" x-text="'-OMR ' + getLineDiscount(item).toFixed(3)"></span>
                </div>
            </template>
            <template x-if="item.is_stock_item !== false && (item.stock || 0) === 0 && (item.other_stock || 0) > 0">
                <div style="grid-column:1/-1; display:flex; align-items:center; gap:6px; margin-top:2px;">
                    <button type="button" @click="openStockModal(item)" class="pos-other-pill" title="Click to check locations (F6)">
                        <span x-text="'Not in this shop - ' + (item.other_stock_formatted || item.other_stock) + (item.other_stock_warehouse ? ' in ' + item.other_stock_warehouse : '')"></span>
                        <span class="pos-badge-warn">Transfer needed</span>
                    </button>
                </div>
            </template>
            <template x-if="getLineError(item)">
                <div style="grid-column:1/-1; font-size:11px; font-weight:700; color:#BE123C; margin-top:2px; display:flex; align-items:center; gap:4px;">
                    <svg style="width:13px; height:13px; flex-shrink:0;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span x-text="getLineError(item)"></span>
                </div>
            </template>
        </div>
    </template>
    <template x-for="fl in freeLines" :key="'free-' + fl.product_id">
        <div class="pos-line" style="background:#ECFDF5; border-color:#A7F3D0;">
            <div class="min-w-0">
                <div class="pos-line-name" style="color:#065F46;">
                    <span style="overflow:hidden;text-overflow:ellipsis;" x-text="fl.product_name"></span>
                    <span class="pos-pill" style="background:#D1FAE5; color:#047857; border-color:#6EE7B7;">FREE</span>
                </div>
                <div class="pos-line-meta" style="color:#047857;">
                    <span>Complimentary promotion item</span> &bull; <span x-text="'Qty: ' + fl.quantity"></span>
                </div>
            </div>
            <div class="pos-line-total" style="color:#047857;" x-text="'OMR 0.000'"></div>
        </div>
    </template>
</div>

<div class="pos-totals">
    <div class="pos-row">
        <span style="font-weight:700;">Subtotal (excl. VAT)</span>
        <b style="font-weight:800;" x-text="'OMR ' + subtotal.toFixed(3)">OMR 0.000</b>
    </div>
    <template x-if="promoDiscountTotal > 0">
        <div class="pos-row" style="color:#059669; font-weight:700;">
            <span>Promotion savings</span>
            <b style="color:#059669;" x-text="'-OMR ' + promoDiscountTotal.toFixed(3)"></b>
        </div>
    </template>
    <template x-if="appliedPromotions.length > 0">
        <div style="display:flex; flex-wrap:wrap; gap:4px; margin:4px 0 6px;">
            <template x-for="ap in appliedPromotions" :key="ap.promotion_id">
                <span class="pos-pill" style="background:#ECFDF5; color:#065F46; font-size:10px; border-color:#A7F3D0;" x-text="ap.name + (ap.free_summary ? ' • ' + ap.free_summary : '')"></span>
            </template>
        </div>
    </template>
    <div class="pos-row">
        <span style="font-weight:700;">VAT</span>
        <b style="font-weight:800;" x-text="'OMR ' + totalVat.toFixed(3)">OMR 0.000</b>
    </div>
    <div class="pos-grand">
        <span style="font-size:13px; font-weight:800; color:var(--pos-ink);">Grand Total</span>
        <b style="font-size:24px; font-weight:800; color:#059669;" x-text="'OMR ' + grandTotal.toFixed(3)">OMR 0.000</b>
    </div>
    <button type="button" @click="openPaymentModal()" :disabled="!canProceedToPayment" class="pos-pay" style="background:#059669; border-color:#047857;" title="Proceed to Payment (F4)">
        <svg style="width:18px;height:18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
        <span>Proceed to Payment</span>
        <span class="pos-kbd">F4</span>
    </button>
    <div class="pos-hint" x-text=" hasInvalidCanQty ? 'Please enter a valid quantity for all items' : (hasExceededStock ? 'Some items exceed available stock' : '') "></div>
</div>
</aside>
</div>

<!-- Quick Add Customer Modal -->
<template x-teleport="body">
<div x-show="showNewCustomerModal" x-cloak class="pos-overlay" style="display:none; z-index:9999;">
    <div class="pos-modal" style="max-width:400px; padding:20px;">
        <div class="pos-modal-head" style="margin-bottom:12px;">
            <div>
                <h3 style="font-size:15px; font-weight:800; color:#0F172A;">+ New Grocery Customer</h3>
                <p style="font-size:11px; color:#64748B;">Quick register walk-in customer for receipt & history</p>
            </div>
            <button type="button" @click="showNewCustomerModal = false" class="pos-scan-clear pos-static" title="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <template x-if="newCustomerError">
            <div style="font-size:11.5px; font-weight:700; color:#BE123C; background:#FFE4E6; border:1px solid #FECDD3; padding:8px 12px; border-radius:8px; margin-bottom:12px;" x-text="newCustomerError"></div>
        </template>
        <div class="pos-col-12">
            <div>
                <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:4px;">Full Name *</label>
                <input type="text" x-model="newCustomerForm.name" @input="delete newCustomerFieldErrors.customer_name; newCustomerError = null" @keydown.enter.prevent="submitQuickCustomer()" placeholder="Customer Name" class="pos-input" :class="newCustomerFieldErrors.customer_name ? 'is-bad' : ''" style="width:100%; height:36px; padding:0 10px; font-size:12.5px; border-radius:8px;">
                <p x-show="newCustomerFieldErrors.customer_name" class="pos-err-msg" x-text="newCustomerFieldErrors.customer_name"></p>
            </div>
            <div>
                <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:4px;">Phone Number (Optional)</label>
                <input type="text" x-model="newCustomerForm.phone" @input="delete newCustomerFieldErrors.phone; newCustomerError = null" @keydown.enter.prevent="submitQuickCustomer()" placeholder="+968 9123 4567" class="pos-input" :class="newCustomerFieldErrors.phone ? 'is-bad' : ''" style="width:100%; height:36px; padding:0 10px; font-size:12.5px; border-radius:8px;">
                <p x-show="newCustomerFieldErrors.phone" class="pos-err-msg" x-text="newCustomerFieldErrors.phone"></p>
            </div>
        </div>
        <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:20px;">
            <button type="button" @click="showNewCustomerModal = false" class="pos-btn" style="height:34px; padding:0 14px; font-size:12px; font-weight:600; border-radius:8px; border:1px solid #CBD5E1; background:#fff; color:#475569;">Cancel</button>
            <button type="button" @click="submitQuickCustomer()" :disabled="newCustomerSubmitting" class="pos-btn" style="height:34px; padding:0 16px; font-size:12px; font-weight:700; border-radius:8px; background:#059669; color:#fff; border:none;">
                <span x-text="newCustomerSubmitting ? 'Saving...' : 'Create & Select'"></span>
            </button>
        </div>
    </div>
</div>
</template>

<!-- Payment Modal -->
<template x-teleport="body">
<div x-show="showPaymentModal" x-cloak class="pos-overlay" style="display:none; z-index:9999;">
    <div class="pos-modal" style="max-width:500px;">
        <div class="pos-modal-head">
            <div>
                <h3 style="font-size:15px;font-weight:800;color:#0F172A;">Checkout & Payment</h3>
                <p style="font-size:11px;color:#64748B;margin-top:2px;">Total payable <strong class="pos-mono" style="color:#0F172A;" x-text="'OMR ' + grandTotal.toFixed(3)"></strong></p>
            </div>
            <button type="button" @click="showPaymentModal = false" class="pos-scan-clear pos-static" title="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="pos-modal-body">
            <div x-show="checkoutError" class="pos-alert pos-alert-bad" x-text="checkoutError"></div>

            <!-- Optional B2B Buyer Tax Invoice Details -->
            <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:12px; padding:12px;">
                <div style="font-size:11px; font-weight:800; color:#334155; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
                    <svg style="width:14px; height:14px; color:#059669;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>B2B Buyer Tax Invoice Details (Optional)</span>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div>
                        <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:4px;">Buyer Name / Company</label>
                        <input type="text" x-model="buyerName" placeholder="e.g. Al Barakah Restaurant LLC" style="width:100%; height:36px; padding:0 10px; font-size:12px; border:1px solid #CBD5E1; border-radius:8px; background:#fff;">
                    </div>
                    <div>
                        <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:4px;">Buyer VAT Number</label>
                        <input type="text" x-model="buyerVatNo" placeholder="e.g. OM1234567890" style="width:100%; height:36px; padding:0 10px; font-size:12px; border:1px solid #CBD5E1; border-radius:8px; background:#fff;">
                    </div>
                </div>
            </div>

            <div class="pos-method">
                <button type="button" @click="setPaymentMethod('CASH')" :class="paymentMethod === 'CASH' ? 'is-active' : ''">Cash</button>
                <button type="button" @click="setPaymentMethod('CARD')" :class="paymentMethod === 'CARD' ? 'is-active' : ''">Card</button>
                <button type="button" @click="setPaymentMethod('SPLIT')" :class="paymentMethod === 'SPLIT' ? 'is-active' : ''">Split</button>
            </div>
            <div x-show="paymentMethod === 'CASH'" style="display:flex;flex-direction:column;gap:12px;">
                <div>
                    <label class="pos-label">Cash Tendered (OMR) *</label>
                    <input type="number" step="0.001" min="0" x-model.number="cashTendered" @input="delete paymentFieldErrors['payment.cash_amount']" class="pos-input pos-mono" :class="cashPaymentError ? 'is-bad' : ''" style="height:46px;font-size:16px;font-weight:800;">
                    <p x-show="cashPaymentError" class="pos-err-msg" x-text="cashPaymentError"></p>
                </div>
                <div class="pos-box">
                    <span class="pos-muted-600">Change due</span>
                    <strong class="pos-mono" style="font-size:16px;" :style="changeDue >= -0.0005 ? 'color:#047857;' : 'color:#BE123C;'" x-text="'OMR ' + Math.max(0, changeDue).toFixed(3)"></strong>
                </div>
            </div>
            <div x-show="paymentMethod === 'CARD'" style="display:flex;flex-direction:column;gap:12px;">
                <div class="pos-box">
                    <span class="pos-muted-600">Amount to charge</span>
                    <strong class="pos-mono" style="font-size:16px;color:#0F172A;" x-text="'OMR ' + grandTotal.toFixed(3)"></strong>
                </div>
                <div>
                    <label class="pos-label">Card Approval Reference</label>
                    <input type="text" x-model="cardRefInput" @input="delete paymentFieldErrors['payment.card_reference']" placeholder="e.g. TXN-109283" class="pos-input pos-mono" :class="cardRefError ? 'is-bad' : ''">
                    <p x-show="cardRefError" class="pos-err-msg" x-text="cardRefError"></p>
                </div>
            </div>
            <div x-show="paymentMethod === 'SPLIT'" style="display:flex;flex-direction:column;gap:12px;">
                <div class="pos-form-grid">
                    <div>
                        <label class="pos-label">Cash (OMR) *</label>
                        <input type="number" step="0.001" min="0" x-model.number="cashTendered" @input="delete paymentFieldErrors['payment.cash_amount']" class="pos-input pos-mono" :class="(splitCashError || splitTotalError) ? 'is-bad' : ''" style="font-weight:800;">
                        <p x-show="splitCashError" class="pos-err-msg" x-text="splitCashError"></p>
                    </div>
                    <div>
                        <label class="pos-label">Card (OMR) *</label>
                        <input type="number" step="0.001" min="0" x-model.number="cardTendered" @input="delete paymentFieldErrors['payment.card_amount']" class="pos-input pos-mono" :class="(splitCardError || splitTotalError) ? 'is-bad' : ''" style="font-weight:800;">
                        <p x-show="splitCardError" class="pos-err-msg" x-text="splitCardError"></p>
                    </div>
                </div>
                <p x-show="splitTotalError" class="pos-err-msg" style="margin-top:-4px;" x-text="splitTotalError"></p>
                <div>
                    <label class="pos-label">Card Approval Reference</label>
                    <input type="text" x-model="cardRefInput" @input="delete paymentFieldErrors['payment.card_reference']" placeholder="e.g. TXN-109283" class="pos-input pos-mono" :class="cardRefError ? 'is-bad' : ''">
                    <p x-show="cardRefError" class="pos-err-msg" x-text="cardRefError"></p>
                </div>
                <div class="pos-box">
                    <span class="pos-muted-600">Split total paid</span>
                    <strong class="pos-mono" style="font-size:15px;" :style="!splitTotalError ? 'color:#047857;' : 'color:#BE123C;'" x-text="'OMR ' + (Number(cashTendered || 0) + Number(cardTendered || 0)).toFixed(3)"></strong>
                </div>
            </div>
        </div>
        <div class="pos-modal-foot" style="flex-shrink:0; padding:16px 22px; border-top:1px solid #E2E8F0; background:#ffffff; display:flex; justify-content:flex-end; align-items:center; gap:12px; border-radius:0 0 18px 18px;">
            <button type="button" @click="showPaymentModal = false" class="pos-btn" style="height:42px; padding:0 22px; border-radius:12px; font-size:13px; font-weight:700; cursor:pointer; border:1px solid #CBD5E1; background:#ffffff; color:#334155;"> Cancel </button>
            <button type="button" @click="executeCheckout()" :disabled="!isTenderValid || isSubmittingCheckout" class="pos-btn pos-btn-success" style="height:42px; padding:0 24px; border-radius:12px; font-size:13px; font-weight:700; cursor:pointer; border:1px solid #059669; background-color:#059669; color:#ffffff; display:inline-flex; align-items:center; gap:8px; box-shadow:0 2px 8px rgba(5,150,105,0.35);" :style="(!isTenderValid || isSubmittingCheckout) ? 'opacity:0.45; cursor:not-allowed;' : 'opacity:1; cursor:pointer;'">
                <span x-text="isSubmittingCheckout ? 'Finalizing sale...' : 'Confirm & Complete Sale'"></span>
            </button>
        </div>
    </div>
</div>
</template>

<!-- Multi-Location Stock Modal (F6) -->
<template x-teleport="body">
<div x-show="showStockModal" x-cloak class="pos-overlay" style="display:none; z-index:9999;">
    <div class="pos-modal" style="max-width:760px; max-height:85vh; display:flex; flex-direction:column;">
        <div class="pos-modal-head" style="flex-shrink:0;">
            <div>
                <h3 style="font-size:15px; font-weight:800; color:#0F172A; display:flex; align-items:center; gap:8px;">
                    <span>Stock Availability Across Locations</span>
                    <span class="pos-kbd" style="font-size:10px; padding:2px 6px;">F6</span>
                </h3>
                <p style="font-size:11px; color:#64748B; margin-top:2px;">Real-time stock across central warehouses and branches.</p>
            </div>
            <button type="button" @click="showStockModal = false" class="pos-scan-clear pos-static" title="Close (Esc)">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="pos-modal-body" style="flex:1; overflow-y:auto; padding:16px 20px; display:flex; flex-direction:column; gap:14px;">
            <div style="flex-shrink:0;">
                <label class="pos-label">Search Product (Name, SKU, or Barcode)</label>
                <div class="pos-scan pos-stock-modal-scan">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" x-ref="stockSearchInput" x-model="stockSearchQuery" @input="onStockSearchInput()" placeholder="Search grocery product by name, SKU or barcode (auto-search)..." class="pos-input">
                    <button type="button" x-show="stockSearchQuery" @click="stockSearchQuery = ''; stockModalProduct = null; stockLocations = []; onStockSearchInput()" class="pos-scan-clear" title="Clear">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <template x-if="stockFilteredProducts.length > 0 && (!stockModalProduct || stockModalProduct.name !== stockSearchQuery)">
                    <div class="pos-stock-results">
                        <template x-for="p in stockFilteredProducts" :key="p.id">
                            <button type="button" @click="selectStockProduct(p)" class="pos-stock-result">
                                <div class="pos-stock-result-info">
                                    <div class="pos-stock-result-name" x-text="p.name"></div>
                                    <div class="pos-stock-result-meta" x-text="p.sku + (p.barcode ? ' • ' + p.barcode : '')"></div>
                                </div>
                                <span class="pos-stock-result-badge" x-text="'Stock: ' + (p.stock || 0)"></span>
                            </button>
                        </template>
                    </div>
                </template>
                <template x-if="stockFilteredProducts.length === 0 && stockSearchQuery.trim().length > 0">
                    <div class="pos-stock-results">
                        <div style="padding:14px; text-align:center; font-size:12px; color:#94A3B8;">No matching grocery products found.</div>
                    </div>
                </template>
            </div>

            <template x-if="stockModalProduct">
                <div style="flex-shrink:0; padding:12px 14px; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:14px; display:flex; align-items:center; justify-content:space-between; gap:12px;">
                    <div>
                        <div class="pos-flex-6">
                            <span class="pos-sku" x-text="stockModalProduct.sku"></span>
                            <span class="pos-uom" x-text="stockModalProduct.uom_code"></span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Grocery</span>
                        </div>
                        <div style="font-size:14px; font-weight:800; color:#0F172A; margin-top:2px;" x-text="stockModalProduct.name"></div>
                    </div>
                    <button type="button" @click="fetchStockAvailability(stockModalProduct.id, true)" :disabled="stockLoading" class="pos-btn" style="height:34px; padding:0 12px; font-size:12px; font-weight:700; border:1px solid #CBD5E1; border-radius:10px; background:#fff; color:#334155; display:inline-flex; align-items:center; gap:6px; cursor:pointer;" title="Refresh stock from server">
                        <svg class="w-3.5 h-3.5" :class="stockLoading ? 'pos-spin' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>Refresh</span>
                    </button>
                </div>
            </template>

            <div x-show="stockLoading" class="pos-spin-wrap">
                <svg class="pos-spin" style="width:24px;height:24px;color:#059669;" fill="none" viewBox="0 0 24 24"><circle style="opacity:.25;" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path style="opacity:.85;" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                <span>Loading location stock...</span>
            </div>

            <div x-show="stockError" class="pos-alert pos-alert-bad" x-text="stockError"></div>

            <template x-if="!stockLoading && !stockError && stockModalProduct && stockLocations.length > 0">
                <div style="display:flex; flex-direction:column; gap:14px; flex-shrink:0;">
                    <template x-if="isStockEmpty">
                        <div class="pos-empty-grid" style="padding:24px; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:12px;"> No stock in any location </div>
                    </template>
                    <div x-show="stockWarehouseRows.length > 0">
                        <h4 style="font-size:12px; font-weight:800; color:#334155; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:6px; display:flex; align-items:center; gap:6px;">
                            <svg style="width:14px; height:14px; color:#64748B;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            <span>Warehouses</span>
                        </h4>
                        <div style="border:1px solid #E2E8F0; border-radius:12px; overflow:hidden;">
                            <table style="width:100%; border-collapse:collapse; font-size:12px; text-align:left;">
                                <thead style="background:#F8FAFC; border-bottom:1px solid #E2E8F0; color:#64748B; font-weight:700;">
                                    <tr>
                                        <th style="padding:8px 12px;">Location</th>
                                        <th class="pos-td-r">On hand</th>
                                        <th class="pos-td-r">Reserved</th>
                                        <th class="pos-td-r">Available</th>
                                        <th style="padding:8px 12px; text-align:center;">Nearest expiry</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="row in stockWarehouseRows" :key="row.warehouse_id">
                                        <tr :style="isOwnBranchRow(row) ? 'background:#F0FDF4; font-weight:600;' : (!row.sellable ? 'opacity:0.65; background:#FAFAFA;' : '')">
                                            <td class="pos-td-b">
                                                <div class="pos-flex-6">
                                                    <span style="font-weight:700; color:#0F172A;" x-text="row.warehouse_name"></span>
                                                    <span class="pos-mono" style="font-size:10px; color:#64748B;" x-text="'(' + row.warehouse_code + ')'"></span>
                                                    <template x-if="isOwnBranchRow(row)"><span style="font-size:9.5px; font-weight:800; text-transform:uppercase; padding:1px 5px; border-radius:4px; background:#DCFCE7; color:#15803D;">Own Branch</span></template>
                                                    <template x-if="!row.sellable"><span style="font-size:9.5px; font-weight:800; text-transform:uppercase; padding:1px 5px; border-radius:4px; background:#F1F5F9; color:#64748B; border:1px solid #CBD5E1;">Not sellable</span></template>
                                                </div>
                                                <div style="font-size:10.5px; color:#94A3B8;" x-text="row.branch_name || ''"></div>
                                            </td>
                                            <td class="pos-mono pos-td-r-b" x-text="Math.round(Number(row.on_hand)).toLocaleString(undefined,{maximumFractionDigits:0})"></td>
                                            <td class="pos-mono" style="padding:8px 12px; text-align:right; color:#D97706; border-bottom:1px solid #F1F5F9;" x-text="Math.round(Number(row.reserved)).toLocaleString(undefined,{maximumFractionDigits:0})"></td>
                                            <td class="pos-mono" style="padding:8px 12px; text-align:right; font-weight:700; border-bottom:1px solid #F1F5F9;" :style="row.sellable && Number(row.available) > 0 ? 'color:#047857;' : 'color:#64748B;'" x-text="Math.round(Number(row.available)).toLocaleString(undefined,{maximumFractionDigits:0})"></td>
                                            <td class="pos-mono pos-td-c-b" :style="row.nearest_expiry ? 'color:#B91C1C;' : 'color:#94A3B8;'" x-text="formatExpiry(row.nearest_expiry)"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div x-show="stockRetailRows.length > 0">
                        <h4 style="font-size:12px; font-weight:800; color:#334155; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:6px; display:flex; align-items:center; gap:6px;">
                            <svg style="width:14px; height:14px; color:#64748B;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                            <span>Grocery shops</span>
                        </h4>
                        <div style="border:1px solid #E2E8F0; border-radius:12px; overflow:hidden;">
                            <table style="width:100%; border-collapse:collapse; font-size:12px; text-align:left;">
                                <thead style="background:#F8FAFC; border-bottom:1px solid #E2E8F0; color:#64748B; font-weight:700;">
                                    <tr>
                                        <th style="padding:8px 12px;">Location</th>
                                        <th class="pos-td-r">On hand</th>
                                        <th class="pos-td-r">Reserved</th>
                                        <th class="pos-td-r">Available</th>
                                        <th style="padding:8px 12px; text-align:center;">Nearest expiry</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="row in stockRetailRows" :key="row.warehouse_id">
                                        <tr :style="isOwnBranchRow(row) ? 'background:#F0FDF4; font-weight:600;' : (!row.sellable ? 'opacity:0.65; background:#FAFAFA;' : '')">
                                            <td class="pos-td-b">
                                                <div class="pos-flex-6">
                                                    <span style="font-weight:700; color:#0F172A;" x-text="row.warehouse_name"></span>
                                                    <span class="pos-mono" style="font-size:10px; color:#64748B;" x-text="'(' + row.warehouse_code + ')'"></span>
                                                    <template x-if="isOwnBranchRow(row)"><span style="font-size:9.5px; font-weight:800; text-transform:uppercase; padding:1px 5px; border-radius:4px; background:#DCFCE7; color:#15803D;">Own Branch</span></template>
                                                    <template x-if="!row.sellable"><span style="font-size:9.5px; font-weight:800; text-transform:uppercase; padding:1px 5px; border-radius:4px; background:#F1F5F9; color:#64748B; border:1px solid #CBD5E1;">Not sellable</span></template>
                                                </div>
                                                <div style="font-size:10.5px; color:#94A3B8;" x-text="row.branch_name || ''"></div>
                                            </td>
                                            <td class="pos-mono pos-td-r-b" x-text="Math.round(Number(row.on_hand)).toLocaleString(undefined,{maximumFractionDigits:0})"></td>
                                            <td class="pos-mono" style="padding:8px 12px; text-align:right; color:#D97706; border-bottom:1px solid #F1F5F9;" x-text="Math.round(Number(row.reserved)).toLocaleString(undefined,{maximumFractionDigits:0})"></td>
                                            <td class="pos-mono" style="padding:8px 12px; text-align:right; font-weight:700; border-bottom:1px solid #F1F5F9;" :style="row.sellable && Number(row.available) > 0 ? 'color:#047857;' : 'color:#64748B;'" x-text="Math.round(Number(row.available)).toLocaleString(undefined,{maximumFractionDigits:0})"></td>
                                            <td class="pos-mono pos-td-c-b" :style="row.nearest_expiry ? 'color:#B91C1C;' : 'color:#94A3B8;'" x-text="formatExpiry(row.nearest_expiry)"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div style="padding:12px 16px; background:#F8FAFC; border:1.5px solid #E2E8F0; border-radius:12px; display:flex; justify-content:space-between; align-items:center;">
                        <div>
                            <span style="font-size:12.5px; font-weight:800; color:#1E293B;">Total Sellable Stock</span>
                            <span style="font-size:11px; color:#64748B; margin-left:6px;">(Excludes bonded / suspended stock)</span>
                        </div>
                        <span class="pos-mono" style="font-size:16px; font-weight:800; color:#047857;" x-text="Math.round(stockTotalsRow ? Number(stockTotalsRow.sellable_available) : 0).toLocaleString(undefined,{maximumFractionDigits:0})"></span>
                    </div>
                </div>
            </template>
        </div>
        <div class="pos-modal-foot" style="flex-shrink:0; padding:12px 20px; border-top:1px solid #E2E8F0; background:#fff; display:flex; justify-content:flex-end; border-radius:0 0 18px 18px;">
            <button type="button" @click="showStockModal = false" class="pos-btn" style="height:38px; padding:0 20px; border-radius:10px; font-size:12.5px; font-weight:700; border:1px solid #CBD5E1; background:#fff; color:#334155;"> Close (Esc) </button>
        </div>
    </div>
</div>
</template>

</div>
<script src="{{ asset('js/pos-terminal.js') }}?v={{ file_exists(public_path('js/pos-terminal.js')) ? filemtime(public_path('js/pos-terminal.js')) : time() }}"></script>
</x-app-layout>