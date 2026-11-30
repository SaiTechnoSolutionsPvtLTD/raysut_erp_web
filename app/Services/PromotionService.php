<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Support\Collection;

class PromotionService
{
    /**
     * Evaluate cart lines against active promotions.
     *
     * @param  array  $lines  Array of ['product_id' => int, 'quantity' => float, 'unit_price' => float]
     * @param  array  $context  ['branch_id' => int, 'date' => string]
     * @return array
     */
    public function evaluate(array $lines, array $context = []): array
    {
        if (empty($lines)) {
            return [
                'lines' => [],
                'free_lines' => [],
                'applied' => [],
                'discount_total' => 0.000,
            ];
        }

        $branchId = $context['branch_id'] ?? null;
        $date = $context['date'] ?? now()->toDateString();

        // 1. Fetch active promotions covering the date and matching branch (or unrestricted)
        $promotions = Promotion::with(['items.product', 'items.category', 'items.brand', 'branches'])
            ->where('is_active', true)
            ->where('starts_on', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('ends_on')->orWhere('ends_on', '>=', $date);
            })
            ->where(function ($q) use ($branchId) {
                $q->whereDoesntHave('branches');
                if ($branchId) {
                    $q->orWhereHas('branches', function ($b) use ($branchId) {
                        $b->where('branches.branch_id', $branchId);
                    });
                }
            })
            ->orderByDesc('priority')
            ->orderBy('promotion_id')
            ->get();

        // 2. Preload products for lines
        $productIds = array_unique(array_map(fn ($l) => (int) ($l['product_id'] ?? $l['id']), $lines));
        $products = Product::with(['category', 'brand', 'pricingTiers'])
            ->whereIn('product_id', $productIds)
            ->get()
            ->keyBy('product_id');

        // 3. Initialize working cart lines
        $cartLines = [];
        foreach ($lines as $idx => $line) {
            $pId = (int) ($line['product_id'] ?? $line['id']);
            $qty = (float) ($line['quantity'] ?? $line['qty'] ?? 1);
            $product = $products->get($pId);

            $price = isset($line['unit_price']) ? (float) $line['unit_price'] : (float) ($line['price'] ?? 0.0);
            if ($price <= 0 && $product) {
                $retailTier = $product->pricingTiers->where('price_tier', 'RETAIL')->first();
                $price = $retailTier ? (float) $retailTier->unit_price : (float) ($product->pricingTiers->first()?->unit_price ?? 1.000);
            }

            $cartLines[$idx] = [
                'index' => $idx,
                'product_id' => $pId,
                'product' => $product,
                'category_id' => $product?->category_id,
                'brand_id' => $product?->brand_id,
                'quantity' => $qty,
                'unit_price' => $price,
                'discount_amount' => 0.000,
                'applied_promotions' => [],
                'locked_quantity' => 0.0,
                'stackable_applied_quantity' => 0.0,
            ];
        }

        $freeLines = [];
        $appliedPromotions = [];

        // 4. Process promotions in priority order
        foreach ($promotions as $promo) {
            switch ($promo->promo_type) {
                case 'PERCENT_OFF':
                case 'AMOUNT_OFF':
                    $this->evaluateDiscountOff($promo, $cartLines, $appliedPromotions);
                    break;

                case 'BUY_X_GET_Y':
                    $this->evaluateBuyXGetY($promo, $cartLines, $freeLines, $appliedPromotions);
                    break;

                case 'BUNDLE_PRICE':
                    $this->evaluateBundlePrice($promo, $cartLines, $appliedPromotions);
                    break;
            }
        }

        // 5. Build return structure
        $returnLines = [];
        $totalDiscount = 0.0;
        foreach ($cartLines as $cl) {
            $lineDisc = round($cl['discount_amount'], 3);
            $totalDiscount += $lineDisc;
            $returnLines[] = [
                'product_id' => $cl['product_id'],
                'quantity' => $cl['quantity'],
                'unit_price' => $cl['unit_price'],
                'discount_amount' => $lineDisc,
                'applied_promotions' => array_values(array_unique($cl['applied_promotions'])),
            ];
        }

