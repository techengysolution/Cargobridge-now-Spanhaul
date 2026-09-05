> ⚠️ **SUPERSEDED — 5 September 2026.** The current, complete takeover document is
> `TAKEOVER.md` at the repo root (access & key rotation, deploy automation, SMS/WhatsApp
> channels, env switches, owner rules). Keep this file as historical background only;
> where the two disagree, trust `TAKEOVER.md`.

# Spanhaul — Project Handover

**Owner / operator:** Techengy Solutions (the user is **non-technical** — write for a lay reader)
**Product:** **Spanhaul** — multi-company shipment visibility for goods moving China → Ghana, expanding to other corridors later
**Last updated:** 31 August 2026
**Last verified:** 31 Aug 2026 — `php artisan test` → **205 passed (1389 assertions)**;
`node preview/render-check.mjs` → **167/167 checks, 152 links, 0 dead**.

Always re-run both checks before reporting anything as done.

## 0. Security alert from the Drive handover (31 Aug 2026)

The publicly shared workspace ZIP contains both a private SSH key path and a production `.env` file.
Those files were deliberately **not extracted** into this workspace, and the downloaded 79 MB archive
was deleted immediately after the safe source files were recovered. The Drive link should be made
private, and the server deploy key plus any credentials held in that `.env` should be rotated. A
publicly downloadable ZIP must never contain `.ssh/`, `.env`, a database copy or customer data.

A webhook verification value that had been written directly into this handover was also removed; the
value should live only in the server `.env`.

> **Start here.** This file is the single current handover. Anything in
> `docs/PRODUCT-AND-DEVELOPER-HANDOVER.md`, `DESIGN-HANDOVER.md` or `START-HERE.md` is older and
> partly superseded — read those for background only, and trust this file where they disagree.

---

## 1. The name, and why

The product was built as **CargoBridge**. That name belongs to an existing company, so it was
rebranded to **Spanhaul**. The rename is done in user-visible text. A few internal identifiers
deliberately still say `cargobridge` — see §9 before "fixing" them.

The owner is **Techengy Solutions**. The user is particular about that spelling: **Techengy**, not
TechEngy.

## 2. Live addresses

| Address | Who uses it | Status (checked 31 Aug 2026) |
|---|---|---|
| `https://control.techengysolutions.com` | Techengy owner — the platform control panel | HTTP 200 ✅ |
| `https://staff.techengysolutions.com` | All shipping-company staff | HTTP 200 ✅ |
| `https://track.techengysolutions.com` | Customers + public tracking | HTTP 200 ✅ |
| `https://spanhaul.techengysolutions.com` | Service address | Redirects to the tracking portal ✅ |
| `https://cargo.techengysolutions.com` | Legacy — forwards to spanhaul; **the app code lives here** | Live, see §4 |
| `https://techengysolutions.com` | Techengy's main website (materials / smart home / solar) | HTTP 200 ✅ |
| `https://github.com/techengysolution/Cargobridge-now-Spanhaul` | Private source repo | Active; tested release code `52d35d1` is pushed on `main` |

**DNS note:** spanhaul resolves globally to `209.159.152.235`. If the user reports "site can't be
reached", it is stale local DNS on their machine, not the server. Fix: `ipconfig /flushdns`, or test
on phone mobile data.

**Production is synced to the 31 Aug release.** Marketing, tracking, privacy, terms and customer login
all return HTTP 200 on `track.techengysolutions.com`; staff and control login also return HTTP 200.
All five portal folders carry the same compiled build manifest.

## 3. Roles

- **system_admin** — Techengy owner. All companies, create companies + staff, preview any staff or
  customer interface, manage the WhatsApp connection.
- **company_admin** — a shipping company's administrator. Importers, packages, batches, loading
  schedules, team, company branding, notification log.
- **china_warehouse** — receives packages in China (tracking number, weight, dimensions, photos),
  creates batches and loading schedules.
- **ghana_operations** — Ghana-side status handling.
- **Customers (importers)** — identify themselves by phone number or company-issued special ID, then
  use a personal **4–8 digit PIN**. One-time codes are used for first-time setup and can move to
  WhatsApp when that optional channel goes live.

## 4. Server facts

- **Host:** InterServer, control panel **DirectAdmin** — `https://vda7500b.trouble-free.net:2222`
- **Main domain:** `techengysolutions.com`
- **Application code (all portals share it):** `/home/techengy/domains/spanhaul.techengysolutions.com/app`
  (relocated from `cargo.…/app` on 2 Sep 2026 — see §30).
- Each portal subdomain has its own `public_html` with an `index.php` front controller that boots
  that shared app, plus `build/` (one Vite build shared by every portal).
- **Database (MySQL):** host `localhost`, db `techengy_cargo`, user `techengy_cargo_app`
- **Secrets live only in the server `.env`.** Never copy APP_KEY, the DB password, Meta tokens or the
  webhook verify token into chat, documents or Git.
- `bootstrap/app.php` selects the right `public_html` per host automatically.
- Portal hostnames come from `config/portals.php` (owner / staff / customer / legacy / old), overridable
  with `PORTAL_LEGACY_DOMAIN` and `PORTAL_OLD_DOMAIN` in `.env`.

**✅ `cargo` retired 2 Sep 2026 (§30).** The app was relocated first; `cargo.techengysolutions.com`
now 301-redirects to the service address. The owner may delete the subdomain in DirectAdmin
whenever convenient — nothing references it any more.

## 5. Development environment (this sandbox)

