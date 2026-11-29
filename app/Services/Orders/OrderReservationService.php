<?php

namespace App\Services\Orders;

use App\Models\Card;
use App\Models\Order;
use App\Models\Package;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderReservationService
{
    public function create(int $customerId, int $packageId, int $quantity): Order
    {
        return DB::transaction(function () use ($customerId, $packageId, $quantity): Order {
            $package = Package::query()->with('network')
                ->whereKey($packageId)->where('is_active', true)->lockForUpdate()->firstOrFail();

            if ($package->network->status !== 'active') {
                throw ValidationException::withMessages(['package_id' => 'هذه الشبكة غير متاحة للبيع حالياً.']);
            }

            $cards = Card::query()->where('package_id', $package->id)
                ->where('status', 'available')->orderBy('id')
                ->limit($quantity)->lockForUpdate()->get(['id']);

            if ($cards->count() !== $quantity) {
                throw ValidationException::withMessages(['quantity' => 'المخزون المتاح لا يكفي للكمية المطلوبة.']);
            }

            $total = $package->price * $quantity;
            $order = Order::query()->create([
                'number' => 'NC-' . Str::upper(Str::random(12)),
                'customer_id' => $customerId,
                'subtotal' => $total,
                'total' => $total,
                'currency' => $package->currency,
                'status' => 'pending',
                'expires_at' => now()->addMinutes((int) config('cards.reservation_minutes', 10)),
            ]);

            $item = $order->items()->create([
                'network_id' => $package->network_id,
                'package_id' => $package->id,
                'network_name' => $package->network->name,
                'package_name' => $package->name,
                'unit_price' => $package->price,
                'quantity' => $quantity,
                'total_price' => $total,
            ]);

            Card::query()->whereKey($cards->modelKeys())->where('status', 'available')->update([
                'status' => 'reserved',
                'order_item_id' => $item->id,
                'reserved_at' => now(),
                'updated_at' => now(),
            ]);

            return $order->load('items');
        }, attempts: 3);
    }

    public function cancel(int $customerId, int $orderId): Order
    {
        return DB::transaction(function () use ($customerId, $orderId): Order {
            $order = Order::query()->whereKey($orderId)->where('customer_id', $customerId)
                ->lockForUpdate()->firstOrFail();

            if (in_array($order->status, ['cancelled', 'expired'], true)) {
                return $order->load('items');
            }

            if ($order->status !== 'pending') {
                throw ValidationException::withMessages(['order' => 'لا يمكن إلغاء طلب تم دفعه أو معالجته.']);
            }

            $itemIds = $order->items()->pluck('id');
            Card::query()->whereIn('order_item_id', $itemIds)->where('status', 'reserved')->update([
                'status' => 'available',
                'order_item_id' => null,
                'reserved_at' => null,
                'updated_at' => now(),
            ]);

            $order->payments()->where('status', 'initiated')->update([
                'status' => 'cancelled',
                'updated_at' => now(),
            ]);

            $order->update(['status' => 'cancelled']);

            return $order->fresh()->load('items');
        }, attempts: 3);
    }

}
