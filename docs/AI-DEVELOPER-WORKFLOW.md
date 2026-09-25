# Spanhaul — the working method

**How work gets done on this platform, written so another developer can take over without re-learning
it the hard way.**

Status: current as of 2026-09-25 · live HEAD `011eff7` · supersedes the earlier version of this file
(which described a local PHP toolchain and a poller-only deploy that no longer match reality: there is
no PHP in the sandbox, and deploys now follow a push).

---

## 0. The document system — read these in this order

| File | What it is | Where |
|---|---|---|
| **This file** — `docs/AI-DEVELOPER-WORKFLOW.md` | How we work: the loop, the rules, the traps, the conventions | repo (and the live app dir after deploy) |
| `TAKEOVER.md` | What the system *is*: hosts, features, schema history, standing business rules | repo root |
| `SERVER-ACCESS-RUNBOOK.md` | How to get in: SSH user, keys, modes, authorised-keys list, what is never touched | workspace root |
| `SPANHAUL-TAKEOVER-AUDIT.md` | What happened, delivery by delivery, with evidence tables (§A–§AH and growing) | workspace root |
| `docs/features-backlog-20260923.md` | What is planned and what has shipped, phase by phase, with a progress log | workspace + server `~/docs/` |
| `docs/icums-integration-20260925.md` | The customs (ICUMS) research and decision | workspace + server `~/docs/` |

`HANDOVER.md`, `START-HERE.md`, `DIRECTADMIN-DEPLOYMENT.md`, `SUBDOMAIN-DEPLOYMENT.md`,
`NEW-SESSION-PROMPT.md` and the older `docs/*` audits are **historical background only**. Where they
disagree with this file or `TAKEOVER.md`, trust this file.

---

## 1. The terrain

| Thing | Where | Notes |
|---|---|---|
| The application | repo `git@github.com:techengysolution/Cargobridge-now-Spanhaul.git`, branch `main` | Laravel 12 + Inertia/React/Vite; assets ship pre-built in `public/build` |
| Live app | server `~/domains/spanhaul.techengysolutions.com/app` | a checkout of `main`, kept current by the deploy poller |
| Live webroots | `~/domains/<host>/public_html` for **control, freight, spanhaul, staff, track** | the deploy copies `build/`, `fonts/`, `images/` into each; other domains (solar, supply, smartsystem, techengy, wh1510730) keep their own old assets and are **not** ours |
| Deploy poller | `~/deploy/auto-deploy.sh`, cron **every 3 minutes**, log `~/deploy/auto-deploy.log` | pull → composer (if needed) → `config:cache` → `migrate --force` → `artisan about` → HTTP smoke on a local port → webroot sync → per-host health check → **automatic rollback on failure** |
| Rollback material | `~/release-backups/` | pre-commit snapshots, taken by the poller |
| Test bed | server `~/spanhaul-verify` | a **disposable copy** of the code + its own sqlite database; updated by extracting a tarball, never by `git pull` |
| The workspace | `/home/user` (sandbox) | repo at `/home/user/spanhaul-code`, keys at `/home/user/keys`, owner notes and audit at the root |
| PHP | server only: `/usr/local/php84/bin/php` is 8.4.25 (what cron uses); plain `php` on PATH is **8.5.10** | **no PHP in the workspace** — never plan local linting. The CLI/PHP mismatch is a trap: see §9 |
| Node | workspace only (`node` 20, `npm`), **no node on the server** | builds happen in the workspace; the server only ever receives built assets |
| SSH | `ssh -i /home/user/keys/spanhaul-ops-20260923 -o IdentitiesOnly=yes techengy@spanhaul.techengysolutions.com` | user is **`techengy`**, never `root`; run `chmod 700 /home/user/keys && chmod 600 /home/user/keys/*` **every session** |
| Push key | `/home/user/keys/spanhaul-push-20260910` | set as `core.sshCommand` in the repo |

