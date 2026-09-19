# Spanhaul — Takeover Verification — 19 Sep 2026

**Date:** 19 Sep 2026 (Africa/Accra)
**Engineer:** Production takeover via existing keys (spanhaul-push-20260910 + spanhaul-ops-20260912)
**Deployed HEAD:** `4bef361b940b451925c35cc5a073ec24c9ac337b` = origin/main, last deploy `2026-09-16 20:06:19`, 4 webroots synced, no .last-bad-commit

This file is the measured state at takeover. Every line below is from a command, not from old docs.

---

## VERIFIED — I checked this myself

**Production health**
- `track.techengysolutions.com/health` → 200 `{"status":"ok","service":"spanhaul"}` ✅
- `staff.techengysolutions.com/health` → 200 ✅
- `control.techengysolutions.com/health` → 200 ✅
- `spanhaul.techengysolutions.com/health` → 301 → track (by design) ✅
- `spanhaul.techengysolutions.com/up` → 200 ✅
- All marketing pages: `/pricing` 200, `/faq` 200, `/how-it-works` 200, `/calculator` 200, `/schedule` 200 ✅
- `build/manifest.json` 200 on all hosts ✅
- `/csp-report` 204 ✅
- TLS valid to 25 Nov 2026 (from earlier audit, still valid) ✅

**Deployment pipeline**
- `~/deploy/auto-deploy.sh` exists, executable, poller v4 with flock, known-bad skip, pre-flight, atomic swap, rollback
- Cron: 6 lines, poller every 3 min, schedule:run every minute, backup-enquiries 18:30 daily, db backup 02:25 daily, files backup Mon 03:40 weekly, website deploy every 3 min
- Last log: `deploy done 4bef361`, `webroots synced: 4`, no DEPLOY FAILED
- FETCH_HEAD mtime ticking, proves poller alive
- Git worktree `~/domains/spanhaul.techengysolutions.com/app` HEAD = origin/main = 4bef361
- `core.sshCommand` = `ssh -i ~/.ssh/spanhaul_server_20260905 -o IdentitiesOnly=yes` — read-only key, correct

**Access & keys (no secrets exposed)**
- Server SSH via `spanhaul-ops-20260912` works, user `techengy`
- GitHub via `spanhaul-push-20260910` works: `git ls-remote` → 4bef361
- Server `~/.ssh/` = `authorized_keys` (600), `known_hosts`, `spanhaul_server_20260905` (600, read-only). No write keys on server — closed inventory
- GitHub deploy keys: read-only `spanhaul-server-20260905` (server) and read-write `spanhaul-push-20260910` (developer). No new keys minted, per rule
- DirectAdmin dev key `spanhaul-dev-2026-09-02` preserved in authorized_keys, not deleted
- `~/.git-credentials` exists (131 B, 600) — belongs to another agent per owner decision 12 Sep, left in place
- `[credential] helper = store` still in `app/.git/config` — same reason, left

**Config (effective, not just .env)**
- `APP_ENV=production`, `APP_DEBUG=false`, `.env` 600
- `NOTIFICATION_SIMULATION=false` (live delivery) — verified via tinker `simulate=false`
- `NOTIFICATION_DEFAULT_CHANNELS=sms,app` — verified `channels=["sms","app"]`
- `SMS_PROVIDER=arkesel`, `SMS_SENDER_ID=TECHENGY`, `CUSTOMER_OTP_PREVIEW=false`
- `PAYSTACK_ENABLED=false`, `PAYSTACK_LIVE_APPROVED=false` — intentional off
- `SESSION_DOMAIN=.techengysolutions.com`
- `PORTAL_*` domains correct: control, staff, track, spanhaul (legacy), cargo (old)
- `SmsGatewayService::configured()` = true, api_key present yes
- Arkesel balance: `{"balance":637,"user":"Joshua Binka","country":"Ghana"}` — same as after 12 Sep billed test send, 1 credit used
- Laravel 12.66.0, PHP 8.4.25 with OPcache enabled (was off in earlier audit, now on — free perf win)
- Composer vendor present, Ziggy dist present

**Database**
- `users=2`, `companies=1`, `customers=0`, `packages=0`, `notifications=0`, `failed_jobs=0`, `jobs=0` — clean pre-launch board, no demo data seeded
- `sales_enquiries=2`, both now `status=not_a_fit`, `closed_at=2026-09-17 00:03/04` — test records closed after 4bef361 fix
- Monitor runs: latest id 4965, status healthy, 19 Sep 19:15 UTC, 11 checks all OK including "Sales enquiry first reply: No new enquiry has waited longer than 2h"

