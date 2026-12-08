<?php

namespace App\Http\Controllers\Sales\Grocery;

use App\Http\Controllers\Sales\Retail\PosController;
use App\Models\Counter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RetailSale;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Services\PosCheckoutService;
use App\Services\ShiftService;
use App\Services\StockAvailabilityService;
use App\Services\StockLedgerService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class GroceryPosController extends PosController
{
    public function __construct(ShiftService $shiftService, StockLedgerService $stockLedgerService)
    {
        parent::__construct($shiftService, $stockLedgerService);
    }

    /**
     * Dedicated Grocery Billing Terminal view.
     */
    public function terminal(Request $request, PosCheckoutService $checkoutService)
    {
        $this->authorize('create', RetailSale::class);

        $user = auth()->user();
        $currentShift = $this->shiftService->getCurrentShift($user);
        $counter = $currentShift?->counter;

        // Fallback for Super Admin
        if (! $counter && $user->hasRole('Super Admin')) {
            $counter = Counter::where('sales_channel', 'GROCERY')->where('is_active', true)->first()
                ?? Counter::where('is_active', true)->first();
        }

        $saleChannel = 'GROCERY';
        $isGrocery = true;

        $saleWarehouse = $checkoutService->resolveSaleWarehouse($counter, $counter?->branch_id, 'GROCERY');

        $categories = Cache::remember('grocery_categories_list_v2', 600, function () {
            return ProductCategory::with('parent')
                ->where('is_active', true)
                ->orderBy('category_name')
                ->get()
                ->filter(fn ($c) => $c->isGroceryAllowed())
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

        return view('sales.grocery.terminal', compact('currentShift', 'counter', 'saleWarehouse', 'categories', 'taxRates', 'uoms', 'isGrocery'));
    }

    /**
     * Debounced product search specifically for the Grocery terminal.
     */
    public function searchProducts(Request $request, PosCheckoutService $checkoutService, StockAvailabilityService $availabilityService)
    {
        $this->authorize('create', RetailSale::class);

        $query = trim((string) $request->input('q', ''));
        $category = trim((string) $request->input('category', ''));

        $user = auth()->user();
        $currentShift = $this->shiftService->getCurrentShift($user);
        $counter = $currentShift?->counter;
        if (! $counter && $user->hasRole('Super Admin')) {
            $counter = Counter::where('sales_channel', 'GROCERY')->where('is_active', true)->first()
                ?? Counter::where('is_active', true)->first();
        }

        $saleWarehouse = $checkoutService->resolveSaleWarehouse($counter, $counter?->branch_id, 'GROCERY');

        $categoriesMap = Cache::remember('retail_pos_categories_map_v2', 600, function () {
            return ProductCategory::with('parent')->get()->keyBy('category_id');
        });

        $allowedCatIds = $categoriesMap->filter(fn ($c) => $c->isGroceryAllowed())->pluck('category_id')->toArray();

        $productsQuery = Product::with([
            'pricingTiers',
            'baseUom',
            'uomConversions.fromUom',
            'uomConversions.toUom',
        ])
            ->where('is_active', true)
            ->where('is_permit_required', false)
            ->whereIn('category_id', $allowedCatIds);

        if (! empty($category) && $category !== 'ALL') {
            $matchingCatIds = $categoriesMap->filter(function ($c) use ($category) {
                return strcasecmp($c->category_name, $category) === 0;
            })->keys()->toArray();

            if (! empty($matchingCatIds)) {
                $productsQuery->whereIn('category_id', $matchingCatIds);
            } else {
                return response()->json([]);
            }
        }

        if (strlen($query) >= 1) {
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
        $products = $productsQuery->orderBy('product_name')->skip($offset)->limit($limit)->get();

        $products = $products->filter(function ($p) use ($categoriesMap) {
            $p->setRelation('category', $categoriesMap->get($p->category_id));
            return $p->isGrocerySellable();
        });

        return response()->json($this->shapeProductsPayload($products, $saleWarehouse, $availabilityService));
    }

    /**
     * Single product lookup by barcode for the Grocery terminal.
     */
    public function barcodeProduct(string $code, Request $request, PosCheckoutService $checkoutService, StockAvailabilityService $availabilityService)
    {
        $this->authorize('create', RetailSale::class);

        $code = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $code));
        if ($code === '') {
            return response()->json(['error' => 'Barcode cannot be empty.'], 422);
        }

        $user = auth()->user();
        $currentShift = $this->shiftService->getCurrentShift($user);
        $counter = $currentShift?->counter;
        if (! $counter && $user->hasRole('Super Admin')) {
            $counter = Counter::where('sales_channel', 'GROCERY')->where('is_active', true)->first()
                ?? Counter::where('is_active', true)->first();
        }

        $saleWarehouse = $checkoutService->resolveSaleWarehouse($counter, $counter?->branch_id, 'GROCERY');

        $product = Product::with([
            'pricingTiers',
            'baseUom',
            'taxRate',
            'category.parent',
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
            return response()->json(['error' => "No active grocery product found for code '{$code}'."], 404);
        }

        if (! $product->isGrocerySellable()) {
            return response()->json([
                'error' => "Product '{$product->product_name}' cannot be sold on the grocery channel.",
            ], 422);
        }

        $categoriesMap = Cache::remember('retail_pos_categories_map_v2', 600, function () {
            return ProductCategory::with('parent')->get()->keyBy('category_id');
        });

        $payload = $this->shapeProductsPayload(collect([$product]), $saleWarehouse, $availabilityService, $categoriesMap);

        return response()->json($payload[0] ?? ['error' => 'Product unavailable.'], empty($payload) ? 404 : 200);
    }

    /**
     * Stock availability across all active warehouses and grocery shops for a product.
     */
    public function stockAvailability(Request $request, StockAvailabilityService $availabilityService)
    {
        $this->authorize('create', RetailSale::class);

        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,product_id',
        ]);

        $product = Product::findOrFail((int) $validated['product_id']);
        if (! $product->isGrocerySellable()) {
            return response()->json(['error' => 'Product is not permitted in the grocery channel.'], 422);
        }

        $locations = $availabilityService->locationsForProduct((int) $validated['product_id']);

        return response()->json($locations);
    }

    /**
     * Grocery POS Checkout.
     */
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
            'buyer_name.max' => 'Buyer name must not exceed 150 characters.',
            'buyer_vat_no.max' => 'Buyer VAT number must not exceed 30 characters.',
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
                $counter = Counter::where('sales_channel', 'GROCERY')->where('is_active', true)->first()
                    ?? Counter::where('is_active', true)->first();
            }
        }

        if (! $counter) {
            return response()->json([
                'success' => false,
                'error' => 'No active grocery counter associated with this session. Please open a cashier shift.',
            ], 422);
        }

        if (! empty($validated['warehouse_id'])) {
            $wh = Warehouse::find($validated['warehouse_id']);
            if ($wh && $wh->sales_channel !== 'GROCERY' && $wh->sales_channel !== 'ALL') {
                return response()->json([
                    'success' => false,
                    'error' => "Selected warehouse '{$wh->warehouse_name}' is not a GROCERY facility.",
                ], 422);
            }
        }

        try {
            $sale = $checkoutService->checkout(
                $user,
                $counter,
                $validated['cart'],
                $validated['payment'],
                null,
                null,
                $validated['warehouse_id'] ?? null,
                $validated['customer_id'] ?? null,
                $validated['buyer_name'] ?? null,
                $validated['buyer_vat_no'] ?? null,
                'GROCERY'
            );

            return response()->json([
                'success' => true,
                'sale_id' => $sale->id,
                'receipt_no' => $sale->receipt_no,
                'receipt_url' => route('grocery.receipt', $sale->id),
                'invoice_url' => route('grocery.sales.invoice', $sale->id),
                'grand_total' => (float) $sale->grand_total,
                'change_given' => (float) $sale->change_given,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Dedicated Grocery Sales and Invoices Ledger.
     */
    public function sales(Request $request)
    {
        $this->authorize('viewAny', RetailSale::class);

        $user = auth()->user();
        $query = RetailSale::with(['branch', 'counter', 'cashier', 'customer', 'items.product'])
            ->where(function ($q) {
                $q->where('sale_channel', 'GROCERY')
                    ->orWhereHas('counter', fn ($c) => $c->where('sales_channel', 'GROCERY'));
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
                    ->orWhere('buyer_name', 'like', "%{$term}%")
                    ->orWhere('buyer_vat_no', 'like', "%{$term}%");
            });
        }

        $sales = $query->paginate(20)->withQueryString();

        return view('sales.grocery.sales', compact('sales'));
    }

    /**
     * Show single grocery sale details.
     */
    public function show(RetailSale $sale)
    {
        $this->authorize('view', $sale);

        $sale->load([
            'items.product.taxRate',
            'items.batch',
            'items.uom',
            'branch',
            'counter',
            'cashier',
            'customer',
            'stockLedgerEntries.batch',
            'stockLedgerEntries.warehouse',
            'stockLedgerEntries.user',
        ]);

        return view('sales.grocery.show', compact('sale'));
    }

    /**
     * Void a grocery sale with supervisor authorization.
     */
    public function voidSale(Request $request, RetailSale $sale, PosCheckoutService $checkoutService)
    {
        $this->authorize('void', $sale);

        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:255',
        ]);

        try {
            $checkoutService->void($sale, $validated['reason'], auth()->user());

            return redirect()->route('grocery.sales.index')
                ->with('success', "Grocery sale #{$sale->receipt_no} has been successfully voided and inventory restored.");
        } catch (Exception $e) {
            return redirect()->back()
                ->with('error', $e->getMessage());
        }
    }
}
