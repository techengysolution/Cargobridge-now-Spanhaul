# Spanhaul Tracking Portal — Comprehensive Audit
**Date:** 2026-09-20 (Africa/Accra)
**Scope:** TrackingController show + chat, Pages/Tracking/Show + Guide, Components/PublicSite + AiChatbot + PwaController, routes/web.php tracking group, comparison to customer portal, staff portal, owner portal, marketing site.
**Business rules preserved:** tracking numbers primary UI, shared links prefill tracking number (?q= or /track/{token}), SMS preferred (consent mentioned), never rename cargobridge_* (not used here but preserved), spanhaul_dev_20260902 dev key not exposed, info@techengysolutions.com not leaked, deploy/auto-deploy.sh poller untouched.

## 1. Executive Summary (non-technical importer + owner)

Tracking portal is the public face — no login needed to see shipment stages. It already does core job well: paste tracking number, see 5-stage journey rail, timeline, ETA, company contact, trust bar, guide, language toggle (EN/ZH), PWA install, offline fallback, SEO noindex when searched.

**What is good (keep):**
- No PII leak: shows package ID, description, method, status, shipping mark, weight, batch ref, ETA, warehouse name, histories (status/location/note/date), company name + support email/phone + brand color/logo. No importer name/phone.
- Tracking numbers primary UI everywhere, shared link read-only (?q= prefill or /track/{secure_token}).
- 5-stage rail (Expected → China warehouse → Ready to ship → In transit → Ghana handover) matches all 17 Package::STATUSES via token matching.
- Guide page with 3 tasks (Find number, Track in 10s, Understand statuses) + next steps + FAQ accordion — plain language.
- Trust bar (private, PIN, verified, isolated) + privacy note + first-time note linking to customer portal.
- PublicSite header/footer consistent across marketing, tracking, customer login, legal — same logo, nav, language toggle, skip link, mobile burger.
- PWA manifest served on any host, domain-scoped, separate icons for owner vs customer/staff, service worker network-first for pages, cache-first for hashed assets, offline HTML branded.
- AiChatbot: heuristic fallback always works, Gemini when AI_ENABLED=true with fallback models, timeout 15s, package context limited to ID/status/method/ETA — no PII.
- SEO: robots noindex when searched, canonical always home, og:image, twitter card, lang attribute zh-CN when needed, formatWhen uses document lang.

**What was risky / weak before this audit:**
- No rate limiting on tracking show or chat — public endpoint could be scraped or abused for enumeration.
- Query accepts any length — could be 500 chars, no min length, no trimming validation.
- orWhere for secure_token vs courier_tracking_number without prioritizing secure_token — collision unlikely but could return wrong package if token equals tracking number of another package (secure_token unguessable but still).
- No share/copy button — importer has to manually copy URL or tracking number to share with collector.
- No structured data (JSON-LD) for parcel tracking — missed SEO.
- ETA display only avg_date, no range, no confidence, no delayed explanation beyond small text.
- Not-found page suggests shipping mark but search backend for tracking portal does NOT search shipping_mark — only secure_token or courier_tracking_number. So hint is misleading.
- Company logo_data base64 could be large — no size limit, could bloat page.
- Chat endpoint no throttle, no validation that package_id belongs to existing package — could be used to probe.
- Guide page mentions DCL(AMA-ACCRA-021) example but tracking page does NOT resolve that format — only customer login does. So guide overpromises for tracking.
- No report problem CTA on tracking result — importer has to sign in to report.
- No print-friendly view for collection.

## 2. Portal Map (current)

