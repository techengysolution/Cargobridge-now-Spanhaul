# Spanhaul — Integration Plan (v1, approved 2026-10-05)

Some customers want Spanhaul inside their own systems, not just their own tabs. This is the
agreed roadmap: four phases, in order. Phase 1 is the foundation everything else stands on;
nothing in Phases 2–4 is built before the phases before it are verified.

## The four phases (owner-approved)

### Phase 1 — Foundation
1. **Versioned API** — `/api/v1/`
2. **Read-only endpoints** — packages, statuses, shipments/batches, invoices
3. **Event system** — package received · package status changed · batch loaded · shipment
   departed · shipment arrived · payment/charge confirmed
4. **Webhooks** — HMAC signing · retry · delivery logs · test/replay

### Phase 2 — Easy commercial integration
5. **Branded tracking** — company-branded tracking pages; candidate to productise on its own
6. **Embeddable tracking widget** — extremely easy for a company to put "Track My Cargo" on
   its own website

### Phase 3 — Enterprise
7. **Write API** — external systems create/update records
8. **SSO** — OIDC first, SAML where demanded
9. **SFTP/CSV** — for companies not ready for API integration

### Phase 4 — Large customers
10. **Custom connectors** — only when a customer is large enough to justify development

## Technical specification

### Auth and tenancy (Phase 1)
- `/api/v1/` is served from the existing app host (no new subdomain until Phase 3 needs one).
- **Per-company API credentials**: a dedicated `api_credentials` table — one or more
  credential pairs per company, each with an explicitly granted scope list (read:packages,
  read:statuses, read:batches, read:invoices, webhooks:manage). `laravel/sanctum` (already in
  `composer.json`) may back token transport, but the credential model and scoping are ours —
  Sanctum personal tokens are not per-company by construction.
- **Every query is company-scoped at the model level**, exactly the way the five portals
  already are. A credential for company A can never see company B's cargo — the existing
  company-level isolation is the moat and the API inherits it, it does not reimplement it.
- Rate limiting per credential (Laravel throttle), full audit log of every API call
  (credential, endpoint, company, result, time) — auditable is a selling point, not a cost.

### Read endpoints (Phase 1)
- `GET /api/v1/packages` (filter: status, method, date range; paginated)
- `GET /api/v1/packages/{ref}` — `ref` is `internal_package_id` or `courier_tracking_number`
- `GET /api/v1/packages/{ref}/statuses` — the `StatusHistory` rows, oldest first
- `GET /api/v1/batches`, `GET /api/v1/batches/{ref}`
- `GET /api/v1/invoices` (charges, paid, balance — the same balance both desks see)
- Customer-facing fields only: no `internal_notes`, no staff identities, no supplier
  free-text that the public tracking page deliberately hides. The public tracking page is the
  confidentiality baseline — the API never reveals more than it does.
- OpenAPI 3 spec generated from the code, versioned, published to the partner docs page.

### Event system (Phase 1) — the outbox
- New `integration_events` table: `event_type`, `company_id`, aggregate refs (package/batch/
  invoice), `idempotency_key`, `payload` (JSON), `created_at`, `dispatched_at`.
- Events are written **in the same transaction** as the state change that caused them:
  - `package.received` — at the receive workflow
  - `package.status_changed` — wherever `StatusHistory` rows are written (single choke point —
    it already has company, package, batch, old/new status, location, source)
  - `batch.loaded`, `shipment.departed`, `shipment.arrived` — at batch/shipment status
    transitions
  - `charge.confirmed` — at payment confirmation (the Paystack webhook already lands there)
- A queue worker (the queue stack already in production) polls undispatched events and delivers
  them to every registered endpoint for that company. Nothing else may touch webhooks — no
  controller-adjacent "fire a webhook here" calls.
- The inbound idempotency pattern already exists (`WebhookEvent` for Paystack/WhatsApp); the
  outbound outbox mirrors it so both directions are replay-safe.

### Webhooks (Phase 1)
- Per company: registered endpoint URL + shared secret; subscribed event types.
- Delivery: `X-Spanhaul-Signature` (HMAC-SHA256 of the raw body, keyed by the company secret) +
  timestamp header; 2xx = delivered.
- Retry: exponential backoff (≈ 1 min, 5 min, 30 min, 2 h, 6 h), then marked failed and kept.
- **Delivery log** visible in the company portal (attempts, status codes, latency) and in the
  owner control panel.
- **Test + replay**: "send a test event" and "replay event N" endpoints — this is what makes
  onboarding a conversation instead of a debugging session.

