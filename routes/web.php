<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\CargoDetailController;
use App\Http\Controllers\CompanyPaystackController;
use App\Http\Controllers\CompanyReportController;
use App\Http\Controllers\CompanySettingsController;
use App\Http\Controllers\ConsolidationController;
use App\Http\Controllers\ClearanceController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ImporterBillingController;
use App\Http\Controllers\ImporterPackageController;
use App\Http\Controllers\ImporterDocumentController;
use App\Http\Controllers\ImporterPaymentController;
use App\Http\Controllers\LoadingScheduleController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Owner\OwnerActivityController;
use App\Http\Controllers\Owner\OwnerNotificationsController;
use App\Http\Controllers\Owner\OwnerAllStaffController;
use App\Http\Controllers\Owner\OwnerBillingController;
use App\Http\Controllers\Owner\OwnerCompanyController;
use App\Http\Controllers\Owner\OwnerDashboardController;
use App\Http\Controllers\Owner\OwnerMonitoringController;
use App\Http\Controllers\Owner\OwnerReportsController;
use App\Http\Controllers\Owner\OwnerSalesEnquiryController;
use App\Http\Controllers\Owner\OwnerSearchController;
use App\Http\Controllers\Owner\OwnerShipmentsController;
use App\Http\Controllers\Owner\OwnerStaffController;
use App\Http\Controllers\Owner\OwnerPurgeController;
use App\Http\Controllers\Owner\OwnerCompanyIntegrationController;
use App\Http\Controllers\Owner\OwnerWhatsAppController;
use App\Http\Controllers\Owner\SupportAccessController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\PortalRedirectController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffAlertController;
use App\Http\Controllers\StaffProblemReportController;
use App\Http\Controllers\ShipmentBatchController;
use App\Http\Controllers\UsageBillingController;
use App\Http\Controllers\SystemHealthController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\OfflineReceiveController;
use App\Http\Controllers\WarehouseReceiveController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/* Hosts the staff portal has moved off (freight…, staff…).
 *
 * They are registered before anything else and answer every path, because a
 * bookmark, a home-screen shortcut and an emailed link all point at them and a
 * dead address looks like an outage. The path and query are preserved, so
 * /packages/412 arrives as /packages/412. /health stays local: the deploy poller
 * checks each webroot by address and should not have to follow a redirect. */
foreach ((array) config('portals.staff_retired_domains', []) as $index => $retiredHost) {
    if (! $retiredHost || $retiredHost === config('portals.staff_domain')) {
        continue;
    }

    Route::domain($retiredHost)->group(function () use ($retiredHost, $index) {
        $staffHost = (string) config('portals.staff_domain');

        Route::get('/health', SystemHealthController::class)->name('staff.retired'.$index.'.health');

        Route::get('/{path?}', function (\Illuminate\Http\Request $request, $path = null) use ($staffHost) {
            $query = $request->getQueryString() ? '?'.$request->getQueryString() : '';

            return redirect()->away('https://'.$staffHost.'/'.ltrim((string) $path, '/').$query, 301);
        })->where('path', '.*');
    });
}

$ownerDomain = config('portals.owner_domain');
$staffDomain = config('portals.staff_domain');
$customerDomain = config('portals.customer_domain');
$legacyDomain = config('portals.legacy_domain');
$oldDomain = config('portals.old_domain');

// (The emergency "/fix-freight" route that lived here — an unauthenticated
// endpoint on EVERY host that wrote an index.php and a .htaccess into the
// freight webroot — was removed on 26 September 2026. It was a takeover-era
// stopgap for a placeholder page, it said "Delete after freight works", and
// leaving a public URL that writes into webroots is a risk with no upside. The
// webroot bootstrap it used to write is now the deploy's job: see
// deploy/auto-deploy.sh, which syncs each webroot and health-checks it.)



// PWA: the manifest and service worker must be served on ANY portal host (the
// poller only copies public/build, public/fonts and public/images into each
// webroot, so these cannot live as plain public/ files). They are domain-scoped
// by the browser to whichever origin the manifest was fetched from.
Route::get('/manifest.webmanifest', [App\Http\Controllers\PwaController::class, 'manifest'])
    ->name('pwa.manifest');
Route::get('/sw.js', [App\Http\Controllers\PwaController::class, 'serviceWorker'])
    ->middleware('cache.headers:no_cache')
    ->name('pwa.serviceworker');
// Graceful offline screen used as a service-worker cache fallback.
Route::get('/offline', [App\Http\Controllers\PwaController::class, 'offline'])
    ->name('pwa.offline');

// Interface language switcher, available on every host (tracking, importer
// portal, staff and owner portals). Deliberately a plain GET outside any
// domain group: it only changes how this viewer's screens are labelled, and
// the redirect goes back where they came from, so a shared ?lang=zh link and
// a header switcher both work. Hosts never see a route name for it — the
// switcher renders a literal path, and PruneZiggyFromPublicHosts stays intact.
Route::get('/language/{locale}', [App\Http\Controllers\Portal\LanguageController::class, 'set'])
    ->where('locale', '[A-Za-z]{2,5}')
    ->name('language.set');

// Collects report-only Content-Security-Policy violations (config/security.php).
// Reports can contain URLs from this site, so they get a dedicated, prunable
// log channel instead of the application log, and the endpoint answers 204
// without touching the session.
Route::post('/csp-report', function (\Illuminate\Http\Request $request) {
    \Illuminate\Support\Facades\Log::channel('csp')->info('violation-report', [
        'host' => $request->getHost(),
        'report' => mb_substr((string) $request->getContent(), 0, 4096),
    ]);

    return response()->noContent();
})->middleware('throttle:120,1')->name('csp.report');

