<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $phone = (string) $request->session()->get('customer_phone_digits');

        // Returning importers stay signed in on their device for 30 days.
        if ($phone === '' && $request->hasCookie('importer_remember')) {
            $phone = $this->rememberPhone((string) $request->cookie('importer_remember'));
            if ($phone !== '') {
                $request->session()->put('customer_phone_digits', $phone);
            }
        }

        $customers = $phone ? Customer::withoutGlobalScopes()->with('company')
            ->where('is_active', true)
            ->whereHas('company', fn ($query) => $query->where('status', 'active'))
            ->where(function ($query) use ($phone) {
                $query->whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') = ?", [$phone])
                    ->orWhereRaw("REPLACE(REPLACE(REPLACE(whatsapp_number, ' ', ''), '-', ''), '+', '') = ?", [$phone]);
            })->get() : collect();

        if ($customers->isEmpty()) {
            $request->session()->forget('customer_phone_digits');
            return redirect()->route('customer.login');
        }

        // First-timers must choose a PIN before they can use the portal.
        if ($request->session()->get('customer_needs_pin')
            && ! in_array($request->route()?->getName(), ['customer.set-pin', 'customer.set-pin.store', 'customer.logout'], true)) {
            return redirect()->route('customer.set-pin');
        }

        $request->attributes->set('customer', $customers->first());
        $request->attributes->set('portal_customers', $customers);
        return $next($request);
    }

    /**
     * The remember cookie carries the phone digits, encrypted the same way
     * the cookie pipeline encrypts (raw string, no serialization). Decrypt
     * with unserialize off; if it ever arrives plain, use the raw digits.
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

        // The pipeline may wrap the value as "integrity-hash|payload"; the
        // phone digits are whatever follows the last pipe.
        if (str_contains($decrypted, '|')) {
            $decrypted = substr($decrypted, strrpos($decrypted, '|') + 1);
        }

        return (string) (preg_replace('/\D+/', '', $decrypted) ?? '');
    }
}