### What we do NOT do (standing rules)
- No per-customer one-off integrations outside a phase — every adapter rides the API/webhooks.
- No iframing portals behind customer logins.
- No database access for anyone, ever.
- No unversioned endpoints. Breaking changes only in a new major version with a deprecation
  window and announced webhook event deprecations.
- Write endpoints (Phase 3) never bypass the same domain rules the portals use — writes go
  through the same services, so an external system cannot create a state the UI cannot show.

## What already exists (measured, not assumed)
- `laravel/sanctum ^4.0` in `composer.json` (installed, not yet used).
- `StatusHistory` — the status event stream already written on every change.
- `WebhookEvent` — proven inbound idempotency (Paystack, WhatsApp Cloud).
- Company-level isolation across all five portals; company self-service branding (logo +
  colour) — the seed of Phase 2 item 5.
- Secure public sharing pattern (`secure_token` read-only tracking links) — the seed of
  Phase 2 item 6.
- Test culture: 163 tests / 1070 assertions, `preview/render-check.mjs` 138/138. The API gets
  contract tests, the dispatcher gets replay tests, before anything ships.

## Build order (each slice small, tested, verifiable on its own)
1. ✅ **SHIPPED (2026-10-06)** — `api_credentials` + auth middleware + `GET /api/v1/packages`
   (+`/{ref}` by `internal_package_id` OR `courier_tracking_number`) + audit log.
   Implementation decisions, pinned here:
   - Token format `sh_live_` + 48 hex chars, presented as `Authorization: Bearer <token>`.
     Only the SHA-256 hash is stored (`api_credentials.token_hash`). Sanctum stays installed
     but unused — the plan's "may back token transport" was read as optional, and its
     `personal_access_tokens` table is not per-company by construction.
   - Scope grants live on the credential (`scopes` JSON); `read:packages` is the only scope
     in v1. Middleware aliases: `api.auth` (resolve + audit), `api.scope` (grant check).
   - `api_audit_log` (model `ApiAuditLogEntry`) records every call including rejections —
     401s are logged with `credential_id NULL`; 404s from the controller are audited too
     (the middleware catches the exception on the way out).
   - Artisan: `php artisan api:credentials:create <company-id|slug|name> <label> [scopes]` —
     prints the token exactly once. `migrate:fresh --seed` prints a demo token for the
     seeded demo company (test bed, per owner instruction).
   - `PackageResource` is the confidentiality gate: status, refs, method, quantity, weight,
     dimensions/cbm, condition, batch_id, warehouse location, timestamps. No notes, no
     declared values, no supplier, no staff names, no customer_id, no secure_token.
   - Verified live on the seeded demo DB: one curl returns the demo company's packages and
     nothing else's; unknown company refs 404 identically to missing refs.
   - Suite: 851 passing (11,004 assertions), 10 of them the new
     `tests/Feature/ApiV1PackagesTest.php` contract tests.
2. ✅ **SHIPPED (2026-10-06)** — statuses, batches, invoices endpoints + OpenAPI spec.
   Decisions, pinned here:
   - Scopes are per-surface: `read:statuses` (packages/{ref}/statuses), `read:batches`,
     `read:invoices`. The demo seed credential carries all four read scopes.
   - Statuses come back **oldest first** (replay order). The `histories()` relation ships
     with `->latest()` for the portal timeline, so the controller `reorder()`s first.
     Fields: from/to/location/note/at — exactly the public page's timeline, no
     `changed_by`, no `source`.
   - Batches: schedule (est/actual loading/departure/arrival), route, flight/vessel/
     container refs, `package_count` (reconciliation aid). No `notes`, no `created_by`.
   - Invoices never re-implement the money: both endpoints call
     `ImporterLedgerService` — the same arithmetic both desks see.
     `GET /invoices` = per-importer summary (`forCustomer(..., 0)`: totals without rows,
     one ledger call per page row); `GET /invoices/{customer_code}` = full statement
     (rows with running per-currency balance, optional `from`/`to` Y-m-d range →
     opening balance + closing). Ranged `outstanding` is the range's own movement;
     `closing` = opening + outstanding — the ledger's documented semantics, asserted
     in tests. Payload drops the internal receipt `link` and the company branding block.
     Dates validated strictly (regex + `checkdate`): 2026-02-30 is a 422, not a
     roll-over into March. Cedi and dollar are never summed (per-currency totals).
   - OpenAPI 3: `docs/api/openapi-v1.yaml`. "Generated from the code" is enforced by
     `ApiOpenApiSpecTest` in both directions — every spec path is a real auth-gated
     route, every registered `/api/v1` route appears in the spec, a live package
     payload covers the Package schema, and the spec's scope list matches the four
     grants. A swagger-php code-generation integration is a follow-up, not a
     prerequisite; the round-trip test is the guardrail until then.
   - Verified live on the seeded demo DB: statuses by tracking number, batches with
     container refs + counts, invoices summary/statement, scope 403s (a
     `read:packages`-only credential gets 403 on the other three surfaces), all
     calls audit-logged (200 ok / 403 forbidden).
   - Suite: 869 passing (11,134 assertions) — 18 new contract tests across
     `ApiV1StatusesAndBatchesTest`, `ApiV1InvoicesTest`, `ApiOpenApiSpecTest`.