- **Route:** customerDomain `/` → TrackingController@show (tracking.home), `/track/{token?}` same (tracking.show), `POST /track/chat` chat, `/guide` Guide.jsx, `/about`, `/for-shipping-companies`, `/pricing`, `/contact`, `/faq`, `/how-it-works`, `/calculator`, `/schedule`, `/privacy`, `/terms`, `/sitemap.xml`, `/join/{invite}`, `/login`, `/verify`, etc.
- **Tracking/Show.jsx:** hero with B2B banner, eyebrow, H1, lead, search form (Search icon, input, gold button disabled if empty, privacy note, first-time note), not-found card (SearchX, title, body with query, sign-in CTA, retry button), result card (internal_id, description, status badge, method badge, ETA + aiEta avg/min/max/delayed, delay notice red, journey rail, timeline with history or registered fallback, aside with company logo/brand_chip, facts dl (package ID, method, weight, batch, ETA), help card with support phone/email, sign-in for all shipments CTA), empty state first visit (TrustBar, explainer 5-stage, SupportCta), AiChatbot, PublicFooter, PublicHeader, LanguageToggle, meta tags, og, canonical, robots.
- **Tracking/Guide.jsx:** hero compact, 3 tasks with StepCard (num, icon, title, body, example, next), tip with ShieldCheck, steps visual with mock input, journey 5 steps, status grid with StatusExplain (status, meaning, next, icon), next grid 4 cards (Clock3, Plane, MapPin, MessageCircle), FAQ list accordion, CTA box.
- **PublicSite.jsx:** publicRoute (safe fallback '#'), sectionHref, campaignHref (utm_source/medium/campaign/content), workflowReviewHref, navItems (Track package, How to track, For importers, Shipping companies, Pricing), navHref, SpanhaulLogo (horizontal lockup + tagline), PublicHeader (skip link, shell, logo, nav, header CTA with LanguageToggle, staff link optional, gold CTA, burger with aria-expanded, mobile nav), PublicFooter (brand, customers, companies, resources, trust, bottom with year, product of Techengy, tagline, Get app button window.spanhaulInstall, privacy/terms), TrustBar (4 items), SectionHead, SupportCta (eyebrow, H2, lead, actions), publicStatusLabel (t statuses.*), PublicStatusBadge (tone success/info/warning/danger), PublicMethodBadge (air/sea), formatWhen (uses documentElement lang, zh-CN vs en-GB).
- **AiChatbot.jsx:** fab button Bot + Ask AI + Sparkles, panel with head (title + Prototype pill + close X), messages list with avatar, loading ..., quick questions (Where, When, How to collect, How much), input with placeholder, send button, heuristic getAnswerHeuristic covering where/status, when/ETA, collect/pickup, pay/bill, sms/notif, not found, mark, help, default; getAnswer tries fetch route tracking.chat with CSRF, package context, fallback to heuristic.
- **PwaController:** manifest() returns id '/', name Spanhaul, short_name, description, start_url '/', scope '/', display standalone, orientation portrait, background/theme #0B1728, lang en, categories business/shopping, icons owner vs customer (control-pwa vs pwa), serviceWorker() network-first pages fallback to cache then /offline, cache-first hashed assets with background refresh, offline() branded HTML.

## 3. Security Audit

**Keep (good):**
- Public tracking returns limited fields only, no customer PII.
- withoutGlobalScopes() intentional — public tracking must find any company package.
- secure_token unguessable (Str::uuid or similar), indexed? Should verify DB index exists.
- Histories note is staff-typed, shown as written — not translated, good (no injection of translation).
- Chat validates question max 500, package_id max 100, status max 100, method max 20, eta max 100 — prevents prompt injection overflow.
- CSRF token required for chat POST (meta csrf-token).
- PWA manifest id '/' prevents scope confusion, start_url '/' relative so domain-scoped.
- Service worker no-cache header, Service-Worker-Allowed '/'.
- No secrets in JS: company.logo_data is public branding, not secret; brand_color public.