// Customer tracking and passwordless portal live on their own simple subdomain.
Route::domain($customerDomain)->group(function () {
    Route::get('/health', SystemHealthController::class)->name('tracking.health');
    // Customers open the tracking host to sign in. The public tracking search lives on /track
    // (route name unchanged, so every link to it follows the path).
    Route::get('/', fn () => redirect('/login'))->name('tracking.root');
    Route::get('/track', [TrackingController::class, 'show'])->middleware('throttle:120,1')->name('tracking.home');
    Route::get('/track/{token?}', [TrackingController::class, 'show'])->middleware('throttle:120,1')->name('tracking.show');
    // Slice 8: the embeddable "Track My Cargo" widget — same controller,
    // the page drops the site chrome via the `embed` prop.
    Route::get('/widget', [TrackingController::class, 'widget'])->middleware('throttle:120,1')->name('tracking.widget');
    Route::get('/widget/{token}', [TrackingController::class, 'widget'])->middleware('throttle:120,1')->name('tracking.widget.show');
    Route::post('/track/chat', [TrackingController::class, 'chat'])->middleware('throttle:20,1')->name('tracking.chat');
    Route::get('/guide', fn () => Inertia::render('Tracking/Guide'))->name('tracking.guide');

    // Importer self-onboarding via a per-share invite link. The link carries an
    // unguessable token (not the company id), is bound to one company, and expires
    // after 24 hours — so a link posted into a group only works for that window,
    // and the company regenerates a fresh one to invite again. The POST re-validates
    // the same token so an expired invite can't be used to sign up.
    Route::get('/join/{invite:token}', [CustomerPortalController::class, 'joinForm'])->name('customer.join');
    Route::post('/join/{invite:token}', [CustomerPortalController::class, 'join'])->middleware('throttle:10,1')->name('customer.join.store');
    // Signing up proves the phone number first: the code is texted from the
    // details form, and only the code creates the account.
    Route::get('/join/{invite:token}/verify', [CustomerPortalController::class, 'joinVerify'])->name('customer.join.verify');
    Route::post('/join/{invite:token}/verify', [CustomerPortalController::class, 'joinVerifyStore'])->middleware('throttle:10,1')->name('customer.join.verify.store');
    Route::post('/join/{invite:token}/resend', [CustomerPortalController::class, 'joinResend'])->middleware('throttle:3,1')->name('customer.join.resend');
    // New invite links carry the company's slug: /join/{company-slug}/{token}. The old
    // /join/{token} links above keep working. Registered after the /verify and /resend
    // routes so those paths are never read as a company slug.
    Route::get('/join/{company:slug}/{invite:token}', [CustomerPortalController::class, 'joinFormForCompany'])->where('company', '[a-z0-9]+(-[a-z0-9]+)*')->withoutScopedBindings()->name('customer.join.company');
    // A company's own importer sign-in page, with its branding, and its app manifest.
    Route::get('/{company:slug}/login', [CustomerPortalController::class, 'companyLogin'])->where('company', '[a-z0-9]+(-[a-z0-9]+)*')->middleware('cache.headers:no_store')->name('customer.company.login');
    Route::get('/{company:slug}/manifest.webmanifest', [App\Http\Controllers\PwaController::class, 'companyManifest'])->where('company', '[a-z0-9]+(-[a-z0-9]+)*')->name('customer.company.manifest');
    Route::get('/login', [CustomerPortalController::class, 'login'])->name('customer.login');
    Route::post('/request-code', [CustomerPortalController::class, 'requestCode'])->middleware('throttle:5,1')->name('customer.request-code');
    Route::get('/verify', [CustomerPortalController::class, 'verify'])->name('customer.verify');
    Route::post('/verify', [CustomerPortalController::class, 'confirmCode'])->middleware('throttle:10,1')->name('customer.confirm-code');
    Route::post('/login-pin', [CustomerPortalController::class, 'loginWithPin'])->middleware('throttle:10,1')->name('customer.login-pin');
    Route::get('/payments/paystack/callback', [ImporterPaymentController::class, 'callback'])->name('payments.paystack.callback');
    Route::post('/webhooks/paystack', PaystackWebhookController::class)->name('webhooks.paystack');

    Route::middleware('customer.auth')->group(function () {
        Route::get('/set-pin', [CustomerPortalController::class, 'setPinForm'])->name('customer.set-pin');
        Route::post('/set-pin', [CustomerPortalController::class, 'setPin'])->name('customer.set-pin.store');
        Route::post('/focus', [CustomerPortalController::class, 'focus'])->name('customer.focus');
        Route::get('/dashboard', [CustomerPortalController::class, 'dashboard'])->name('customer.dashboard');
        // Every package the importer owns, searchable across the whole history,
        // with the collected cargo in its own archive — the dashboard's twelve
        // newest is a summary, and an importer expecting two hundred cartons
        // needs the list (owner's "Batch 1", 26 September 2026).
        Route::get('/packages', [ImporterPackageController::class, 'index'])->name('customer.packages.index');
        Route::post('/packages', [CustomerPortalController::class, 'registerPackage'])->name('customer.packages.store');
        // A supplier's list in one action, answered line by line. Throttled
        // like the single registration: this writes rows and sends a text.
        Route::post('/packages/bulk', [ImporterPackageController::class, 'bulkStore'])
            ->middleware('throttle:10,1')->name('customer.packages.bulk');
        Route::put('/packages/{package}', [CustomerPortalController::class, 'updatePackage'])->name('customer.packages.update');
        // Photos the warehouse shared, streamed through the app — never a public link.
        Route::get('/packages/{package}/photos/{attachment}', [CustomerPortalController::class, 'packagePhoto'])
            ->name('customer.packages.photo');
        // Problem reports are a conversation, not a post box: the importer reads
        // the office's answer on this page and can reply to it, and the state of
        // the report is on the screen. Their channel choices for our messages
        // live on the same page, because that is where they think about it.
        Route::get('/problems', [CustomerPortalController::class, 'problems'])->name('customer.problems.index');
        Route::post('/problems', [CustomerPortalController::class, 'reportProblem'])->name('customer.problems.store');
        Route::post('/problems/{report}/reply', [CustomerPortalController::class, 'replyToProblem'])->middleware('throttle:10,1')->name('customer.problems.reply');
        Route::post('/problems/{report}/close', [CustomerPortalController::class, 'closeProblem'])->name('customer.problems.close');
        Route::post('/preferences/notifications', [CustomerPortalController::class, 'saveNotificationPreferences'])->name('customer.preferences.notifications');
        // What a carton will cost to land, before anything is bought. The
        // numbers come from the company's published rates; nothing here is
        // stored, so the page is a calculator and the print view a quotation.
        Route::get('/estimates', [CustomerPortalController::class, 'estimates'])->name('customer.estimates.index');
        Route::post('/notifications/read', [CustomerPortalController::class, 'markNotificationsRead'])->name('customer.notifications.read');
        Route::post('/bills/{consolidation}/pay', [ImporterPaymentController::class, 'initialize'])->middleware('throttle:5,1')->name('customer.bills.pay');

        // The importer's own paperwork: the bill, a payment receipt, and a
        // running statement they can print or download as a file. Each route
        // re-checks that the record belongs to the customer this session signed
        // in as — the portal knows people by phone, so there is no user to hang
        // a company scope on.
        Route::get('/documents/bill/{consolidation}', [ImporterDocumentController::class, 'bill'])->name('customer.documents.bill');
        Route::get('/documents/pod/{consolidation}', [ImporterDocumentController::class, 'pod'])->name('customer.documents.pod');
        Route::get('/documents/delivery-note/{consolidation}', [ImporterDocumentController::class, 'deliveryNote'])->name('customer.documents.delivery-note');
        Route::get('/documents/waybill/{consolidation}', [ImporterDocumentController::class, 'waybill'])->name('customer.documents.waybill');
        Route::get('/documents/bill/{consolidation}.pdf', [ImporterDocumentController::class, 'billPdf'])->name('customer.documents.bill.pdf');
        Route::get('/documents/pod/{consolidation}.pdf', [ImporterDocumentController::class, 'podPdf'])->name('customer.documents.pod.pdf');
        Route::get('/documents/delivery-note/{consolidation}.pdf', [ImporterDocumentController::class, 'deliveryNotePdf'])->name('customer.documents.delivery-note.pdf');
        Route::get('/documents/waybill/{consolidation}.pdf', [ImporterDocumentController::class, 'waybillPdf'])->name('customer.documents.waybill.pdf');
        Route::get('/documents/receipt/{payment}', [ImporterDocumentController::class, 'receipt'])->name('customer.documents.receipt');
        Route::get('/documents/statement.csv', [ImporterDocumentController::class, 'statementCsv'])->name('customer.documents.statement.csv');
        Route::get('/documents/statement', [ImporterDocumentController::class, 'statement'])->name('customer.documents.statement');
        // The same records, with a period of the importer's own choosing
        // (?from=&?to= on every one of them), so an importer keeps their own
        // books without asking the office for a piece of paper.
        Route::get('/documents/receipts.csv', [ImporterDocumentController::class, 'receiptsCsv'])->name('customer.documents.receipts.csv');
        Route::get('/documents/receipts', [ImporterDocumentController::class, 'receipts'])->name('customer.documents.receipts');
        Route::get('/documents/supplier-card', [ImporterDocumentController::class, 'supplierCard'])->name('customer.documents.supplier-card');
        Route::get('/documents/estimate', [ImporterDocumentController::class, 'estimate'])->name('customer.documents.estimate');
        Route::get('/documents', [ImporterDocumentController::class, 'index'])->name('customer.documents.index');
        Route::post('/chat', [CustomerPortalController::class, 'chat'])->middleware('throttle:20,1')->name('customer.chat');
        Route::post('/logout', [CustomerPortalController::class, 'logout'])->name('customer.logout');
    });

    Route::middleware(['auth', 'verified'])->post('/support/exit-customer', [SupportAccessController::class, 'exitCustomer'])->name('support.exit-customer');
    Route::middleware(['auth', 'verified'])->post('/support/exit-customer-to-staff', [SupportAccessController::class, 'exitCustomerToStaff'])->name('support.exit-customer-to-staff');

    // Everything else is the public website's, and the website lives on the
    // service address (owner, 26 September 2026: "Customer portal on track and
    // public on spanhaul"). A link to /pricing, /faq or /about that was written
    // when the site lived here still works — it is one permanent redirect — and
    // a path nobody serves stays a plain 404 rather than being invented.
    // Registered last: every real customer route above answers first.
    Route::get('/{path?}', [PortalRedirectController::class, 'customerHost'])
        ->where('path', '.*')->name('customer.public-forward');
});

