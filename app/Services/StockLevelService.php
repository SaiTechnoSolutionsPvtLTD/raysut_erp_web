<?php

namespace App\Services;

use App\Models\Product;

class StockLevelService
{
    protected StockAvailabilityService $availabilityService;

    public function __construct(StockAvailabilityService $availabilityService)
    {
        $this->availabilityService = $availabilityService;
    }

    /**
     * Live evaluation of product stock level against its reorder level.
     *
     * @param  int  $productId
     * @return array{
     *     product_id: int,
     *     product_name: string,
     *     total: float,
     *     total_sellable: float,
     *     reorder_level: float,
     *     status: string,
     *     shortfall: float,
     *     message: string
     * }
     */
    public function evaluate(int $productId): array
    {
        $product = Product::findOrFail($productId);
        $reorderLevel = (float) $product->reorder_level;

        $sellableTotals = $this->availabilityService->sellableTotals([$productId]);
        $totalSellable = (float) ($sellableTotals[$productId] ?? 0.0);

        if ($totalSellable <= 0) {
            $status = 'OUT';
            $shortfall = $reorderLevel > 0 ? $reorderLevel : 0.0;
        } elseif ($reorderLevel > 0 && $totalSellable <= $reorderLevel) {
            $status = 'LOW';
            $shortfall = round(max(0.0, $reorderLevel - $totalSellable), 2);
        } else {
            $status = 'OK';
            $shortfall = 0.0;
        }

        $formattedTotal = rtrim(rtrim(number_format($totalSellable, 2), '0'), '.');
        $formattedMin = rtrim(rtrim(number_format($reorderLevel, 2), '0'), '.');
        $message = "Stock added. {$product->product_name} is now {$formattedTotal} (min {$formattedMin}): {$status}";

        return [
            'product_id' => $product->product_id,
            'product_name' => $product->product_name,
            'total' => $totalSellable,
            'total_sellable' => $totalSellable,
            'reorder_level' => $reorderLevel,
            'status' => $status,
            'shortfall' => $shortfall,
            'message' => $message,
        ];
    }
}

