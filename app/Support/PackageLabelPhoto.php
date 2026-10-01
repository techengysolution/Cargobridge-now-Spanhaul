<?php

namespace App\Support;

use App\Models\Package;
use App\Models\PackageAttachment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Courier-label photographs, stored once for every door that takes one.
 *
 * Lifted out of the receiving desk when the offline queue arrived: a photo
 * captured with no signal is filed exactly as a photo captured online is — one
 * code path, one naming scheme, one failure log. Never customer-visible; a
 * courier label carries the sender's own details, so sharing it stays a
 * deliberate staff decision made elsewhere.
 */
class PackageLabelPhoto
{
    public static function store(Package $package, ?string $base64Image, ?string $method = null, ?int $userId = null): ?PackageAttachment
    {
        if (! $base64Image) {
            return null;
        }

        try {
            $base64 = $base64Image;
            if (str_contains($base64, ',')) {
                $base64 = explode(',', $base64, 2)[1];
            }
            $binary = base64_decode($base64, true);
            if (! $binary) {
                return null;
            }

            $filename = 'label-'.now()->format('Ymd-His').'-'.Str::random(6).'.jpg';
            $dir = 'package-labels/'.$package->id;
            $path = $dir.'/'.$filename;

            Storage::disk('public')->put($path, $binary);

            return PackageAttachment::create([
                'package_id' => $package->id,
                'disk' => 'public',
                'path' => $path,
                'type' => 'label',
                'original_name' => 'courier-label-'.$package->courier_tracking_number.'.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => strlen($binary),
                'customer_visible' => false,
                'uploaded_by' => $userId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Label photo store failed', ['package' => $package->id, 'error' => $e->getMessage(), 'method' => $method]);

            return null;
        }
    }
}
