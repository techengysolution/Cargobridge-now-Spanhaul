<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $phone = (string) $request->session()->get('customer_phone_digits');
        $customers = $phone ? Customer::withoutGlobalScopes()->with('company')
            ->where('is_active', true)
            ->whereHas('company', fn ($q) => $q->where('status', 'active'))
            ->where(function ($query) use ($phone) {
                $query->whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') = ?", [$phone])
                    ->orWhereRaw("REPLACE(REPLACE(REPLACE(whatsapp_number, ' ', ''), '-', ''), '+', '') = ?", [$phone]);
            })->get() : collect();

        if ($customers->isEmpty()) {
            $request->session()->forget('customer_phone_digits');
            return redirect()->route('customer.login');
        }

        $request->attributes->set('customer', $customers->first());
        $request->attributes->set('portal_customers', $customers);
        return $next($request);
    }
}
