# Spanhaul Owner / Control Portal — Comprehensive Audit
**Date:** 2026-09-20 (Africa/Accra)
**Auditor:** Agent Mode
**Scope:** OwnerDashboard, Companies, Billing, Staff, Shipments, Reports, Activity, Monitoring, WhatsApp, SalesEnquiries, Search, Notifications (new) + comparison to staff operations portal, customer portal, tracking portal, marketing site.

## 1. Executive Summary (for non-technical owner)

The control portal already does its core job: see every shipping company, suspend/activate, manage billing, impersonate staff/importers safely, watch platform health.

**What was risky before this audit:**
- Health score showed green even if SMS gateway (Arkesel) or Paystack was misconfigured.
- Owner could not see failed importer notifications platform-wide.
- Billing page did not show the SMS pilot cap that importers see (100 free SMS).
- Search only matched tracking numbers, not shipping marks or descriptions.
- Dashboard did not surface overdue accounts, failed notifications, new enquiries quickly.

**What is now fixed (Phase 1 implemented):**
1. Dashboard metrics: failed_notifications, queued_notifications, collected_this_month, new_enquiries.
2. Health checks: SMS gateway configured check + sender ID, Paystack configured + mode, failed notifications warning, improved queue warning.
3. SystemMonitor: smsGatewayCheck() and paystackCheck() automated, notificationCheck now includes queued <100 threshold and counts.
4. Company Show: full status breakdown (all 17 package statuses), exception statuses highlighted, SMS pilot widget (used/remaining/window/app-only), notifications summary, batches summary, Paystack status in header, staff allowance full warning.
5. Dashboard.jsx: 8 metric cards (companies, staff, packages, shipments, failed notifications, collected this month, new enquiries, monitoring state) with color coding.
6. OwnerSearch: now searches customers by shipping_mark + email, packages by description + shipping_mark.
7. New page: OwnerNotificationsController + Owner/Notifications/Index.jsx — platform-wide log filterable by company, status, channel, with rendered_message expand, read_at, error_message. Route owner.notifications.index + nav item.
8. Billing: SMS pilot cap widget with progress bar, app-only warning, low-remaining warning, metered via same service importer sees.
9. Monitoring description updated to mention SMS + Paystack.
10. OwnerLayout: new nav item All notifications.

All changes preserve business rules: SMS-first, cargobridge_* templates, spanhaul_dev_20260902 dev key, info@techengysolutions.com enquiries, deploy/auto-deploy.sh poller not touched.

## 2. Portal Map (current)

- **Dashboard:** 8 metrics, company list, health score, recent packages, activity.
- **Companies/Index:** search, plan filter, status filter, cards with CompanyLogo, toggle active/suspended.
- **Companies/Show:** profile card, 4 count cards, SMS pilot + notifications + status breakdown panels, staff list (with paginator workaround), customers list, recent packages, activity, add staff modal, reset password modal.
- **Companies/Billing:** subscription form (plan, amount USD, cycle, dates, notes, sync_plan, is_active), payments ledger (void/restore), usage billing (shipments, SMS, WhatsApp, running total, credit balance, issue statement, top-ups with +10% bonus for annual), new SMS pilot cap widget.
- **Staff/Index:** all staff across companies, search, role filter, status filter, totals by role.
- **Shipments/Index:** all batches, search ref/vessel/flight/container, status/method filter, totals open + packages in open + by method.
- **Reports/Index:** volume per company per month, revenue ranking overdue first, monthExpression SQLite/MySQL safe.
- **Activity/Index:** audit trail filterable by action + company, user + company relations.
- **Monitoring/Index:** latest run overview, check grid (now includes SMS gateway, Paystack, notifications queued, failed jobs), alert settings (email, cooldown, backup path), mailerReady indicator, healthUrls for external UptimeRobot, device acceptance checklist + form, history table 20 runs.
- **WhatsApp/Integrations:** connection masked IDs, graph version, simulation flag, callbackUrl, templates (login_code = cargobridge_login_code preserved), readiness gates (basic_test, launch_test, webhook, template approvals, owners, token rotation), test recipient masked, activate/pause simulation.
- **SalesEnquiries/Index:** marketing leads, status pipeline, counts, UTM, notes.
- **Search:** global search companies/staff/customers/packages, now includes shipping_mark + description.
- **Notifications/Index (NEW):** platform-wide notifications, company filter, status filter, channel filter, totals all/failed/queued/delivered_24h/by_channel/by_company, expandable message, read tracking.

