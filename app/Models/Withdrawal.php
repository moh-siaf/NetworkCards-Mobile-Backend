<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class Withdrawal extends Model
{
    protected $fillable = ['wallet_id', 'amount', 'provider', 'destination_encrypted', 'status', 'provider_reference', 'idempotency_key', 'failure_reason', 'processed_at'];
    protected $hidden = ['destination_encrypted'];
    protected function casts(): array { return ['amount' => 'integer', 'processed_at' => 'datetime']; }

    public function getDestinationAttribute(): string { return Crypt::decryptString($this->destination_encrypted); }
    public function wallet(): BelongsTo { return $this->belongsTo(Wallet::class); }
}
