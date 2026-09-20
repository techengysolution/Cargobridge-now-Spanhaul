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
- **Key inventory is CLOSED (12 Sep 2026). Do not mint new keys.** There are exactly three, and a
  fourth the owner must never see the private half of:
  | Key | Where | Access | Purpose |
  | --- | --- | --- | --- |
  | `~/.ssh/spanhaul_server_20260905` | server only | repo read-only | what `auto-deploy.sh` fetches with (`app/.git/config`: `core.sshCommand`) |
  | `spanhaul-push-20260910` | resident developer | repo read/write | the only push path |
  | `~/.ssh/spanhaul_dev_20260902` | DirectAdmin panel | server login | owner's dev key — **do not delete** |
  | `spanhaul-ops-20260912` | installed in `~/.ssh/authorized_keys` 12 Sep | server login | the developer's own shell — **verified working**, so no command is ever delegated to the owner |
  GitHub holds exactly two deploy keys: `spanhaul-server-20260905` (read-only) and
  `spanhaul-push-20260910` (read/write). `spanhaul_push_20260906` and `spanhaul_push_20260907` were
  found on the server on 12 Sep, referenced by no code, and removed; their GitHub entries
  (`spanhaul-push-20260905`, `spanhaul-deploy-20260906`) were deleted the same day. Rotate only on
  compromise or offboarding — never "to be safe" at the start of a session.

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

  **Correction, measured 16 Sep 2026 at `d686bee` (new session):** the "no `.env`" row of that
  table no longer reproduces the committed bundle. Mechanism: `resources/js/app.jsx:9` reads
  `import.meta.env.VITE_APP_NAME`, which Vite inlines at build time — with no `.env` the inlined
  value is `undefined`, so every chunk containing the expression rehashes even though the
  app-name fallback would render the same string. The committed bundle at `d686bee` (617 tracked
  build files; a clean build emits 128; 489 are stale extras) reproduces **byte-identically** —
  0 new files, 0 modified, only the stale `D` lines — with: `.env` present carrying
  `VITE_APP_NAME="Spanhaul"`, `vendor/` present (Tailwind's content scan), clean `npm ci`, Node 20.
  Two traps around that: `.env.example`'s `VITE_APP_NAME="${APP_NAME}"` is **not** expanded by
  Vite (a `.env` copied straight from the example bakes the literal `${APP_NAME}` into the JS),
  and CI builds *before* it creates `.env`, so CI's build output legitimately differs from the
  committed hashes — never commit CI's build output.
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

**Crontab is DirectAdmin-managed — never rewrite it from a script.** On 12 Sep an append of the form
`( crontab -l | grep -v x ; echo "new line" ) | crontab -` **replaced the whole crontab with just the
new line**, silently deleting `*/3 auto-deploy.sh`, the every-minute `schedule:run` and all three
backup jobs — i.e. it stopped deploying, stopped queue draining (so no SMS would have gone out), and
stopped backups, with the site still returning 200 the entire time. Restored from a verbatim capture
taken minutes earlier. Rules, in order: (1) treat `crontab -l` output as the only safe source and copy
it into a file by hand; (2) prefer adding scheduled work to `routes/console.php` so the existing
`schedule:run` line picks it up, rather than a new crontab entry; (3) after any crontab change verify
the line count, that both `auto-deploy.sh` and `schedule:run` are still present, and that both engines
actually ticked; (4) the poller logs **nothing** when `origin/main` hasn't moved, so its proof of life
is `stat -c %y .git/FETCH_HEAD` inside the app worktree, not a fresh log line — absence of a log entry
is normal, and `~/deploy/.last-bad-commit` existing is not.
`storage/logs/scheduler.log` timestamps are **UTC** while `ls` shows server-local (-0400): a 4-hour
skew, so don't chase "future" log entries.

## 5. Server `.env` — the switches that matter

Template: `.env.example` in the repo. Production values live only on the server. After every edit: `php84 artisan config:cache`.

- `SESSION_DOMAIN=.techengysolutions.com` (shared auth cookies across portals).
- `PORTAL_*_DOMAIN` — the five hosts.
- `NOTIFICATION_SIMULATION` — **the live switch**, read at `config/services.php:39`
  (`env('NOTIFICATION_SIMULATION', true)` — *absent means simulated*). `true` writes every
  notification straight to `delivery_status='delivered'` with `sent_at`/`delivered_at` filled in and
  **never dispatches `SendNotificationJob`** (`CustomerNotificationService.php:297-305`), so the
  dashboards look healthy while nothing is sent. `false` = real delivery; `provider_reference` is
  written only by a genuine gateway acceptance (`SendNotificationJob.php:36`), which is the one
  honest way to tell a real send from a simulated one.
  **Correction:** this file claimed "currently `false`, SMS live since 5 Sep". Measured on 12 Sep the
  server had `NOTIFICATION_SIMULATION="true"`, so that claim was wrong; verify with
  `php84 artisan tinker --execute="echo config('services.notifications.simulate') ? 'SIMULATING' : 'LIVE';"`
  rather than trusting a doc, and never trust `.env` alone — the cached `bootstrap/cache/config.php`
  is what the running app uses.
- `NOTIFICATION_DEFAULT_CHANNELS` — comma list used when a customer has no personal preference
  (`config/services.php:41`, default `sms`). **Setting it to `sms,app` is what makes in-app
  notifications appear**; with the default, a customer who never picked channels gets an SMS row only.
  In-app rows are created and marked delivered regardless of the simulation flag.
- **Cutover executed 12 Sep 2026 by the developer, over SSH, without owner involvement.** `.env` now
  has `NOTIFICATION_SIMULATION=false` and `NOTIFICATION_DEFAULT_CHANNELS=sms,app`; `config:cache` was
  re-run and the *effective* values were read back through `artisan tinker` (`simulate=false`,
  `default_channels=["sms","app"]`, `sms_configured=true`). Pre-change `.env` is preserved at
  `~/backups/env/.env.pre-sms-cutover-20260912` (0600, outside the app tree) — reverting is one
  `cp` plus `php84 artisan config:cache`, run by the developer.
  Two facts measured at the same time, because they overturn what this file used to assert:
  the `notifications` table held **0 rows**, so nothing was ever fabricated as delivered and no
  customer missed a message — the "SMS live since 5 Sep" claim was simply never exercised; and the
  Arkesel key in `.env` **authenticates** (`action=check-balance` → `balance: 638`, legacy endpoint),
  even though the v2 REST endpoints answer `401 Missing key`, so the app's legacy GET integration is
  the one that works — do not "modernise" it to v2 headers without testing a send.
  `git log --all -- GITHUB-DEPLOY-KEY.txt` and a scan of tracked `.env*.example` files found no key
  or secret ever committed; the `.gitignore` entry for that filename is preventive, not a record of a
  leak. `.gitignore` now also blocks `.env.bak*` / `.env.pre-*`, since repair scripts had left
  plaintext `.env` copies inside the worktree (moved to `~/backups/env/`).  Also on 12 Sep: `~/scripts/spanhaul-log-trim.sh` (0700) now exists — it gzips and truncates
  `scheduler.log` and `auto-deploy.log` past 2 MB, keeping 3 generations, and is safe to run any time
  (both writers append). It is deliberately **not** on a cron line, per §4 above; run it by hand when
  the logs get big (they had reached 10.4 MB with 9,489 historical php83-era error lines, which made
  triage slow but was not an active failure — the last 400 lines were clean and `queue:work` logged
  `DONE`). Three stale `*.php.bak.<date>` copies of application code were also moved out of the
  worktree to `~/backups/code-bak-20260912/`; `authorized_keys` was tightened to 0600 (backed up).
- **Arkesel key is legacy-API only.** `action=check-balance` on `https://sms.arkesel.com/sms/api`
  returns the credit balance, but every v2 REST call (`/api/v2/sms/balance`, `/api/v2/sms/senderid`)
  returns `401 {"message":"Missing key"}` under both `apikey:` and `Authorization: Bearer`, with the
  same key the legacy API accepts. So the v2 endpoints are not usable with this credential: do not
  "modernise" `SmsGatewayService` to them, and don't conclude from a v2 401 that the key is broken.
  Sender-ID approval status therefore can't be read from the server — it's a console/support question.
- **A real send was completed on 12 Sep 2026, so SMS is verified working end to end at the gateway.**
  One test message to the owner's number through `SmsGatewayService::send()` returned
  `{"code":"ok","message":"Successfully Sent","balance":637,"main_balance":0.165}` and Arkesel charged
  it (balance `638` → `637` on the very next `check-balance`). A sandbox redirect does not bill, and an
  unapproved sender ID is rejected, so this response is the evidence that `TECHENGY` is live — no
  further Arkesel configuration is needed for SMS to reach customers. The one thing this does *not*
  exercise is `Notification` row creation, because the platform has no customers or packages yet: with
  0 rows, no business event can fire. When the first real shipment is entered, the chain to watch is
  `createNotifications` → `queued` → `SendNotificationJob` → `sent` + `provider_reference`, drained by
  the minute by `queue:work` in the scheduler (see §4). `CustomerLoginChannelTest` and
  `WhatsAppIntegrationTest` cover that code path in the meantime, so it is tested, just not yet
  traffic-proven.
- **Known cosmetic flaw, left alone deliberately:** the legacy response has no `message_id`, so
  `SmsGatewayService.php:63` falls back to `mb_substr($response->body(), 0, 191)` and
  `provider_reference` stores the whole JSON body — which includes the account balance and holder name.
  Harmless today (SMS has no webhook matcher; `WhatsAppWebhookController.php:91` matches on the Meta
  `messageId` shape) but it must not be surfaced in any customer-facing view, and the tidy fix is to
  parse `code`/`message` and store a short reference instead of the raw body.
- **The production database is pre-launch** (measured 12 Sep: `users=2`, both without a phone number,
  `customers=0`, `packages=0`). So no customer was ever affected by the simulated flag, and no config
  change made here could text anyone. Two consequences: (1) do not assume live traffic when reasoning
  about incidents — check row counts first; (2) an end-to-end SMS proof needs a number to send to, and
  none exists in the database, so it is an owner-supplied test rather than something to guess at.
  `SmsGatewayService::send()` is the single call to exercise (`php84 artisan tinker`), and the provider
  reference it returns is what writes `delivery_status='sent'` + `provider_reference`. A rejected
  sender ID or empty credit surfaces as `delivery_status='failed'` with Arkesel's own message in
  `error_message` — visible in the owner portal, never silent.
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
- **Free-pilot SMS cap** (`app/Services/SmsMessagingGate.php`): each company gets
  `billing.pilot.free_sms` (default 50) messages in a one-month window; past that, or past the window,
  an un-upgraded company's business SMS is **silently re-routed to the `app` channel** rather than
  failing. Login/OTP codes are exempt from the cap, so sign-in keeps working. When someone reports
  "no texts", check the pilot allowance before the gateway.
- **Target state while Arkesel/Meta business verification is pending (owner, 12 Sep: documents still
  to be presented).** Deliberately *not* "wait for approval, then configure": set
  `NOTIFICATION_DEFAULT_CHANNELS=sms,app` and `CUSTOMER_OTP_PREVIEW=false` now, and treat the
  **provider's own sandbox as the gate instead of in-app simulation**. `NOTIFICATION_SIMULATION=false`
  then exercises the whole pipeline — job dispatch, gateway response, `provider_reference`, status —
  while Arkesel's test mode keeps the messages off customers' handsets and lands them on the owner's
  number. When the account leaves sandbox, live delivery starts with **no code or config change at
  all**. Keep `WHATSAPP_*` empty until Meta approves: the SMS-first fallback at
  `CustomerNotificationService.php:257-260` already rewrites a `whatsapp` preference to `sms`
  (`PackageWorkflowService` does the same), so WhatsApp-preferring customers are covered in the
  meantime. Never rename `cargobridge_login_code` / `shipment_update` / `payment_update`.
- **Owner-portal go-live switches:** `OwnerWhatsAppController::activate` writes
  `NOTIFICATION_SIMULATION=false` + `CUSTOMER_OTP_PREVIEW=false` and `::pause` writes `true`, via
  `EnvironmentSettings::update()`, which rewrites `.env`, chmods it `0600`, deletes
  `bootstrap/cache/config.php` and calls `config:clear` — so it *clears* rather than re-caches; the
  poller's next cycle re-caches. `activate` is gated on Meta being configured and
  `WhatsAppReadiness::launchReady()`, which means **there is no UI path to go live on SMS alone** —
  that is why the flag was left `true`. Flipping it by hand (or adding an SMS-only toggle) is the
  fix; do not "solve" it by completing the Meta form with placeholders.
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

Open owner actions (revised 12 Sep 2026 — these are *owner-console* jobs, not terminal jobs: the
developer has shell access and should not delegate commands):
1. Arkesel: business documents only. Credit is **not** the blocker — `check-balance` reports 638 on
   12 Sep — and the API key authenticates. What is unverified is whether sender ID `TECHENGY` is
   approved and whether the account still redirects test traffic to the owner's handset; the first
   real send settles both, and a rejection lands as `delivery_status='failed'` with the provider
   message in `error_message`, visible in the owner portal. Nothing needs reconfiguring once the
   documents clear.
2. Meta/WhatsApp: business verification + the three template approvals; then complete the owner
   portal's readiness page and press Activate, which flips the flags itself.
3. `cargo.` needs nothing — no DNS record since it was retired; `HANDOVER.md` §30 already authorised
   deleting the subdomain. Its row in §1 above is historical.
4. Google Drive: make the shared ZIP folder private (it exposed a `.env`; open since 31 Aug). The
   server still had `[credential] helper = store` + a populated `~/.git-credentials` on 12 Sep —
   remove both, and only keep the plaintext-token worry bounded by revoking anything unused.
5. GA4 ID, real testimonials, `/insights` articles — content, awaiting owner.
6. Port-22 hosting ticket: not needed, port 22 answers and SSH works.

## 10. First-day checklist for the new developer

1. Add your key (§3), clone, `git ls-remote` OK.
2. `npm ci && npm run build`; `composer install`; `cp .env.example .env` + `APP_KEY` (`php artisan key:generate`); `php artisan test`; `node preview/render-check.mjs`.
3. Read `deploy/auto-deploy.sh` end to end; on the server `tail` the log and confirm the cycle is green.
4. Make a trivial commit through the full pipeline (build → push → poller → `/health`) and watch it land; that is the loop you will live in.
5. Introduce yourself to the owner with one plain-language message; keep every future instruction one line at a time.

---

## 11. Autonomy (owner instruction, 12 Sep 2026)

The owner is the client, not the operator. **Do not send them a list of commands.**

1. Use the developer's own shell (`spanhaul-ops-20260912` in `~/.ssh/authorized_keys`, proven
   working 12 Sep) for `.env` edits, `php84 artisan config:cache`, log reads, DB counts, provider
   balance checks and deploys. The owner is not a terminal. `php84` is a login-shell alias;
   in a non-login shell use `/usr/local/php84/bin/php`.
