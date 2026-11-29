<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    use SoftDeletes;

    protected $fillable = ['network_id', 'name', 'code', 'price', 'currency', 'description', 'is_active'];
    protected function casts(): array { return ['price' => 'integer', 'is_active' => 'boolean']; }

    public function network(): BelongsTo { return $this->belongsTo(Network::class); }
    public function cards(): HasMany { return $this->hasMany(Card::class); }
    public function cardImports(): HasMany { return $this->hasMany(CardImport::class); }
}
