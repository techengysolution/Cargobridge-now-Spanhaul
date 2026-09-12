# Spanhaul — Takeover Guide

**Effective:** 5 September 2026 · **Supersedes:** `HANDOVER.md` (kept as historical background; where the two disagree, trust this file). `START-HERE.md`, `DIRECTADMIN-DEPLOYMENT.md` and `docs/*` are older still — background only.

**Write for two readers:** a competent Laravel developer (most of this file), and the owner, who is non-technical (keep owner-facing messages plain, one instruction per line).

---

## 1. What this system is

**Spanhaul** (owner spelling: **Techengy** Solutions) gives importers and their shipping companies live visibility of consolidated cargo moving China → Ghana. One Laravel app serves four hosts plus a forwarding legacy host:

| Host | Role |
|---|---|
| `track.techengysolutions.com` | Customer/importer portal (OTP or PIN sign-in, package timeline, bills) |
| `staff.techengysolutions.com` | Company staff portal (operations, statuses, schedules) |
| `control.techengysolutions.com` | Owner portal (companies, billing, integrations, monitoring) |
| `spanhaul.techengysolutions.com` | Marketing site + service entry (redirects); also `/health`, `/up` |
| `cargo.techengysolutions.com` | Old address, kept forwarding during the brand switch |

Stack: **Laravel (PHP 8.4) + Inertia/React + Vite + Tailwind**, queue on the database, tests on in-memory SQLite. Frontend assets are **committed pre-built** (`public/build`) because the server has no Node. Domain config: `config/portals.php`.

## 2. Where everything lives

- **Repo (private):** `git@github.com:techengysolution/Cargobridge-now-Spanhaul.git` (renamed from `cargobridge-platform`; GitHub redirects the old URL, use the new one). Branch: `main`.
- **Hosting:** InterServer **DirectAdmin** (Evolution UI), account user `techengy`.
- **App worktree (server):** `~/domains/spanhaul.techengysolutions.com/app` — this is the git clone the poller updates. PHP binary: `/usr/local/php84/bin/php` (shell alias `php84`).
- **Webroots:** `~/domains/<host>/public_html/` per host; the compiled frontend lives in `public_html/build/` and is swapped atomically by the poller (previous build kept at `public_html/.build-prev`).
- **Deploy automation:** `~/deploy/auto-deploy.sh`, cron `*/3 * * * *`, log `~/deploy/auto-deploy.log`, state files `~/deploy/.lock`, `~/deploy/.last-bad-commit`.
- **Server `.env`:** inside the app worktree (`~/domains/spanhaul.techengysolutions.com/app/.env`). Never in git.
- **SSH keys (this workspace / prior dev):** `~/.ssh/spanhaul_release_20260831` (push key, write) and `~/.ssh/spanhaul_dev_20260902` (dev key installed in DirectAdmin — **do not delete**, owner instruction 3 Sep).

## 3. Access & rotating to a NEW git deploy key

The server only **fetches** (read is enough). Developers **push** (write needed). To take over with a fresh key:

1. `ssh-keygen -t ed25519 -C "<yourname>-spanhaul-$(date +%Y%m%d)" -f ~/.ssh/spanhaul_<yourname>_YYYYMMDD`
2. GitHub repo → **Settings → Deploy keys → Add deploy key**; paste the `.pub`; tick **Allow write access** only for keys that push. (Alternatively add it to your personal GitHub account keys.)
3. On your machine:
   `git config core.sshCommand 'ssh -i ~/.ssh/spanhaul_<yourname>_YYYYMMDD -o IdentitiesOnly=yes'` (repo-local), then `git ls-remote origin main` must print a SHA.
4. On the server (via DirectAdmin terminal/SSH as `techengy`): put the *read* key in `~/.ssh/`, `chmod 600`, and in the app worktree set the same `core.sshCommand`. The poller picks it up on its next cycle — no cron change needed.
5. **Remove the old key** from GitHub once both your machine and the server verify. Also honour the standing rotation flagged in `HANDOVER.md` §0 (old Drive ZIP leaked a key path + `.env`; anything in it is untrusted).
6. DirectAdmin SSH: the dev key is registered in the panel; if port 22 does not answer, the owner raises the hosting ticket (standing optional action).

