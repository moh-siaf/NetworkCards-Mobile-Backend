<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\Network;
use App\Models\Order;
use App\Models\Package;
use App\Models\User;
use App\Services\Orders\OrderReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderReservationTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_order_reserves_exact_quantity_and_snapshots_prices(): void
    {
        [$customer, $package] = $this->catalogWithInventory(3, 1250);

        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 2);

        $this->assertSame('pending', $order->status);
        $this->assertSame(2500, $order->total);
        $this->assertSame(1250, $order->items->first()->unit_price);
        $this->assertSame(2, Card::query()->where('status', 'reserved')->count());
        $this->assertSame(1, Card::query()->where('status', 'available')->count());
    }

    public function test_order_is_rejected_when_inventory_is_insufficient_without_partial_reservation(): void
    {
        [$customer, $package] = $this->catalogWithInventory(1, 900);

        try {
            app(OrderReservationService::class)->create($customer->id, $package->id, 2);
            $this->fail('Expected insufficient inventory validation exception.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('orders', 0);
            $this->assertDatabaseHas('cards', ['status' => 'available']);
            $this->assertDatabaseMissing('cards', ['status' => 'reserved']);
        }
    }

    public function test_customer_can_cancel_pending_order_and_release_reserved_cards(): void
    {
        [$customer, $package] = $this->catalogWithInventory(3, 800);
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 2);
        $payment = $order->payments()->create([
            'provider' => 'generic', 'idempotency_key' => 'cancel-order-payment-key',
            'amount' => $order->total, 'currency' => $order->currency, 'status' => 'initiated',
        ]);

        $cancelled = app(OrderReservationService::class)->cancel($customer->id, $order->id);

        $this->assertSame('cancelled', $cancelled->status);
        $this->assertSame(3, Card::query()->where('status', 'available')->count());
        $this->assertSame(0, Card::query()->where('status', 'reserved')->count());
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'cancelled']);
    }

    public function test_cancelling_paid_order_is_rejected_without_releasing_inventory(): void
    {
        [$customer, $package] = $this->catalogWithInventory(2, 900);
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 1);
        $order->update(['status' => 'paid', 'paid_at' => now()]);

        try {
            app(OrderReservationService::class)->cancel($customer->id, $order->id);
            $this->fail('Expected paid order cancellation to be rejected.');
        } catch (ValidationException) {
            $this->assertSame('paid', $order->fresh()->status);
            $this->assertSame(1, Card::query()->where('status', 'reserved')->count());
            $this->assertSame(1, Card::query()->where('status', 'available')->count());
        }
    }

    /** @return array{User, Package} */
    private function catalogWithInventory(int $cardCount, int $price): array
    {
        $customer = User::factory()->create(['account_type' => 'customer']);
        $owner = User::factory()->create(['account_type' => 'owner']);
        $network = Network::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Test Network',
            'slug' => 'test-network-' . uniqid(),
            'status' => 'active',
        ]);
        $package = Package::query()->create([
            'network_id' => $network->id,
            'name' => 'Test Package',
            'price' => $price,
            'currency' => 'YER',
            'is_active' => true,
        ]);

        for ($index = 0; $index < $cardCount; $index++) {
            Card::query()->create([
                'package_id' => $package->id,
                'code_encrypted' => encrypt('CARD-' . $index),
                'code_hash' => hash('sha256', 'CARD-' . $index),
                'status' => 'available',
            ]);
        }

        return [$customer, $package];
    }
}
