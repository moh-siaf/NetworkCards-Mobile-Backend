<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\Network;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Orders\OrderReservationService;
use App\Services\Payments\PaymentService;
use App\Services\Wallet\WithdrawalService;
use App\Services\Wallet\WithdrawalSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentAndWalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_webhook_sells_reserved_cards_and_credits_seller_once(): void
    {
        [$customer, $owner, $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 2);
        $payment = app(PaymentService::class)->initiate($customer->id, $order->id, 'generic', 'payment-key-1');

        $this->sendWebhook($payment, 'provider-ref-1');
        $this->sendWebhook($payment, 'provider-ref-1');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'paid']);
        $this->assertSame(2, Card::query()->where('status', 'sold')->count());
        $this->assertDatabaseHas('wallets', ['user_id' => $owner->id, 'currency' => 'YER', 'balance' => 2500]);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_customer_can_pay_from_wallet_and_settlement_is_atomic_and_idempotent(): void
    {
        [$customer, $owner, $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 2);
        $customerWallet = Wallet::query()->create([
            'user_id' => $customer->id, 'currency' => 'YER', 'balance' => 3000,
        ]);

        $service = app(PaymentService::class);
        $payment = $service->payWithWallet($customer->id, $order->id, 'customer-wallet-pay-1');
        $retry = $service->payWithWallet($customer->id, $order->id, 'customer-wallet-pay-1');

        $this->assertSame($payment->id, $retry->id);
        $this->assertSame(500, $customerWallet->fresh()->balance);
        $this->assertSame(2500, Wallet::query()->where('user_id', $owner->id)->value('balance'));
        $this->assertSame(2, Card::query()->where('status', 'sold')->count());
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertDatabaseCount('wallet_transactions', 2);
    }

    public function test_wallet_payment_rejects_insufficient_balance_without_changing_order_or_inventory(): void
    {
        [$customer, $owner, $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 1);
        Wallet::query()->create(['user_id' => $customer->id, 'currency' => 'YER', 'balance' => 100]);

        try {
            app(PaymentService::class)->payWithWallet($customer->id, $order->id, 'customer-wallet-low-1');
            $this->fail('Expected insufficient wallet balance validation exception.');
        } catch (ValidationException) {
            $this->assertSame('pending', $order->fresh()->status);
            $this->assertSame(1, Card::query()->where('status', 'reserved')->count());
            $this->assertSame(100, Wallet::query()->where('user_id', $customer->id)->value('balance'));
            $this->assertDatabaseCount('payments', 0);
            $this->assertDatabaseCount('wallet_transactions', 0);
        }
    }

    public function test_webhook_with_wrong_amount_does_not_sell_cards_or_credit_wallet(): void
    {
        [$customer, $owner, $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 1);
        $payment = app(PaymentService::class)->initiate($customer->id, $order->id, 'generic', 'payment-key-2');

        $payload = json_encode([
            'payment_id' => $payment->id,
            'provider_reference' => 'provider-ref-bad',
            'status' => 'paid',
            'amount' => 1249,
            'currency' => 'YER',
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $payload, 'test-secret');

        try {
            app(PaymentService::class)->handleWebhook('generic', $payload, $signature);
            $this->fail('Expected payment validation exception.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending']);
            $this->assertDatabaseHas('cards', ['status' => 'reserved']);
            $this->assertDatabaseMissing('wallets', ['user_id' => $owner->id]);
        }
    }


    public function test_webhook_cannot_settle_an_expired_reservation(): void
    {
        [$customer, $owner, $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 1);
        $payment = app(PaymentService::class)->initiate($customer->id, $order->id, 'generic', 'expired-webhook-key');
        $order->update(['expires_at' => now()->subMinute()]);

        try {
            $this->sendWebhook($payment, 'late-provider-ref');
            $this->fail('Expected expired reservation validation exception.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending']);
            $this->assertDatabaseHas('cards', ['status' => 'reserved']);
            $this->assertDatabaseMissing('wallets', ['user_id' => $owner->id]);
            $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'initiated']);
        }
    }

    public function test_expiring_order_releases_cards_and_cancels_pending_payment_attempts(): void
    {
        [$customer, , $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 1);
        $payment = app(PaymentService::class)->initiate($customer->id, $order->id, 'generic', 'expiry-cleanup-key');
        $order->update(['expires_at' => now()->subMinute()]);

        $this->artisan('orders:expire-reservations')->assertExitCode(0);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'expired']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'cancelled']);
        $this->assertSame(2, Card::query()->where('status', 'available')->count());
        $this->assertSame(0, Card::query()->where('status', 'reserved')->count());
    }

    public function test_mock_failure_releases_reserved_inventory(): void
    {
        config(['payment.mock_enabled' => true]);
        [$customer, $owner, $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 2);
        $payment = app(PaymentService::class)->initiate($customer->id, $order->id, 'mock', 'mock-failure-key');

        app(PaymentService::class)->completeMock($customer->id, $order->id, $payment->id, 'failed');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'failed']);
        $this->assertSame(2, Card::query()->where('status', 'available')->count());
        $this->assertSame(0, Card::query()->where('status', 'reserved')->count());
    }

    public function test_mock_failure_cancels_other_initiated_attempts_before_releasing_inventory(): void
    {
        config(['payment.mock_enabled' => true]);
        [$customer, , $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 1);
        $service = app(PaymentService::class);
        $failedAttempt = $service->initiate($customer->id, $order->id, 'mock', 'mock-failure-primary');
        $otherAttempt = $service->initiate($customer->id, $order->id, 'generic', 'mock-failure-secondary');

        $service->completeMock($customer->id, $order->id, $failedAttempt->id, 'failed');

        $this->assertDatabaseHas('payments', ['id' => $failedAttempt->id, 'status' => 'failed']);
        $this->assertDatabaseHas('payments', ['id' => $otherAttempt->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
        $this->assertSame(2, Card::query()->where('status', 'available')->count());
        $this->assertSame(0, Card::query()->where('status', 'reserved')->count());
    }

    public function test_mock_service_rejects_unsupported_result_values(): void
    {
        config(['payment.mock_enabled' => true]);
        [$customer, , $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 1);
        $payment = app(PaymentService::class)->initiate($customer->id, $order->id, 'mock', 'mock-invalid-result-key');

        try {
            app(PaymentService::class)->completeMock($customer->id, $order->id, $payment->id, 'paid');
            $this->fail('Expected unsupported mock result validation exception.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'initiated']);
            $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending']);
            $this->assertSame(1, Card::query()->where('status', 'reserved')->count());
        }
    }

    public function test_duplicate_mock_success_credits_seller_only_once(): void
    {
        config(['payment.mock_enabled' => true]);
        [$customer, $owner, $package] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $package->id, 2);
        $service = app(PaymentService::class);
        $payment = $service->initiate($customer->id, $order->id, 'mock', 'mock-success-key');

        $service->completeMock($customer->id, $order->id, $payment->id, 'success');
        $service->completeMock($customer->id, $order->id, $payment->id, 'success');

        $this->assertSame(2500, Wallet::query()->where('user_id', $owner->id)->value('balance'));
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertSame(2, Card::query()->where('status', 'sold')->count());
    }

    public function test_webhook_settles_every_order_item_for_each_network_owner(): void
    {
        [$customer, $firstOwner, $firstPackage] = $this->catalogWithInventory();
        $order = app(OrderReservationService::class)->create($customer->id, $firstPackage->id, 1);

        $secondOwner = User::factory()->create(['account_type' => 'owner']);
        $secondNetwork = Network::query()->create([
            'owner_id' => $secondOwner->id, 'name' => 'Second Network',
            'slug' => 'second-network-' . uniqid(), 'status' => 'active',
        ]);
        $secondPackage = Package::query()->create([
            'network_id' => $secondNetwork->id, 'name' => 'Second Package',
            'price' => 700, 'currency' => 'YER', 'is_active' => true,
        ]);
        $secondItem = $order->items()->create([
            'network_id' => $secondNetwork->id, 'package_id' => $secondPackage->id,
            'network_name' => $secondNetwork->name, 'package_name' => $secondPackage->name,
            'unit_price' => 700, 'quantity' => 1, 'total_price' => 700,
        ]);
        $secondCode = 'SECOND-OWNER-CARD';
        $secondCard = Card::query()->create([
            'package_id' => $secondPackage->id, 'code_encrypted' => Crypt::encryptString($secondCode),
            'code_hash' => hash('sha256', $secondCode), 'status' => 'reserved',
            'order_item_id' => $secondItem->id, 'reserved_at' => now(),
        ]);
        $order->update(['subtotal' => 1950, 'total' => 1950]);
        $payment = app(PaymentService::class)->initiate($customer->id, $order->id, 'generic', 'multi-item-key');

        $this->sendWebhook($payment, 'multi-item-provider-ref');

        $this->assertSame(1250, Wallet::query()->where('user_id', $firstOwner->id)->value('balance'));
        $this->assertSame(700, Wallet::query()->where('user_id', $secondOwner->id)->value('balance'));
        $this->assertSame(2, Card::query()->where('status', 'sold')->count());
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_withdrawal_reserves_balance_and_failed_settlement_refunds_once(): void
    {
        $user = User::factory()->create(['account_type' => 'owner']);
        $wallet = Wallet::query()->create(['user_id' => $user->id, 'currency' => 'YER', 'balance' => 5000]);

        $withdrawal = app(WithdrawalService::class)->request(
            $user->id, 1800, 'generic', 'wallet-destination-123', 'withdrawal-key-1'
        );

        $this->assertSame(3200, $wallet->fresh()->balance);
        $this->assertSame('wallet-destination-123', $withdrawal->destination);
        $this->assertArrayNotHasKey('destination_encrypted', $withdrawal->toArray());

        app(WithdrawalSettlementService::class)->settle($withdrawal->id, 'failed');
        app(WithdrawalSettlementService::class)->settle($withdrawal->id, 'failed');

        $this->assertSame(5000, $wallet->fresh()->balance);
        $this->assertDatabaseCount('wallet_transactions', 2);
        $this->assertDatabaseHas('withdrawals', ['id' => $withdrawal->id, 'status' => 'failed']);
    }

    public function test_withdrawal_idempotency_key_cannot_be_reused_for_different_request(): void
    {
        $user = User::factory()->create(['account_type' => 'owner']);
        Wallet::query()->create(['user_id' => $user->id, 'currency' => 'YER', 'balance' => 5000]);
        $service = app(WithdrawalService::class);
        $service->request($user->id, 1000, 'generic', 'destination-A', 'same-key');

        $this->expectException(ValidationException::class);
        $service->request($user->id, 1200, 'generic', 'destination-B', 'same-key');
    }

    private function sendWebhook(Payment $payment, string $reference): void
    {
        $payload = json_encode([
            'payment_id' => $payment->id,
            'provider_reference' => $reference,
            'status' => 'paid',
            'amount' => $payment->amount,
            'currency' => $payment->currency,
        ], JSON_THROW_ON_ERROR);

        app(PaymentService::class)->handleWebhook(
            'generic', $payload, hash_hmac('sha256', $payload, 'test-secret')
        );
    }

    /** @return array{User, User, Package} */
    private function catalogWithInventory(): array
    {
        config(['payment.providers.generic.webhook_secret' => 'test-secret']);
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
            'price' => 1250,
            'currency' => 'YER',
            'is_active' => true,
        ]);

        for ($index = 0; $index < 2; $index++) {
            $code = 'PAYMENT-CARD-' . $index;
            Card::query()->create([
                'package_id' => $package->id,
                'code_encrypted' => Crypt::encryptString($code),
                'code_hash' => hash('sha256', $code),
                'status' => 'available',
            ]);
        }

        return [$customer, $owner, $package];
    }
}