3. ✅ **SHIPPED (2026-10-06)** — `integration_events` outbox + event capture.
   Decisions, pinned here:
   - `integration_events`: event_type, company_id, aggregate refs (package_id /
     shipment_batch_id / consolidation_id), unique `idempotency_key` (replay-safe,
     mirroring the inbound WebhookEvent pattern), JSON payload, created_at,
     dispatched_at (null until the dispatcher delivers).
   - Capture is at the choke points, per the plan's own words: the
     **StatusHistory model's `created` hook** is the single capture site for
     every package/batch status change (all three writers — the workflow
     service, the batch controller, the customer-portal edit row — flow
     through it, and so will any future writer). Edit-audit rows where
     previous == new (the portal's tracking-number correction) produce
     nothing. The only other site is **charge confirmation**:
     `PaymentSettlementService::settle()` emits `charge.confirmed` inside its
     settlement transaction, next to the existing `$wasSettled` flag, so a
     replayed Paystack event (settle early-returns for settled payments) can
     never double-emit.
   - Events are written **inside the state change's transaction** (model
     hooks and the settlement closure both join the ambient transaction);
     `IntegrationEventsOutboxTest` proves a rolled-back transaction leaves no
     event behind.
   - v1 event types: `package.status_changed` (from/to/location + both package
     refs), `package.received` (semantic, on the move into
     `received_verified_china` — both the receive workflow and the packing-list
     unassigned receive flow through the choke point), `batch.loaded`,
     `shipment.departed`, `shipment.arrived` (mapped from batch-level history
     rows; scheduled/loading/closed etc. are not v1 events), `charge.confirmed`
     (payment ref, amount, currency, bill ref). Counter (by-hand) payments are
     not v1 events — the plan lists charge confirmation only.
   - Nothing here delivers: rows accumulate with `dispatched_at` null for the
     slice-4 dispatcher. The seeded demo DB ships with 80 events
     (76 status_changed + 4 received) to play back.
   - Suite: 878 passing (11,167 assertions) — 9 new outbox contract tests.
4. ✅ **SHIPPED (2026-10-06)** — webhook dispatcher: HMAC signatures, retry with
   backoff, delivery log, owner test/replay. Implementation decisions, pinned here:
   - The endpoint lives on the credential: `webhook_url` +
     `webhook_secret`. The secret is the shared HMAC secret — shown once at
     registration and stored plain, because (unlike the API token, which is only
     ever checked and is stored hashed) the dispatcher must be able to sign with
     it. Registration itself ships with slice 5.
   - `webhook_deliveries` is the append-only delivery log: one row per attempt
     (attempt, status pending|delivered|failed|exhausted, http_status, error,
     response_body truncated to 2000 chars, next_retry_at, delivered_at). A replay
     appends the next attempt number; history is never rewritten.
   - Envelope: `{id, type, created_at, data}` (data = the captured payload).
     Signature: `X-Spanhaul-Signature: sha256=HMAC_SHA256(secret, "<ts>.<raw>")`
     plus `X-Spanhaul-Timestamp`; receivers verify authenticity and freshness and
     can enforce their own replay window.
   - Retry ladder after a failed attempt: 1m, 5m, 30m, 2h, 6h; the sixth failed
     attempt is exhausted. A URL-policy violation (http, private IP) exhausts
     immediately — it will not fix itself.
   - Policy: https only; a literal-IP host must be publicly routable (SSRF guard:
     loopback/private/link-local rejected). Owner-registered hostnames pass as-is.
   - An event whose company has no active endpoints is stamped dispatched
     immediately (nothing was owed); `webhooks:replay {event}` can still deliver
     it once an endpoint exists. A crashed run's stale 'pending' row (5+ minutes)
     is reaped and retried; the unique (event, endpoint, attempt) index makes a
     double-run safe.
   - Driven only by `webhooks:dispatch` on the one-minute schedule (plus
     `webhooks:test {credential}` and `webhooks:replay {event}` as owner tools)
     — no controller-adjacent fire-a-webhook calls, per the plan.
   - Suite: 892 passing (11282 assertions) — 14 new dispatcher
     contract tests in tests/Feature/WebhookDispatcherTest.php.
