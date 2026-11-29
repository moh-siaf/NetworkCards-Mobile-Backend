<?php

namespace App\Services\Inventory;

use App\Models\Card;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CardReservationService
{
    /** Reserve a fixed quantity atomically; callers must run this after payment confirmation. */
    public function reserveFor(OrderItem $item): int
    {
        return DB::transaction(function () use ($item): int {
            $cards = Card::query()
                ->where('package_id', $item->package_id)
                ->where('status', 'available')
                ->orderBy('id')
                ->lockForUpdate()
                ->limit($item->quantity)
                ->get(['id']);

            if ($cards->count() !== $item->quantity) {
                throw ValidationException::withMessages(['inventory' => 'Insufficient available cards.']);
            }

            Card::query()->whereKey($cards->modelKeys())->where('status', 'available')->update([
                'status' => 'sold',
                'order_item_id' => $item->id,
                'sold_at' => now(),
                'updated_at' => now(),
            ]);

            return $cards->count();
        }, attempts: 3);
    }
}
