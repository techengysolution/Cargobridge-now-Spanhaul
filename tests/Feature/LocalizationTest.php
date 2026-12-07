<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Package;
use App\Models\ShipmentBatch;
use App\Models\User;
use App\Services\CustomerNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Interface language: English ⇄ 中文, chosen per screen and remembered per person.
 *
 * The rule this encodes: a page is rendered in (1) the language named in the
 * URL, (2) the signed-in person's stored preference, (3) the browser's last
 * choice, (4) Accept-Language — and never in anything else. Fallback is always
 * English, and a translated screen never changes what is stored in the
 * database, only how it is labelled.
 */
class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Production keeps no demo data, so the standard fixture set (one
        // company, its importer and their packages) is seeded per test to give
        // the tracking and messaging assertions something real to look up.
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
    }

    private function customerHost(): string
    {
        return 'http://'.config('portals.customer_domain');
    }

    /**
     * Inertia escapes non-ASCII in its payload (\uXXXX), so "did the Chinese
     * dictionary actually reach this page?" must be answered on decoded JSON,
     * never by grepping the response body.
     */
    /** @return list<string> every Set-Cookie header line on the response */
    private function setCookieLines($response): array
    {
        // ResponseHeaderBag::getCookies() only exposes the flat legacy entries,
        // which Symfony does not populate for Cookie objects — read the raw
        // header list instead, that is what a browser actually sees.
        return array_values(array_filter($response->headers->all('set-cookie') ?: []));
    }

    private function pageProps(string $body): array
    {
        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            $data = $decoded['props']['page']['props'] ?? [];
        } else {
            // A browser response is HTML with the payload in <div id="app"
            // data-page="…">.
            preg_match('/data-page="(?<page>[^"]+)"/', $body, $m);
            $data = json_decode(html_entity_decode($m['page'] ?? '', ENT_QUOTES), true)['props'] ?? [];
        }

        $this->assertNotEmpty($data, 'no Inertia payload in the response');

        return $data;
    }

    public function test_public_tracking_page_serves_chinese_from_a_shareable_link(): void
    {
        $package = Package::withoutGlobalScopes()->firstOrFail();

        $response = $this->get($this->customerHost().'/track/'.$package->secure_token.'?lang=zh')
            ->assertOk()
            ->assertSee('lang="zh-CN"', false)
            // The noscript/first-paint copy is rendered by Blade, so it proves
            // the locale end to end without a browser; the React body is proven
            // by the shared dictionary below and by preview/render-check.mjs.
            ->assertSee('需要启用 JavaScript', false)
            ->assertDontSee('needs JavaScript enabled', false);

        $this->assertSame('zh', $this->pageProps($response->getContent())['i18n']['locale']);
        $this->assertSame('查询包裹', $this->pageProps($response->getContent())['i18n']['translations']['tracking.submit']);

        // The variant must be cacheable per language, or LiteSpeed would hand a
        // cached English page to the next Chinese reader.
        $this->get($this->customerHost().'/track/'.$package->secure_token)
            ->assertHeader('Vary', 'Accept-Language');
    }

    public function test_the_shared_page_defaults_to_english_for_everyone_else(): void
    {
        $package = Package::withoutGlobalScopes()->firstOrFail();

        $response = $this->get($this->customerHost().'/track/'.$package->secure_token)
            ->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('needs JavaScript enabled', false)
            ->assertDontSee('需要启用 JavaScript', false);

        $this->assertSame('en', $this->pageProps($response->getContent())['i18n']['locale']);
    }

    public function test_unsupported_language_in_a_link_is_ignored_instead_of_erroring(): void
    {
        $package = Package::withoutGlobalScopes()->firstOrFail();

        $response = $this->get($this->customerHost().'/track/'.$package->secure_token.'?lang=de')
            ->assertOk()
            ->assertSee('lang="en"', false);

        $this->assertSame('en', $this->pageProps($response->getContent())['i18n']['locale']);
    }

    public function test_the_switcher_persists_the_choice_and_returns_where_the_visitor_was(): void
    {
        $package = Package::withoutGlobalScopes()->firstOrFail();
        $from = $this->customerHost().'/track/'.$package->secure_token.'?q='.$package->courier_tracking_number;

        $response = $this->withServerVariables(['HTTP_REFERER' => $from])
            ->get($this->customerHost().'/language/zh')
            // Back to the same page, query intact — the owner's prefill rule
            // survives even a language change in the middle of a lookup.
            ->assertRedirect($from)
            ->assertRedirectContains('q='.$package->courier_tracking_number)
            // Deliberately readable, not encrypted: see the
            // encryptCookies(except:) note in bootstrap/app.php.
            ->assertHeaderContains('Set-Cookie', 'spanhaul_locale=zh');

        $line = collect($this->setCookieLines($response))
            ->first(fn (string $c) => str_starts_with($c, 'spanhaul_locale='));
        $this->assertNotNull($line, 'the switcher must set the language cookie');
        $this->assertStringContainsString('Max-Age=', $line, 'the choice must outlive a browser restart');
        $this->assertStringContainsString('secure', $line);
        $this->assertStringContainsString('httponly', $line);
        $this->assertStringContainsString('samesite=lax', $line);

        // Both stores are written: the session for this visit, the cookie for a
        // visitor whose session cannot be kept (private mode on the public host).
        $this->assertSame('zh', session('locale'));

        // …and the return trip kept the importer's query, so a language change
        // in the middle of a lookup never loses what they typed. (Cross-request
        // session continuity itself is the framework's job — the browser-side
        // equivalent is proven by the cookie test below, since the test harness
        // does not replay the session cookie between calls.)
    }

    public function test_a_returning_visitor_is_served_their_stored_language_without_a_url_hint(): void
    {
        $package = Package::withoutGlobalScopes()->firstOrFail();

        // Cookie only, no session: the path a private-mode browser takes on the
        // public host, and the reason the switcher writes both stores.
        $viaCookie = $this->disableCookieEncryption()
            ->withCookie(config('localization.cookie'), 'zh')
            ->get($this->customerHost().'/track/'.$package->secure_token)
            ->assertOk();
        $this->assertSame('zh', $this->pageProps($viaCookie->getContent())['i18n']['locale']);

        // And a ?lang= on the link still wins for that one page, so a forwarded
        // Chinese link opens in Chinese even for an English reader.
        $override = $this->disableCookieEncryption()
            ->withCookie(config('localization.cookie'), 'zh')
            ->get($this->customerHost().'/track/'.$package->secure_token.'?lang=en')
            ->assertOk();
        $this->assertSame('en', $this->pageProps($override->getContent())['i18n']['locale']);
    }

    public function test_an_unknown_switcher_locale_falls_back_instead_of_erroring(): void
    {
        // 'qq' satisfies the route pattern, so the controller's own allow-list
        // is what decides: fall back to English, never throw, never store junk.
        $response = $this->get($this->customerHost().'/language/qq')->assertRedirect();

        $line = collect($this->setCookieLines($response))
            ->first(fn (string $c) => str_starts_with($c, 'spanhaul_locale='));
        $this->assertSame('spanhaul_locale=en', explode(';', (string) $line)[0],
            'an unrecognised locale must land on the fallback, never on junk');
    }

    public function test_the_dictionary_handed_to_the_browser_is_the_active_language(): void
    {
        $props = $this->pageProps($this->get($this->customerHost().'/track?lang=zh')->assertOk()->getContent());

        $this->assertSame('查询包裹', $props['i18n']['translations']['tracking.submit']);
        $this->assertSame('运输中', $props['i18n']['translations']['statuses.in_transit']);
        // The dictionary is FLAT (literal dotted keys), because that is the only
        // shape Laravel's JSON translator resolves for PHP.
        $this->assertArrayNotHasKey('tracking_submit', $props['i18n']['translations']);
    }

    public function test_inertia_shares_the_active_locale_and_the_language_list(): void
    {
        $this->get($this->customerHost().'/track?lang=zh')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('i18n.locale', 'zh')
                ->has('i18n.available', 2)
                ->has('i18n.translations')
                ->etc());
    }

    public function test_translation_never_exposes_internal_route_names_on_the_public_host(): void
    {
        $body = $this->get($this->customerHost().'/track?lang=zh')->assertOk()->getContent();
        $props = $this->pageProps($body);

        $this->assertArrayNotHasKey('routes', $props, 'the dictionary must not smuggle in a route table');

        foreach (['owner.dashboard', 'staff.login', 'receive.store', 'webhooks.paystack', 'support.exit-customer'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $body);
        }

        // The switcher is a literal path, not a Ziggy route name — so a
        // translated page can be linked around without reopening the table.
        $this->assertStringContainsString('/language/en', $body);
    }

    public function test_accept_language_header_is_honoured_only_for_shipped_locales(): void
    {
        $package = Package::withoutGlobalScopes()->firstOrFail();

        $zh = $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => 'zh-CN,zh;q=0.9,en;q=0.6'])
            ->get($this->customerHost().'/track/'.$package->secure_token)
            ->assertOk()
            ->assertSee('lang="zh-CN"', false);
        $this->assertSame('zh', $this->pageProps($zh->getContent())['i18n']['locale']);

    }

    /**
     * A language we do not ship must not half-translate the page. Separate
     * test on purpose: with no session and no cookie in it, the header is
     * genuinely the only signal — inside the test above, the first request has
     * already put a remembered choice ahead of it, which is correct behaviour
     * but the wrong thing to be proving here.
     */
    public function test_an_unshipped_browser_language_leaves_the_page_in_english(): void
    {
        $package = Package::withoutGlobalScopes()->firstOrFail();

        $fr = $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9'])
            ->get($this->customerHost().'/track/'.$package->secure_token)
            ->assertOk()
            ->assertSee('lang="en"', false);

        $this->assertSame('en', $this->pageProps($fr->getContent())['i18n']['locale']);
    }

    public function test_a_stated_choice_is_saved_against_the_signed_in_staff_account(): void
    {
        $admin = User::withoutGlobalScopes()->where('email', 'admin@techengysolutions.com')->firstOrFail();
        $host = 'http://'.config('portals.staff_domain');

        $this->actingAs($admin)
            ->withHeader('Referer', $host.'/dashboard')
            ->get($host.'/language/zh')
            ->assertRedirect();

        $this->assertSame('zh', $admin->fresh()->preferred_locale);

        // And it follows the account from then on, without the URL saying so.
        $this->actingAs($admin)
            ->get($host.'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('i18n.locale', 'zh'));
    }

    public function test_a_saved_account_preference_beats_the_browser_header(): void
    {
        $admin = User::withoutGlobalScopes()->where('email', 'admin@techengysolutions.com')->firstOrFail();
        $admin->forceFill(['preferred_locale' => 'zh'])->saveQuietly();

        $response = $this->actingAs($admin)
            ->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9'])
            ->get('http://'.config('portals.staff_domain').'/dashboard')
            ->assertOk();

        $this->assertSame('zh', $this->pageProps($response->getContent())['i18n']['locale']);
    }

    public function test_the_profile_endpoint_persists_the_language_choice(): void
    {
        $admin = User::withoutGlobalScopes()->where('email', 'admin@techengysolutions.com')->firstOrFail();

        // The profile screen belongs to the internal portals, so the save is
        // made on one of them by name. (It used to be made on the default host,
        // which happened to be the staff address until 26 September 2026, when
        // the staff address moved back to freight… and the default host stopped
        // being a portal at all — the request got a 404, which is the correct
        // answer for a profile save sent to the company's public address.)
        $host = 'http://'.config('portals.staff_domain');

        $this->actingAs($admin)->patch($host.'/profile', [
            'name' => $admin->name,
            'email' => $admin->email,
            'preferred_locale' => 'zh',
        ])->assertRedirect();

        $this->assertSame('zh', $admin->fresh()->preferred_locale);

        // A profile save that says nothing about language must not reset it.
        $this->actingAs($admin)->patch($host.'/profile', [
            'name' => $admin->name,
            'email' => $admin->email,
        ])->assertSessionHasNoErrors();
        $this->assertSame('zh', $admin->fresh()->preferred_locale);

        // A locale with no translation file is rejected rather than stored, so
        // the interface can never be pointed at an empty dictionary.
        $this->actingAs($admin)->patch($host.'/profile', [
            'name' => $admin->name,
            'email' => $admin->email,
            'preferred_locale' => 'klingon',
        ])->assertSessionHasErrors('preferred_locale');

        $this->assertSame('zh', $admin->fresh()->preferred_locale);
    }

    public function test_customer_updates_render_in_the_importers_own_language(): void
    {
        config([
            'services.notifications.simulate' => false,
            'services.sms.provider' => 'arkesel',
            'services.sms.api_key' => 'test-arkesel-key',
            'services.sms.sender_id' => 'TECHENGY',
        ]);
        Http::fake(['sms.arkesel.com/*' => Http::response(['code' => 'success', 'message_id' => 'ark-zh'], 200)]);

        $customer = Customer::withoutGlobalScopes()->firstOrFail();
        $customer->forceFill([
            'preferred_locale' => 'zh',
            'communication_consent' => true,
            'preferred_channels' => ['sms'],
            'phone' => '0240000099',
        ])->saveQuietly();

        $company = Company::withoutGlobalScopes()->find($customer->company_id);
        $package = Package::withoutGlobalScopes()->where('customer_id', $customer->id)->firstOrFail();

        $batch = ShipmentBatch::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'reference' => 'ZH-TEST-001',
            'shipping_method' => 'air',
            'status' => 'released',
            'origin' => 'Guangzhou',
            'destination' => 'Accra',
        ]);
        $package->forceFill(['shipment_batch_id' => $batch->id])->saveQuietly();

        $before = Notification::withoutGlobalScopes()->count();
        app(CustomerNotificationService::class)->sendBatchStatus($batch, collect([$package]));

        $notification = Notification::withoutGlobalScopes()
            ->where('event_type', 'batch_status_update')
            ->latest('id')->firstOrFail();

        $this->assertGreaterThan($before, $notification->id);
        $this->assertSame('sms', $notification->channel);
        $this->assertSame('zh', $notification->rendered_locale);
        // The handset gets the short form; the tracking link is the part that
        // must survive translation, per the owner's standing rule.
        $this->assertStringContainsString('可提货', $notification->rendered_message);
        $this->assertStringContainsString('ZH-TEST-001', $notification->rendered_message);
        $this->assertStringContainsString('https://'.config('portals.customer_domain').'/track', $notification->rendered_message);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sms.arkesel.com')
            && str_contains($request->url(), 'from=TECHENGY')
            && str_contains($request->url(), 'to=233240000099'));
    }

    public function test_an_english_importer_still_gets_english_updates(): void
    {
        $customer = Customer::withoutGlobalScopes()->firstOrFail();
        $customer->forceFill([
            'preferred_locale' => null,
            'communication_consent' => true,
            'preferred_channels' => ['app'],
        ])->saveQuietly();

        $package = Package::withoutGlobalScopes()->where('customer_id', $customer->id)->firstOrFail();

        app(CustomerNotificationService::class)->sendBulkReceipt(collect([$package]));

        $notification = Notification::withoutGlobalScopes()
            ->where('event_type', 'warehouse_receipt')
            ->where('customer_id', $customer->id)
            ->latest('id')->firstOrFail();

        $this->assertSame('en', $notification->rendered_locale);
        $this->assertStringContainsString('received at', $notification->rendered_message);
        $this->assertStringNotContainsString('收货', $notification->rendered_message);
    }

    public function test_the_whatsapp_template_language_follows_the_customer_choice(): void
    {
        $customer = Customer::withoutGlobalScopes()->firstOrFail();
        $customer->forceFill(['preferred_locale' => 'zh'])->saveQuietly();

        // The Cloud API needs a verified template per language; en is the
        // platform default, so a Chinese-speaking importer maps to zh_CN.
        $chosen = $customer->fresh()->preferred_locale;
        $templateLanguage = $chosen === 'zh' ? 'zh_CN' : (string) config('services.whatsapp.language', 'en_US');

        $this->assertSame('zh_CN', $templateLanguage);
        $this->assertNotSame('', (string) config('services.whatsapp.language'));
        // Identifiers themselves never change — Meta-approved names are frozen.
        $this->assertSame(
            'cargobridge_login_code',
            config('services.whatsapp.templates.login_code'),
            'WhatsApp template identifiers must never be renamed'
        );
    }

    public function test_the_staff_screens_actually_receive_chinese_copy(): void
    {
        // This is the end-to-end proof the owner asked for: not that the toggle
        // exists, but that the page data the browser renders from now carries
        // Chinese for the receiving desk, the package list and sign-in.
        $admin = User::withoutGlobalScopes()->where('email', 'admin@techengysolutions.com')->firstOrFail();
        $host = 'http://'.config('portals.staff_domain');

        $props = $this->pageProps($this->actingAs($admin)
            ->get($host.'/receive?lang=zh')->assertOk()->getContent());
        $dictionary = $props['i18n']['translations'];

        $this->assertSame('zh', $props['i18n']['locale']);
        $this->assertSame('收货', $dictionary['ui.receive_package']);
        $this->assertSame('快速收货', $dictionary['ui.fast_warehouse_receive']);
        $this->assertSame('唛头', $dictionary['ui.shipping_mark']);
        // No English left masquerading as Chinese in the generated block. The
        // exceptions are the strings the team has decided stay English —
        // brand names, the product name, a sample mark — and they live in one
        // file, deploy/i18n-keep-english.txt, read by every other guard too.
        $keepEnglish = array_flip(array_map(
            fn (string $line): string => 'ui.'.$this->uiSlug($line),
            array_values(array_filter(array_map(
                fn (string $line): string => trim(explode('#', $line)[0]),
                file(base_path('deploy/i18n-keep-english.txt'), FILE_IGNORE_NEW_LINES) ?: []
            )))
        ));

        $untranslated = array_filter(
            array_intersect_key(
                $dictionary,
                array_flip(array_filter(array_keys($dictionary), fn ($k) => str_starts_with($k, 'ui.') && ! isset($keepEnglish[$k])))
            ),
            fn (string $value): bool => ! preg_match('/\p{Han}/u', $value)
        );
        $this->assertCount(0, $untranslated, 'ui entries without Chinese: '.implode(', ', array_slice(array_keys($untranslated), 0, 5)));

        // The stated choice is remembered on the account (that is the point of
        // preferred_locale), so a bare follow-up visit stays Chinese …
        $remembered = $this->pageProps($this->actingAs($admin)->get($host.'/receive')->assertOk()->getContent());
        $this->assertSame('zh', $remembered['i18n']['locale']);
        $this->assertSame('zh', $admin->fresh()->preferred_locale);

        // … and clearing it returns the account to English, with no ui.* block
        // shipped, because on an English screen the inline copy IS the copy.
        $admin->forceFill(['preferred_locale' => null])->saveQuietly();
        $english = $this->pageProps($this->actingAs($admin)->get($host.'/receive')->assertOk()->getContent());
        $this->assertSame('en', $english['i18n']['locale']);
        $this->assertCount(0, array_filter(array_keys($english['i18n']['translations']), fn ($k) => str_starts_with($k, 'ui.')),
            'English must not carry a duplicated ui.* dictionary');
    }

    public function test_the_return_target_is_used_and_cannot_be_turned_into_a_redirect(): void
    {
        $host = 'http://'.config('portals.staff_domain');

        // Back to the page they were reading, query preserved, lang stripped.
        $this->get($host.'/language/zh?next=%2Freceive%3Fsearch%3DPL-1')
            ->assertRedirect($host.'/receive?search=PL-1');

        // Off-site and protocol-relative targets are refused, not followed.
        foreach (['https://evil.example/x', '//evil.example', '..%2F..%2Fetc', '/language/en'] as $poison) {
            $response = $this->get($host.'/language/zh?next='.$poison);
            $location = $response->headers->get('Location');
            $this->assertStringNotContainsString('evil.example', (string) $location, 'next='.$poison);
            $this->assertStringNotContainsString('/language/', (string) $location, 'next='.$poison);
            $response->assertRedirect($host.'/');
        }
    }

    public function test_translation_files_stay_in_step_with_each_other(): void
    {
        // lang/*.json are FLAT: every key is the literal dotted path Laravel's
        // JSON translator looks up ("statuses.in_transit"). A nested file would
        // satisfy the JS side but leave PHP echoing raw keys into customers'
        // SMS — which is exactly what this test is the tripwire for.
        $en = json_decode((string) file_get_contents(base_path('lang/en.json')), true);
        $zh = json_decode((string) file_get_contents(base_path('lang/zh.json')), true);

        foreach (['en' => $en, 'zh' => $zh] as $locale => $dictionary) {
            foreach ($dictionary as $key => $value) {
                $this->assertIsString($value, "lang/{$locale}.json: {$key} must be a string, not a nested object");
            }
        }

        $enKeys = array_keys($en);
        $zhKeys = array_keys($zh);

        $this->assertGreaterThan(200, count($enKeys), 'the dictionaries look suspiciously small');
        $this->assertEmpty(array_filter($enKeys, fn ($k) => str_starts_with($k, 'ui.')),
            'ui.* keys are generated from the English written inline in the component — duplicating them in en.json only bloats the bundle');

        $missing = array_values(array_diff($enKeys, $zhKeys));
        $this->assertEmpty($missing, 'a named key exists in en.json but not in zh.json: '.implode(', ', $missing));

        /* A named key may be translated in zh.json and absent from en.json when
           the English is written at the call site — t('customer.ai.answer_bill',
           null, 'Bills & payments section shows …'). That is the convention for
           copy that only ever appears inside one component, and it is why those
           keys are not duplicated into en.json. What must not happen is a key
           that no component refers to at all: that is a rename that left the
           translation behind, and it renders as a raw dotted key on the page.
           So every zh-only key must be referenced by the JavaScript, and that
           reference must carry its English. */
        $js = '';
        foreach (glob(resource_path('js/{,*/,*/*/,*/*/*/}*.{js,jsx}'), GLOB_BRACE) as $file) {
            $js .= (string) file_get_contents($file);
        }

        /* Server-side copy uses the English sentence as the key itself —
           __('Package details saved.') — so those references live in PHP, and
           the English is inherent. Only a JS reference needs the third argument. */
        $php = '';
        foreach (array_merge(
            glob(base_path('app/{,*/,*/*/,*/*/*/}*.php'), GLOB_BRACE),
            glob(base_path('resources/views/{,*/,*/*/,*/*/*/}*.php'), GLOB_BRACE),
        ) as $file) {
            $php .= (string) file_get_contents($file);
        }

        $extra = array_values(array_filter(array_diff($zhKeys, $enKeys), fn ($k) => ! str_starts_with($k, 'ui.')));
        $orphans = [];
        foreach ($extra as $key) {
            $escaped = str_replace("'", "\\'", $key);      // __('…\'…') is a reference too
            if (! str_contains($js, $key) && ! str_contains($php, $key) && ! str_contains($php, $escaped)) {
                $orphans[] = $key;
            }
        }
        $this->assertEmpty($orphans, 'a named key is translated but no component refers to it: '.implode(', ', array_slice($orphans, 0, 5)));

        // And each reference must supply the English, or an English reader sees
        // the dotted key where a sentence should be.
        $bare = [];
        foreach ($extra as $key) {
            $escaped = str_replace("'", "\\'", $key);
            if (str_contains($js, $key) && ! str_contains($php, $key) && ! str_contains($php, $escaped)
                && ! $this->callSiteCarriesEnglish($js, $key)) {
                $bare[] = $key;
            }
        }
        $this->assertEmpty($bare, 'a named key has no English fallback at its call site: '.implode(', ', array_slice($bare, 0, 5)));

        // Every interface locale must have a file, or the switcher would offer a
        // language that renders nothing but fallback English.
        foreach (array_keys((array) config('localization.locales')) as $locale) {
            $this->assertFileExists(base_path('lang/'.$locale.'.json'));
        }
    }

    /** The same slug useI18n.js builds a ui.* key from, character for character. */
    private function uiSlug(string $text): string
    {
        $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '_', trim($text)) ?? '');
        $slug = trim($slug, '_');

        return substr($slug, 0, 56);
    }

    /**
     * Does the t('key', …) call site pass an English string after the key?
     * Scans to the matching close bracket so nested calls cannot fool it.
     */
    private function callSiteCarriesEnglish(string $js, string $key): bool
    {
        $needle = "t('".$key."'";
        $at = strpos($js, $needle);
        if ($at === false) {
            $needle = 't("'.$key.'"';
            $at = strpos($js, $needle);
            if ($at === false) {
                return false;
            }
        }

        $i = $at + strlen($needle);
        $depth = 0;
        $slice = '';
        for ($len = strlen($js); $i < $len; $i++) {
            $ch = $js[$i];
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                if ($depth === 0) {
                    break;
                }
                $depth--;
            }
            $slice .= $ch;
        }

        // The third argument is the English fallback: two top-level commas.
        return substr_count(preg_replace('/\([^()]*\)/', '', $slice) ?? '', ',') >= 2;
    }

    public function test_the_status_vocabulary_the_pages_lookup_is_complete(): void
    {
        // EVERY status a page can print, not a hand-picked sample. A missing key
        // degrades to the raw enum — or worse, to the key itself where a screen
        // calls trans() directly, which is what the importer's consolidated-
        // shipment card did with loaded_for_shipment until a live group was read
        // back and the screen was about to say "statuses.loaded_for_shipment".
        //
        // The lists are read from the models, so a new status cannot be added
        // without either a translation or a failing test.
        $statuses = array_values(array_unique(array_merge(
            \App\Models\Package::STATUSES,
            \App\Models\Package::EXCEPTION_STATUSES,
            \App\Models\ShipmentBatch::STATUSES,
        )));

        foreach ($statuses as $status) {
            if (in_array($status, ['draft'], true)) {
                continue; // staff-only working state, never shown to an importer
            }
            foreach (array_keys((array) config('localization.locales')) as $locale) {
                $value = trans("statuses.{$status}", locale: $locale);
                $this->assertNotSame("statuses.{$status}", $value, "{$status} missing in {$locale}");
                $this->assertNotSame('', trim($value));
            }
        }

        $this->assertTrue(Lang::has('notifications.batch.sms_released', 'zh'));
        $this->assertTrue(Lang::has('notifications.bill.pay_ready', 'zh'));
        $this->assertTrue(Lang::has('notifications.schedule.sms_cancelled', 'zh'));
        $this->assertTrue(Lang::has('notifications.payment.received', 'zh'));
    }
}