The sandbox is wiped between sessions. PHP, Composer, `vendor/`, `node_modules/`, `public/build/`
and the Git remote config all have to be restored each time:

```bash
# 1. PHP + extensions
sudo apt-get update && sudo apt-get install -y \
  php-cli php-sqlite3 php-mbstring php-xml php-curl php-zip php-bcmath php-intl php-gd php-dom

# 2. Composer (not preinstalled)
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer

# 3. App dependencies
cd ~/spanhaul
composer install
npm ci
npm i jsdom --no-save      # only needed for the render/link checker

# 4. Git remote (.git/config is NOT persisted)
# Access must first be granted by the owner as a collaborator or per-machine deploy key.
git remote add origin git@github.com:techengysolution/Cargobridge-now-Spanhaul.git
chmod 600 ~/.ssh/spanhaul_dev_20260902        # snapshot restores reset key permissions
# Server SSH uses the NEW key (old exposed key was removed from the server 2 Sep 2026, §30).
git config core.sshCommand "ssh -i ~/.ssh/spanhaul_dev_20260902 -o IdentitiesOnly=yes"
# GitHub still accepts the OLD key (spanhaul_release_20260831) until the owner swaps the
# deploy key in GitHub settings (§30). Keep the old private key until that swap is done,
# then use the new key for git as well and delete the old one.

# 5. Verify — build MUST come before the tests, or 30 tests fail on a missing Vite manifest
npm run build
php artisan test                  # expect: 205 passed (1389 assertions)
node preview/render-check.mjs     # expect: 167/167, 152 links, 0 dead
```

Both checks are real and both currently pass. **Do not report work as done without running them.**

⚠️ **Two traps that have each bitten this project twice:**

1. **`npm run build` must run before `php artisan test`.** Without `public/build/manifest.json`
   roughly 30 tests fail with "Vite manifest not found".
2. **The sandbox half-restores `vendor/`.** It comes back missing some packages' `dist/` folders —
   `tightenco/ziggy` loses `dist/route.umd.js`, and exactly one test fails:
   `AuthenticationTest > login screen can be rendered`, with a 500. That is not a code bug. Fix:
   `rm -rf vendor && composer install`. Composer itself is usually gone too and must be reinstalled.

Also: `git remote -v` comes back empty every session, and the local branch can be behind GitHub.
Always `git fetch origin` and compare `git rev-parse --short HEAD refs/remotes/origin/main` before
committing, or work will be duplicated.

