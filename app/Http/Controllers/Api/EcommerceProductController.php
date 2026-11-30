<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\StockAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EcommerceProductController extends Controller
{
    protected StockAvailabilityService $stockService;

    public function __construct(StockAvailabilityService $stockService)
    {
        $this->stockService = $stockService;
    }

    /**
     * List ecommerce sellable products with prices and available sellable stock.
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));

        // Query active products with SQL filtering
        $query = Product::with(['category', 'taxRate', 'pricingTiers'])
            ->where('is_active', true)
            ->where('is_permit_required', false)
            ->whereHas('category', function ($catQ) {
                $catQ->where(function ($subQ) {
                    $subQ->where('ecommerce_allowed', true)
                        ->orWhereHas('parent', function ($parentQ) {
                            $parentQ->where('ecommerce_allowed', true);
                        });
                });
            });

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('product_name', 'like', "%{$search}%")
                    ->orWhere('sku_code', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        // Database pagination of 50
        $paginator = $query->paginate(50);

        // One grouped stock query for the page
        $productIds = $paginator->getCollection()->pluck('product_id')->toArray();
        $stockTotals = $this->stockService->ecommerceSellableTotals($productIds);

        $data = $paginator->getCollection()->map(function ($product) use ($stockTotals) {
            $retailTier = $product->pricingTiers->where('price_tier', 'RETAIL')->first();
            $priceExclVat = $retailTier ? (float) $retailTier->unit_price : (float) ($product->selling_price ?? 0.000);
            $vatRate = (float) ($product->taxRate?->rate_percent ?? 0.00);
            $availableQty = (float) ($stockTotals[$product->product_id] ?? 0.0);

            return [
                'sku' => $product->sku_code,
                'name' => $product->product_name,
                'barcode' => $product->barcode,
                'price' => $priceExclVat,
                'vat_rate' => $vatRate,
                'available_qty' => $availableQty,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
