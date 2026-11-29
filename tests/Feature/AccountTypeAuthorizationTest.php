<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountTypeAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_cannot_access_owner_endpoints(): void
    {
        $customer = User::factory()->create(['account_type' => 'customer']);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/owner/networks')
            ->assertForbidden();
    }

    public function test_owner_cannot_access_customer_order_endpoints(): void
    {
        $owner = User::factory()->create(['account_type' => 'owner']);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/customer/orders')
            ->assertForbidden();
    }

    public function test_owner_can_create_an_inactive_package(): void
    {
        $owner = User::factory()->create(['account_type' => 'owner']);
        $network = \App\Models\Network::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Test Network',
            'slug' => 'test-network-' . uniqid(),
            'status' => 'pending',
        ]);

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/owner/networks/' . $network->id . '/packages', [
                'name' => 'Hidden Package',
                'price' => 1500,
                'currency' => 'YER',
                'is_active' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('packages', [
            'network_id' => $network->id,
            'name' => 'Hidden Package',
            'is_active' => false,
        ]);
    }

    public function test_guest_cannot_access_protected_endpoints(): void
    {
        $this->getJson('/api/owner/networks')->assertUnauthorized();
        $this->getJson('/api/customer/orders')->assertUnauthorized();
    }
}