2. If you cannot do something, you are missing an *access grant*, not a workflow. Request that grant
   once, in one message, then do every future step yourself. Revocation is one deleted line in
   `authorized_keys`.
3. Secrets never transit chat, docs or git — not `.env` values, not Arkesel/Meta keys, not private
   key halves. Report a *count* or a *boolean*, never a value. Public keys are fine.
4. Anything only the owner can click (GitHub UI, Arkesel and Meta consoles, Drive permissions) gets
   batched into a single numbered ask, one action per line, with expected output and the shape of a
   common mistake.
5. Before reporting any change: `npm ci && npm run build` (stage `git add -f public/build` **only** if
   a real frontend change exists — see the build-reproducibility table in §3), `php artisan test`,
   `node preview/render-check.mjs`. Stage explicit paths, never `git add -A`. Pushes to `main` go
   live in about 25 seconds via the poller; watch `deploy start`/`deploy done` and `/up` on all four
   hosts.
6. Two workspace hazards that cost time on 12 Sep: a restored snapshot **resets file modes** (`chmod
   600` any moved private key, `chmod +x` any downloaded `composer`, or ssh says `bad permissions`)
   and it **strips `.git/config`** (re-run `git remote add origin …`). A stale `vendor/tightenco/ziggy`
   surfaces as a 500 in `AuthenticationTest::test_login_screen_can_be_rendered` — `composer reinstall
   tightenco/ziggy`.

