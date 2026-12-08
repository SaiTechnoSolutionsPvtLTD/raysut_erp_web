<?php

namespace App\Http\Controllers\Sales\Retail;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Counter;
use App\Models\PermitVerification;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RetailSale;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Services\Permit\PermitScreenshotExtractor;
use App\Services\Permit\PermitVerificationService;
use App\Services\PosCheckoutService;
use App\Services\PromotionService;
use App\Services\ShiftService;
use App\Services\StockAvailabilityService;
use App\Services\StockLedgerService;
use App\Support\QuantityFormatter;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    protected ShiftService $shiftService;
    protected StockLedgerService $stockLedgerService;

    public function __construct(ShiftService $shiftService, StockLedgerService $stockLedgerService)
    {
        $this->shiftService = $shiftService;
        $this->stockLedgerService = $stockLedgerService;
    }

    public function terminal(Request $request, PosCheckoutService $checkoutService)
    {
        $this->authorize('create', RetailSale::class);

        $user = auth()->user();
        $currentShift = $this->shiftService->getCurrentShift($user);
        $counter = $currentShift?->counter;
        if (! $counter && $user->hasRole('Super Admin')) {
            $counter = Counter::where('sales_channel', 'RETAIL')->where('is_active', true)->first()
                ?? Counter::where('is_active', true)->first();
        }

        $saleWarehouse = $checkoutService->resolveSaleWarehouse($counter, $counter?->branch_id);

        $categories = Cache::remember('retail_pos_categories_list_v2', 600, function () {
            return ProductCategory::with('parent')
                ->where('is_active', true)
                ->orderBy('category_name')
                ->get()
                ->filter(fn ($c) => ! $c->isGroceryAllowed() && ! $c->isEcommerceAllowed())
                ->pluck('category_name')
                ->values()
                ->toArray();
        });

        $taxRates = Cache::remember('pos_tax_rates', 600, function () {
            return TaxVatRate::where('is_active', true)->get();
        });

        $uoms = Cache::remember('pos_uoms', 600, function () {
            return Uom::all();
        });

        return view('sales.retail.pos.terminal', compact('currentShift', 'counter', 'saleWarehouse', 'categories', 'taxRates', 'uoms'));
    }

    /**
     * Debounced product search for POS terminal (max 30 results).
     */
    public function searchProducts(Request $request, PosCheckoutService $checkoutService, StockAvailabilityService $availabilityService)
    {
        $this->authorize('create', RetailSale::class);

        $query = trim((string) $request->input('q', ''));
        $category = trim((string) $request->input('category', ''));

        // Requirement: search respects 2-character minimum unless browsing a specific category
        if (strlen($query) < 2 && empty($category)) {
            return response()->json([]);
        }

        $user = auth()->user();
        $currentShift = $this->shiftService->getCurrentShift($user);
        $counter = $currentShift?->counter;
        if (! $counter && $user->hasRole('Super Admin')) {
            $counter = Counter::where('sales_channel', 'RETAIL')->where('is_active', true)->first()
                ?? Counter::where('is_active', true)->first();
        }
        $saleWarehouse = $checkoutService->resolveSaleWarehouse($counter, $counter?->branch_id);

        $categoriesMap = Cache::remember('retail_pos_categories_map_v2', 600, function () {
            return ProductCategory::with('parent')->get()->keyBy('category_id');
        });

        // Retail POS excludes grocery and e-commerce categories
        $excludedCatIds = $categoriesMap->filter(function ($c) {
            return $c->isGroceryAllowed() || $c->isEcommerceAllowed();
        })->keys()->toArray();

        $productsQuery = Product::with([
            'pricingTiers',
            'baseUom',
            'uomConversions.fromUom',
            'uomConversions.toUom',
        ])
            ->where('is_active', true);

        if (! empty($excludedCatIds)) {
            $productsQuery->whereNotIn('category_id', $excludedCatIds);
        }

        if (! empty($category) && $category !== 'ALL') {
            $matchingCatIds = $categoriesMap->filter(function ($c) use ($category, $excludedCatIds) {
                return strcasecmp($c->category_name, $category) === 0
                    && ! in_array($c->category_id, $excludedCatIds);
            })->keys()->toArray();

            if (! empty($matchingCatIds)) {
                $productsQuery->whereIn('category_id', $matchingCatIds);
            } else {
                return response()->json([]);
            }
        }

        if (strlen($query) >= 2) {
            $productsQuery->where(function ($q) use ($query) {
                $q->where('barcode', $query)
                    ->orWhere('sku_code', $query)
                    ->orWhere('barcode', 'like', "{$query}%")
                    ->orWhere('sku_code', 'like', "{$query}%")
                    ->orWhere('product_name', 'like', "%{$query}%");
            });
        }

        $offset = max(0, (int) $request->input('offset', 0));
        $limit = min(50, max(1, (int) $request->input('limit', 30)));
        $products = $productsQuery->skip($offset)->limit($limit)->get();

        return response()->json($this->shapeProductsPayload($products, $saleWarehouse, $availabilityService));
    }

    /**
     * Single indexed product lookup by barcode or SKU.
     */
    public function barcodeProduct(string $code, Request $request, PosCheckoutService $checkoutService, StockAvailabilityService $availabilityService)
    {
        $this->authorize('create', RetailSale::class);

        $code = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $code));
        if (empty($code)) {
            return response()->json(['error' => 'Invalid barcode.'], 400);
        }

        $user = auth()->user();
        $currentShift = $this->shiftService->getCurrentShift($user);
        $counter = $currentShift?->counter;
        if (! $counter && $user->hasRole('Super Admin')) {
            $counter = Counter::where('sales_channel', 'RETAIL')->where('is_active', true)->first()
                ?? Counter::where('is_active', true)->first();
        }
        $saleWarehouse = $checkoutService->resolveSaleWarehouse($counter, $counter?->branch_id);

        $product = Product::with([
            'pricingTiers',
            'baseUom',
            'uomConversions.fromUom',
            'uomConversions.toUom',
        ])
            ->where('is_active', true)
            ->where(function ($q) use ($code) {
                $q->where('barcode', $code)
                    ->orWhere('sku_code', $code);
            })
            ->first();

        if (! $product) {
            return response()->json(['error' => "Barcode or SKU '{$code}' not found."], 404);
        }

        $categoriesMap = Cache::remember('retail_pos_categories_map_v2', 600, function () {
            return ProductCategory::with('parent')->get()->keyBy('category_id');
        });

        $cat = $categoriesMap->get($product->category_id);
        if ($cat && ($cat->isGroceryAllowed() || $cat->isEcommerceAllowed())) {
            return response()->json([
                'error' => "Product '{$product->product_name}' is a grocery/e-commerce product and cannot be sold on the Retail Liquor terminal. Please use the Grocery Billing Terminal.",
            ], 422);
        }

        $payload = $this->shapeProductsPayload(collect([$product]), $saleWarehouse, $availabilityService);

        return response()->json($payload[0]);
    }

    /**
     * Search customers for POS terminal (max 20, debounced).
     */
    public function searchCustomers(Request $request)
    {
        $this->authorize('create', RetailSale::class);

        $q = trim((string) $request->input('q', ''));
        $query = \App\Models\Customer::query()->where('is_active', true);

        if (strlen($q) >= 1) {
            $query->where(function ($w) use ($q) {
                $w->where('customer_code', $q)
                    ->orWhere('phone', $q)
                    ->orWhere('customer_code', 'like', "{$q}%")
                    ->orWhere('phone', 'like', "{$q}%")
                    ->orWhere('customer_name', 'like', "%{$q}%");
            });
        }

        $customers = $query->orderBy('customer_name')
            ->limit(20)
            ->get(['customer_id', 'customer_code', 'customer_name', 'phone', 'customer_type']);

        return response()->json($customers);
    }

    /**
     * Quick-create a retail customer from POS terminal modal.
     */
    public function quickCreateCustomer(Request $request)
    {
        $this->authorize('create', RetailSale::class);

        $validated = $request->validate([
            'customer_name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:30',
        ], [
            'customer_name.required' => 'Customer full name is required.',
            'customer_name.max' => 'Customer full name must not exceed 150 characters.',
            'phone.max' => 'Phone number must not exceed 30 characters.',
        ]);

        $code = 'CUST-RET-' . strtoupper(\Illuminate\Support\Str::random(6));

        $customer = \App\Models\Customer::create([
            'customer_code' => $code,
            'customer_name' => trim($validated['customer_name']),
            'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            'customer_type' => 'RETAIL',
            'customer_segment' => 'RETAIL',
            'credit_limit' => 0,
            'credit_status' => 'ACTIVE',
            'is_active' => true,
        ]);

        return response()->json([
            'success' => true,
            'customer' => [
                'customer_id' => $customer->customer_id,
                'customer_code' => $customer->customer_code,
                'customer_name' => $customer->customer_name,
                'phone' => $customer->phone,
                'customer_type' => $customer->customer_type,
            ],
        ]);
    }

    /**
     * Shape products with live stock totals and whole-number formatting.
     */
    protected function shapeProductsPayload($products, ?Warehouse $saleWarehouse, StockAvailabilityService $availabilityService): array
    {
        if ($products->isEmpty()) {
            return [];
        }

        $categoriesMap = Cache::remember('retail_pos_categories_map_v2', 600, function () {
            return ProductCategory::with('parent')->get()->keyBy('category_id');
        });
        $taxRatesMap = Cache::remember('pos_tax_rates_map', 600, function () {
            return TaxVatRate::all()->keyBy('tax_rate_id');
        });
        $uomsMap = Cache::remember('pos_uoms_map', 600, function () {
            return Uom::all()->keyBy('uom_id');
        });

        $productIds = $products->pluck('product_id')->toArray();
        $today = now()->toDateString();
        $saleWhId = $saleWarehouse?->warehouse_id;

        // Grouped warehouse stock calculation in ONE query
        $rawStocks = \Illuminate\Support\Facades\DB::table('warehouse_stock')
            ->join('stock_batches', 'warehouse_stock.batch_id', '=', 'stock_batches.batch_id')
            ->join('warehouses', 'warehouse_stock.warehouse_id', '=', 'warehouses.warehouse_id')
            ->whereIn('warehouse_stock.product_id', $productIds)
            ->where('warehouses.is_active', true)
            ->selectRaw("
                warehouse_stock.product_id,
                warehouses.warehouse_id,
                warehouses.warehouse_name,
                warehouses.warehouse_type,
                stock_batches.duty_status,
                SUM(warehouse_stock.quantity_available) as qty
            ")
            ->where(function ($q) use ($today) {
                $q->whereNull('stock_batches.expiry_date')
                    ->orWhere('stock_batches.expiry_date', '>=', $today);
            })
            ->groupBy(
                'warehouse_stock.product_id',
                'warehouses.warehouse_id',
                'warehouses.warehouse_name',
                'warehouses.warehouse_type',
                'stock_batches.duty_status'
            )
            ->get();

        $stockAggregates = [];
        foreach ($productIds as $pid) {
            $stockAggregates[$pid] = [
                'stock' => 0,
                'other_stock' => 0,
                'bonded_stock' => 0,
                'other_warehouses' => [],
            ];
        }

        foreach ($rawStocks as $row) {
            $pid = $row->product_id;
            $qty = (float) $row->qty;
            if ($qty <= 0) continue;

            $isSaleWh = $saleWhId && (int)$row->warehouse_id === (int)$saleWhId;
            $isBonded = ($row->warehouse_type === 'DUTY_FREE_BONDED' || $row->duty_status !== 'DUTY_PAID');

            if ($isBonded) {
                $stockAggregates[$pid]['bonded_stock'] += $qty;
            } elseif ($isSaleWh) {
                $stockAggregates[$pid]['stock'] += $qty;
            } else {
                $stockAggregates[$pid]['other_stock'] += $qty;
                $whName = $row->warehouse_name;
                $stockAggregates[$pid]['other_warehouses'][$whName] = ($stockAggregates[$pid]['other_warehouses'][$whName] ?? 0) + $qty;
            }
        }

        $uomService = app(\App\Services\UomConversionService::class);

        return $products->map(function ($p) use ($stockAggregates, $categoriesMap, $taxRatesMap, $uomsMap, $uomService) {
            $cat = $categoriesMap->get($p->category_id);
            $tax = $taxRatesMap->get($p->tax_rate_id);
            $uom = $uomsMap->get($p->base_uom_id);

            // Populate in-memory relations to prevent any lazy loading queries
            $p->setRelation('category', $cat);
            $p->setRelation('taxRate', $tax);
            $p->setRelation('baseUom', $uom);

            $retailTier = $p->pricingTiers->where('price_tier', 'RETAIL')->first();
            $retailPrice = $retailTier ? $retailTier->unit_price : ($p->pricingTiers->first()?->unit_price ?? 1.000);

            $agg = $stockAggregates[$p->product_id] ?? ['stock' => 0, 'other_stock' => 0, 'bonded_stock' => 0, 'other_warehouses' => []];
            $stockInt = (int) round($agg['stock']);
            $otherStockInt = (int) round($agg['other_stock']);
            $bondedStockInt = (int) round($agg['bonded_stock']);

            $otherStockWhName = null;
            if (! empty($agg['other_warehouses'])) {
                arsort($agg['other_warehouses']);
                $otherStockWhName = array_key_first($agg['other_warehouses']);
            }

            // Carton conversion metadata for POS unit toggle
            $cartonConv = $uomService->getCartonConversion($p);
            $hasCarton = ! empty($cartonConv) && ! empty($cartonConv['carton_factor']) && (float) $cartonConv['carton_factor'] > 1.0;
            $cartonUomId = $hasCarton ? ($cartonConv['carton_uom']?->uom_id ?? $cartonConv['uom_id'] ?? null) : null;
            $rawCartonCode = $hasCarton ? ($cartonConv['carton_uom']?->uom_code ?? 'CTN') : null;
            $isLiquorBeverage = in_array(strtoupper($uom?->uom_code ?? ''), ['BTL', 'CAN'])
                || in_array(strtoupper($cat?->category_name ?? ''), ['BEER', 'LIQUOR', 'WINE']);
            $cartonDisplayCode = ($rawCartonCode === 'CSE' || $rawCartonCode === 'CAS' || $isLiquorBeverage) ? 'CAS' : 'CTN';
            $cartonUomCode = $rawCartonCode;
            $cartonFactor = $hasCarton ? (int) round((float) $cartonConv['carton_factor']) : 1;

            $cartonTier = $p->pricingTiers->where('price_tier', 'CARTON')->first();
            $cartonPrice = $cartonTier ? (float) $cartonTier->unit_price : round($retailPrice * $cartonFactor, 3);

            return [
                'id' => $p->product_id,
                'name' => $p->product_name,
                'sku' => $p->sku_code,
                'barcode' => $p->barcode ?? '',
                'category' => $cat?->category_name ?? 'General',
                'uom_code' => $uom?->uom_code ?? 'PCS',
                'uom_name' => $uom?->uom_name ?? 'Pieces',
                'price' => (float) $retailPrice,
                'tax_rate_id' => $p->tax_rate_id,
                'tax_name' => $tax?->tax_name ?? 'Zero-Rated VAT',
                'tax_percent' => (float) ($tax?->rate_percent ?? 0.0),
                'requires_permit' => (bool) $p->requiresPermit($cat?->category_name),
                'stock' => $stockInt,
                'other_stock' => $otherStockInt,
                'other_stock_warehouse' => $otherStockWhName,
                'bonded_stock' => $bondedStockInt,
                'is_stock_item' => (bool) $p->is_stock_item,
                'stock_formatted' => QuantityFormatter::formatCompact($stockInt, $p),
                'other_stock_formatted' => QuantityFormatter::formatCompact($otherStockInt, $p),
                'has_carton' => $hasCarton,
                'carton_uom_id' => $cartonUomId,
                'carton_uom_code' => $cartonUomCode,
                'carton_display_code' => $cartonDisplayCode,
                'carton_factor' => $cartonFactor,
                'carton_price' => $cartonPrice,
            ];
        })->values()->toArray();
    }

    /**
     * Stock availability across all active warehouses and retail shops for a product.
     */
    public function stockAvailability(Request $request, StockAvailabilityService $availabilityService)
    {
        $this->authorize('create', RetailSale::class);

        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,product_id',
        ]);

        $product = Product::findOrFail((int) $validated['product_id']);
        $categoriesMap = Cache::remember('retail_pos_categories_map_v2', 600, function () {
            return ProductCategory::with('parent')->get()->keyBy('category_id');
        });
        $cat = $categoriesMap->get($product->category_id);
        if ($cat && ($cat->isGroceryAllowed() || $cat->isEcommerceAllowed())) {
            return response()->json(['error' => 'Grocery/e-commerce products cannot be queried from the retail liquor terminal.'], 422);
        }

        $locations = $availabilityService->locationsForProduct((int) $validated['product_id']);

        return response()->json($locations);
    }

    /**
     * Check if a valid verification already exists in the current shift for this Civil ID.
     */
    public function lookupPermit(Request $request, PermitVerificationService $verificationService)
    {
        $this->authorize('viewAny', PermitVerification::class);

        $civilId = trim((string) $request->input('civil_id'));
        if (empty($civilId)) {
            return response()->json([
                'success' => false,
                'message' => 'Civil ID parameter is required.',
            ], 422);
        }

        $shift = $this->shiftService->getCurrentShift(auth()->user());
        $shiftId = $shift?->shift_id ?? 0;

        $reusable = $verificationService->findReusableVerification($civilId, $shiftId, 0.000);

        if ($reusable) {
            return response()->json([
                'success' => true,
                'found' => true,
                'is_reusable' => true,
                'verification' => [
                    'civil_id' => $reusable->civil_id,
                    'holder_name' => $reusable->holder_name,
                    'permit_no' => $reusable->permit_no,
                    'annual_limit' => (float) $reusable->annual_limit,
                    'used_amount' => (float) $reusable->used_amount,
                    'remaining_amount' => (float) $reusable->remaining_amount,
                    'valid_from' => $reusable->valid_from?->format('Y-m-d'),
                    'valid_to' => $reusable->valid_to?->format('Y-m-d'),
                    'verified_at' => $reusable->verified_at?->format('Y-m-d H:i:s'),
                ],
            ]);
        }

        return response()->json([
            'success' => true,
            'found' => false,
            'message' => 'No prior verification found in this shift. Please enter or upload permit details.',
        ]);
    }

    /**
     * Upload screenshot, store on private disk, strip EXIF, and run AI/OCR extraction.
     */
    public function extractPermitScreenshot(
        Request $request,
        PermitVerificationService $verificationService,
        PermitScreenshotExtractor $extractor
    ) {
        $this->authorize('create', RetailSale::class);

        $request->validate([
            'screenshot' => 'required|file|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $user = auth()->user();
        $shift = $this->shiftService->getCurrentShift($user);
        $branchId = $shift?->branch_id ?? $user->default_branch_id ?? 1;

        $file = $request->file('screenshot');

        try {
            // 1. Store securely on private disk & strip EXIF
            $stored = $verificationService->storeScreenshot($file, $branchId);

            // 2. Extract permit data
            $result = $extractor->extract($file);

            // 3. Log audit event
            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Retail & Wholesale Sales',
                'action' => 'PERMIT_SCREENSHOT_EXTRACTED',
                'record_table' => 'permit_verifications',
                'record_id' => 0,
                'details_json' => [
                    'entry_method' => 'SCREENSHOT',
                    'confidence' => $result->overallConfidence,
                ],
                'ip_address' => request()->ip(),
            ]);

            $responseData = [
                'fields' => $result->fields,
                'confidences' => $result->confidences,
                'overall_confidence' => $result->overallConfidence,
                'raw_snippet' => $result->rawSnippet,
                'screenshot_token' => $stored['token'],
                'screenshot_path' => $stored['path'],
                'low_confidence_fields' => array_keys(array_filter($result->confidences, fn ($conf) => (float) $conf < (float) config('rmsc.permit_min_confidence', 0.8))),
                'error' => $result->errorMessage,
                'warnings' => $result->warnings,
                'driver' => $result->driver,
            ];

            return response()->json(array_merge([
                'success' => $result->success,
                'data' => $responseData,
            ], $responseData), $result->success ? 200 : 422);
        } catch (ValidationException $ve) {
            return response()->json([
                'success' => false,
                'error' => $ve->getMessage(),
                'errors' => $ve->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Screenshot extraction failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Preview promotions for the current cart without persisting.
     */
    public function promotionsPreview(Request $request, PromotionService $promotionService)
    {
        $this->authorize('create', RetailSale::class);

        $validated = $request->validate([
            'cart' => 'present|array',
            'cart.*.product_id' => 'required|integer|exists:products,product_id',
            'cart.*.quantity' => 'required|integer|min:1',
            'cart.*.unit_price' => 'nullable|numeric|min:0',
            'branch_id' => 'nullable|integer',
        ], [
            'cart.*.quantity.integer' => 'Quantity must be a whole number.',
        ]);

        $user = auth()->user();
        $shift = $this->shiftService->getCurrentShift($user);
        $branchId = $shift?->branch_id ?? $validated['branch_id'] ?? $user->default_branch_id ?? 1;

        $evaluation = $promotionService->evaluate($validated['cart'] ?? [], [
            'branch_id' => $branchId,
            'date' => now()->toDateString(),
        ]);

        return response()->json([
            'success' => true,
            'lines' => $evaluation['lines'],
            'free_lines' => $evaluation['free_lines'],
            'applied' => $evaluation['applied'],
            'discount_total' => $evaluation['discount_total'],
        ]);
    }

    public function checkout(Request $request, PosCheckoutService $checkoutService)
    {
        $this->authorize('create', RetailSale::class);

        $validated = $request->validate([
            'cart' => 'required|array|min:1',
            'cart.*.product_id' => 'required|integer|exists:products,product_id',
            'cart.*.quantity' => 'required|integer|min:1',
            'cart.*.batch_id' => 'nullable|integer',
            'cart.*.entered_uom_id' => 'nullable|integer',
            'cart.*.entered_quantity' => 'nullable|integer|min:1',
            'cart.*.unit' => 'nullable|string',
            'payment' => 'required|array',
            'payment.method' => 'required|string|in:CASH,CARD,SPLIT',
            'payment.cash_amount' => 'nullable|numeric|min:0',
            'payment.card_amount' => 'nullable|numeric|min:0',
            'payment.card_reference' => 'nullable|string|max:100',
            'civil_id' => 'nullable|string|max:50',
            'permit_verification' => 'nullable|array',
            'permit' => 'nullable|array',
            'customer_id' => 'nullable|integer|exists:customers,customer_id',
            'counter_id' => 'nullable|integer|exists:counters,counter_id',
            'warehouse_id' => 'nullable|integer|exists:warehouses,warehouse_id',
            'buyer_name' => 'nullable|string|max:150',
            'buyer_vat_no' => 'nullable|string|max:30',
        ], [
            'cart.required' => 'Please add at least one product to the cart.',
            'cart.min' => 'Please add at least one product to the cart.',
            'cart.*.product_id.exists' => 'Selected product could not be found.',
            'cart.*.quantity.integer' => 'Quantity must be a whole number.',
            'cart.*.quantity.min' => 'Quantity must be at least 1.',
            'cart.*.entered_quantity.integer' => 'Quantity must be a whole number.',
            'cart.*.entered_quantity.min' => 'Quantity must be at least 1.',
            'payment.method.required' => 'Please select a payment method.',
            'payment.method.in' => 'Payment method must be Cash, Card, or Split.',
            'payment.cash_amount.numeric' => 'Cash amount must be a valid number.',
            'payment.cash_amount.min' => 'Cash amount cannot be negative.',
            'payment.card_amount.numeric' => 'Card amount must be a valid number.',
            'payment.card_amount.min' => 'Card amount cannot be negative.',
            'payment.card_reference.max' => 'Card approval reference must not exceed 100 characters.',
        ]);

        $user = auth()->user();
        $counter = null;

        if (! empty($validated['counter_id'])) {
            $counter = Counter::findOrFail($validated['counter_id']);
        } else {
            $currentShift = $this->shiftService->getCurrentShift($user);
            if ($currentShift) {
                $counter = $currentShift->counter;
            } elseif ($user->hasRole('Super Admin')) {
                $counter = Counter::where('is_active', true)->first();
            }
        }

        if (! empty($validated['warehouse_id'])) {
            $wh = Warehouse::find($validated['warehouse_id']);
            $expectedChannel = $counter?->sales_channel ?: 'RETAIL';
            if ($wh && $wh->sales_channel !== $expectedChannel && $wh->sales_channel !== 'ALL') {
                throw ValidationException::withMessages([
                    'warehouse_id' => ["Selected warehouse '{$wh->warehouse_name}' is not a {$expectedChannel} facility."],
                ]);
            }
        }

        if (! $counter) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => 'No active POS counter associated with this session. Please open a cashier shift.',
                ], 422);
            }

            return redirect()->back()->with('error', 'No active POS counter found.');
        }

        // Reject grocery / e-commerce items from Retail Liquor POS terminal
        $cartProductIds = collect($validated['cart'])->pluck('product_id')->unique()->toArray();
        $cartProducts = Product::whereIn('product_id', $cartProductIds)->get();
        $categoriesMap = Cache::remember('retail_pos_categories_map_v2', 600, function () {
            return ProductCategory::with('parent')->get()->keyBy('category_id');
        });

        foreach ($cartProducts as $p) {
            $cat = $categoriesMap->get($p->category_id);
            if ($cat && ($cat->isGroceryAllowed() || $cat->isEcommerceAllowed())) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'error' => "Product '{$p->product_name}' is a grocery/e-commerce item and cannot be sold on the Retail Liquor terminal. Please use the Grocery Billing Terminal.",
                    ], 422);
                }
                return redirect()->back()->with('error', "Product '{$p->product_name}' cannot be sold on the Retail Liquor terminal.");
            }
        }

        try {
            $permitPayload = $validated['permit_verification'] ?? $validated['permit'] ?? null;
            $civilId = $validated['civil_id'] ?? ($permitPayload['civil_id'] ?? null);

            $sale = $checkoutService->checkout(
                $user,
                $counter,
                $validated['cart'],
                $validated['payment'],
                $civilId,
                $permitPayload,
                ! empty($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null,
                ! empty($validated['customer_id']) ? (int) $validated['customer_id'] : null,
                $validated['buyer_name'] ?? null,
                $validated['buyer_vat_no'] ?? null
            );

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => "Sale {$sale->receipt_no} completed successfully.",
                    'sale_id' => $sale->id,
                    'receipt_no' => $sale->receipt_no,
                    'grand_total' => $sale->grand_total,
                    'change_given' => $sale->change_given,
                    'receipt_url' => route('pos.receipt', $sale->id),
                ]);
            }

            return redirect()->route('pos.receipt', $sale->id)
                ->with('message', "Sale {$sale->receipt_no} completed successfully.");
        } catch (ValidationException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'error' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], 422);
            }

            return redirect()->back()->withErrors($e->errors())->withInput();
        } catch (Exception $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'error' => $e->getMessage(),
                ], 422);
            }

            return redirect()->back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function receipt(RetailSale $sale)
    {
        $this->authorize('view', $sale);

        $sale->load(['items.product.taxRate', 'items.batch', 'items.uom', 'permitVerification', 'branch', 'counter', 'cashier']);

        return view('sales.retail.pos.receipt', compact('sale'));
    }

    public function invoice(RetailSale $sale)
    {
        $this->authorize('view', $sale);

        $sale->load([
            'items.product.taxRate',
            'items.product.baseUom',
            'items.batch',
            'items.uom',
            'permitVerification',
            'branch',
            'counter',
            'cashier',
            'customer',
        ]);

        return view('sales.retail.pos.invoice', compact('sale'));
    }

    public function show(RetailSale $sale)
    {
        $this->authorize('view', $sale);

        $sale->load([
            'items.product.taxRate',
            'items.batch',
            'items.uom',
            'permitVerification',
            'branch',
            'counter',
            'cashier',
            'stockLedgerEntries.batch',
            'stockLedgerEntries.warehouse',
            'stockLedgerEntries.user',
        ]);

        return view('sales.retail.show', compact('sale'));
    }

    public function sales(Request $request)
    {
        $this->authorize('viewAny', RetailSale::class);

        $user = auth()->user();
        $query = RetailSale::with(['branch', 'counter', 'cashier', 'customer', 'permitVerification', 'items.product'])
            ->where(function ($q) {
                $q->where('sale_channel', 'RETAIL')->orWhereNull('sale_channel');
            })
            ->orderBy('id', 'desc');

        if (! $user->hasRole('Super Admin') && ! $user->hasRole('HQ Admin')) {
            $accessibleBranchIds = $user->branches->pluck('branch_id')->push($user->default_branch_id)->filter();
            $query->whereIn('branch_id', $accessibleBranchIds);
        }

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('receipt_no', 'like', "%{$term}%")
                    ->orWhere('customer_civil_id', 'like', "%{$term}%");
            });
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->input('branch_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('channel')) {
            $query->where('sale_channel', $request->input('channel'));
        }

        $sales = $query->paginate(20);

        return view('sales.retail.pos.sales', compact('sales'));
    }

    public function voidSale(Request $request, RetailSale $sale, PosCheckoutService $checkoutService)
    {
        $this->authorize('void', $sale);

        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ]);

        try {
            $voided = $checkoutService->void($sale, $validated['reason'], auth()->user());

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => "Sale {$voided->receipt_no} has been voided successfully. Stock restored.",
                    'status' => $voided->status,
                ]);
            }

            return redirect()->back()->with('message', "Sale {$voided->receipt_no} has been voided successfully.");
        } catch (Exception $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'error' => $e->getMessage(),
                ], 422);
            }

            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}