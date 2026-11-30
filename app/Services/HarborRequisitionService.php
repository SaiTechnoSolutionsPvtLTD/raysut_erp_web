<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\HarborRequisition;
use App\Models\HarborRequisitionItem;
use App\Models\Product;
use App\Models\TaxVatRate;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class HarborRequisitionService
{
    protected DocumentSequenceService $sequenceService;
    protected SalesOrderService $salesOrderService;

    public function __construct(
        DocumentSequenceService $sequenceService,
        SalesOrderService $salesOrderService
    ) {
        $this->sequenceService = $sequenceService;
        $this->salesOrderService = $salesOrderService;
    }

    /**
     * Create a new harbor requisition in DRAFT status.
     */
    public function create(array $data, array $items, User $user): HarborRequisition
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Harbor requisition must contain at least one line item.');
        }

        return DB::transaction(function () use ($data, $items, $user) {
            $branchId = (int) $data['branch_id'];
            $reqNo = $data['requisition_no'] ?? $this->sequenceService->generateNumber($branchId, 'HRQ');

            $preparedItems = $this->prepareItems($items, (int) ($data['agent_customer_id'] ?? 0));
            $totals = $this->calculateTotals($preparedItems);

            $requisition = HarborRequisition::create([
                'requisition_no' => $reqNo,
                'vessel_id' => $data['vessel_id'],
                'agent_customer_id' => $data['agent_customer_id'],
                'branch_id' => $branchId,
                'port_name' => $data['port_name'],
                'berth' => $data['berth'] ?? null,
                'eta_date' => $data['eta_date'],
                'etd_date' => $data['etd_date'] ?? null,
                'delivery_location' => $data['delivery_location'] ?? null,
                'status' => 'DRAFT',
                'requested_by' => $user->user_id,
                'remarks' => $data['remarks'] ?? null,
                'subtotal' => $totals['subtotal'],
                'vat_total' => $totals['vat_total'],
                'grand_total' => $totals['grand_total'],
            ]);

            foreach ($preparedItems as $item) {
                $product = Product::find($item['product_id']);
                $enteredUomId = !empty($item['entered_uom_id']) ? (int) $item['entered_uom_id'] : ($product?->base_uom_id);
                $enteredQty = isset($item['entered_quantity']) ? (float) $item['entered_quantity'] : (float) $item['quantity'];
                $factor = !empty($item['conversion_factor']) ? (float) $item['conversion_factor'] : 1.0;

                HarborRequisitionItem::create([
                    'requisition_id' => $requisition->requisition_id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'entered_uom_id' => $enteredUomId,
                    'entered_quantity' => $enteredQty,
                    'conversion_factor' => $factor,
                    'unit_price' => $item['unit_price'],
                    'vat_rate' => $item['vat_rate'],
                    'line_total' => $item['line_total'],
                ]);
            }

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'REQUISITION_CREATED',
                'record_table' => 'harbor_requisitions',
                'record_id' => $requisition->requisition_id,
                'details_json' => [
                    'requisition_no' => $requisition->requisition_no,
                    'vessel_id' => $requisition->vessel_id,
                    'agent_customer_id' => $requisition->agent_customer_id,
                    'grand_total' => $requisition->grand_total,
                ],
                'ip_address' => request()?->ip(),
            ]);

            return $requisition->load(['vessel', 'agentCustomer', 'branch', 'items.product']);
        });
    }

    /**
     * Update an existing harbor requisition (DRAFT only).
     */
    public function update(HarborRequisition $requisition, array $data, array $items, User $user): HarborRequisition
    {
        if ($requisition->status !== 'DRAFT') {
            throw new InvalidArgumentException("Only DRAFT requisitions can be edited. Current status: {$requisition->status}.");
        }

        if (empty($items)) {
            throw new InvalidArgumentException('Harbor requisition must contain at least one line item.');
        }

        return DB::transaction(function () use ($requisition, $data, $items, $user) {
            $agentId = (int) ($data['agent_customer_id'] ?? $requisition->agent_customer_id);
            $preparedItems = $this->prepareItems($items, $agentId);
            $totals = $this->calculateTotals($preparedItems);

            $requisition->update([
                'vessel_id' => $data['vessel_id'] ?? $requisition->vessel_id,
                'agent_customer_id' => $agentId,
                'branch_id' => $data['branch_id'] ?? $requisition->branch_id,
                'port_name' => $data['port_name'] ?? $requisition->port_name,
                'berth' => $data['berth'] ?? $requisition->berth,
                'eta_date' => $data['eta_date'] ?? $requisition->eta_date,
                'etd_date' => $data['etd_date'] ?? $requisition->etd_date,
                'delivery_location' => $data['delivery_location'] ?? $requisition->delivery_location,
                'remarks' => $data['remarks'] ?? $requisition->remarks,
                'subtotal' => $totals['subtotal'],
                'vat_total' => $totals['vat_total'],
                'grand_total' => $totals['grand_total'],
            ]);

            // Replace line items
            $requisition->items()->delete();
            foreach ($preparedItems as $item) {
                $product = Product::find($item['product_id']);
                $enteredUomId = !empty($item['entered_uom_id']) ? (int) $item['entered_uom_id'] : ($product?->base_uom_id);
                $enteredQty = isset($item['entered_quantity']) ? (float) $item['entered_quantity'] : (float) $item['quantity'];
                $factor = !empty($item['conversion_factor']) ? (float) $item['conversion_factor'] : 1.0;

                HarborRequisitionItem::create([
                    'requisition_id' => $requisition->requisition_id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'entered_uom_id' => $enteredUomId,
                    'entered_quantity' => $enteredQty,
                    'conversion_factor' => $factor,
                    'unit_price' => $item['unit_price'],
                    'vat_rate' => $item['vat_rate'],
                    'line_total' => $item['line_total'],
                ]);
            }

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'REQUISITION_UPDATED',
                'record_table' => 'harbor_requisitions',
                'record_id' => $requisition->requisition_id,
                'details_json' => [
                    'requisition_no' => $requisition->requisition_no,
                    'grand_total' => $requisition->grand_total,
                ],
                'ip_address' => request()?->ip(),
            ]);

            return $requisition->load(['vessel', 'agentCustomer', 'branch', 'items.product']);
        });
    }

    /**
     * Submit a requisition for approval (DRAFT or REJECTED -> SUBMITTED).
     */
    public function submit(HarborRequisition $requisition, User $user): HarborRequisition
    {
        if (! in_array($requisition->status, ['DRAFT', 'REJECTED'], true)) {
            throw new InvalidArgumentException("Cannot submit requisition with status '{$requisition->status}'. Requisition must be in DRAFT or REJECTED status.");
        }

        if ($requisition->items()->count() === 0) {
            throw new InvalidArgumentException('Cannot submit a requisition without line items.');
        }

        $requisition->update([
            'status' => 'SUBMITTED',
            'reject_reason' => null,
        ]);

        AuditLog::create([
            'user_id' => $user->user_id,
            'module_name' => 'Harbor, Grocery & E-Commerce',
            'action' => 'REQUISITION_SUBMITTED',
            'record_table' => 'harbor_requisitions',
            'record_id' => $requisition->requisition_id,
            'details_json' => [
                'requisition_no' => $requisition->requisition_no,
                'status' => 'SUBMITTED',
            ],
            'ip_address' => request()?->ip(),
        ]);

        return $requisition;
    }

    /**
     * Approve a submitted requisition.
     * Enforces APPROVE permission and branch scoping.
     */
    public function approve(HarborRequisition $requisition, User $user): HarborRequisition
    {
        $this->authorizeApproval($requisition, $user);

        if ($requisition->status !== 'SUBMITTED') {
            throw new InvalidArgumentException("Cannot approve requisition with status '{$requisition->status}'. Requisition must be in SUBMITTED status.");
        }

        $requisition->update([
            'status' => 'APPROVED',
            'approved_by' => $user->user_id,
            'approved_at' => now(),
            'reject_reason' => null,
        ]);

        AuditLog::create([
            'user_id' => $user->user_id,
            'module_name' => 'Harbor, Grocery & E-Commerce',
            'action' => 'REQUISITION_APPROVED',
            'record_table' => 'harbor_requisitions',
            'record_id' => $requisition->requisition_id,
            'details_json' => [
                'requisition_no' => $requisition->requisition_no,
                'approved_by' => $user->user_id,
                'approved_at' => now()->toIso8601String(),
            ],
            'ip_address' => request()?->ip(),
        ]);

        return $requisition;
    }

    /**
     * Reject a submitted requisition with required reason.
     */
    public function reject(HarborRequisition $requisition, string $reason, User $user): HarborRequisition
    {
        $this->authorizeApproval($requisition, $user);

        if ($requisition->status !== 'SUBMITTED') {
            throw new InvalidArgumentException("Cannot reject requisition with status '{$requisition->status}'. Requisition must be in SUBMITTED status.");
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new InvalidArgumentException('Rejection reason is required.');
        }

        $requisition->update([
            'status' => 'REJECTED',
            'reject_reason' => $trimmedReason,
        ]);

        AuditLog::create([
            'user_id' => $user->user_id,
            'module_name' => 'Harbor, Grocery & E-Commerce',
            'action' => 'REQUISITION_REJECTED',
            'record_table' => 'harbor_requisitions',
            'record_id' => $requisition->requisition_id,
            'details_json' => [
                'requisition_no' => $requisition->requisition_no,
                'reject_reason' => $trimmedReason,
            ],
            'ip_address' => request()?->ip(),
        ]);

        return $requisition;
    }

    /**
     * Cancel a draft or submitted requisition.
     */
    public function cancel(HarborRequisition $requisition, User $user, ?string $reason = null): HarborRequisition
    {
        if (in_array($requisition->status, ['APPROVED', 'ISSUED', 'INVOICED', 'CANCELLED'], true)) {
            throw new InvalidArgumentException("Cannot cancel requisition with status '{$requisition->status}'.");
        }

        $requisition->update([
            'status' => 'CANCELLED',
            'remarks' => $reason ? ($requisition->remarks ? $requisition->remarks . "\nCancellation reason: " . $reason : "Cancellation reason: " . $reason) : $requisition->remarks,
        ]);

        AuditLog::create([
            'user_id' => $user->user_id,
            'module_name' => 'Harbor, Grocery & E-Commerce',
            'action' => 'REQUISITION_CANCELLED',
            'record_table' => 'harbor_requisitions',
            'record_id' => $requisition->requisition_id,
            'details_json' => [
                'requisition_no' => $requisition->requisition_no,
                'reason' => $reason,
            ],
            'ip_address' => request()?->ip(),
        ]);

        return $requisition;
    }

    /**
     * Issue an APPROVED harbor requisition to a confirmed Sales Order from bonded stock.
     */
    public function issue(
        HarborRequisition $requisition,
        User $user,
        bool $overrideIfBlocked = false,
        ?string $overrideReason = null
    ): HarborRequisition {
        $this->authorizeApproval($requisition, $user);

        if ($requisition->status !== 'APPROVED') {
            throw new InvalidArgumentException("Only APPROVED requisitions can be issued to vessel. Current status: {$requisition->status}.");
        }

        // Find the bonded warehouse of that branch
        $bondedWarehouse = \App\Models\Warehouse::where('branch_id', $requisition->branch_id)
            ->where('warehouse_type', 'DUTY_FREE_BONDED')
            ->where('is_active', true)
            ->first();

        if (! $bondedWarehouse) {
            $bondedWarehouse = \App\Models\Warehouse::where('warehouse_type', 'DUTY_FREE_BONDED')
                ->where('is_active', true)
                ->first();
        }

        if (! $bondedWarehouse) {
            throw new InvalidArgumentException("No active bonded warehouse found for branch #{$requisition->branch_id}. Ship supply requires a DUTY_FREE_BONDED warehouse.");
        }

        return DB::transaction(function () use ($requisition, $bondedWarehouse, $user, $overrideIfBlocked, $overrideReason) {
            $itemsData = [];
            foreach ($requisition->items as $it) {
                $itemsData[] = [
                    'product_id' => $it->product_id,
                    'quantity' => (float) $it->quantity,
                    'entered_uom_id' => $it->entered_uom_id,
                    'entered_quantity' => $it->entered_quantity,
                    'conversion_factor' => $it->conversion_factor,
                    'unit_price' => (float) $it->unit_price,
                    'vat_rate' => (float) $it->vat_rate,
                ];
            }

            $orderData = [
                'order_channel' => 'HARBOR',
                'requisition_id' => $requisition->requisition_id,
                'customer_id' => $requisition->agent_customer_id,
                'branch_id' => $requisition->branch_id,
                'warehouse_id' => $bondedWarehouse->warehouse_id,
                'notes' => "Ship supply for {$requisition->vessel?->vessel_name} (Req #{$requisition->requisition_no})",
                'packing_charge' => app(\App\Services\LandedCostService::class)->autoPackingChargeFromItems($itemsData),
                'packing_vat_rate' => 0.0,
                'is_packing_manual' => false,
            ];

            // 1. Create SalesOrder
            $order = $this->salesOrderService->create($orderData, $itemsData, $user);

            // 2. Confirm SalesOrder (credit check applies, with usual override rule)
            $this->salesOrderService->confirm($order, $user, $overrideIfBlocked, $overrideReason);

            // 3. Update requisition
            $requisition->update([
                'sales_order_id' => $order->order_id,
                'status' => 'ISSUED',
            ]);

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Harbor, Grocery & E-Commerce',
                'action' => 'REQUISITION_ISSUED',
                'record_table' => 'harbor_requisitions',
                'record_id' => $requisition->requisition_id,
                'details_json' => [
                    'requisition_no' => $requisition->requisition_no,
                    'so_no' => $order->so_no,
                    'sales_order_id' => $order->order_id,
                    'status' => 'ISSUED',
                ],
                'ip_address' => request()?->ip(),
            ]);

            return $requisition->fresh(['salesOrder', 'items', 'vessel', 'agentCustomer', 'branch']);
        });
    }

    /**
     * Prepare lines with pricing and default zero-rated VAT.
     */
    public function prepareItems(array $items, int $agentCustomerId): array
    {
        $prepared = [];
        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $qty = (float) $item['quantity'];

            // Auto-fill price if null or missing
            if (! isset($item['unit_price']) || $item['unit_price'] === null || $item['unit_price'] === '') {
                $unitPrice = $this->salesOrderService->resolveWholesalePrice($productId, $qty, $agentCustomerId ?: null);
            } else {
                $unitPrice = (float) $item['unit_price'];
            }

            // Default VAT rate: 0.00% (zero-rated supply to vessels)
            $vatRate = isset($item['vat_rate']) && $item['vat_rate'] !== null && $item['vat_rate'] !== ''
                ? (float) $item['vat_rate']
                : 0.0;

            $lineSubtotal = round($qty * $unitPrice, 3);
            $vatAmount = round($lineSubtotal * ($vatRate / 100), 3);
            $lineTotal = round($lineSubtotal + $vatAmount, 3);

            $prepared[] = [
                'product_id' => $productId,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'vat_rate' => $vatRate,
                'line_subtotal' => $lineSubtotal,
                'vat_amount' => $vatAmount,
                'line_total' => $lineTotal,
            ];
        }

        return $prepared;
    }

    /**
     * Calculate subtotal, vat_total, grand_total.
     */
    public function calculateTotals(array $preparedItems): array
    {
        $subtotal = 0.0;
        $vatTotal = 0.0;

        foreach ($preparedItems as $item) {
            $subtotal += $item['line_subtotal'] ?? round($item['quantity'] * $item['unit_price'], 3);
            $vatTotal += $item['vat_amount'] ?? round(($item['quantity'] * $item['unit_price']) * ($item['vat_rate'] / 100), 3);
        }

        $subtotal = round($subtotal, 3);
        $vatTotal = round($vatTotal, 3);
        $grandTotal = round($subtotal + $vatTotal, 3);

        return [
            'subtotal' => $subtotal,
            'vat_total' => $vatTotal,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * Authorize user for approval / rejection.
     */
    protected function authorizeApproval(HarborRequisition $requisition, User $user): void
    {
        if ($user->hasRole('Super Admin')) {
            return;
        }

        $hasPerm = $user->hasPermission('Harbor, Grocery & E-Commerce', 'APPROVE');
        if (! $hasPerm) {
            throw new AuthorizationException('User lacks APPROVE permission for Harbor, Grocery & E-Commerce.');
        }

        // Branch scoping check
        if (! $user->hasRole('HQ Admin')) {
            $accessibleBranchIds = $user->branches->pluck('branch_id')->push($user->default_branch_id)->filter();
            if (! $accessibleBranchIds->contains($requisition->branch_id)) {
                throw new AuthorizationException("User cannot approve requisitions for branch #{$requisition->branch_id}.");
            }
        }
    }
}
