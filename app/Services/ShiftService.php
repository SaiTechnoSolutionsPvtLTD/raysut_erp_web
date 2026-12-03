<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CashierShift;
use App\Models\Counter;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ShiftService
{
    /**
     * Open a new cashier shift.
     *
     * @throws Exception
     */
    public function open(User $user, int $counterId, float $openingFloat, ?string $notes = null): CashierShift
    {
        return DB::transaction(function () use ($user, $counterId, $openingFloat, $notes) {
            // Check 1: One open shift per cashier
            $existingUserShift = CashierShift::where('user_id', $user->user_id)
                ->where('status', 'OPEN')
                ->first();

            if ($existingUserShift) {
                throw new Exception("Cashier already has an active open shift (#{$existingUserShift->shift_id}). Please close it before opening a new shift.");
            }

            // Check 2: One open shift per counter
            $existingCounterShift = CashierShift::where('counter_id', $counterId)
                ->where('status', 'OPEN')
                ->first();

            if ($existingCounterShift) {
                throw new Exception("Counter #{$counterId} already has an active open shift by user #{$existingCounterShift->user_id}.");
            }

            $counter = Counter::with('branch')->findOrFail($counterId);

            if (! $counter->is_active) {
                throw new Exception("Cannot open shift: Counter '{$counter->counter_name}' is currently inactive.");
            }

            // Check: Retail or Grocery channel and valid branch required
            if ($counter->sales_channel !== 'RETAIL' && $counter->sales_channel !== 'GROCERY') {
                throw new Exception("Cannot open shift: Counter '{$counter->counter_name}' is not a RETAIL counter.");
            }

            if ($counter->sales_channel === 'RETAIL' && $counter->branch && ! in_array($counter->branch->branch_type, ['RETAIL', 'MIXED'])) {
                throw new Exception("Cannot open shift: Counter '{$counter->counter_name}' belongs to a non-retail branch ({$counter->branch->branch_name}).");
            }

            if ($counter->sales_channel === 'GROCERY' && $counter->branch && ! in_array($counter->branch->branch_type, ['GROCERY', 'MIXED'])) {
                throw new Exception("Cannot open shift: Counter '{$counter->counter_name}' belongs to a non-grocery branch ({$counter->branch->branch_name}).");
            }

            // Check 3: Cashier-to-counter assignment (enforced for cashiers; Super Admin, HQ Admin, and Branch Admin have managerial override)
            if (! $user->hasRole('Super Admin') && ! $user->hasRole('HQ Admin') && ! $user->hasRole('Branch Admin')) {
                if ($counter->assigned_user_id !== null && (int) $counter->assigned_user_id !== (int) $user->user_id) {
                    throw new Exception("Counter '{$counter->counter_name}' is assigned to another cashier.");
                }
            }

            return CashierShift::create([
                'user_id' => $user->user_id,
                'counter_id' => $counter->counter_id,
                'branch_id' => $counter->branch_id,
                'opened_at' => now(),
                'opening_float' => $openingFloat,
                'expected_cash' => $openingFloat, // Initial expected cash equals float
                'card_total' => 0.000,
                'variance' => 0.000,
                'variance_status' => 'NONE',
                'status' => 'OPEN',
                'notes' => $notes,
            ]);
        });
    }

    /**
     * Close and reconcile a cashier shift.
     *
     * @throws Exception
     */
    public function close(CashierShift $shift, float $countedCash, float $cardTotal = 0.000, ?string $notes = null, float $varianceThreshold = 5.000, ?User $closedBy = null): CashierShift
    {
        if ($shift->status !== 'OPEN') {
            throw new Exception("Shift #{$shift->shift_id} is not open and cannot be closed.");
        }

        return DB::transaction(function () use ($shift, $countedCash, $cardTotal, $notes, $varianceThreshold, $closedBy) {
            // Block closing if shift has unfinished sales
            if (Schema::hasTable('retail_sales')) {
                $hasUnfinished = DB::table('retail_sales')
                    ->where('cashier_shift_id', $shift->shift_id)
                    ->whereNotIn('status', ['COMPLETED', 'VOIDED'])
                    ->exists();

                if ($hasUnfinished) {
                    throw new Exception("Cannot close shift #{$shift->shift_id}: Shift has unfinished sales transactions.");
                }
            }

            // Calculate cash net and card sales from retail_sales table for this shift
            $cashNetSales = 0.000;
            $cardSalesFromDb = 0.000;

            if (Schema::hasTable('retail_sales')) {
                $completedSales = DB::table('retail_sales')
                    ->where('cashier_shift_id', $shift->shift_id)
                    ->where('status', 'COMPLETED')
                    ->get();

                foreach ($completedSales as $sale) {
                    $cashNet = (float) $sale->cash_amount - (float) $sale->change_given;
                    $cashNetSales += max(0, $cashNet);
                    $cardSalesFromDb += (float) $sale->card_amount;
                }
            }

            // Expected cash in drawer = opening float + net cash collected from retail sales
            $expectedCash = (float) $shift->opening_float + $cashNetSales;
            $variance = $countedCash - $expectedCash;

            // Card total: use cardSalesFromDb if sales exist, otherwise use card slips count provided
            $finalCardTotal = $cardSalesFromDb > 0 ? $cardSalesFromDb : $cardTotal;

            // Determine variance status based on threshold
            $varianceStatus = 'BALANCED';
            if (abs($variance) > $varianceThreshold) {
                $varianceStatus = 'FLAGGED';
            } elseif ($variance > 0) {
                $varianceStatus = 'OVER';
            } elseif ($variance < 0) {
                $varianceStatus = 'SHORT';
            }

            $shift->closed_at = now();
            $shift->expected_cash = $expectedCash;
            $shift->counted_cash = $countedCash;
            $shift->card_total = $finalCardTotal;
            $shift->variance = $variance;
            $shift->variance_status = $varianceStatus;
            $shift->status = $varianceStatus === 'FLAGGED' ? 'CLOSED' : 'RECONCILED';
            if ($notes) {
                $shift->notes = $shift->notes ? trim($shift->notes . "\nClosing Notes: " . $notes) : $notes;
            }

            // Build and persist report snapshot within the transaction
            $reportSnapshot = $this->buildReport($shift);
            $shift->report_snapshot = $reportSnapshot;
            $shift->report_generated_at = now();
            $shift->save();

            // Record in audit log with user who closed it
            $closer = $closedBy ?? auth()->user();
            AuditLog::create([
                'user_id' => $closer?->user_id ?? $shift->user_id,
                'module_name' => 'Branch & Shift Operations',
                'action' => 'SHIFT_CLOSE',
                'record_table' => 'cashier_shifts',
                'record_id' => $shift->shift_id,
                'details_json' => [
                    'closed_by' => $closer?->user_id ?? $shift->user_id,
                    'closed_by_name' => $closer?->full_name ?? ($closer?->username ?? 'System'),
                    'counted_cash' => $countedCash,
                    'expected_cash' => $expectedCash,
                    'card_total' => $finalCardTotal,
                    'variance' => $variance,
                    'variance_status' => $varianceStatus,
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);

            // Auto-post non-flagged shift variance to General Ledger (guarded: never blocks closing)
            if ($varianceStatus !== 'FLAGGED') {
                $financePosting = app(FinancePostingService::class);
                $financePosting->guard(
                    fn () => $financePosting->postShiftVariance($shift),
                    [
                        'event' => 'shift_close_variance',
                        'record_table' => 'cashier_shifts',
                        'record_id' => $shift->shift_id,
                        'variance_status' => $varianceStatus,
                        'user_id' => $closer?->user_id ?? $shift->user_id,
                    ]
                );
            }

            return $shift->fresh();
        });
    }

    /**
     * Supervisor approval workflow for flagged shifts.
     *
     * @throws Exception
     */
    public function approve(CashierShift $shift, User $approver, ?string $notes = null): CashierShift
    {
        if ($shift->variance_status !== 'FLAGGED') {
            throw new Exception("Only shifts flagged for variance require supervisor approval.");
        }

        return DB::transaction(function () use ($shift, $approver, $notes) {
            $shift->update([
                'approved_by' => $approver->user_id,
                'approved_at' => now(),
                'variance_status' => 'APPROVED',
                'status' => 'RECONCILED',
                'notes' => $notes ? trim($shift->notes . "\nSupervisor Approval: " . $notes) : $shift->notes,
            ]);

            $freshShift = $shift->fresh();

            // Post approved cash variance to General Ledger (guarded: never blocks approval)
            $financePosting = app(FinancePostingService::class);
            $financePosting->guard(
                fn () => $financePosting->postShiftVariance($freshShift),
                [
                    'event' => 'shift_approve_variance',
                    'record_table' => 'cashier_shifts',
                    'record_id' => $freshShift->shift_id,
                    'user_id' => $approver->user_id,
                ]
            );

            return $freshShift;
        });
    }

    /**
     * Supervisor rejection workflow for flagged shifts.
     *
     * @throws Exception
     */
    public function reject(CashierShift $shift, User $approver, ?string $notes = null): CashierShift
    {
        if ($shift->variance_status !== 'FLAGGED') {
            throw new Exception("Only shifts flagged for variance require supervisor review.");
        }

        $shift->update([
            'approved_by' => $approver->user_id,
            'approved_at' => now(),
            'variance_status' => 'REJECTED',
            'status' => 'FLAGGED',
            'notes' => $notes ? trim($shift->notes . "\nSupervisor Rejection: " . $notes) : $shift->notes,
        ]);

        return $shift->fresh();
    }

    /**
     * Build comprehensive report array for a shift.
     */
    public function buildReport(CashierShift $shift): array
    {
        $shift->loadMissing(['user', 'counter.branch', 'branch', 'approver']);

        $numSales = 0;
        $numVoids = 0;
        $grossSales = 0.000;
        $vatTotal = 0.000;
        $netSales = 0.000;
        $discountTotal = 0.000;
        $cashTotal = 0.000;
        $cardTotal = 0.000;
        $otherTotal = 0.000;
        $channelBreakdown = [
            'RETAIL' => ['count' => 0, 'gross_total' => 0.000],
            'GROCERY' => ['count' => 0, 'gross_total' => 0.000],
        ];

        if (Schema::hasTable('retail_sales')) {
            $salesQuery = DB::table('retail_sales')
                ->where('cashier_shift_id', $shift->shift_id);

            $completedSales = (clone $salesQuery)->where('status', 'COMPLETED')->get();
            $numSales = $completedSales->count();
            $numVoids = (clone $salesQuery)->where('status', 'VOIDED')->count();

            foreach ($completedSales as $sale) {
                $ch = $sale->sale_channel ?? 'RETAIL';
                if (! isset($channelBreakdown[$ch])) {
                    $channelBreakdown[$ch] = ['count' => 0, 'gross_total' => 0.000];
                }
                $channelBreakdown[$ch]['count']++;
                $channelBreakdown[$ch]['gross_total'] = round($channelBreakdown[$ch]['gross_total'] + (float) $sale->grand_total, 3);

                $grossSales += (float) $sale->grand_total;
                $vatTotal += (float) $sale->vat_total;
                $discountTotal += (float) ($sale->discount_total ?? 0);
                $netSales += (float) (($sale->subtotal ?? 0) - ($sale->discount_total ?? 0));

                $netCash = max(0, (float) $sale->cash_amount - (float) $sale->change_given);
                $cashTotal += $netCash;
                $cardTotal += (float) $sale->card_amount;

                if ($sale->payment_method !== 'CASH' && $sale->payment_method !== 'CARD' && $sale->payment_method !== 'SPLIT') {
                    $otherTotal += (float) $sale->grand_total;
                }
            }
        }

        // Top selling items
        $topSellingItems = [];
        if (Schema::hasTable('retail_sale_items') && Schema::hasTable('retail_sales') && Schema::hasTable('products')) {
            $topSellingItems = DB::table('retail_sale_items')
                ->join('retail_sales', 'retail_sales.id', '=', 'retail_sale_items.retail_sale_id')
                ->join('products', 'products.product_id', '=', 'retail_sale_items.product_id')
                ->where('retail_sales.cashier_shift_id', $shift->shift_id)
                ->where('retail_sales.status', 'COMPLETED')
                ->select(
                    'products.product_name',
                    'products.sku_code',
                    DB::raw('SUM(retail_sale_items.quantity) as total_quantity'),
                    DB::raw('SUM(retail_sale_items.line_total) as total_amount')
                )
                ->groupBy('products.product_id', 'products.product_name', 'products.sku_code')
                ->orderByDesc('total_quantity')
                ->limit(5)
                ->get()
                ->map(fn($item) => [
                    'product_name' => $item->product_name,
                    'sku_code' => $item->sku_code,
                    'quantity' => (float) $item->total_quantity,
                    'amount' => (float) $item->total_amount,
                ])
                ->all();
        }

        return [
            'shift' => [
                'shift_id' => $shift->shift_id,
                'sequence_label' => $shift->shift_sequence_label,
                'status' => $shift->status,
                'variance_status' => $shift->variance_status,
                'notes' => $shift->notes,
                'opened_at' => $shift->opened_at?->toIso8601String(),
                'closed_at' => $shift->closed_at?->toIso8601String(),
                'approved_at' => $shift->approved_at?->toIso8601String(),
                'approved_by_name' => $shift->approver?->full_name,
            ],
            'counter' => [
                'counter_id' => $shift->counter_id,
                'counter_code' => $shift->counter?->counter_code,
                'counter_name' => $shift->counter?->counter_name,
                'branch_code' => $shift->branch?->branch_code ?? $shift->counter?->branch?->branch_code,
                'branch_name' => $shift->branch?->branch_name ?? $shift->counter?->branch?->branch_name,
            ],
            'cashier' => [
                'user_id' => $shift->user_id,
                'full_name' => $shift->user?->full_name,
                'username' => $shift->user?->username,
                'email' => $shift->user?->email,
            ],
            'sales_summary' => [
                'sales_count' => $numSales,
                'voids_count' => $numVoids,
                'gross_sales' => round($grossSales, 3),
                'discount' => round($discountTotal, 3),
                'vat' => round($vatTotal, 3),
                'net_sales' => round($netSales, 3),
            ],
            'payment_modes' => [
                'cash' => round($cashTotal, 3),
                'card' => round($cardTotal, 3),
                'other' => round($otherTotal, 3),
            ],
            'reconciliation' => [
                'opening_float' => (float) $shift->opening_float,
                'expected_cash' => (float) $shift->expected_cash,
                'counted_cash' => (float) ($shift->counted_cash ?? 0),
                'card_slips_total' => (float) ($shift->card_total ?? 0),
                'variance' => (float) ($shift->variance ?? 0),
                'variance_status' => $shift->variance_status,
                'status' => $shift->status,
            ],
            'top_selling_items' => $topSellingItems,
            'sales_channel_breakdown' => $channelBreakdown,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Get active shift for a given user.
     */
    public function getCurrentShift(User $user): ?CashierShift
    {
        return CashierShift::where('user_id', $user->user_id)
            ->where('status', 'OPEN')
            ->first();
    }
}
