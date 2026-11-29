<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerWalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_wallet_is_created_with_configured_currency_and_zero_balance(): void
    {
        config(['app.currency' => 'YER']);
        $customer = User::factory()->create(['account_type' => 'customer']);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/customer/wallet')
            ->assertOk()
            ->assertJsonPath('data.currency', 'YER')
            ->assertJsonPath('data.balance', 0);

        $this->assertDatabaseHas('wallets', [
            'user_id' => $customer->id,
            'currency' => 'YER',
            'balance' => 0,
        ]);
    }

    public function test_customer_wallet_transactions_are_scoped_to_the_authenticated_customer(): void
    {
        $customer = User::factory()->create(['account_type' => 'customer']);
        $otherCustomer = User::factory()->create(['account_type' => 'customer']);
        $wallet = Wallet::query()->create([
            'user_id' => $customer->id, 'currency' => 'YER', 'balance' => 300,
        ]);
        $otherWallet = Wallet::query()->create([
            'user_id' => $otherCustomer->id, 'currency' => 'YER', 'balance' => 900,
        ]);
        $wallet->transactions()->create([
            'type' => 'adjustment', 'direction' => 'credit', 'amount' => 300,
            'balance_after' => 300, 'idempotency_key' => 'customer-wallet-own-transaction',
            'description' => 'رصيد العميل',
        ]);
        $otherWallet->transactions()->create([
            'type' => 'adjustment', 'direction' => 'credit', 'amount' => 900,
            'balance_after' => 900, 'idempotency_key' => 'customer-wallet-other-transaction',
            'description' => 'رصيد عميل آخر',
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/customer/wallet/transactions')
            ->assertOk()
            ->assertJsonPath('data.data.0.amount', 300)
            ->assertJsonMissing(['description' => 'رصيد عميل آخر']);
    }

    public function test_owner_cannot_access_customer_wallet(): void
    {
        $owner = User::factory()->create(['account_type' => 'owner']);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/customer/wallet')
            ->assertForbidden();
    }
}