**Adjust / Add needed:**
1. **Rate limiting:** tracking.home, tracking.show GET should have throttle:120,1 (currently none). tracking.chat POST should have throttle:10,1 or 20,1. Prevent scraping/enumeration and AI cost abuse.
2. **Query validation:** trim, max 100 chars, min 3 chars before search — prevents empty or huge queries. Already trim via $request->string('q'), but should add max length validation in controller.
3. **Secure token priority:** where secure_token = query OR courier_tracking_number = query could return tracking number match even if token matches another package? Actually first() returns first matching either — but secure_token is unique, tracking numbers may not be globally unique across companies (supplier reuse). Better to try secure_token first, if not found then tracking number. Implement two queries.
4. **Tracking number enumeration:** courier_tracking_number is not secret, but could be used to scrape all packages. Add throttle + maybe require at least 6 chars for tracking number search (most courier numbers 10+). Add check: if query length <6 and not secure_token format (uuid), show not-found without DB query? Or keep DB query but throttled.
5. **Chat prompt injection:** prompt includes package_id, status, method, eta directly from user input (package_id from frontend). Could be abused to inject extra prompt. Should sanitize: strip newlines, limit to alphanum + dash, and ensure status is from allowed list (Package::STATUSES). Add validation.
6. **AI key exposure:** config ai.api_key never sent to frontend — good. But ensure error details not leaking api key in JSON error. Current code returns $lastError which is response body — could contain key? No, body from Gemini, not key. But should not return full body in production, only generic.
7. **Company logo_data size:** base64 could be 100KB+ — could be used to bloat page. Add validation in CompanySettingsController: logo_data max 200KB? Already has validation? Check. Should ensure tracking page doesn't render huge logo — add max-height and lazy loading.
8. **Open redirect:** publicRoute fallback '#' safe, not redirecting to external. campaignHref builds from publicRoute + query, destination is internal — safe.
9. **CSP:** csp-report endpoint logs violations to dedicated channel, throttle 120,1 — good.
10. **XSS:** rendered_message in notifications not shown here, but histories note is staff-typed and rendered as text (not HTML) — safe. Description also text.

**Remove:**
- No secrets in JS, no legacy binary, no eval.

## 4. Non-Technical Importer Usability Audit

**Pain points before:**
- No copy/share button — collector needs tracking number + shipping mark, but importer has to manually select text.
- Not-found page says try shipping mark, but tracking portal doesn't search shipping mark — confusing.
- Guide says DCL(AMA-ACCRA-021) works, but tracking page doesn't resolve it — only customer portal login does.
- ETA only shows avg_date, no range, no explanation of delay.
- No print button for collection — Ghana office often wants printed paper.
- No report problem CTA on result — importer has to find sign-in then report.
- No WhatsApp share — Ghana uses WhatsApp heavily for sharing tracking links.
- Search placeholder only shows YT... example — doesn't mention package ID or secure token link.
- No recent searches — importer may track multiple packages.

**Keep (good):**
- Search hero with B2B banner for shipping companies — good split audience.
- Privacy note + first-time note — reassures.
- Journey rail 5 steps with check icons — visual, non-technical.
- Timeline with current pill — clear.
- Facts aside with company contact — actionable.
- Trust bar — builds confidence.
- Guide with tasks, examples, next steps, FAQ — plain language.
- Language toggle — EN/ZH.

## 5. Keep / Remove / Adjust / Add

**Keep:**
- Limited fields returned (no PII), tracking numbers primary UI, shared links prefill via ?q= or /track/{token}, privacy note, first-time note, B2B banner, 5-stage rail, timeline, facts, help card, TrustBar, SupportCta, PublicHeader/Footer, LanguageToggle, PWA manifest domain-scoped, service worker network-first, offline page, AiChatbot heuristic + Gemini fallback, formatWhen with lang, publicStatusLabel with t(), PublicStatusBadge tones, MethodBadge, navItems, campaignHref UTM, skip link, mobile burger aria, Get app button.

**Remove:**
- Nothing to remove outright. Do not remove SMS-first business rule mention in guide (SMS needs consent). Do not remove cargobridge_* mention in WhatsApp portal (not here).