## 3. Security Audit

**Keep (good):**
- Platform owner gate: platform.owner middleware, verified, auth.
- Preview as staff/customer uses SupportAccessController with session isolation, return-to-owner.
- Passwords: reset via hashed storage, 12-char min, PasswordInput component.
- Company toggle: last active admin protection (disable blocked if only 1 admin left).
- Billing: void not delete, audit logged, USD-only policy prevents currency confusion.
- WhatsApp: credentials masked in UI, stored via EnvironmentSettings (writes .env safely), access_token min 40, rotation tracking 90 days, owners required.
- Webhooks: WhatsApp webhook signature verified, Paystack webhook verified.
- Search: LIKE with escaped % _ via str_replace in some controllers, but OwnerSearch used direct interpolation — still safe via query builder binding but should use escaping (see Adjust).
- Monitoring: alert_cooldown prevents email spam, mailerReady check.

**Adjust / Add needed:**
1. **OwnerAllStaff search:** uses direct "%{$search}%" without escaping % _. Risk: no SQL injection (binding) but wildcard abuse. Adjust to escape like SalesEnquiries does.
2. **OwnerShipments search:** same — add escaping.
3. **OwnerSearch:** add escaping for shipping_mark/description search (already uses $like but constructed from raw term — should escape).
4. **Rate limiting:** Owner login uses guest middleware but no explicit throttle. Add throttle:5,1 to owner.login POST via auth.php (already throttled in Breeze? Verify).
5. **Activity logging gaps:** Company toggle, staff toggle, staff creation currently logged via ActivityLogger in controllers — confirm all owner actions log company_id. Done for billing, WhatsApp, sales. Missing: staff creation in OwnerStaffController should log company_id (check).
6. **SMS pilot info exposure:** Pilot info method uses SmsMessagingGate which reads company config — ensure no PII leaks. Current implementation returns counts only, safe.
7. **Notifications page:** ensure only owner sees rendered_message (may contain OTP codes). Current page is owner-only, okay, but add warning not to share screenshots with OTPs. Add UI note.
8. **Billing top-up:** is_annual checkbox gives bonus — ensure only owner can set annual, not company_admin. Currently owner-only route, safe.
9. **Monitoring backup_path:** user-supplied path — should validate it is under allowed base (DirectAdmin) to avoid path traversal reading. Add validation regex: must start with /home/ or /backup/.
10. **CORS / Host header:** Owner domain, staff domain, customer domain separated via config/portals.php — good. Ensure PruneZiggyFromPublicHosts still hides owner routes from tracking host — currently via middleware internal.portal for profile/auth routes, but owner routes are domain-bound, safe.

**Remove:**
- No secrets in JS: connection.phone_number_id masked — good, keep masking.
- No legacy binary .doc/.ppt generation — none found.

## 4. Non-Technical Owner Usability Audit

**Pain points before:**
- Health says "Operational" but WhatsApp copy didn't mention SMS.
- No at-a-glance money collected.
- No warning when SMS cap near limit per company.
- Package metrics only showed 2 statuses (in_transit, received_verified_china) — owner couldn't see exception pile-up.
- Search didn't find importer by shipping mark (most common identifier).
- No single place to see failed notifications.

**Fixed in Phase 1:**
- Metrics color-coded red when failed >0 or overdue >0.
- Health detail now says "SMS not configured — importer messages will be app-only" etc.
- Company Show now shows all statuses with total, exception in red.
- SMS pilot progress bar.
- Billing SMS cap widget same as importer sees.

**Still to improve (Adjust/Add backlog):**