3. **Only two stylesheets are loaded: `app.css` and `public-site.css`.** `product.css`, `portals.css`
   and `production.css` are orphans — nothing imports them, so styles appended there never reach the
   browser. On 29 Aug the control-portal styles went into `product.css` and shipped invisible; the
   pages worked but rendered with squashed labels (the user's screenshot proved it). The styles now
   live in `app.css`, and `preview/render-check.mjs` has a guard that fails the check if a class the
   owner pages rely on is missing from the loaded stylesheets. Never style by editing an orphan file.

## 6. Deploying to production

Pattern: build a ZIP containing `apply.php`, `check.php`, `build/` and the changed `app/` files;
upload to a portal's `public_html`; extract; open the installer **once**. The installer loops the five
portals (control, staff, track, spanhaul, cargo), rewrites each `index.php` front controller, runs
`artisan migrate --force`, clears Laravel caches, then deletes itself.

The exact URLs, confirmed against the live server on 29 Aug 2026:

| | |
|---|---|
| Extract the ZIP into | `/home/techengy/domains/spanhaul.techengysolutions.com/public_html/` |
| Installer | `https://spanhaul.techengysolutions.com/website-redesign/apply.php` |
| Read-only status check | `https://spanhaul.techengysolutions.com/check.php` |

⚠️ **`apply.php` executes the moment it is opened — including by `curl`.** It cannot be inspected
over HTTP first. On success it deletes its own folder, so a second request returns 404; that 404 is
the success signal, not a failure. Verify with `check.php` and by looking at the site, never by
re-loading the installer.

`spanhaul.techengysolutions.com/` redirects to `track.techengysolutions.com`, so the deployed assets
are read from `https://track.techengysolutions.com/build/...`. The live `build/manifest.json` is the
fastest proof of which build is deployed — check whether a page's entry exists in it.

Current package: **`~/Spanhaul-Release-2026-08-31.zip`** — built from tested release code `52d35d1`.
SHA-256: `d56a876b7d9d812bd6b573cadd4533a460738ab9f41bd658709e75aa127b8054`.
It contains the complete compiled frontend, 96 changed source/runtime files, the safe installer and
the read-only check page (202 files total, 1.7 MB). It includes the public redesign, PIN flow,
consolidations and billing work, corrected mobile logo/auth layout, package CSV export and all pending
migrations since `ed46cca`. The archive was checked for secrets and databases and every PHP file
passed syntax validation. Opening `apply.php` copies the build to all five portals, copies the app
files, runs `artisan migrate --force`, clears Laravel caches and deletes the public installer folder.

The release was applied successfully on 31 Aug 2026. Before deployment, a private database dump was
written to `app/storage/app/deployment-backups/before-release-20260831-215953.sql`; the installer also
made its per-file rollback backup. The refreshed local ZIP has the same application/build payload as
the deployed release and an updated read-only checker.

The old `set-domains.php` step is no longer required: all public, staff and control routes resolve on
the intended hosts and `spanhaul.techengysolutions.com` redirects correctly to the tracking portal.

To choose which app files go into a package:

```bash
git diff --name-only ed46cca..HEAD \
  | grep -v "^preview/\|^DESIGN-HANDOVER.md\|^deploy/\|^docs/original-requirements/\|^vite.preview.config.js$"
```

## 7. Meta / WhatsApp state

| Thing | Value |
|---|---|
| Meta app name | **CargoBridge** (needs renaming to match Spanhaul — see §9) |
| App ID | `2247644386056366` |
| WABA | `95410461051418` |
| Test sender number | `+1 (555) 203-2570` |
| Phone Number ID | `1294463440397489` |
| App mode | **In development** |
| Webhook callback | `https://spanhaul.techengysolutions.com/webhooks/whatsapp` |
| Webhook verify token | Stored only in the production `.env` (do not copy into docs) |

The webhook route is **host-agnostic and signature-verified**, so it works on both cargo and spanhaul
during the switchover.

**Current mode: simulation.** `NOTIFICATION_SIMULATION=true` — notifications are logged in the app,
not sent. `CUSTOMER_OTP_PREVIEW=true` — customer login codes show on screen.

**The user was mid-way through Meta "Step 2 — Production setup".** The "Configure Webhooks" card
showed as complete but still pointed at the cargo URL. Remaining:

1. Expand **Configure Webhooks**, set the callback URL and verify token from the table above, and
   confirm `messages` is subscribed.
2. **Add payment** method.
3. **Send test message** and confirm receipt.
4. Switch the app to **Live** mode.
5. Create and get approval for the `cargobridge_login_code` and `shipment_update` templates.
6. Obtain a permanent system-user access token (the current one is temporary).
7. Turn off simulation from the owner's WhatsApp page in the control portal.

**The "2 numbers / 20 numbers" limit is a SENDER limit only.** Recipients and shipping companies are
unlimited. Company-owned numbers need Tech Provider status — see §8.

## 8. Tech Provider track — PARKED

Goal: each shipping company connects **its own** WhatsApp number via Embedded Signup.

**Status: waiting.** The user is still obtaining the business registration certificate, and Meta
requires Business Verification before App Review can even start.

Full requirements, including the Ghana-specific blockers, are in
**`~/Spanhaul-Tech-Provider-Requirements.md`**. Three blockers found on 29 Aug:

1. **Resolved 31 Aug:** the public privacy policy is live at `track.techengysolutions.com/privacy`.
2. `techengysolutions.com` presents Techengy as a building-materials / smart-home / solar company with
   no mention of software. Meta reviewers compare the website against the app.
3. The Meta app is still named CargoBridge, and clients see that name during sign-up.

## 9. Things that must NOT be renamed

- `WHATSAPP_TEMPLATE_LOGIN_CODE = cargobridge_login_code` — the template is registered with Meta under
  this exact name. Renaming it breaks login codes.
- Artisan commands `cargobridge:apply-update`, `cargobridge:create-admin`, `cargobridge:loading-reminders`
  — safe to rename in principle, but any DirectAdmin cron already configured with the old name will
  stop working. Rename together with the cron entry, or not at all.

## 10. Outstanding server-side work

- [x] Apply the complete 31 Aug release (public redesign, PIN flow, staff export and mobile fixes).
- [x] Portal-domain setup verified; the obsolete `set-domains.php` step is no longer required.
- [x] **Scheduler (cron) repaired 2 Sep 2026 (§29).** It existed but pointed at
      `/usr/local/php83/bin/php` while Composer requires ≥ 8.4.1, so every tick
      fataled. Now `/usr/local/php84/bin/php … artisan schedule:run`; verified
      running from `storage/logs/scheduler.log`.
- [x] **Backups automated 2 Sep 2026 (§29).** `~/scripts/spanhaul-backup.sh`:
      daily 02:25 DB dump (14 kept), weekly Mon 03:40 `storage/app` + `.env`
      (8 kept) into `~/backups/spanhaul/` (mode 700).
- [ ] Turn off `CUSTOMER_OTP_PREVIEW` when WhatsApp goes live.

## 11. Control portal: what was added on 29 Aug 2026

`docs/CONTROL-PORTAL-AUDIT.md` records the audit that prompted this work and is now marked
addressed — all four batches are done. Summary of what exists now:

**Pages that did not exist before**

| Route | Page | Purpose |
|---|---|---|
| `owner.staff.index` | All staff | Every staff account across every company, filterable |
| `owner.shipments.index` | All shipments | Every air/sea batch platform-wide, filterable |
| `owner.reports.index` | Reports | Volume per company per month **and** revenue/renewals |
| `owner.search` | Search | Platform-wide: tracking number, mark, importer, company, staff |
| `owner.activity.index` | Activity log | Who changed what in the control panel |
| `owner.companies.edit` | Company edit | Correct contacts, plan, staff allowance after creation |
| `owner.billing.show` | Company billing | Subscription + recorded payments |

**Capabilities added**
- Company editing (`OwnerCompanyController::edit` / `update`).
- Subscriptions and payments: `company_subscriptions`, `payments`, migration
  `2026_08_29_000100_add_billing_and_activity_log.php`. Payments are **voided, never deleted**.
  Billing state (`paid` / `due_soon` / `overdue`) is derived, never stored.
- Audit trail: `activity_logs`, written by `App\Services\ActivityLogger`. It swallows its own
  failures so logging can never break the action being logged.
- Company logos and brand colours now appear in the control portal (`Components/CompanyLogo.jsx`).
- Staff and importer lists paginate instead of silently truncating at 20 and 12.
- Platform health is **measured**: database, WhatsApp credentials, simulation mode, OTP preview,
  queue staleness, failed jobs. It used to be hardcoded to "Operational".
- Password minimum is 12 characters for both create and reset (it was 12 then 8).
- Working global search with ⌘K, working plan/status/method/role filters, working pagination.

**Deliberately removed rather than wired up**
- The topbar notification bell — there is no notification feed, so it would have stayed dead.
  The render checker asserts it stays gone.

**Gotchas found while building this (do not re-break them)**
- Laravel's `route()` **drops extra query params** unless they are inside the parameters array:
  `route('x', $model, ['page' => 2])` → no query string, but `route('x', [$model->id, 'page' => 2])`
  works. This silently broke pagination in tests.
- Paginating two lists on one page needs `Paginator::currentPageResolver()`. The query builder
  slices using the **default** `page` name regardless of the custom name passed to `paginate()`, so
  a custom-named page returns page 1's rows while claiming to be on page 2.
  `currentPageResolver()` accepts only a Closure — it cannot be reset to `null`.
- Reports group by month with `DATE_FORMAT` on MySQL and `strftime` on SQLite
  (`OwnerReportsController::monthExpression`). Hardcoding either one breaks the other environment.

## 12. Consolidations — grouping packages into one CBM charge (30 Aug 2026)

Business rule from the owner: an importer's several packages may travel and be
**billed as one big package**, priced by cubic metre (CBM). Companies may or may
not consolidate — it is always their choice.

How it works:

- Staff select packages on the Packages page and press **"Group as one"**.
- All selected packages must belong to **one importer** and to **no other
  consolidation**; unidentified cargo cannot be grouped.
- The consolidation's volume is the sum of the members' carton volumes
  (`length_cm × width_cm × height_cm ÷ 1,000,000 × cartons`, exposed as the
  `Package::cbm` attribute). A measured figure can override it; **Recompute
  volume** restores the carton math.
- Charge = volume × rate per CBM, overridable with an agreed price. Currency is
  GHS or USD here — this is the company charging its *importer*.
- Packages keep their own tracking numbers and statuses; the consolidation only
  adds the billing layer. **Ungroup** deletes the group and frees the packages.
- Routes live on the staff portal under `/consolidations`
  (`ConsolidationController`, pages `Consolidations/Index` + `Show`, migration
  `2026_08_30_000100_create_consolidations`).

**Company billing is USD.** `OwnerBillingController` forces `currency = 'USD'`
for subscriptions and payments, whatever the form sends — the owner's instruction
of 30 Aug 2026. The Billing page shows a disabled "USD — US dollar" field.

**Paystack** (importer and company payments) is agreed as a *later* step; nothing
is built for it yet. When it lands, the consolidation charge and the subscription
amount are the two things it will collect.

## 13. One status vocabulary + Packages screen fixes (30 Aug 2026)

The owner spotted that the control portal and the staff portal showed
**different status words for the same situations**. True: the owner's All
shipments page had made-up statuses (`arrived`, `cancelled`), the staff
Packages tabs showed only four package statuses, and old seed data used
`awaiting_consolidation` / `assigned_to_shipment` while the workflow used
`loaded_for_shipment` / `departed_china`.

Now there is one vocabulary, defined once per model:

- `Package::STATUSES` — package_expected, received_verified_china,
  loaded_for_shipment, departed_china, in_transit, arrived_ghana,
  customs_clearance, ready_for_collection, delivered. Plus
  `Package::EXCEPTION_STATUSES` — unidentified_package,
  discrepancy_reported, damaged_package.
- `ShipmentBatch::STATUSES` — draft, open_for_assignment, scheduled, loading,
  loaded, departed_china, in_transit, arrived_ghana, customs_clearance,
  released, closed.

Every screen reads from these. Migration `2026_08_30_000200` rewrites the two
old package statuses already in the database. History rows keep their original
wording on purpose (they are a diary).

Packages page, staff portal:

- **Registered** and **Received** date columns added to the table.
- The old **Filters** button did nothing (same dead-control class as before).
  It is now a working filter bar: status (full list), method, registered
  from/to dates, and a clear chip. Controller keys: `status`, `method`,
  `from`, `to`.

Consolidations enforce the owner's rule: all grouped packages must be at the
**same status** — different statuses means different journeys, not one
consolidation.

## 14. Importers own expected-package registration (30 Aug 2026)

The owner restated the business flow: an importer orders goods to a shipping
company's China warehouse address, then registers the expected package
(tracking number, mark, description — **no supplier field**) in their own
portal. The company's warehouse receives against that registration; cargo
that arrives unregistered becomes unidentified and is matched by mark.

The staff portal therefore **cannot create expected packages** any more:
`packages.create` / `packages.store` routes, `PackageController@create/@store`,
`Packages/Create.jsx` and both "Register package" buttons are deleted. The
importer form never had a supplier field. The `supplier` column remains in
the database, nullable and unused.

## 15. Automatic per-company shipping marks (30 Aug 2026)

The owner described the traditional practice: a company hands each importer a
mark of their own — the person's name plus a unique number — attached to the
warehouse address. Spanhaul now does this automatically:

- `customers.shipping_mark` (migration `2026_08_30_000300`) is generated in a
  `Customer::creating` hook: upper-cased name + a company-unique suffix
  (`AMA BOATENG-021`). Every creation path gets one, and the migration
  back-filled importers who already existed.
- The same person at a different company gets a **different** mark, because
  customer records (and therefore marks) are per company.
- The importer portal shows the mark on each company's warehouse card and the
  copy button puts `Shipping mark: …` as the first line of the copied address.
- Receiving matches a pasted mark against the registered mark first, then the
  old code/name fallbacks.

## 16. In-app updates now, WhatsApp later (30 Aug 2026)

Owner decision: the app carries updates for now; WhatsApp is linked later.
Consequences already built:

- The importer dashboard has an **Updates** section listing every message the
  system generated for them (`notifications.rendered_message`, newest first,
  with the package reference and date) — the exact text WhatsApp will one day
  carry. `CustomerPortalController@dashboard` sends it as the `updates` prop.
- The owner health board treats this as the **normal** state: "Updates
  channel — in the app for now", "WhatsApp link — not linked yet". Neither is
  a warning any more. The only warning left in that group: login codes still
  on screen *after* WhatsApp goes live (simulate off + preview on).
- Linking WhatsApp later needs no importer-side change: credentials on the
  WhatsApp page, webhook pointed at spanhaul, flip to live, switch the OTP
  preview off.

## 17. Fully functional without WhatsApp (30 Aug 2026)

Owner decision: the product must run 100% without WhatsApp; WhatsApp is an
optional link added later. Implemented consequences:

- The login code's channel is decided by `CustomerPortalController::
  whatsappIsLive()` = (simulation off) AND (credentials configured). While it
  is not live, the code is flashed to the session and shown on the verify
  screen, the notification row is stored with `channel = 'app'` and
  `delivery_status = 'delivered'`, and the status message says the code is on
  the next screen. Once live, codes move to WhatsApp and the on-screen copy
  disappears (unless `CUSTOMER_OTP_PREVIEW` forces it for testing).
- The login page is channel-aware (`whatsappLive` prop) and tells first-time
  visitors to ask their shipping company for the invite link — that link
  (`/join/{company}`) is what ties a phone number to a company, which is how
  an importer "faces" their exact shipping company after login.
- The Updates feed excludes `customer_login_code` rows; it is a cargo feed.

## 18. Importer protection: PIN + remembered device (30 Aug 2026)

The owner asked: if someone merely knows an importer's phone number, can they
open the account? With on-screen codes they could — so the model changed:

- Importers choose a **personal PIN (4–8 digits)** when they join (invite
  link). `customers.pin_hash`, stored hashed.
- While WhatsApp is off, a PIN-protected account gets **no on-screen code**:
  the verify page shows a PIN form. Codes remain only for first-time setup
  (staff-added importers, who are forced to choose a PIN before the dashboard)
  and for the WhatsApp era. Five wrong PINs lock attempts until a fresh
  request; staff can set a new PIN (Customers page → Set PIN).
- **Remember device:** a 30-day encrypted `importer_remember` cookie restores
  the session, so returning importers don't sign in every visit.
  `EnsureCustomerAuthenticated` decrypts it defensively (the pipeline wraps the
  value as `hash|payload`; take the part after the last pipe).
- One phone number at several companies already worked and stays: one login
  opens every company that phone is linked to.

Tests: `tests/Feature/CustomerProtectionTest.php` (8 tests).

## 19. Special IDs, smart invite links, company switcher (30 Aug 2026)

The owner asked for per-company "special IDs" and a recent-companies list.
Implemented in the strongest form of the idea:

- The **special ID already existed**: it is the auto-generated shipping mark
  (`customers.shipping_mark`). The login page now accepts **phone number OR
  special ID** (`CustomerPortalController::resolveIdentifier`); the ID only
  finds the account — the PIN remains the sole secret.
- **Invite link with an existing account:** if the phone already has a PIN,
  the join form asks the PIN to confirm, links the new company (copying the
  PIN hash), and signs the importer straight into the dashboard. Wrong PIN
  links nothing.
- **Company switcher:** one login opens every linked company; a chip bar on
  the dashboard ("Viewing: All companies / A / B", recent first via session
  `customer_recent`) focuses one company without re-logging
  (`POST customer.focus`, 403 for unlinked companies). Dashboard packages,
  updates and metrics filter by the focus.

Tests: `tests/Feature/CustomerAccessModelsTest.php` (5 tests).

## 20. Other things worth knowing

- `vite.config.js` targets **es2015** so old Android phones in Ghana can run the app. Do not raise
  this target without a reason; a modern build produced a white screen on the user's phone.
- `Auth/Login.jsx` uses a **native full-page POST** rather than an Inertia submit, because the Inertia
  version appeared to do nothing until the page was reloaded.
- `preview/render-check.mjs` now covers the control portal as well as the public pages, and asserts
  that sidebar items are real `<a>` links — that is the check that would have caught the original
  dead menu items.

## 21. Workspace contents

```
/home/user/spanhaul/
├── .git/                             ← history restored from the supplied Git bundle
├── HANDOVER.md                       ← this file; current source of truth
├── app/ + routes/ + database/        ← Laravel application and tests
├── resources/                        ← React pages, shared UI and loaded CSS
├── preview/                          ← real-component browser preview + render checker
├── deploy/                           ← one-time server installer scripts
└── reference/                        ← supplied brand sheet, logo and handover references
```

The 79 MB Drive archive is **not** kept locally. Only the working source, Git metadata and small
reference files were retained; `vendor/`, `node_modules/` and `public/build/` are generated and
excluded from persisted snapshots. This keeps the persistent project at roughly 9 MB while still
allowing dependencies and builds to be recreated for testing.

The repository history was restored from `cargobridge-commits.bundle`; the recovered baseline is
commit `ef2406a` (brand sheet v1.0). The remote URL and all supplied credentials were deliberately
left out.

## 22. Brand sheet v1.0 applied (31 Aug 2026)

The designer's `reference/Spanhaul-Brand-Sheet.html` is the brand source
of truth: the "Span" mark (origin block, S-route, arrival arrow), lockups,
palette, Space Grotesk + Inter (SIL OFL), stamp, favicon set, do/don't, voice.

Applied in the product:
- `resources/js/Components/SpanhaulLogo.jsx` — generated verbatim from the
  sheet's SVG paths (regenerate from the sheet, never hand-edit):
  `SpanhaulMark`, `SpanhaulSidebarLockup` (owner/staff sidebars via the
  `ProductUI` Logo) and `SpanhaulHorizontalLockup` (public site and customer
  auth via `PublicSite`'s logo).
- `app.blade.php` loads Inter + Space Grotesk (swap to self-hosted woff2 when
  available); `app.css` / `public-site.css` set the families.
- `reference/Spanhaul-Brand-Preview.html` shows the mark as applied.

Still to do: self-hosted font files; new favicon binary on the server.

## 23. Security reminders

- Never share: `.env` contents, DB password, APP_KEY, Meta access token, App Secret, verify token,
  GitHub or Facebook passwords.
- Passwords are stored hashed. Staff and customer credentials can be **reset**, never revealed.
- The GitHub repo stays **private**; deploy keys are created per use.
- Customer OTP codes are hashed; `CUSTOMER_OTP_PREVIEW` must go back to `false` at go-live.

**Protecting the product from being replicated (owner asked 30 Aug 2026):**
no technical measure stops another developer writing similar software — the
real shields are: (1) copyright on this codebase (repo stays private; anyone
with access signs confidentiality terms), (2) trademark the Spanhaul name and
logo with the Registrar General, (3) the backend never leaves the server —
only compiled JS/CSS is public, so guard DirectAdmin and deploy keys, rotate
them when anyone leaves, (4) the durable moat is data and relationships: the
companies, their importers, marks and history cannot be copied, and neither
can trust or speed of improvement. Obfuscating frontend code buys almost
nothing; skip it.

## 24. Working with this user

- Non-technical. Explain in plain English, one step at a time. If they say "come again", re-explain
  more simply — not more thoroughly.
- Standing instruction: **"This must be a complete working environment, not a prototype. No links
  that just won't do anything — make everything work."**
- Standing instruction: **keep this handover updated** so the project can be passed on at any time.
- Ghana-first, world-later. Keep the "China · Ghana" framing.

## 25. Public website design takeover (31 Aug 2026)

The public-site design is now under active ownership in this workspace. The first takeover pass kept
the strong navy/gold visual system and repaired the parts where the website no longer matched the
actual product:

- Removed a source-code comment that was visibly rendering above the live marketing header.
- Reframed the hero around the brand promise: **“One span. Every carton. Both shores.”**
- Replaced unconfirmed transit-day claims with company-published batch timing.
- Replaced obsolete “passwordless WhatsApp” promises with the real phone/special-ID + PIN flow.
- Redesigned the customer identifier field so a special ID can actually be typed; the old `tel` input
  and fixed `+233` prefix made that confusing or impossible on a phone keyboard.
- Made PIN and one-time-code verification screens describe the correct channel and state.
- Corrected the public tracking rail so Ghana arrival/customs is not labelled “In transit”.
- Updated privacy and terms copy for PIN hashes, remembered devices, in-app updates and optional
  WhatsApp delivery.
- Changed the document-title fallback from “Laravel” to “Spanhaul”, consolidated duplicate font
  requests, and aligned all UI typography to Inter + Space Grotesk.
- Fixed the mobile menu CTA styling and the duplicate preview-route warning.

Preview: `npm run preview` (the bottom switcher includes marketing, tracking, found/not-found,
customer login, PIN, code verification, legal states and the staff package list).

The reviewed redesign was deployed to production on 31 Aug 2026. A live Chromium audit then passed
15/15 public page/viewport combinations at 320, 390 and 1,280 pixels.

## 26. Git access and developer onboarding

Merged from the owner's additional handover on 31 Aug 2026. The source of truth is the private repo:

- SSH: `git@github.com:techengysolution/Cargobridge-now-Spanhaul.git`
- HTTPS: `https://github.com/techengysolution/Cargobridge-now-Spanhaul.git`
- Primary branch: `main`

GitHub moved the repository from the old `cargobridge-platform` address on 31 Aug 2026. Do not put
the old URL back; GitHub currently redirects it, but new clones and remotes must use the address above.

**Preferred access for a developer:** the owner adds that developer as a GitHub collaborator. The
developer accepts the invitation and uses their own GitHub account and SSH key or personal access
token. Never share another person's private key.

**Access for a deployment machine:** create a separate GitHub deploy key for that machine. Grant
write access only when the machine genuinely needs to push. Rotate or remove the key when the machine
is retired.

After cloning, follow §5 to install dependencies, build and run both test suites. Never commit `.env`,
private keys, database copies, production logs or customer exports. The owner approved pushing and
deploying the reviewed redesign on 31 Aug 2026. This workspace deliberately stores no GitHub or
server credential; configure a fresh per-machine key before pushing or deploying.

## 27. Mobile and package-export release (31 Aug 2026)

Release code commit: `52d35d1`.

This follow-up closes two owner-reported defects and one related mobile layout defect found during the
full responsive review:

- The public horizontal logo had applied the designer’s wordmark translation twice. The lettering was
  pushed outside its SVG viewport, leaving a clipped mark on the tracking header and footer. The
  lockup now renders correctly at desktop and phone widths.
- Customer authentication could become wider than a 320 px phone because the grid item retained its
  intrinsic minimum width. The phone/PIN/code panel is now constrained to the viewport.
- The staff Packages **Export** control is now a real download link. It exports every row matching the
  current search, status, method, owner and registration-date filters as UTF-8 CSV. The export is
  tenant-isolated, streams in chunks for large lists, opens cleanly in Excel, and neutralises
  spreadsheet-formula prefixes in user-entered fields.
- A latent error on the staff package-detail page was repaired by injecting its request dependency.
- The local preview now includes the staff package list and correctly loads the legal-page components.

Validation for this release: production build passed with 2,830 modules; component/link checker
passed 167/167 with 152 links and 0 dead; backend suite passed 205 tests with 1,389 assertions; and a
real Chromium audit passed all 50 combinations of ten key page states at 320, 360, 390, 768 and 1,280
pixel widths.

## 28. Design takeover, day one (2 Sep 2026)

A new developer session took over ownership of the public website design from the Drive
handover folder. Everything in that folder opened and downloaded cleanly (playbook, brand
sheet, brand preview, design brief, tech-provider requirements, handover zips, the workspace
snapshot and the Git bundle). Nothing was unreadable.

**Connections restored and verified:**
- GitHub deploy key `.ssh/spanhaul_release_20260831` authenticates as the repo; remote
  re-added; `origin/main` = local HEAD = `8ba90b1` (in sync).
- Server SSH works with the same key: `techengy@209.159.152.235` (home listing verified).
- Environment rebuilt per §5: PHP 8.4.24, Composer 2.10.3, `composer install`, `npm ci`,
  `npm run build`; `php artisan test` → **260 passed (1960 assertions)**;
  `node preview/render-check.mjs` → **222/222 checks, 290 links, 0 dead**.

**Visual audit (headless Chromium, live site, 320–1280 px):** home/tracking, about, pricing,
contact, for-shipping-companies, privacy all render correctly on a fresh fetch.

**Owner's phone screenshot** (`docs/owner-phone-screenshot-2026-09-02.jpg`, taken 01:04 on
2 Sep) shows the sales-contact heading dark-on-dark. Fresh renders at 320/360/390/412/480/760/1280
do **not** reproduce it: the phone was showing a cached copy of the pre-31-Aug layout. HTML is
served `cache-control: no-cache` and assets are hashed with long max-age, so a normal reload
picks up the current build. No code change was needed for that symptom; if it ever reappears,
reload once or clear site data on the phone.

