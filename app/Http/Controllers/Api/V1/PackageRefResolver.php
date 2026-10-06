<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ApiCredential;
use App\Models\Package;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolves a {ref} route segment to one of the calling company's packages,
 * by internal_package_id or courier_tracking_number. A reference that does
 * not exist, and a reference owned by another company, produce exactly the
 * same thing: a bare 404. No endpoint may answer "that exists but is not
 * yours".
 */
class PackageRefResolver
{
    public static function resolve(Request $request, string $ref): Package
    {
        /** @var ApiCredential $credential */
        $credential = $request->attributes->get('api.credential');

        $package = Package::query()
            ->where('company_id', $credential->company_id)
            ->where(function ($query) use ($ref) {
                $query->where('internal_package_id', $ref)
                    ->orWhere('courier_tracking_number', $ref);
            })
            ->first();

        if ($package === null) {
            throw new NotFoundHttpException();
        }

        return $package;
    }
}