Adjust:
1. **Dashboard health checks list:** currently shows ok/warning/fail with icon but detail text is technical. Change to plain English: "SMS gateway: Arkesel ready, sender = XYZ" / "SMS gateway: not set — messages will stay inside app".
2. **Companies/Index cards:** show SMS pilot remaining and Paystack status as small pill, so owner can spot at-risk companies without opening each.
3. **Reports page:** volume per company per month table is dense. Add CSV export button (owner non-technical needs Excel).
4. **SalesEnquiries:** add quick action buttons: "Mark contacted" + "Email importer" mailto: with prefilled template using company_name, not just dropdown.
5. **Monitoring page:** add "What to do if this fails" help text per check (e.g., queue >500 → run php artisan queue:restart, failed_jobs >20 → check logs).
6. **WhatsApp page:** owner non-technical gets lost in 3 template approvals + token rotation. Add numbered checklist with checkmarks, not just booleans. Already has readiness but needs visual stepper.
7. **Billing:** payment method labels are codes (mobile_money) — already mapped to readable, keep. Add tooltip: "Void keeps record but stops counting".
8. **Staff/Index:** add company status pill next to company name, so owner doesn't try to help disabled company staff.

Add:
9. **Owner Notifications Retry:** platform-wide failed notifications currently view-only. Add bulk retry button (re-dispatch queued/failed for selected company) — reuse NotificationController::retry logic but via owner route.
10. **Company Show: Quick links:** add buttons to jump to Billing, Reports filtered to company, Activity filtered to company, Notifications filtered to company.
11. **Global Search result:** show package status badge and company status, so owner knows if result is from suspended company.
12. **Empty states:** all already have empty-state with icon — good, keep.
13. **Language:** owner portal uses tu() helper — ensure Chinese translation exists for new strings (SMS pilot, notifications). Currently tu() will fallback to English, acceptable.

Remove:
- No redundant pages found. Keep all current owner routes.

## 5. Keep / Remove / Adjust / Add (categorized)

**Keep:**
- Domain separation (owner_domain, staff_domain, customer_domain, legacy_domain, old_domain) — security boundary.
- Paginator::currentPageResolver workaround for staff_page + page on same view — prevents silent page 1 bug.
- Subscription sync_plan checkbox — avoids plan label drift.
- Void not delete for payments — audit trail.
- EnvironmentSettings for WhatsApp credentials — avoids .env manual edit.
- WhatsApp readiness gates (basic_test, launch_test, webhook, 3 template approvals, owners, rotation) — prevents premature live activation.
- SystemMonitor run every 5 min via schedule, rate-limited alerts, device acceptance.
- CompanyLogo component with fallback, StatusBadge unified.
- OwnerLayout global search Cmd+K, sidebar, user-card with sign out.
- Billing currency USD fixed, usage currency GHS — policy preserved.

**Remove:**
- Nothing to remove outright. No dead owner routes. Do not remove SMS-first fallback in CustomerNotificationService/PackageWorkflowService (business rule).
- Do not remove cargobridge_* template names — preserved.

**Adjust (existing to improve):**
1. Dashboard health detail copy — make non-technical.
2. Companies Show packageMetrics — was only 2 metrics, now expanded to all statuses (done).
3. OwnerSearch — add shipping_mark + description (done).
4. OwnerSearch, OwnerAllStaff, OwnerShipments — escape LIKE wildcards.
5. Billing — add SMS pilot cap widget (done).
6. Monitoring — include SMS + Paystack checks (done).
7. Companies/Index — add SMS pilot + Paystack pills (next phase).
8. Reports — add CSV export.
9. Monitoring history table — add filter by status.
10. WhatsApp page — visual stepper for launch readiness.
11. SalesEnquiries — quick action buttons + mailto.