**Real defect found and fixed (`resources/css/public-site.css`):** the gold brush stroke behind
`.cb-mark` headlines was an absolutely-positioned `::after`; whenever the highlighted phrase
wrapped onto two lines (pricing + contact heroes at phone/tablet widths) it collapsed into a
stray tick after the last word. Replaced with a per-line background using
`box-decoration-break: clone`, which paints the stroke under every wrapped line and is identical
on one line. Verified visually at 390/760/1280. The same pass gave `.cb-quote-card h2` the display
face and a 1.18 line-height (it had inherited body leading, leaving an airy gap on phones).
After the change: `php artisan test` 260 passed; render-check 222/222.

**Security repeat (unresolved since §0):** the shared Drive folder still publicly exposes the
private SSH key and the production `.env`. Make the folder private and rotate that deploy key and
the `.env` secrets. This session used the key only to verify access, as the owner directed.

**Storage:** the Drive staging archives (≈45 MB) were deleted after extraction; unique items were
kept as `docs/Spanhaul_Digital_Marketing_and_Sales_Playbook.docx` and the owner screenshot.
`vendor/` is removed at session end and restored with `composer install` (see §5) to keep the
persisted workspace small.

## 29. Server operations pass (2 Sep 2026)

Done over SSH with the deploy key, in the same session as §28.

