<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Uom;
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

    protected static ?\Illuminate\Support\Collection $globalConversionsCache = null;

    protected function getActiveGlobalConversions(): \Illuminate\Support\Collection
    {
        if (static::$globalConversionsCache === null) {
            static::$globalConversionsCache = \Illuminate\Support\Facades\Cache::remember('global_uom_conversions_cache', 600, function () {
                return UomConversion::whereNull('product_id')
                    ->where('is_active', true)
                    ->with(['fromUom', 'toUom'])
                    ->get();
            });
        }

        return static::$globalConversionsCache;
    }

    public static function clearGlobalConversionsCache(): void
    {
        static::$globalConversionsCache = null;
    }

    /**
     * Resolve carton conversion rule for a given product.
     *
     * @return array{carton_uom: Uom, carton_factor: float, base_uom: Uom}|null
     */
    public function getCartonConversion(int|Product $product): ?array
    {
        $prod = is_int($product) ? Product::with(['baseUom', 'defaultUom'])->find($product) : $product;
        if (!$prod || !$prod->base_uom_id) {
            return null;
        }

        $baseUomId = (int) $prod->base_uom_id;
        $baseUom = $prod->relationLoaded('baseUom') ? $prod->baseUom : ($prod->baseUom ?: Uom::find($baseUomId));

        // Helper to check if a UOM is a carton/case packaging UOM
        $isCartonUom = function (?Uom $uom): bool {
            if (!$uom) return false;
            $code = strtoupper(trim((string)$uom->uom_code));
            $name = strtoupper(trim((string)$uom->uom_name));
            return $code === 'CTN' || $code === 'CSE' || str_starts_with($code, 'CT') || str_contains($name, 'CARTON') || str_contains($name, 'CASE');
        };

        // 1. Check product-specific conversions (use loaded relation if available to avoid N+1 queries)
        $conversions = $prod->relationLoaded('uomConversions')
            ? $prod->uomConversions->where('is_active', true)
            : UomConversion::where('product_id', $prod->product_id)
                ->where('is_active', true)
                ->with(['fromUom', 'toUom'])
                ->get();

        // 1a. Direct product rule: from_uom -> base_uom
        foreach ($conversions as $conv) {
            if ((int)$conv->to_uom_id === $baseUomId && (float)$conv->conversion_factor > 0) {
                $fromUom = $conv->fromUom;
                $factor = (float)$conv->conversion_factor;
                // If it's a carton UOM or factor > 1
                if ($isCartonUom($fromUom) || $factor > 1.0) {
                    return [
                        'carton_uom' => $fromUom,
                        'carton_factor' => $factor,
                        'base_uom' => $baseUom,
                        'uom_id' => $fromUom?->uom_id,
                        'factor' => $factor,
                    ];
                }
            }
        }

        // 1b. Inverse-only product rule: base_uom -> to_uom
        foreach ($conversions as $conv) {
            if ((int)$conv->from_uom_id === $baseUomId && (float)$conv->conversion_factor > 0) {
                $toUom = $conv->toUom;
                $rawFactor = (float)$conv->conversion_factor;
                // E.g. factor = 1/12 (0.083333) -> carton factor = 12, or factor = 12 -> carton factor = 12
                if ($rawFactor < 1.0) {
                    $inv = 1.0 / $rawFactor;
                    $factor = (abs(round($inv) - $inv) < 0.001) ? (float)round($inv) : round($inv, 6);
                } else {
                    $factor = $rawFactor;
                }
                if ($isCartonUom($toUom) || $factor > 1.0) {
                    return [
                        'carton_uom' => $toUom,
                        'carton_factor' => $factor,
                        'base_uom' => $baseUom,
                        'uom_id' => $toUom?->uom_id,
                        'factor' => $factor,
                    ];
                }
            }
        }

        // 2. Check default_uom if set and different from base
        if ($prod->default_uom_id && (int)$prod->default_uom_id !== $baseUomId) {
            $defUom = $prod->relationLoaded('defaultUom') ? $prod->defaultUom : ($prod->defaultUom ?: Uom::find($prod->default_uom_id));
            if ($isCartonUom($defUom)) {
                // Check if a global conversion exists from default_uom to base_uom
                $globalDirect = $this->getActiveGlobalConversions()
                    ->where('from_uom_id', $prod->default_uom_id)
                    ->where('to_uom_id', $baseUomId)
                    ->first();
                if ($globalDirect && (float)$globalDirect->conversion_factor > 0) {
                    return [
                        'carton_uom' => $defUom,
                        'carton_factor' => (float)$globalDirect->conversion_factor,
                        'base_uom' => $baseUom,
                        'uom_id' => $defUom?->uom_id,
                        'factor' => (float)$globalDirect->conversion_factor,
                    ];
                }

                $globalInverse = $this->getActiveGlobalConversions()
                    ->where('from_uom_id', $baseUomId)
                    ->where('to_uom_id', $prod->default_uom_id)
                    ->first();
                if ($globalInverse && (float)$globalInverse->conversion_factor > 0) {
                    $raw = (float)$globalInverse->conversion_factor;
                    if ($raw < 1.0) {
                        $inv = 1.0 / $raw;
                        $factor = (abs(round($inv) - $inv) < 0.001) ? (float)round($inv) : round($inv, 6);
                    } else {
                        $factor = $raw;
                    }
                    return [
                        'carton_uom' => $defUom,
                        'carton_factor' => $factor,
                        'base_uom' => $baseUom,
                        'uom_id' => $defUom?->uom_id,
                        'factor' => $factor,
                    ];
                }
            }
        }

        // 3. Check any global conversion to base_uom from a CTN or CSE unit
        $globalCtn = $this->getActiveGlobalConversions()
            ->where('to_uom_id', $baseUomId);
        foreach ($globalCtn as $conv) {
            if ($isCartonUom($conv->fromUom) && (float)$conv->conversion_factor > 1.0) {
                return [
                    'carton_uom' => $conv->fromUom,
                    'carton_factor' => (float)$conv->conversion_factor,
                    'base_uom' => $baseUom,
                    'uom_id' => $conv->fromUom?->uom_id,
                    'factor' => (float)$conv->conversion_factor,
                ];
            }
        }

        return null;
    }

    public function isWholeNumberFactor(float $factor): bool
    {
        return $factor > 0 && abs($factor - round($factor)) < 0.0001;
    }

    /**
     * Breakdown a base quantity into Cartons and Loose units (whole numbers only).
     *
     * @param float $baseQty
     * @param int|Product $product
     * @return array{
     *     cartons: int,
     *     loose: int,
     *     base: int,
     *     carton_factor: float|null,
     *     carton_uom: Uom|null,
     *     base_uom: Uom|null,
     *     has_carton: bool,
     *     formatted: string
     * }
     */
    public function breakdown(float $baseQty, int|Product $product): array
    {
        $intBaseQty = (int) round($baseQty);
        $prod = is_int($product) ? Product::with(['baseUom', 'defaultUom'])->find($product) : $product;
        $baseUom = $prod?->relationLoaded('baseUom') ? $prod->baseUom : ($prod?->base_uom_id ? Uom::find($prod->base_uom_id) : null);
        $baseCode = $baseUom?->uom_code ?? 'NOS';

        $cartonRule = $prod ? $this->getCartonConversion($prod) : null;

        if (!$cartonRule || empty($cartonRule['carton_factor']) || (float)$cartonRule['carton_factor'] <= 0) {
            $formatted = $this->formatNumber($intBaseQty) . ' ' . $baseCode;
            return [
                'cartons' => 0,
                'loose' => $intBaseQty,
                'base' => $intBaseQty,
                'carton_factor' => null,
                'carton_uom' => null,
                'base_uom' => $baseUom,
                'has_carton' => false,
                'formatted' => $formatted,
            ];
        }

        $cartonUom = $cartonRule['carton_uom'];
        $cartonFactor = (float) $cartonRule['carton_factor'];

        // Compute integer cartons and loose units
        $cartons = (int) floor($intBaseQty / $cartonFactor);
        $loose = (int) round($intBaseQty - ($cartons * $cartonFactor));
        if ($loose < 0) {
            $loose = 0;
        }

        // Determine carton label (standardize CTN or CSE/CT0012)
        $cartonLabel = 'CTN';
        if ($cartonUom && !str_starts_with(strtoupper($cartonUom->uom_code), 'CT') && strtoupper($cartonUom->uom_code) === 'CSE') {
            $cartonLabel = 'CSE';
        }

        // Format derived display: "10 CTN + 6 NOS (246 NOS)" or "10 CTN (240 NOS)"
        if ($cartons > 0 && $loose > 0) {
            $formatted = number_format($cartons, 0) . " {$cartonLabel} + " . $this->formatNumber($loose) . " {$baseCode} (" . $this->formatNumber($intBaseQty) . " {$baseCode})";
        } elseif ($cartons > 0 && $loose === 0) {
            $formatted = number_format($cartons, 0) . " {$cartonLabel} (" . $this->formatNumber($intBaseQty) . " {$baseCode})";
        } else {
            $formatted = $this->formatNumber($loose) . " {$baseCode}";
        }

        return [
            'cartons' => $cartons,
            'loose' => $loose,
            'base' => $intBaseQty,
            'carton_factor' => $cartonFactor,
            'carton_uom' => $cartonUom,
            'base_uom' => $baseUom,
            'has_carton' => true,
            'formatted' => $formatted,
        ];
    }

    /**
     * Get available transaction units for a product (Base + Carton).
     *
     * @param int|Product $product
     * @return array<int, array{uom_id: int, uom_code: string, uom_name: string, conversion_factor: float, is_carton: bool, is_base: bool}>
     */
    public function getAvailableUnits(int|Product $product): array
    {
        $prod = is_int($product) ? Product::with(['baseUom', 'defaultUom'])->find($product) : $product;
        if (!$prod || !$prod->base_uom_id) {
            return [];
        }

        $baseUom = $prod->baseUom ?: Uom::find($prod->base_uom_id);
        $units = [];

        // 1. Carton UOM (if conversion exists)
        $cartonRule = $this->getCartonConversion($prod);
        if ($cartonRule && !empty($cartonRule['carton_uom'])) {
            $cUom = $cartonRule['carton_uom'];
            $cartonCode = strtoupper($cUom->uom_code);
            $displayCode = (str_starts_with($cartonCode, 'CT') && $cartonCode !== 'CTN') ? "CTN ({$cUom->uom_code})" : $cUom->uom_code;

            $units[$cUom->uom_id] = [
                'uom_id' => $cUom->uom_id,
                'uom_code' => $cUom->uom_code,
                'display_code' => $displayCode,
                'uom_name' => $cUom->uom_name ?? 'Carton',
                'conversion_factor' => (float)$cartonRule['carton_factor'],
                'is_carton' => true,
                'is_base' => false,
            ];
        }

        // 2. Base UOM
        if ($baseUom) {
            $units[$baseUom->uom_id] = [
                'uom_id' => $baseUom->uom_id,
                'uom_code' => $baseUom->uom_code,
                'display_code' => $baseUom->uom_code,
                'uom_name' => $baseUom->uom_name ?? 'Base Unit',
                'conversion_factor' => 1.0,
                'is_carton' => false,
                'is_base' => true,
            ];
        }

        return array_values($units);
    }

    /**
     * Helper to format numbers cleanly (e.g. 10 instead of 10.00).
     */
    protected function formatNumber(float $number): string
    {
        return number_format((int) round($number), 0);
    }
}
