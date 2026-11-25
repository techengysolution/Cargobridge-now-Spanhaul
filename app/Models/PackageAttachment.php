<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PackageAttachment extends Model
{
    protected $fillable = ['package_id', 'disk', 'path', 'type', 'original_name', 'mime_type', 'size_bytes', 'customer_visible', 'uploaded_by'];
    protected function casts(): array { return ['customer_visible' => 'boolean']; }
    public function package(): BelongsTo { return $this->belongsTo(Package::class); }

    public function getUrlAttribute(): ?string
    {
        try {
            if (! $this->path) return null;
            $disk = $this->disk ?: 'public';
            if ($disk === 'public') {
                return '/storage/'.ltrim($this->path, '/');
            }
            return Storage::disk($disk)->url($this->path);
        } catch (\Throwable) {
            return null;
        }
    }

    public function safeUrl(): ?string
    {
        return $this->url;
    }
}