5. ✅ **SHIPPED (2026-10-07)** — owner-portal page per company: register the
   customer's endpoint on any of the company's credentials, one-time signing
   secret, signed test event, per-event replay, and the delivery log.
   Implementation decisions, pinned here:
   - Page: `GET /companies/{company}/integrations`
     (`owner.company.integrations`), rendered as `Owner/Companies/Integration`;
     linked from the company page (header actions + quick links).
   - Endpoint registration: `PUT .../integrations/endpoint` on one of the
     company's credentials. A blank URL deregisters and retires the secret with
     it. A secret (`whsec_` + 48 hex) is generated on first registration and
     again whenever rotation is requested; it is flashed once (session-pulled
     on render, so it can never reappear) and stored plain, as the slice-4
     secret must be.
   - Test + replay: `POST .../integrations/test` fires a signed `webhook.test`
     event; `POST .../integrations/events/{event}/replay` re-sends one of the
     company's events to every active endpoint. Both go through the slice-4
     dispatcher — no direct HTTP in the controller. A credential or event
     belonging to another company is a 404.
   - The URL policy (https only, no private IPs) is enforced at registration,
     so a bad endpoint can never be saved — not merely fail at delivery time.
   - Every mutation is written to the company activity log.
   - No new migration: the endpoint columns arrived with slice 4.
   - The test rig now mirrors the webroot's `public/build` (a fresh vite build
     is a deploy prerequisite for any new page); a static Node 22 lives in
     `~/tools/node-v22.14.0-linux-x64` for `npm run build` on the server.
   - Suite: 12 new owner-integration tests in
     tests/Feature/OwnerCompanyIntegrationTest.php; 904 passing (11370
     assertions) on the server rig.
6. ✅ **SHIPPED (2026-10-07)** — the onboarding kit: issuing/revoking API
   credentials from the owner console, plus the private per-customer
   integration docs. Implementation decisions, pinned here:
   - Credentials are issued and revoked on the same Integration page as
     slice 5: `POST .../integrations/credentials` (name + scopes) and
     `POST .../integrations/credentials/{credential}/revoke` — the portal
     twin of the pre-existing `api:credentials:create` command.
   - Scopes are a fixed list on the model (`ApiCredential::SCOPES`:
     `read:packages`, `read:statuses`, `read:batches`, `read:invoices`); the
     form, the validator, and the docs page all read from it. A new read
     surface adds its scope there first.
   - The token shows exactly once (session-pulled on render — the same
     contract as the webhook secret) and only its hash is stored.
   - Revoke is soft (`is_active=false`): the API answers 403-inactive at
     once, webhook dispatch excludes it (the dispatcher's endpoint selection
     already filters `is_active`), and the row plus its audit history stay.
   - The customer docs live at `GET /partners/integration/{company}` on the
     service address — private by design: never linked, and the app's
     default robots meta is noindex. They document authentication, the four
     read scopes and endpoints, the event catalog with exact payloads,
     signature verification (PHP and Node), and the retry ladder; unknown or
     suspended companies 404.
   - No new migration.
   - Suite: 10 new tests in
     tests/Feature/OwnerCredentialManagementTest.php; 914 passing (11441 assertions) on the server rig.

→ **Phase 1 done: a customer can authenticate, read their cargo, receive signed
events — and you can hand them the keys without touching a terminal.**
Then Phase 2 (branded tracking page, then the embed widget).

### Phase 2 build order

7. ✅ **SHIPPED (2026-10-07)** — Phase 2 item 5: company-branded tracking
   pages. When a tracking link resolves to a package, the page wears the
   company's chrome: its logo and name in place of the house masthead, its
   `brand_color` re-theming the accent tokens, the house B2B banner replaced
   by a "Powered by Spanhaul" credit, branded title and company logo as
   `og:image`. A company with no branding gets exactly the house page.
   Pinned: branding is chrome + accent + meta only (not a full skin); the
   brand appears only once a package resolves (the search page never wears a
   brand); the controller ships `logo_path` with the company alongside the
   existing `brand_color`/`logo_data`; `BrandedTrackingTest` pins the server
   contract (Inertia props) and the render-check pins the rendered markup.
   Suite: 917 passing (11,529 assertions); render-check 368/368.
