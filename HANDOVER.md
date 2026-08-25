# CargoBridge — Project Handover

**Owner / operator:** TechEngy Solutions
**Product:** CargoBridge — multi-company China→Ghana shipment visibility & customer communication platform
**Handover date:** 25 August 2026
**Status:** Live on production subdomains (test/simulation mode for WhatsApp), source in Git, full workflow test in progress

> This is the **operations handover** — the current state of everything and how to run it.
> For the full product definition, roles, data model and long-term roadmap see
> `docs/PRODUCT-AND-DEVELOPER-HANDOVER.md` (deep-dive, dated 18 Aug 2026).

---

## 1. Live addresses

| Address | Who uses it | Status |
|---|---|---|
| `https://control.techengysolutions.com/login` | TechEngy owner (platform admin) | ✅ Live |
| `https://staff.techengysolutions.com/login` | All shipping-company staff | ✅ Live |
| `https://track.techengysolutions.com` | Customers + public tracking | ✅ Live |
| `https://cargo.techengysolutions.com` | Legacy — redirects to `track`; **Meta webhook lives here** | ✅ Live (302) |
| `https://github.com/techengysolution/cargobridge-platform` | Private source repository | ✅ Up to commit `30b3062` locally |

## 2. Who's who (roles)

- **system_admin** — TechEngy owner. Sees all companies, creates companies + staff, previews any staff/customer interface, manages WhatsApp connection.
- **company_admin** — shipping company administrator. Customers, packages, batches, loading schedules, notification log.
- **china_warehouse** — receives packages in China (scan tracking number, record weight/dims), creates batches & schedules.
- **ghana_operations** — Ghana-side status handling.
- **Customers** — log in by **phone OTP** (WhatsApp code when live; on-screen code while in test mode). No passwords for customers.

## 3. Hosting & server facts

- **Host:** InterServer, control panel **DirectAdmin (Evolution)** — `https://vda7500b.trouble-free.net:2222`
- **Main domain:** `techengysolutions.com`
- **Application code:** `/home/techengy/domains/cargo.techengysolutions.com/app` (Laravel 12 + Inertia + React)
- **Each portal subdomain** (`control`, `staff`, `track`) has its own `public_html` containing:
  - `index.php` — small front controller that boots the shared app
  - `build/` — the compiled frontend files (one Vite build shared by all portals)
- **Database (MySQL):** host `localhost`, db `techengy_cargo`, user `techengy_cargo_app` (full access)
- **Secrets** (DB password, APP_KEY, Meta tokens) live **only** in `/home/.../app/.env` — never copy them into documents, chats or Git.
- `bootstrap/app.php` picks the correct `public_html` per subdomain host automatically.

## 4. Meta / WhatsApp state

- Meta app: **CargoBridge** (App ID `2247644386056366`), WABA `95410461051418`, test phone-number ID `1294463440397489`
- Webhook verified & subscribed to `messages` at `https://cargo.techengysolutions.com/webhooks/whatsapp`
- Test sender `+1 (555) 203-2570`; `hello_world` test message delivered ✅
- **Current mode: test/simulation.** `NOTIFICATION_SIMULATION=true` — notifications are logged in the app, not sent. Customer login codes show on screen (`CUSTOMER_OTP_PREVIEW=true`, enabled 25 Aug via `deploy/enable-otp-preview.php`).

### Still needed before live WhatsApp
1. Permanent system-user access token (current one is temporary).
2. Dedicated production sender number.
3. Create & get approval for templates `cargobridge_login_code` and `shipment_update`.
4. Payment method added in Meta Business Manager.
5. Set `NOTIFICATION_SIMULATION=false`, `CUSTOMER_OTP_PREVIEW=false` (a switch script can do this).
6. Controlled live test, then activate from the owner WhatsApp page.

## 5. Scheduler (cron) — NOT YET CONFIGURED

Laravel schedule must run every minute. DirectAdmin → Cronjobs → every minute:

```
<PHP_PATH> /home/techengy/domains/cargo.techengysolutions.com/app/artisan schedule:run >> /home/techengy/domains/cargo.techengysolutions.com/app/storage/logs/scheduler.log 2>&1
```

The exact `<PHP_PATH>` was printed by the `enable-otp-preview.php` page when it ran (e.g. `/usr/local/php83/bin/php`). What the scheduler does: drains queued notification jobs every minute (`queue:work --stop-when-empty`) and sends loading-cutoff reminders hourly (`cargobridge:loading-reminders`).

## 6. What was changed on 25 Aug 2026

