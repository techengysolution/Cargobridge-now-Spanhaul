<?php

namespace App\Http\Middleware;

use App\Services\PaystackService;
use App\Services\StaffNotificationService;
use Illuminate\Support\Facades\Schema;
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

    /** @return list<array{code: string, name: string, native: string}> */
    private function availableLocales(): array
    {
        return collect((array) config('localization.locales', []))
            ->map(fn (array $meta, string $code): array => [
                'code' => $code,
                'name' => $meta['name'] ?? $code,
                'native' => $meta['native'] ?? $code,
            ])
            ->values()
            ->all();
    }

    /**
     * The active language's strings, read straight from the same
     * lang/<locale>.json the server-side translation helper uses, so a copy
     * change is one edit, not two.
     */
    private function dictionary(string $locale): array
    {
        $allowed = array_keys((array) config('localization.locales', ['en' => []]));
        if (! in_array($locale, $allowed, true)) {
            $locale = (string) config('app.fallback_locale', 'en');
        }

        $file = base_path('lang/'.$locale.'.json');
        if (! is_readable($file)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($file), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * "Translate it depending on what they speak" only works if the choice is
     * remembered against the person. A stated preference — a ?lang= link or the
     * header switcher (which also writes the session) — is saved to the signed-in
     * importer or staff account once, then it follows them onto any device.
     */
    private function rememberStatedLanguage(Request $request): void
    {
        $locale = (string) $request->query('lang', '');
        if ($locale === '' && $request->hasSession()) {
            $locale = (string) $request->session()->get('locale', '');
        }

        $allowed = array_keys((array) config('localization.locales', []));
        if (! in_array($locale, $allowed, true)) {
            return;
        }

        $customer = $request->attributes->get('customer');
        if ($customer !== null && Schema::hasColumn('customers', 'preferred_locale') && $customer->preferred_locale !== $locale) {
            $customer->forceFill(['preferred_locale' => $locale])->saveQuietly();
        }

        $user = $request->user();
        if ($user !== null && Schema::hasColumn('users', 'preferred_locale') && $user->preferred_locale !== $locale) {
            $user->forceFill(['preferred_locale' => $locale])->saveQuietly();
        }
    }

    /** Company fields the browser may see, for every signed-in user. */
    public const SHARED_COMPANY_FIELDS = ['id', 'name', 'slug', 'cargo_detail_stage', 'brand_color', 'logo_path', 'timezone'];

    public function share(Request $request): array
    {
        $user = $request->user();
        $this->rememberStatedLanguage($request);

        return [
            ...parent::share($request),
            // Language for everything rendered in the browser. The dictionary is
            // a closure so it is only serialised for full page loads (Inertia
            // partial reloads skip it) and it never contains route names, which
            // keeps PruneZiggyFromPublicHosts' guarantee on the public host.
            'i18n' => [
                'locale' => app()->getLocale(),
                'available' => $this->availableLocales(),
                'translations' => fn () => $this->dictionary(app()->getLocale()),
            ],
            'auth' => [
                'user' => $user,
                // Only what the browser shows. Billing, Paystack and contact-bank
                // fields stay on the server: this prop reaches every signed-in user.
                'company' => $user?->company?->only(self::SHARED_COMPANY_FIELDS),
            ],
            'customer_portal' => fn () => $request->attributes->has('customer') ? [
                'name' => $request->attributes->get('customer')->name,
                'phone' => $request->attributes->get('customer')->phone,
                'language' => $request->attributes->get('customer')->preferred_locale,
                // The company this importer is signed in under, so the portal
                // can carry the shipping company's branding (logo + colour).
                'company' => $request->attributes->get('customer')->company ? [
                    'name' => $request->attributes->get('customer')->company->name,
                    'brand_color' => $request->attributes->get('customer')->company->brand_color,
                    'logo_data' => $request->attributes->get('customer')->company->logo_data,
                ] : null,
            ] : null,
            // The staff inbox badge. Only for staff — the owner portal and the
            // importer portal have their own surfaces and must not carry it.
            'staff_alerts' => fn () => $user && $user->company_id ? [
                'unread' => app(StaffNotificationService::class)->unreadCountFor($user->id),
            ] : null,
            'rollout' => [
                'whatsapp_live' => ! config('services.notifications.simulate', true)
                    && app(WhatsAppCloudService::class)->configured(),
                'paystack_live' => app(PaystackService::class)->configured(),
            ],
            // The public surface's own URLs, absolute, for the pages that live
            // on one host and link to another (the website links the tracking
            // guide and the importer sign-in; the portal and the shared public
            // chrome link the website). Ziggy already builds absolute URLs for a
            // route on another domain, and that is what these are for: the cases
            // where Ziggy cannot help. The staff sign-in is pruned from the
            // public hosts' route table on purpose (PruneZiggyFromPublicHosts),
            // which used to leave the header's "Staff portal" link with no href
            // at all — this is where that link gets its real URL now.
            // Keyed by plain names, never by route name: a public page's HTML
            // carries no Ziggy route names (LocalizationTest guards that, and it
            // is why the public hosts prune the table at all). resources/js/lib/
            // publicLinks.js maps a route name onto one of these.
            'site' => [
                'links' => fn () => [
                    'home' => route('marketing.home'),
                    'about' => route('marketing.about'),
                    'companies' => route('marketing.companies'),
                    'pricing' => route('marketing.pricing'),
                    'contact' => route('marketing.contact'),
                    'faq' => route('marketing.faq'),
                    'howItWorks' => route('marketing.how-it-works'),
                    'calculator' => route('marketing.calculator'),
                    'schedule' => route('marketing.schedule'),
                    'privacy' => route('marketing.privacy'),
                    'terms' => route('marketing.terms'),
                    'track' => route('tracking.home'),
                    'guide' => route('tracking.guide'),
                    'importerSignIn' => route('customer.login'),
                    'staffSignIn' => route('staff.login'),
                ],
            ],
            'support_preview' => fn () => $request->session()->has('customer_preview_staff_id') ? [
                'type' => 'customer',
                'initiated_by' => 'staff',
                'staff_name' => $request->session()->get('customer_preview_staff_name'),
                'chained_owner' => $request->session()->has('support_owner_id'),
            ] : ($request->session()->has('customer_preview_owner_id') ? [
                'type' => 'customer',
                'initiated_by' => 'owner',
            ] : ($request->session()->has('support_owner_id') ? [
                'type' => 'staff',
                'staff_name' => $request->session()->get('support_staff_name'),
            ] : null)),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            // The freshly generated webhook signing secret. session()->pull
            // means the render that shows it consumes it: it can never
            // re-appear on a later page load.
            'integration_secret' => fn () => $request->session()->pull('integration_secret'),
            // A freshly issued API token — same once-only contract as the
            // webhook secret above.
            'credential_token' => fn () => $request->session()->pull('credential_token'),
            // Result of the most recent packing-list receipt, so the receiving
            // desk can see what matched and what still needs chasing.
            'bulk_result' => fn () => $request->session()->get('bulk_result'),
            // What the receiving desk just verified, so the confirmation is the
            // carton's real details rather than a green toast that could belong
            // to anything.
            'just_verified' => fn () => $request->session()->get('just_verified'),
        ];
    }
}