**Key rotation 5 Sep 2026 (completed):** the server now fetches with read-only
`spanhaul_server_20260905`; releases are pushed with write key
`spanhaul_push_20260905`. All earlier keys and the legacy HTTPS token were
retired the same day.

**Key + credential audit 10 Sep 2026 (verified, supersedes parts of the above):**

- The poller's read-only setup is confirmed from the server's own worktree config:
  `sshCommand = ssh -i ~/.ssh/spanhaul_server_20260905 -o IdentitiesOnly=yes`. No server-side
  change was needed; the 5 Sep rotation genuinely landed.
- **"the legacy HTTPS token was retired" was not true.** As of 10 Sep the app worktree still
  carried `[credential] helper = store`, and `~/.git-credentials` on the server was non-empty — a
  plaintext GitHub credential, readable by anything running as `techengy`. Treat that token as
  live-until-revoked: revoke it in GitHub (avatar → Settings → Developer settings → Personal
  access tokens, check Fine-grained *and* classic), delete `~/.git-credentials`, and delete the
  `helper = store` line from `domains/spanhaul.techengysolutions.com/app/.git/config`. Nothing here
  needs it: the remote is SSH.
- Two **write** private keys had accumulated on the web server (`spanhaul_push_20260906`,
  `spanhaul_push_20260907`), created after the 5 Sep rotation. A repo-wide grep for `git push`,
  `GIT_SSH_COMMAND`, `IdentityFile` and `spanhaul_push` found no code referencing them — they were
  reachable only by a shell on the box, which is exactly the risk this section is meant to prevent.
  Both removed from `~/.ssh/`; their GitHub entries deleted.
- The GitHub **account** `techengysolution` holds no SSH keys and no GPG keys (checked 10 Sep), so
  repo access is granted only by deploy keys — no hidden account-level path around them.
- Standing layout after this audit: read-only `spanhaul-server-20260905` (server, poller) and
  read-write `spanhaul-push-20260910` (resident developer). Generate nothing new without a reason;
  the 10 Sep decision was to **reuse** the working read-only key rather than hand-carry a fresh
  private key through DirectAdmin's file manager.
- Gates at this commit: `php artisan test` → **293 passed (2133 assertions)**; `node
  preview/render-check.mjs` → **234/234, 290 links, 0 dead**.
- **`npm run build` is environment-sensitive, and this is the single biggest trap in the
  build-and-commit-assets rule.** `tailwind.config.js` scans `./vendor/laravel/framework/src/…
  /pagination/*.blade.php` and `./storage/framework/views/*.php`, and `.env` feeds
  `VITE_APP_NAME` into the JS. So the bundle depends on things that are *not* source changes.
  Measured on 12 Sep, same commit, same Vite:
  | local state | result |
  | --- | --- |
  | no `.env`, no `vendor/`, views cleared | **reproduces the shipped bundle exactly** (`app-afcc4klE.js`, `app-oLURuj5G.css`; 119 stale tracked files deleted, 0 new files, manifest untouched) |
  | + `vendor/` present | CSS grows 205.91 → 209.08 kB |
  | + stale compiled views (after `artisan test`) | CSS grows to 221.93 kB |
  | + a local `.env` | every JS chunk rehashes → the whole asset tree renames (120 new files) |
  Consequences, in order: build **before** `composer install` and **before** `php artisan test`, or
  move `vendor/` + `.env` aside and run `php artisan view:clear` first; a rebuild that is not meant
  to change anything must leave `git status --porcelain public/build` showing **only** `D` lines for
  the stale extras. Never `git add -A`. The repo intentionally tracks ~239 files under
  `public/build/assets` while a fresh build emits ~120 — the 119 extras are leftovers from earlier
  builds, and committing their deletion is the exact accident behind the 2026-09-03 asset outage
  (the local pre-commit hook blocks it).
- Sandbox note for anyone working from a restored workspace snapshot: the snapshot drops
  `public/build` (dir named `build`), `node_modules`, `vendor` state, and **resets file modes** — so
  `chmod 600` on a moved SSH key and `chmod +x` on a downloaded `composer` phar both need redoing,
  and `git restore public/build` + `composer reinstall tightenco/ziggy` are the two fixes for the
  `D public/build…` noise and the resulting 500 in `AuthenticationTest::test_login_screen_can_be_rendered`.

**Onboarding a second developer (collaboration model):**
1. The owner adds their **GitHub username** as a *Collaborator* (repo
   Settings → Collaborators). They get push access through their own GitHub
   account — no shared passwords, and the owner can revoke it in one click.
