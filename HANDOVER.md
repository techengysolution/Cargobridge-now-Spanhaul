# Spanhaul — Project Handover

**Owner / operator:** Techengy Solutions (the user is **non-technical** — write for a lay reader)
**Product:** **Spanhaul** — multi-company shipment visibility for goods moving China → Ghana, expanding to other corridors later
**Last updated:** 29 August 2026
**Last verified:** 29 Aug 2026 at commit `62e7408` — `php artisan test` → **125 passed (631 assertions)**;
`node preview/render-check.mjs` → **73/73 checks, 152 links, 0 dead**. Both were re-run after
documentation-only edits and returned the same result.

Compare the live repo against that: `git log --oneline -1` — anything after `62e7408` is newer work.
Always re-run both checks before reporting anything as done.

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

| Address | Who uses it | Status (checked 29 Aug 2026) |
|---|---|---|
| `https://control.techengysolutions.com` | Techengy owner — the platform control panel | HTTP 200 ✅ |
| `https://staff.techengysolutions.com` | All shipping-company staff | HTTP 200 ✅ |
| `https://track.techengysolutions.com` | Customers + public tracking | HTTP 200 ✅ |
| `https://spanhaul.techengysolutions.com` | Service address (customer-facing app) | HTTP 200 ✅ |
| `https://cargo.techengysolutions.com` | Legacy — forwards to spanhaul; **the app code lives here** | Live, see §4 |
| `https://techengysolutions.com` | Techengy's main website (materials / smart home / solar) | HTTP 200 ✅ |
| `https://github.com/techengysolution/cargobridge-platform` | Private source repo | Pushed to `ec9a9bf` |

**DNS note:** spanhaul resolves globally to `209.159.152.235`. If the user reports "site can't be
reached", it is stale local DNS on their machine, not the server. Fix: `ipconfig /flushdns`, or test
on phone mobile data.

**The live site is behind the repo.** As of 29 Aug the privacy policy at
`spanhaul.techengysolutions.com/privacy` returns **404** — the route exists in code (`routes/web.php`
line 41) but `Spanhaul-Full-Update.zip` has not been applied on the server yet. See §6.

## 3. Roles

- **system_admin** — Techengy owner. All companies, create companies + staff, preview any staff or
  customer interface, manage the WhatsApp connection.
- **company_admin** — a shipping company's administrator. Importers, packages, batches, loading
  schedules, team, company branding, notification log.
- **china_warehouse** — receives packages in China (tracking number, weight, dimensions, photos),
  creates batches and loading schedules.
- **ghana_operations** — Ghana-side status handling.
- **Customers (importers)** — log in by **phone OTP** only, no passwords. Codes go by WhatsApp when
  live; they show on screen while in test mode.

## 4. Server facts

- **Host:** InterServer, control panel **DirectAdmin** — `https://vda7500b.trouble-free.net:2222`
- **Main domain:** `techengysolutions.com`
- **Application code (all portals share it):** `/home/techengy/domains/cargo.techengysolutions.com/app`
- Each portal subdomain has its own `public_html` with an `index.php` front controller that boots
  that shared app, plus `build/` (one Vite build shared by every portal).
- **Database (MySQL):** host `localhost`, db `techengy_cargo`, user `techengy_cargo_app`
- **Secrets live only in the server `.env`.** Never copy APP_KEY, the DB password, Meta tokens or the
  webhook verify token into chat, documents or Git.
- `bootstrap/app.php` selects the right `public_html` per host automatically.
- Portal hostnames come from `config/portals.php` (owner / staff / customer / legacy / old), overridable
  with `PORTAL_LEGACY_DOMAIN` and `PORTAL_OLD_DOMAIN` in `.env`.

**⚠ Retiring `cargo` is blocked.** The app itself lives under the cargo folder, so that domain cannot
be deleted until the app is relocated. Do not remove it.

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
cd ~/cargobridge
composer install
npm ci
npm i jsdom --no-save      # only needed for the render/link checker

# 4. Git remote (.git/config is NOT persisted)
chmod 600 ~/.ssh/cargobridge_deploy
git remote add origin git@github.com:techengysolution/cargobridge-platform.git

