<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Services\Orders\OrderReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, OrderReservationService $orders): JsonResponse
    {
        $order = $orders->create(
            (int) $request->user()->id,
            $request->integer('package_id'),
            $request->integer('quantity'),
        );

        return response()->json([
            'message' => 'تم إنشاء الطلب وحجز الكروت مؤقتاً. أكمل الدفع قبل انتهاء المهلة.',
            'data' => $order,
        ], 201);
    }

    public function destroy(Request $request, int $order, OrderReservationService $orders): JsonResponse
    {
        $record = $orders->cancel((int) $request->user()->id, $order);

        return response()->json([
            'message' => 'تم إلغاء الطلب وتحرير الكروت المحجوزة.',
            'data' => $record,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $orders = $request->user()->orders()->with('items:id,order_id,network_name,package_name,unit_price,quantity,total_price')
            ->latest()->paginate(20);

        return response()->json($orders);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        $record = $request->user()->orders()->with('items')->findOrFail($order);
        return response()->json(['data' => $record]);
    }

    public function cards(Request $request, int $order): JsonResponse
    {
        $record = $request->user()->orders()->where('status', 'paid')->with([
            'items.cards' => fn ($query) => $query->where('status', 'sold')
                ->select(['id', 'order_item_id', 'code_encrypted']),
        ])->findOrFail($order);

        return response()->json(['data' => $record->items->map(fn ($item) => [
            'package_name' => $item->package_name,
            'network_name' => $item->network_name,
            'cards' => $item->cards->map(fn ($card) => [
                'id' => $card->id,
                'code' => $card->code,
            ])->values(),
        ])->values()]);
    }
}
