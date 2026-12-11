<?php

namespace App\Http\Controllers\Api\Tally;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Tally\TallyOrderService;
use Illuminate\Http\Request;

class TallyOrderController extends Controller
{
    public function pending(Request $request, TallyOrderService $service)
    {
        $limit = (int) $request->input('limit', 50);
        $cursor = $request->filled('cursor') ? (int) $request->input('cursor') : null;
        $result = $service->pendingOrders($limit, $cursor);

        return response()->json([
            'success' => true,
            'message' => 'Pending orders fetched successfully.',
            'data' => [
                'orders' => $result['orders'],
                'pagination' => $result['pagination'],
            ],
        ]);
    }

    public function show(Request $request, $orderId, TallyOrderService $service)
    {
        $order = Order::query()
            ->with(['items', 'items.plan', 'customer', 'plan', 'partner', 'orderPoDetails'])
            ->find((int) $orderId);
        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Order fetched successfully.',
            'data' => [
                'order' => $service->orderPayload($order),
            ],
        ]);
    }

    public function ack(Request $request, $orderId, TallyOrderService $service)
    {
        $validated = $request->validate([
            'tally_ref' => 'nullable|string|max:191',
            'status' => 'nullable|string|max:50',
        ]);

        $order = Order::query()->find((int) $orderId);
        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
                'data' => null,
            ], 404);
        }

        $order = $service->acknowledge(
            $order,
            $validated['tally_ref'] ?? null,
            $validated['status'] ?? 'received'
        );

        return response()->json([
            'success' => true,
            'message' => 'Order acknowledged.',
            'data' => [
                'order' => $service->orderPayload($order),
            ],
        ]);
    }
}
