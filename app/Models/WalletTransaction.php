<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    protected $fillable = ['wallet_id', 'type', 'direction', 'amount', 'balance_after', 'reference_type', 'reference_id', 'idempotency_key', 'description'];
    protected function casts(): array { return ['amount' => 'integer', 'balance_after' => 'integer']; }

    public function wallet(): BelongsTo { return $this->belongsTo(Wallet::class); }
}