**Scheduler was broken in production.** The crontab line existed but called
`/usr/local/php83/bin/php`; the app's Composer platform check requires ≥ 8.4.1, so
every minute's tick died with a fatal error (a 4 MB `storage/logs/scheduler.log` of
stack traces). Queued notifications, loading reminders, self-applying updates,
pruning and the health monitor were all dead. Fixed by switching the cron line to
`/usr/local/php84/bin/php`; the next automatic tick logged DONE for apply-update,
queue drain and monitor.

**Backups automated.** New `~/scripts/spanhaul-backup.sh` (mode 700): reads DB
credentials from the app `.env` on the server only, `mysqldump --single-transaction
--quick --no-tablespaces` piped through gzip to `~/backups/spanhaul/db/` (14 daily
kept), and a weekly tar of `storage/app` + `.env` to `~/backups/spanhaul/files/`
(8 kept). Cron: `25 2 * * *` db, `40 3 * * 1` files, logged to
`~/backups/backup.log`. First run verified: 31 tables, gzip integrity OK. The
pre-existing `backup-enquiries.sh` (sales enquiries, 18:30 daily) was left in place.

**Spanhaul service host repaired.** `spanhaul.techengysolutions.com/public_html`
had no `.htaccess`, so the Laravel front controller never ran for any path: Meta's
webhook callback URL 404'd at LiteSpeed, and `/` served DirectAdmin's placeholder
page. Copied the standard front-controller `.htaccess` from the track portal and
retired the placeholder to `index.html.placeholder-bak`. Now `/` 302s to the
tracking portal, `/webhooks/whatsapp` answers Meta's verify handshake (challenge
echoed for the right token, 403 for a wrong one), and `check.php` + `build/`
assets still serve.

