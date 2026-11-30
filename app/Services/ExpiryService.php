<?php

namespace App\Services;

use App\Models\StockBatch;
use App\Models\SystemSetting;
use App\Models\WarehouseStock;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;
use InvalidArgumentException;

class ExpiryService
{
    /**
     * Get the warning threshold in days (default 90), seeded on first access.
     */
    public function getWarningDays(): int
    {
        $setting = SystemSetting::firstOrCreate(
            ['setting_key' => 'expiry_warning_days'],
            ['setting_value' => '90', 'description' => 'Threshold days for warning expiry status']
        );

        return (int) $setting->setting_value;
    }

    /**
     * Get the critical threshold in days (default 30), seeded on first access.
     */
    public function getCriticalDays(): int
    {
        $setting = SystemSetting::firstOrCreate(
            ['setting_key' => 'expiry_critical_days'],
            ['setting_value' => '30', 'description' => 'Threshold days for critical expiry status']
        );

        return (int) $setting->setting_value;
    }

    /**
     * Update expiry threshold settings.
     * Enforces: critical < warning, and both >= 1.
     */
    public function updateSettings(int $warningDays, int $criticalDays): void
    {
        if ($warningDays < 1 || $criticalDays < 1) {
            throw new InvalidArgumentException('Expiry threshold days must be greater than or equal to 1.');
        }

        if ($criticalDays >= $warningDays) {
            throw new InvalidArgumentException('Critical days threshold must be strictly less than warning days.');
        }

        SystemSetting::updateOrCreate(
            ['setting_key' => 'expiry_warning_days'],
            ['setting_value' => (string) $warningDays, 'description' => 'Threshold days for warning expiry status']
        );

        SystemSetting::updateOrCreate(
            ['setting_key' => 'expiry_critical_days'],
            ['setting_value' => (string) $criticalDays, 'description' => 'Threshold days for critical expiry status']
        );
    }

    /**
     * Determine the expiry status for a given date.
     * - EXPIRED: before today (< 0 days)
     * - CRITICAL: within critical days (0 .. critical_days)
     * - WARNING: within warning days (critical_days + 1 .. warning_days)
     * - OK: beyond warning days (> warning_days)
     * - NONE: null or empty date
     */
    public function statusFor(?string $date): string
    {
        if (empty($date)) {
            return 'NONE';
        }

        $today = now()->startOfDay();
        $targetDate = Carbon::parse($date)->startOfDay();

        $days = (int) $today->diffInDays($targetDate, false);

        if ($days < 0) {
            return 'EXPIRED';
        }

        $criticalDays = $this->getCriticalDays();
        if ($days <= $criticalDays) {
            return 'CRITICAL';
        }

        $warningDays = $this->getWarningDays();
        if ($days <= $warningDays) {
            return 'WARNING';
        }

        return 'OK';
    }

    /**
     * Return summary metrics: counts and stock value at risk for EXPIRED, CRITICAL, and WARNING.
     */
    public function summary(?int $branchId = null, ?int $warehouseId = null): array
    {
        $rows = $this->rows([
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
        ]);

        $summary = [
            'EXPIRED' => ['count' => 0, 'value' => 0.0],
            'CRITICAL' => ['count' => 0, 'value' => 0.0],
            'WARNING' => ['count' => 0, 'value' => 0.0],
            'expired_count' => 0,
            'expired_value' => 0.0,
            'critical_count' => 0,
            'critical_value' => 0.0,
            'warning_count' => 0,
            'warning_value' => 0.0,
            'total_count' => 0,
            'value_at_risk' => 0.0,
            'badge_count' => 0,
        ];

        foreach ($rows as $row) {
            $status = $row->status;
            if (in_array($status, ['EXPIRED', 'CRITICAL', 'WARNING'], true)) {
                $summary[$status]['count']++;
                $summary[$status]['value'] = round($summary[$status]['value'] + (float) $row->value, 3);
            }
        }

        $summary['expired_count'] = $summary['EXPIRED']['count'];
        $summary['expired_value'] = $summary['EXPIRED']['value'];
        $summary['critical_count'] = $summary['CRITICAL']['count'];
        $summary['critical_value'] = $summary['CRITICAL']['value'];
        $summary['warning_count'] = $summary['WARNING']['count'];
        $summary['warning_value'] = $summary['WARNING']['value'];

        $summary['total_count'] = $summary['expired_count'] + $summary['critical_count'] + $summary['warning_count'];
        $summary['value_at_risk'] = round($summary['expired_value'] + $summary['critical_value'] + $summary['warning_value'], 3);
        $summary['badge_count'] = $summary['expired_count'] + $summary['critical_count'];

        return $summary;
    }