2. They work on **branches** and open **pull requests**; the resident
   developer (agent or human) reviews and merges to `main`. Only `main` is
   auto-deployed, so an unreviewed change can never reach the live site.
3. Server SSH is granted only if truly needed: the owner pastes their public
   key in DirectAdmin (like the existing dev key). Otherwise the server stays
   operated by the resident developer.
4. They read this file before touching anything; if they work through an AI
   session, hand them `NEW-SESSION-PROMPT.md` to paste first.

## 4. The deploy automation (how a push goes live)

`deploy/auto-deploy.sh` (poller v4) runs every 3 minutes under `flock`:

1. `git fetch origin main`; exit if deployed HEAD == origin/main.
2. **Known-bad skip:** a commit recorded in `~/deploy/.last-bad-commit` is never retried — a fix must be a *new* commit.
3. `git reset --hard origin/main`; `composer install --no-dev` (tolerated if vendor already present); `npm ci && npm run build` **only if Node exists** (it doesn't on the server — assets ship in the repo).
4. **Pre-flight, before anything live is touched:** `public/build/manifest.json` present → `artisan config:cache` → `artisan migrate --force` → `artisan about` (boot) → private smoke test `artisan serve` on `127.0.0.1:8199` hitting `/up` expecting 200.
5. **Webroot sync:** copies `public/build` + fonts/images to a temp dir per host, then an atomic rename into `public_html/build/`, keeping the previous build at `.build-prev`; refuses to swap without a manifest.
6. **Post-swap live health:** `https://<host>/health` on every webroot host, following redirects (the legacy host 302-redirects to `track`), skipping hosts that are not externally reachable; any other non-200 → **rollback** (`git reset --hard` to last good, config re-cache, every webroot's `.build-prev` restored, bad commit recorded).
7. On success: self-copies the newest `deploy/auto-deploy.sh` over `~/deploy/auto-deploy.sh` (the poller upgrades itself) and clears `.last-bad-commit`.

**Your duties as developer:** always `npm run build` and commit the assets (`git add -f public/build`) before pushing — the manifest pre-flight depends on it. Stage explicit paths, never `git add -A`; the local `.git/hooks/pre-commit` blocks any commit that mass-deletes tracked `public/build` files with zero additions (the exact accident behind the 2026-09-03 asset outage). After any sandbox/snapshot restore, run `git status --short` first and `git restore public/build` if you see mass `D` lines.

**Verify a deploy:** `tail -f ~/deploy/auto-deploy.log` on the server; externally `curl -s https://spanhaul.techengysolutions.com/health` (and the three portals). **Manual fallback:** `cd ~/domains/spanhaul.techengysolutions.com/app && git pull origin main && composer install --no-dev -o && php84 artisan config:cache` (assets come from the repo).

## 5. Server `.env` — the switches that matter

Template: `.env.example` in the repo. Production values live only on the server. After every edit: `php84 artisan config:cache`.

- `SESSION_DOMAIN=.techengysolutions.com` (shared auth cookies across portals).
- `PORTAL_*_DOMAIN` — the five hosts.
- `NOTIFICATION_SIMULATION` — **the live switch.** `true` = notifications recorded as simulated; `false` = real delivery. Currently `false` (SMS live since 5 Sep 2026).
- `SMS_PROVIDER=arkesel`, `ARKESEL_API_KEY` (server-only secret), `SMS_SENDER_ID=TECHENGY`, `CUSTOMER_OTP_PREVIEW=false`.
- `WHATSAPP_*` — Meta Cloud API creds; **currently empty/unconfigured**; the owner portal has a gated setup page (template approvals + signed webhook + rotation date) before its own go-live.
- `PAYSTACK_ENABLED=false`, `PAYSTACK_LIVE_APPROVED=false` — importer self-pay stays off until the Paystack account/webhook is verified end-to-end.
- `MONITOR_*` — owner monitoring thresholds (SystemMonitor).

## 6. Notification channels (SMS / WhatsApp / email)

- **SMS (Arkesel)** is the live channel. Account under the owner; sender ID **TECHENGY** (first real delivery 5 Sep 2026 proved it end-to-end; a support ticket about formal sender-ID registration/test-mode lift may still be open — check before assuming). Top-ups via Arkesel → Recharge; low balance = texts stop.
- **SMS-first fallback (owner policy 4 Sep — SMS over WhatsApp):** in `CustomerNotificationService::createNotifications()` and `PackageWorkflowService::queueNotifications()`, a `whatsapp` preference automatically becomes `sms` whenever Meta is unconfigured and the SMS gateway is configured. Package messages get single-segment SMS variants (`renderSmsMessage`) with the tracking link. Do not remove this mapping when you later connect Meta.
- **Importer login codes:** `CustomerPortalController@requestCode` — SMS when live, on-screen preview only in app mode, PIN takes over once set. Throttled 5/min.
- **WhatsApp:** not connected; when the owner completes the Meta setup, customers who prefer WhatsApp get it again (the fallback then stops applying). Template names `cargobridge_login_code`, `shipment_update`, `payment_update` — **never rename** the `cargobridge_*` identifiers (Meta-side dependency).
- **Email:** rows are created for `email` preference but no mailer is wired — known, deliberate gap.
- Ops one-liners (server, app dir): pause live delivery — `sed -i 's/^NOTIFICATION_SIMULATION=.*/NOTIFICATION_SIMULATION=true/' .env && php84 artisan config:cache`; go live — same with `false`; retry failed sends — `php84 artisan tinker --execute="App\Models\Notification::withoutGlobalScopes()->where('delivery_status','failed')->get()->each(fn(\$n) => App\Jobs\SendNotificationJob::dispatch(\$n->id));"`.

## 7. Feature map (what exists, where)

- **Tracking-number-primary UI** everywhere lists appear; **shared copy-links prefill the tracking number**, not the internal ID (owner directives 3–4 Sep).
- **Usage & billing** (per-company metering + owner billing page): `app/Services/UsageBillingService.php`, `config/billing.php`, `Pages/Usage/Index.jsx`, owner `Pages/Owner/Companies/Billing.jsx`; its migration deploys automatically via the poller's `migrate --force`.
- **Stale-login 419 fix:** `bootstrap/app.php` render-closure soft-redirects stale POST `/login` (fresh form with a hint, or dashboard if already authed); login GETs send `Cache-Control: no-store`.
- **Pricing v2** marketing page (per-importer tiers, parcel-specialist note); **/insights** and testimonials are placeholders awaiting owner content.
- **Deploy safety v4** as §4 above; drill-tested (rollback + known-bad skip) before shipping.
- Tests: `tests/Feature/*` — 274 passing / 2026 assertions at this handover; render audit `node preview/render-check.mjs` — 234/234.

## 8. Build & test discipline (non-negotiable)

Before reporting anything done:
1. `npm ci && npm run build` (assets must ship),
2. `php artisan test` (full suite green),
3. `node preview/render-check.mjs` (zero dead links).

Local toolchain recipe (bare sandbox): PHP 8.4 CLI + `php-mbstring php-xml php-sqlite3 php-curl php-zip`, Node 20, Composer via phar; if `vendor/tightenco/ziggy/dist/route.umd.js` is missing, `composer reinstall tightenco/ziggy`. If `php artisan test` misbehaves oddly, check for a stray `bootstrap/cache/config.php` (stale cached config overrides phpunit env) and delete it.

## 9. Owner standing rules & open actions

Rules: tracking number over system IDs in lists; SMS preferred over WhatsApp; enquiries to `info@techengysolutions.com`; keep the dev SSH key; the site must never go down on a push (hence §4); owner gets one-line-at-a-time instructions.

Open owner actions (5 Sep 2026): Arkesel top-up + confirm with support that test-mode redirect (all SMS landing on the owner's phone) is lifted; cargo `.htaccess` 301 rule; GA4 ID + real testimonials; `/insights` articles; optional port-22 hosting ticket.

## 10. First-day checklist for the new developer

1. Add your key (§3), clone, `git ls-remote` OK.
2. `npm ci && npm run build`; `composer install`; `cp .env.example .env` + `APP_KEY` (`php artisan key:generate`); `php artisan test`; `node preview/render-check.mjs`.
3. Read `deploy/auto-deploy.sh` end to end; on the server `tail` the log and confirm the cycle is green.
4. Make a trivial commit through the full pipeline (build → push → poller → `/health`) and watch it land; that is the loop you will live in.
5. Introduce yourself to the owner with one plain-language message; keep every future instruction one line at a time.