// The platform owner has a dedicated control-panel host.
Route::domain($ownerDomain)->group(function () {
    Route::get('/health', SystemHealthController::class)->name('owner.health');
    Route::middleware('guest')->get('/login', [AuthenticatedSessionController::class, 'create'])->middleware('cache.headers:no_store')->name('owner.login');
    Route::get('/', [PortalRedirectController::class, 'ownerHome']);

    Route::middleware(['auth', 'verified', 'platform.owner'])->group(function () {
        Route::get('/dashboard', OwnerDashboardController::class)->name('owner.dashboard');
        Route::get('/companies', [OwnerCompanyController::class, 'index'])->name('owner.companies.index');
        Route::post('/companies', [OwnerCompanyController::class, 'store'])->name('owner.companies.store');
        Route::get('/companies/{company}', [OwnerCompanyController::class, 'show'])->name('owner.companies.show');
        Route::get('/companies/{company}/edit', [OwnerCompanyController::class, 'edit'])->name('owner.companies.edit');
        Route::put('/companies/{company}', [OwnerCompanyController::class, 'update'])->name('owner.companies.update');
        Route::post('/companies/{company}/toggle', [OwnerCompanyController::class, 'toggle'])->name('owner.companies.toggle');
        // Deletion from the control panel. Each one requires the name typed back,
        // checked on the server, and each is written to the platform audit trail.
        Route::post('/companies/{company}/delete', [OwnerPurgeController::class, 'deleteCompany'])->name('owner.companies.delete');
        Route::post('/customers/{customer}/delete', [OwnerPurgeController::class, 'deleteCustomer'])->name('owner.customers.delete');
        Route::post('/packages/{package}/delete', [OwnerPurgeController::class, 'deletePackage'])->name('owner.packages.delete');
        Route::post('/companies/{company}/staff', [OwnerStaffController::class, 'store'])->name('owner.staff.store');
        Route::post('/staff/{user}/toggle', [OwnerStaffController::class, 'toggle'])->name('owner.staff.toggle');
        Route::post('/staff/{user}/reset-password', [OwnerStaffController::class, 'resetPassword'])->name('owner.staff.reset');
        Route::post('/staff/{user}/preview', [SupportAccessController::class, 'staff'])->name('owner.staff.preview');
        Route::post('/customers/{customer}/preview', [SupportAccessController::class, 'customer'])->name('owner.customers.preview');
        Route::get('/staff', OwnerAllStaffController::class)->name('owner.staff.index');
        Route::get('/shipments', OwnerShipmentsController::class)->name('owner.shipments.index');
        Route::get('/reports', [OwnerReportsController::class, 'index'])->name('owner.reports.index');
        Route::get('/sales-enquiries', [OwnerSalesEnquiryController::class, 'index'])->name('owner.sales-enquiries.index');
        Route::put('/sales-enquiries/{salesEnquiry}', [OwnerSalesEnquiryController::class, 'update'])->name('owner.sales-enquiries.update');
        Route::get('/search', OwnerSearchController::class)->name('owner.search');
        Route::get('/notifications', [OwnerNotificationsController::class, 'index'])->name('owner.notifications.index');
        Route::post('/notifications/retry', [OwnerNotificationsController::class, 'retry'])->name('owner.notifications.retry');
        Route::post('/notifications/{notification}/retry', [OwnerNotificationsController::class, 'retryOne'])->name('owner.notifications.retry-one');
        Route::get('/activity', [OwnerActivityController::class, 'index'])->name('owner.activity.index');
        Route::get('/activity/export', [OwnerActivityController::class, 'export'])->name('owner.activity.export');
        Route::get('/reports/export/volume', [OwnerReportsController::class, 'exportVolume'])->name('owner.reports.export.volume');
        Route::get('/reports/export/revenue', [OwnerReportsController::class, 'exportRevenue'])->name('owner.reports.export.revenue');
        Route::get('/monitoring', [OwnerMonitoringController::class, 'index'])->name('owner.monitoring.index');
        Route::put('/monitoring', [OwnerMonitoringController::class, 'update'])->name('owner.monitoring.update');
        Route::post('/monitoring/run', [OwnerMonitoringController::class, 'run'])->name('owner.monitoring.run');
        Route::post('/monitoring/device-test', [OwnerMonitoringController::class, 'recordDeviceTest'])->name('owner.monitoring.device-test');
        Route::get('/companies/{company}/billing', [OwnerBillingController::class, 'show'])->name('owner.billing.show');
        Route::post('/companies/{company}/billing/subscription', [OwnerBillingController::class, 'saveSubscription'])->name('owner.billing.subscription');
        Route::post('/companies/{company}/billing/payments', [OwnerBillingController::class, 'storePayment'])->name('owner.billing.payments.store');
                Route::post('/billing/payments/{payment}/toggle', [OwnerBillingController::class, 'togglePayment'])->name('owner.billing.payments.toggle');
                Route::post('/companies/{company}/billing/close', [OwnerBillingController::class, 'closeStatement'])->name('owner.billing.close');
                Route::post('/companies/{company}/billing/topups', [OwnerBillingController::class, 'storeTopup'])->name('owner.billing.topups.store');
        Route::get('/integrations/whatsapp', [OwnerWhatsAppController::class, 'index'])->name('owner.integrations.whatsapp');
        Route::post('/integrations/whatsapp', [OwnerWhatsAppController::class, 'update'])->name('owner.integrations.whatsapp.update');
        Route::post('/integrations/whatsapp/test', [OwnerWhatsAppController::class, 'test'])->name('owner.integrations.whatsapp.test');
        Route::post('/integrations/whatsapp/launch-test', [OwnerWhatsAppController::class, 'launchTest'])->name('owner.integrations.whatsapp.launch-test');
        Route::post('/integrations/whatsapp/readiness', [OwnerWhatsAppController::class, 'saveReadiness'])->name('owner.integrations.whatsapp.readiness');
        Route::post('/integrations/whatsapp/activate', [OwnerWhatsAppController::class, 'activate'])->name('owner.integrations.whatsapp.activate');
        Route::post('/integrations/whatsapp/pause', [OwnerWhatsAppController::class, 'pause'])->name('owner.integrations.whatsapp.pause');
        // Customer integration (slice 5): per-company webhook endpoint
        // registration, signed test events, and event replay. The dispatcher
        // (slice 4) does the actual delivery.
        Route::get('/companies/{company}/integrations', [OwnerCompanyIntegrationController::class, 'show'])->name('owner.company.integrations');
        Route::put('/companies/{company}/integrations/endpoint', [OwnerCompanyIntegrationController::class, 'updateEndpoint'])->name('owner.company.integrations.endpoint');
        Route::post('/companies/{company}/integrations/test', [OwnerCompanyIntegrationController::class, 'test'])->name('owner.company.integrations.test');
        Route::post('/companies/{company}/integrations/events/{event}/replay', [OwnerCompanyIntegrationController::class, 'replayEvent'])->name('owner.company.integrations.replay');
        Route::post('/companies/{company}/integrations/credentials', [OwnerCompanyIntegrationController::class, 'storeCredential'])->name('owner.company.integrations.credential.store');
        Route::post('/companies/{company}/integrations/credentials/{credential}/revoke', [OwnerCompanyIntegrationController::class, 'revokeCredential'])->name('owner.company.integrations.credential.revoke');
    });
});

