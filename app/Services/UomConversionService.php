<?php

namespace App\Services;

use App\Models\UomConversion;
use InvalidArgumentException;

class UomConversionService
{
    /**
     * Convert a quantity from one UOM to another.
     *
     * Lookup priority:
     * 1. Identity: fromUomId === toUomId -> return $qty
     * 2. Product-specific direct conversion
     * 3. Global direct conversion
     * 4. Product-specific inverse conversion
     * 5. Global inverse conversion
     * 6. Throw InvalidArgumentException if no conversion rule exists
     *
     * @param float $qty
     * @param int $fromUomId
     * @param int $toUomId
     * @param int|null $productId
     * @return float
     * @throws InvalidArgumentException
     */
    public function convert(float $qty, int $fromUomId, int $toUomId, ?int $productId = null): float
    {
        if ($fromUomId === $toUomId) {
            return (float) $qty;
        }

        // 1. Product-specific direct rule
        if ($productId) {
            $directProduct = UomConversion::where('product_id', $productId)
                ->where('from_uom_id', $fromUomId)
                ->where('to_uom_id', $toUomId)
                ->where('is_active', true)
                ->first();

            if ($directProduct) {
                return (float) ($qty * (float) $directProduct->conversion_factor);
            }
        }

        // 2. Global direct rule (product_id is null)
        $directGlobal = UomConversion::whereNull('product_id')
            ->where('from_uom_id', $fromUomId)
            ->where('to_uom_id', $toUomId)
            ->where('is_active', true)
            ->first();

        if ($directGlobal) {
            return (float) ($qty * (float) $directGlobal->conversion_factor);
        }

        // 3. Product-specific inverse rule
        if ($productId) {
            $inverseProduct = UomConversion::where('product_id', $productId)
                ->where('from_uom_id', $toUomId)
                ->where('to_uom_id', $fromUomId)
                ->where('is_active', true)
                ->first();

            if ($inverseProduct) {
                $factor = (float) $inverseProduct->conversion_factor;
                if ($factor == 0.0) {
                    throw new InvalidArgumentException("Cannot convert using inverse rule: conversion factor is zero.");
                }
                return (float) ($qty / $factor);
            }
        }

        // 4. Global inverse rule
        $inverseGlobal = UomConversion::whereNull('product_id')
            ->where('from_uom_id', $toUomId)
            ->where('to_uom_id', $fromUomId)
            ->where('is_active', true)
            ->first();

        if ($inverseGlobal) {
            $factor = (float) $inverseGlobal->conversion_factor;
            if ($factor == 0.0) {
                throw new InvalidArgumentException("Cannot convert using inverse rule: conversion factor is zero.");
            }
            return (float) ($qty / $factor);
        }

        $prodInfo = $productId ? " for product #{$productId}" : "";
        throw new InvalidArgumentException("No conversion rule found from UOM #{$fromUomId} to #{$toUomId}{$prodInfo}.");
    }

    /**
     * Static helper for direct conversion call.
     */
    public static function convertQty(float $qty, int $fromUomId, int $toUomId, ?int $productId = null): float
    {
        return (new static())->convert($qty, $fromUomId, $toUomId, $productId);
    }
}