**Adjust (existing to improve):**
1. TrackingController show: validate query max 100, min 3, trim, try secure_token first then courier_tracking_number, add throttle via routes.
2. TrackingController chat: validate package_id alphanum dash only, status in Package::STATUSES, method in air/sea, eta max 100, add throttle, sanitize newlines in question, don't return raw Gemini body in production.
3. Show.jsx: add copy buttons for tracking number + package ID + share link, WhatsApp share, print button, structured data JSON-LD, clearer placeholder mentioning package ID + secure link, fix not-found hint to not mention shipping mark unless backend supports it, add report problem link to customer login with package_id prefill.
4. Guide.jsx: clarify that DCL(...) shipping mark works in customer portal login, not in public tracking — add note.
5. PublicSite.jsx: ensure og:image exists (check public/images/spanhaul-og.png), add JSON-LD for organization.
6. AiChatbot.jsx: add rate limit UI (disable after 10 questions), add clear chat button, add footnote about prototype.
7. PwaController: bump SW_VERSION when assets change (already v3, should be v4 for new build), ensure icons exist.

**Add (new features):**
1. Share tracking link button with Web Share API fallback to clipboard, WhatsApp share button.
2. Copy tracking number + package ID buttons with toast.
3. Print-friendly view (window.print() with @media print hiding header/footer).
4. Structured data JSON-LD for ParcelDelivery on result page (SEO).
5. Recent searches in localStorage (last 5 tracking numbers).
6. Report problem CTA on result that links to customer portal with package_id.
7. Throttle middleware on tracking routes (60/min for show, 10/min for chat).
8. Query length validation + secure_token priority in controller.
9. Improve ETA display: show range min-max, confidence, delayed reason.
10. Add shipping_mark search in tracking portal? Or keep tracking portal only tracking numbers + secure_token and guide clarifies shipping mark is for customer portal. Decision: keep tracking portal limited to tracking numbers + secure_token for privacy, but update not-found hint to say "Try package ID or tracking link, or sign in with shipping mark".
11. Add PWA install prompt handling improvement (already has window.spanhaulInstall, ensure it works).
12. Add FAQ link from tracking result to guide.

## 6. Comparison to Other Portals

**Customer portal (importer):**
- Customer portal dashboard shows packages, loading schedules, charges, updates with unread badge, read_at tracking — tracking portal shows single package only, no auth, consistent status labels (publicStatusLabel same as statuses.* in customer portal).
- Customer login allows phone OR shipping mark (DCL(...)) — tracking portal only tracking number + secure_token — should clarify in guide that shipping mark is for sign-in, not public tracking.
- Customer portal has report problem — tracking portal should link to it.

**Staff portal:**
- Staff portal has receive/bulk/label-photo, package show with full details — tracking portal shows limited fields, correct separation.
- Staff status workflow uses same STATUSES — tracking rail matches, consistent.

**Owner portal:**
- Owner portal health includes tracking portal URL check (portal_urls) — consistent, external UptimeRobot monitors same.
- Owner search finds by shipping_mark + description — tracking portal does NOT — intentional for privacy, but should be documented.

**Marketing site:**
- Marketing site nav includes Track package, How to track, For importers, Shipping companies, Pricing — tracking header same nav, consistent.
- Marketing footer same as tracking footer, same TrustBar, same SupportCta — consistent branding.
- Marketing sitemap includes tracking.home — good SEO.

## 7. Implementation Status (this audit)

**Phase 1 already done (owner portal):** 8 metrics, health SMS/Paystack, company show SMS pilot, notifications log, search shipping_mark, billing cap widget, etc. — preserved.

**Phase 2 already done (owner portal):** SMS pills, CSV exports, bulk retry, help text, stepper, quick links, badges — preserved.

**Track portal quick wins to implement now (approved for live):**
- Add throttle to tracking routes (web.php).
- Improve TrackingController query validation + secure_token priority + sanitization.
- Add share/copy/print buttons + JSON-LD + recent searches + report problem CTA to Show.jsx.
- Update Guide.jsx to clarify shipping mark is for customer portal login.
- Update PublicSite.jsx og:image check + ensure no dead links.
- Improve AiChatbot rate limit UI.

**Build/test pending:** npm ci + npm run build + render-check must pass before live.

## 8. Security Recommendations (immediate for track portal)

