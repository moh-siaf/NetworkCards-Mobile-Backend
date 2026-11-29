<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = ['number', 'customer_id', 'subtotal', 'total', 'currency', 'status', 'paid_at', 'expires_at'];
    protected function casts(): array { return ['subtotal' => 'integer', 'total' => 'integer', 'paid_at' => 'datetime', 'expires_at' => 'datetime']; }

    public function customer(): BelongsTo { return $this->belongsTo(User::class, 'customer_id'); }
    public function items(): HasMany { return $this->hasMany(OrderItem::class); }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }
}