**WhatsApp go-live: server side is ready; the remaining steps are owner actions in
the Meta console** (the developer must not hold Meta credentials): in the Meta app
(still named CargoBridge, §7) — set the webhook callback
`https://spanhaul.techengysolutions.com/webhooks/whatsapp` with the verify token
from the server `.env` and subscribe `messages`; add the payment method; send the
test message; switch the app to Live; submit the `cargobridge_login_code` and
`shipment_update` templates for approval; create a permanent system-user token;
then turn simulation off from the owner WhatsApp page and, once live, also switch
`CUSTOMER_OTP_PREVIEW=false` (§10).

## 30. Secret rotation and cargo retirement (2 Sep 2026)

The publicly shared Drive folder contained the private SSH key and the production
`.env`. The owner asked for rotation. Done, server-side:

- **Server SSH key:** new keypair `spanhaul_dev_20260902` installed; the exposed
  `spanhaul_release_20260831` key was removed from `authorized_keys` and now gets
  *Permission denied*. The workspace keeps the old private key only because GitHub
  still uses it as the repo deploy key (see swap step below); delete it once swapped.
- **Database password:** reset by the owner in DirectAdmin MySQL Management and
  applied to `.env` via a server-side file (never typed into chat).
- **APP_KEY:** regenerated (`key:generate --force`). Everyone was signed out once —
  expected and intended.