# 5. Verify — build MUST come before the tests, or 30 tests fail on a missing Vite manifest
npm run build
php artisan test                  # expect: 125 passed (631 assertions)
node preview/render-check.mjs     # expect: 73/73, 152 links, 0 dead
```

Both checks are real and both currently pass. **Do not report work as done without running them.**

## 6. Deploying to production

Pattern: build a ZIP containing `apply.php`, `check.php`, `build/` and the changed `app/` files;
upload to a portal's `public_html`; extract; open `/apply.php` in the browser once. The installer
loops the five portals (control, staff, track, spanhaul, cargo), rewrites each `index.php` front
controller, runs `artisan migrate --force`, clears Laravel caches, then deletes itself.

Current package: **`~/Spanhaul-Full-Update.zip`** (contains the staff-login native-POST fix and the
es2015 old-phone build). It has **not** been applied yet.

Also pending on the server: **`~/set-domains.php`** — the user renamed it to `set-domains (1).php`,
which 404s. It needs renaming back and running.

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
| Webhook verify token | `spanhaul-verify-2026-Xk9pQ2mL` |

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

1. No public privacy policy live on any domain (both return 404) — App Review will fail on this.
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

- [ ] Apply `Spanhaul-Full-Update.zip` (staff login fix, es2015 build, public legal pages).
- [ ] Rename and run `set-domains.php`.
- [ ] **Scheduler (cron) is NOT configured.** DirectAdmin → Cronjobs → every minute:
      `<PHP_PATH> /home/techengy/domains/cargo.techengysolutions.com/app/artisan schedule:run`
      It drains queued notification jobs each minute and sends loading-cutoff reminders hourly.
- [ ] **Backups are NOT automated.** DirectAdmin → Backup Manager should cover the `techengy_cargo`
      database, `app/storage/app` (photos/attachments) and `app/.env`. Daily DB, weekly files.
- [ ] Turn off `CUSTOMER_OTP_PREVIEW` when WhatsApp goes live.

## 11. Known problems in the product

**`docs/CONTROL-PORTAL-AUDIT.md` is a full audit of the owner control portal** — six on-screen
controls that do nothing, seven missing capabilities, leftover CargoBridge branding, and a suggested
order of work. That audit is the current working plan.

Also open elsewhere:
- The link checker (`preview/render-check.mjs`) only scans **public** pages. Authenticated portal
  pages are not covered, and it cannot detect a button with no handler — only a broken `href`.
- `vite.config.js` targets **es2015** so old Android phones in Ghana can run the app. Do not raise
  this target without a reason; a modern build produced a white screen on the user's phone.
- `Auth/Login.jsx` uses a **native full-page POST** rather than an Inertia submit, because the Inertia
  version appeared to do nothing until the page was reloaded.

## 12. Workspace contents

```
/home/user
├── cargobridge/                      ← the Laravel app + Git history (the real project)
│   ├── HANDOVER.md                   ← this file
│   ├── docs/CONTROL-PORTAL-AUDIT.md  ← current working plan
│   ├── docs/PRODUCT-AND-DEVELOPER-HANDOVER.md  ← older deep product doc (background only)
│   ├── deploy/                       ← one-time server installer scripts
│   └── preview/render-check.mjs      ← render + dead-link checker
├── Spanhaul-Full-Update.zip          ← pending production update (NOT yet applied on the server)
├── Spanhaul-Tech-Provider-Requirements.md
├── set-domains.php                   ← pending server script
├── set-webhook-token.php             ← writes the webhook verify token into .env
├── spanhaul-logo.png                 ← Spanhaul logo asset
├── cargobridge-onboarding-pack.html  ← company onboarding pack
└── cargobridge-commits.bundle        ← full Git history backup, refreshed 29 Aug at 62e7408
```

To restore the repo from the bundle: `git clone cargobridge-commits.bundle cargobridge`

**Workspace was cleaned on 29 Aug 2026.** The seven superseded `CargoBridge-*.zip` install packages
(38 MB), the session screenshots, the Laravel logs/compiled-view cache and the PHPUnit cache were
deleted. Nothing in them was referenced by the app, and the installer scripts that built them are
still in `deploy/`. The Git bundle was stale — it stopped at `e87ab30` — and has been regenerated.

`vendor/`, `node_modules/` and `public/build/` are generated, not source. They are wiped between
sessions and rebuilt with the commands in §5. Do not commit them.

## 13. Security reminders

- Never share: `.env` contents, DB password, APP_KEY, Meta access token, App Secret, verify token,
  GitHub or Facebook passwords.
- Passwords are stored hashed. Staff and customer credentials can be **reset**, never revealed.
- The GitHub repo stays **private**; deploy keys are created per use.
- Customer OTP codes are hashed; `CUSTOMER_OTP_PREVIEW` must go back to `false` at go-live.

## 14. Working with this user

- Non-technical. Explain in plain English, one step at a time. If they say "come again", re-explain
  more simply — not more thoroughly.
- Standing instruction: **"This must be a complete working environment, not a prototype. No links
  that just won't do anything — make everything work."**
- Standing instruction: **keep this handover updated** so the project can be passed on at any time.
- Ghana-first, world-later. Keep the "China · Ghana" framing.