// Every shipping-company employee signs in on the staff subdomain. Role
// middleware decides whether they see administration, China or Ghana tools.
Route::domain($staffDomain)->group(function () {
    Route::get('/health', SystemHealthController::class)->name('staff.health');
    Route::middleware('guest')->get('/login', [AuthenticatedSessionController::class, 'create'])->middleware('cache.headers:no_store')->name('staff.login');
    // A company's own sign-in page: the same form, with that company's branding.
    // Installing the app is offered only from here (see docs/login-redesign-brief).
    Route::middleware('guest')->get('/{company:slug}/login', [AuthenticatedSessionController::class, 'companyLogin'])->where('company', '[a-z0-9]+(-[a-z0-9]+)*')->middleware('cache.headers:no_store')->name('staff.company.login');
    Route::get('/{company:slug}/manifest.webmanifest', [App\Http\Controllers\PwaController::class, 'companyManifest'])->where('company', '[a-z0-9]+(-[a-z0-9]+)*')->name('staff.company.manifest');
    Route::get('/', [PortalRedirectController::class, 'staffHome']);

    // 'agent.scope' lets a clearing agent reach the customs worklist and
    // nothing else — see ConfineClearingAgent. It does nothing for staff.
    Route::middleware(['auth', 'verified', 'agent.scope'])->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::post('/support/return-owner', [SupportAccessController::class, 'returnToOwner'])->name('support.return-owner');

        Route::middleware('company.staff')->group(function () {
            // The Ghana team's customs worklist, and the staff inbox. Both are
            // for every role: whoever is standing at the port records the stage,
            // and everyone in the company is told about it.
            Route::middleware('staff.can:customs')->group(function () {
                Route::get('/clearance', [ClearanceController::class, 'index'])->name('clearance.index');
                Route::post('/clearance', [ClearanceController::class, 'store'])->name('clearance.store');
                Route::post('/clearance/{clearance}/stage', [ClearanceController::class, 'advance'])->name('clearance.advance');
            });
            // Handing a consignment to a clearing agent is the company's act,
            // not the agent's: an agent who could assign themselves work could
            // read any consignment in the company.
            Route::post('/clearance/{clearance}/agent', [ClearanceController::class, 'assign'])
                ->middleware(['staff.role:company_admin,ghana_operations', 'staff.can:customs'])
                ->name('clearance.assign');
            Route::get('/alerts', [StaffAlertController::class, 'index'])->name('staff.alerts.index');
            Route::post('/alerts/read', [StaffAlertController::class, 'markAllRead'])->name('staff.alerts.read');

            // Importers' problem reports, answered here. The report itself was
            // write-only before this: it arrived and nothing could answer it.
            Route::middleware('staff.can:customers')->group(function () {
                Route::get('/problems', [StaffProblemReportController::class, 'index'])->name('staff.problems.index');
                Route::post('/problems/{report}/reply', [StaffProblemReportController::class, 'reply'])->name('staff.problems.reply');
                Route::post('/problems/{report}/close', [StaffProblemReportController::class, 'close'])->name('staff.problems.close');
                Route::post('/problems/{report}/reopen', [StaffProblemReportController::class, 'reopen'])->name('staff.problems.reopen');
            });

            Route::get('/packages', [PackageController::class, 'index'])->middleware('staff.can:cargo')->name('packages.index');
            // Keep this static route above /packages/{package}, otherwise
            // Laravel would try to model-bind the word "export" as a package.
            Route::get('/packages/export', [PackageController::class, 'export'])->middleware('staff.can:cargo')->name('packages.export');
            // Expected packages are registered by importers only. Staff
            // receive cargo against those registrations; they never create
            // them and there is no supplier field anywhere in the flow.
            Route::middleware('staff.role:company_admin')->group(function () {
                Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
                Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
                Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
                Route::post('/notifications/{notification}/retry', [NotificationController::class, 'retry'])->name('notifications.retry');

                // A shipping company runs its own importers and its own
                // contact details, without TechEngy touching the database.
                Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
                Route::post('/customers/{customer}/toggle', [CustomerController::class, 'toggle'])->name('customers.toggle');
                Route::post('/customers/{customer}/pin', [CustomerController::class, 'resetPin'])->name('customers.pin.reset');
                Route::post('/customers/{customer}/preview', [SupportAccessController::class, 'customerAsStaff'])->name('customers.preview');
                Route::get('/usage-billing', [UsageBillingController::class, 'index'])->name('usage.index');
                // The company's own books: volume, money in, money outstanding
                // and how long it has been outstanding.
                Route::get('/reports', [CompanyReportController::class, 'index'])->name('reports.index');
                Route::get('/reports/export', [CompanyReportController::class, 'export'])->name('reports.export');
                Route::get('/company-settings', [CompanySettingsController::class, 'edit'])->name('company.settings.edit');
                Route::put('/company-settings', [CompanySettingsController::class, 'update'])->name('company.settings.update');
                Route::post('/company-settings/invites', [CompanySettingsController::class, 'storeInvite'])->name('company.invites.store');
                Route::post('/company-settings/paystack', [CompanyPaystackController::class, 'connect'])->name('company.paystack.connect');
                Route::post('/company-settings/warehouses', [CompanySettingsController::class, 'storeWarehouse'])->name('company.warehouses.store');
                Route::post('/company-settings/warehouses/{warehouse}', [CompanySettingsController::class, 'toggleWarehouse'])->name('company.warehouses.toggle');
                Route::patch('/company-settings/warehouses/{warehouse}', [CompanySettingsController::class, 'updateWarehouse'])->name('company.warehouses.update');

                // A company manages its own team: create staff with their own
                // logins, assign roles, suspend or reactivate them.
                Route::get('/team', [TeamController::class, 'index'])->name('team.index');
                Route::post('/team', [TeamController::class, 'store'])->name('team.store');
                // The area switches on the Team screen: turn one capability off
                // (or back on) for one role in this company.
                Route::post('/team/permissions', [TeamController::class, 'updatePermission'])->name('team.permissions');
                Route::put('/team/{user}', [TeamController::class, 'update'])->name('team.update');
                Route::post('/team/{user}/toggle', [TeamController::class, 'toggle'])->name('team.toggle');
                Route::post('/team/{user}/reset-password', [TeamController::class, 'resetPassword'])->name('team.reset');
            });
            Route::get('/packages/{package}', [PackageController::class, 'show'])->middleware('staff.can:cargo')->name('packages.show');
            // A collection names the person who took the goods — the POD prints
            // it, so it is recorded at the moment of handover, not afterwards.
            Route::post('/packages/{package}/collect', [PackageController::class, 'collect'])
                ->middleware(['staff.role:company_admin,ghana_operations', 'staff.can:cargo'])
                ->name('packages.collect');
            // Decide, photo by photo, whether the importer may see it.
            Route::patch('/packages/{package}/attachments/{attachment}', [PackageController::class, 'updateAttachmentVisibility'])
                ->middleware(['staff.role:company_admin,china_warehouse,ghana_operations', 'staff.can:cargo'])
                ->name('packages.attachments.visibility');

            // Printable paperwork. Server-rendered print views, so a document
            // never depends on the front-end bundle and prints identically on
            // an office printer and a warehouse phone.
            Route::get('/packages/{package}/label', [DocumentController::class, 'label'])
                ->middleware(['staff.role:company_admin,china_warehouse', 'staff.can:cargo'])
                ->name('documents.label');

            // Carton labels for the packages ticked on the list (one sheet).
            Route::get('/package-labels', [DocumentController::class, 'packageLabels'])
                ->middleware(['staff.role:company_admin,china_warehouse', 'staff.can:cargo'])
                ->name('documents.packages-labels');

            // Consolidations: several of one importer's packages grouped and
            // charged as a single CBM unit. Visible to every staff role.
            Route::middleware('staff.can:cargo')->group(function () {
                Route::get('/consolidations', [ConsolidationController::class, 'index'])->name('consolidations.index');
                Route::get('/consolidations/ai-suggest', [ConsolidationController::class, 'aiSuggest'])->name('consolidations.ai-suggest');
                // The shipments a group could go on whole, for the pickers that open
                // over a list (the Bills page) instead of on the group's own page.
                Route::get('/consolidations/{consolidation}/shipments', [ConsolidationController::class, 'shipmentOptions'])->name('consolidations.shipments');
                Route::get('/consolidations/{consolidation}', [ConsolidationController::class, 'show'])->name('consolidations.show');
            });
            Route::middleware(['staff.role:company_admin,china_warehouse,ghana_operations', 'staff.can:cargo'])
                ->put('/consolidations/{consolidation}', [ConsolidationController::class, 'update'])
                ->name('consolidations.update');
            Route::middleware('staff.role:company_admin,ghana_operations')->group(function () {
                // Cargo details recorded on arrival in Ghana, for the companies
                // that weigh and measure there instead of in China. The goods
                // side of the desk: tightening 'cargo' turns it off with the
                // rest of the cargo screens.
                Route::middleware('staff.can:cargo')->group(function () {
                    Route::get('/cargo-details', [CargoDetailController::class, 'index'])->name('packages.details');
                    Route::post('/cargo-details/{package}', [CargoDetailController::class, 'store'])->name('packages.details.store');
                    Route::post('/cargo-details/{package}/photo', [CargoDetailController::class, 'storePhoto'])->name('packages.details.photo');

                    Route::get('/consolidations/{consolidation}/pod', [DocumentController::class, 'pod'])->name('documents.pod');
                    Route::get('/consolidations/{consolidation}/delivery-note', [DocumentController::class, 'deliveryNote'])->name('documents.delivery-note');
                    Route::get('/consolidations/{consolidation}/waybill', [DocumentController::class, 'waybill'])->name('documents.waybill');

                    /* The PDF half of the same paperwork. A file the office can
                       send on WhatsApp instead of asking somebody to come and read
                       a screen. Same presenters as the print views. */
                    Route::get('/documents/pod/{consolidation}.pdf', [DocumentController::class, 'podPdf'])->name('documents.pod.pdf');
                    Route::get('/documents/delivery-note/{consolidation}.pdf', [DocumentController::class, 'deliveryNotePdf'])->name('documents.delivery-note.pdf');
                    Route::get('/documents/waybill/{consolidation}.pdf', [DocumentController::class, 'waybillPdf'])->name('documents.waybill.pdf');
                });

                // The money side of the same desk: tightening 'billing' turns
                // the bills and receipts off without stopping the gate.
                Route::middleware('staff.can:billing')->group(function () {
                    Route::get('/consolidations/{consolidation}/bill', [DocumentController::class, 'bill'])->name('documents.bill');
                    Route::get('/payments/{payment}/receipt', [DocumentController::class, 'receipt'])->name('documents.receipt');
                    Route::get('/documents/bill/{consolidation}.pdf', [DocumentController::class, 'billPdf'])->name('documents.bill.pdf');
                    Route::get('/documents/receipt/{payment}.pdf', [DocumentController::class, 'receiptPdf'])->name('documents.receipt.pdf');
                    Route::post('/consolidations/{consolidation}/send-bill', [ImporterBillingController::class, 'send'])->name('consolidations.bill.send');
                    Route::post('/consolidations/{consolidation}/remind-payment', [ImporterBillingController::class, 'remind'])->name('consolidations.bill.remind');
                });
            });

            Route::middleware(['staff.role:company_admin,china_warehouse', 'staff.can:cargo'])->group(function () {
                Route::post('/consolidations', [ConsolidationController::class, 'store'])->name('consolidations.store');
                Route::post('/consolidations/{consolidation}/recompute', [ConsolidationController::class, 'recompute'])->name('consolidations.recompute');
                Route::post('/consolidations/{consolidation}/confirm', [ConsolidationController::class, 'confirm'])->name('consolidations.confirm');
                Route::get('/consolidations/{consolidation}/labels', [DocumentController::class, 'labels'])->name('documents.labels');
                Route::get('/documents/labels/{consolidation}.pdf', [DocumentController::class, 'labelsPdf'])->name('documents.labels.pdf');
                Route::get('/documents/label/{package}.pdf', [DocumentController::class, 'labelPdf'])->name('documents.label.pdf');
                Route::post('/consolidations/{consolidation}/packages/{package}/remove', [ConsolidationController::class, 'removePackage'])->name('consolidations.packages.remove');
                Route::post('/consolidations/{consolidation}/delete', [ConsolidationController::class, 'destroy'])->name('consolidations.destroy');

                Route::get('/receive', [WarehouseReceiveController::class, 'index'])->name('receive.index');
                Route::post('/receive/unidentified', [WarehouseReceiveController::class, 'unidentified'])->name('receive.unidentified');
                // The offline receiving queue: a phone that captured cartons with
                // no signal posts the batch here when the signal returns. Above
                // /receive/{package} for the same reason the others are.
                Route::post('/receive/offline', [OfflineReceiveController::class, 'store'])->name('receive.offline');
                // AI preview must stay above /receive/{package} or "ai-parse" is read as an id.
                Route::post('/receive/ai-parse', [WarehouseReceiveController::class, 'aiParse'])->name('receive.ai-parse');
                // The page reader: a photograph of a packing list, rendered as
                // rows. Above /receive/{package} for the same reason ai-parse is.
                Route::post('/receive/note-parse', [WarehouseReceiveController::class, 'noteParse'])->name('receive.note-parse');
                Route::post('/receive/mark-ocr', [WarehouseReceiveController::class, 'markOcr'])->name('receive.mark-ocr');
                Route::post('/receive/tracking-ocr', [WarehouseReceiveController::class, 'trackingOcr'])->name('receive.tracking-ocr');
                Route::post('/receive/{package}/label-photo', [WarehouseReceiveController::class, 'attachLabelPhoto'])->name('receive.label-photo');
                // Must stay above /receive/{package} or "bulk" is read as an id.
                Route::post('/receive/bulk', [WarehouseReceiveController::class, 'bulk'])->name('receive.bulk');
                Route::post('/receive/{package}', [WarehouseReceiveController::class, 'receive'])->name('receive.store');
                Route::post('/receive/{package}/correct-receive', [WarehouseReceiveController::class, 'correctAndReceive'])->name('receive.correct-receive');
                Route::put('/packages/{package}', [PackageController::class, 'update'])->name('packages.update');
                Route::post('/packages/{package}/assign', [PackageController::class, 'assign'])->name('packages.assign');
                Route::post('/packages/bulk', [PackageController::class, 'bulkAction'])->name('packages.bulk');
                Route::post('/shipments', [ShipmentBatchController::class, 'store'])->name('batches.store');
                Route::post('/shipments/from-selection', [ShipmentBatchController::class, 'storeFromSelection'])->name('batches.storeFrom');
                // A whole consolidated group onto this shipment, or one carton /
                // one group back off it. Same rule for every door: received and
                // verified in China, matching air/sea, not already shipped.
                Route::post('/shipments/{shipmentBatch}/groups/{consolidation}', [ShipmentBatchController::class, 'attachConsolidation'])->name('batches.groups.attach');
                Route::delete('/shipments/{shipmentBatch}/groups/{consolidation}', [ShipmentBatchController::class, 'detachConsolidation'])->name('batches.groups.detach');
                Route::delete('/shipments/{shipmentBatch}/packages/{package}', [ShipmentBatchController::class, 'detachPackage'])->name('batches.packages.detach');
                Route::post('/shipments/{shipmentBatch}/packages/detach', [ShipmentBatchController::class, 'detachPackages'])->name('batches.packages.detachMany');
                Route::post('/consolidations/{consolidation}/shipment', [ConsolidationController::class, 'attachToBatch'])->name('consolidations.shipment.attach');
                Route::post('/shipments/{shipmentBatch}/attach', [ShipmentBatchController::class, 'attach'])->name('batches.attach');
                // The picker on the Shipments page asks this as the desk types,
                // so a package already added elsewhere cannot be offered twice.
                Route::get('/shipments/{shipmentBatch}/candidates', [ShipmentBatchController::class, 'candidates'])->name('batches.candidates');
                Route::put('/shipments/{shipmentBatch}', [ShipmentBatchController::class, 'update'])->name('batches.update');
                Route::delete('/shipments/{shipmentBatch}', [ShipmentBatchController::class, 'destroy'])->name('batches.destroy');
                Route::delete('/loading-schedules/{loadingSchedule}', [LoadingScheduleController::class, 'destroy'])->name('schedules.destroy');
                Route::post('/loading-schedules', [LoadingScheduleController::class, 'store'])->name('schedules.store');
                Route::put('/loading-schedules/{loadingSchedule}', [LoadingScheduleController::class, 'update'])->name('schedules.update');
                Route::post('/loading-schedules/{loadingSchedule}/publish', [LoadingScheduleController::class, 'publish'])->name('schedules.publish');
                Route::post('/loading-schedules/{loadingSchedule}/cancel', [LoadingScheduleController::class, 'cancel'])->name('schedules.cancel');
            });

            Route::middleware('staff.can:cargo')->group(function () {
                Route::get('/loading-schedules', [LoadingScheduleController::class, 'index'])->name('schedules.index');
                Route::get('/shipments', [ShipmentBatchController::class, 'index'])->name('batches.index');
                // Opening a shipment: its cargo, importer by importer. Read-only, so
                // every role that can see the shipments list can open one.
                Route::get('/shipments/{shipmentBatch}', [ShipmentBatchController::class, 'show'])->name('batches.show');
                Route::get('/shipments/{shipmentBatch}/manifest', [DocumentController::class, 'manifest'])->name('documents.manifest');
                Route::get('/documents/manifest/{shipmentBatch}.pdf', [DocumentController::class, 'manifestPdf'])->name('documents.manifest.pdf');
                Route::post('/shipments/{shipmentBatch}/advance', [ShipmentBatchController::class, 'advance'])->name('batches.advance');
                Route::post('/shipments/{shipmentBatch}/set-status', [ShipmentBatchController::class, 'setStatus'])->name('batches.setStatus');
            });
            Route::get('/guide', fn () => Inertia::render('Staff/Guide'))->name('staff.guide');
        });
    });
});