    /**
     * Get badge count for sidebar (EXPIRED + CRITICAL).
     */
    public function badgeCount(): int
    {
        return (int) Cache::remember('expiry_badge_count', 60, function () {
            $criticalDays = $this->getCriticalDays();
            $thresholdDate = now()->addDays($criticalDays)->endOfDay()->toDateString();

            return (int) DB::table('warehouse_stock')
                ->join('stock_batches', 'stock_batches.batch_id', '=', 'warehouse_stock.batch_id')
                ->where('warehouse_stock.quantity_on_hand', '>', 0)
                ->whereNotNull('stock_batches.expiry_date')
                ->where('stock_batches.expiry_date', '<=', $thresholdDate)
                ->count();
        });
    }

    /**
     * Return batch rows with product, category, brand, warehouse, branch, on-hand quantity,
     * expiry date, days left, status, value, and action using one query with eager loading (no N+1).
     *
     * @param array $filters [branch_id, warehouse_id, category_id, brand_id, status, search]
     * @return Collection<Fluent>
     */
    public function rows(array $filters = []): Collection
    {
        $query = WarehouseStock::with([
            'warehouse.branch',
            'product.category',
            'product.brand',
            'batch.actionBy',
        ])
        ->where('quantity_on_hand', '>', 0)
        ->whereHas('batch');

        if (!empty($filters['warehouse_id'])) {
            $query->where('warehouse_id', (int) $filters['warehouse_id']);
        } elseif (!empty($filters['branch_id'])) {
            $query->whereHas('warehouse', fn ($q) => $q->where('branch_id', (int) $filters['branch_id']));
        }

        if (!empty($filters['category_id'])) {
            $query->whereHas('product', fn ($q) => $q->where('category_id', (int) $filters['category_id']));
        }

        if (!empty($filters['brand_id'])) {
            $query->whereHas('product', fn ($q) => $q->where('brand_id', (int) $filters['brand_id']));
        }

        if (!empty($filters['search'])) {
            $term = trim($filters['search']);
            $query->where(function ($q) use ($term) {
                $q->whereHas('batch', fn ($b) => $b->where('batch_number', 'like', "%{$term}%"))
                  ->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', "%{$term}%")
                      ->orWhere('sku_code', 'like', "%{$term}%")
                      ->orWhere('barcode', 'like', "%{$term}%"));
            });
        }

        $stocks = $query->get();

        $criticalDays = $this->getCriticalDays();
        $warningDays = $this->getWarningDays();
        $today = now()->startOfDay();

        $statusFilter = !empty($filters['status']) ? strtoupper(trim($filters['status'])) : null;

        $results = new Collection();

        foreach ($stocks as $stock) {
            $batch = $stock->batch;
            $expDate = $batch?->expiry_date;
            $expString = $expDate ? $expDate->format('Y-m-d') : null;

            if ($expDate) {
                $targetDate = Carbon::parse($expDate)->startOfDay();
                $daysLeft = (int) $today->diffInDays($targetDate, false);
                if ($daysLeft < 0) {
                    $status = 'EXPIRED';
                } elseif ($daysLeft <= $criticalDays) {
                    $status = 'CRITICAL';
                } elseif ($daysLeft <= $warningDays) {
                    $status = 'WARNING';
                } else {
                    $status = 'OK';
                }
            } else {
                $daysLeft = null;
                $status = 'NONE';
            }

            if ($statusFilter && $statusFilter !== 'ALL' && $status !== $statusFilter) {
                continue;
            }

            $costPerUnit = (float) ($batch?->cost_per_unit ?? 0);
            $qtyOnHand = (float) $stock->quantity_on_hand;
            $value = round($qtyOnHand * $costPerUnit, 3);

            $results->push(new Fluent([
                'stock_id' => $stock->stock_id,
                'batch_id' => $batch?->batch_id,
                'batch_number' => $batch?->batch_number,
                'batch' => $batch,
                'product_id' => $stock->product_id,
                'product' => $stock->product,
                'category' => $stock->product?->category,
                'brand' => $stock->product?->brand,
                'warehouse_id' => $stock->warehouse_id,
                'warehouse' => $stock->warehouse,
                'branch_id' => $stock->warehouse?->branch_id,
                'branch' => $stock->warehouse?->branch,
                'quantity_on_hand' => $qtyOnHand,
                'on_hand_quantity' => $qtyOnHand,
                'on_hand' => $qtyOnHand,
                'cost_per_unit' => $costPerUnit,
                'expiry_date' => $expString,
                'days_left' => $daysLeft,
                'status' => $status,
                'value' => $value,
                'value_at_risk' => $value,
                'action' => $batch?->expiry_action,
                'action_note' => $batch?->expiry_action_note,
                'action_by' => $batch?->actionBy,
                'action_at' => $batch?->expiry_action_at,
            ]));
        }

        return $results;
    }
}