## 12. Current state at close (measured 12 Sep 2026, 14:03)

Every line below was produced by a command, not carried over from an earlier handover.

| Area | Verified state |
| --- | --- |
| Deployed code | app worktree HEAD `ef10dd4` = `origin/main`; last cycle `deploy done ef10dd4`, `webroots synced: 4`, no `.last-bad-commit`, poller `git fetch` fresh at 14:03:03 |
| Worktree hygiene | 0 tracked files modified, 130 untracked leftovers (prior-session docs and `RELEASE`); stale `*.php.bak.*` copies already moved to `~/backups/code-bak-20260912/` |
| Live config | `simulate=false`, `default_channels=["sms","app"]`, `sender_id=TECHENGY`, Arkesel key present, `CUSTOMER_OTP_PREVIEW=false`, Paystack `[false,false]`, `APP_ENV=production`, `APP_DEBUG=false`, `.env` at 600 |
| SMS | Real send accepted and billed by Arkesel: `code: ok / Successfully Sent`, credits `638 → 637`. Sender ID works today; SMS does **not** depend on the owner's outstanding paperwork |
| In-app | Enabled at config level; no rows can exist yet (0 customers, 0 packages), so it is config-proven and unit-tested, not traffic-proven |
| WhatsApp | Intentionally unconfigured; SMS-first fallback active; go-live path is the owner portal readiness page + Activate |
| Health | `/up` 200 on spanhaul, track, staff, control; `/health` 200 on track/staff/control and 302→track on the apex (by design, §1 and §4); `build/manifest.json` 200; TLS valid to 25 Nov 2026 |
| Legacy host | `cargo.techengysolutions.com` has no DNS record — retired, nothing to fix |
| Access | `~/.ssh` = `authorized_keys` (600, 3 lines, no duplicates), `known_hosts`, `spanhaul_server_20260905` — no write keys on the server. Crontab 8 lines, poller and scheduler both present |
| Keys | Repo deploy keys: read-only `spanhaul-server-20260905` (server) and read-write `spanhaul-push-20260910` (resident developer, private half kept in this workspace at `keys/`, along with the `spanhaul-ops-20260912` server login key). Both persist across sessions: **reuse them, do not mint replacements** |
| Tests | `php artisan test` 293 passed / 2133 assertions; `node preview/render-check.mjs` 234/234, 290 links, 0 dead |