// Keep Meta's verified callback on the existing cargo host and redirect all
// human visitors from that legacy host to the new customer tracking address.
// The Meta webhook is signature-verified, so it is safe on any host. Meta still
// points at cargo...; once you re-verify on spanhaul..., both keep working.
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('webhooks.whatsapp.receive');

// ── The public website ───────────────────────────────────────────────────────
// Owner, 26 September 2026: "Customer portal on track and public on spanhaul."
// The marketing pages, the legal pages, the sitemap and the enquiry form live on
// the company's public address and nowhere else; the importer portal (sign-in,
// dashboard, packages, documents) lives on the tracking host and nowhere else.
// Registered inside the service-address group ABOVE its catch-all, so each of
// these answers for itself and only the paths nobody serves get forwarded.
Route::domain($legacyDomain)->group(function () {
    // The deploy poller checks every webroot by address and must not have to
    // follow a redirect to decide whether a host is healthy.
    Route::get('/health', SystemHealthController::class)->name('service.health');

    // The home page. Typing the business-card address meets the website.
    Route::get('/', fn () => Inertia::render('Welcome'))->name('marketing.home');
    Route::get('/about', fn () => Inertia::render('Welcome'))->name('marketing.about');
    Route::get('/for-shipping-companies', [MarketingController::class, 'companies'])->name('marketing.companies');
    Route::get('/pricing', [MarketingController::class, 'pricing'])->name('marketing.pricing');
    Route::get('/contact', [MarketingController::class, 'contact'])->name('marketing.contact');
    Route::post('/contact', [MarketingController::class, 'store'])->middleware('throttle:5,10')->name('marketing.contact.store');
    // Answer pages, the landed-cost sizing tool and the public cut-off
    // calendar (audit rows #13–15): server-routed, share the marketing
    // chrome, and are deliberately content-complete for search intent
    // ("how does X work", "faq", "china ghana shipping").
    // Customer integration docs — private by design: never linked from the
    // public site, and the app's default robots meta is noindex, so only
    // someone holding the URL (shared by the owner) can read it.
    Route::get('/partners/integration/{company:slug}', [MarketingController::class, 'integrationDocs'])->name('marketing.integration.docs');
    Route::get('/faq', [MarketingController::class, 'faq'])->name('marketing.faq');
    Route::get('/how-it-works', [MarketingController::class, 'howItWorks'])->name('marketing.how-it-works');
    Route::get('/calculator', [MarketingController::class, 'calculator'])->name('marketing.calculator');
    Route::get('/schedule', [MarketingController::class, 'schedule'])->name('marketing.schedule');
    // The legal pages are part of the public surface: a visitor reads them
    // before signing up, and the importer portal links to them absolutely.
    Route::get('/privacy', fn () => Inertia::render('Legal/Privacy'))->name('marketing.privacy');
    Route::get('/terms', fn () => Inertia::render('Legal/Terms'))->name('marketing.terms');
    Route::get('/sitemap.xml', function () {
        // The tracking pages are public too and are listed from their own host,
        // which is where a search engine should send a visitor looking up a
        // package (the page exists for guests; the form is the point).
        // The website's pages only. The tracking pages live on the importer address
        // and are not listed here (SEO audit F9, 11 Oct 2026). Bump this date when
        // the marketing copy changes.
        $lastmod = '2026-10-13';
        $urls = collect([
            'marketing.home', 'marketing.about', 'marketing.companies',
            'marketing.pricing', 'marketing.contact', 'marketing.privacy', 'marketing.terms',
            'marketing.faq', 'marketing.how-it-works', 'marketing.calculator', 'marketing.schedule',
        ])->map(fn (string $name) => '  <url><loc>'.e(route($name)).'</loc><lastmod>'.$lastmod.'</lastmod></url>')->implode("\n");

        return response("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n{$urls}\n</urlset>\n", 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    })->name('marketing.sitemap');

    // /owner/... has meant "the owner console" on this address since the
    // takeover, and it still does: the path after it maps onto the owner host.
    Route::get('/owner/{path?}', [PortalRedirectController::class, 'ownerLegacy'])->where('path', '.*');

    // The catch-all: a staff bookmark, an importer path or a 404 — never a
    // public page, because those are registered above.
    Route::get('/{path?}', [PortalRedirectController::class, 'serviceAddress'])
        ->where('path', '.*')->name('service.forward');
});

// (Owner links and the catch-all for this host are inside the public-website
// group above, which is declared BEFORE the internal-portal group below on
// purpose: that group holds the sign-in, password-reset and profile screens,
// answers only on the owner and staff hosts and 404s everywhere else — so if it
// were registered first, a staff bookmark to /login on this address would die
// with a 404 instead of being forwarded by the public address. That ordering
// trap has now been hit from both sides; it is written down so it is not hit a
// third time.)

// Staff sign-in, password reset and profile management belong to the two
// internal portals only. These routes sit outside the Route::domain() groups,
// so without this the customer tracking host — and any unrecognised host such
// as the apex domain — would serve a staff sign-in page. They are declared
// *before* the service address below: the staff portal and the service address
// are the same host now, so its catch-all would otherwise answer /profile,
// /csrf-token and the password-reset screens with a 404.
Route::middleware('internal.portal')->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });

    require __DIR__.'/auth.php';
});


// Old cargo address keeps forwarding people during the switch.
Route::domain($oldDomain)->group(function () {
    Route::get('/{path?}', [PortalRedirectController::class, 'customerLegacy'])->where('path', '.*');
});
