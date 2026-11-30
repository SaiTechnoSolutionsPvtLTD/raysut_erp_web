<?php

namespace App\Services;

use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

class StockAvailabilityService
{
    /**
     * Return sellable stock totals across active non-bonded warehouses for duty-paid batches.
     * Excludes expired stock batches. Built with ONE grouped query.
     *
     * @param  array<int>  $productIds
     * @param  int|null    $branchId
     * @param  int|null    $warehouseId
     * @param  int|null    $excludeWarehouseId
     * @return array<int, float>  Keyed by product_id
     */
    public function sellableTotals(array $productIds, ?int $branchId = null, ?int $warehouseId = null, ?int $excludeWarehouseId = null): array
    {
        if (empty($productIds)) {
            return [];
        }

        $query = DB::table('warehouse_stock')
            ->join('stock_batches', 'warehouse_stock.batch_id', '=', 'stock_batches.batch_id')
            ->join('warehouses', 'warehouse_stock.warehouse_id', '=', 'warehouses.warehouse_id')
            ->whereIn('warehouse_stock.product_id', $productIds)
            ->where('warehouses.is_active', true)
            ->where('warehouses.warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->where('stock_batches.duty_status', 'DUTY_PAID')
            ->where(function ($q) {
                $q->whereNull('stock_batches.expiry_date')
                    ->orWhere('stock_batches.expiry_date', '>=', now()->toDateString());
            });

        if ($warehouseId) {
            $query->where('warehouses.warehouse_id', $warehouseId);
        } elseif ($branchId) {
            $query->where('warehouses.branch_id', $branchId);
        }

        if ($excludeWarehouseId) {
            $query->where('warehouses.warehouse_id', '!=', $excludeWarehouseId);
        }

        $results = $query
            ->groupBy('warehouse_stock.product_id')
            ->select('warehouse_stock.product_id', DB::raw('SUM(warehouse_stock.quantity_available) as total_available'))
            ->pluck('total_available', 'warehouse_stock.product_id')
            ->toArray();

        $totals = [];
        foreach ($productIds as $id) {
            $totals[$id] = (float) ($results[$id] ?? 0.0);
        }

        return $totals;
    }

    /**
     * Return sellable stock totals across active duty-paid non-bonded warehouses
     * whose sales_channel is RETAIL or GROCERY, excluding expired batches.
     *
     * @param  array<int>  $productIds
     * @return array<int, float> Keyed by product_id
     */
    public function ecommerceSellableTotals(array $productIds): array
    {
        if (empty($productIds)) {
            return [];
        }

        $results = DB::table('warehouse_stock')
            ->join('stock_batches', 'warehouse_stock.batch_id', '=', 'stock_batches.batch_id')
            ->join('warehouses', 'warehouse_stock.warehouse_id', '=', 'warehouses.warehouse_id')
            ->whereIn('warehouse_stock.product_id', $productIds)
            ->where('warehouses.is_active', true)
            ->where('warehouses.warehouse_type', '!=', 'DUTY_FREE_BONDED')
            ->whereIn('warehouses.sales_channel', ['RETAIL', 'GROCERY', 'ALL'])
            ->where('stock_batches.duty_status', 'DUTY_PAID')
            ->where(function ($q) {
                $q->whereNull('stock_batches.expiry_date')
                    ->orWhere('stock_batches.expiry_date', '>=', now()->toDateString());
            })
            ->groupBy('warehouse_stock.product_id')
            ->select('warehouse_stock.product_id', DB::raw('SUM(warehouse_stock.quantity_available) as total_available'))
            ->pluck('total_available', 'warehouse_stock.product_id')
            ->toArray();

        $totals = [];
        foreach ($productIds as $id) {
            $totals[$id] = (float) ($results[$id] ?? 0.0);
        }

        return $totals;
    }

    /**
     * Return bonded stock totals across active warehouses (DUTY_FREE_BONDED warehouse or batch).
     * Built with ONE grouped query.
     *
     * @param  array<int>  $productIds
     * @return array<int, float>  Keyed by product_id
     */
    public function bondedTotals(array $productIds): array
    {
        if (empty($productIds)) {
            return [];
        }

        $results = DB::table('warehouse_stock')
            ->join('stock_batches', 'warehouse_stock.batch_id', '=', 'stock_batches.batch_id')
            ->join('warehouses', 'warehouse_stock.warehouse_id', '=', 'warehouses.warehouse_id')
            ->whereIn('warehouse_stock.product_id', $productIds)
            ->where('warehouses.is_active', true)
            ->where(function ($q) {
                $q->where('stock_batches.duty_status', 'DUTY_FREE_BONDED')
                    ->orWhere('warehouses.warehouse_type', 'DUTY_FREE_BONDED');
            })
            ->groupBy('warehouse_stock.product_id')
            ->select('warehouse_stock.product_id', DB::raw('SUM(warehouse_stock.quantity_available) as total_bonded'))
            ->pluck('total_bonded', 'warehouse_stock.product_id')
            ->toArray();

        $totals = [];
        foreach ($productIds as $id) {
            $totals[$id] = (float) ($results[$id] ?? 0.0);
        }

        return $totals;
    }

    /**
     * Return location breakdown for a product across all active warehouses.
     * Bypasses branch scoping. Returns quantities only.
     *
     * @param  int  $productId
     * @return array<int, array<string, mixed>>
     */
    public function locationsForProduct(int $productId): array
    {
        $warehouses = Warehouse::withoutGlobalScopes()
            ->where('is_active', true)
            ->with(['branch' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('warehouse_id')
            ->get();

        $totalActiveWarehouses = $warehouses->count();

        $stocks = DB::table('warehouse_stock')
            ->join('stock_batches', 'warehouse_stock.batch_id', '=', 'stock_batches.batch_id')
            ->where('warehouse_stock.product_id', $productId)
            ->select(
                'warehouse_stock.warehouse_id',
                'warehouse_stock.quantity_on_hand',
                'warehouse_stock.quantity_reserved',
                'warehouse_stock.quantity_available',
                'stock_batches.duty_status',
                'stock_batches.expiry_date'
            )
            ->get();

        $stocksByWarehouse = $stocks->groupBy('warehouse_id');

        $rows = [];
        $totOnHand = 0.0;
        $totReserved = 0.0;
        $totAvailable = 0.0;
        $totSellableAvailable = 0.0;
        $allExpiryDates = [];

        foreach ($warehouses as $wh) {
            $whStocks = $stocksByWarehouse->get($wh->warehouse_id, collect());

            if ($totalActiveWarehouses > 20 && $whStocks->isEmpty()) {
                continue;
            }

            $onHand = (float) $whStocks->sum('quantity_on_hand');
            $reserved = (float) $whStocks->sum('quantity_reserved');
            $available = (float) $whStocks->sum('quantity_available');

            $isBondedWh = ($wh->warehouse_type === 'DUTY_FREE_BONDED');
            $sellable = ! $isBondedWh;

            if ($isBondedWh) {
                $sellableAvailable = 0.0;
            } else {
                $sellableAvailable = (float) $whStocks
                    ->where('duty_status', 'DUTY_PAID')
                    ->filter(function ($s) {
                        return empty($s->expiry_date) || $s->expiry_date >= now()->toDateString();
                    })
                    ->sum('quantity_available');
            }

            $validExpiries = $whStocks
                ->filter(fn ($s) => (float) $s->quantity_on_hand > 0 && ! empty($s->expiry_date))
                ->pluck('expiry_date')
                ->sort()
                ->values();

            $nearestExpiry = $validExpiries->first();
            if ($nearestExpiry) {
                $allExpiryDates[] = $nearestExpiry;
            }

            $locationGroup = (in_array($wh->sales_channel, ['RETAIL', 'GROCERY']) && ! $isBondedWh) ? 'RETAIL_SHOP' : 'WAREHOUSE';

            $totOnHand += $onHand;
            $totReserved += $reserved;
            $totAvailable += $available;
            $totSellableAvailable += $sellableAvailable;

            $rows[] = [
                'warehouse_id' => $wh->warehouse_id,
                'warehouse_code' => $wh->warehouse_code,
                'warehouse_name' => $wh->warehouse_name,
                'branch_id' => $wh->branch_id,
                'branch_name' => $wh->branch?->branch_name,
                'warehouse_type' => $wh->warehouse_type,
                'location_group' => $locationGroup,
                'on_hand' => (int) round($onHand),
                'reserved' => (int) round($reserved),
                'available' => (int) round($available),
                'sellable_available' => (int) round($sellableAvailable),
                'sellable' => $sellable,
                'nearest_expiry' => $nearestExpiry,
                'nearest_expiry_date' => $nearestExpiry,
            ];
        }

        sort($allExpiryDates);
        $overallNearestExpiry = $allExpiryDates[0] ?? null;

        $rows[] = [
            'warehouse_id' => null,
            'warehouse_code' => 'TOTALS',
            'warehouse_name' => 'Totals',
            'branch_id' => null,
            'branch_name' => 'All Locations',
            'warehouse_type' => 'TOTALS',
            'location_group' => 'TOTALS',
            'on_hand' => (int) round($totOnHand),
            'reserved' => (int) round($totReserved),
            'available' => (int) round($totAvailable),
            'sellable_available' => (int) round($totSellableAvailable),
            'sellable' => true,
            'nearest_expiry' => $overallNearestExpiry,
            'nearest_expiry_date' => $overallNearestExpiry,
        ];

        return $rows;
    }
}