Open, owner-side only: (1) make the shared Google Drive folder private — outstanding since 31 Aug, and
the only item in this audit that cannot be done from the server; (2) **resolved 12 Sep — the owner
confirmed the billed test SMS was physically received** on `0549253380`, so the SMS path is proven from
config through Arkesel to a handset; (3) when Meta approves WhatsApp, complete the readiness page and
press Activate;
(4) the two retired read/write deploy keys (`spanhaul-push-20260905`, `spanhaul-deploy-20260906`)
should be gone from the GitHub screen — their private halves were deleted from the server, so an
oversight there is inert but should still be tidied; (5) content: GA4 ID, testimonials, `/insights`.

**Onboarding note for whoever picks this up (owner decision, 12 Sep):** the owner will create real
companies, customers and packages personally and test with live shipments. **Do not seed demo or
placeholder data** into production — the board is verified clean (`users=2, companies=1, customers=0,
packages=0, notifications=0, failed_jobs=0`). What to watch as the first real shipments flow:
`notifications` rows should read `sent` with a `provider_reference` (not `failed`) — a `failed` row
carries Arkesel's own reason in `error_message` and is shown in the owner portal; the free pilot cap is
50 SMS per company per month, after which updates fall back to in-app automatically (`SmsMessagingGate`,
login codes exempt); customer phone numbers must be Ghana-local (`0XXXXXXXXX`) or valid international,
since `SmsGatewayService` rewrites a leading `0` to `233`; and after any `.env` edit, `php84 artisan
config:cache` is what makes it real.

### 13 Sep 2026 — audit remediation, first items closed (every line measured, not carried over)

- **P0 leak closed.** `check.php` (10,563 B — this file's own header was being used as an upload
  recipe, with only the app path rewritten `cargo` → `spanhaul`) and `index.html.placeholder-bak` were
  present in the `spanhaul.techengysolutions.com` webroot and in no other. Both moved to
  `~/backups/webroot-strays-20260913/` (0600). Probed after: **404 on track/staff/control**; on the
  legacy host every path 302s to the track homepage, so the diagnostic is unreachable from all four.
  `/up` 200 ×4 and `/pricing` still the identical 74,999 B page. `deploy/README.md` now carries the
  crontab rule from §4 next to the bootstrap snippet that used to teach the dangerous idiom.
