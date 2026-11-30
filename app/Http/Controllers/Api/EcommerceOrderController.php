<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OnlineOrder;
use App\Services\OnlineOrderService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EcommerceOrderController extends Controller
{
    protected OnlineOrderService $orderService;

    public function __construct(OnlineOrderService $orderService)
    {
        $this->orderService = $orderService;
    }

    /**
     * Create a new online order via API. Idempotent by (source, external_ref).
     */
    public function store(Request $request): JsonResponse
    {
        $apiKey = $request->attributes->get('ecommerce_api_key');

        try {
            $order = $this->orderService->create(
                $request->all(),
                $request->user(),
                $apiKey?->api_key_id
            );

            $statusCode = ($order->wasRecentlyCreated ?? true) ? 201 : 200;

            return response()->json([
                'success' => true,
                'order_no' => $order->order_no,
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'payment_status' => $order->payment_status,
                'source' => $order->source,
                'external_ref' => $order->external_ref,
                'items' => $order->items->map(function ($item) {
                    return [
                        'sku_code' => $item->sku_code,
                        'product_name' => $item->product_name,
                        'quantity' => (float) $item->quantity,
                        'unit_price' => (float) $item->unit_price,
                        'vat_rate' => (float) $item->vat_rate,
                        'vat_amount' => (float) $item->vat_amount,
                        'line_total' => (float) $item->line_total,
                    ];
                }),
                'totals' => [
                    'subtotal' => (float) $order->subtotal,
                    'delivery_fee' => (float) $order->delivery_fee,
                    'vat_total' => (float) $order->vat_total,
                    'grand_total' => (float) $order->grand_total,
                ],
                'delivery' => [
                    'method' => $order->delivery_method,
                    'address' => $order->delivery_address,
                    'city' => $order->city,
                    'notes' => $order->delivery_notes,
                ],
                'created_at' => $order->created_at?->toISOString(),
            ], $statusCode);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Retrieve status, payment status, timeline, items and totals for an online order.
     */
    public function show(Request $request, string $order_no): JsonResponse
    {
        $apiKey = $request->attributes->get('ecommerce_api_key');

        $query = OnlineOrder::where('order_no', $order_no)
            ->with(['items', 'statusLogs']);

        if ($apiKey) {
            $query->where('api_key_id', $apiKey->api_key_id);
        }

        $order = $query->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => "Online order '{$order_no}' not found.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'source' => $order->source,
            'external_ref' => $order->external_ref,
            'customer' => [
                'name' => $order->customer_name,
                'phone' => $order->customer_phone,
                'email' => $order->customer_email,
            ],
            'delivery' => [
                'method' => $order->delivery_method,
                'address' => $order->delivery_address,
                'city' => $order->city,
                'notes' => $order->delivery_notes,
            ],
            'timeline' => $order->statusLogs->map(function ($log) {
                return [
                    'from_status' => $log->from_status,
                    'to_status' => $log->to_status,
                    'note' => $log->note,
                    'created_at' => $log->created_at?->toISOString(),
                ];
            }),
            'items' => $order->items->map(function ($item) {
                return [
                    'sku_code' => $item->sku_code,
                    'product_name' => $item->product_name,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'vat_rate' => (float) $item->vat_rate,
                    'vat_amount' => (float) $item->vat_amount,
                    'line_total' => (float) $item->line_total,
                ];
            }),
            'totals' => [
                'subtotal' => (float) $order->subtotal,
                'delivery_fee' => (float) $order->delivery_fee,
                'vat_total' => (float) $order->vat_total,
                'grand_total' => (float) $order->grand_total,
            ],
            'timestamps' => [
                'placed_at' => $order->placed_at?->toISOString(),
                'confirmed_at' => $order->confirmed_at?->toISOString(),
                'dispatched_at' => $order->dispatched_at?->toISOString(),
                'delivered_at' => $order->delivered_at?->toISOString(),
                'cancelled_at' => $order->cancelled_at?->toISOString(),
            ],
        ]);
    }

    /**
     * Cancel an online order (only NEW orders can be cancelled for now).
     */
    public function cancel(Request $request, string $order_no): JsonResponse
    {
        $apiKey = $request->attributes->get('ecommerce_api_key');

        $query = OnlineOrder::where('order_no', $order_no);

        if ($apiKey) {
            $query->where('api_key_id', $apiKey->api_key_id);
        }

        $order = $query->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => "Online order '{$order_no}' not found.",
            ], 404);
        }

        if (! in_array($order->status, ['NEW', 'CONFIRMED', 'PACKED'])) {
            return response()->json([
                'success' => false,
                'message' => "Order cannot be cancelled in status '{$order->status}'. Only NEW, CONFIRMED, or PACKED orders can be cancelled.",
            ], 422);
        }

        $reason = $request->input('reason', 'Cancelled by customer via API');

        try {
            $updated = $this->orderService->cancel($order, $reason, $request->user());

            return response()->json([
                'success' => true,
                'message' => "Order '{$order_no}' has been cancelled.",
                'order_no' => $updated->order_no,
                'status' => $updated->status,
                'status_label' => $updated->statusLabel(),
                'cancelled_at' => $updated->cancelled_at?->toISOString(),
                'cancel_reason' => $updated->cancel_reason,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
