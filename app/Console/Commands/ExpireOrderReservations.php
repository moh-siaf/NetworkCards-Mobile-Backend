<?php

namespace App\Console\Commands;

use App\Models\Card;
use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireOrderReservations extends Command
{
    protected $signature = 'orders:expire-reservations';
    protected $description = 'Release inventory reserved by expired unpaid orders.';

    public function handle(): int
    {
        Order::query()->where('status', 'pending')->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())->select('id')->chunkById(100, function ($orders): void {
                foreach ($orders as $order) {
                    DB::transaction(function () use ($order): void {
                        $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();
                        if (!$locked || $locked->status !== 'pending' || !$locked->expires_at?->isPast()) {
                            return;
                        }

                        $itemIds = $locked->items()->pluck('id');
                        Card::query()->whereIn('order_item_id', $itemIds)->where('status', 'reserved')->update([
                            'status' => 'available',
                            'order_item_id' => null,
                            'reserved_at' => null,
                            'updated_at' => now(),
                        ]);

                        // Close outstanding payment attempts when their inventory reservation expires.
                        $locked->payments()->where('status', 'initiated')->update([
                            'status' => 'cancelled',
                            'updated_at' => now(),
                        ]);

                        $locked->update(['status' => 'expired']);
                    }, attempts: 3);
                }
            });

        return self::SUCCESS;
    }
}