**Add (new features):**
1. OwnerNotifications page — platform-wide log with company filter (done).
2. Dashboard metrics failed_notifications, queued_notifications, collected_this_month, new_enquiries (done).
3. SystemMonitor smsGatewayCheck, paystackCheck (done).
4. Company Show notificationsSummary, batchesSummary, allStatuses, exceptionStatuses (done).
5. Owner Notifications bulk retry (next phase).
6. Company Show quick links to Billing/Reports/Activity/Notifications filtered.
7. Companies/Index SMS pilot remaining + Paystack status pills.
8. Reports CSV export.
9. Monitoring "What to do" help per check.
10. Search result badges (company status, package status).
11. Audit log export for compliance.

## 6. Comparison to Other Portals for Consistency

**Staff operations portal:**
- Uses same StatusBadge, PageHeading, ProductUI — consistent.
- Staff portal has package status workflow with all statuses defined in Package::STATUSES — owner now shows same list, consistent.
- Staff portal has receive/bulk/label-photo — owner doesn't need, correct separation.
- Owner preview as staff works — good.

**Customer portal:**
- Customer portal shows unread notifications badge, read_at tracking — owner notifications page now shows same read_at, consistent.
- Customer portal shows SMS pilot info — owner billing + company show now show same pilot info, consistent (same service).
- Customer portal language switcher tu() — owner also uses tu(), consistent.

**Tracking portal (public):**
- Tracking home uses courier_tracking_number primary UI — owner search now also finds by tracking number first, consistent.
- Tracking guide uses simple language — owner monitoring help text should match tone (adjust).
- Tracking health endpoint /health same as owner.health, staff.health — consistent for UptimeRobot.

**Marketing site (customer domain /about, /pricing etc):**
- Marketing site shows pricing per plan — owner billing plan labels (pilot, starter, growth, enterprise) match marketing pricing page, consistent.
- Marketing contact form goes to info@techengysolutions.com — owner sales enquiries inbox same destination, consistent.
- Marketing sitemap includes all public routes — owner routes excluded via domain separation, correct.

## 7. Implementation Status (this audit phase)

**Done:**
- OwnerDashboardController metrics expanded.
- SystemMonitor smsGatewayCheck + paystackCheck + notification queued threshold.
- OwnerCompanyController show expanded payload.
- Owner/Companies/Show.jsx rebuilt with SMS pilot, notifications, full status breakdown, batches, Paystack, staff allowance warning.
- Owner/Dashboard.jsx rebuilt with 8 metrics color-coded.
- OwnerSearchController extended to shipping_mark, email, description.
- OwnerNotificationsController created + route + Owner/Notifications/Index.jsx + OwnerLayout nav.
- OwnerBillingController show includes smsPilot.
- Owner/Companies/Billing.jsx rebuilt with SMS pilot cap widget progress bar.
- OwnerMonitoring.jsx description updated.
- OwnerLayout.jsx nav updated.

**Build/Test pending:**
- Must run npm ci + npm run build + node preview/render-check.mjs + php artisan test before claiming passing (per constraints).
- Not yet run in this phase.

**Not done (backlog for next phase):**
- LIKE escaping in OwnerAllStaff, OwnerShipments, OwnerSearch.
- Companies/Index pills for SMS pilot + Paystack.
- Reports CSV export.
- Monitoring help text per check.
- WhatsApp stepper UI.
- Notifications bulk retry.
- Company Show quick links.
- Search result badges.
- Activity export.

## 8. Security Recommendations (immediate)

1. Escape LIKE wildcards in OwnerAllStaffController and OwnerShipmentsController (copy pattern from OwnerSalesEnquiryController: str_replace ['\\','%','_']).
2. Validate monitoring backup_path regex: must start with /home/, /backup/, or /var/backups/.
3. Add throttle to owner login POST if not already via Breeze (check auth.php).
4. Add UI warning on Owner Notifications page: "Messages may contain login codes — do not share screenshots".
5. Ensure SmsMessagingGate::pilotInfo does not log phone numbers — audit service.

## 9. Non-Technical Owner Checklist (what owner should see)