1. **Full workflow test started** — guide in `TEST-CHECKLIST.md` (Parts A–F: company → staff → package → receive → batch → schedule → customer OTP → public tracking).
2. **Password visibility toggle** 👁 — every password field in all portals has a show/hide eye button (new `resources/js/Components/PasswordInput.jsx`). Deployed via `CargoBridge-Password-Visibility-Update.zip` + `deploy/apply-frontend-update.php`.
3. **OTP preview switch** — `deploy/enable-otp-preview.php` set `CUSTOMER_OTP_PREVIEW=true` so customer login codes display during testing.
4. Committed locally: `30b3062 Add password visibility toggle to all password fields` (push to GitHub pending new access key).

## 7. How updates are deployed (established pattern)

Small self-deleting PHP scripts are uploaded to `cargo.techengysolutions.com/public_html`, extracted from a ZIP, opened once in the browser, then clean themselves up:

| File | Purpose |
|---|---|
| `deploy/setup.php` | Original installer (migrate fresh, write .env) |
| `deploy/repair-key.php` | Generate missing APP_KEY |
| `deploy/final-repair.php` / `repair-subdomain-deployment.php` | Subdomain bootstraps |
| `deploy/release-subdomains.php` | Activate three-subdomain architecture |
| `deploy/enable-otp-preview.php` | Show customer OTP on screen (test mode) |
| `deploy/apply-frontend-update.php` | Copy new frontend build to all portals |

**Frontend-only changes:** edit React in `resources/js`, run `npm ci && npm run build`, package `public/build` with `deploy/apply-frontend-update.php`, upload ZIP to cargo `public_html`, extract, open `/update-frontend/apply.php`, hard-refresh browsers (Ctrl+Shift+R).

**Source of truth = Git.** The live `app` folder was deployed from this workspace. When changing PHP code: build ZIP of changed files, upload, and clear Laravel caches (`bootstrap/cache/*.php`). Never edit code directly on the server.

## 8. Maintenance runbook

- **Logs:** `/home/.../app/storage/logs/laravel.log` (and `scheduler.log` once cron runs)
- **Laravel caches:** delete files in `app/bootstrap/cache/` after .env changes
- **Put site in maintenance:** create `app/storage/framework/maintenance.php` effect (Laravel down) — ask developer
- **Backups (NOT yet automated):** DirectAdmin backup should cover MySQL DB `techengy_cargo` + `app/storage/app` (attachments/photos) + `app/.env`. Configure in DirectAdmin → Backup Manager. Recommended: daily DB, weekly files.
- **New company onboarding:** Owner logs into `control` → Companies → Add company (creates first admin) → Add staff per role. Companies never touch technical WhatsApp setup in the current phase.

## 9. Feature summary (implemented & tested by automated tests — 49 passing)

- Multi-tenant isolation (every company sees only its own data)
- Owner portal: company CRUD, activate/suspend, staff creation, staff & customer portal preview, WhatsApp connection page
- Staff portal: role-specific dashboards (China / Ghana), customers, packages, warehouse receiving with physical details + photos, shipment batches, loading schedules (draft/publish/cancel/revise), consolidated notification log
- Customer portal: public tracking, phone-OTP login, package list, expected-package registration (no supplier field), problem reports, upcoming loading dates
- Notifications: one message per customer per event (idempotent), loading reminders ~24 h before cutoff, WhatsApp Cloud API connector + webhook with signature validation
- Security: password visibility toggles, CSRF-safe webhooks, session isolation across subdomains, staff registration disabled publicly

## 10. Remaining roadmap (priority order)

1. Finish workflow test (`TEST-CHECKLIST.md`) — in progress
2. Configure DirectAdmin cron (Section 5)
3. WhatsApp production activation (Section 4)
4. DirectAdmin backups (Section 8)
5. Push local commit(s) to GitHub (needs new deploy key from user)
6. Real-company onboarding pilot
7. Later: Meta Tech Provider / Embedded Signup so each shipping company connects its own WhatsApp number simply ("Connect WhatsApp" button — no technical steps visible to companies)

## 11. Workspace contents (this handover ZIP)

```
cargobridge-production/     ← full source + docs + deployment packages + .git history
├── app/, config/, database/, resources/, routes/, tests/   (Laravel application)
├── deploy/                 ← all one-time server scripts (see Section 7)
├── docs/                   ← deep product/developer handover
├── TEST-CHECKLIST.md       ← current workflow test guide
├── HANDOVER.md             ← this file
├── CargoBridge-*.zip       ← deployment packages (DirectAdmin upload, release, repair, password update)
└── .git/                   ← full commit history
uploads/                    ← files attached during the build sessions
```

## 12. Security reminders

- Never share: `.env` contents, DB password, APP_KEY, Meta access token, App Secret, verify token, GitHub/Facebook passwords.
- All secrets live only in the server `.env` (and Meta/GitHub consoles).
- GitHub repo stays **private**; deployment keys are created per-use and deleted.
- Customer codes are hashed; OTP preview must be turned off when WhatsApp goes live.
