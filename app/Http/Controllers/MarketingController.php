<?php

namespace App\Http\Controllers;

use App\Models\SalesEnquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MarketingController extends Controller
{
    public function companies(): Response
    {
        return Inertia::render('Sales/Companies');
    }

    public function pricing(): Response
    {
        return Inertia::render('Sales/Pricing');
    }

    public function contact(Request $request): Response
    {
        return Inertia::render('Sales/Contact', [
            'submitted' => $request->session()->get('sales_enquiry_received', false),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Silently accept bot-filled submissions without adding them to the inbox.
        if ($request->filled('website')) {
            return to_route('marketing.contact')
                ->with('sales_enquiry_received', true);
        }

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:191'],
            'contact_name' => ['required', 'string', 'max:191'],
            'work_email' => ['required', 'string', 'email:rfc', 'max:191'],
            'phone' => ['required', 'string', 'max:40'],
            'role' => ['nullable', 'string', 'max:80'],
            'monthly_shipments' => ['required', Rule::in(SalesEnquiry::VOLUMES)],
            'current_process' => ['nullable', Rule::in(['spreadsheets', 'messaging', 'other_software', 'mixed', 'starting_out'])],
            'message' => ['nullable', 'string', 'max:2000'],
            'consent' => ['accepted'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:100'],
            'utm_content' => ['nullable', 'string', 'max:100'],
            'landing_page' => ['nullable', 'string', 'max:500', 'regex:/^\/(?!\/)/'],
            'referrer' => ['nullable', 'url:http,https', 'max:500'],
        ], [
            'consent.accepted' => 'Please confirm that we may contact you about this request.',
        ]);

        $clean = collect(Arr::except($validated, ['consent']))
            ->map(fn ($value) => is_string($value) ? trim($value) : $value)
            ->all();

        $clean['work_email'] = mb_strtolower($clean['work_email']);
        $clean['source'] = 'website';
        $clean['consent_recorded_at'] = now();
        $clean['ip_hash'] = $request->ip()
            ? hash_hmac('sha256', $request->ip(), (string) config('app.key'))
            : null;

        SalesEnquiry::create($clean);

        return to_route('marketing.contact')
            ->with('sales_enquiry_received', true);
    }
}