- **WHATSAPP_VERIFY_TOKEN:** regenerated; the Meta verify handshake re-tested
  successfully with the new token. When the owner configures webhooks in the Meta
  console, read the current token from the server `.env`.
- **Mail:** nothing to rotate — the app uses the sendmail mailer, no SMTP password.

**Incident record (honesty):** the first rotation attempt ran `ALTER USER …;
FLUSH PRIVILEGES;` as one command. The ALTER succeeded, FLUSH failed (the app user
lacks RELOAD), and the freshly generated password died with the aborted session
while `.env` still held the old one — the site returned errors for roughly 40
minutes until the owner's DirectAdmin reset was applied. Lesson baked into future
work: change a credential and persist its replacement in the same atomic step, and
never call FLUSH PRIVILEGES with the app user.

**App relocation (owner's standing intent):** the shared application moved from
`/home/techengy/domains/cargo.techengysolutions.com/app` to
`/home/techengy/domains/spanhaul.techengysolutions.com/app`. All five portal
`index.php` front controllers, the cron line, the backup script and `check.php`
were repointed; Laravel path caches cleared; every portal re-verified 200; the
scheduler ticked from the new path; the backup script re-tested.
`cargo.techengysolutions.com/public_html/index.php` now 301-redirects to the service
address (previous version kept as `index.php.pre-move-bak`). **The owner can delete
the cargo subdomain in DirectAdmin now** — nothing references it.

**Remaining owner actions (secrets I must not hold):**
1. Make the Drive folder private.
2. Swap the GitHub deploy key — **PARKED 2 Sep 2026 by owner decision ("let's use the
   same git for now")**. When ready: GitHub → repo → Settings → Deploy keys → remove
   `spanhaul-release-2026-08-31`, add the new public key (allow write access):
   `ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIIfh9tcdHBtJfUaqeRJAfXXqenpqC+tT0jxv4JqiW3Yi spanhaul-dev-2026-09-02`
   Tell the developer once done; they will switch git to the new key and delete the
   old private key from the workspace.
3. Delete the cargo subdomain when convenient.
4. The Meta console WhatsApp steps from §29.

## 31. Prospect enquiry email (2 Sep 2026)

Owner instruction: enquiries from the live contact form must reach
`info@techengysolutions.com`. Verified true end to end: the form stores a
`SalesEnquiry`, then mails `config('marketing.sales_enquiry_recipient')`
(`SALES_ENQUIRY_TO`, defaulting to info@). A real submission through the live form
and three probes all landed in the info@ mailbox at
`~/imap/techengysolutions.com/info/Maildir/` (the account's default `~/Maildir` is a
different, dormant inbox — do not use it to judge delivery). Note for any future
mail debugging: this host stores maildir files Zstandard-compressed and has no
user-readable exim queue; judge delivery by file mtimes in the recipient's own
Maildir. Sender name was corrected from "TechEngy Cargo" to "Techengy Solutions"
(server `.env` + `.env.production.example`); sender address remains
notifications@techengysolutions.com and replies go straight to the prospect
(Reply-To). Four test messages dated 2 Sep sit unread in the info@ inbox.

## 32. Tracking copy correction (2 Sep 2026)

Owner correction: the public tracking page implied the shipping company hands the
importer a "package ID". In reality the number an importer already holds is the
**courier tracking number from the supplier or platform they bought from**; the
package ID is Spanhaul's own reference. The backend already accepted
`courier_tracking_number`, so only copy changed: tracking lead, not-found text,
sr-only label, SEO/OG descriptions and the blade fallback now say the tracking
number comes from the supplier or platform (package ID from the shipping company
still works), and the search placeholder example is `YT7939342259138`. Matching
one-liners updated on Welcome and Privacy. Render-check guards the placeholder
attribute and the lead sentence. Deployed 2 Sep: new build on all five portals +
`resources/views/app.blade.php` synced and `view:clear` run.
