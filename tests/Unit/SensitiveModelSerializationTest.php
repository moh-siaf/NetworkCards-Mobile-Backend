<?php

namespace Tests\Unit;

use App\Models\Card;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class SensitiveModelSerializationTest extends TestCase
{
    public function test_withdrawal_destination_is_decrypted_only_through_its_accessor(): void
    {
        $destination = 'wallet-account-123';
        $withdrawal = new Withdrawal;
        $withdrawal->setRawAttributes([
            'destination_encrypted' => Crypt::encryptString($destination),
        ]);

        $this->assertSame($destination, $withdrawal->destination);
        $this->assertArrayNotHasKey('destination_encrypted', $withdrawal->toArray());
    }

    public function test_card_secrets_are_not_exposed_when_serialized(): void
    {
        $card = new Card;
        $card->setRawAttributes([
            'id' => 1,
            'code_encrypted' => 'encrypted-code',
            'code_hash' => 'private-hash',
            'serial_encrypted' => 'encrypted-serial',
            'status' => 'available',
        ]);

        $serialized = $card->toArray();

        $this->assertArrayNotHasKey('code_encrypted', $serialized);
        $this->assertArrayNotHasKey('code_hash', $serialized);
        $this->assertArrayNotHasKey('serial_encrypted', $serialized);
    }
}