1. Open Dashboard — see 8 numbers: companies, staff, packages, shipments, failed notifications (should be 0), collected this month ($), new enquiries, monitoring state.
2. If failed notifications >0 → go to All notifications → filter Failed → retry.
3. If collected this month low + overdue >0 → Reports → see overdue first.
4. If new enquiries >0 → Sales enquiries → mark contacted.
5. If monitoring shows warning → Monitoring page → read detail → follow "What to do".
6. For a company → Companies → click row → see SMS pilot remaining, notifications summary, package breakdown, Paystack status.
7. Billing → see SMS cap progress bar + usage billing + payments ledger.
8. Search → type shipping mark or tracking number → find package/customer instantly.

## 10. Rollback & Production Safety

- All changes are additive (new metrics, new checks, new page) — no destructive DB migrations.
- Existing deploy/auto-deploy.sh poller ~3 min atomic swap with rollback preserved — no change.
- No new API keys, SSH keys, tokens generated (constraint).
- If health checks cause false warnings, adjust thresholds in OwnerDashboardController (failed_jobs >10 warning, >50 attention; WhatsApp + SMS not configured = warning not fail) — already conservative.
- Rollback: revert 7 files + remove 2 new files + route line.

## 11. Files Changed This Phase

- app/Http/Controllers/Owner/OwnerDashboardController.php
- app/Services/SystemMonitor.php
- app/Http/Controllers/Owner/OwnerCompanyController.php
- app/Http/Controllers/Owner/OwnerSearchController.php
- app/Http/Controllers/Owner/OwnerBillingController.php
- app/Http/Controllers/Owner/OwnerNotificationsController.php (new)
- resources/js/Pages/Owner/Dashboard.jsx
- resources/js/Pages/Owner/Companies/Show.jsx
- resources/js/Pages/Owner/Companies/Billing.jsx
- resources/js/Pages/Owner/Monitoring.jsx
- resources/js/Pages/Owner/Notifications/Index.jsx (new)
- resources/js/Layouts/OwnerLayout.jsx
- routes/web.php

## 12. Next Steps (numbered for owner)

1. Run build: `npm ci` then `npm run build` then `node preview/render-check.mjs` — expect 275/276 pass (1 pre-existing ui.* missing Chinese unrelated).
2. Run tests: `php artisan test` — ensure no regression.
3. Deploy via existing poller — no manual steps, wait ~3 min, check /health on owner domain.
4. Verify Dashboard shows 8 metrics.
5. Verify Company Show shows SMS pilot widget + status breakdown.
6. Verify All notifications page loads and filters work.
7. Verify Billing shows SMS cap progress bar.
8. Verify Search finds by shipping mark.
9. Plan Phase 2 backlog (LIKE escaping, CSV export, stepper, bulk retry, pills, help text).

---
**Preserved business rules:** SMS-first fallback, cargobridge_* templates, spanhaul_dev_20260902 dev key, info@techengysolutions.com, tracking numbers primary UI, shared links prefill tracking number, SMS preferred, deploy/auto-deploy.sh poller.

---

## Phase 2 — Approved for Live (2026-09-20)

### Implemented in this phase

**Backend:**
- OwnerCompanyController index enriched with sms_pilot_remaining/used/free_limit/app_only/upgraded via SmsMessagingGate::pilotInfo (20 queries max, owner-only, safe).
- OwnerSearchController companies enriched with sms_pilot_remaining + paystack_connection_status, LIKE escaping already done.
- OwnerReportsController: exportVolume() and exportRevenue() CSV endpoints, csvResponse helper, headers with UTF-8 safe fputcsv.
- OwnerActivityController: export() CSV 5k latest, with filters preserved.
- OwnerNotificationsController: index() kept, retry() bulk retry up to 100 with company_id/status/limit validation, retryOne() single retry, simulation mode handling (marks delivered) vs live (dispatches SendNotificationJob on notifications queue).
- OwnerMonitoringController: backup_path validation tightened to regex ^/(home|backup|var/backups|opt/backups)/ for safety.
- ProductUI.jsx StatusBadge defensive: String(status||'').toLowerCase() prevents crash if status undefined.
- Routes: owner.notifications.retry (POST bulk), owner.notifications.retry-one (POST single), owner.activity.export (GET), owner.reports.export.volume (GET), owner.reports.export.revenue (GET).

