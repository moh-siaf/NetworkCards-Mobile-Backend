<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Network extends Model
{
    use SoftDeletes;

    protected $fillable = ['owner_id', 'name', 'slug', 'description', 'logo_path', 'status'];

    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function packages(): HasMany { return $this->hasMany(Package::class); }
}
