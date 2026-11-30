<?php

namespace App\Support;

use App\Models\Product;
use App\Services\UomConversionService;

class QuantityFormatter
{
    /**
     * Format a base quantity as "10 CTN + 6 NOS (246 NOS)" or "20 CTN (240 NOS)" or "246 NOS".
     */
    public static function format(float|int $baseQty, int|Product|null $product): string
    {
        $intQty = (int) round((float) $baseQty);

        if (!$product) {
            return number_format($intQty, 0) . ' units';
        }

        $service = app(UomConversionService::class);
        $res = $service->breakdown($intQty, $product);

        return $res['formatted'];
    }

    /**
     * Format for lists or compact table cells, e.g. "10 CTN / 6 NOS" or "20 CTN" or "246 NOS".
     */
    public static function formatCompact(float|int $baseQty, int|Product|null $product): string
    {
        $intQty = (int) round((float) $baseQty);

        if (!$product) {
            return number_format($intQty, 0) . ' units';
        }

        $service = app(UomConversionService::class);
        $res = $service->breakdown($intQty, $product);

        if (!$res['has_carton']) {
            return $res['formatted'];
        }

        $baseCode = $res['base_uom']?->uom_code ?? 'NOS';
        $cartonLabel = 'CTN';
        if ($res['carton_uom'] && !str_starts_with(strtoupper($res['carton_uom']->uom_code), 'CT') && strtoupper($res['carton_uom']->uom_code) === 'CSE') {
            $cartonLabel = 'CSE';
        }

        $cartons = (int) round((float) $res['cartons']);
        $loose = (int) round((float) $res['loose']);

        if ($cartons > 0 && $loose > 0) {
            return "{$cartons} {$cartonLabel} / " . number_format($loose, 0) . " {$baseCode}";
        } elseif ($cartons > 0) {
            return "{$cartons} {$cartonLabel}";
        } else {
            return number_format($loose, 0) . " {$baseCode}";
        }
    }

    /**
     * Get the full breakdown array with whole-number quantities.
     */
    public static function breakdown(float|int $baseQty, int|Product|null $product): array
    {
        $intQty = (int) round((float) $baseQty);

        if (!$product) {
            return [
                'cartons' => 0,
                'loose' => $intQty,
                'base' => $intQty,
                'carton_factor' => null,
                'carton_uom' => null,
                'base_uom' => null,
                'has_carton' => false,
                'formatted' => number_format($intQty, 0) . ' units',
            ];
        }

        $service = app(UomConversionService::class);
        return $service->breakdown($intQty, $product);
    }
}
