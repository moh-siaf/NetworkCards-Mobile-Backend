<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'network_id', 'package_id', 'network_name', 'package_name', 'unit_price', 'quantity', 'total_price'];
    protected function casts(): array { return ['unit_price' => 'integer', 'quantity' => 'integer', 'total_price' => 'integer']; }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function package(): BelongsTo { return $this->belongsTo(Package::class); }
    public function network(): BelongsTo { return $this->belongsTo(Network::class); }
    public function cards(): HasMany { return $this->hasMany(Card::class); }
}