        return [
            'lines' => $returnLines,
            'free_lines' => $freeLines,
            'applied' => $appliedPromotions,
            'discount_total' => round($totalDiscount, 3),
        ];
    }

    /**
     * Get available quantity for a promotion on a cart line.
     */
    protected function getAvailableQty(array $line, bool $isStackable): float
    {
        if ($isStackable) {
            return max(0.0, $line['quantity'] - $line['locked_quantity']);
        }

        return max(0.0, $line['quantity'] - max($line['locked_quantity'], $line['stackable_applied_quantity']));
    }

    /**
     * Evaluate PERCENT_OFF or AMOUNT_OFF promotion.
     */
    protected function evaluateDiscountOff(Promotion $promo, array &$cartLines, array &$appliedPromotions): void
    {
        $targetItems = $promo->targetItems;
        $isStackable = (bool) $promo->is_stackable;

        // Find qualifying lines and total available qualifying quantity
        $qualifyingIndices = [];
        $totalQualifyingQty = 0.0;

        foreach ($cartLines as $idx => $line) {
            $avail = $this->getAvailableQty($line, $isStackable);
            if ($avail <= 0) {
                continue;
            }

            $matches = false;
            if ($targetItems->isEmpty()) {
                $matches = true;
            } else {
                foreach ($targetItems as $ti) {
                    if ($ti->product_id && $ti->product_id === $line['product_id']) {
                        $matches = true;
                        break;
                    }
                    if ($ti->category_id && ($ti->category_id === $line['category_id'] || $line['product']?->category?->parent_category_id === $ti->category_id)) {
                        $matches = true;
                        break;
                    }
                    if ($ti->brand_id && $ti->brand_id === $line['brand_id']) {
                        $matches = true;
                        break;
                    }
                }
            }

            if ($matches) {
                $qualifyingIndices[] = $idx;
                $totalQualifyingQty += $avail;
            }
        }

        $minQty = (float) ($promo->min_quantity ?: 1.0);
        if ($totalQualifyingQty < $minQty || empty($qualifyingIndices)) {
            return;
        }

        $promoDiscountTotal = 0.0;
        $isPercent = $promo->promo_type === 'PERCENT_OFF';
        $discountVal = (float) $promo->discount_value;

        foreach ($qualifyingIndices as $idx) {
            $avail = $this->getAvailableQty($cartLines[$idx], $isStackable);
            if ($avail <= 0) {
                continue;
            }

            if ($isPercent) {
                $lineDisc = round($avail * $cartLines[$idx]['unit_price'] * ($discountVal / 100), 3);
            } else {
                $lineDisc = round($avail * min($cartLines[$idx]['unit_price'], $discountVal), 3);
            }

            // Cap at available line value
            $lineDisc = min($lineDisc, round($avail * $cartLines[$idx]['unit_price'], 3));

            if ($lineDisc > 0) {
                $cartLines[$idx]['discount_amount'] += $lineDisc;
                $cartLines[$idx]['applied_promotions'][] = $promo->promotion_id;

                if ($isStackable) {
                    $cartLines[$idx]['stackable_applied_quantity'] = max($cartLines[$idx]['stackable_applied_quantity'], $avail);
                } else {
                    $cartLines[$idx]['locked_quantity'] += $avail;
                }

                $promoDiscountTotal += $lineDisc;
            }
        }

        if ($promoDiscountTotal > 0) {
            $appliedPromotions[] = [
                'promotion_id' => $promo->promotion_id,
                'code' => $promo->promo_code,
                'name' => $promo->promo_name,
                'discount_total' => round($promoDiscountTotal, 3),
                'free_summary' => null,
            ];
        }
    }

    /**
     * Evaluate BUY_X_GET_Y promotion.
     */
    protected function evaluateBuyXGetY(Promotion $promo, array &$cartLines, array &$freeLines, array &$appliedPromotions): void
    {
        $buyItem = $promo->buyItems->first();
        $getItem = $promo->getItems->first();

        if (! $buyItem || ! $getItem || ! $getItem->product_id) {
            return;
        }

        $isStackable = (bool) $promo->is_stackable;
        $X = (float) $buyItem->quantity;
        if ($X <= 0) {
            $X = 1.0;
        }

        // Find matching lines for BUY criteria
        $matchingIndices = [];
        $totalBuyAvail = 0.0;

        foreach ($cartLines as $idx => $line) {
            $avail = $this->getAvailableQty($line, $isStackable);
            if ($avail <= 0) {
                continue;
            }

            $matches = false;
            if ($buyItem->product_id && $buyItem->product_id === $line['product_id']) {
                $matches = true;
            } elseif ($buyItem->category_id && ($buyItem->category_id === $line['category_id'] || $line['product']?->category?->parent_category_id === $buyItem->category_id)) {
                $matches = true;
            } elseif ($buyItem->brand_id && $buyItem->brand_id === $line['brand_id']) {
                $matches = true;
            } elseif (! $buyItem->product_id && ! $buyItem->category_id && ! $buyItem->brand_id) {
                $matches = true;
            }

            if ($matches) {
                $matchingIndices[] = $idx;
                $totalBuyAvail += $avail;
            }
        }

        if ($totalBuyAvail < $X || empty($matchingIndices)) {
            return;
        }

        $multiples = $promo->repeatable ? (int) floor($totalBuyAvail / $X) : 1;
        if ($multiples <= 0) {
            return;
        }

        $unitsToConsume = $multiples * $X;
        $Y = (float) ($getItem->quantity ?: 1.0);
        $freeQty = $multiples * $Y;

        // Consume BUY units
        foreach ($matchingIndices as $idx) {
            if ($unitsToConsume <= 0) {
                break;
            }

            $avail = $this->getAvailableQty($cartLines[$idx], $isStackable);
            if ($avail <= 0) {
                continue;
            }

            $take = min($avail, $unitsToConsume);
            $cartLines[$idx]['applied_promotions'][] = $promo->promotion_id;

            if ($isStackable) {
                $cartLines[$idx]['stackable_applied_quantity'] = max($cartLines[$idx]['stackable_applied_quantity'], $take);
            } else {
                $cartLines[$idx]['locked_quantity'] += $take;
            }

            $unitsToConsume -= $take;
        }

        $getProd = $getItem->product ?: Product::with(['category', 'pricingTiers', 'taxRate'])->find($getItem->product_id);
        $getProdName = $getProd ? $getProd->product_name : "Product #{$getItem->product_id}";
        $retailTier = $getProd?->pricingTiers?->where('price_tier', 'RETAIL')->first();
        $getProdPrice = $retailTier ? (float) $retailTier->unit_price : (float) ($getProd?->pricingTiers?->first()?->unit_price ?? 1.000);

        $freeLines[] = [
            'product_id' => $getItem->product_id,
            'product_name' => $getProdName,
            'quantity' => $freeQty,
            'promotion_id' => $promo->promotion_id,
            'requires_permit' => $getProd ? (bool) $getProd->requiresPermit() : false,
            'price' => $getProdPrice,
            'tax_percent' => (float) ($getProd?->taxRate?->rate_percent ?? 5.0),
        ];

        $appliedPromotions[] = [
            'promotion_id' => $promo->promotion_id,
            'code' => $promo->promo_code,
            'name' => $promo->promo_name,
            'discount_total' => 0.000,
            'free_summary' => sprintf('%g x %s Free', $freeQty, $getProdName),
        ];
    }

    /**
     * Evaluate BUNDLE_PRICE promotion.
     */
    protected function evaluateBundlePrice(Promotion $promo, array &$cartLines, array &$appliedPromotions): void
    {
        $bundleItems = $promo->bundleItems;
        if ($bundleItems->isEmpty()) {
            return;
        }

        $isStackable = (bool) $promo->is_stackable;
        $maxSets = PHP_INT_MAX;
        $bundleLineMap = [];

        foreach ($bundleItems as $bItem) {
            $reqQty = (float) $bItem->quantity;
            if ($reqQty <= 0) {
                $reqQty = 1.0;
            }

            $matchedIdx = null;
            foreach ($cartLines as $idx => $line) {
                if ($line['product_id'] === $bItem->product_id) {
                    $matchedIdx = $idx;
                    break;
                }
            }

            if ($matchedIdx === null) {
                $maxSets = 0;
                break;
            }

            $avail = $this->getAvailableQty($cartLines[$matchedIdx], $isStackable);
            $setsForThis = (int) floor($avail / $reqQty);
            $maxSets = min($maxSets, $setsForThis);

            $bundleLineMap[] = [
                'line_index' => $matchedIdx,
                'req_qty' => $reqQty,
            ];
        }

        if ($maxSets <= 0 || $maxSets === PHP_INT_MAX) {
            return;
        }

        // Calculate normal single-set price
        $normalSetPrice = 0.0;
        foreach ($bundleLineMap as $entry) {
            $normalSetPrice += $entry['req_qty'] * $cartLines[$entry['line_index']]['unit_price'];
        }

        $bundlePrice = (float) $promo->bundle_price;
        $discountPerSet = max(0.0, $normalSetPrice - $bundlePrice);
        $totalBundleDiscount = round($maxSets * $discountPerSet, 3);

        if ($totalBundleDiscount <= 0) {
            return;
        }

        $allocated = 0.0;
        $lastIdx = count($bundleLineMap) - 1;

        foreach ($bundleLineMap as $i => $entry) {
            $lineIdx = $entry['line_index'];
            if ($i === $lastIdx) {
                $lineDisc = round($totalBundleDiscount - $allocated, 3);
            } else {
                $proportion = $normalSetPrice > 0
                    ? ($entry['req_qty'] * $cartLines[$lineIdx]['unit_price']) / $normalSetPrice
                    : 0;
                $lineDisc = round($totalBundleDiscount * $proportion, 3);
                $allocated += $lineDisc;
            }

            $cartLines[$lineIdx]['discount_amount'] += $lineDisc;
            $cartLines[$lineIdx]['applied_promotions'][] = $promo->promotion_id;

            $usedQty = $maxSets * $entry['req_qty'];
            if ($isStackable) {
                $cartLines[$lineIdx]['stackable_applied_quantity'] = max($cartLines[$lineIdx]['stackable_applied_quantity'], $usedQty);
            } else {
                $cartLines[$lineIdx]['locked_quantity'] += $usedQty;
            }
        }

        $appliedPromotions[] = [
            'promotion_id' => $promo->promotion_id,
            'code' => $promo->promo_code,
            'name' => $promo->promo_name,
            'discount_total' => round($totalBundleDiscount, 3),
            'free_summary' => null,
        ];
    }
}
