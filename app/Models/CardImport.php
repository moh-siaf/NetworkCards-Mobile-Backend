<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CardImport extends Model
{
    protected $fillable = ['package_id', 'uploaded_by', 'file_path', 'file_hash', 'total_rows', 'imported_rows', 'skipped_rows', 'status', 'error_summary', 'completed_at'];
    protected function casts(): array { return ['completed_at' => 'datetime']; }

    public function package(): BelongsTo { return $this->belongsTo(Package::class); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
}
