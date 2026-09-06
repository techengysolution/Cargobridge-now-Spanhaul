<?php

namespace App\Http\Controllers;

use App\Models\Package;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TrackingController extends Controller
{
    public function show(Request $request, ?string $token = null): Response
    {
        $query = $token ?: trim($request->string('q')->toString());
        $package = null;

        if ($query) {
            $package = Package::withoutGlobalScopes()
                ->with(['company:id,name,support_email,support_phone,brand_color,logo_data', 'histories' => fn ($q) => $q->latest('created_at'), 'batch:id,reference,estimated_arrival_at'])
                // Public tracking accepts only the unguessable secure link token
                // or the courier's tracking number. It must NOT resolve by the
                // sequential, predictable internal_package_id (CGH-YYMMDD-NNN),
                // which is scoped per company and would let anyone enumerate
                // other importers' shipments.
                ->where('secure_token', $query)
                ->orWhere('courier_tracking_number', $query)
                ->first();
        }

        return Inertia::render('Tracking/Show', [
            'query' => $query,
            'searched' => (bool) $query,
            'package' => $package ? [
                'internal_id' => $package->internal_package_id,
                'description' => $package->description,
                'shipping_method' => $package->shipping_method,
                'current_status' => $package->current_status,
                'actual_weight' => $package->actual_weight,
                'received_at' => $package->received_at?->toIso8601String(),
                'batch' => $package->batch,
                'histories' => $package->histories->map(fn ($history) => [
                    'status' => $history->new_status,
                    'location' => $history->location,
                    'note' => $history->note,
                    'date' => $history->created_at?->toIso8601String(),
                ]),
                'company' => $package->company,
            ] : null,
        ]);
    }
}
