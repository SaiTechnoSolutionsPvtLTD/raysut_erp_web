<?php

namespace App\Services;

use App\Models\CustomerPrice;
use App\Models\SupplierPrice;

class PriceMasterService
{
    public const ELIGIBLE_CUSTOMER_TYPES = ['WHOLESALE', 'DUTY_FREE', 'CORPORATE'];

    /**
     * Resolve active customer price covering the given date, matching minimum quantity break.
     * Highest min_quantity <= qty, latest effective_from winning.
     */
    public function customerPrice(int $customerId, int $productId, float $qty = 1.0, ?string $date = null): ?float
    {
        $customer = \App\Models\Customer::find($customerId);
        if (! $customer || ! in_array(strtoupper((string) $customer->customer_type), self::ELIGIBLE_CUSTOMER_TYPES, true)) {
            return null;
        }

        $checkDate = $date ?? now()->toDateString();

        $record = CustomerPrice::where('customer_id', $customerId)
            ->where('product_id', $productId)
            ->where('is_active', true)
            ->where('effective_from', '<=', $checkDate)
            ->where(function ($q) use ($checkDate) {
                $q->whereNull('effective_to')
                  ->orWhere('effective_to', '>=', $checkDate);
            })
            ->where('min_quantity', '<=', $qty)
            ->orderBy('min_quantity', 'desc')
            ->orderBy('effective_from', 'desc')
            ->orderBy('customer_price_id', 'desc')
            ->first();

        return $record ? (float) $record->unit_price : null;
    }

    /**
     * Resolve active supplier price covering the given date, matching minimum quantity break.
     * Returns ['price' => float, 'currency_code' => string] or null.
     */
    public function supplierPrice(int $supplierId, int $productId, float $qty = 1.0, ?string $date = null): ?array
    {
        $checkDate = $date ?? now()->toDateString();

        $record = SupplierPrice::where('supplier_id', $supplierId)
            ->where('product_id', $productId)
            ->where('is_active', true)
            ->where('effective_from', '<=', $checkDate)
            ->where(function ($q) use ($checkDate) {
                $q->whereNull('effective_to')
                  ->orWhere('effective_to', '>=', $checkDate);
            })
            ->where('min_quantity', '<=', $qty)
            ->orderBy('min_quantity', 'desc')
            ->orderBy('effective_from', 'desc')
            ->orderBy('supplier_price_id', 'desc')
            ->first();

        return $record ? [
            'price' => (float) $record->unit_price,
            'currency_code' => $record->currency_code,
        ] : null;
    }

    /**
     * Check if a customer price overlaps with an existing row for the same party, product, and min_quantity.
     */
    public function hasCustomerOverlap(
        int $customerId,
        int $productId,
        float $minQuantity,
        string $effectiveFrom,
        ?string $effectiveTo = null,
        ?int $ignoreId = null
    ): bool {
        $query = CustomerPrice::where('customer_id', $customerId)
            ->where('product_id', $productId)
            ->where('min_quantity', $minQuantity);

        if ($ignoreId) {
            $query->where('customer_price_id', '!=', $ignoreId);
        }

        $query->where(function ($q) use ($effectiveFrom) {
            $q->whereNull('effective_to')
              ->orWhere('effective_to', '>=', $effectiveFrom);
        });

        if (! empty($effectiveTo)) {
            $query->where('effective_from', '<=', $effectiveTo);
        }

        return $query->exists();
    }

    /**
     * Check if a supplier price overlaps with an existing row for the same party, product, and min_quantity.
     */
    public function hasSupplierOverlap(
        int $supplierId,
        int $productId,
        float $minQuantity,
        string $effectiveFrom,
        ?string $effectiveTo = null,
        ?int $ignoreId = null
    ): bool {
        $query = SupplierPrice::where('supplier_id', $supplierId)
            ->where('product_id', $productId)
            ->where('min_quantity', $minQuantity);

        if ($ignoreId) {
            $query->where('supplier_price_id', '!=', $ignoreId);
        }

        $query->where(function ($q) use ($effectiveFrom) {
            $q->whereNull('effective_to')
              ->orWhere('effective_to', '>=', $effectiveFrom);
        });

        if (! empty($effectiveTo)) {
            $query->where('effective_from', '<=', $effectiveTo);
        }

        return $query->exists();
    }
}