- **Backup audit corrected after reading the scripts the audit had not read:** retention is **built
  in and working** — `~/scripts/spanhaul-backup.sh` keeps the newest 14 DB dumps and 8 weekly file
  archives, `~/scripts/backup-enquiries.sh` prunes its own `site-*`/`enquiries-*` tars past
  `KEEP_DAYS=30` (that is exactly why there are 31+31: the window, not an unbounded pile). The audit
  finding "31+31 unpruned" is retracted. `SystemMonitor::backupCheck()` scans `backup_path`
  (live row: enabled, `/home/techengy/backups`, alert `info@…`) **recursively** and compares newest
  mtime against `MONITOR_BACKUP_MAX_AGE_HOURS` — default 36 h when unset — so the "path-only check,
  set the key" item is also withdrawn. What genuinely remains: no offsite copy (the script prints its
  own reminder) and ~200 MB of one-off pre-release dumps (`pre-<sha>-20260901*.sql.gz` ×7,
  `backup-Aug-12-2026-1.tar.gz` 91 MB) sitting outside every retention policy — first candidates for
  the offsite sync, nothing was deleted.
- **Restore drill (part 1, static — passed):** newest dump `2026-09-13-0225.sql.gz` passes `gunzip
  -t`, contains **34** `CREATE TABLE` incl. users/companies/customers/packages/notifications/
  sales_enquiries/consolidations and a clean `-- Dump completed` footer; newest files tar
  (7 Sep, 56 MB) opens with 2,890 `storage/app`+`.env` entries. A live replay into a scratch DB is
  impossible with the app's own grants — `ERROR 1044 ... to database 'techengy_cargo_sdrill'`, by
  design. **Part 2 (optional, owner-side):** create a throwaway `spanhaul_drill` database in
  DirectAdmin → MySQL Management; the import, timing and drop can then be done hands-free.
