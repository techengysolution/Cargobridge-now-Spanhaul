<?php

namespace App\Http\Controllers;

use App\Jobs\SendNotificationJob;
use App\Models\Company;
use App\Models\Consolidation;
use App\Models\CustomsClearance;
use App\Models\Customer;
use App\Models\CustomerAccessCode;
use App\Models\CustomerInvite;
use App\Models\CustomerProblemReply;
use App\Models\CustomerProblemReport;
use App\Models\ImporterPayment;
use App\Models\LoadingSchedule;
use App\Models\Notification;
use App\Models\Package;
use App\Models\PackageAttachment;
use App\Services\PackageWorkflowService;
use App\Services\ImporterLedgerService;
use App\Services\PortalAssistant;
use App\Services\CustomerNotificationService;
use App\Services\LandedCostService;
use App\Services\PaystackService;
use App\Services\SmsGatewayService;
use App\Services\WhatsAppCloudService;
use App\Support\GhanaPhone;
use App\Support\PackageTotals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Lang;
use App\Support\PackageWording;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerPortalController extends Controller
{
    /**
     * How long a device stays "trusted" after proving ownership once. Set long
     * so a returning importer is not asked for an SMS again during normal use;
     * signing out (or clearing the browser) removes it and re-triggers a code.
     */
    private const REMEMBER_MINUTES = 60 * 24 * 365;

    /** How long a six-digit code stays usable, and how many tries it gets. */
    private const CODE_MINUTES = 10;

    /**
     * Guesses are counted per PHONE NUMBER, not per session or per IP. A session
     * counter resets when the cookie is dropped, and a per-IP limit is beaten by
     * spreading requests across addresses. The number is hashed in the cache key.
     */
    private const LOCK_FAILURES = 10;

    private const LOCK_SECONDS = 900;

    private const SEND_LIMIT = 5;

    private function attemptKey(string $digits, string $kind): string
    {
        return 'portal:'.$kind.':'.sha1($digits);
    }

    private function phoneLocked(string $digits): bool
    {
        return $digits !== '' && RateLimiter::tooManyAttempts($this->attemptKey($digits, 'fail'), self::LOCK_FAILURES);
    }

    private function phoneFailed(string $digits): void
    {
        if ($digits !== '') {
            RateLimiter::hit($this->attemptKey($digits, 'fail'), self::LOCK_SECONDS);
        }
    }

    private function phoneCleared(string $digits): void
    {
        if ($digits !== '') {
            RateLimiter::clear($this->attemptKey($digits, 'fail'));
        }
    }

    private function lockedMessage(string $digits): string
    {
        $minutes = max(1, (int) ceil(RateLimiter::availableIn($this->attemptKey($digits, 'fail')) / 60));

        return __('Too many attempts for this number. Try again in :minutes minutes.', ['minutes' => $minutes]);
    }
    private const CODE_ATTEMPTS = 5;

    /**
     * Hassle-free onboarding: a shipping company shares a per-invite link; an
     * importer opens it, enters name + phone, and is created under THAT
     * company — no manual matching, no wrong company. The link is a single,
     * unguessable token bound to one company and valid for 24 hours, so the
     * company controls exactly which share goes to whom and when it stops.
     */
    /**
     * The company-path invite link. The slug must be the company that issued the
     * invite; anything else is not found, so one company's slug never opens another's invite.
     */
    public function joinFormForCompany(Company $company, CustomerInvite $invite): Response
    {
        abort_unless($invite->company_id === $company->id, 404);

        return $this->joinForm($invite);
    }

    public function joinForm(CustomerInvite $invite): Response
    {
        if ($invite->isExpired() || $invite->company?->status !== 'active') {
            return Inertia::render('Customer/Auth/Join', [
                'expired' => true,
                'company' => [
                    'id' => $invite->company_id,
                    'name' => $invite->company?->name ?? 'this company',
                    'brand_color' => $invite->company?->brand_color ?? '#16324F',
                    'logo_data' => $invite->company?->logo_data,
                ],
            ]);
        }

        return Inertia::render('Customer/Auth/Join', [
            'expired' => false,
            'token' => $invite->token,
            'company' => [
                'id' => $invite->company->id,
                'name' => $invite->company->name,
                'brand_color' => $invite->company->brand_color ?: '#16324F',
                'logo_data' => $invite->company->logo_data,
            ],
        ]);
    }

    public function join(Request $request, CustomerInvite $invite): RedirectResponse
    {
        // Re-check the invite on every submission so a link that expired while
        // the form was open can never be used to create an account.
        if ($invite->isExpired()) {
            return redirect()->route('customer.join', $invite->token)
                ->with('invite_expired', true);
        }

        $company = $invite->company;
        abort_unless($company->status === 'active', 404);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:40'],
            'pin' => ['required', 'digits_between:4,8'],
            'pin_confirmation' => ['nullable', 'same:pin'],
        ]);

        // A number that cannot receive an SMS must never be stored silently:
        // the importer would wait for a code that can never arrive.
        $canonicalPhone = GhanaPhone::canonical($data['phone']);
        if ($canonicalPhone === null) {
            return back()->withErrors([
                'phone' => 'Enter a valid Ghana mobile number, for example 024 000 0000 or +233 24 000 0000.',
            ])->withInput();
        }

        $digits = $canonicalPhone;
        $existingElsewhere = $this->customersForPhone($digits)->get();
        $alreadyHere = $existingElsewhere->firstWhere('company_id', $company->id);
        $pinOwner = $existingElsewhere->first(fn ($customer) => filled($customer->pin_hash));

        // Already has the app: confirm with the PIN, link the new company and
        // drop straight into the portal — no repeated forms.
        if ($pinOwner) {
            if (! Hash::check($data['pin'], $pinOwner->pin_hash)) {
                return back()->withErrors(['pin' => 'That PIN is not right. Enter the PIN you use to sign in, to link this company to your account.']);
            }

            if (! $alreadyHere) {
                $next = (int) Customer::withoutGlobalScopes()->where('company_id', $company->id)->max('id') + 1;
                Customer::create([
                    'company_id' => $company->id,
                    'customer_code' => 'C-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT),
                    'name' => $pinOwner->name,
                    'location' => $pinOwner->location ?: $data['location'],
                    'phone' => $pinOwner->phone,
                    'whatsapp_number' => $pinOwner->whatsapp_number ?: $pinOwner->phone,
                    'communication_consent' => true,
                    'consent_recorded_at' => now(),
                    'is_active' => true,
                    'pin_hash' => $pinOwner->pin_hash,
                ]);

                $invite->touchLastUsed();
            }

            $this->customersForPhone($digits)
                ->whereNull('location')
                ->update(['location' => $data['location']]);

            $request->session()->regenerate();
            $request->session()->put('customer_phone_digits', $digits);
            $this->customersForPhone($digits)->each(fn ($customer) => $customer->update(['last_login_at' => now()]));

            return redirect()->route('customer.dashboard')
                ->withCookie(cookie('importer_remember', $digits, self::REMEMBER_MINUTES))
                ->with('status', __(':company linked to your account.', ['company' => $company->name]));
        }

        // A legacy importer without a PIN must prove control through their
        // existing account first. Knowing a phone number is never enough to
        // claim that person while joining a second company.
        if ($existingElsewhere->isNotEmpty() && ! $alreadyHere) {
            return back()->withErrors([
                'phone' => 'This phone number already has an importer account. Sign in and set your PIN first, then reopen this invite to link the company securely.',
            ]);
        }

        // Brand-new importer, or an existing importer at this company who still
        // uses the first-time PIN setup flow. Either way the number is proven
        // before anything is stored: the code goes out now, and the account is
        // written when it comes back. A number typed wrongly can therefore never
        // become an account nobody can sign in to.
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:80'],
            'pin_confirmation' => ['required', 'same:pin'],
        ]);

        $request->session()->put('join_pending', [
            'invite' => $invite->id,
            'name' => $data['name'],
            'location' => $data['location'],
            'phone' => $canonicalPhone,
            'pin_hash' => Hash::make((string) $request->input('pin')),
        ]);

        $this->issuePhoneCode($request, $company, null, $canonicalPhone, 'sign-up');

        return redirect()->route('customer.join.verify', $invite->token);
    }

    /** The screen where an importer types back the code we texted them. */
    public function joinVerify(Request $request, CustomerInvite $invite): Response|RedirectResponse
    {
        if ($invite->isExpired()) {
            return redirect()->route('customer.join', $invite->token)->with('invite_expired', true);
        }

        $pending = $this->pendingJoin($request, $invite);

        if ($pending === null) {
            return redirect()->route('customer.join', $invite->token);
        }

        return Inertia::render('Customer/Auth/JoinVerify', [
            'token' => $invite->token,
            'company' => [
                'name' => $invite->company->name,
                'brand_color' => $invite->company->brand_color ?: '#16324F',
                'logo_data' => $invite->company->logo_data,
            ],
            'phone' => GhanaPhone::display((string) $pending['phone']),
            'previewCode' => session('otp_preview'),
            'status' => session('status'),
        ]);
    }

    /** The typed-back code creates the account — and only then. */
    public function joinVerifyStore(Request $request, CustomerInvite $invite): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);

        if ($invite->isExpired()) {
            return redirect()->route('customer.join', $invite->token)->with('invite_expired', true);
        }

        $pending = $this->pendingJoin($request, $invite);

        if ($pending === null) {
            return redirect()->route('customer.join', $invite->token)
                ->with('status', __('Enter your details to link your account.'));
        }

        $phone = (string) $pending['phone'];

        if ($this->phoneLocked($phone)) {
            return back()->withErrors(['code' => $this->lockedMessage($phone)]);
        }

        $access = CustomerAccessCode::where('phone', $phone)->whereNull('used_at')->latest('created_at')->first();

        if (! $access || $access->expires_at->isPast() || $access->attempts >= self::CODE_ATTEMPTS || ! Hash::check($data['code'], $access->code_hash)) {
            $access?->increment('attempts');
            $this->phoneFailed($phone);

            return back()->withErrors(['code' => 'That code is not right, or it has expired. Send a new one and try again.']);
        }
        $this->phoneCleared($phone);

        $access->update(['used_at' => now()]);

        $company = $invite->company;
        abort_unless($company->status === 'active', 404);

        $existing = $this->customersForPhone($phone)->where('company_id', $company->id)->first();

        if ($existing) {
            // An account here that never had a PIN: the code proved the number,
            // so it can now hold the PIN they chose.
            $existing->update([
                'name' => $pending['name'],
                'location' => $pending['location'],
                'phone' => $phone,
                'pin_hash' => $pending['pin_hash'],
            ]);

            $customer = $existing;
        } else {
            $next = (int) Customer::withoutGlobalScopes()->where('company_id', $company->id)->max('id') + 1;

            $customer = Customer::create([
                'company_id' => $company->id,
                'customer_code' => 'C-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT),
                'name' => $pending['name'],
                'location' => $pending['location'],
                'phone' => $phone,
                'whatsapp_number' => $phone,
                'communication_consent' => true,
                'consent_recorded_at' => now(),
                'is_active' => true,
                'pin_hash' => $pending['pin_hash'],
            ]);
        }

        $invite->touchLastUsed();

        // The code that proved this number now belongs to a real person.
        Notification::withoutGlobalScopes()
            ->whereNull('customer_id')
            ->where('event_type', 'customer_login_code')
            ->where('recipient', $phone)
            ->update(['customer_id' => $customer->id]);

        $request->session()->forget(['join_pending', 'otp_preview']);

        // Number proven and PIN set, so this browser is trusted: they sign in
        // with the PIN and are not texted a second code seconds later.
        return redirect()->route('customer.login')
            ->withCookie(cookie('importer_remember', $phone, self::REMEMBER_MINUTES))
            ->with('status', __(':company verified your number. Sign in with your PIN.', ['company' => $company->name]));
    }

    /** Send the code again, for a text that never arrived. */
    public function joinResend(Request $request, CustomerInvite $invite): RedirectResponse
    {
        if ($invite->isExpired()) {
            return redirect()->route('customer.join', $invite->token)->with('invite_expired', true);
        }

        $pending = $this->pendingJoin($request, $invite);

        if ($pending === null) {
            return redirect()->route('customer.join', $invite->token);
        }

        $this->issuePhoneCode($request, $invite->company, null, (string) $pending['phone'], 'sign-up');

        return redirect()->route('customer.join.verify', $invite->token)
            ->with('status', __('A new code is on its way to your phone.'));
    }

    /**
     * The half-finished sign-up this browser is holding, if it belongs to this
     * invite. A link open in a second tab must never finish somebody else's form.
     */
    private function pendingJoin(Request $request, CustomerInvite $invite): ?array
    {
        $pending = $request->session()->get('join_pending');

        if (! is_array($pending) || (int) ($pending['invite'] ?? 0) !== (int) $invite->id) {
            return null;
        }

        return $pending;
    }

    /**
     * Issue a six-digit code for a phone number and put it on its way.
     *
     * One path for the code that verifies a number at sign-up and the code that
     * signs somebody in: same table, same ten-minute life, same five-attempt
     * limit, same "send now, queue if that fails" delivery, and the same
     * exemption from the SMS pilot cap — a person must never be locked out of
     * their account, or stopped from creating one, because a company used up its
     * free messages.
     *
     * The text names the shipping company rather than the platform: that is the
     * name the importer recognises, and a phone full of identical platform texts
     * is where codes get deleted unread.
     *
     * `$customer` is null while somebody is still signing up, because nothing is
     * stored about them until they type the code back. The notification is then
     * attached to the customer the moment they exist.
     */
    private function issuePhoneCode(Request $request, Company $company, ?Customer $customer, string $phone, string $purpose = 'sign-in'): void
    {
        // Per-number send limit: a silent no-send, so a caller cannot tell a
        // registered number from an unregistered one by hitting the limit.
        if (RateLimiter::tooManyAttempts($this->attemptKey($phone, 'send'), self::SEND_LIMIT)) {
            return;
        }
        RateLimiter::hit($this->attemptKey($phone, 'send'), self::LOCK_SECONDS);

        CustomerAccessCode::where('phone', $phone)->whereNull('used_at')->delete();

        $code = (string) random_int(100000, 999999);

        CustomerAccessCode::create([
            'company_id' => $company->id,
            'customer_id' => $customer?->id,
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        $smsLive = $this->smsIsLive();
        $whatsappLive = $this->whatsappIsLive();
        $channel = $smsLive ? 'sms' : ($whatsappLive ? 'whatsapp' : 'app');
        $reachable = $customer?->phone ?: $customer?->whatsapp_number ?: $phone;
        $recipient = $channel === 'whatsapp' ? ($customer?->whatsapp_number ?: $reachable) : $reachable;

        $notification = Notification::create([
            'company_id' => $company->id,
            'customer_id' => $customer?->id,
            'event_type' => 'customer_login_code',
            'channel' => $channel,
            'recipient' => $recipient,
            'rendered_message' => $this->phoneCodeMessage($company, $code, $purpose),
            'template_name' => $channel === 'whatsapp' ? config('services.whatsapp.templates.login_code', 'cargobridge_login_code') : null,
            'template_data' => $channel === 'whatsapp' ? ['code' => $code] : null,
            'idempotency_key' => hash('sha256', 'customer-code:'.($customer?->id ?? 'new').':'.$phone.':'.Str::uuid()),
            'delivery_status' => ($smsLive || $whatsappLive) ? 'queued' : 'delivered',
        ]);

        if ($channel !== 'app') {
            // A code must arrive in seconds, not on the next queue pass. Send it
            // now; if the provider refuses, the queue retries it every minute.
            try {
                $gateway = app($channel === 'sms' ? SmsGatewayService::class : WhatsAppCloudService::class);
                $reference = $gateway->sendNotification($notification);

                $notification->update([
                    'provider_reference' => $reference,
                    'delivery_status' => 'sent',
                    'sent_at' => now(),
                    'error_message' => null,
                ]);
            } catch (\Throwable $e) {
                SendNotificationJob::dispatch($notification->id);
                \Illuminate\Support\Facades\Log::warning('Immediate code send failed, queued: '.$e->getMessage());
            }
        }

        if ($channel === 'app' || config('services.customer_portal.preview_code')) {
            $request->session()->flash('otp_preview', $code);
        }

        $request->session()->put('otp_issued', true);
    }

    /** The text of the code message, in the shipping company's name. */
    private function phoneCodeMessage(Company $company, string $code, string $purpose): string
    {
        $brand = trim((string) $company->name) ?: 'Spanhaul';

        return $purpose === 'sign-up'
            ? "{$brand} verification code: {$code}. It expires in 10 minutes."
            : "{$brand} sign-in code: {$code}. It expires in 10 minutes.";
    }

    public function login(): Response|\Illuminate\Http\RedirectResponse
    {
        // Already signed in (the installed app opens here): go straight to the portal.
        // If the session no longer matches a live account, the middleware clears it
        // and sends them back here signed out, so this cannot loop.
        if (request()->session()->get('customer_phone_digits')) {
            return redirect()->route('customer.dashboard');
        }

        return Inertia::render('Customer/Auth/Login', [
            'status' => session('status'),
            'whatsappLive' => $this->whatsappIsLive(),
            'otpLive' => $this->smsIsLive() || $this->whatsappIsLive(),
        ]);
    }

    /** A company's own importer sign-in page: /{slug}/login, with that company's branding. */
    public function companyLogin(Company $company): Response
    {
        abort_unless($company->status === 'active', 404);

        return Inertia::render('Customer/Auth/Login', [
            'status' => session('status'),
            'whatsappLive' => $this->whatsappIsLive(),
            'otpLive' => $this->smsIsLive() || $this->whatsappIsLive(),
            'company' => [
                'name' => $company->name,
                'slug' => $company->slug,
                'brand_color' => $company->brand_color ?: '#16324F',
                'logo_data' => $company->logo_data,
            ],
            'manifestUrl' => '/'.$company->slug.'/manifest.webmanifest',
        ]);
    }

    public function requestCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:60']]);
        $typed = (string) ($this->resolveIdentifier($data['phone']) ?? '');
        // Store the code and the session under the canonical form so a number
        // typed as 024… in one step and +233… in the next stays the same person.
        $digits = GhanaPhone::canonical($typed) ?? $typed;
        $customer = $typed !== '' ? $this->customersForPhone($typed)->first() : null;

        $whatsappLive = $this->whatsappIsLive();
        $smsLive = $this->smsIsLive();
        $otpLive = $smsLive || $whatsappLive;
        $hasPin = $this->customersForPhone($digits)->get()->contains(fn ($customer) => filled($customer->pin_hash));
        $trustedDevice = $digits !== '' && $this->deviceIsTrusted($request, $digits);

        // A device that already proved ownership (this browser) never needs a
        // code again: a returning importer signs in with just their PIN. The
        // SMS is reserved for first-time setup and for a brand-new device.
        $request->session()->put('otp_phone', $digits);
        $request->session()->forget('pin_attempts');

        if ($customer && $trustedDevice && $hasPin) {
            $request->session()->put('otp_issued', false);

            return redirect()->route('customer.verify')->with('status', __('Enter your PIN on the next screen. Forgot it? Your shipping company can reset it.'));
        }

        // Code is needed: a first-time importer (no PIN yet), or a device that
        // has not proved itself while a live SMS/WhatsApp channel exists. An
        // on-screen code is only safe before a PIN exists, so once a PIN exists
        // a code is issued only over a real channel.
        if ($customer && (! $hasPin || $otpLive)) {
            $this->issuePhoneCode($request, $customer->company, $customer, $digits);

            return redirect()->route('customer.verify')->with('status', $smsLive
                ? 'If this phone is registered, a six-digit code has been sent by SMS.'
                : ($whatsappLive
                    ? 'If this phone is registered, a six-digit code has been sent by WhatsApp.'
                    : 'Your six-digit code is on the next screen — SMS is not linked yet.'));
        }

        // No code issued: an existing PIN holder on a new device while no live
        // SMS/WhatsApp channel is available (e.g. test mode). Sign in with PIN.
        $request->session()->put('otp_issued', false);

        return redirect()->route('customer.verify')->with('status', __('Enter your PIN on the next screen. Forgot it? Your shipping company can reset it.'));
    }

    public function verify(Request $request): Response
    {
        $phone = (string) $request->session()->get('otp_phone');
        $branding = null;
        if ($phone) {
            $customer = Customer::withoutGlobalScopes()->with('company')
                ->where(function ($q) use ($phone) {
                    $q->whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') = ?", [$phone])
                        ->orWhereRaw("REPLACE(REPLACE(REPLACE(whatsapp_number, ' ', ''), '-', ''), '+', '') = ?", [$phone]);
                })->first();
            if ($customer && $customer->company) {
                $branding = [
                    'name' => $customer->company->name,
                    'brand_color' => $customer->company->brand_color ?: '#16324F',
                    'logo_data' => $customer->company->logo_data,
                ];
            }
        }

        $hasPin = $phone ? $this->customersForPhone($phone)->get()->contains(fn ($customer) => filled($customer->pin_hash)) : false;
        $codeSent = (bool) $request->session()->get('otp_issued', false);

        return Inertia::render('Customer/Auth/Verify', [
            'phone' => $phone,
            'status' => session('status'),
            'previewCode' => session('otp_preview'),
            'hasPin' => $hasPin,
            'codeSent' => $codeSent,
            'branding' => $branding,
        ]);
    }

    public function confirmCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $phone = (string) $request->session()->get('otp_phone');

        if ($this->phoneLocked($phone)) {
            return back()->withErrors(['code' => $this->lockedMessage($phone)]);
        }

        $access = CustomerAccessCode::where('phone', $phone)->whereNull('used_at')->latest('created_at')->first();
        if (! $access || $access->expires_at->isPast() || $access->attempts >= 5 || ! Hash::check($data['code'], $access->code_hash)) {
            if ($access) {
                $access->increment('attempts');
            }
            $this->phoneFailed($phone);

            return back()->withErrors(['code' => 'The code is incorrect or expired. Request a new code.']);
        }
        $this->phoneCleared($phone);
        $customers = $this->customersForPhone($phone)->get();

        $access->update(['used_at' => now()]);
        $request->session()->regenerate();
        $request->session()->put('customer_phone_digits', $phone);
        $customers->each(fn ($customer) => $customer->update(['last_login_at' => now()]));

        return $this->finishCustomerLogin($request, $customers->contains(fn ($customer) => blank($customer->pin_hash)));
    }

    /**
     * One photo of one of this importer's cartons.
     *
     * Photos live on disk and are streamed through the application rather than
     * linked directly, so a guessed path is not enough: the package must belong to
     * a customer this session signed in as, and the photo must be one the company
     * chose to share. Anything else answers 404 — the same answer as a photo that
     * does not exist, so the response never confirms that someone else's file is
     * sitting there.
     */
    public function packagePhoto(Request $request, Package $package, PackageAttachment $attachment): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $ids = $this->portalCustomers($request)->pluck('id');

        abort_unless($ids->contains($package->customer_id), 404);
        abort_unless((int) $attachment->package_id === (int) $package->id, 404);
        abort_unless((bool) $attachment->customer_visible, 404);

        $disk = Storage::disk($attachment->disk ?: 'public');
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->original_name ?: 'carton-photo.jpg', [
            'Content-Type' => $attachment->mime_type ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * A package status in the importer's own words.
     *
     * translation → the words of the status → nothing. The middle step matters:
     * trans() returns the KEY when a status has no entry, and a customer reading
     * "statuses.loaded_for_shipment" is reading our internals. Callers that
     * need a non-null string should treat null as "say nothing".
     */
    private function statusWords(?string $status, string $locale): ?string
    {
        if (! $status) {
            return null;
        }

        // "Delivered" is not a word an importer should read about their own
        // goods: this business collects (see App\Support\PackageWording).
        $key = PackageWording::statusKey($status);

        if (Lang::has($key, $locale)) {
            return (string) trans($key, locale: $locale);
        }

        return ucfirst(str_replace('_', ' ', $status));
    }

    public function dashboard(Request $request): Response
    {
        $customers = $this->portalCustomers($request);

        $focus = (int) $request->session()->get('customer_focus', 0) ?: null;
        if ($focus !== null && ! $customers->pluck('company_id')->contains($focus)) {
            $focus = null;
        }

        $visible = $focus !== null ? $customers->where('company_id', $focus) : $customers;
        // The importer portal signs in with a phone, not a user: the company
        // scope on these models never applies here, so every query below is
        // scoped by the customer ids this session proved it owns.

        $ids = $visible->pluck('id');
        $recent = collect($request->session()->get('customer_recent', []))
            ->filter(fn ($companyId) => $customers->pluck('company_id')->contains($companyId))
            ->values();

        // Fetch richer notification data for importer: include channel, event, read status
        $updatesQuery = Notification::withoutGlobalScopes()
            ->whereIn('customer_id', $ids)
            ->where('event_type', '!=', 'customer_login_code')
            ->with('package:id,internal_package_id,courier_tracking_number,current_status')
            ->latest();

        // One update is one thing that happened, not one message that was sent
        // about it. A single event can go out on two channels at once (a text
        // and the in-app record), and the importer should read that as one
        // line with two channels — not as two identical updates. So the rows
        // are fetched per channel (they have to exist for delivery and retry)
        // and grouped here for display.
        $updates = $updatesQuery->limit(60)->get([
            'id', 'package_id', 'consolidation_id', 'shipment_batch_id', 'event_type',
            'channel', 'rendered_message', 'rendered_locale', 'delivery_status', 'read_at', 'created_at',
        ])
            ->groupBy(fn ($n) => implode('|', [
                $n->event_type, $n->package_id, $n->consolidation_id, $n->shipment_batch_id,
            ]))
            ->map(function ($group) {
                // The fullest wording wins: the in-app sentence reads better
                // than the short form written for a text message.
                $message = $group->firstWhere('channel', 'app') ?? $group->sortByDesc(
                    fn ($n) => strlen((string) $n->rendered_message)
                )->first();

                return (object) [
                    'id' => $message->id,
                    'package_id' => $message->package_id,
                    'event_type' => $message->event_type,
                    'channels' => $group->pluck('channel')->unique()->values()->all(),
                    'rendered_message' => $message->rendered_message,
                    'rendered_locale' => $message->rendered_locale,
                    'delivery_status' => $message->delivery_status,
                    'read_at' => $group->every(fn ($n) => $n->read_at !== null) ? $message->read_at : null,
                    'created_at' => $group->min('created_at'),
                    'package' => $message->package,
                ];
            })
            ->sortByDesc('created_at')
            ->take(25)
            ->values();

        // Unread counts events, so one event seen on two channels cannot read
        // as two new things waiting.
        $unreadCount = $updates->whereNull('read_at')->count();

        // Mark unread as read after fetching - importer has now seen them in portal
        // This provides read_at tracking for delivery analytics
        if ($updates->whereNull('read_at')->isNotEmpty()) {
            $unreadIds = $updates->whereNull('read_at')->flatMap(fn ($u) => [$u->id])->all();
            // Same rule as markNotificationsRead: seeing it in the portal sets
            // read_at on every channel, and only an in-app message is marked
            // 'read' as a delivery state. A queued text is still owed to the
            // importer and must still go out.
            Notification::withoutGlobalScopes()
                ->whereIn('id', $unreadIds)
                ->update(['read_at' => now()]);
            // Update the collection to reflect what was just marked read
            $updates = $updates->map(function ($n) {
                if (! $n->read_at) {
                    $n->read_at = now();
                }
                return $n;
            });
        }

        // The statement follows the company in view, because that is whose
        // books these are: a phone linked to two shipping companies reads two
        // separate statements, never one combined balance.
        $statement = ($primary = $visible->first())
            ? app(ImporterLedgerService::class)->summary($primary->loadMissing('company'), 6)
            : null;

        return Inertia::render('Customer/Dashboard', [
            'customer' => ['name' => $customers->first()->name, 'phone' => $customers->first()->phone, 'email' => $customers->first()->email],
            'focus' => $focus,
            'recent' => $recent->all(),
            'companies' => $customers->map(fn ($customer) => [
                'customer_id' => $customer->id,
                'company_id' => $customer->company_id,
                'name' => $customer->company->name,
                'customer_code' => $customer->customer_code,
                'shipping_mark' => $customer->currentShippingMark($customer->company),
                'location' => $customer->location,
                'warehouse_receiver_prefix' => $customer->company->warehouse_receiver_prefix,
                'china_warehouse_contact' => $customer->company->china_warehouse_contact,
                'china_warehouse_receiver' => $customer->company->china_warehouse_receiver,
                'china_warehouse_region' => $customer->company->china_warehouse_region,
                'china_warehouse_zip' => $customer->company->china_warehouse_zip,
                'china_warehouse_address' => $customer->company->china_warehouse_address,
                'has_separate_sea_warehouse' => $customer->company->hasSeparateSeaWarehouse(),
                'china_sea_warehouse_address' => $customer->company->china_sea_warehouse_address,
                'china_sea_warehouse_contact' => $customer->company->chinaContactForMethod('sea'),
                'china_sea_warehouse_receiver' => $customer->company->chinaReceiverForMethod('sea'),
                'china_sea_warehouse_region' => $customer->company->chinaRegionForMethod('sea'),
                'china_sea_warehouse_zip' => $customer->company->chinaZipForMethod('sea'),
                'sea_warehouse_address_block' => $customer->company->hasSeparateSeaWarehouse()
                    ? $customer->company->personalizedWarehouseAddress($customer, 'sea')
                    : null,
                'warehouse_address_block' => $customer->company->personalizedWarehouseAddress($customer, 'air'),
                'warehouse_addresses' => $customer->company->personalizedWarehouseAddresses($customer),
                'support_phone' => $customer->company->support_phone,
                'brand_color' => $customer->company->brand_color ?: '#16324F',
                'logo_data' => $customer->company->logo_data,
            ]),
                          // Carton photos the warehouse chose to share travel with the package, so the
              // importer sees the box that was actually weighed — the difference between
              // being told a weight and being shown the carton on the scale. Only
              // attachments staff marked shareable are ever in this payload.
              'packages' => Package::withoutGlobalScopes()->whereIn('customer_id', $ids)
                  ->with(['company:id,name,logo_data', 'batch:id,reference,status,shipping_method,estimated_arrival_at'])
                  ->latest()->limit(12)->get()
                  ->map(function (Package $package) {
                      $photos = PackageAttachment::where('package_id', $package->id)
                          ->where('customer_visible', true)
                          ->latest()
                          ->get()
                          ->map(fn (PackageAttachment $photo) => [
                              'id' => $photo->id,
                              'url' => route('customer.packages.photo', ['package' => $package->id, 'attachment' => $photo->id]),
                              'type' => $photo->type,
                              'taken_at' => optional($photo->created_at)->toIso8601String(),
                          ])->values()->all();

                      return array_merge($package->toArray(), ['photos' => $photos]);
                  }),
            // Consolidated cargo, drawn the way the owner asked for it: one
            // card per group, listing every carton inside it with its own
            // tracking number and status, and stating the group's stage in
            // words. Once cartons are consolidated they stop being individual
            // packages to the importer — this is where that shows.
            //
            // Cargo only: the money for these groups lives in the bills list
            // above, in cedis, and is not repeated here.
            'consolidations' => Consolidation::withoutGlobalScopes()
                ->whereIn('customer_id', $ids)
                ->where('status', '!=', 'draft')
                ->with([
                    'company:id,name',
                    'packages' => fn ($query) => $query->orderBy('internal_package_id'),
                ])
                ->latest()
                ->limit(10)
                ->get()
                ->map(function (Consolidation $consolidation) use ($customers): array {
                    $progress = $consolidation->cargoProgress();
                    // A group is read by the importer in their own language —
                    // the same rule their texts follow.
                    $locale = $customers->firstWhere('id', $consolidation->customer_id)?->preferred_locale ?: app()->getLocale();

                    return [
                        'id' => $consolidation->id,
                        'reference' => $consolidation->reference,
                        'company' => $consolidation->company?->name,
                        'stage' => $progress['stage'],
                        // Never a raw enum and never a raw key. A status with
                        // no translation yet (loaded_for_shipment had none, and
                        // would have printed "statuses.loaded_for_shipment" on
                        // the importer's own page) degrades to the words of the
                        // status itself, which a person can still read.
                        'stage_label' => $this->statusWords($progress['stage'], $locale),
                        'all_at_one_stage' => $progress['all_at_one_stage'],
                        'packages' => $consolidation->packages->map(fn (Package $package): array => [
                            'id' => $package->id,
                            'code' => $package->internal_package_id,
                            'tracking' => $package->courier_tracking_number,
                            'status' => $package->current_status,
                        ])->values()->all(),
                        // Cartons, not rows: this is what the importer counts.
                        'cartons' => (int) PackageTotals::of($consolidation->packages)['cartons'],
                    ];
                }),
            'loadingSchedules' => LoadingSchedule::withoutGlobalScopes()
                ->whereIn('company_id', $customers->pluck('company_id'))->where('status', 'published')
                ->where('cargo_cutoff_at', '>', now())->with('company:id,name')
                ->orderBy('cargo_cutoff_at')->limit(10)->get(),
            'charges' => Consolidation::withoutGlobalScopes()
                ->whereIn('customer_id', $ids)
                ->where('status', 'confirmed')
                ->with('company:id,name')
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn (Consolidation $consolidation) => [
                    'id' => $consolidation->id,
                    'reference' => $consolidation->reference,
                    'company' => $consolidation->company?->name,
                    'currency' => $consolidation->currency,
                    'charge' => $consolidation->finalCharge(),
                    // A bill quoted in dollars carries its arithmetic with it, so the importer
                    // can see the rate they were charged at.
                    'breakdown' => $consolidation->quotedInDollars() ? $consolidation->chargeBreakdown() : null,
                    'paid' => (float) $consolidation->amount_paid,
                    'outstanding' => $consolidation->outstandingAmount(),
                    'status' => $consolidation->settlementStatus(),
                    'confirmed_at' => $consolidation->confirmed_at ?? $consolidation->updated_at,
                    'due_at' => $consolidation->bill_due_at,
                    'bill_sent_at' => $consolidation->bill_sent_at,
                    'bill_status' => $consolidation->billStatus(),
                    // The bill itself, as the importer's own downloadable document.
                    'bill_url' => route('customer.documents.bill', $consolidation->id),
                    'can_pay' => app(PaystackService::class)->configured()
                        && $consolidation->company?->paystack_connection_status === 'connected'
                        && $consolidation->company?->paystack_mode === app(PaystackService::class)->mode()
                        && $consolidation->currency === 'GHS'
                        && (float) $consolidation->outstandingAmount() > 0,
                ]),
            // Customs clearing, drawn for the importer: the stages a person at
            // the port actually recorded, the agent clearing it, and — when the
            // goods are ready — where to collect them, when, what to bring and
            // the code to present. Nothing here is read from ICUMS; it is what
            // the company's own people (or their agent) recorded.
            'clearances' => CustomsClearance::withoutGlobalScopes()
                ->whereIn('customer_id', $ids)
                ->with([
                    'batch:id,reference,shipping_method,destination,actual_arrival_at',
                    'events' => fn ($q) => $q->orderBy('created_at')->orderBy('id'),
                ])
                ->orderByDesc('updated_at')
                ->limit(10)
                ->get()
                ->map(fn (CustomsClearance $clearance) => [
                    'id' => $clearance->id,
                    'boe_number' => $clearance->boe_number,
                    'stage' => $clearance->stage,
                    'stage_label' => $clearance->stageLabel(),
                    // The importer's own timeline — Chinese readers see this,
                    // so the stage names come through the translator too.
                    'stages' => collect(\App\Support\CustomsVocabulary::stages())
                        ->map(fn (array $stage) => ['key' => $stage['key'], 'label' => $stage['label']])
                        ->values(),
                    'position' => $clearance->stagePosition(),
                    'reference' => $clearance->batch?->reference,
                    'shipping_method' => $clearance->batch?->shipping_method,
                    'destination' => $clearance->batch?->destination,
                    'risk_channel' => $clearance->risk_channel,
                    'risk_label' => \App\Support\CustomsVocabulary::risk($clearance->risk_channel),
                    'duty_assessed' => $clearance->duty_assessed !== null ? (float) $clearance->duty_assessed : null,
                    'duty_paid' => $clearance->duty_paid !== null ? (float) $clearance->duty_paid : null,
                    'currency' => $clearance->currency,
                    'agent_name' => $clearance->clearing_agent_name,
                    'agent_phone' => $clearance->clearing_agent_phone,
                    'released_at' => optional($clearance->released_at)->toIso8601String(),
                    'ready_at' => optional($clearance->ready_for_collection_at)->toIso8601String(),
                    'collection' => $clearance->collection_code ? [
                        'code' => $clearance->collection_code,
                        'point' => $clearance->collection_point,
                        'hours' => $clearance->collection_hours,
                        'bring' => $clearance->collection_instructions,
                    ] : null,
                    'events' => $clearance->events->map(fn ($event) => [
                        'stage' => $event->stage,
                        'label' => $event->stageLabel(),
                        'note' => $event->note,
                        'at' => optional($event->created_at)->toIso8601String(),
                        'by' => $event->source === 'agent' ? 'your clearing agent' : 'the '.(($clearance->customer?->company?->name) ?: 'shipping').' team',
                        'recorded_by' => $event->actor_name,
                    ])->values(),
                    'icums_url' => config('customs.icums.tracking_url'),
                    'icums_label' => config('customs.icums.label'),
                ]),

            // Payments taken online, each with the receipt the importer can
            // download. Counter payments have no row of their own — the bill is
            // the record — so they appear on the statement instead.
            'payments' => ImporterPayment::withoutGlobalScopes()
                ->whereIn('customer_id', $ids)
                ->whereIn('status', ['success', 'part_refunded', 'refunded'])
                ->with('consolidation:id,reference')
                ->latest('paid_at')
                ->limit(10)
                ->get()
                ->map(fn (ImporterPayment $payment) => [
                    'id' => $payment->id,
                    'reference' => $payment->reference,
                    'amount' => (float) $payment->amount,
                    'refunded' => (float) $payment->refunded_amount,
                    'currency' => $payment->currency,
                    'channel' => $payment->channel,
                    'paid_at' => optional($payment->paid_at ?? $payment->created_at)->toIso8601String(),
                    'consolidation_reference' => $payment->consolidation?->reference,
                    'receipt_url' => route('customer.documents.receipt', $payment->id),
                ]),

            // The running statement for the company currently in view. The
            // importer portal is per company (a phone can be linked to more
            // than one shipping company), so the statement is per company too.
            'statement' => $statement,

            'paystack' => [
                'enabled' => app(PaystackService::class)->configured(),
                'mode' => app(PaystackService::class)->mode(),
            ],
            'updates' => $updates,
            'unreadCount' => $unreadCount,
            'metrics' => $this->packageMetrics($ids->all()),
        ]);
    }

    public function markNotificationsRead(Request $request): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $customers = $this->portalCustomers($request);
        $ids = $customers->pluck('id');

        // read_at says the importer has seen it; delivery_status belongs to the
        // channel. Only an in-app message reaches a terminal "read" state —
        // marking a queued SMS as read used to stop it being sent at all.
        Notification::withoutGlobalScopes()
            ->whereIn('customer_id', $ids)
            ->whereNull('read_at')
            ->where('event_type', '!=', 'customer_login_code')
            ->update(['read_at' => now()]);

        Notification::withoutGlobalScopes()
            ->whereIn('customer_id', $ids)
            ->where('channel', 'app')
            ->update(['delivery_status' => 'read']);

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back();
    }

    public function loginWithPin(Request $request): RedirectResponse
    {
        $data = $request->validate(['pin' => ['required', 'digits_between:4,8']]);
        $phone = (string) $request->session()->get('otp_phone');

        // On a device that has never proven ownership, when a real SMS/WhatsApp
        // channel is available, a PIN alone must not open the account — the
        // code proves the device. (In test/simulation mode there is no live
        // channel, so the PIN remains the way in.)
        $trustedDevice = $phone !== '' && $this->deviceIsTrusted($request, $phone);
        if (! $trustedDevice && ($this->smsIsLive() || $this->whatsappIsLive())) {
            return back()->withErrors(['pin' => 'For your security, confirm a code we sent to your phone before signing in on this device.']);
        }

        if ($this->phoneLocked($phone)) {
            return back()->withErrors(['pin' => $this->lockedMessage($phone)]);
        }

        if ((int) $request->session()->get('pin_attempts', 0) >= 5) {
            return back()->withErrors(['pin' => 'Too many tries. Ask your shipping company to reset your PIN.']);
        }

        $customers = $this->customersForPhone($phone)->get();
        $match = $customers->first(fn ($customer) => filled($customer->pin_hash) && Hash::check($data['pin'], $customer->pin_hash));

        if (! $match) {
            $request->session()->increment('pin_attempts');
            $this->phoneFailed($phone);

            return back()->withErrors(['pin' => 'That PIN is not right.']);
        }

        $this->phoneCleared($phone);
        $request->session()->forget('pin_attempts');
        $request->session()->regenerate();
        $request->session()->put('customer_phone_digits', $phone);
        $customers->each(fn ($customer) => $customer->update(['last_login_at' => now()]));

        return $this->finishCustomerLogin($request, false);
    }

    /**
     * One login opens every linked company; this just chooses which one to
     * look at right now ("recent companies" switcher). No logout needed.
     */
    public function focus(Request $request): RedirectResponse
    {
        $companyId = $request->input('company_id') ? (int) $request->input('company_id') : null;
        $allowed = $request->attributes->get('portal_customers')->pluck('company_id');

        abort_unless($companyId === null || $allowed->contains($companyId), 403);

        $request->session()->put('customer_focus', $companyId);

        if ($companyId !== null) {
            $recent = collect($request->session()->get('customer_recent', []))
                ->prepend($companyId)->unique()->take(5)->values()->all();
            $request->session()->put('customer_recent', $recent);
        }

        return back();
    }

    public function setPinForm(): Response
    {
        return Inertia::render('Customer/Auth/SetPin', ['status' => session('status')]);
    }

    public function setPin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pin' => ['required', 'digits_between:4,8'],
            'pin_confirmation' => ['required', 'same:pin'],
        ]);
        $phone = (string) $request->session()->get('customer_phone_digits');
        abort_unless($phone !== '', 403);

        $this->customersForPhone($phone)->update(['pin_hash' => Hash::make($data['pin'])]);
        $request->session()->forget('customer_needs_pin');

        return $this->finishCustomerLogin($request, false)->with('status', __('PIN saved. From now on you sign in with your phone number and this PIN.'));
    }

    /**
     * Common end of every successful customer login: mark this device as
     * trusted (persistent "remember" cookie) so a returning importer on the
     * same device is never asked for an SMS again, and route first-timers
     * through PIN setup. Signing out removes the cookie.
     */
    private function finishCustomerLogin(Request $request, bool $needsPin): RedirectResponse
    {
        $phone = (string) $request->session()->get('customer_phone_digits');

        if ($needsPin) {
            $request->session()->put('customer_needs_pin', true);

            return redirect()->route('customer.set-pin')->withCookie(
                cookie('importer_remember', $phone, self::REMEMBER_MINUTES)
            );
        }

        return redirect()->route('customer.dashboard')->withCookie(
            cookie('importer_remember', $phone, self::REMEMBER_MINUTES)
        );
    }

    /**
     * Whether this browser has already proved ownership of the account whose
     * phone digits are being entered. Returning importers on the same device
     * skip the SMS; a fresh device (no matching cookie) must confirm once.
     */
    private function deviceIsTrusted(Request $request, string $digits): bool
    {
        if ($digits === '' || ! $request->hasCookie('importer_remember')) {
            return false;
        }

        $remembered = $this->rememberPhone((string) $request->cookie('importer_remember'));

        if ($remembered === '') {
            return false;
        }

        // Compare canonically: a cookie written before the phone formats were
        // unified must not cost the importer an extra code on every sign-in.
        return (GhanaPhone::canonical($remembered) ?? $remembered) === (GhanaPhone::canonical($digits) ?? $digits);
    }

    /**
     * Pull the phone digits out of the "importer_remember" cookie, tolerating
     * the raw encrypted value or the pipeline's wrapped form, matching the
     * interpretation used by EnsureCustomerAuthenticated.
     */
    private function rememberPhone(string $value): string
    {
        if ($value === '') {
            return '';
        }

        try {
            $decrypted = (string) Crypt::decrypt($value, false);
        } catch (\Throwable) {
            $decrypted = $value;
        }

        if (str_contains($decrypted, '|')) {
            $decrypted = substr($decrypted, strrpos($decrypted, '|') + 1);
        }

        return (string) (preg_replace('/\D+/', '', $decrypted) ?? '');
    }

    /**
     * The importer may type their phone number OR the special ID a company
     * gave them (their shipping mark there, e.g. "AMA BOATENG-021"). The ID
     * is not a secret — the PIN is — so resolving it only finds the account;
     * it never grants access by itself.
     */
    private function resolveIdentifier(string $input): ?string
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^[0-9+\s-]+$/', $trimmed)) {
            return $this->digits($trimmed);
        }

        // The mark originally stored on the importer remains a fast exact
        // lookup for labels that are already in circulation.
        $customer = Customer::withoutGlobalScopes()
            ->whereRaw('UPPER(shipping_mark) = ?', [strtoupper($trimmed)])
            ->first();
        if ($customer) {
            return $this->digits((string) $customer->phone);
        }

        // A current or intermediate receiver prefix is projected over the
        // same stable parenthesised identity. Resolve only an unambiguous
        // phone so a coincidentally identical suffix at two companies cannot
        // select the wrong importer account.
        $suffix = Customer::shippingMarkSuffix($trimmed);
        if ($suffix === null) {
            return null;
        }

        $uniqueNumber = Customer::shippingMarkUniqueNumber($trimmed);
        $phones = Customer::withoutGlobalScopes()
            ->with('company')
            ->where(function ($query) use ($suffix, $uniqueNumber): void {
                $query->where('shipping_mark', 'like', '%'.$suffix);
                if ($uniqueNumber !== null) {
                    // Legacy marks used "NAME LOCATION-002" without the
                    // prefix wrapper, so their stable unique number is the
                    // indexed bridge to the current DCL(NAME-LOCATION-002).
                    $query->orWhere('shipping_mark', 'like', '%-'.$uniqueNumber)
                        ->orWhere('id', (int) $uniqueNumber);
                }
            })
            ->get()
            ->filter(fn (Customer $candidate): bool => $candidate->matchesShippingMark($trimmed, $candidate->company))
            ->map(fn (Customer $candidate): string => $this->digits((string) $candidate->phone))
            ->filter()
            ->unique()
            ->values();

        return $phones->count() === 1 ? $phones->first() : null;
    }

    /** WhatsApp only becomes the channel once it is switched on AND configured. */
    private function whatsappIsLive(): bool
    {
        return ! config('services.notifications.simulate', true)
            && app(WhatsAppCloudService::class)->configured();
    }

    /** SMS is the primary live OTP channel: it reaches any handset, no Meta approval needed. */
    private function smsIsLive(): bool
    {
        return ! config('services.notifications.simulate', true)
            && app(SmsGatewayService::class)->configured();
    }

    public function registerPackage(Request $request, PackageWorkflowService $workflow): RedirectResponse
    {
        $customers = $this->portalCustomers($request);
        $customerIds = $customers->pluck('id')->all();

        // Normalise quantity: empty string from the number input should become 1,
        // not a validation failure with no visible error.
        if ($request->has('expected_quantity')) {
            $rawQty = $request->input('expected_quantity');
            if ($rawQty === '' || $rawQty === null) {
                $request->merge(['expected_quantity' => 1]);
            } elseif (is_string($rawQty) && is_numeric($rawQty)) {
                $request->merge(['expected_quantity' => (int) $rawQty]);
            }
        }

        $data = $request->validate([
            'customer_id' => ['required', Rule::in($customerIds)],
            'courier_tracking_number' => ['required', 'string', 'max:100'],
            'shipping_method' => ['required', Rule::in(['air', 'sea'])],
            'description' => ['required', 'string', 'max:2000'],
            'expected_quantity' => ['nullable', 'integer', 'min:1'],
            /* What the importer expects the box to weigh. Bounded, and never the
               warehouse's own measured figure (`actual_weight`). */
            'expected_weight' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
        ]);
        $customer = $customers->firstWhere('id', (int) $data['customer_id']);
        abort_unless($customer, 422, 'Selected shipping company is not linked to your account.');

        $tracking = trim((string) $data['courier_tracking_number']);

        /* Before treating this as a new expectation, look for the number already
           in this company's records. Three outcomes, and the middle one is the
           point: cargo the warehouse has already scanned but could not attribute
           belongs to whoever registers it — that registration is the claim, and
           it saves the importer a phone call and the warehouse a chase. The query
           is inside the customer's company by the model's own scope, so an
           importer can never reach another company's cargo. */
        $existing = Package::where('courier_tracking_number', $tracking)->first();

        if ($existing) {
            if ($existing->customer_id === null) {
                $workflow->claimUnowned($existing, $customer, 'registered the tracking number in their account');

                return back()->with('success', __(
                    'We already had this carton at the China warehouse. It is now in your account as :reference — no need to wait for us to match it.',
                    ['reference' => $existing->internal_package_id ?: $tracking]
                ));
            }

            if ((int) $existing->customer_id === (int) $customer->id) {
                return back()->with('success', __(
                    'This carton is already in your account as :reference.',
                    ['reference' => $existing->internal_package_id ?: $tracking]
                ));
            }

            // Someone else's cargo. Say nothing about whose — that is not the
            // customer's business, and the number is enough to raise a query.
            return back()->withErrors([
                'courier_tracking_number' => __('This tracking number is already registered with :company. Please check the number, or contact your shipping company if it is not yours.', ['company' => $customer->company->name]),
            ])->withInput();
        }

        $request->validate([
            'courier_tracking_number' => [
                Rule::unique('packages')->where('company_id', $customer->company_id),
            ],
        ], [
            'courier_tracking_number.unique' => 'This tracking number is already registered for '.$customer->company->name.'.',
        ]);

        /* `...$data` carries only what was validated, so the weight below is
           the validated one — never a value typed straight into the request. */
        $workflow->createExpected([
            ...$data,
            'expected_weight' => $data['expected_weight'] ?? null,
            'courier_tracking_number' => $tracking,
            'company_id' => $customer->company_id,
            'shipping_mark' => $customer->currentShippingMark($customer->company),
            'quantity_unit' => 'cartons',
        ]);

        return back()->with('success', __('Expected package registered. You will receive an update after warehouse verification.'));
    }

    /**
     * Importer can edit their own expected packages (e.g. fix a typo like
     * 43522492298732 vs 435322492298732). Only allowed while status is
     * package_expected, so warehouse-verified cargo cannot be altered.
     */
    public function updatePackage(Request $request, Package $package): RedirectResponse
    {
        $customers = $this->portalCustomers($request);
        $customerIds = $customers->pluck('id')->all();

        // Ensure package belongs to this importer (across all linked companies)
        abort_unless(in_array($package->customer_id, $customerIds, true), 403, 'This package is not yours.');
        /* The owner's window, 30 September 2026: details stay the importer's to
           correct "until the carton is received in China". After that the record
           is the warehouse's — it has been counted, weighed and shelved — so the
           answer says what to do instead of naming an internal status. */
        abort_unless(
            $package->current_status === 'package_expected',
            422,
            'The warehouse has this carton now, so its details are theirs. Call your shipping company if something needs putting right.'
        );

        if ($request->has('expected_quantity')) {
            $rawQty = $request->input('expected_quantity');
            if ($rawQty === '' || $rawQty === null) {
                $request->merge(['expected_quantity' => 1]);
            } elseif (is_string($rawQty) && is_numeric($rawQty)) {
                $request->merge(['expected_quantity' => (int) $rawQty]);
            }
        }

        $data = $request->validate([
            'courier_tracking_number' => ['required', 'string', 'max:100'],
            'shipping_method' => ['required', Rule::in(['air', 'sea'])],
            'description' => ['required', 'string', 'max:2000'],
            'expected_quantity' => ['nullable', 'integer', 'min:1'],
            'expected_weight' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
        ]);

        // Unique per company, excluding current package
        $request->validate([
            'courier_tracking_number' => [
                Rule::unique('packages')->where('company_id', $package->company_id)->ignore($package->id),
            ],
        ], [
            'courier_tracking_number.unique' => 'This tracking number is already registered for your company.',
        ]);

        $package->update([
            'courier_tracking_number' => $data['courier_tracking_number'],
            'shipping_method' => $data['shipping_method'],
            'description' => $data['description'],
            'expected_quantity' => $data['expected_quantity'] ?? $package->expected_quantity,
            /* Cleared deliberately when the field is emptied: an importer who
               decides they were wrong about the weight can take it off again,
               rather than leaving a number they no longer stand behind. */
            'expected_weight' => $request->filled('expected_weight') ? $data['expected_weight'] : null,
        ]);

        // Record edit in history for audit
        \App\Models\StatusHistory::create([
            'company_id' => $package->company_id,
            'package_id' => $package->id,
            'previous_status' => $package->current_status,
            'new_status' => $package->current_status,
            'location' => 'Customer portal edit',
            'note' => 'Importer corrected details: tracking '.$data['courier_tracking_number'],
            'changed_by' => null,
            'source' => 'customer',
            'created_at' => now(),
        ]);

        return back()->with('success', __('Package updated. Warehouse will now match the corrected tracking number.'));
    }

    public function reportProblem(Request $request): RedirectResponse
    {
        $customers = $this->portalCustomers($request);
        $ids = $customers->pluck('id');
        $data = $request->validate([
            'package_id' => ['nullable', Rule::exists('packages', 'id')->whereIn('customer_id', $ids)],
            'subject' => ['required', 'string', 'max:191'],
            'message' => ['required', 'string', 'max:3000'],
        ]);
        $package = $data['package_id'] ? Package::withoutGlobalScopes()->find($data['package_id']) : null;
        $customer = $package ? $customers->firstWhere('id', $package->customer_id) : $customers->first();
        CustomerProblemReport::create([...$data, 'company_id' => $customer->company_id, 'customer_id' => $customer->id]);

        // Straight to the thread, not back to the dashboard: this is the page
        // the office's answer will arrive on, so the importer sees where to
        // look next time without being told (owner's item E).
        return redirect()
            ->route('customer.problems.index')
            ->with('success', __('Your problem report was sent to the shipping team.'));
    }

    /**
     * Every problem this importer has raised with their shipping company, each
     * as a short thread: what they said, what the office answered, and what
     * state it is in.
     *
     * Owner's item E (26 September 2026): *"Their problem reports get answered.
     * Today a report goes out and the importer never sees the reply; a short
     * thread with a status closes that loop."*
     */
    public function problems(Request $request): Response
    {
        $customers = $this->portalCustomers($request);
        abort_unless($customers->isNotEmpty(), 404);

        $reports = CustomerProblemReport::withoutGlobalScopes()
            ->with([
                'replies.user:id,name',
                'package:id,internal_package_id,courier_tracking_number',
                'customer:id,name,customer_code,phone,notification_preferences,preferred_channels,company_id',
                'customer.company:id,name',
            ])
            ->whereIn('customer_id', $customers->pluck('id'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $primary = $customers->first();

        return Inertia::render('Customer/Problems', [
            'companies' => $customers->map(fn (Customer $customer) => [
                'customer_id' => $customer->id,
                'company_id' => $customer->company_id,
                'name' => $customer->company?->name,
                'customer_code' => $customer->customer_code,
            ])->values(),
            'reports' => $reports->map(fn (CustomerProblemReport $report) => $report->toPortalArray())->values(),
            // The report form lives on this page, and a report is usually about
            // one carton — so the picker travels with the form. Scoped to this
            // phone's own customers, like everything else in the portal.
            'packages' => Package::withoutGlobalScopes()
                ->whereIn('customer_id', $customers->pluck('id'))
                ->orderByDesc('id')
                ->limit(60)
                ->get(['id', 'internal_package_id', 'description', 'customer_id'])
                ->map(fn (Package $package) => [
                    'id' => $package->id,
                    'internal_package_id' => (string) $package->internal_package_id,
                    'description' => (string) $package->description,
                ])->values(),
            'new_report' => $request->session()->get('new_report'),
            // F · how we reach them, per kind of event. The groups come from the
            // notification service so the screen and the sending code cannot
            // disagree about what a choice means.
            'notification_preferences' => [
                'chosen' => (array) ($primary->notification_preferences ?? []),
                'office_channels' => array_values((array) ($primary->preferred_channels ?: config('services.notifications.default_channels', ['sms']))),
                'groups' => collect(CustomerNotificationService::EVENT_GROUPS)
                    ->map(fn (array $definition, string $group) => [
                        'key' => $group,
                        'label' => __(CustomerNotificationService::groupLabel($group)),
                        'hint' => __(CustomerNotificationService::groupHint($group)),
                    ])->values(),
                'channels' => collect(CustomerNotificationService::CHOOSABLE_CHANNELS)
                    ->map(fn (string $channel) => ['key' => $channel, 'label' => __(CustomerNotificationService::channelLabel($channel))])
                    ->values(),
            ],
        ]);
    }

    /**
     * The importer answers the office. A reply reopens a report the office had
     * answered or closed, because in both of those states the ball was in their
     * court and now it is not.
     */
    public function replyToProblem(Request $request, CustomerProblemReport $report): RedirectResponse
    {
        $customer = $this->ownReport($request, $report);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        CustomerProblemReply::create([
            'company_id' => $customer->company_id,
            'report_id' => $report->id,
            'author_type' => CustomerProblemReply::AUTHOR_CUSTOMER,
            'user_id' => null,
            'body' => $data['body'],
        ]);

        $report->forceFill([
            'status' => CustomerProblemReport::OPEN,
            'answered_at' => null,
        ])->save();

        return back()->with('success', __('Your message was sent to the shipping team.'));
    }

    /** The importer considers it settled. The office can still reopen it. */
    public function closeProblem(Request $request, CustomerProblemReport $report): RedirectResponse
    {
        $this->ownReport($request, $report);

        $report->forceFill([
            'status' => CustomerProblemReport::CLOSED,
            'resolved_at' => now(),
        ])->save();

        return back()->with('success', __('Thank you — this report is closed. The team can still reopen it.'));
    }

    /**
     * F · How we reach the importer, per kind of event: text, in-app, or both.
     *
     * The office's own `preferred_channels` for the customer is not touched —
     * this is the importer's own overlay on top of it, and only for the kinds
     * of message listed here. Customs stages are deliberately not choosable:
     * the owner's rule decides which clearing stages are quiet and which are
     * texted, and a preference must not override the office on that.
     */
    public function saveNotificationPreferences(Request $request): RedirectResponse
    {
        // Deliberately loose validation: a choice we do not recognise is dropped
        // below rather than turned into an error page. The importer is choosing
        // how to be contacted, not submitting a form to be corrected.
        $data = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.*' => ['nullable', 'array'],
            'preferences.*.*' => ['nullable', 'string', 'max:32'],
        ]);

        $groups = array_keys(CustomerNotificationService::EVENT_GROUPS);
        $clean = [];

        foreach ($data['preferences'] as $group => $channels) {
            if (! in_array($group, $groups, true)) {
                continue; // Only the kinds of message we actually send.
            }
            // Only channels the importer is allowed to choose for themselves: a
            // customer's own preference must not add an address the office never
            // allowed (an unverified email, say).
            $chosen = array_values(array_intersect(CustomerNotificationService::CHOOSABLE_CHANNELS, (array) $channels));
            if ($chosen !== []) {
                $clean[$group] = $chosen;
            }
        }

        $customer = $this->portalCustomers($request)->firstOrFail();
        // Nothing chosen at all means "you decide" — the office's setting stands.
        $customer->forceFill(['notification_preferences' => $clean ?: null])->save();

        return back()->with('success', __('Saved. These choices apply from the next update we send you.'));
    }

    /**
     * G · What a carton will cost to land, before it is bought.
     *
     * The arithmetic is in LandedCostService and every number in it comes from
     * the shipping company's own published rates — a rate the office has not
     * published is shown as "not published yet" rather than guessed at.
     */
    public function estimates(Request $request): Response
    {
        $customers = $this->portalCustomers($request);
        abort_unless($customers->isNotEmpty(), 404);

        return Inertia::render('Customer/Estimates', [
            'companies' => $customers->map(fn (Customer $customer) => [
                'customer_id' => $customer->id,
                'company_id' => $customer->company_id,
                'name' => $customer->company?->name,
                'customer_code' => $customer->customer_code,
                'rates' => LandedCostService::publishedRates($customer->company),
                'duty_lines' => collect(LandedCostService::DUTY_LINES)
                    ->map(fn (string $label, string $key) => ['key' => $key, 'label' => __($label)])->values(),
                'divisors' => collect(LandedCostService::lanes())
                    ->map(fn (array $lane, string $method) => ['method' => $method, 'divisor' => (float) ($lane['volumetric_divisor'] ?? 0)])->values(),
                'support_phone' => $customer->company?->support_phone,
            ])->values(),
        ]);
    }

    /**
     * A report that belongs to this session's importer, or 404. The portal knows
     * people by phone, so the check is explicit here rather than a model scope.
     */
    private function ownReport(Request $request, CustomerProblemReport $report): Customer
    {
        $customer = $this->portalCustomers($request)->firstWhere('id', $report->customer_id);

        abort_if($customer === null, 404);

        return $customer;
    }

    /**
     * AI Assistant for importer portal — moved from public tracking site.
     * Heuristic + Gemini when AI_ENABLED=true. Uses customer's packages context,
     * throttled 20/min, max 500 chars question, sanitized.
     */
    public function chat(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'packages_count' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'metrics' => ['nullable', 'array'],
        ]);

        $data['question'] = preg_replace('/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F]+/u', '', $data['question']);
        $data['question'] = trim(preg_replace('/\\s+/', ' ', $data['question']));

        /* Questions with a fact behind them are answered from the customer's own
           records, model or no model. With the model off — how the product ships
           — this is the whole assistant; with it on, it is the fallback if the
           provider errors or is out of quota. */
        $customers = $this->portalCustomers($request);
        $primary = $customers->first();

        $assisted = null;
        if ($primary) {
            $company = Company::find($primary->company_id);
            if ($company) {
                $assisted = app(PortalAssistant::class)->answer(
                    $customers->pluck('id')->all(), $primary, $company, (string) $data['question']
                );
            }
        }

        if (! config('ai.enabled') || ! config('ai.api_key') || config('ai.provider') !== 'gemini') {
            return response()->json(['answer' => $assisted, 'ai_enabled' => false]);
        }

        /* Facts come from the records, never from the model. Observed on the live
           host, 2026-09-25: asked "131147069470 have you received this item", the
           model answered confidently that that number was package CGH-260925-001
           — two different cartons. A model that invents the link between a
           customer's number and someone's package is worse than no model, so
           whenever the portal can answer from the database, that answer is final.
           The model keeps the questions that carry no fact: advice, phrasing,
           conversation, where it has nothing to be wrong about. */
        if ($assisted !== null) {
            return response()->json([
                'answer' => $assisted,
                'ai_enabled' => true,
                'provider' => 'records',
            ]);
        }

        $apiKey = config('ai.api_key');
        $primary = config('ai.model', 'gemini-3.5-flash');

        /* Order matters, and it is measured, not guessed: on 2026-09-25 the live
           host answered the configured 3.5-flash with nothing at all — the
           connection opened and hung until curl gave up after 20s — while
           3.5-flash-lite replied in 0.6s. A hanging model reads to the customer
           as "the assistant is broken", so the fast ones are tried first and
           the request is given 10 seconds, not 15: whatever happens after that,
           the records answer (built above) is returned instead of an error. */
        $models = array_values(array_unique(array_merge(
            [$primary],
            ['gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-flash-lite-latest', 'gemini-3.5-flash', 'gemini-3-flash-preview'],
        )));

        $ids = $customers->pluck('id');
        $packagesCount = Package::withoutGlobalScopes()->whereIn('customer_id', $ids)->count();
        $recentPackages = Package::withoutGlobalScopes()->whereIn('customer_id', $ids)->with('batch:id,reference,estimated_arrival_at')->latest()->limit(3)->get();
        $packageContext = '';
        if ($recentPackages->isNotEmpty()) {
            $packageContext = $recentPackages->map(fn ($p) => "{$p->internal_package_id} ({$p->current_status}, {$p->shipping_method}".($p->batch ? ", batch {$p->batch->reference} ETA ".($p->batch->estimated_arrival_at?->toDateString() ?? 'pending') : '').")")->implode('; ');
            $packageContext = "Customer has {$packagesCount} packages. Recent: {$packageContext}. ";
        } else {
            $packageContext = "Customer has {$packagesCount} packages. ";
        }

        $prompt = <<<PROMPT
