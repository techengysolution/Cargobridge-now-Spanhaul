<?php

namespace App\Http\Middleware;

use App\Services\PaystackService;
use App\Services\WhatsAppCloudService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'company' => $user?->company,
            ],
            'customer_portal' => fn () => $request->attributes->has('customer') ? [
                'name' => $request->attributes->get('customer')->name,
                'phone' => $request->attributes->get('customer')->phone,
                // The company this importer is signed in under, so the portal
                // can carry the shipping company's branding (logo + colour).
                'company' => $request->attributes->get('customer')->company ? [
                    'name' => $request->attributes->get('customer')->company->name,
                    'brand_color' => $request->attributes->get('customer')->company->brand_color,
                    'logo_data' => $request->attributes->get('customer')->company->logo_data,
                ] : null,
            ] : null,
            'rollout' => [
                'whatsapp_live' => ! config('services.notifications.simulate', true)
                    && app(WhatsAppCloudService::class)->configured(),
                'paystack_live' => app(PaystackService::class)->configured(),
            ],
            'support_preview' => fn () => $request->session()->has('support_owner_id') ? [
                'type' => 'staff',
                'staff_name' => $request->session()->get('support_staff_name'),
            ] : ($request->session()->has('customer_preview_owner_id') ? [
                'type' => 'customer',
            ] : null),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            // Result of the most recent packing-list receipt, so the receiving
            // desk can see what matched and what still needs chasing.
            'bulk_result' => fn () => $request->session()->get('bulk_result'),
        ];
    }
}
