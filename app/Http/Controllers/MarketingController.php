<?php

namespace App\Http\Controllers;

use App\Mail\SalesEnquiryAutoAck;
use App\Mail\SalesEnquiryReceived;
use App\Models\ApiCredential;
use App\Models\Company;
use App\Models\SalesEnquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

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

    /**
     * Private per-customer integration docs (slice 6). The content is
     * versioned alongside the API: when a route or payload changes, this
     * page changes in the same commit.
     */
    public function integrationDocs(Company $company): Response
    {
        if ($company->status !== 'active') {
            abort(404);
        }

        return Inertia::render('Marketing/IntegrationDocs', [
            'company' => $company->only(['name']),
            'apiBase' => 'https://spanhaul.techengysolutions.com/api/v1',
            /* Slice 8: the website widget — same snippet as the owner console. */
            'widget' => [
                'url' => 'https://'.config('portals.customer_domain').'/widget',
                'snippet' => TrackingController::widgetSnippet(),
            ],
        ]);
    }

    public function faq(): Response
    {
        return Inertia::render('Sales/Faq', [
            'groups' => config('marketing.faq_groups'),
        ]);
    }

    public function howItWorks(): Response
    {
        return Inertia::render('Sales/HowItWorks');
    }

    public function calculator(): Response
    {
        return Inertia::render('Sales/CostEstimator', [
            'lanes' => config('marketing.estimator'),
        ]);
    }

    public function schedule(): Response
    {
        $rows = \App\Models\LoadingSchedule::query()
            ->whereNotNull('published_at')
            ->where('cargo_cutoff_at', '>=', now()->subDay())
            ->orderBy('cargo_cutoff_at')
            ->limit(12)
            ->with('company:id,name,brand_color')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'reference' => $s->reference,
                'method' => $s->shipping_method,
                'origin' => $s->origin,
                'destination' => $s->destination,
                'cutoff_at' => (string) $s->cargo_cutoff_at,
                'loading_at' => (string) $s->loading_at,
                'eta' => (string) $s->estimated_arrival_at,
                'status' => $s->status,
                'company' => $s->company?->name,
            ])
            ->all();

        return Inertia::render('Sales/Schedule', ['schedules' => $rows]);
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

        // First-touch attribution: when the visitor arrived with ?utm_* but
        // the form did not carry the values (or not all of them), fall back
        // to the 30-day readable cookie planted by TrackPublicEngagement.
        $touch = json_decode((string) $request->cookie(\App\Http\Middleware\TrackPublicEngagement::COOKIE), true) ?: [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'landing_page'] as $field) {
            if (blank($clean[$field] ?? null) && filled($touch[$field] ?? null)) {
                $value = mb_substr((string) $touch[$field], 0, 500);
                if ($field === 'landing_page' && ! str_starts_with($value, '/')) {
                    continue;
                }
                $clean[$field] = $value;
            }
        }

        $enquiry = SalesEnquiry::create($clean);
        $deliveryStatus = [];

        try {
            $recipient = (string) config('marketing.sales_enquiry_recipient');
            if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('The sales-enquiry recipient is not configured with a valid email address.');
            }

            // Queued, not synchronous: a visitor's POST completes at the
            // speed of the database, never at the speed of an SMTP
            // handshake. The scheduler runs the queue worker every minute,
            // so a mail hiccup retries instead of black-holing a lead.
            // notification_sent_at records that the mail was accepted for
            // delivery; hard failures still land in the sales inbox with a
            // failed timestamp and in the monitor.
            Mail::to($recipient)->queue(new SalesEnquiryReceived($enquiry));
            $deliveryStatus['notification_sent_at'] = now();
        } catch (Throwable $exception) {
            report($exception);
            $deliveryStatus['notification_failed_at'] = now();
        }

        try {
            $enquiry->forceFill($deliveryStatus)->saveQuietly();
        } catch (Throwable $exception) {
            report($exception);
        }

        // Tell the person who submitted that a human has it. Queued too: a
        // bad day for the mail transport must never bounce their form.
        try {
            Mail::to($enquiry->work_email)->queue(new SalesEnquiryAutoAck($enquiry));
        } catch (Throwable $exception) {
            report($exception);
        }

        return to_route('marketing.contact')
            ->with('sales_enquiry_received', true);
    }
}