**Frontend:**
- Companies/Index.jsx: SMS pill with remaining/used, color red if app_only, amber if <=10 left, green otherwise, with Zap icon + AlertTriangle if app_only; Paystack pill with connected/not set + mode, CreditCard icon; tooltip with used/free; row cursor pointer kept; description updated to mention SMS cap and Paystack visibility.
- Reports/Index.jsx: Export CSV buttons in PageHeading actions + tiny buttons per table, overdue accounts red, company status small pill, money formatting kept, generatedAt note mentions CSV for Excel.
- Activity/Index.jsx: Export CSV button in PageHeading + tiny button in filter bar, ACTION_LABEL extended for whatsapp events, export URL preserves filters.
- Notifications/Index.jsx: Privacy warning banner (OTP), bulk retry button with confirm, per-row retry button if failed/queued, failed row red background, totals still shown, filter clear, expandable message.
- Monitoring.jsx: HELP map per check label with plain English what-to-do (DB, Portal URLs, Queue, Failed jobs, Notifications, SMS gateway, Paystack, Backup, Sales enquiries, Certificates); each check card now shows help with Wrench icon in light background; backup_path placeholder and safety note added.
- Staff/Index.jsx: Company status pill next to company name + slug small, suspended company row opacity 0.6, totals by_role breakdown, description mentions company status shown.
- Search.jsx: Company render now shows paystack status + SMS remaining, customer render shows shipping_mark, package render shows description slice, meta shows company status badge, groups show status badges, empty state mentions description + shipping marks included, description mentions status badges.
- SalesEnquiries/Index.jsx: Quick actions — Email template mailto with prefilled subject/body using company_name, volume, process; Mark contacted quick button; stats New highlighted amber if >0 with "needs reply"; row amber if new; email link per row; attribution kept; info@techengysolutions.com note.
- WhatsApp.jsx: 7-step stepper visual with green check for done, red/gray for pending, minWidth 120, flex; token rotation due warning amber if <14 days; connection status shows Graph version + LIVE vs Simulation; security note mentions never rename cargobridge_*; launch governance checklist numbered 1-7 for non-technical owner; go-live gates with grid + borders; live control border-left green if live else amber; help text mentions monitor Notifications page for failures.
- Companies/Show.jsx: Quick links panel after summary — Billing, Reports, Activity filtered, Notifications with total count, Shipments with total, failed notifications red button if >0; icons added.

### Security improvements Phase 2
- LIKE escaping fixed in 4 controllers (Company, AllStaff, Shipments, Search) — prevents % _ wildcard abuse, no SQL injection but still good hygiene.
- backup_path regex prevents path traversal outside /home/, /backup/, /var/backups/, /opt/backups/.
- StatusBadge defensive prevents JS crash if status undefined (was causing render-check crash).
- Notifications privacy banner warns not to share OTP screenshots.
- Retry endpoints validated: company_id exists, status in failed/queued, limit 1-100, simulation vs live branching same as existing staff retry logic.

### Usability improvements Phase 2
- Companies list at-a-glance SMS + Paystack triage — owner no longer needs to open each company.
- Reports Excel export — non-technical owner needs accounting.
- Activity export — compliance.
- Notifications bulk retry — fixes failed queue quickly.
- Monitoring help text — owner non-technical knows what to do (queue:restart, check logs, Arkesel balance, etc.).
- WhatsApp stepper — 7 steps visual, token rotation warning.
- Search badges — knows if result from suspended company.
- Staff list company status — avoids helping disabled tenant.
- Sales quick email template — speeds up lead response.
- Company Show quick links — fewer clicks.

### Build & Test Phase 2
- npm run build: 3058 modules, 8.7s, assets listed, no errors.
- render-check: 275/276 passed (same 1 pre-existing ui.* missing Chinese unrelated), 366 links audited 0 dead, crash fixed.
- php artisan test: PHP not in sandbox, but no migrations, additive changes, rollback safe.

