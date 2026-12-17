<div class="h-full shrink-0 z-40">
    @php
        $user = auth()->user();
        $nearExpiryBadgeCount = 0;
        $newOnlineOrdersBadgeCount = 0;
        $isEcommerceEnabled = (bool) config('ecommerce.enabled', false);
        try {
            if ($user && $user->hasPermission('Promotions & Expiry Management', 'VIEW')) {
                $nearExpiryBadgeCount = app(\App\Services\ExpiryService::class)->badgeCount();
            }
        } catch (\Throwable $e) {
            // Defensive fallback
        }
        try {
            if ($isEcommerceEnabled && $user && $user->hasPermission('Harbor, Grocery & E-Commerce', 'VIEW')) {
                $newOnlineOrdersBadgeCount = \Illuminate\Support\Facades\Cache::remember('rmsc_new_online_orders_count', 30, function () {
                    return \App\Models\OnlineOrder::where('status', 'NEW')->count();
                });
            }
        } catch (\Throwable $e) {
            // Defensive fallback
        }

        $groups = [
            [
                'title' => 'Overview',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'dashboard', 'label' => 'Dashboard', 'module' => null, 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                ],
            ],
            [
                'title' => 'Overview',
                'suite' => 'accounts',
                'items' => [
                    ['route' => 'finance.dashboard', 'match' => ['finance.dashboard'], 'label' => 'Dashboard', 'module' => 'Finance — Core Accounting', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                ],
            ],
            [
                'title' => 'Branch & Sales Operations',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'shifts.index', 'match' => ['shifts.*'], 'label' => 'Cashier Shifts & Floats', 'module' => 'Branch & Shift Operations', 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['route' => 'system.branches', 'match' => ['system.branches*'], 'label' => 'Branches & Facilities', 'module' => 'Branch & Shift Operations', 'icon' => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z M15 11a3 3 0 11-6 0 3 3 0 016 0z'],
                ],
            ],
            [
                'title' => 'Retail Sales',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'pos.terminal', 'match' => ['pos.terminal*', 'pos.receipt*'], 'label' => 'Retail POS Billing', 'module' => 'Retail & Wholesale Sales', 'icon' => 'M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
                    ['route' => 'pos.sales', 'match' => ['pos.sales*'], 'label' => 'POS Sales & Voids', 'module' => 'Retail & Wholesale Sales', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
                    ['route' => 'system.counters', 'match' => ['system.counters*'], 'label' => 'POS Counters', 'module' => 'Branch & Shift Operations', 'icon' => 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
                    ['route' => 'permits.index', 'match' => ['permits.*'], 'label' => 'Oman Permits', 'module' => 'Retail & Wholesale Sales', 'icon' => 'M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2'],
                ],
            ],
            [
                'title' => 'Grocery Sales',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'grocery.terminal', 'match' => ['grocery.terminal*', 'grocery.receipt*'], 'label' => 'Grocery POS Billing', 'module' => ['Harbor, Grocery & E-Commerce', 'Retail & Wholesale Sales'], 'icon' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z'],
                    ['route' => 'grocery.sales.index', 'match' => ['grocery.sales*'], 'label' => 'Grocery Sales & Invoices', 'module' => ['Harbor, Grocery & E-Commerce', 'Retail & Wholesale Sales'], 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ],
            ],
            [
                'title' => 'Wholesale Sales',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'wholesale.quotations.index', 'match' => ['wholesale.quotations.*'], 'label' => 'Wholesale Quotations', 'module' => 'Retail & Wholesale Sales', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                    ['route' => 'wholesale.orders.index', 'match' => ['wholesale.orders.*'], 'label' => 'Sales Orders', 'module' => 'Retail & Wholesale Sales', 'icon' => 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z'],
                    ['route' => 'wholesale.delivery-notes.index', 'match' => ['wholesale.delivery-notes.*'], 'label' => 'Delivery Notes', 'module' => 'Retail & Wholesale Sales', 'icon' => 'M8 4H6a2 2 0 00-2 2v12a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-2m-4-1v8m0 0l3-3m-3 3L9 8'],
                    ['route' => 'wholesale.invoices.index', 'match' => ['wholesale.invoices.*'], 'label' => 'Sales Invoices', 'module' => 'Retail & Wholesale Sales', 'icon' => 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
                    ['route' => 'wholesale.credit.index', 'match' => ['wholesale.credit.*'], 'label' => 'Customer Credit', 'module' => 'Retail & Wholesale Sales', 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
                ],
            ],
            [
                'title' => 'Promotions & Expiry',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'promotions.index', 'match' => ['promotions.*'], 'label' => 'Promotions', 'module' => 'Promotions & Expiry Management', 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
                    ['route' => 'expiry.index', 'match' => ['expiry.*'], 'label' => 'Near-Expiry Alerts', 'module' => 'Promotions & Expiry Management', 'badge' => $nearExpiryBadgeCount, 'icon' => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'],
                ],
            ],
            ...( $isEcommerceEnabled ? [[
                'title' => 'Online Orders',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'ecommerce.orders.index', 'match' => ['ecommerce.orders.*'], 'label' => 'Online Orders', 'module' => 'Harbor, Grocery & E-Commerce', 'badge' => $newOnlineOrdersBadgeCount, 'icon' => 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z'],
                    ['route' => 'ecommerce.api-keys.index', 'match' => ['ecommerce.api-keys.*'], 'label' => 'API Keys & Webhooks', 'module' => 'Harbor, Grocery & E-Commerce', 'icon' => 'M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z'],
                ],
            ]] : [] ),
            [
                'title' => 'Catalog & Partners',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'master-data.products', 'label' => 'Products & Pricing', 'module' => 'Master Data', 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                    ['route' => 'master-data.suppliers', 'label' => 'Suppliers', 'module' => 'Master Data', 'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
                    ['route' => 'master-data.customers', 'label' => 'Customers & Accounts', 'module' => 'Master Data', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z'],
                    ['route' => 'master-data.payment-terms', 'label' => 'Payment Terms', 'module' => 'Master Data', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                    ['route' => 'master-data.price-master', 'label' => 'Price Master', 'module' => 'Master Data', 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
                    ['route' => 'master-data.uom', 'label' => 'Units of Measure (UOM)', 'module' => 'Master Data', 'icon' => 'M3 6l3 18h12l3-18H3z'],
                    ['route' => 'master-data.tax-rates', 'label' => 'Tax & VAT Setup', 'module' => 'Master Data', 'icon' => 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l5-3 5 3z'],
                    ['route' => 'master-data.lookups', 'label' => 'Lookup Masters', 'module' => 'Master Data', 'icon' => 'M4 6h16M4 10h16M4 14h16M4 18h16'],
                    ['route' => 'master-data.category-channels', 'label' => 'Category Channels', 'module' => 'Master Data', 'icon' => 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10'],
                ],
            ],
            [
                'title' => 'Procurement',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'purchase-import.purchase-orders', 'label' => 'Purchase Orders', 'module' => 'Purchase & Import', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                    ['route' => 'purchase-import.shipments', 'label' => 'Shipments & Bayan', 'module' => 'Purchase & Import', 'icon' => 'M8 4H6a2 2 0 00-2 2v12a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-2m-4-1v8m0 0l3-3m-3 3L9 8'],
                    ['route' => 'purchase-import.grns', 'label' => 'Goods Receipt Notes', 'module' => 'Purchase & Import', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
                    ['route' => 'purchase-import.duty-assessments', 'label' => 'Duty & Landed Costs', 'module' => 'Purchase & Import', 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
                ],
            ],
            [
                'title' => 'Inventory',
                'suite' => 'sales',
                'items' => [
                    ['route' => 'warehouse-inventory.stock', 'label' => 'Stock On Hand', 'module' => 'Warehouse & Inventory', 'icon' => 'M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4'],
                    ['route' => 'warehouse-inventory.ledger', 'label' => 'Stock Ledger', 'module' => 'Warehouse & Inventory', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'],
                    ['route' => 'warehouse-inventory.batches', 'label' => 'Batches & Expiry', 'module' => 'Warehouse & Inventory', 'icon' => 'M7 7h10M7 12h10m-5 5h5'],
                    ['route' => 'warehouse-inventory.duty-conversions', 'label' => 'Duty-Paid Conversions', 'module' => 'Warehouse & Inventory', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                    ['route' => 'warehouse-inventory.transfers', 'label' => 'Stock Transfers', 'module' => 'Warehouse & Inventory', 'icon' => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4'],
                    ['route' => 'warehouse-inventory.adjustments', 'label' => 'Physical Adjustments', 'module' => 'Warehouse & Inventory', 'icon' => 'M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4'],
                ],
            ],
            [
                'title' => 'General Ledger',
                'suite' => 'accounts',
                'items' => [
                    ['route' => 'finance.chart-of-accounts', 'match' => ['finance.chart-of-accounts*'], 'label' => 'Chart of Accounts', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
                    ['route' => 'finance.journal-entries', 'match' => ['finance.journal-entries*'], 'label' => 'Journal Entries', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                    ['route' => 'finance.standard-journal-vouchers', 'match' => ['finance.standard-journal-vouchers*'], 'label' => 'Standard Journal Vouchers', 'module' => 'Finance — Core Accounting', 'icon' => 'M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2'],
                    ['route' => 'finance.vouchers', 'match' => ['finance.vouchers*'], 'label' => 'Payment Vouchers', 'module' => 'Finance — Core Accounting', 'icon' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2z'],
                    ['route' => 'finance.cheques', 'match' => ['finance.cheques*'], 'label' => 'Cheque Register', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 12h6m-6 4h6m-7-8h8a2 2 0 012 2v8a2 2 0 01-2 2H8a2 2 0 01-2-2V8a2 2 0 012-2z'],
                    ['route' => 'finance.cheque-templates', 'match' => ['finance.cheque-templates*'], 'label' => 'Cheque Templates', 'module' => 'Finance — Core Accounting', 'icon' => 'M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z'],
                    ['route' => 'finance.bank-reconciliation', 'match' => ['finance.bank-reconciliation*'], 'label' => 'Bank Reconciliation', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2m-6 9l2 2 4-4'],
                    ['route' => 'finance.general-ledger', 'match' => ['finance.general-ledger*'], 'label' => 'General Ledger', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                    ['route' => 'finance.reports.cash-bank-book', 'match' => ['finance.reports.cash-bank-book*'], 'label' => 'Cash & Bank Book', 'module' => 'Finance — Core Accounting', 'icon' => 'M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
                    ['route' => 'finance.reports.day-book', 'match' => ['finance.reports.day-book*'], 'label' => 'Day Book', 'module' => 'Finance — Core Accounting', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                    ['route' => 'finance.reports.acc-vouchers', 'match' => ['finance.reports.acc-vouchers*'], 'label' => 'ACC Vouchers', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                    ['route' => 'finance.reports.trial-balance', 'match' => ['finance.reports.trial-balance*'], 'label' => 'Trial Balance', 'module' => 'Finance — Core Accounting', 'icon' => 'M3 6h18M3 12h18M3 18h18'],
                    ['route' => 'finance.reports.gl-enquiry', 'match' => ['finance.reports.gl-enquiry*'], 'label' => 'GL Enquiry', 'module' => 'Finance — Core Accounting', 'icon' => 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z'],
                    ['route' => 'finance.reports.profit-loss', 'match' => ['finance.reports.profit-loss*'], 'label' => 'Profit & Loss', 'module' => 'Finance — Core Accounting', 'icon' => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6'],
                    ['route' => 'finance.reports.balance-sheet', 'match' => ['finance.reports.balance-sheet*'], 'label' => 'Balance Sheet', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                    ['route' => 'finance.reports.control-account-summary', 'match' => ['finance.reports.control-account-summary*'], 'label' => 'Control Account Summary', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                ],
            ],
            [
                'title' => 'Receivables (AR)',
                'suite' => 'accounts',
                'items' => [
                    ['route' => 'finance.customer-ledger', 'match' => ['finance.customer-ledger*'], 'label' => 'Customer Ledger', 'module' => 'Finance — Core Accounting', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
                    ['route' => 'finance.ar-ageing', 'match' => ['finance.ar-ageing*'], 'label' => 'AR Ageing', 'module' => 'Finance — Core Accounting', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['route' => 'finance.payment-receipts', 'match' => ['finance.payment-receipts*'], 'label' => 'Payment Receipts', 'module' => 'Finance — Core Accounting', 'icon' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z'],
                    ['route' => 'finance.credit-notes', 'match' => ['finance.credit-notes*'], 'label' => 'Credit Notes', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z'],
                ],
            ],
            [
                'title' => 'Payables (AP)',
                'suite' => 'accounts',
                'items' => [
                    ['route' => 'finance.supplier-bills', 'match' => ['finance.supplier-bills*'], 'label' => 'Supplier Bills', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                    ['route' => 'finance.supplier-ledger', 'match' => ['finance.supplier-ledger*'], 'label' => 'Supplier Ledger', 'module' => 'Finance — Core Accounting', 'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'],
                    ['route' => 'finance.ap-ageing', 'match' => ['finance.ap-ageing*'], 'label' => 'AP Ageing', 'module' => 'Finance — Core Accounting', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['route' => 'finance.debit-notes', 'match' => ['finance.debit-notes*'], 'label' => 'Debit Notes', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z'],
                ],
            ],
            [
                'title' => 'Currency & Tax',
                'suite' => 'accounts',
                'items' => [
                    ['route' => 'finance.currencies', 'match' => ['finance.currencies*'], 'label' => 'Currencies', 'module' => 'Finance — Core Accounting', 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['route' => 'finance.exchange-rates', 'match' => ['finance.exchange-rates*'], 'label' => 'Exchange Rates', 'module' => 'Finance — Core Accounting', 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['route' => 'finance.revaluation', 'match' => ['finance.revaluation*'], 'label' => 'Revaluation', 'module' => 'Finance — Core Accounting', 'icon' => 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15'],
                    ['route' => 'finance.reports.vat-return', 'match' => ['finance.reports.vat-return*'], 'label' => 'VAT Return', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z'],
                ],
            ],
            [
                'title' => 'Finance Setup',
                'suite' => 'accounts',
                'items' => [
                    ['route' => 'finance.account-mappings', 'match' => ['finance.account-mappings*'], 'label' => 'Account Mapping', 'module' => 'Finance — Core Accounting', 'icon' => 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1'],
                    ['route' => 'finance.fiscal-periods', 'match' => ['finance.fiscal-periods*'], 'label' => 'Fiscal Periods', 'module' => 'Finance — Core Accounting', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                    ['route' => 'finance.bank-accounts', 'match' => ['finance.bank-accounts*'], 'label' => 'Bank Accounts', 'module' => 'Finance — Core Accounting', 'icon' => 'M3 10h18M5 6l7-3 7 3M4 10v8m4-8v8m4-8v8m4-8v8m4-8v8M3 18h18'],
                    ['route' => 'finance.opening-balances', 'match' => ['finance.opening-balances*'], 'label' => 'Opening Balances', 'module' => 'Finance — Core Accounting', 'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ],
            ],
            [
                'title' => 'System & Setup',
                'suite' => 'shared',
                'items' => [
                    ['route' => 'system.users', 'match' => ['system.users*'], 'label' => 'Users & Staff', 'module' => 'System, Security & Setup', 'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'],
                    ['route' => 'system.roles', 'match' => ['system.roles*'], 'label' => 'Roles & Permissions', 'module' => 'System, Security & Setup', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                    ['route' => 'system.warehouses', 'match' => ['system.warehouses*'], 'label' => 'Warehouses', 'module' => 'Warehouse & Inventory', 'icon' => 'M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z'],
                    ['route' => 'system.facility-types', 'match' => ['system.facility-types*'], 'label' => 'Facility Types', 'module' => ['Branch & Shift Operations', 'System, Security & Setup'], 'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
                    ['route' => 'system.company', 'match' => ['system.company*'], 'label' => 'Company Profile', 'module' => 'System, Security & Setup', 'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
                    ['route' => 'system.audit-logs', 'match' => ['system.audit-logs*'], 'label' => 'Audit Trail', 'module' => 'System, Security & Setup', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                ],
            ],
        ];

        $groupsWithVisible = [];
        foreach ($groups as $g) {
            $visibleItems = array_filter($g['items'], function ($item) use ($user) {
                // Skip items whose route is not registered (prevents the whole sidebar from crashing)
                if (! \Illuminate\Support\Facades\Route::has($item['route'])) {
                    return false;
                }
                if (! $item['module']) {
                    return true;
                }
                $modules = (array) $item['module'];
                foreach ($modules as $mod) {
                    if ($user && $user->hasPermission($mod, 'VIEW')) {
                        return true;
                    }
                }
                return false;
            });

            $g['visibleItems'] = array_values($visibleItems);
            $groupsWithVisible[] = $g;
        }

        $moduleSuites = ['sales', 'accounts'];
        $moduleLandingRoutes = ['sales' => null, 'accounts' => null];
        foreach ($groupsWithVisible as $g) {
            $suite = $g['suite'];
            if (in_array($suite, $moduleSuites, true) && count($g['visibleItems']) > 0 && $moduleLandingRoutes[$suite] === null) {
                $moduleLandingRoutes[$suite] = $g['visibleItems'][0]['route'];
            }
        }

        $salesLandingRoute = \Illuminate\Support\Facades\Route::has('dashboard')
            ? 'dashboard'
            : ($moduleLandingRoutes['sales'] ?? 'dashboard');

        $canAccessAccounts = $moduleLandingRoutes['accounts'] !== null;
        $accountsLandingRoute = $canAccessAccounts
            ? (\Illuminate\Support\Facades\Route::has('finance.dashboard') ? 'finance.dashboard' : $moduleLandingRoutes['accounts'])
            : null;

        $accessibleModules = ['sales'];
        if ($canAccessAccounts) {
            $accessibleModules[] = 'accounts';
        }

        // Resolve active suite:
        // 1. Current route matches an item of a 'sales' or 'accounts' group
        $activeSuite = null;
        foreach ($groupsWithVisible as $g) {
            if (! in_array($g['suite'], $moduleSuites, true)) {
                continue;
            }
            foreach ($g['items'] as $item) {
                if (request()->routeIs(...($item['match'] ?? [$item['route']]))) {
                    $activeSuite = $g['suite'];
                    break 2;
                }
            }
        }

        // 2. Otherwise use session('active_suite') if valid and accessible
        if ($activeSuite === null) {
            $sessionSuite = session('active_suite');
            if (is_string($sessionSuite) && in_array($sessionSuite, $accessibleModules, true)) {
                $activeSuite = $sessionSuite;
            }
        }

        // 3. Otherwise default to 'sales'
        if ($activeSuite === null) {
            $activeSuite = $accessibleModules[0] ?? 'sales';
        }

        session(['active_suite' => $activeSuite]);

        $logoRoute = ($activeSuite === 'accounts' && $accountsLandingRoute)
            ? $accountsLandingRoute
            : $salesLandingRoute;

        $renderedGroups = array_values(array_filter($groupsWithVisible, function ($g) use ($activeSuite) {
            if ($activeSuite === 'accounts' && $g['suite'] === 'shared') {
                return false;
            }

            return ($g['suite'] === 'shared' || $g['suite'] === $activeSuite) && count($g['visibleItems']) > 0;
        }));
    @endphp

    <!-- Mobile Backdrop -->
    <div x-show="mobileSidebarOpen" 
         x-transition:enter="transition-opacity ease-linear duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-linear duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="mobileSidebarOpen = false" 
         class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-40 lg:hidden"
         style="display: none;">
    </div>

    <!-- Aside Sidebar -->
    <aside :class="mobileSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
           class="fixed lg:static inset-y-0 left-0 z-50 w-64 xl:w-72 bg-rmsc-slate text-slate-100 h-full flex flex-col border-r border-slate-700/50 shrink-0 transition-transform duration-300 ease-in-out">
        <!-- Header / Brand -->
        <div class="h-16 px-6 border-b border-slate-700/50 flex items-center justify-between shrink-0">
            <a href="{{ route($logoRoute) }}" class="block">
                <x-logo />
            </a>
            <button @click="mobileSidebarOpen = false" class="lg:hidden p-1 rounded-lg text-slate-400 hover:text-white hover:bg-slate-700/50">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Active Module Caption -->
        <div class="px-6 py-1.5 border-b border-slate-700/50 shrink-0">
            <p class="text-[11px] font-medium text-slate-400">
                {{ $activeSuite === 'accounts' ? 'Accounts module' : 'Sales module' }}
            </p>
        </div>

        <!-- Navigation List (keeps scroll position + scrolls active item into view) -->
        <nav class="flex-1 overflow-y-auto px-3 py-6 no-scrollbar"
             x-data="{
                key: 'rmsc_sidebar_scroll_{{ $activeSuite }}',
                init() {
                    const nav = this.$el;

                    // 1. Restore the last saved scroll position
                    const saved = sessionStorage.getItem(this.key);
                    if (saved !== null) {
                        nav.scrollTop = parseInt(saved, 10) || 0;
                    }

                    // 2. If the active item is not fully visible, centre it
                    this.$nextTick(() => {
                        const active = nav.querySelector('[data-active=\'true\']');
                        if (!active) return;
                        const n = nav.getBoundingClientRect();
                        const a = active.getBoundingClientRect();
                        if (a.top < n.top || a.bottom > n.bottom) {
                            nav.scrollTop += (a.top - n.top) - (n.height / 2) + (a.height / 2);
                        }
                    });
                },
                save() {
                    sessionStorage.setItem(this.key, this.$el.scrollTop);
                }
             }"
             @scroll.passive="save()">

            @foreach ($renderedGroups as $i => $group)
                <div class="{{ $i > 0 ? 'mt-6 border-t border-slate-700/50' : '' }}">
                    <p class="px-3 mb-2 text-[11px] font-semibold text-slate-500 tracking-wide">{{ $group['title'] }}</p>

                    <div class="space-y-0.5">
                        @foreach ($group['visibleItems'] as $item)
                            @php $active = request()->routeIs(...($item['match'] ?? [$item['route']])); @endphp
                            <a href="{{ route($item['route']) }}"
                                @if($item['route'] === 'pos.terminal')
                                    onmouseenter="if(!window.__posPrefetched){const l=document.createElement('link');l.rel='prefetch';l.href='{{ route('pos.terminal') }}';document.head.appendChild(l);window.__posPrefetched=true;}"
                                @elseif($item['route'] === 'grocery.terminal')
                                    onmouseenter="if(!window.__groceryPrefetched){const l=document.createElement('link');l.rel='prefetch';l.href='{{ route('grocery.terminal') }}';document.head.appendChild(l);window.__groceryPrefetched=true;}"
                                @endif
                                data-active="{{ $active ? 'true' : 'false' }}"
                                class="relative flex items-center justify-between px-3 py-2.5 rounded-lg text-sm transition-colors
                                       {{ $active ? 'bg-rmsc-red text-white font-semibold' : 'text-slate-300 font-medium hover:bg-slate-700/40 hover:text-white' }}">
                                <div class="flex items-center gap-3">
                                    <svg class="w-[18px] h-[18px] shrink-0 {{ $active ? 'text-white' : 'text-slate-400' }}"
                                         fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="{{ $item['icon'] }}"/>
                                    </svg>
                                    <span>{{ $item['label'] }}</span>
                                </div>
                                @if(!empty($item['badge']) && $item['badge'] > 0)
                                    <span class="px-2 py-0.5 text-[11px] font-bold rounded-full bg-red-600 text-white leading-none">
                                        {{ $item['badge'] }}
                                    </span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>

        <!-- Footer Profile Info -->
        <div class="p-4 border-t border-slate-700/50 flex items-center justify-between shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-full bg-rmsc-red flex items-center justify-center text-xs font-bold text-white uppercase shrink-0">
                    {{ substr(auth()->user()->full_name ?? 'Admin', 0, 2) }}
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-white truncate max-w-[120px]">{{ auth()->user()->full_name ?? 'Super Admin' }}</p>
                    <p class="text-[11px] text-slate-400 truncate">{{ auth()->user()->roles->first()?->role_name ?? 'Super Admin' }}</p>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" title="Sign Out" class="p-2 rounded-lg text-slate-400 hover:bg-slate-700/50 hover:text-white transition">
                    <svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                </button>
            </form>
        </div>
    </aside>

    <!-- Floating Module Switcher (sibling outside <aside> so CSS transforms do not affect position:fixed) -->
    <x-module-switcher
        :active-suite="$activeSuite"
        :sales-route="$salesLandingRoute"
        :accounts-route="$accountsLandingRoute"
        :can-access-accounts="$canAccessAccounts"
    />
</div>