You are Spanhaul importer portal assistant for China-Ghana cargo. Answer in same language asked (English, Chinese, etc.). Concise, friendly, accurate, no hallucination.

Context: {$packageContext}
Statuses: package_expected (registered, not yet received China), received (verified China warehouse), ready_to_ship/batch assigned, in_transit (China→Ghana), arrived Ghana, ready_for_collection (bring tracking + shipping mark), collected (the importer took the goods — say "collected", never "delivered" about cargo; "delivered" in Spanhaul means a message reached a phone).

Guide: Tracking number primary ID. Shipping mark e.g. C-0042 or DCL(AMA-ACCRA-021) on carton helps auto-match. Warehouse address in portal "Where to send your goods" — give full block to supplier. Bills in portal Bills & payments, Paystack when company enables. SMS + portal updates both with /track?q=TRACKING link. Courier delivered ≠ warehouse verified. Expected packages editable via pencil to fix typo (e.g. 43522492298732 vs 435322492298732 — 1 digit off common). Share tracking link read-only for collector.

Question: {$data['question']}

Answer in 2-4 sentences, helpful, no markdown, no personal data beyond context given.
Never state a fact about a package that is not in the context above — if the question is about cargo not listed there, say you cannot see it and point to the portal's Your packages list:
PROMPT;

        $lastError = null;
        foreach ($models as $model) {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(10)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 600],
                    ]
                );

                if (! $response->successful()) {
                    $lastError = $response->body();
                    if (str_contains($lastError, 'NOT_FOUND') || str_contains($lastError, 'UNAVAILABLE') || in_array($response->status(), [404, 503])) {
                        continue;
                    }
                    \Illuminate\Support\Facades\Log::warning('customer.chat gemini error', ['model' => $model, 'status' => $response->status(), 'body' => mb_substr($lastError, 0, 500)]);
                    return response()->json(['error' => 'AI temporarily unavailable, try heuristic answers'], 500);
                }

                $answer = trim($response->json('candidates.0.content.parts.0.text') ?? '');

                return response()->json([
                    'answer' => $answer,
                    'ai_enabled' => true,
                    'provider' => 'gemini',
                    'model' => $model,
                ]);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                \Illuminate\Support\Facades\Log::warning('customer.chat exception', ['model' => $model, 'error' => $lastError]);
                continue;
            }
        }

        /* Every model failed — or timed out, which is what the live host does.
           The customer's own records are still readable, so answer from them
           rather than handing the browser an error and a greeting. */
        if ($assisted !== null) {
            return response()->json([
                'answer' => $assisted,
                'ai_enabled' => true,
                'provider' => 'records',
                'model' => null,
            ]);
        }

        return response()->json(['error' => 'AI temporarily unavailable'], 500);
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['customer_phone_digits', 'customer_id', 'customer_needs_pin', 'otp_phone', 'otp_issued', 'otp_preview']);
        $request->session()->regenerateToken();

        return redirect()->route('customer.login')->withoutCookie('importer_remember');
    }

    private function portalCustomers(Request $request)
    {
        $phone = (string) $request->session()->get('customer_phone_digits');

        return $this->customersForPhone($phone)->get();
    }

    /**
     * Metric tiles in a single aggregate query (see dashboard()).
     */
    private function packageMetrics(array $customerIds): array
    {
        if ($customerIds === []) {
            return ['active' => 0, 'ready' => 0, 'completed' => 0];
        }

        $row = Package::withoutGlobalScopes()->whereIn('customer_id', $customerIds)
            ->selectRaw(
                "SUM(CASE WHEN current_status NOT IN ('delivered','collected','cancelled') THEN 1 ELSE 0 END) AS active, "
                ."SUM(CASE WHEN current_status = 'ready_for_collection' THEN 1 ELSE 0 END) AS ready, "
                ."SUM(CASE WHEN current_status IN ('delivered','collected') THEN 1 ELSE 0 END) AS completed"
            )->first();

        return [
            'active' => (int) ($row->active ?? 0),
            'ready' => (int) ($row->ready ?? 0),
            'completed' => (int) ($row->completed ?? 0),
        ];
    }

    /**
     * Delegates to Customer::forPortalPhone() — the one definition of which
     * records a phone may sign in as. Kept as a method because the dashboard
     * reads it in a dozen places.
     */
    private function customersForPhone(string $digits)
    {
        return Customer::forPortalPhone($digits);
    }

    private function digits(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?: '';
    }
}