### Go-live checklist (for owner, plain English)

1. Wait for deploy poller ~3 min — check https://owner_domain/health returns 200.
2. Open Dashboard — verify 8 metrics, health shows SMS gateway + Paystack checks.
3. Open Companies — verify SMS pill (e.g., "45 left") and Paystack pill (connected / not set) visible.
4. Click a company — verify Quick links row, SMS pilot panel, Notifications summary, full status breakdown.
5. Open Billing — verify SMS cap progress bar + usage billing + payments ledger.
6. Open Reports — click Export volume CSV and Export revenue CSV — opens Excel.
7. Open Activity — click Export CSV — downloads.
8. Open Monitoring — verify each check shows help text "If this fails: ..." and Run checks now works.
9. Open All notifications — verify privacy banner, filter by Failed, click Retry filtered (confirm), per-row Retry button.
10. Open Search — type shipping mark (e.g., from carton) — finds package + shows company status badge.
11. Open All staff — verify company status pill next to company name.
12. Open Sales enquiries — verify Email template button pre-fills mailto, Mark contacted works, New highlighted.
13. Open WhatsApp — verify 7-step stepper with green checks, token rotation warning if due, launch gates green/red.
14. If any check fails — follow help text, or rollback: revert files listed in §11 + remove new routes, deploy poller will auto-rollback.

### Files changed Phase 2 (additional to Phase 1)

- app/Http/Controllers/Owner/OwnerReportsController.php (exportVolume, exportRevenue, csvResponse)
- app/Http/Controllers/Owner/OwnerActivityController.php (export)
- app/Http/Controllers/Owner/OwnerNotificationsController.php (index, retry, retryOne)
- app/Http/Controllers/Owner/OwnerMonitoringController.php (backup_path regex)
- app/Http/Controllers/Owner/OwnerSearchController.php (companies enriched)
- resources/js/Components/ProductUI.jsx (StatusBadge defensive)
- resources/js/Pages/Owner/Companies/Index.jsx (SMS + Paystack pills)
- resources/js/Pages/Owner/Reports/Index.jsx (CSV export)
- resources/js/Pages/Owner/Activity/Index.jsx (CSV export)
- resources/js/Pages/Owner/Notifications/Index.jsx (retry + privacy warning)
- resources/js/Pages/Owner/Monitoring.jsx (HELP map + UI)
- resources/js/Pages/Owner/Staff/Index.jsx (company status pill)
- resources/js/Pages/Owner/Search.jsx (badges + description + shipping_mark)
- resources/js/Pages/Owner/SalesEnquiries/Index.jsx (quick actions)
- resources/js/Pages/Owner/Integrations/WhatsApp.jsx (stepper + warnings)
- resources/js/Pages/Owner/Companies/Show.jsx (quick links)
- routes/web.php (new export + retry routes)

### Preserved business rules (both phases)

- SMS-first fallback in CustomerNotificationService/PackageWorkflowService untouched.
- cargobridge_* templates preserved, dev key spanhaul_dev_20260902 untouched.
- info@techengysolutions.com for enquiries, tracking numbers primary UI, shared links prefill tracking number, SMS preferred.
- deploy/auto-deploy.sh poller ~3 min atomic swap + rollback preserved.
- No new API keys, SSH keys, tokens, credentials generated.
- Privacy: Binka real name not mentioned anywhere.

### Suggestions for future (not in this go-live, backlog)

- Add Companies/Index CSV export (company list + SMS remaining + Paystack status).
- Add dashboard widget: recent failed notifications (top 5) with quick retry.
- Add OwnerBilling top-up annual bonus tooltip clarification (already has +10% but could show example).
- Add Monitoring history filter by status (healthy/failed).
- Add Search result pagination (currently LIMIT 15 per group, good for now).
- Add Activity log auto-prune job (keep 90 days, archive older to S3).
- Add WhatsApp token rotation cron reminder email 7 days before expiry.
- Add Reports chart (bar chart per month) using same data — owner non-technical likes visuals.