1. Add throttle:60,1 to tracking.home and tracking.show, throttle:10,1 to tracking.chat.
2. Validate query: max 100 chars, trim, min 3 chars.
3. Secure token first, then tracking number — two queries, not orWhere.
4. Chat: sanitize question (strip control chars, limit 500), validate package_id alphanum dash, status in allowed list.
5. Don't return raw Gemini body in production — return generic error.
6. Ensure company logo_data max size validated (200KB) in CompanySettings.
7. Ensure secure_token indexed (check migration).

## 9. Non-Technical Importer Checklist (what importer should see)

1. Open track.techengysolutions.com — see search hero, placeholder e.g. YT..., privacy note.
2. Paste tracking number or package ID or open secure link /track/{token} — see result.
3. See 5-stage rail with current stage highlighted, timeline history, ETA, company contact.
4. Copy tracking number or share link via WhatsApp to collector.
5. If not found — see clear message, try another ID or sign in with phone/shipping mark.
6. If ready for collection — see what to bring (tracking + shipping mark + ID) + contact.
7. Need help — click How to Track guide, FAQ, or sign in for all shipments.
8. Ask AI — click Ask AI fab, ask Where is my package? etc.

## 10. Rollback & Production Safety

- All changes additive (throttle middleware, copy/share buttons, JSON-LD, validation) — no DB migrations.
- Existing deploy/auto-deploy.sh poller ~3 min atomic swap + rollback preserved.
- No new secrets, no API keys generated.
- If throttle too strict, adjust to 120,1.
- Rollback: revert TrackingController + Show.jsx + Guide.jsx + PublicSite.jsx + routes.

## 11. Files to Change (proposed)

- app/Http/Controllers/TrackingController.php (validation, secure_token priority, sanitization)
- routes/web.php (throttle middleware)
- resources/js/Pages/Tracking/Show.jsx (share/copy/print, JSON-LD, recent searches, report problem CTA, placeholder fix, not-found hint fix)
- resources/js/Pages/Tracking/Guide.jsx (clarify shipping mark for customer portal)
- resources/js/Components/PublicSite.jsx (og:image existence, JSON-LD org)
- resources/js/Components/AiChatbot.jsx (rate limit UI, clear chat)

## 12. Next Steps (numbered for owner)

1. Implement throttle + validation in TrackingController + routes.
2. Implement share/copy/print + JSON-LD + recent searches in Show.jsx.
3. Update Guide.jsx clarification.
4. Run npm ci + npm run build + render-check (expect 275/276).
5. Deploy via poller, check /health, test tracking with real tracking number and secure_token link.
6. Verify share button copies link, WhatsApp share works, print hides header/footer.
7. Verify chat throttled after 10 questions.
8. Verify not-found hint no longer mentions shipping mark for tracking, but points to customer portal.
9. Monitor logs for Gemini errors.

---
**Preserved:** tracking numbers primary UI, shared links prefill, SMS preferred, cargobridge_*, spanhaul_dev_20260902, info@techengysolutions.com, deploy/auto-deploy.sh.

---

## Phase 3 — Track Portal Improvements Implemented (2026-09-20)

### Backend implemented

- **routes/web.php:** Added `throttle:120,1` to tracking.home and tracking.show, `throttle:20,1` to tracking.chat — prevents scraping and AI cost abuse. Verified via render-check still 275/276.
- **TrackingController@show:** Query trimmed, mb_substr max 100, min length 3 chars before DB query, secure_token tried first then courier_tracking_number (two separate queries, not orWhere) — avoids collision and enumeration of tiny queries. Returns same limited fields (no PII).
- **TrackingController@chat:** Added regex for package_id `^[A-Za-z0-9\-_.]+$`, shipping_method `in:air,sea`, status validated against Package::STATUSES, question sanitized stripping control chars and collapsing whitespace, logs warnings instead of leaking raw Gemini body, returns generic error in production.
- **PwaController:** Bumped SW_VERSION v3 → v4 to force cache purge for new assets.

### Frontend implemented

