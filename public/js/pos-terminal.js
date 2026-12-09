(function () {
    const createPosBillingSystem = (config) => ({
        csrfToken: config.csrfToken,
                checkoutUrl: config.checkoutUrl,
                extractUrl: config.extractUrl,
                permitLookupUrl: config.permitLookupUrl,
                minConfidence: config.minConfidence || 0.8,
                blockWhenExceeds: config.blockWhenExceeds,
                counterId: config.counterId,
                branchId: config.branchId,
                stockAvailabilityUrl: config.stockAvailabilityUrl,
                promotionsPreviewUrl: config.promotionsPreviewUrl,
                searchUrl: config.searchUrl,
                barcodeUrl: config.barcodeUrl,
                customerSearchUrl: config.customerSearchUrl,
                customerQuickCreateUrl: config.customerQuickCreateUrl,
                categoriesList: config.categories || [],
                isGrocery: Boolean(config.isGrocery),
                buyerName: '',
                buyerVatNo: '',

                // Customer Selection State
                selectedCustomer: { id: null, name: 'Walk-in Customer', code: '' },
                customerDropdownOpen: false,
                customerSearchQuery: '',
                customerSearchResults: [],
                customerSearchDebounceTimer: null,
                showNewCustomerModal: false,
                newCustomerForm: { name: '', phone: '' },
                newCustomerSubmitting: false,
                newCustomerError: null,
                newCustomerFieldErrors: {},

                // Promotions Preview State
                appliedPromotions: [],
                freeLines: [],
                lineDiscounts: {},
                promoDiscountTotal: 0,
                isEvaluatingPromo: false,
                promoDebounceTimer: null,

                // Filter & Search
                selectedCategory: 'ALL',
                searchQuery: '',
                barcodeScanText: '',
                barcodeError: null,
                barcodeErrorTimer: null,
                lastScannedProduct: null,
                searchResults: [],
                searchOffset: 0,
                hasMoreProducts: false,
                isLoadingMore: false,
                isSearching: false,
                searchDebounceTimer: null,
                searchAbortController: null,
                searchCache: {},
                barcodeLoading: false,

                // Stock Modal State
                showStockModal: false,
                stockModalProduct: null,
                stockSearchQuery: '',
                stockSearchResults: [],
                stockSearchDebounceTimer: null,
                stockLocations: [],
                stockLoading: false,
                stockError: null,
                stockCache: {},

                // Cart
                cart: [],

                // Permit Verification State
                showPermitModal: false,
                permitTab: 'MANUAL', // 'MANUAL' | 'SCREENSHOT'
                isExtracting: false,
                extractionDone: false,
                extractionError: null,
                extractionWarnings: [],
                extractionAbort: null,
                screenshotFile: null,
                screenshotFileName: '',
                screenshotFileSize: '',
                screenshotPreviewUrl: null,
                screenshotToken: null,
                extractionConfidence: null,
                confidences: {},
                rawSnippet: null,
                initialExtracted: {},
                fieldsEdited: [],

                permitForm: {
                    civil_id: '',
                    holder_name: '',
                    permit_no: '',
                    status: '',
                    annual_limit: '',
                    used_amount: '',
                    remaining_amount: '',
                    valid_from: '',
                    valid_to: '',
                    verified_at: new Date().toISOString().slice(0, 19).replace('T', ' '),
                    attested: false,
                    entry_method: 'MANUAL',
                },

                // Payment Modal
                showPaymentModal: false,
                paymentMethod: 'CASH',
                cashTendered: 0,
                cardTendered: 0,
                cardRefInput: '',
                isSubmittingCheckout: false,
                checkoutError: null,
                paymentFieldErrors: {},
                permitFieldErrors: {},

                init() {
                    // Task 1: Focus scanner input on load
                    this.$nextTick(() => {
                        this.focusBarcodeInput(true);
                    });

                    // For Grocery terminal, immediately fetch grocery products
                    if (this.isGrocery) {
                        this.$nextTick(() => {
                            this.executeSearch(false);
                        });
                    }

                    // Watch cart changes for promotion evaluation
                    this.$watch('cart', () => {
                        this.debouncedFetchPromotions();
                    }, { deep: true });

                    // Modal watches: closing overlays and managing barcode input focus
                    this.$watch('showPaymentModal', (open) => {
                        if (open) {
                            window.dispatchEvent(new CustomEvent('close-overlays', { detail: 'modal' }));
                            this.customerDropdownOpen = false;
                            if (this.$refs.barcodeInput) this.$refs.barcodeInput.blur();
                        }
                        if (!open && !this.showPermitModal && !this.showStockModal && !this.showNewCustomerModal) this.focusBarcodeInput(true);
                    });

                    this.$watch('showPermitModal', (open) => {
                        if (open) {
                            window.dispatchEvent(new CustomEvent('close-overlays', { detail: 'modal' }));
                            this.customerDropdownOpen = false;
                            if (this.$refs.barcodeInput) this.$refs.barcodeInput.blur();
                        }
                        if (!open && !this.showPaymentModal && !this.showStockModal && !this.showNewCustomerModal) this.focusBarcodeInput(true);
                    });

                    this.$watch('showStockModal', (open) => {
                        if (open) {
                            window.dispatchEvent(new CustomEvent('close-overlays', { detail: 'modal' }));
                            this.customerDropdownOpen = false;
                            if (this.$refs.barcodeInput) this.$refs.barcodeInput.blur();
                        }
                        if (!open && !this.showPaymentModal && !this.showPermitModal && !this.showNewCustomerModal) this.focusBarcodeInput(true);
                    });

                    this.$watch('showNewCustomerModal', (open) => {
                        if (open) {
                            window.dispatchEvent(new CustomEvent('close-overlays', { detail: 'modal' }));
                            this.customerDropdownOpen = false;
                            if (this.$refs.barcodeInput) this.$refs.barcodeInput.blur();
                        }
                        if (!open && !this.showPaymentModal && !this.showPermitModal && !this.showStockModal) this.focusBarcodeInput(true);
                    });

                    // Task 1: Scans must be ignored while payment, permit or stock modal is open
                    // Fast keystrokes from USB scanner (<40ms per char) are trapped and prevented
                    let lastKeyTime = 0;
                    let fastKeyCount = 0;
                    window.addEventListener('keydown', (e) => {
                        if (!this.showPaymentModal && !this.showPermitModal && !this.showStockModal) return;
                        const now = performance.now();
                        const dt = now - lastKeyTime;
                        lastKeyTime = now;

                        if (dt < 40 && e.key && e.key.length === 1) {
                            fastKeyCount++;
                        } else if (dt > 100) {
                            fastKeyCount = 0;
                        }

                        if (fastKeyCount >= 2) {
                            e.preventDefault();
                            e.stopPropagation();
                        }

                        if (e.key === 'Enter' && fastKeyCount >= 2) {
                            e.preventDefault();
                            e.stopPropagation();
                            fastKeyCount = 0;
                        }
                    }, true);

                    // Task 2: Paste listener for screenshot upload
                    window.addEventListener('paste', (e) => {
                        if (this.isGrocery || !this.showPermitModal) return;
                        const clipboardData = e.clipboardData || window.clipboardData;
                        if (!clipboardData) return;
                        const items = clipboardData.items;
                        if (!items) return;

                        for (let i = 0; i < items.length; i++) {
                            const item = items[i];
                            if (item.type && item.type.indexOf('image') !== -1) {
                                const blob = item.getAsFile();
                                if (blob) {
                                    e.preventDefault();
                                    const ext = blob.type === 'image/jpeg' ? 'jpg' : (blob.type === 'image/webp' ? 'webp' : 'png');
                                    const file = new File([blob], `permit-paste-${Date.now()}.${ext}`, { type: blob.type });
                                    this.permitTab = 'SCREENSHOT';
                                    this.processScreenshotFile(file);
                                    break;
                                }
                            }
                        }
                    });
                },

                focusBarcodeInput(force = false) {
                    if (this.showPaymentModal || this.showPermitModal || this.showStockModal) return;
                    this.$nextTick(() => {
                        if (!this.$refs.barcodeInput) return;
                        const active = document.activeElement;
                        // Never steal focus from another text input unless explicitly forced
                        if (!force && active && active !== this.$refs.barcodeInput && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA')) {
                            return;
                        }
                        this.$refs.barcodeInput.focus();
                    });
                },

                handlePageClick(e) {
                    // Task 1: Focus scanner input when cashier clicks empty areas
                    if (this.showPaymentModal || this.showPermitModal || this.showStockModal) return;
                    const target = e.target;
                    if (target.closest('input, textarea, select, button, a, [contenteditable="true"]')) {
                        return;
                    }
                    this.focusBarcodeInput(false);
                },

                triggerToast(message, type = 'error') {
                    window.dispatchEvent(new CustomEvent('notify', {
                        detail: {
                            type: type,
                            title: type === 'error' ? 'Barcode Scanner' : 'Success',
                            message: message
                        }
                    }));
                },

                get categories() {
                    return this.categoriesList;
                },

                setBarcodeError(msg) {
                    this.barcodeError = msg;
                    clearTimeout(this.barcodeErrorTimer);
                    if (msg) {
                        this.barcodeErrorTimer = setTimeout(() => {
                            this.barcodeError = null;
                        }, 5000);
                    }
                },

                onSearchInput() {
                    if (this.searchQuery.trim().length < 2) {
                        if (this.selectedCategory === 'ALL' || !this.selectedCategory) {
                            if (this.isGrocery) {
                                this.debouncedSearch();
                                return;
                            }
                            this.searchResults = [];
                            this.hasMoreProducts = false;
                            if (this.searchAbortController) {
                                this.searchAbortController.abort();
                            }
                            return;
                        }
                    }
                    this.debouncedSearch();
                },

                selectCategory(cat) {
                    this.selectedCategory = cat;
                    this.debouncedSearch();
                },

                debouncedSearch() {
                    clearTimeout(this.searchDebounceTimer);
                    this.searchDebounceTimer = setTimeout(() => {
                        this.executeSearch(false);
                    }, 200);
                },

                async executeSearch(isLoadMore = false) {
                    const q = this.searchQuery.trim();
                    const cat = this.selectedCategory;
                    if (!this.isGrocery && q.length < 2 && (cat === 'ALL' || !cat)) {
                        this.searchResults = [];
                        this.hasMoreProducts = false;
                        return;
                    }

                    if (!isLoadMore) {
                        this.searchOffset = 0;
                    }

                    const cacheKey = `${q.toLowerCase()}|${cat}|${this.searchOffset}`;
                    if (!isLoadMore && this.searchCache[cacheKey]) {
                        this.searchResults = this.searchCache[cacheKey];
                        this.hasMoreProducts = this.searchResults.length >= 30;
                        return;
                    }

                    if (this.searchAbortController) {
                        this.searchAbortController.abort();
                    }
                    this.searchAbortController = new AbortController();

                    if (isLoadMore) {
                        this.isLoadingMore = true;
                    } else {
                        this.isSearching = true;
                    }

                    try {
                        const params = new URLSearchParams();
                        if (q) params.append('q', q);
                        if (cat) params.append('category', cat);
                        params.append('offset', this.searchOffset);
                        params.append('limit', '30');

                        const res = await fetch(`${this.searchUrl}?${params.toString()}`, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            signal: this.searchAbortController.signal
                        });

                        if (res.ok) {
                            const data = await res.json();
                            const newRows = Array.isArray(data) ? data : [];
                            if (isLoadMore) {
                                this.searchResults = [...this.searchResults, ...newRows];
                            } else {
                                this.searchResults = newRows;
                                this.searchCache[cacheKey] = this.searchResults;
                            }
                            this.hasMoreProducts = newRows.length === 30;
                        }
                    } catch (e) {
                        if (e.name !== 'AbortError') {
                            console.error('Search error:', e);
                        }
                    } finally {
                        this.isSearching = false;
                        this.isLoadingMore = false;
                    }
                },

                loadMoreProducts() {
                    if (this.isLoadingMore || !this.hasMoreProducts) return;
                    this.searchOffset = this.searchResults.length;
                    this.executeSearch(true);
                },

                // Product grid empty by default until >= 2 chars typed or category selected
                get filteredProducts() {
                    return this.searchResults;
                },

                // Stock Availability Helpers & Getters
                get stockFilteredProducts() {
                    return this.stockSearchResults;
                },

                async onStockSearchInput() {
                    const q = this.stockSearchQuery.trim();
                    if (!this.isGrocery && q.length < 2) {
                        this.stockSearchResults = [];
                        return;
                    }
                    clearTimeout(this.stockSearchDebounceTimer);
                    this.stockSearchDebounceTimer = setTimeout(async () => {
                        try {
                            const params = new URLSearchParams();
                            if (q.length >= 1) {
                                params.append('q', q);
                            }
                            if (this.isGrocery && q.length < 2) {
                                params.append('category', 'ALL');
                            }
                            params.append('limit', '50');
                            const res = await fetch(`${this.searchUrl}?${params.toString()}`, {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                            });
                            if (res.ok) {
                                const results = await res.json();
                                this.stockSearchResults = Array.isArray(results) ? results : [];
                                // Auto-select if exact match on barcode or SKU
                                if (q.length >= 2 && this.stockSearchResults.length === 1) {
                                    const match = this.stockSearchResults[0];
                                    if ((match.barcode && match.barcode.toLowerCase() === q.toLowerCase()) || 
                                        (match.sku && match.sku.toLowerCase() === q.toLowerCase())) {
                                        this.selectStockProduct(match);
                                    }
                                }
                            }
                        } catch (e) {
                            console.error('Stock search error', e);
                        }
                    }, 150);
                },

                get stockWarehouseRows() {
                    return this.stockLocations.filter(r => r.location_group === 'WAREHOUSE');
                },

                get stockRetailRows() {
                    return this.stockLocations.filter(r => r.location_group === 'RETAIL_SHOP');
                },

                get stockTotalsRow() {
                    return this.stockLocations.find(r => r.location_group === 'TOTALS') || null;
                },

                get isStockEmpty() {
                    const nonTotals = this.stockLocations.filter(r => r.location_group !== 'TOTALS');
                    return nonTotals.length === 0 || nonTotals.every(r => Number(r.on_hand) <= 0);
                },

                // Show only the date part (YYYY-MM-DD), drop any time component
                formatExpiry(value) {
                    if (!value) return '—';
                    const m = String(value).match(/^(\d{4}-\d{2}-\d{2})/);
                    return m ? m[1] : String(value).split(/[ T]/)[0];
                },

                isOwnBranchRow(row) {
                    if (!this.branchId || !row.branch_id) return false;
                    return Number(row.branch_id) === Number(this.branchId);
                },

                openStockModal(product = null) {
                    this.showStockModal = true;
                    if (product) {
                        this.selectStockProduct(product);
                    } else if (this.lastScannedProduct) {
                        this.selectStockProduct(this.lastScannedProduct);
                    } else {
                        this.stockModalProduct = null;
                        this.stockSearchQuery = '';
                        this.stockLocations = [];
                        this.onStockSearchInput();
                        this.$nextTick(() => {
                            if (this.$refs.stockSearchInput) this.$refs.stockSearchInput.focus();
                        });
                    }
                },

                selectStockProduct(product) {
                    this.stockModalProduct = product;
                    this.stockSearchQuery = product.name;
                    this.fetchStockAvailability(product.id);
                },

                async fetchStockAvailability(productId, forceRefresh = false) {
                    if (!productId) return;
                    if (!forceRefresh && this.stockCache[productId]) {
                        this.stockLocations = this.stockCache[productId];
                        this.stockLoading = false;
                        this.stockError = null;
                        return;
                    }
                    this.stockLoading = true;
                    this.stockError = null;
                    try {
                        const url = `${this.stockAvailabilityUrl}?product_id=${productId}`;
                        const response = await fetch(url, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                        });
                        if (!response.ok) {
                            const err = await response.json().catch(() => ({}));
                            const msg = err.message || 'Failed to retrieve stock availability.';
                            this.stockError = msg;
                            this.triggerToast(msg, 'error');
                            return;
                        }
                        const data = await response.json();
                        this.stockLocations = Array.isArray(data) ? data : [];
                        this.stockCache[productId] = this.stockLocations;
                    } catch (e) {
                        const msg = 'Network error while checking stock availability: ' + e.message;
                        this.stockError = msg;
                        this.triggerToast(msg, 'error');
                    } finally {
                        this.stockLoading = false;
                    }
                },

                async handleBarcodeScan() {
                    // Task 1: Scans must be ignored while modal is open
                    if (this.showPaymentModal || this.showPermitModal || this.showStockModal) {
                        this.barcodeScanText = '';
                        return;
                    }

                    // Task 1: Clean scanned value (trim, strip control characters & trailing tab/enter)
                    const clean = (this.barcodeScanText || '').replace(/[\x00-\x1F\x7F]/g, '').trim();
                    if (!clean) return;

                    const cleanLower = clean.toLowerCase();

                    // Match on cart or recent search results first
                    let match = this.cart.find(p => (p.barcode && p.barcode.toLowerCase() === cleanLower) || (p.sku && p.sku.toLowerCase() === cleanLower))
                        || this.searchResults.find(p => (p.barcode && p.barcode.toLowerCase() === cleanLower) || (p.sku && p.sku.toLowerCase() === cleanLower));

                    if (!match) {
                        this.barcodeLoading = true;
                        try {
                            const res = await fetch(`${this.barcodeUrl}/${encodeURIComponent(clean)}`, {
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest'
                                }
                            });
                            if (res.ok) {
                                match = await res.json();
                            }
                        } catch (e) {
                            console.error('Barcode fetch error', e);
                        } finally {
                            this.barcodeLoading = false;
                        }
                    }

                    if (match) {
                        const existing = this.cart.find(p => p.id === match.id);
                        const curQty = existing ? this.getItemQty(existing) : 0;
                        const avail = match.stock !== undefined ? Number(match.stock) : Infinity;
                        const isStockLimited = match.is_stock_item !== false;
                        if (isStockLimited && curQty + 1 > avail) {
                            const msg = `Cannot add more than available stock (${avail}) for ${match.name}`;
                            this.setBarcodeError(msg);
                            this.triggerToast(msg, 'error');
                            return;
                        }
                        this.setBarcodeError(null);
                        this.lastScannedProduct = match; // Task 3: show as Last Scanned card
                        this.addToCart(match);
                        this.barcodeScanText = '';
                        // Do NOT dump into searchQuery
                    } else {
                        // Task 1: Red inline message and toast, keep text selected so next scan replaces it
                        this.setBarcodeError(`Barcode not found: ${clean}`);
                        this.triggerToast(`Barcode not found: ${clean}`, 'error');
                        this.$nextTick(() => {
                            if (this.$refs.barcodeInput) {
                                this.$refs.barcodeInput.focus();
                                this.$refs.barcodeInput.select();
                            }
                        });
                    }
                },

                // Customer Actions
                debouncedSearchCustomers() {
                    clearTimeout(this.customerSearchDebounceTimer);
                    this.customerSearchDebounceTimer = setTimeout(async () => {
                        const q = (this.customerSearchQuery || '').trim();
                        try {
                            const res = await fetch(`${this.customerSearchUrl}?q=${encodeURIComponent(q)}`, {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                            });
                            if (res.ok) {
                                this.customerSearchResults = await res.json();
                            }
                        } catch (e) {
                            console.error('Customer search error', e);
                        }
                    }, 200);
                },

                selectCustomer(c) {
                    this.selectedCustomer = c;
                    this.customerDropdownOpen = false;
                },

                openNewCustomerModal() {
                    this.newCustomerForm = { name: '', phone: '' };
                    this.newCustomerError = null;
                    this.newCustomerFieldErrors = {};
                    this.newCustomerSubmitting = false;
                    this.showNewCustomerModal = true;
                },

                async submitQuickCustomer() {
                    const name = (this.newCustomerForm.name || '').trim();
                    const phone = (this.newCustomerForm.phone || '').trim();
                    const fieldErrors = {};

                    if (!name) {
                        fieldErrors.customer_name = 'Customer full name is required.';
                    } else if (name.length > 150) {
                        fieldErrors.customer_name = 'Customer full name must not exceed 150 characters.';
                    }
                    if (phone.length > 30) {
                        fieldErrors.phone = 'Phone number must not exceed 30 characters.';
                    }

                    if (Object.keys(fieldErrors).length > 0) {
                        this.newCustomerFieldErrors = fieldErrors;
                        this.newCustomerError = Object.values(fieldErrors)[0];
                        return;
                    }

                    this.newCustomerSubmitting = true;
                    this.newCustomerError = null;
                    this.newCustomerFieldErrors = {};
                    try {
                        const res = await fetch(this.customerQuickCreateUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({
                                customer_name: name,
                                phone: phone || null
                            })
                        });

                        const data = await res.json();
                        if (res.ok && data.success) {
                            this.selectedCustomer = {
                                id: data.customer.customer_id,
                                name: data.customer.customer_name,
                                code: data.customer.customer_code,
                                phone: data.customer.phone
                            };
                            this.showNewCustomerModal = false;
                            this.newCustomerError = null;
                            this.newCustomerFieldErrors = {};
                            this.triggerToast(`Customer ${data.customer.customer_name} created & selected`, 'success');
                        } else {
                            if (data.errors && typeof data.errors === 'object') {
                                const mapped = {};
                                Object.entries(data.errors).forEach(([k, v]) => {
                                    mapped[k] = Array.isArray(v) ? v[0] : String(v);
                                });
                                this.newCustomerFieldErrors = mapped;
                            }
                            this.newCustomerError = data.error || data.message || 'Failed to create customer.';
                        }
                    } catch (e) {
                        this.newCustomerError = 'Network error while creating customer.';
                    } finally {
                        this.newCustomerSubmitting = false;
                    }
                },

                // Unit & Cart Management
                getCartonDisplayCode(product) {
                    if (product && product.carton_display_code && !product.carton_display_code.startsWith('CT0')) {
                        return product.carton_display_code;
                    }
                    const base = ((product && product.uom_code) || '').toUpperCase();
                    if (base === 'BTL' || base === 'CAN') return 'CAS';
                    const ctnUom = ((product && product.carton_uom_code) || '').toUpperCase();
                    if (ctnUom === 'CAS' || ctnUom === 'CSE') return 'CAS';
                    return 'CTN';
                },

                addToCart(product, unit = 'BASE') {
                    const hasCarton = product.has_carton && product.carton_factor > 1;
                    const selectedUnit = (unit === 'CARTON' && hasCarton) ? 'CARTON' : 'BASE';
                    const convFactor = selectedUnit === 'CARTON' ? (product.carton_factor || 1) : 1;
                    const ctnCode = this.getCartonDisplayCode(product);
                    const avail = product.stock !== undefined ? Number(product.stock) : Infinity;
                    const isStockLimited = product.is_stock_item !== false;

                    // If adding carton directly, verify sufficient stock for at least 1 carton
                    if (selectedUnit === 'CARTON' && isStockLimited && convFactor > avail) {
                        const msg = `Cannot add ${ctnCode}: 1 ${ctnCode} requires ${convFactor} ${product.uom_code || 'units'}, but only ${avail} available for ${product.name}`;
                        this.setBarcodeError(msg);
                        this.triggerToast(msg, 'error');
                        return;
                    }

                    const lineKey = product.id + '_' + selectedUnit;
                    const existing = this.cart.find(item => (item.key || (item.id + '_' + (item.unit || 'BASE'))) === lineKey);
                    const curBaseQty = existing ? (existing.qty || 0) : 0;

                    if (isStockLimited && curBaseQty + convFactor > avail) {
                        const msg = selectedUnit === 'CARTON'
                            ? `Cannot add another ${ctnCode}: total requires ${curBaseQty + convFactor} ${product.uom_code || 'units'}, but only ${avail} available for ${product.name}`
                            : `Cannot add more than available stock (${avail}) for ${product.name}`;
                        this.setBarcodeError(msg);
                        this.triggerToast(msg, 'error');
                        return;
                    }

                    const unitPrice = selectedUnit === 'CARTON' ? (product.carton_price || product.price * convFactor) : product.price;

                    if (existing) {
                        existing.entered_qty = (Number(existing.entered_qty) || 0) + 1;
                        existing.qty = existing.entered_qty * existing.conversion_factor;
                        this.updateItemDisplay(existing);
                    } else {
                        const enteredUomId = selectedUnit === 'CARTON' ? product.carton_uom_id : product.base_uom_id;
                        const item = {
                            key: lineKey,
                            id: product.id,
                            name: product.name,
                            sku: product.sku,
                            price: product.price,
                            unit_price: unitPrice,
                            uom_code: product.uom_code,
                            tax_rate_id: product.tax_rate_id,
                            tax_name: product.tax_name,
                            tax_percent: product.tax_percent,
                            requires_permit: product.requires_permit,
                            stock: product.stock,
                            stock_formatted: product.stock_formatted,
                            other_stock: product.other_stock,
                            other_stock_formatted: product.other_stock_formatted,
                            other_stock_warehouse: product.other_stock_warehouse,
                            bonded_stock: product.bonded_stock,
                            is_stock_item: product.is_stock_item,
                            has_carton: hasCarton,
                            carton_uom_id: product.carton_uom_id,
                            carton_uom_code: product.carton_uom_code || 'CTN',
                            carton_display_code: ctnCode,
                            carton_factor: product.carton_factor || 1,
                            carton_price: product.carton_price || (product.price * (product.carton_factor || 1)),
                            unit: selectedUnit,
                            entered_uom_id: enteredUomId,
                            entered_qty: 1,
                            conversion_factor: convFactor,
                            qty: convFactor,
                            qty_display: selectedUnit === 'CARTON' ? `1 ${ctnCode} (${convFactor} ${product.uom_code || 'units'})` : `1 ${product.uom_code || 'units'}`
                        };
                        this.cart.push(item);
                    }
                    this.focusBarcodeInput(true);
                },

                updateItemDisplay(item) {
                    const ctnCode = this.getCartonDisplayCode(item);
                    if (item.unit === 'CARTON') {
                        item.qty_display = `${item.entered_qty} ${ctnCode} (${item.qty} ${item.uom_code || 'units'})`;
                    } else {
                        item.qty_display = `${item.qty} ${item.uom_code || 'units'}`;
                    }
                },

                setLineUnit(item, targetUnit, selectEl = null) {
                    if (item.unit === targetUnit) return;
                    if (targetUnit === 'CARTON' && (!item.has_carton || item.carton_factor <= 1)) {
                        item.unit = 'BASE';
                        if (selectEl) selectEl.value = 'BASE';
                        return;
                    }

                    const isStockLimited = item.is_stock_item !== false;
                    const availableStock = item.stock !== undefined ? Number(item.stock) : Infinity;
                    const ctnCode = this.getCartonDisplayCode(item);

                    if (targetUnit === 'CARTON' && isStockLimited) {
                        const factor = Number(item.carton_factor) || 1;
                        const enteredQty = Number(item.entered_qty) || 1;

                        if (factor > availableStock) {
                            const msg = `Cannot switch to ${ctnCode}: 1 ${ctnCode} requires ${factor} ${item.uom_code || 'units'}, but only ${availableStock} in stock.`;
                            this.setBarcodeError(msg);
                            this.triggerToast(msg, 'error');
                            item.unit = 'BASE';
                            if (selectEl) selectEl.value = 'BASE';
                            return;
                        }

                        if (enteredQty * factor > availableStock) {
                            const maxCartons = Math.floor(availableStock / factor);
                            if (maxCartons >= 1) {
                                item.entered_qty = maxCartons;
                                this.triggerToast(`Adjusted quantity to ${maxCartons} ${ctnCode}(s) due to available stock (${availableStock}).`, 'info');
                            } else {
                                const msg = `Cannot switch to ${ctnCode}: Insufficient stock (${availableStock} available).`;
                                this.setBarcodeError(msg);
                                this.triggerToast(msg, 'error');
                                item.unit = 'BASE';
                                if (selectEl) selectEl.value = 'BASE';
                                return;
                            }
                        }
                    }

                    const newKey = item.id + '_' + targetUnit;
                    const conflict = this.cart.find(i => (i.key || (i.id + '_' + (i.unit || 'BASE'))) === newKey && i !== item);
                    if (conflict) {
                        const factor = targetUnit === 'CARTON' ? (item.carton_factor || 1) : 1;
                        const totalEntered = Number(conflict.entered_qty || 1) + Number(item.entered_qty || 1);
                        if (isStockLimited && (totalEntered * factor) > availableStock) {
                            const msg = `Cannot merge lines: total quantity (${totalEntered * factor}) exceeds available stock (${availableStock}).`;
                            this.triggerToast(msg, 'error');
                            if (selectEl) selectEl.value = item.unit || 'BASE';
                            return;
                        }
                        conflict.entered_qty = totalEntered;
                        conflict.qty = conflict.entered_qty * conflict.conversion_factor;
                        this.updateItemDisplay(conflict);
                        this.removeLine(item);
                        return;
                    }

                    item.unit = targetUnit;
                    item.key = newKey;
                    if (targetUnit === 'CARTON') {
                        item.conversion_factor = item.carton_factor || 1;
                        item.entered_uom_id = item.carton_uom_id;
                        item.unit_price = item.carton_price || (item.price * item.conversion_factor);
                    } else {
                        item.conversion_factor = 1;
                        item.entered_uom_id = null;
                        item.unit_price = item.price;
                    }

                    item.qty = (Number(item.entered_qty) || 1) * item.conversion_factor;
                    this.updateItemDisplay(item);
                },

                incrementLine(item) {
                    const isStockLimited = item.is_stock_item !== false;
                    const availableStock = item.stock !== undefined ? Number(item.stock) : Infinity;
                    const nextBaseQty = (Number(item.entered_qty || 1) + 1) * item.conversion_factor;

                    if (isStockLimited && nextBaseQty > availableStock) {
                        const msg = `Cannot exceed available stock (${availableStock}) for ${item.name}`;
                        this.setBarcodeError(msg);
                        this.triggerToast(msg, 'error');
                        return;
                    }

                    item.entered_qty = Number(item.entered_qty || 1) + 1;
                    item.qty = item.entered_qty * item.conversion_factor;
                    this.updateItemDisplay(item);
                },

                decrementLine(item) {
                    const current = Number(item.entered_qty) || 1;
                    if (current > 1) {
                        item.entered_qty = current - 1;
                        item.qty = item.entered_qty * item.conversion_factor;
                        this.updateItemDisplay(item);
                    } else {
                        this.removeLine(item);
                    }
                },

                removeLine(item) {
                    const idx = this.cart.indexOf(item);
                    if (idx !== -1) {
                        this.cart.splice(idx, 1);
                    }
                    this.focusBarcodeInput(true);
                },

                clearCart() {
                    this.cart = [];
                    this.lastScannedProduct = null;
                    this.appliedPromotions = [];
                    this.freeLines = [];
                    this.lineDiscounts = {};
                    this.promoDiscountTotal = 0;
                    clearTimeout(this.barcodeErrorTimer);
                    this.barcodeError = null;
                    this.checkoutError = null;
                    this.paymentFieldErrors = {};
                    this.permitFieldErrors = {};
                    this.newCustomerError = null;
                    this.newCustomerFieldErrors = {};
                    this.focusBarcodeInput(true);
                },

                debouncedFetchPromotions() {
                    clearTimeout(this.promoDebounceTimer);
                    this.promoDebounceTimer = setTimeout(() => {
                        this.fetchPromotionPreview();
                    }, 300);
                },

                async fetchPromotionPreview() {
                    if (!this.cart || this.cart.length === 0) {
                        this.appliedPromotions = [];
                        this.freeLines = [];
                        this.lineDiscounts = {};
                        this.promoDiscountTotal = 0;
                        return;
                    }

                    const payloadCart = this.cart.map(item => ({
                        product_id: item.id,
                        quantity: this.getItemQty(item),
                        unit_price: item.price
                    })).filter(i => i.quantity > 0);

                    if (payloadCart.length === 0) {
                        this.appliedPromotions = [];
                        this.freeLines = [];
                        this.lineDiscounts = {};
                        this.promoDiscountTotal = 0;
                        return;
                    }

                    this.isEvaluatingPromo = true;
                    try {
                        const res = await fetch(this.promotionsPreviewUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({
                                cart: payloadCart,
                                branch_id: this.branchId
                            })
                        });

                        if (res.ok) {
                            const data = await res.json();
                            if (data.success) {
                                this.appliedPromotions = data.applied || [];
                                this.freeLines = data.free_lines || [];
                                this.promoDiscountTotal = Number(data.discount_total || 0);

                                const map = {};
                                (data.lines || []).forEach(l => {
                                    if (Number(l.discount_amount) > 0) {
                                        map[l.product_id] = Number(l.discount_amount);
                                    }
                                });
                                this.lineDiscounts = map;
                            }
                        }
                    } catch (e) {
                        // Graceful offline fallback
                        console.warn('Promotion preview failed, continuing offline', e);
                    } finally {
                        this.isEvaluatingPromo = false;
                    }
                },

                getItemQty(item) {
                    const q = Number(item.qty);
                    if (!isNaN(q) && q > 0) return q;
                    const eq = Number(item.entered_qty || 1);
                    const f = Number(item.conversion_factor || 1);
                    return eq * f;
                },

                getLineDiscount(item) {
                    return Number(this.lineDiscounts[item.id] || 0);
                },

                getLineTotal(item) {
                    const qty = this.getItemQty(item);
                    const disc = this.getLineDiscount(item);
                    const lineSub = Math.max(0, item.price * qty - disc);
                    return (lineSub * (1 + item.tax_percent / 100)).toFixed(3);
                },

                get subtotal() {
                    return this.cart.reduce((sum, item) => sum + (item.price * this.getItemQty(item)), 0);
                },

                get totalVat() {
                    return this.cart.reduce((sum, item) => {
                        const disc = this.getLineDiscount(item);
                        const lineSub = Math.max(0, item.price * this.getItemQty(item) - disc);
                        return sum + (lineSub * (item.tax_percent / 100));
                    }, 0);
                },

                get grandTotal() {
                    return Math.max(0, (this.subtotal - this.promoDiscountTotal) + this.totalVat);
                },

                get permitControlledTotal() {
                    if (this.isGrocery) return 0;
                    const paidControlled = this.cart.reduce((sum, item) => {
                        if (item.requires_permit) {
                            const qty = this.getItemQty(item);
                            const disc = this.getLineDiscount(item);
                            const lineSub = Math.max(0, item.price * qty - disc);
                            const lineVat = lineSub * (item.tax_percent / 100);
                            return sum + (lineSub + lineVat);
                        }
                        return sum;
                    }, 0);

                    const freeControlled = this.freeLines.reduce((sum, fl) => {
                        const p = this.cart.find(prod => prod.id === fl.product_id) || this.searchResults.find(prod => prod.id === fl.product_id) || fl;
                        if (p && p.requires_permit) {
                            const qty = Number(fl.quantity) || 0;
                            const normalSub = (p.price || 0) * qty;
                            const normalVat = normalSub * ((p.tax_percent || 0) / 100);
                            return sum + (normalSub + normalVat);
                        }
                        return sum;
                    }, 0);

                    return paidControlled + freeControlled;
                },

                get isQuotaExceeded() {
                    if (this.permitControlledTotal <= 0.001) return false;
                    if (!this.blockWhenExceeds) return false;
                    const rem = Number(this.permitForm.remaining_amount || 0);
                    return rem < (this.permitControlledTotal - 0.001);
                },

                get isPermitExpired() {
                    const status = String(this.permitForm.status || '').toUpperCase().trim();
                    if (status === 'EXPIRED' || status === 'SUSPENDED') {
                        return true;
                    }
                    if (this.extractionWarnings && this.extractionWarnings.some(w => /EXPIRED|SUSPENDED|has expired/i.test(String(w)))) {
                        if (status !== 'ACTIVE') {
                            return true;
                        }
                    }
                    if (this.permitForm.valid_to) {
                        const d = new Date();
                        const todayStr = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
                        if (this.permitForm.valid_to < todayStr) {
                            return true;
                        }
                    }
                    return false;
                },

                get isPermitDateInvalid() {
                    if (this.permitForm.valid_from && this.permitForm.valid_to) {
                        if (this.permitForm.valid_to < this.permitForm.valid_from) {
                            return true;
                        }
                    }
                    if (this.permitForm.valid_from) {
                        const d = new Date();
                        const todayStr = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
                        if (this.permitForm.valid_from > todayStr) {
                            return true; // Not yet effective
                        }
                    }
                    return false;
                },

                get todayDateStr() {
                    const d = new Date();
                    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
                },

                get isPermitVerifiedAndValid() {
                    if (this.permitControlledTotal <= 0) return true;
                    const cid = (this.permitForm.civil_id || '').trim();
                    const name = (this.permitForm.holder_name || '').trim();
                    const rem = this.permitForm.remaining_amount;
                    if (!cid || !/^\d{6,12}$/.test(cid) || !name || /\d/.test(name) || !/\p{L}/u.test(name) || rem === '' || rem === null || rem === undefined) return false;
                    if (isNaN(Number(rem)) || Number(rem) < 0) return false;
                    if (!this.permitForm.attested) return false;
                    if (this.isQuotaExceeded) return false;
                    if (this.isPermitExpired) return false;
                    if (this.isPermitDateInvalid) return false;
                    return true;
                },

                getPermitFieldError(field) {
                    if (this.permitFieldErrors) {
                        if (this.permitFieldErrors[field]) {
                            return this.permitFieldErrors[field];
                        }
                        if (this.permitFieldErrors['permit_verification.' + field]) {
                            return this.permitFieldErrors['permit_verification.' + field];
                        }
                    }
                    if (field === 'civil_id') {
                        const cid = (this.permitForm.civil_id || '').trim();
                        if (cid && !/^\d{6,12}$/.test(cid)) return 'Civil ID must be 6 to 12 digits.';
                    }
                    if (field === 'holder_name') {
                        const name = (this.permitForm.holder_name || '').trim();
                        if (name && (/\d/.test(name) || !/\p{L}/u.test(name))) {
                            return 'Holder name must contain letters only (numbers are not allowed).';
                        }
                    }
                    if (field === 'remaining_amount') {
                        const rem = this.permitForm.remaining_amount;
                        if (rem !== '' && rem !== null && (isNaN(Number(rem)) || Number(rem) < 0)) {
                            return 'Remaining quota must be a non-negative amount.';
                        }
                    }
                    if (field === 'valid_from' && this.permitForm.valid_from) {
                        if (this.permitForm.valid_from > this.todayDateStr) {
                            return 'Valid From date cannot be in the future.';
                        }
                    }
                    if (field === 'valid_to' && this.permitForm.valid_to) {
                        if (this.permitForm.valid_to < this.todayDateStr) {
                            return 'Permit Valid To date has expired.';
                        }
                        if (this.permitForm.valid_from && this.permitForm.valid_to < this.permitForm.valid_from) {
                            return 'Valid To date must be on or after Valid From.';
                        }
                    }
                    return null;
                },

                validatePermitForm() {
                    const errors = {};
                    const cid = (this.permitForm.civil_id || '').trim();
                    const name = (this.permitForm.holder_name || '').trim();
                    const rem = this.permitForm.remaining_amount;

                    if (!cid) {
                        errors.civil_id = 'Civil ID is required.';
                    } else if (!/^\d{6,12}$/.test(cid)) {
                        errors.civil_id = 'Civil ID must be 6 to 12 digits.';
                    }

                    if (!name) {
                        errors.holder_name = 'Holder name is required.';
                    } else if (/\d/.test(name) || !/\p{L}/u.test(name)) {
                        errors.holder_name = 'Holder name must contain letters only (numbers are not allowed).';
                    } else if (name.length > 150) {
                        errors.holder_name = 'Holder name must not exceed 150 characters.';
                    }

                    if (rem === '' || rem === null || rem === undefined) {
                        errors.remaining_amount = 'Remaining quota is required.';
                    } else if (isNaN(Number(rem)) || Number(rem) < 0) {
                        errors.remaining_amount = 'Remaining quota must be a non-negative amount.';
                    } else if (this.isQuotaExceeded) {
                        errors.remaining_amount = `Insufficient remaining quota (required: OMR ${this.permitControlledTotal.toFixed(3)}).`;
                    }

                    const todayStr = this.todayDateStr;
                    if (this.permitForm.valid_from && this.permitForm.valid_from > todayStr) {
                        errors.valid_from = 'Valid From date cannot be in the future.';
                    }
                    if (this.permitForm.valid_to && this.permitForm.valid_to < todayStr) {
                        errors.valid_to = 'Permit Valid To date has expired.';
                    } else if (this.permitForm.valid_from && this.permitForm.valid_to && this.permitForm.valid_to < this.permitForm.valid_from) {
                        errors.valid_to = 'Valid To date must be on or after Valid From.';
                    } else if (this.isPermitExpired) {
                        errors.valid_to = 'Permit is expired or suspended.';
                    }

                    if (!this.permitForm.attested) {
                        errors.attested = 'Please confirm you have verified these details on the Oman government website.';
                    }

                    this.permitFieldErrors = errors;
                    return Object.keys(errors).length === 0;
                },

                get permitState() {
                    if (this.isGrocery || this.permitControlledTotal <= 0) return 'NONE';
                    if (this.isQuotaExceeded) return 'EXCEEDED';
                    if (this.isPermitExpired) return 'EXPIRED';
                    return this.isPermitVerifiedAndValid ? 'VERIFIED' : 'REQUIRED';
                },

                get maskedCivil() {
                    const c = (this.permitForm.civil_id || '').trim();
                    return c ? '••••' + c.slice(-4) : '';
                },

                getLineError(item) {
                    const eq = Number(item.entered_qty ?? item.qty ?? 0);
                    if (!eq || !Number.isInteger(eq) || eq < 1) {
                        return 'Quantity must be a whole number of at least 1.';
                    }
                    if (item.is_stock_item !== false && item.stock !== undefined && this.getItemQty(item) > Number(item.stock)) {
                        return 'Cannot exceed available stock (' + item.stock + ')';
                    }
                    return null;
                },

                // Task 2: Block checkout if any CAN or other line has empty, zero or non-integer quantity
                get hasInvalidCanQty() {
                    return this.cart.some(item => {
                        const eq = Number(item.entered_qty ?? item.qty ?? 0);
                        if (item.uom_code === 'CAN' && (!item.qty || parseInt(item.qty, 10) < 1)) return true;
                        return !eq || !Number.isInteger(eq) || eq < 1;
                    });
                },

                get hasExceededStock() {
                    return this.cart.some(item => {
                        if (item.is_stock_item === false) return false;
                        const qty = this.getItemQty(item);
                        return item.stock !== undefined && qty > Number(item.stock);
                    });
                },

                get canProceedToPayment() {
                    if (this.cart.length === 0) return false;
                    if (this.hasInvalidCanQty) return false;
                    if (this.hasExceededStock) return false;
                    if (!this.isGrocery && this.permitControlledTotal > 0 && !this.isPermitVerifiedAndValid) return false;
                    return true;
                },

                setPermitTab(tab) {
                    this.permitTab = tab;
                },

                markFieldEdited(fieldName) {
                    if (this.permitFieldErrors && this.permitFieldErrors[fieldName]) {
                        const next = { ...this.permitFieldErrors };
                        delete next[fieldName];
                        this.permitFieldErrors = next;
                    }
                    if (this.screenshotToken && this.initialExtracted[fieldName] !== undefined) {
                        const current = String(this.permitForm[fieldName] ?? '').trim();
                        const initial = String(this.initialExtracted[fieldName] ?? '').trim();
                        if (current !== initial && !this.fieldsEdited.includes(fieldName)) {
                            this.fieldsEdited.push(fieldName);
                        }
                    }
                },

                blockNameNumbersKeydown(e) {
                    if (e.key && /^[0-9]$/.test(e.key) && !e.ctrlKey && !e.metaKey && !e.altKey) {
                        e.preventDefault();
                    }
                },

                sanitizeHolderName(e) {
                    const raw = String(e.target.value || '');
                    const clean = raw.replace(/[0-9]/g, '');
                    if (raw !== clean) {
                        e.target.value = clean;
                    }
                    this.permitForm.holder_name = clean;
                    this.markFieldEdited('holder_name');
                },

                handleScreenshotDrop(e) {
                    const files = e.dataTransfer.files;
                    if (files.length > 0) {
                        this.processScreenshotFile(files[0]);
                    }
                },

                handleScreenshotSelect(e) {
                    const files = e.target.files;
                    if (files.length > 0) {
                        this.processScreenshotFile(files[0]);
                    }
                },

                processScreenshotFile(file) {
                    const allowed = ['image/jpeg', 'image/png', 'image/webp'];
                    if (!allowed.includes(file.type)) {
                        this.extractionError = 'Unsupported file type. Please use a JPEG, PNG or WebP image.';
                        return;
                    }
                    if (file.size > 5 * 1024 * 1024) {
                        this.extractionError = 'The image is larger than 5 MB. Please upload a smaller screenshot.';
                        return;
                    }

                    this.resetExtractionState();
                    this.screenshotFile = file;
                    this.screenshotFileName = file.name;
                    this.screenshotFileSize = (file.size / 1024).toFixed(1) + ' KB';
                    this.screenshotPreviewUrl = URL.createObjectURL(file);

                    this.extractScreenshot();
                },

                resetExtractionState() {
                    if (this.extractionAbort) {
                        this.extractionAbort.abort();
                        this.extractionAbort = null;
                    }
                    if (this.screenshotPreviewUrl) {
                        URL.revokeObjectURL(this.screenshotPreviewUrl);
                    }
                    this.screenshotFile = null;
                    this.screenshotFileName = '';
                    this.screenshotFileSize = '';
                    this.screenshotPreviewUrl = null;
                    this.screenshotToken = null;
                    this.isExtracting = false;
                    this.extractionDone = false;
                    this.extractionError = null;
                    this.extractionWarnings = [];
                    this.extractionConfidence = null;
                    this.confidences = {};
                    this.rawSnippet = null;
                    this.initialExtracted = {};
                    this.fieldsEdited = [];
                },

                clearScreenshot() {
                    const hadExtracted = this.extractionDone;
                    this.resetExtractionState();
                    if (this.$refs.screenshotInput) {
                        this.$refs.screenshotInput.value = '';
                    }
                    if (hadExtracted) {
                        this.permitForm.civil_id = '';
                        this.permitForm.holder_name = '';
                        this.permitForm.permit_no = '';
                        this.permitForm.status = '';
                        this.permitForm.annual_limit = '';
                        this.permitForm.used_amount = '';
                        this.permitForm.remaining_amount = '';
                        this.permitForm.valid_from = '';
                        this.permitForm.valid_to = '';
                        this.permitForm.attested = false;
                    }
                },

                async extractScreenshot() {
                    if (!this.screenshotFile || this.isExtracting) return;

                    this.isExtracting = true;
                    this.extractionDone = false;
                    this.extractionError = null;
                    this.extractionWarnings = [];

                    const controller = new AbortController();
                    this.extractionAbort = controller;
                    let timedOut = false;
                    const timer = setTimeout(() => { timedOut = true; controller.abort(); }, 45000);

                    const formData = new FormData();
                    formData.append('screenshot', this.screenshotFile);

                    try {
                        const response = await fetch(this.extractUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken
                            },
                            body: formData,
                            signal: controller.signal
                        });

                        const data = await response.json();

                        if (response.ok && data.success) {
                            const f = data.fields || {};
                            const hasAnything = f.civil_id || f.holder_name || (f.remaining_amount !== null && f.remaining_amount !== undefined && f.remaining_amount !== '');

                            if (!hasAnything) {
                                this.extractionError = 'No permit details could be read from this image.';
                                return;
                            }

                            this.screenshotToken = data.screenshot_token;
                            this.extractionConfidence = data.overall_confidence;
                            this.confidences = data.confidences || {};
                            this.rawSnippet = data.raw_snippet;
                            this.extractionWarnings = Array.isArray(data.warnings) ? data.warnings : [];

                            this.permitForm.civil_id = f.civil_id || '';
                            this.permitForm.holder_name = f.holder_name || '';
                            this.permitForm.permit_no = f.permit_no || '';
                            this.permitForm.status = f.status || '';
                            this.permitForm.annual_limit = (f.annual_limit !== null && f.annual_limit !== undefined && f.annual_limit !== '') ? Number(f.annual_limit).toFixed(3) : '';
                            this.permitForm.used_amount = (f.used_amount !== null && f.used_amount !== undefined && f.used_amount !== '') ? Number(f.used_amount).toFixed(3) : '';
                            this.permitForm.remaining_amount = (f.remaining_amount !== null && f.remaining_amount !== undefined && f.remaining_amount !== '') ? Number(f.remaining_amount).toFixed(3) : '';
                            this.permitForm.valid_from = f.valid_from || '';
                            this.permitForm.valid_to = f.valid_to || '';
                            if (f.verified_at) this.permitForm.verified_at = f.verified_at;

                            this.permitForm.attested = false;
                            this.permitForm.entry_method = 'SCREENSHOT';
                            this.initialExtracted = { ...this.permitForm };
                            this.fieldsEdited = [];
                            this.extractionDone = true;
                        } else {
                            this.extractionError = data.error || (data.errors ? Object.values(data.errors).flat().join(' ') : 'Extraction failed.');
                        }
                    } catch (err) {
                        if (err.name === 'AbortError') {
                            if (timedOut) {
                                this.extractionError = 'Reading the screenshot took too long.';
                            } else {
                                return;
                            }
                        } else {
                            this.extractionError = 'Connection error during extraction: ' + err.message;
                        }
                    } finally {
                        clearTimeout(timer);
                        if (this.extractionAbort === controller) {
                            this.extractionAbort = null;
                            this.isExtracting = false;
                        }
                    }
                },

                formatAmountField(fieldName) {
                    const val = this.permitForm[fieldName];
                    if (val !== '' && val !== null && val !== undefined) {
                        const num = parseFloat(val);
                        if (!isNaN(num)) {
                            this.permitForm[fieldName] = num.toFixed(3);
                        }
                    }
                },

                async checkShiftReuse() {
                    const cid = (this.permitForm.civil_id || '').trim();
                    if (!cid) return;

                    try {
                        const response = await fetch(`${this.permitLookupUrl}?civil_id=${encodeURIComponent(cid)}`, {
                            headers: { 'Accept': 'application/json' }
                        });
                        const data = await response.json();

                        if (data.success && data.found && data.verification) {
                            const v = data.verification;
                            this.permitForm.holder_name = v.holder_name;
                            this.permitForm.permit_no = v.permit_no || '';
                            this.permitForm.status = v.status || '';
                            this.permitForm.annual_limit = v.annual_limit;
                            this.permitForm.used_amount = v.used_amount;
                            this.permitForm.remaining_amount = v.remaining_amount;
                            this.permitForm.valid_from = v.valid_from || '';
                            this.permitForm.valid_to = v.valid_to || '';
                            this.permitForm.verified_at = v.verified_at;
                            this.permitForm.attested = true;
                        }
                    } catch (e) {
                        // Ignore lookup errors
                    }
                },

                savePermitVerification() {
                    if (this.isExtracting) return;
                    if (!this.validatePermitForm() || !this.isPermitVerifiedAndValid) return;
                    this.showPermitModal = false;
                },

                setPaymentMethod(method) {
                    this.paymentMethod = method;
                    this.checkoutError = null;
                    this.paymentFieldErrors = {};
                    if (method === 'CASH') {
                        this.cashTendered = Number(this.grandTotal.toFixed(3));
                        this.cardTendered = 0;
                    } else if (method === 'CARD') {
                        this.cashTendered = 0;
                        this.cardTendered = Number(this.grandTotal.toFixed(3));
                    }
                },

                openPaymentModal() {
                    if (!this.canProceedToPayment) {
                        if (this.permitState === 'REQUIRED') this.showPermitModal = true;
                        return;
                    }
                    this.paymentMethod = 'CASH';
                    this.cashTendered = Number(this.grandTotal.toFixed(3));
                    this.cardTendered = 0;
                    this.checkoutError = null;
                    this.paymentFieldErrors = {};
                    this.showPaymentModal = true;
                },

                get changeDue() {
                    const cash = Number(this.cashTendered);
                    return (isNaN(cash) ? 0 : cash) - this.grandTotal;
                },

                get cashPaymentError() {
                    if (this.paymentFieldErrors['payment.cash_amount']) return this.paymentFieldErrors['payment.cash_amount'];
                    if (this.paymentMethod !== 'CASH') return null;
                    if (this.cashTendered === '' || this.cashTendered === null || isNaN(Number(this.cashTendered))) {
                        return 'Cash tendered is required.';
                    }
                    const cash = Number(this.cashTendered);
                    if (cash < 0) return 'Cash amount cannot be negative.';
                    if (Math.round(cash * 1000) < Math.round(this.grandTotal * 1000)) {
                        return 'Cash tendered must be at least OMR ' + this.grandTotal.toFixed(3) + '.';
                    }
                    return null;
                },

                get splitCashError() {
                    if (this.paymentFieldErrors['payment.cash_amount']) return this.paymentFieldErrors['payment.cash_amount'];
                    if (this.paymentMethod !== 'SPLIT') return null;
                    if (this.cashTendered !== '' && this.cashTendered !== null && (isNaN(Number(this.cashTendered)) || Number(this.cashTendered) < 0)) {
                        return 'Cash amount cannot be negative.';
                    }
                    return null;
                },

                get splitCardError() {
                    if (this.paymentFieldErrors['payment.card_amount']) return this.paymentFieldErrors['payment.card_amount'];
                    if (this.paymentMethod !== 'SPLIT') return null;
                    if (this.cardTendered !== '' && this.cardTendered !== null && (isNaN(Number(this.cardTendered)) || Number(this.cardTendered) < 0)) {
                        return 'Card amount cannot be negative.';
                    }
                    return null;
                },

                get splitTotalError() {
                    if (this.paymentMethod !== 'SPLIT' || this.splitCashError || this.splitCardError) return null;
                    const cash = Number(this.cashTendered || 0);
                    const card = Number(this.cardTendered || 0);
                    if (Math.round((cash + card) * 1000) < Math.round(this.grandTotal * 1000)) {
                        return 'Combined Cash + Card must be at least OMR ' + this.grandTotal.toFixed(3) + '.';
                    }
                    return null;
                },

                get cardRefError() {
                    if (this.paymentFieldErrors['payment.card_reference']) return this.paymentFieldErrors['payment.card_reference'];
                    if ((this.cardRefInput || '').length > 100) return 'Card approval reference must not exceed 100 characters.';
                    return null;
                },

                get isTenderValid() {
                    if (this.cardRefError) return false;
                    const dueFils = Math.round(this.grandTotal * 1000);
                    if (this.paymentMethod === 'CASH') {
                        if (this.cashTendered === '' || this.cashTendered === null || isNaN(Number(this.cashTendered))) return false;
                        const cash = Number(this.cashTendered);
                        return cash >= 0 && Math.round(cash * 1000) >= dueFils;
                    }
                    if (this.paymentMethod === 'CARD') {
                        return true;
                    }
                    if (this.paymentMethod === 'SPLIT') {
                        const cash = Number(this.cashTendered === '' || this.cashTendered === null ? 0 : this.cashTendered);
                        const card = Number(this.cardTendered === '' || this.cardTendered === null ? 0 : this.cardTendered);
                        if (isNaN(cash) || isNaN(card) || cash < 0 || card < 0) return false;
                        return Math.round((cash + card) * 1000) >= dueFils;
                    }
                    return false;
                },

                async executeCheckout() {
                    if (!this.isTenderValid || this.isSubmittingCheckout) return;

                    this.isSubmittingCheckout = true;
                    this.checkoutError = null;
                    this.paymentFieldErrors = {};
                    this.permitFieldErrors = {};

                    const cashVal = Number(this.cashTendered || 0);
                    const cardVal = Number(this.cardTendered || 0);

                    // Checkout payload sends quantity as whole number, entered units, and customer ID
                    const payload = {
                        cart: this.cart.map(item => ({
                            product_id: item.id,
                            quantity: Number(item.qty),
                            entered_quantity: Number(item.entered_qty || 1),
                            entered_uom_id: item.entered_uom_id || null,
                            conversion_factor: item.conversion_factor || 1,
                            unit: item.unit || 'BASE',
                            unit_price: item.unit_price || item.price
                        })),
                        customer_id: this.selectedCustomer?.id || null,
                        payment: {
                            method: this.paymentMethod,
                            cash_amount: this.paymentMethod === 'CARD' ? 0 : (isNaN(cashVal) ? 0 : cashVal),
                            card_amount: this.paymentMethod === 'CASH' ? 0 : (this.paymentMethod === 'CARD' ? Number(this.grandTotal.toFixed(3)) : (isNaN(cardVal) ? 0 : cardVal)),
                            card_reference: (this.cardRefInput || '').trim() || null,
                        },
                        counter_id: this.counterId,
                        sale_channel: this.isGrocery ? 'GROCERY' : 'RETAIL',
                        buyer_name: this.isGrocery ? (this.buyerName || null) : null,
                        buyer_vat_no: this.isGrocery ? (this.buyerVatNo || null) : null,
                        civil_id: (!this.isGrocery && this.permitControlledTotal > 0) ? this.permitForm.civil_id : null,
                        permit_verification: (!this.isGrocery && this.permitControlledTotal > 0) ? {
                            civil_id: this.permitForm.civil_id,
                            holder_name: this.permitForm.holder_name,
                            permit_no: this.permitForm.permit_no || null,
                            status: this.permitForm.status || null,
                            annual_limit: (this.permitForm.annual_limit !== '' && this.permitForm.annual_limit !== null) ? Number(this.permitForm.annual_limit) : null,
                            used_amount: (this.permitForm.used_amount !== '' && this.permitForm.used_amount !== null) ? Number(this.permitForm.used_amount) : null,
                            remaining_amount: (this.permitForm.remaining_amount !== '' && this.permitForm.remaining_amount !== null) ? Number(this.permitForm.remaining_amount) : null,
                            valid_from: this.permitForm.valid_from || null,
                            valid_to: this.permitForm.valid_to || null,
                            verified_at: this.permitForm.verified_at,
                            entry_method: this.screenshotToken ? 'SCREENSHOT' : 'MANUAL',
                            screenshot_token: this.screenshotToken,
                            extraction_confidence: this.extractionConfidence,
                            fields_edited_after_extraction: this.fieldsEdited,
                            attested: this.permitForm.attested,
                        } : null
                    };

                    try {
                        const response = await fetch(this.checkoutUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken
                            },
                            body: JSON.stringify(payload)
                        });

                        const data = await response.json();

                        if (response.ok && data.success && data.receipt_url) {
                            if (this.isGrocery) {
                                const receiptWindow = window.open(data.receipt_url, '_blank');
                                if (!receiptWindow || receiptWindow.closed || typeof receiptWindow.closed === 'undefined') {
                                    window.location.href = data.receipt_url;
                                    return;
                                }
                                this.cart = [];
                                this.selectedCustomer = null;
                                this.buyerName = '';
                                this.buyerVatNo = '';
                                this.paidAmount = 0;
                                this.paymentCashReceived = '';
                                this.paymentReference = '';
                                this.showPaymentModal = false;
                                this.isSubmittingCheckout = false;
                                this.appliedPromotion = null;
                                this.executeSearch(false);
                                this.triggerToast('Grocery sale #' + (data.receipt_no || '') + ' completed. Receipt opened in new tab.', 'success');
                            } else {
                                window.location.href = data.receipt_url;
                            }
                        } else {
                            if (data.errors && typeof data.errors === 'object') {
                                const payErrs = {};
                                const permitErrs = {};
                                Object.entries(data.errors).forEach(([k, v]) => {
                                    const msg = Array.isArray(v) ? v[0] : String(v);
                                    if (k.startsWith('payment.')) {
                                        payErrs[k] = msg;
                                    } else {
                                        permitErrs[k] = msg;
                                    }
                                });
                                this.paymentFieldErrors = payErrs;
                                this.permitFieldErrors = permitErrs;
                            }
                            this.checkoutError = 'Checkout failed: ' + (data.error || (data.errors ? Object.values(data.errors).flat().join(' ') : 'Unknown error.'));
                            this.isSubmittingCheckout = false;
                        }
                    } catch (err) {
                        this.checkoutError = 'System error during checkout: ' + err.message;
                        this.isSubmittingCheckout = false;
                    }
                }
    });

    window.posBillingSystem = createPosBillingSystem;

    if (window.Alpine) {
        window.Alpine.data('posBillingSystem', createPosBillingSystem);
    }
    document.addEventListener('alpine:init', () => {
        if (window.Alpine) {
            window.Alpine.data('posBillingSystem', createPosBillingSystem);
        }
    });
})();