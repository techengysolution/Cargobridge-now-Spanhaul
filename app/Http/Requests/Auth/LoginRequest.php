<?php

namespace App\Http\Requests\Auth;

use App\Http\Middleware\UsePortalIdentity;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $user = Auth::user();

        /* …and the account has to belong to the portal whose form this is.
           Owner, 29 September 2026: *"When ever a new update happens and I try
           opening the freight portal, now, it rather open the control portal. …
           It should open the freight portal. That alone."*

           The door he walked through: his console email and password accepted by
           the FREIGHT sign-in form. They authenticated him — and then the staff
           portal could do nothing with an owner but send him to his console, on
           this request and on every later opening of the freight app, because
           the browser stayed signed in as the wrong person on the wrong address.

           So the form refuses, on the address it was asked on, and says where
           the account belongs. Nothing is signed in, so nothing can be carried
           across. The tracking portal has its own sign-in (importers arrive by
           phone and PIN) and is untouched: portalFor() is null there. */
        $portal = UsePortalIdentity::portalFor($this->getHost());
        $wrongPortal = ($portal === 'staff' && $user->isPlatformOwner())
            || ($portal === 'owner' && ! $user->isPlatformOwner());

        if ($wrongPortal) {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'email' => $portal === 'staff'
                    ? __('That account belongs to the platform console, not the staff portal. Sign in here with a staff account.')
                    : __('That account belongs to a shipping-company portal, not the platform console. Sign in here with your console account.'),
            ]);
        }

        if (! $user->is_active || (! $user->isPlatformOwner() && $user->company?->status !== 'active')) {
            Auth::logout();
            throw ValidationException::withMessages([
                'email' => 'This account is currently disabled. Contact your Spanhaul administrator.',
            ]);
        }

        $user->update(['last_login_at' => now()]);
        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
