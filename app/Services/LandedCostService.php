<?php

namespace App\Services;

use App\Models\DutyAssessment;
use App\Models\DutyAssessmentItem;
use App\Models\HsCodeDutyRate;
use App\Models\ImportShipment;
use App\Models\LandedCostComponent;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LandedCostService
{
    public function __construct(
        protected UomConversionService $uomConversion
    ) {}

    // -------------------------------------------------------------------------
    // Duty rate resolution
    // -------------------------------------------------------------------------

    /**
     * Resolve the effective duty rate for a product.
     *
     * Priority:
     *  1. If product.is_duty_free_eligible -> 0
     *  2. product.customs_duty_rate_percent if > 0
     *  3. hs_code_duty_rates by product.hs_code
     *  4. 0
     */
    public function resolveDutyRate(Product $product, ?float $override = null): float
    {
        // Explicit per-line override (editable in form)
        if ($override !== null) {
            return (float) $override;
        }

        if ($product->is_duty_free_eligible) {
            return 0.0;
        }

        $productRate = (float) ($product->customs_duty_rate_percent ?? 0);
        if ($productRate > 0) {
            return $productRate;
        }

        if ($product->hs_code) {
            $hsRate = HsCodeDutyRate::where('hs_code', $product->hs_code)->first();
            if ($hsRate) {
                return (float) $hsRate->duty_rate_percent;
            }
        }

        return 0.0;
    }

    // -------------------------------------------------------------------------
    // Build lines from a shipment's PO
    // -------------------------------------------------------------------------

    /**
     * Build assessment line data from an ImportShipment.
     * Returns an array of line arrays ready for the Livewire form.
     */
    public function buildLines(ImportShipment $shipment): array
    {
        $po = $shipment->purchaseOrder;
        if (! $po) {
            return [];
        }

        $items = $po->items()->with(['product.baseUom', 'product.defaultUom'])->get();
        $lines = [];

        foreach ($items as $poItem) {
            $product = $poItem->product;
            if (! $product) {
                continue;
            }

            $baseQty = (int) round((float) $poItem->quantity_ordered);
            $unitCost = (float) $poItem->unit_cost;

            // Carton breakdown
            $conv     = $this->uomConversion->getCartonConversion($product);
            $factor   = $conv ? (float) $conv['carton_factor'] : 1.0;
            $cartons  = $factor > 1 ? (int) floor($baseQty / $factor) : 0;
            $loose    = $factor > 1 ? ($baseQty - $cartons * (int) round($factor)) : $baseQty;
            $enteredUomId = $conv ? (int) $conv['uom_id'] : (int) $product->base_uom_id;
            $enteredQty   = $cartons > 0 ? $cartons : $baseQty;

            $lineCif = round($baseQty * $unitCost, 3);
            $dutyRate = $this->resolveDutyRate($product);

            $lines[] = [
                'product_id'       => $product->product_id,
                'product_name'     => $product->product_name,
                'sku_code'         => $product->sku_code,
                'hs_code'          => $product->hs_code ?? '',
                'po_item_id'       => $poItem->po_item_id,
                'entered_uom_id'   => $enteredUomId,
                'entered_quantity' => $enteredQty,
                'conversion_factor'=> $factor,
                'quantity_base'    => $baseQty,
                'cartons'          => $cartons,
                'loose_base'       => $loose,
                'line_cif_value'   => $lineCif,
                'duty_rate_percent'=> $dutyRate,
                'duty_amount'      => round($lineCif * $dutyRate / 100, 3),
                'allocation_method'=> 'BY_VALUE',
                'allocated_charges'=> 0.0,
                'line_landed_cost' => 0.0,
                'landed_cost_per_base'   => 0.0,
                'landed_cost_per_carton' => 0.0,
                'is_duty_free'     => (bool) $product->is_duty_free_eligible,
                'packing_charge_per_carton' => (float) ($product->packing_charge_per_carton ?? 0),
            ];
        }

        return $lines;
    }

    // -------------------------------------------------------------------------
    // Allocate charges across lines
    // -------------------------------------------------------------------------

    /**
     * Allocate a component amount across lines by the given method.
     *
     * Methods: BY_VALUE, BY_QTY, BY_CARTON
     * Returns array of allocated amounts indexed by line index, summing exactly to $totalAmount.
     */
    public function allocate(array $lines, float $totalAmount, string $method = 'BY_VALUE'): array
    {
        $count = count($lines);
        if ($count === 0 || $totalAmount <= 0) {
            return array_fill(0, $count, 0.0);
        }

        $weights = [];
        foreach ($lines as $i => $line) {
            $weights[$i] = match ($method) {
                'BY_QTY'    => max(1, (int) ($line['quantity_base'] ?? 0)),
                'BY_CARTON' => max(1, (int) ($line['cartons'] ?? 1)),
                default     => max(0.001, (float) ($line['line_cif_value'] ?? 0)),
            };
        }

        $totalWeight = array_sum($weights);
        $allocated   = [];
        $runningSum  = 0.0;

        $lastIdx = array_key_last($lines);
        foreach ($lines as $i => $line) {
            if ($i === $lastIdx) {
                // Remainder to last line so sum is exact
                $allocated[$i] = round($totalAmount - $runningSum, 3);
            } else {
                $share         = round($totalAmount * $weights[$i] / $totalWeight, 3);
                $allocated[$i] = $share;
                $runningSum   += $share;
            }
        }

        return $allocated;
    }

    // -------------------------------------------------------------------------
    // Compute per-line landed costs
    // -------------------------------------------------------------------------

    /**
     * Given lines (with duty already computed) and cost components,
     * compute allocated_charges, line_landed_cost, per_base, per_carton.
     * Modifies $lines in-place and returns them.
     */
    public function computeLandedCosts(array &$lines, array $components): array
    {
        // Reset allocated charges
        foreach ($lines as &$line) {
            $line['allocated_charges'] = 0.0;
        }
        unset($line);

        // Allocate each component
        foreach ($components as $comp) {
            $amount = (float) ($comp['amount'] ?? 0);
            if ($amount <= 0) continue;
            $method = $comp['allocation_method'] ?? 'BY_VALUE';
            $shares = $this->allocate($lines, $amount, $method);
            foreach ($lines as $i => &$line) {
                $line['allocated_charges'] = round(($line['allocated_charges'] ?? 0) + ($shares[$i] ?? 0), 3);
            }
            unset($line);
        }

        // Compute per-line landed cost
        foreach ($lines as &$line) {
            $lineDuty        = round((float)($line['line_cif_value'] ?? 0) * (float)($line['duty_rate_percent'] ?? 0) / 100, 3);
            $line['duty_amount']       = $lineDuty;
            $line['line_landed_cost']  = round((float)$line['line_cif_value'] + $lineDuty + (float)$line['allocated_charges'], 3);

            $baseQty = max(1, (int) ($line['quantity_base'] ?? 1));
            $factor  = max(1.0, (float) ($line['conversion_factor'] ?? 1));

            $line['landed_cost_per_base']   = round($line['line_landed_cost'] / $baseQty, 6);
            $line['landed_cost_per_carton'] = round($line['landed_cost_per_base'] * $factor, 3);
        }
        unset($line);

        return $lines;
    }

    // -------------------------------------------------------------------------
    // Header totals
    // -------------------------------------------------------------------------

    /**
     * Compute header totals from lines and components.
     */
    public function totals(array $lines, array $components): array
    {
        $totalCif     = 0.0;
        $totalDuty    = 0.0;
        $totalLanded  = 0.0;

        foreach ($lines as $line) {
            $totalCif    += (float) ($line['line_cif_value'] ?? 0);
            $totalDuty   += (float) ($line['duty_amount'] ?? 0);
            $totalLanded += (float) ($line['line_landed_cost'] ?? 0);
        }

        $otherCharges = 0.0;
        foreach ($components as $comp) {
            $otherCharges += (float) ($comp['amount'] ?? 0);
        }

        $effectiveRate = $totalCif > 0 ? round($totalDuty / $totalCif * 100, 3) : 0.0;

        return [
            'total_cif'       => round($totalCif, 3),
            'total_duty'      => round($totalDuty, 3),
            'other_charges'   => round($otherCharges, 3),
            'total_landed'    => round($totalLanded, 3),
            'effective_rate'  => $effectiveRate,
        ];
    }

    // -------------------------------------------------------------------------
    // Auto packing component
    // -------------------------------------------------------------------------

    /**
     * Compute auto packing charges = sum of cartons * product.packing_charge_per_carton.
     */
    public function autoPackingCharge(array $lines): float
    {
        $total = 0.0;
        foreach ($lines as $line) {
            $rate    = (float) ($line['packing_charge_per_carton'] ?? 0);
            $cartons = (int)   ($line['cartons'] ?? 0);
            $total  += $cartons * $rate;
        }
        return round($total, 3);
    }

    // -------------------------------------------------------------------------
    // Persist / save
    // -------------------------------------------------------------------------

    /**
     * Save computed assessment items for an assessment.
     * Deletes old items first (idempotent on re-save).
     */
    public function persistItems(DutyAssessment $assessment, array $lines): void
    {
        DutyAssessmentItem::where('assessment_id', $assessment->assessment_id)->delete();

        foreach ($lines as $line) {
            DutyAssessmentItem::create([
                'assessment_id'          => $assessment->assessment_id,
                'product_id'             => $line['product_id'],
                'po_item_id'             => $line['po_item_id'] ?? null,
                'entered_uom_id'         => $line['entered_uom_id'] ?? null,
                'entered_quantity'       => (int) ($line['entered_quantity'] ?? 0),
                'conversion_factor'      => (float) ($line['conversion_factor'] ?? 1),
                'quantity_base'          => (int) ($line['quantity_base'] ?? 0),
                'cartons'                => (int) ($line['cartons'] ?? 0),
                'loose_base'             => (int) ($line['loose_base'] ?? 0),
                'line_cif_value'         => round((float) ($line['line_cif_value'] ?? 0), 3),
                'duty_rate_percent'      => round((float) ($line['duty_rate_percent'] ?? 0), 3),
                'duty_amount'            => round((float) ($line['duty_amount'] ?? 0), 3),
                'allocation_method'      => $line['allocation_method'] ?? 'BY_VALUE',
                'allocated_charges'      => round((float) ($line['allocated_charges'] ?? 0), 3),
                'line_landed_cost'       => round((float) ($line['line_landed_cost'] ?? 0), 3),
                'landed_cost_per_base'   => round((float) ($line['landed_cost_per_base'] ?? 0), 6),
                'landed_cost_per_carton' => round((float) ($line['landed_cost_per_carton'] ?? 0), 3),
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Retrieve landed cost per base unit for a product from an assessment
    // -------------------------------------------------------------------------

    public function getLandedCostPerBase(int $assessmentId, int $productId): ?float
    {
        $item = DutyAssessmentItem::where('assessment_id', $assessmentId)
            ->where('product_id', $productId)
            ->first();

        return $item ? (float) $item->landed_cost_per_base : null;
    }

    // -------------------------------------------------------------------------
    // Auto packing charge for wholesale documents (from line items)
    // -------------------------------------------------------------------------

    /**
     * Determine whether the user is allowed to manually override calculated packing charges.
     */
    public function canOverridePacking(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasRole('Super Admin')
            || $user->hasRole('HQ Admin')
            || $user->hasRole('Branch Admin')
            || $user->hasPermission('Retail & Wholesale Sales', 'APPROVE');
    }

    /**
     * Calculate per-line packing charge breakdown using products.packing_charge_per_carton.
     *
     * Full cartons use the carton factor; loose bottles/cans use (quantity / carton_factor).
     * Each line is rounded to 3 decimals (OMR Baisa) and summed for the total.
     *
     * @return array{lines: array<int, array<string, mixed>>, total: float}
     */
    public function calculatePackingBreakdown(iterable $items): array
    {
        $lines = [];
        $total = 0.0;

        foreach ($items as $item) {
            $productId = (int) (data_get($item, 'product_id') ?? 0);
            if (! $productId) {
                continue;
            }

            $loadedProduct = data_get($item, 'product');
            $product = ($loadedProduct instanceof Product) ? $loadedProduct : Product::find($productId);
            if (! $product) {
                continue;
            }

            $rate = round((float) ($product->packing_charge_per_carton ?? 0), 3);
            if ($rate <= 0) {
                continue;
            }

            $baseQty = (float) (data_get($item, 'quantity') ?? data_get($item, 'quantity_dispatched') ?? 0);
            if ($baseQty <= 0) {
                continue;
            }

            $conv = $this->uomConversion->getCartonConversion($product);
            $factor = ($conv && (float) ($conv['carton_factor'] ?? 0) > 0)
                ? (float) $conv['carton_factor']
                : 1.0;

            $cartonEquivalent = $baseQty / $factor;
            $linePacking = round($cartonEquivalent * $rate, 3);
            $total = round($total + $linePacking, 3);

            $lines[] = [
                'product_id' => $product->product_id,
                'product_name' => $product->product_name,
                'sku_code' => $product->sku_code,
                'quantity' => $baseQty,
                'carton_factor' => $factor,
                'carton_equivalent' => round($cartonEquivalent, 4),
                'rate_per_carton' => $rate,
                'packing_charge' => $linePacking,
            ];
        }

        return [
            'lines' => $lines,
            'total' => $total,
        ];
    }

    /**
     * Calculate total auto packing charge from an array of line items.
     */
    public function autoPackingChargeFromItems(array $items): float
    {
        return (float) $this->calculatePackingBreakdown($items)['total'];
    }
}
