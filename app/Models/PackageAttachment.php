
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PackageAttachment extends Model
{
    protected $fillable = ['package_id', 'disk', 'path', 'type', 'original_name', 'mime_type', 'size_bytes', 'customer_visible', 'uploaded_by'];
    protected $appends = ['url'];
    protected function casts(): array { return ['customer_visible' => 'boolean']; }
    public function package(): BelongsTo { return $this->belongsTo(Package::class); }

    public function getUrlAttribute(): ?string
    {
        try {
            return Storage::disk($this->disk)->url($this->path);
        } catch (\Throwable) {
            return null;
        }
    }
}