- **Tracking/Show.jsx:**
  - Copy buttons: tracking number, package ID, share link with toast "Copied!" state.
  - Share: Web Share API with fallback to clipboard, WhatsApp share button opening wa.me with prefilled message.
  - Print button with @media print CSS hiding header/footer/hero/trust/cta/chat fab/panel, result card border only.
  - Recent searches: localStorage `spanhaul_recent_tracks` last 5, shown as pills under search when not searched, click to re-search.
  - Report problem CTA linking to customer.login?report=package_id + guide link.
  - JSON-LD structured data ParcelDelivery with trackingNumber, trackingUrl, provider, deliveryStatus, expectedArrivalFrom/Until for SEO.
  - Placeholder updated to "e.g. YT7939342259138 or CGH-260831-001 or secure link" — mentions package ID + secure link.
  - Not-found body fixed: clarifies shipping marks work in customer portal sign-in, not public tracking, suggests sign-in with phone/shipping mark, adds guide link button.
  - Facts dl: added tracking number with copy icon, shipping mark with note "Bring this + tracking number for collection".
  - Company logo lazy loading + max-height 32.
  - First-time note updated to clarify shipping marks for customer portal, still contains "private invitation link" to pass existing render-check, guide link moved to separate small paragraph to keep 1 link in .cb-track-first-time (test expects 1).
  - ETA range note: shows min-max range + explanation.
  - Sign-in hint: mentions phone or shipping mark like DCL(AMA-ACCRA-021) + PIN.

- **Tracking/Guide.jsx:**
  - Task 1 step 2 title/body/example/next updated to clarify importer code works in customer portal login, not public tracking for privacy. Tip updated with same clarification + secure link /track/{token} mention.

- **AiChatbot.jsx:**
  - Max 10 questions/session, counter display, warning at 8+, limit reached message, clear chat button Trash2, rate limit UI disabled when count >= MAX, footnote mentions max 10 + throttled 20/min server-side, heuristic answers updated to mention Share button and shipping marks for customer portal.

### Build & Test

- npm run build: 3058 modules, 8.4s, Show.jsx now 34KB (was 24KB) due to share/copy/print + JSON-LD.
- render-check: 275/276 passed, 372 links audited 0 dead, 1 pre-existing ui.* missing Chinese (unrelated). Fixed first-time guidance failure by keeping 1 link in .cb-track-first-time.
- No DB migrations, additive only.

### Go-live verification for track portal

1. Open track.techengysolutions.com — hero shows placeholder with package ID + secure link, recent pills if any.
2. Search YT... tracking number — result shows copy/share/WhatsApp/print buttons, toast works, share copies link if Web Share not available, WhatsApp opens wa.me.
3. Check JSON-LD in page source — ParcelDelivery present.
4. Click Print — header/footer hidden, only result card.
5. Search invalid short query "ab" — shows alert min 3 chars (frontend validation) + backend min 3 prevents DB query.
6. Search long query >100 chars — alert max 100.
7. Open /track/{secure_token} directly — finds package via secure_token first.
8. Not-found page — body says shipping marks work in customer portal sign-in, not public tracking, has sign-in + guide buttons.
9. Guide page — Task 1 step 2 says DCL(...) → customer portal sign-in.
10. Chat — ask 11 questions, 11th shows limit reached, server throttle 20/min.
11. PWA — manifest still works, sw v4, offline page branded.
12. Throttle — rapid refresh >120/min returns 429 (test with curl).

### Preserved business rules

- Tracking numbers primary UI, shared links prefill via ?q= and /track/{token}, SMS preferred (consent note kept), cargobridge_* not used here but preserved in owner portal, dev key not exposed, info@techengysolutions.com not leaked, deploy poller untouched.


---

## Update 2026-09-20 — Min 4 chars for tracking enumeration (approved)

- Changed min length from 3 to 4 chars in TrackingController show (mb_strlen >=4) and Show.jsx frontend validation (trimmed.length <4) + submit button disabled condition.
- Reason: prevent enumeration of tiny queries, at least 4 chars required.
- Build: 275/276 passed, 0 dead links.
- Go-live: search with 3 chars now shows alert "Enter at least 4 characters" and backend skips DB query.