**Snapshot facts that bite:** `node_modules/` is not persisted, so `npm ci` before any build.
`deploy/*.sh` can come back dirty after a snapshot (`git checkout -- deploy/auto-deploy.sh deploy/fix-poller.sh`).
Git identity, remote and `core.sshCommand` vanish — restore them (§3). The ~300–400 unstaged
`D public/build/...` deletions are a snapshot artifact: **ignore them, never `git add -A`, and never
"clean" the live build directory** — the webroot sync is `cp -r`, so old-hash assets on the live server
are deliberately kept for browsers holding an old page.

---

## 2. The rules that never bend

1. **The live site never goes down because of us.** Smallest safe change; a rollback path before a deploy; verify after.
2. **Never delete or mutate production data** as part of a task. Building the owner a delete *feature* is fine (he presses the button, with a typed confirmation and an audit entry); us running a purge is not.
3. **Secrets never appear** in chat, docs, commits, logs, screenshots or the audit. Never print `.env`. Never commit `.env`, keys or tokens.
4. **Customer PII is masked** in anything client-facing or in a demo.
5. **No unapproved scope.** Paystack and WhatsApp stay **off**. Reports must still be *Paystack-ready* (the money reporting counts Paystack the day it is switched on). New Spanhaul projects, architecture replacements, DNS changes, auth disabling: not ours to do.
6. **Test before push, verify after deploy.** Nothing ships on the strength of "it should work".
7. **Git discipline:** existing repo and branch `main`; never `git add -A`; stage explicit paths; read `git diff --cached` before committing; commit in plain English that says *why*.
8. **Built assets are part of the change.** A UI change without the rebuilt `public/build` (manifest + new hashed files) ships nothing.
9. **The owner is non-technical.** Plain English, numbered steps, one command per line, expected output, common mistake. Never ask him to do something we can safely do ourselves.
10. **Working rules that are business, not technical:** tracking numbers are the user-facing identifier; SMS-first delivery survives any Meta/WhatsApp work; never rename the `cargobridge_*` notification templates; keep the dev key `spanhaul_dev_20260902`; enquiries go to `info@techengysolutions.com`; where a company has its own branding, **its** logo and colour win.

---

## 3. Session start and session end

### Start — `tools/session-start.sh` does all of this in one go

```bash
chmod 700 /home/user/keys && chmod 600 /home/user/keys/*        # modes revert every session
cd /home/user/spanhaul-code
git config user.name  "Spanhaul Engineer"
git config user.email "engineering@techengysolutions.com"
git remote get-url origin >/dev/null 2>&1 \
  && git remote set-url origin git@github.com:techengysolution/Cargobridge-now-Spanhaul.git \
  || git remote add    origin git@github.com:techengysolution/Cargobridge-now-Spanhaul.git
git config core.sshCommand "ssh -i /home/user/keys/spanhaul-push-20260910 -o IdentitiesOnly=yes"
[ -d node_modules ] || npm ci
```

Then **establish state from commands, not memory** — every claim you make this session must come from
something you ran:

```bash
git log --oneline -3                      # local HEAD
git status --porcelain | head             # expect only the stale build deletions
ssh … 'cd ~/domains/spanhaul.techengysolutions.com/app && git log --oneline -1'   # live HEAD
ssh … 'tail -5 ~/deploy/auto-deploy.log'  # last deploy result
```

`tools/session-start.sh` prints exactly that panel. Run it first.

### End — before you stop

1. Repo clean apart from the known snapshot artifacts; `deploy/*.sh` restored; nothing staged by accident.
2. The audit has a section for every delivery; the owner note for it exists and is presented.
3. `scp` the docs you changed to the server (`~/docs/`) — the server is the recovery copy if the sandbox drops a directory.
4. Say plainly what is verified, what is not, and what waits on the owner.

---

## 4. The standard loop

Every delivery — a bug fix, a feature, a defect report from a screenshot — runs through the same eight
steps. Skipping one is how something breaks in a way nobody can explain later.

### Step 1 — Recon, before any code

* Read the code that owns the behaviour (controller → service → page component → stylesheet), not just the first match of a grep.
* **Read the live system read-only** where it matters: what the data actually is, what the page actually receives, what the log actually says. Tools in §8.
* Reproduce the report when a repro exists (a screenshot, a sequence, a phone). If you can reproduce it before the fix, you can prove the fix after it.
* Ask the owner **only** what only he knows (a policy decision, a real-world fact, a name). Everything else, find out.
* Write down the confusion, not just the conclusion: "counts come from `Company::count()`, the list from a paginated prop" is the sentence that found the real cause of §AH.

