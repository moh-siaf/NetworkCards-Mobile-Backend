<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class Card extends Model
{
    protected $fillable = ['package_id', 'import_id', 'code_encrypted', 'code_hash', 'serial_encrypted', 'status', 'order_item_id', 'reserved_at', 'sold_at'];
    protected $hidden = ['code_encrypted', 'code_hash', 'serial_encrypted'];

    protected function code(): Attribute
    {
        return Attribute::get(fn () => Crypt::decryptString($this->code_encrypted));
    }

    public function package(): BelongsTo { return $this->belongsTo(Package::class); }
    public function orderItem(): BelongsTo { return $this->belongsTo(OrderItem::class); }
    public function cardImport(): BelongsTo { return $this->belongsTo(CardImport::class, 'import_id'); }
}