8. ✅ **SHIPPED (2026-10-07)** — Phase 2 item 6: the embeddable "Track My
   Cargo" widget. `GET /widget` and `GET /widget/{token}` render the same
   tracking page with `embed: true`: no house header, no sales banner, no
   empty-state marketing, no footer; the company masthead still appears once
   a package resolves, and the "Powered by Spanhaul" attribution is always on
   (the widget lives on somebody else's website). The snippet the company
   pastes into its website is one iframe line, built by
   `TrackingController::widgetSnippet()` and shown in exactly two places —
   the owner console's Integrations page and the private partner docs — so
   the three cannot drift. The widget's package payload is asserted
   byte-identical to the tracking page's (`WidgetTrackingTest`): it may show
   what the public page shows, nothing more. Pinned judgment: iframe, not a
   `<script>` embed (no cross-origin React in their page); v1 is search +
   deep link, not a fully skinnable surface. Also this slice: the i18n
   coverage gate found 84 untranslated strings the integration pages had
   shipped with (slices 5–6) — all filled in house style, and the CJK subset
   font regenerated (937 → 946 characters) via
   `tools/one-off/make-cjk-font.py` on the now-portable Python 3.11 in
   `~/tools/python311`. Suite: 921 passing (11,678 assertions);
   render-check 381/381.

### Phase 3 build order

9. ✅ **SHIPPED (2026-10-10)** — the write API: `POST /api/v1/packages`
   (register expected cargo) and `PUT /api/v1/packages/{ref}` (correct it
   while it is still expected), under the opt-in `write:packages` scope.
   Decisions, pinned here:
   - Opt-in by construction: `ApiCredential::SCOPES` gains `write:packages`
     as the fifth entry; every credential issued before this slice stays
     read-only until the owner grants it. The owner console's checkbox, the
     route group, and the docs all read from the same list.
   - Both writes go through the same service layer as the importer portal:
     `PackageWorkflowService::createExpected` (same validations, the
     account's `shipping_mark`, `cartons`, the registration history row, the
     notification) and the portal's edit semantics for corrections. An API
     package is a normal package — same events, same audit, same portal view.
   - Registration carries the portal's three-way tracking-number rule: a
     number the warehouse already holds unowned is claimed (201), the same
     number already registered to the same importer is idempotent (200), and
     a number owned by a different importer is a 409 that names no one.
   - Corrections are partial (only the fields sent) and the window closes the
     moment the warehouse has the carton: anything past `package_expected`
     422s, a changed tracking number keeps the per-company uniqueness rule,
     and the edit writes the portal's audit line (location
     `Customer API edit`, source `customer`) — previous == new, so the
     outbox stays quiet, exactly like the portal's.
   - **Status is never writable.** `current_status` is not in the writable
     set: a caller that sends it gets it ignored, not applied. The journey
     is proved in the warehouse, not by a caller — the trust boundary the
     whole API is built on.
   - Tenancy unchanged: the importer is referenced by `customer_code` and
     resolved inside the credential's company — a foreign code is the same
     bare 404 as a missing one, a foreign package ref is the same bare 404 as
     a missing one, and every call (accepted or rejected) is in
     `api_audit_log`.
   - Spec: `openapi-v1.yaml` gains both operations (`x-scopes:
     [write:packages]`, PackageCreate/PackageUpdate schemas, 200/201/404/409/
     422), and `ApiOpenApiSpecTest` now asserts the spec's documented scope
     set equals `ApiCredential::SCOPES` — a new scope cannot ship without
     its documentation.
   - The partner docs retire the "v1 is read-only" footer: section 2 is now
     "Endpoints" with a Writing block (the scope table plus the status
     boundary), 409/422 join the error table, and scope names render as
     code, not translatable copy.
   - Suite: 16 new contract tests in tests/Feature/ApiV1WriteTest.php;
     937 passing (11,765 assertions); render-check 381/381; i18n coverage + params gates green; live E2E on Goldfileds (22 checks) with temp data deleted after.
10. ☐ SSO for customer staff (OIDC first; SAML only if a customer demands) —
   five-line brief before building.
11. ☐ SFTP/CSV upload for companies not ready for the API — five-line brief
   before building.

## Open decisions (owner)
- ~~First test customer~~ — **RESOLVED (2026-10-07):** the seeded demo company is the first
  test customer; the onboarding kit (slice 6) was exercised against it.
- ~~Partner docs~~ — **RESOLVED (2026-10-07):** private first, shipped in slice 6
  (`/partners/integration/{company}`, noindex). A public partner page can still follow
  when we want inbound integrations.