### Step 2 — Say what "done" means, in one sentence

Add it to the task note/backlog entry. If the sentence needs "and also", it is two deliveries.

### Step 3 — Implement the smallest change that satisfies it

Prefer a targeted rule over a blanket one (see §9's story of the 680px stylesheet). No drive-by
refactors, no renames, no behaviour or label changes that were not asked for. Follow the house style of
the file you are editing — comments explain *why*, in plain English.

### Step 4 — Local checks

```bash
cd /home/user/spanhaul-code
npm run check          # 283 checks: every public page renders, 372 links resolve, plus structural guards
npm run build          # produces public/build/{manifest.json,assets/*}
```

`npm run check` catches what a build cannot: undefined React variables, dead links, and the
mobile/table guard added after §AH. If you added a check, **prove it bites** — break the thing on
purpose, watch it fail, put it back (§8).

There is no PHP locally: syntax and behaviour are proven on the bed (Step 5).

### Step 5 — Test on the bed, exactly

```bash
# 1. tarball the working tree (no deps, no build, no git)
cd /home/user/spanhaul-code
tar -czf /tmp/spanhaul-$(git rev-parse --short HEAD).tar.gz \
    --exclude=node_modules --exclude=.git --exclude=public/build --exclude=storage \
    app bootstrap config database lang resources routes tests artisan composer.json composer.lock preview deploy docs

# 2. send it and extract OVER the bed (the bed is disposable; extraction is the update mechanism)
scp -i /home/user/keys/spanhaul-ops-20260923 -o IdentitiesOnly=yes /tmp/spanhaul-*.tar.gz techengy@spanhaul.techengysolutions.com:/tmp/
ssh -i /home/user/keys/spanhaul-ops-20260923 -o IdentitiesOnly=yes techengy@spanhaul.techengysolutions.com \
  'cd ~/spanhaul-verify && tar -xzf /tmp/spanhaul-*.tar.gz && python3 ~/bed-apply-public-path.py'

# 3. run the tests (filters first for speed, full suite before commit)
ssh … 'cd ~/spanhaul-verify && php artisan test --filter=YourNewTest'
ssh … 'cd ~/spanhaul-verify && php artisan test'          # ~536 tests / ~6,000 assertions / ~3 min
```

The bed **must** be told to use its own public path after any tarball that contains `bootstrap/app.php`:
`python3 ~/bed-apply-public-path.py` (it is idempotent, and it prints "bed patch present"). Skip it and
tests fail against a stale `/home/techengy/public_html` — a fake failure that has already cost one
debugging session. The bed has no node/npm, and it keeps its own sqlite database.

### Step 6 — Commit

```bash
git add <explicit source paths> public/build/manifest.json $(git status --porcelain -- public/build | grep '^??' | awk '{print $2}')
git diff --cached --stat | tail -3      # review; expect sources + new hashed assets
git commit            # first line: what changed, for a person. Body: why.
```

Then push:

```bash
git push origin main && git log --oneline -1 origin/main
```

### Step 7 — Deploy and verify

The poller picks the push up within ~3 minutes. Watch it:

```bash
ssh … 'tail -20 ~/deploy/auto-deploy.log'      # expect: "deploy done <sha>" and "webroots synced: 5"
```

Then verify the things that could be wrong even when the deploy says done:

| Check | How |
|---|---|
| Live HEAD is your commit | `git log --oneline -1` in the live app dir |
| The new asset really reached **all five** webroots | `sha256sum` the built file locally and on each webroot — compare hashes, not filenames |
| The route/behaviour exists | `php artisan route:list \| grep <name>`; middleware stack where it matters |
| The site is healthy | `/health` 200 on the service host, marketing site and control sign-in 200 |
| Nothing is on fire | error count in `storage/logs/laravel.log` **since the deploy timestamp** (the log holds old entries too — read the tail, never `grep -c`) |
| The data-side claim | read the page/data with the probe (§8) and put the real numbers in the audit |

### Step 8 — Document

1. **Audit** (`/home/user/SPANHAUL-TAKEOVER-AUDIT.md`): append `## §<next letter> — <one-line title> (date, commit)`. Sections have: what was reported (quote the owner), what was FOUND, what CHANGED, how it was **proved**, an evidence table, and an **Owner asks** list.
2. **Backlog** (`docs/features-backlog-20260923.md`): add or update the entry; keep the progress log honest. Then `scp` it to the server `~/docs/`.
3. **Owner note** (workspace root, `<topic>.txt`): what he saw, what was wrong in plain words, what changed, how to check it in about a minute, what still waits on him. Then present it to him.
4. If the deliverable is client-facing (a PDF, a brief, a demo page), mask PII and check it renders.

---

## 5. What the sandbox can and cannot do

| Capability | Reality |
|---|---|
| PHP, `php -l`, `php artisan` | **No.** All PHP execution happens on the bed or the server |
| Node/npm, `npm ci`, `npm run build`, `npm run check` | Yes — the build and the render checks are local |
| Network | Yes: npm registry, GitHub, the live site (behind a bot challenge for plain `curl`), SSH |
| A real browser | Yes — install puppeteer + Chrome's libraries (§8). This is how visual claims get proved |
| `sudo apt-get` | Yes (passwordless). Needed once per session for Chrome's runtime libraries |
| Screenshots of the live site | Yes, via the browser harness. There is no other browser anywhere |

---

## 6. Verification toolbox — evidence, not assertion

### 6.1 Read live data, read-only, with a throwaway session

Two probes, both shipped in the repo so they travel with the code:

**`deploy/diagnostics/read-page.php`** — answers "what does this page actually receive?" by handling the
request **inside** the application (no network, no bot challenge, no browser), as a chosen user, with a
session it deletes on the way out:

```bash
scp -i … deploy/diagnostics/read-page.php techengy@spanhaul.techengysolutions.com:/tmp/
ssh … 'cd ~/domains/spanhaul.techengysolutions.com/app && \
  PROBE_URL=https://control.techengysolutions.com/companies php artisan tinker --execute="require \"/tmp/read-page.php\";"'
```

It prints: status, `component`, `props` keys, the paginator `total`, row counts and the first rows'
identifying fields. That output is what turned §AH from "the data is missing" into "the data is there
and the stylesheet is hiding it".

Notes for the next person:
* Ask for **HTML**, not `X-Inertia` JSON — a synthetic session does not carry the asset version, and
  Inertia answers a version mismatch with **409 and an empty body** (that cost a round trip).
* Delete the session afterwards (the probe does) and never point it at a real person's session.
* For raw counts, a `php artisan tinker` file with `DB::table(...)->count()` per table is the quickest
  census — see §6.4 for why counts matter.

### 6.2 Prove a UI claim in a real browser — `preview/table-check/`

```bash
cd /home/user/spanhaul-code/preview/table-check
npm i puppeteer                     # once per session (node_modules is not snapshotted)
sudo apt-get install -y libnspr4 libnss3 libasound2t64 libatk1.0-0t64 libatk-bridge2.0-0t64 \
  libcups2t64 libdrm2 libgbm1 libxkbcommon0 libxcomposite1 libxdamage1 libxfixes3 libxrandr2 \
  libpango-1.0-0 libcairo2 fonts-liberation        # Chrome's shared libraries
node check.mjs                      # the built stylesheet in public/build
node check.mjs --css live           # the stylesheet control.techengysolutions.com actually serves
```

It renders three structures at phone width (390 px), prints computed `display` and painted row counts,
writes a screenshot to `shots/`, and exits non-zero if a table page comes up blank. `--css live` also
gets past the host's bot challenge — the only way to prove what the live server is really handing a
browser.

The method generalises: **render the same structure twice, once with the old artefact and once with the
new, at the width the owner reported, and compare measured values.** "Row count 0 → 2" is a proof;
"the CSS looks right" is not.

### 6.3 Guards that keep a fixed bug fixed

* `npm run check` (`preview/render-check.mjs`) — every public page renders through Vite's own pipeline, links resolve, plus structural guards (e.g. no mobile rule may hide a `.data-table` unless a `.mobile-card-list` replaces it).
* PHPUnit on the bed — 536 tests. New behaviour gets a new test file; enforcement is tested as it really behaves (a redirect and a session error, not a 403; a 404 from route-model binding, not a custom exception).
* **Prove the guard bites:** revert the fix, watch the check fail, restore. A guard that has never failed is decoration.

### 6.4 Live verification habits worth copying

* Compare **hashes**, not filenames, when claiming an asset reached a webroot.
* Read the log's **tail and timestamps**; an old error count proves nothing about today.
* Prefer an in-application read over a synthetic HTTP login when identity is involved — the per-portal identity middleware makes a hand-made cookie fragile.
* When a number can move (older builds, other domains), state the exact scope: "all five Spanhaul webroots", not "everywhere".

---

## 7. Commit, deploy, rollback — the mechanics

* **Deploy trigger:** `git push origin main`. The poller runs every 3 minutes; expect the log line `deploy done <sha>` and `webroots synced: 5` within ~4 minutes.
* **What the poller does:** fetch, `composer install` if the lock file moved, require a build manifest, `config:cache`, `migrate --force`, boot check (`artisan about`), a real HTTP smoke on a local port, then per-webroot `cp -r` of `build/ fonts/ images/`, then a health check per host. Any failure triggers **rollback** and the log says why.
* **Never** run `php artisan` mutating commands on the live app by hand (no manual `migrate`, no `cache:clear` storms, no touching the live `public/build`). Everything goes through the repo.
* **Rollback:** the poller does it automatically. Manually, the pre-deploy material is in `~/release-backups/`; the safe manual move is to revert the commit and push — that is what the poller understands.
* **The bed is not production** and can be broken freely; the live app dir is read-only to us except through `git`. Read commands (logs, `route:list`, `artisan about`) are fine.
* **SSH discipline:** one connection per task, one tarball per connection, then wait. Bursts get you
  `kex_exchange_identification: read: Connection reset by peer` or `scp: Connection closed` — that is
  rate limiting, **not** a broken key. Wait a couple of minutes and try once.

---

## 8. The traps catalogue

Grouped by where they have already cost time. Each line is a real event, not a hypothesis.

**Tooling and environment**

* No PHP in the sandbox — plan bed/server verification, never local `php -l`.
* Two PHP versions on the server: cron uses `/usr/local/php84/bin/php` (8.4.25); plain `php` is 8.5.10. Deprecation output from CLI probes is usually the version difference, not a regression.
* `node_modules` is not snapshotted → `npm ci` before building. `deploy/*.sh` returns dirty → `git checkout --`.
* Git identity/remote/`core.sshCommand` vanish → restore before pushing (or `git remote add` if origin is missing — `set-url` errors when it is absent).
* `git status --short --cached` does not exist; use `git diff --cached`.
* Chrome needs its shared libraries installed once per session, or puppeteer fails with `libnspr4.so: cannot open shared object file`.

**SSH and file movement**

* `chmod 700`/`600` on `/home/user/keys` before every SSH session; the modes revert.
* SSH rate limits after bursts — one session, one tarball, wait. Connection resets are not outages.
* Over-SSH inline heredocs fail on quoting: write the script locally, `scp` it, run it.
* A python patch that hits its assertion writes nothing (safe) — but a chained `tar && scp && test` still runs stale files. Require the patch's confirm line before the next step.

**Code patterns learned the hard way**

* Blanket CSS rules are how one page's mobile design blanks eighteen others (§AH). Scope with `:has()`, or make the rule carry its own exception.
* Regex-rewriting a PHP call site mangles string literals — replace the whole method.
* Helper extraction: chase **every** call site before deleting the original (`packageTotals` had two).
* `lang/zh.json` only via `tools/zh-add.py`; JSX edits via `tools/patch.py` (an ambiguous anchor aborts safely — re-read the file and retry with more context rather than guessing).
* Closures moving work into `DB::transaction` must `use(…)` every outer variable; `$message` is reserved in mail views (pass `$body`).
* Fixtures: `notifications.idempotency_key` is NOT NULL; `staff_notification_reads.user_id` is NOT NULL; `staff_notifications` has no `customer_id`; clearance fixtures must go through `CustomsClearanceService::open()`, not direct creation.
* `StatusHistory` is the history model. There is no `Customer::consolidations()` — reach bills through `Consolidation::pluck/where('customer_id', …)`.
* `User::withTrashed()` does not exist (models are not SoftDeletes) — verify deletions by re-querying.
* Inertia's `AssertableInertia::where()` uses `assertSame`: compare money as `fn ($v) => (float) $v === 1000.0`.
* Tests: `Auth::logout()` leaves `SessionGuard::$loggedOut` cached — fix in the test with `$this->app['auth']->forgetGuards()`; do not change production middleware for a test.
* `FIELD()` is MySQL-only — do not use it in code the sqlite bed must run.
* `fputcsv()` needs explicit `',', '"', ''` on PHP 8.5.
* `fits()`/identity: on an in-memory model `is_active` is null, so "deactivated" must be tested as `!== false`.
* Public path on the bed falls back to `/home/techengy/public_html` unless `~/bed-apply-public-path.py` has been run after the tarball.

**Product and data**

* Deletion: explicit, table by table, inside one transaction, children first; the purge audit row is written inside the transaction with `company_id` NULL. Live MySQL has no foreign keys; the sqlite bed does — so the bed will catch an ordering mistake the live database would silently allow.
* Outstanding = billed − paid **+ refunded**; paid is counted gross; refunds get their own ledger lines; a reconciliation test guards the arithmetic.
* A portal read is not a send: `read_at` is the read; `delivery_status` is the channel.
* The queue is drained by the scheduler every minute — never start a worker, never re-raise it.

---

## 9. Documentation conventions

* **Every claim carries its evidence class**: FOUND (observed), CHANGED (we altered it), VERIFIED (proved with a command or a render), NEEDS OWNER (only he can decide), NOT VERIFIED (stated honestly).
* **Every delivery gets an audit section** with: the owner's own words when he reported it, the real cause (even when it is unflattering to our earlier work), the change, the proof, an evidence table, and the owner asks.
* **Evidence tables are literal**: commit, deploy time, webroots synced, test counts with assertions, page-check counts, asset hashes, route counts, log status.
* **Say the scope exactly.** "0 errors since the deploy", not "no errors".
* **Owner notes are plain text** (`.txt`, workspace root), named for the topic, never for the ticket.
* **Never write a secret or an unmasked customer identifier** into any of it.
* **Sync docs to the server** after changing them: `scp` into `~/docs/`; the server copy is the recovery copy.
* The audit grows by section, never by rewriting history: if a later delivery corrects an earlier claim,
  say so in the new section.

---

## 10. Talking to the owner

He is non-technical, runs a real business, and reads on a phone. What has worked:

* **Answer the question he asked first**, in the first sentence.
* **Plain words for mechanisms** — "the phone's stylesheet was hiding the lists", not "a media-query regression".
* **One instruction per line**, with the expected result and the common mistake.
* **Give him the one-minute check** at the end of every delivery: open this, tap that, you should see this.
* **Tell him what is still empty on purpose** (an empty worklist before he assigns a consignment; a statement before the first bill) so "empty" never reads as "broken".
* **Ask only for decisions and facts** only he has. Everything we can do safely ourselves, we do.
* **Never** put a secret, a key, a password or a customer's personal data in a note or a screenshot.

---

## 11. Where the work stands — and where the next developer starts

**Live:** `011eff7` (control-portal phone fix) on top of `18caa3d` + `ca8a1df` (clearing-agent login,
importer papers/statement, collection notice) and `549c7ac` (one browser, all portals). Deploy webroots
synced 5; `/health` 200; no errors since the last deploy.

**Immediate next work, in order**

1. **The CJK font for Chinese (`zh`).** The dictionaries are in place and the strings render, but there is
   **no CJK typeface on the platform** — `resources/fonts/` holds only the four IBM Plex latin files, so
   Chinese falls back to whatever the device has. Deliver: a subsetted CJK face wired the way Plex is
   (`@font-face` + the built `public/fonts` copy that the poller syncs to each webroot), verified in a
   real browser, with the four latin faces untouched.
2. **The human visual pass** — the remainder of the "less AI" overhaul: every surface (app, owner portal,
   importer portal, site, paperwork), using the browser harness to look at real pixels at phone and
   desktop widths rather than reasoning about CSS. The palette in place: navy `#16324F` (soft `#EDF1F6`),
   brass `#C08A22`, ink `#101B21`, paper `#F4F1EA`, green `#16714F`, brick `#A33A32`, teal `#1B6670`,
   amber `#8A6116`; decision still pending on the 117 muted grey-blues (178 uses).
3. **Phase 4** (backlog): offline receiving queue, second warehouse.

**Waiting on the owner** (chase these before starting anything that depends on them): create the
clearing-agent login and assign a consignment; should agents count towards the staff limit (they do
today); one importer email address (0 of 3 have one); re-verify carton `CGH-260925-001`; customer 4's
correct phone number; the item-7 upload check; whether to retire `spanhaul-ops-20260912`.

**Housekeeping he asked about:** the Drive folder he re-opened should be set back to **Restricted**.

---

## 12. First day for the new developer

1. Clone the repo; read `TAKEOVER.md`, then this file, then the last three audit sections (`§AF`, `§AG`, `§AH`). The audit is the story of the recent work; this file is how to continue it.
2. Get access: `SERVER-ACCESS-RUNBOOK.md`, run `tools/session-start.sh`, then prove access with a read-only command (`git log`, `tail ~/deploy/auto-deploy.log`).
3. Verify the live system yourself before believing anything: `/health`, live HEAD, the five webroots, one page read with the probe.
4. Run one small change end-to-end: pick something trivially safe (a copy fix), and take it through
   recon → check → build → bed test → commit → push → deploy verify → audit section → owner note. That
   rehearsal is worth more than reading this document twice.
5. Only then start the queue above.

---

## 13. Command cheat sheet

```bash
# Access
chmod 700 /home/user/keys && chmod 600 /home/user/keys/*
ssh -i /home/user/keys/spanhaul-ops-20260923 -o IdentitiesOnly=yes techengy@spanhaul.techengysolutions.com

# Local build and checks
cd /home/user/spanhaul-code && npm ci && npm run check && npm run build

# Bed: extract, patch, test
tar -czf /tmp/spanhaul-$(git rev-parse --short HEAD).tar.gz --exclude=node_modules --exclude=.git \
    --exclude=public/build --exclude=storage app bootstrap config database lang resources routes tests \
    artisan composer.json composer.lock preview deploy docs
scp -i … /tmp/spanhaul-*.tar.gz techengy@spanhaul.techengysolutions.com:/tmp/
ssh … 'cd ~/spanhaul-verify && tar -xzf /tmp/spanhaul-*.tar.gz && python3 ~/bed-apply-public-path.py && php artisan test'

# Commit and deploy
git add <paths> && git diff --cached --stat && git commit && git push origin main
ssh … 'tail -20 ~/deploy/auto-deploy.log'

# Live verification
ssh … 'cd ~/domains/spanhaul.techengysolutions.com/app && git log --oneline -1 && php artisan route:list | grep <name>'
ssh … 'sha256sum ~/domains/*/public_html/build/assets/<file>'         # compare all five with the local hash
ssh … 'tail -40 ~/domains/spanhaul.techengysolutions.com/app/storage/logs/laravel.log'

# Read a page as a real user (read-only, throwaway session)
ssh … 'cd ~/domains/spanhaul.techengysolutions.com/app && PROBE_URL=https://control.techengysolutions.com/companies php artisan tinker --execute="require \"/tmp/read-page.php\";"'

# Real browser proof at phone width, against the live stylesheet
cd /home/user/spanhaul-code/preview/table-check && node check.mjs --css live
```

---

*If you inherit a workspace where something above does not match reality, say so in the next audit
section and correct this file in the same commit as the discovery. This document is allowed to be wrong
once; it is not allowed to stay wrong.*