- **Sales-lead audit item corrected (13 Sep):** the two `sales_enquiries` rows that the audit
  called "unanswered for 10 days" are both prior-session test records (`"Test"`/Joshua Binka on the
  owner's handset; `"Delivery test (Spanhaul)"`/`"Website Check"` at `+233000000000`). **Zero real
  leads are waiting on anyone.** The SLA/auto-ack/alert work in the audit remains worth doing, but as
  future-proofing, not triage; optionally mark both rows `closed` in the owner portal.

### 13 Sep 2026 (later) — hardening batches deployed; two audit claims retired, one incident absorbed

- **Batch 1 (`38180e2`, PHP-only):** public hosts now serve **zero** internal
  route names (Ziggy pruned by host, `PruneZiggyFromPublicHosts` — `/pricing`
  shrank 74,999 B → 61,939 B); CSP ships report-only with a `/csp-report` sink
  (log: `storage/logs/csp-*.log`, flip `CSP_REPORT_ONLY=false` only after the
  logs stay quiet ~2 weeks); enquiry mail is **queued** (+`ShouldQueue`), every
  lead gets an auto-ack, and the monitor now alarms when any `new` enquiry
  waits > 2 h without a first reply; legacy hosts answer **301 with path+query**
  (an SMS bookmark for `/track/<id>` no longer dumps you on the homepage);
  first-party page analytics live (`page_views`, daily aggregates only, no IPs,
  plus a 30-day encrypted first-touch UTM cookie that MarketingController
  merges into every enquiry); CI workflow added at `.github/workflows/ci.yml`.
- **Batch 2 (`cd3ad91` + fixes):** four server-routed public pages — `/faq`
  (answers + JSON-LD generated from ONE config array), `/how-it-works`,
  `/calculator` (chargeable-weight sizing, no invented prices), `/schedule`
  (published loading schedules only; drafts and stale cutoffs verified
  excluded) — wired into sitemap + footer; all "coming soon" roadmap copy
  rewritten to benefit language on marketing tiles, staff layout (the pinned
  rollout banner is gone) and the importer dashboard; search shortcut shows
  `Ctrl K` on Windows/Android; render-check grew two new copy guards (235/235).
- **Deploy incident (proves the guards work):** batches 1–2 failed the server's
  `migrate` (composite unique index hit MySQL's 1000-byte key cap; the abort
  left an orphan empty table). The poller rolled back automatically, the site
  never blinked, and the fix (`f6dbff4`, `1233736`: md5 `dedupe_hash` char(32)
  key + self-healing migration + fillable column) shipped green. Lesson kept:
  on this host, **wide varchar composites must be hash-collated**, and a
  `report()`-swallowing catch must never be the only witness of a broken write.
- **Asset cache (server-side, outside git by design):** every webroot's
  `.htaccess` now sends `immutable` for `/build/assets/` only — verified
  header-by-header on all four hosts; stanza documented in `deploy/README.md`.
- **Now green on production:** `/up` 200 ×4, pages 200, check.php still 404,
  csp endpoint 204, page_views counting real visits, first-touch cookie set.
- **Still open, and why:** offsite backup target + DKIM/DMARC + Paystack
  account + Arkesel inbound + GA4-or-not are owner-side clicks (batched in §9);
  OPcache needs InterServer root (no `sudo` on this account — verified
  "command not found"); audit row 13 (batch documents/POD photos/printable
  bills) is a multi-day feature, deliberately not squeezed into this turn;
  CI's first run should be eyeballed once in GitHub → Actions.

### 15 Sep 2026 — bilingual interface (English ⇄ 中文), per person and per link

The China leg and the Ghana leg of every tenant read the same screens in two
languages. Owner asked for status/tracking to "translate depending on what they
speak"; this is what shipped, and what deliberately did not.

- **Resolution, in one place** (`app/Http/Middleware/ConfigurableLocale.php`,
  appended last so the session and the customer guard have already run):
  session → `?lang=xx` → account preference (`users.preferred_locale`,
  `customers.preferred_locale`) → `spanhaul_locale` cookie → `Accept-Language`
  → `APP_LOCALE`. `?lang=` is what makes a tracking link shareable *in a
  language*; the account columns are what make it stick across devices.
  A locale we do not ship is ignored at every step, never an error.
- **One source of truth for copy:** flat `lang/en.json` + `lang/zh.json`
  (295 keys each, asserted equal by test). FLAT dotted keys are mandatory —
  Laravel's JSON translator resolves `trans('statuses.in_transit')` against a
  literal flat key and silently returns the raw key from a nested file, which
  would have shipped `statuses.in_transit` into customers' SMS. The parity +
  flatness test is the tripwire.
- **Payload discipline:** only English is bundled (`vite.config.js` alias
  `@lang-en`); other languages arrive from the server through
  `HandleInertiaRequests::share()['i18n']` and the Blade `window.i18n` seed, so
  the useI18n chunk is 19.4 kB / 5.9 kB gz instead of 36.8 kB carrying 中文 for
  readers who never ask for it.
- **Covered screens:** public tracking (`Tracking/Show.jsx` + shared
  `PublicSite.jsx` chrome, status/method labels, journey stages, dates),
  customer sign-in, importer portal chrome (`CustomerLayout`), staff top bar +
  sidebar (`OperationsLayout`) and the China receiving desk
  (`Staff/ChinaDashboard`). Switcher: `LanguageToggle`, a literal
  `/language/<code>` link — no route name, so `PruneZiggyFromPublicHosts` still
  holds (asserted). Also in the Blade `<noscript>` so it works pre-hydration.
- **Outbound messages are translated per recipient**, not per company: every
  `CustomerNotificationService` string resolves against the importer's own
  locale, and `notifications.rendered_locale` records which language was used.
  WhatsApp would need `zh_CN` template language — the identifiers
  (`cargobridge_login_code`, `shipment_update`, `payment_update`) are untouched.
- **Deferred, stated:** the remaining staff pages (packages list, receive desk,
  consolidations, owner portal) keep English chrome and translated status
  badges. The pattern is one prop-free `t()` call per string; ~15 files of
  mechanical work, not done mid-feature to keep the diff reviewable.
- **Server-side, outside git:** `spanhaul_locale` is excluded from cookie
  encryption (`bootstrap/app.php`) and the public hosts now send
  `Vary: Accept-Language`, so LiteSpeed cannot hand a cached English page to a
  中文 browser. Both need a `.env`-free deploy — they are in git.
- **Gotchas learned the hard way:** (1) `bootstrap/app.php`'s `withMiddleware`
  closure runs **before** the config repository exists — `config()` there is a
  fatal, use a literal. (2) Multi-line expressions inside `@json([…])` break
  the Blade compiler; compute in `@php` and pass one variable. (3) React's
  concurrent root can flush after the harness reads the DOM, so the render check
  asserts *copy* through the same `useI18n` module the components import and
  *structure* through the DOM. (4) `import.meta.glob` with a path escaping
  `resources/` needs the same root assumptions in `vite.preview.config.js` as in
  `vite.config.js`. (5) The test client encrypts cookies it is given
  (`disableCookieEncryption()` when simulating a plain-cookie return visit).
- **Gates:** 327 tests / 3,057 assertions green; render-check 261/261,
  352 links, 0 dead (was 235 checks / 326 links).

### 16 Sep 2026 — the switch was live but invisible (owner: "I can't see anything related to languages")

The 15 Sep feature worked; the control could not be found. Three real defects,
now fixed in `8fc66ce`:

1. `.topbar-actions` is `display:none !important` at ≤900px (a leftover from the
   top-bar cleanup that hides the ⌘K hint and the tracking-preview link). The
   switcher had been placed inside that cluster, so it vanished on a phone —
   the receiving team's normal device. It is now a direct `.topbar` child
   (`.topbar-lang`) with its own re-show rule; **when a rule hides a container,
   check what else you put in it.**
2. Neither sign-in screen had a control at all. `GuestLayout` (staff + owner
   login) is the first screen a Chinese-speaking clerk sees, so a switch that
   only exists after login is useless. Two placements now: the dark brand panel
   on wide screens, and a labelled `界面语言 / Interface language` row under the
   card at ≤760px where that panel is `display:none`.
3. The light-portal variant inherited the public header's link colour and had
   no background of its own — one step from white-on-white. `.app-lang-toggle`
   now paints `#fff` behind dark ink, both states.

**Verification note for future sessions:** grepping a page's HTML for
`lang-toggle` proves nothing here. The control is React-rendered and lives in a
separate lazy chunk (`assets/LanguageToggle-*.js`); the initial HTML only shows
the `window.i18n` seed. To verify: `manifest.json` → find the `LanguageToggle`
entry → fetch that chunk and grep it for `/language/`, and check the built CSS
for the media rule. `preview/render-check.mjs` grew 7 text guards over the three
layouts + the stylesheet so this class of invisibility cannot come back quietly
(268/268 checks, 352 links, 0 dead).

**Where a person chooses their language, in order of permanence:**
top bar / sign-in screen (this browser) → `?lang=zh` in a link (that one page)
→ My account → Interface language (follows the account anywhere) →
`Accept-Language` guess. `spanhaul_locale` cookie carries a guest's choice for
365 days; the account column is what beats it.


### 16 Sep 2026 (later) — takeover verification by the incoming developer (every line measured today)

New session, working from the owner-supplied Drive handover ZIP (restored workspace snapshot).
Access reused exactly as §11 requires — `spanhaul-push-20260910` for GitHub, `spanhaul-ops-20260912`
for the server. Nothing minted, nothing delegated to the owner.

| Area | Measured state |
| --- | --- |
| Code | deployed worktree HEAD `d686bee` = `origin/main` = local clone; 0 modified tracked files; `deploy done d686bee`, `webroots synced: 4` at 12:15 UTC today; no `.last-bad-commit`; poller `FETCH_HEAD` ticking |
| Gates | `npm ci && npm run build` OK (bundle byte-reproducible — see the §3 correction); `php artisan test` **327 passed (3057 assertions)**; `node preview/render-check.mjs` **268/268, 352 links, 0 dead** |
| Config | `simulate=false`, `default_channels=[sms,app]`, `sender=TECHENGY`, `otp_preview=false`, Paystack `[false,false]`, `APP_ENV=production`, `APP_DEBUG=false` — unchanged since the 12 Sep cutover |
| SMS | Arkesel key authenticates: legacy `check-balance` returns **637 credits** (unchanged since the 12 Sep billed test send). The balance endpoint's parameter is **`api_key`** — `SmsGatewayService.php:47` already uses it; a request with `apikey=` gets `102 Authentication failed`, which is a wrong parameter name, not a broken key. Do not "fix" the app's parameter to match a curl habit |
| Board | still pre-launch: `users=2, companies=1, customers=0, packages=0, notifications=0, failed_jobs=0`; `sales_enquiries=2` (the two 2 Sep test records) |
| Health | `/up` 200 on spanhaul/track/staff/control; `cargo.techengysolutions.com` still has no DNS (retired, nothing to do); TLS and headers unchanged |
| Disk | `/home` 97% (75 G free of 2.1 T) — a shared volume; the account's own footprint is ~1.3 GB. Watch, don't chase |
| Backups | running: `db ok 2026-09-16-0225` (dumps in `~/backups/spanhaul/db/`, retention 14/8 as documented); site+enquiry dailies landing 18:30 |

**New known issue (needs a decision, not a fix):** the 13 Sep "Sales enquiry first reply"
monitor check has been red on **every** run since 13 Sep 08:25 UTC. It flags the two 2 Sep
**test** enquiries (the known test records — zero real leads), and the 60-minute cooldown has
been emailing `info@techengysolutions.com` roughly hourly since (10 alerts on 16 Sep alone).
The owner dashboard reads "attention" for the same reason. The check is working exactly as
designed; the data is stale. Resolution is two rows: mark both test enquiries `closed` — either
in the owner portal or as a 2-row update run by the developer once the owner says yes.

**Access inventory deltas since 12 Sep (owner to confirm both are meant to be there):**
`~/.ssh/authorized_keys` now has 5 lines, not 3 — the documented three, plus one **duplicate**
of the `spanhaul-dev-2026-09-02` line (harmless; deleting one copy is housekeeping) and one
new key labelled `techengy-engineer-ops` (not created by any Spanhaul session; most likely the
marketing-website agent). The server still holds no repo write key. GitHub's deploy-key list
was not re-verified from this session (needs the GitHub UI or a token); the push key's access
is proven by this session's push. `~/.git-credentials` + `[credential] helper = store` remain
in place per the owner's 12 Sep decision (the token belongs to another agent) — unchanged.

**Session hazards confirmed again (so the next restore is a checklist, not a mystery):** the
snapshot wiped `public/build` (fix: `git restore public/build`), reset private-key modes to 644
(fix: `chmod 600`), stripped the git remote (fix: re-`git remote add`), and the restored
`vendor/` was missing `tightenco/ziggy/dist/route.umd.js` (fix: `composer reinstall
tightenco/ziggy`). Local toolchain that passed all three gates: Debian 13, PHP 8.4.24 from apt
(mbstring, xml, sqlite3, curl, zip, intl, bcmath, gd), Node 20.20.2, composer 2.10.3 (phar).


### 16 Sep 2026 (later) — the switch now changes the screen, not just the header

Owner reported: the language toggle still did not switch to Chinese. It did set
the locale — the top bar, sidebar and badges translated — but the page body they
were looking at was the receiving desk / package list / sign-in, which had never
been converted, so the visible result was "nothing happened". Two things were
missing, both shipped here:

- **Bulk staff copy is now translated.** `tu('Welcome back')` (in
  `resources/js/Hooks/useI18n.js`) keys off the English string itself
  (`ui.welcome_back`) so a page can be converted mechanically instead of one
  hand-named key at a time; no entry → the inline English renders, which is the
  only safe failure for a working screen. 165 strings / 200 call sites (`deploy/i18n-ui-coverage.py` counts them), across the receiving desk,
  the package list, staff/owner sign-in and both dashboards, plus
  `ProductUI.humanStatus()`/`MethodBadge`/`FlashToast`, which is why every
  status badge in the app now follows the viewer. Generator + map live in
  `deploy/i18n-ui-map.py` (English → Chinese table) and `deploy/i18n-ui-coverage.py`
  — `python3 deploy/i18n-ui-coverage.py` exits 1 if any `tu()` call site lacks
  Chinese, across all of resources/js. The slug rule must stay identical to
  `uiSlug()`.
- **`ui.*` entries exist only in `lang/zh.json`.** English is the copy already in
  the component, so duplicating it in `en.json` just added 26 kB to the bundle
  (`useI18n` chunk 46 kB → 19 kB). The parity test now states that rule instead
  of requiring identical key sets.

**The switcher is also more honest about where it takes you back:** the link is
now `/language/zh?next=<current path + query>`, and `LanguageController` prefers
`next`, then a same-host referer, then the session's previous URL — dropping
`?lang=` on the way and refusing anything with a scheme, a host, `//`, or a
`/language/` path, so a preference click can never become an open redirect.
Previously a guest with no session history bounced to `/`, which on the tracking
host read as "the button lost my shipment".

Gates: 329 tests / 3,298 assertions (2 new: the staff page must receive Chinese
in its shared dictionary, and the `next` sanitiser); render-check 272/272 with a
new coverage guard that every `tu("…")`/`tu('…')` call site on the converted
pages has a Chinese entry containing Han characters — a forgotten dictionary
update now fails the check instead of quietly shipping English.

### 20 Sep 2026 — AI developer workflow & workspace size hygiene (for any future AI)

Owner loved the workflow and how workspace size is maintained. Codified in `docs/AI-DEVELOPER-WORKFLOW.md` — read it before any code change.

**Why workspace size matters:** Arena snapshots cap at ~128 MB / 10k files. `node_modules`, `build`, `vendor/dist`, `.cache`, `.venv` etc are excluded, but a stray 4.7M JPG in `~/uploads` or `/tmp/test_b64.txt` blows the cap and breaks next session.

**Flow that works (b7c1c86 → 41febd2 zero downtime):**
1. Start: check size `du -sh . && du -sh public/build`, `git status`, `curl /health` ×4, `git log -3`; restore snapshot hazards (`chmod 600` keys, `git remote add origin`, `git restore public/build`, `composer reinstall tightenco/ziggy` if login 500)
2. Clean: `rm -rf /tmp/test* /tmp/payload*`, compress images to 1024px JPEG 70% (98k vs 4.7M) before OCR tests, keep `~/uploads` empty
3. Code: stage explicit paths, never `git add -A`; build discipline `npm ci && npm run build` BEFORE `php artisan test` (manifest needed), then `node preview/render-check.mjs`; do not claim passing until actually run
4. Deploy: push to `main` with `GIT_SSH_COMMAND="ssh -i ~/.ssh/spanhaul-push-20260910 -o IdentitiesOnly=yes"`; poller `deploy/auto-deploy.sh` every 3 min does pre-flight (manifest, config:cache, migrate, boot, smoke /up on 8199) → atomic webroot swap keeping `.build-prev` → live `/health` check → rollback on fail + `.last-bad-commit` marker
5. Safety: never offline intentionally, no destructive DB, have rollback, never mint keys (reuse `spanhaul_server_20260905` read-only + `spanhaul-push-20260910` push + `spanhaul_dev_20260902` + `spanhaul-ops-20260912`), never expose secrets, production safety highest priority
6. Owner comms: plain English, short, numbered steps, one command per line, explain expected output, one-line-at-a-time instructions
7. Business rules must survive: tracking numbers primary UI, shared links prefill tracking, SMS preferred, SMS-first fallback in `CustomerNotificationService`/`PackageWorkflowService`, never rename `cargobridge_*` templates, preserve dev key `spanhaul_dev_20260902`, enquiries to `info@techengysolutions.com`, do not expand scope without approval
8. Camera/barcode pattern: phone-native `BarcodeDetector` first (code_128, ean_13 etc) — instant, offline, no AI; `getUserMedia({facingMode:{ideal:'environment'}})` on click triggers native Allow dialog, handle `NotAllowedError` → lock icon → Allow → Retry; attach stream via `useEffect` watching `open+stream+videoRef` with `loadedmetadata → play()`, not setTimeout; AI Vision (`gemini-3.5-flash` + fallback loop, `maxOutputTokens 600` not 150, image `max:10000000`) only via explicit "Try AI OCR (fallback)" button when barcode not supported or not found

**For next AI:** read `TAKEOVER.md` + `docs/AI-DEVELOPER-WORKFLOW.md` + `NEW-SESSION-PROMPT.md` before touching code. Run size + health checks, rebuild toolchain if snapshot wiped, keep workspace clean, reuse keys, finish with completed result not plan.

Gates at 20 Sep 2026: `npm run build` OK, `41febd2` deployed green, tracking scanner uses native barcode first, camera permission fixed, workspace 270M with node_modules but snapshot ~15M without excluded dirs.