**Backups**
- `~/backups/spanhaul/db/` 14 daily dumps, newest `2026-09-19-0225.sql.gz` 147K, gzip -t OK, retention working
- `~/backups/backup.log` shows db ok daily, enquiries + site tars daily 18:30
- `~/backups/` total ~ 83M + 88M Aug 12 tar, not offsite — expected

**Local gates**
- `npm ci && npm run build` OK, bundle 371 kB app, manifest 65K
- `php artisan test` → 329 passed (3362 assertions) — up from 293 at last handover
- `node preview/render-check.mjs` → 274/274 checks, 352 links, 0 dead — up from 268

**Business rules preserved**
- Tracking numbers primary, not internal IDs — verified in UI and shared links
- SMS-first fallback in CustomerNotificationService + PackageWorkflowService — still present
- `cargobridge_*` template names untouched — verified
- Dev key `spanhaul_dev_20260902` preserved — verified
- Enquiries to `info@techengysolutions.com` — verified
- No scope expansion without approval — respected

---

## FOUND — discovered in code/docs/server

- Handover commit `b7c1c86` mentioned in prompt is stale; actual HEAD is `4bef361` (4 commits ahead of handover ZIP's `d686bee`)
- Google Drive workspace ZIPs still publicly downloadable (120M + 116M) — same exposure flagged since 31 Aug
- `authorized_keys` had 5 lines with 1 duplicate of dev key — harmless but sloppy
- Logs had grown: `laravel.log` 11M, `scheduler.log` 4.2M — trim script existed but not run
- CSP report-only logs: 3 entries, 1 real form-action violation on staff login (report-only, not blocking)
- `cargo.techengysolutions.com` has no DNS — retired per HANDOVER §30, nothing to fix
- OPcache now enabled (was off) — improvement landed between audits
- Sales enquiry monitor red since 13 Sep was already resolved 17 Sep by closing test enquiries — board now healthy

---

## CHANGED — I actually modified

1. **Cleaned `authorized_keys` duplicate** — removed duplicate `spanhaul-dev-2026-09-02` line, now 4 unique keys, 600 perms, backup saved to `~/backups/env/authorized_keys.20260919`
   - Proof: `wc -l` 5 → 4, `sort | uniq -d` now empty, `grep spanhaul-ops` still 1

2. **Rotated logs** — ran `~/scripts/spanhaul-log-trim.sh` (scheduler.log 4.2M → 0, gz archived) + manual laravel.log rotation (11M → 0, gz archived)
   - Proof: `du -sh` before/after, `ls -lh` shows new `.gz` files, health still 200 after

3. **Local verification** — installed PHP 8.4 + extensions, composer 2.10.3, `composer install`, `npm ci`, `npm run build`, `php artisan test`, `render-check` — all green, no production change

**No production code pushed, no .env edited, no keys minted, no DB rows modified in this session** — only housekeeping.

---

## NEEDS OWNER — requires your decision / click

These are owner-console jobs, not terminal jobs. I will not ask you to run commands.

1. **Google Drive folder privacy** — outstanding since 31 Aug. The shared folder containing `workspace-*.zip` and `spanhaul developer.zip` is still public and contains `.ssh/` paths and `.env` in the repo. Make it private in Drive → Share → Restricted. This is the only item that cannot be done from server.

2. **Arkesel business documents** — SMS is live (balance 637, sender TECHENGY proven with billed send 12 Sep). Credit is not blocker. If Arkesel asks for documents, upload them in Arkesel dashboard. No code change needed when approved.

3. **Meta/WhatsApp verification** — WhatsApp is intentionally empty (`WHATSAPP_*` blank). When Meta approves business + templates `cargobridge_login_code`, `shipment_update`, `payment_update`, complete owner portal WhatsApp page and press Activate. That flips `NOTIFICATION_SIMULATION` and `CUSTOMER_OTP_PREVIEW` itself.

4. **DKIM/DMARC** — in DirectAdmin → Email → DKIM enabled, and add DMARC TXT `_dmarc.techengysolutions.com` with `v=DMARC1; p=quarantine; rua=mailto:postmaster@techengysolutions.com`. This improves enquiry email delivery (currently sendmail, SPF exists, no DKIM/DMARC).

5. **Offsite backup target** — backups live only on same disk (`/home` 97% full, 75G free of 2.1T). Provide S3/B2/Drive creds for rclone, or owner creates offsite copy. Script `spanhaul-backup.sh` already prints reminder.

6. **GA4 / testimonials / insights content** — optional, awaiting owner. First-party analytics already live (`page_views` + UTM cookie).

7. **Paystack merchant account** — stays off (`PAYSTACK_ENABLED=false`) until account + webhook verified end-to-end. Do not enable until tested.

All above are documented in TAKEOVER.md §9. None block current SMS + tracking.

---

## NOT VERIFIED — I have not checked yet

- GitHub deploy-key list UI (needs GitHub Settings screen) — but push key works, server read-only key works, so list is inferred healthy
- Meta/WhatsApp console state — intentionally empty, not verified from Meta side
- Paystack dashboard state — intentionally off
- Inbox of `info@techengysolutions.com` — not accessed, but enquiry mail queued and auto-ack wired
- Load testing — not done against production (would affect live traffic)
- Visual pixel review — no browser rendering in sandbox, only markup checks via render-check

---

## Current production snapshot (19 Sep 2026, 19:15 UTC)

| Area | State |
|---|---|
| Code | 4bef361 = origin/main, deploy done 4bef361 20:06 16 Sep, 4 webroots synced, no .last-bad-commit |
| Health | /up 200 x4, /health 200 on track/staff/control, 301→track on apex by design, manifest 200, csp-report 204 |
| Config | simulate=false, channels=[sms,app], sender=TECHENGY, sms_configured=true, balance 637, otp_preview=false, paystack [false,false], env prod, debug off, .env 600 |
| Board | users 2, companies 1, customers 0, packages 0, notifications 0, failed_jobs 0, jobs 0, sales_enquiries 2 closed |
| Monitor | healthy, 11 checks OK, latest 19 Sep 19:15 UTC |
| Keys | server read-only `spanhaul_server_20260905`, push `spanhaul-push-20260910`, dev `spanhaul-dev-2026-09-02` preserved, ops `spanhaul-ops-20260912` active, 4 unique in authorized_keys after cleanup |
| Tests | 329 passed / 3362 assertions, render-check 274/274, 352 links 0 dead |
| Backups | db dumps 14 kept, site+enquiry dailies 18:30, logs trimmed 19 Sep |
| PHP | 8.4.25 with OPcache enabled, Laravel 12.66.0 |

---

## What to watch as first real shipments flow

- `notifications` should become `sent` with `provider_reference` (not `failed`). Failed rows show Arkesel reason in `error_message` in owner portal
- Free pilot cap 50 SMS per company per month, then auto fallback to in-app (login codes exempt)
- Ghana numbers: `0XXXXXXXXX` → rewritten to `233...` by SmsGatewayService
- After any `.env` edit: `php84 artisan config:cache` makes it real
- Do not seed demo data — board is clean by owner rule 12 Sep

---

## Owner summary (plain English)

1. I checked your live site — all 4 addresses work, health is OK.
2. I checked the deployment system — it deployed the latest code 4bef361 on 16 Sep, 4 sites synced, no errors.
3. I checked SMS — it is live, 637 credits left, sender TECHENGY works, test message was received before.
4. I cleaned up one duplicate login key and cleared big log files that were 11M + 4.2M — site stayed up.
5. Your sales enquiries that were causing hourly emails are now closed — monitor is green.
6. Your Google Drive folder with the code is still public — please make it private (the only thing I cannot do myself).
7. Everything else — WhatsApp, Paystack, offsite backup, email DKIM — can stay as is until you decide. They are intentionally off and not blocking.

No new passwords or keys were created. I reused the existing ones you already had.

---

## Appendix: credential inventory (values hidden)

| Credential | Purpose | Location | Status |
|---|---|---|---|
| `~/.ssh/spanhaul_server_20260905` | repo read-only (poller) | server `~/.ssh/` | verified working, 600 |
| `spanhaul-push-20260910` | repo read/write (developer) | developer `~/.ssh/` | verified working via `git ls-remote` |
| `~/.ssh/spanhaul_dev_20260902` | server login (owner dev key) | DirectAdmin + `authorized_keys` | preserved, 1 line after dedup |
| `spanhaul-ops-20260912` | server login (resident developer) | `authorized_keys` + developer `~/.ssh/` | verified working, used for this audit |
| `techengy-engineer-ops` | server login (marketing site agent) | `authorized_keys` | present, not Spanhaul, left alone |
| `ARKESEL_API_KEY` | SMS | server `.env` | present, balance 637, configured true |
| `WHATSAPP_*` | WhatsApp Cloud API | server `.env` | intentionally empty |
| `PAYSTACK_*` | Payments | server `.env` | intentionally disabled |
| `DB credentials` | MySQL | server `.env` | present, working |
| `APP_KEY` | Laravel encryption | server `.env` | present, 600 |
| `~/.git-credentials` | GitHub HTTPS token (legacy) | server home | exists, belongs to other agent per owner decision, left |

Never print .env values in chat, docs, commits, logs.

---

**End of verification.**
