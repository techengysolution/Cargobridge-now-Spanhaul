# Spanhaul — the working method

**How work gets done on this platform, written so another developer can take over without re-learning
it the hard way.**

Status: current as of 2026-09-30 · live HEAD `aa32a658` · supersedes the earlier version of this file
(which described a local PHP toolchain and a poller-only deploy that no longer match reality: there is
no PHP in the sandbox, and deploys now follow a push).

**Read this first: the keys.** They live in `/home/user/keys`, they survive the snapshot, and **you never
mint new ones**. A missing key is an incident to report, not a gap to fill by generating a replacement —
the server, GitHub and the owner's website repo trust these exact keys, and a fresh key would simply be
refused while looking like it should work.

| Key | What it is for | Authenticates as |
|---|---|---|
| `spanhaul-ops-20260923` | Every SSH to the server: bed sync, bed tests, live checks, deploy log | `techengy@spanhaul.techengysolutions.com` |
| `spanhaul-push-20260910` | `git push` of the app repo; set as `core.sshCommand` | GitHub deploy key on `techengysolution/Cargobridge-now-Spanhaul` |
| `techengy-web-push-20260927` | The owner's own website repo (`techengy-web`), patch awaiting his write access | GitHub deploy key (owner adds it) |
| `spanhaul-ops-20260912` | Older server key, superseded by `…-20260923`; kept until the owner says retire | `techengy@…` (same account) |

Modes revert every session: `chmod 700 /home/user/keys && chmod 600 /home/user/keys/*`.
`tools/session-start.sh` restores them, plus the git identity, the remote and the push key.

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
11. **Never mint a key.** No new SSH keys, no new deploy keys, no new GitHub tokens, no new API keys. The
    existing ones are what the server, GitHub and the owner already trust. If one is missing, unreadable or
    refused: stop, say so in plain English, and check `keys/` (the snapshot sometimes drops modes, not
    files). Regenerating is not a fix — it silently invalidates what everyone else is holding.
12. **Reuse what exists before writing anything.** The platform already has a parser, a totals rule, a
    notification service, a menu component, harnesses, guardrails. Most duplicated work here was a second
    copy of something that already existed; the picker in §BO found its carton rule in `PackageTotals`
    rather than writing a third one.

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
[ -d node_modules ] || npm ci                  # the app
[ -d preview/node_modules ] || (cd preview && npm ci)   # every browser harness needs this one too
bash tools/browser-setup.sh                    # Chrome's shared libraries (snapshot drops ~/.local)
```

The snapshot drops `node_modules` **twice over** (app and `preview/`) and `~/.local/chrome-libs`, and
`preview/mobile-audit/dist` has to be rebuilt before the phone audit can run. `tools/session-start.sh`
now restores all of it; run it first, and treat a harness that dies with "loading shared libraries" as
this, not as a broken harness.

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
npm run build                                   # produces public/build/{manifest.json,assets/*}
bash deploy/guardrails/run-all.sh               # the teeth: secrets, debug residue, stale build,
                                                # phone layout, house voice, built assets staged
node preview/render-check.mjs                   # 358 checks: every public page renders, 372 links

# the browser battery (14 harnesses — see §6)
export PUPPETEER_CACHE_DIR=/home/user/.cache/puppeteer
export LD_LIBRARY_PATH=/home/user/.local/chrome-libs/usr/lib/x86_64-linux-gnu
node preview/check-all.mjs                      # all 14 in one run, ~2.5 minutes
```

`npm run check` catches what a build cannot: undefined React variables, dead links, and the
mobile/table guard added after §AH. If you added a check, **prove it bites** — break the thing on
purpose, watch it fail, put it back (§8).

There is no PHP locally: syntax and behaviour are proven on the bed (Step 5).

### Step 5 — Test on the bed, exactly

```bash
# 1. sync the working tree to the bed (tarball + extract + public-path patch, in one command)
bash /home/user/tools/bed-sync.sh

# 2. a filtered run while iterating — and read the failure HERE, not through bed-full.sh
ssh -i /home/user/keys/spanhaul-ops-20260923 -o IdentitiesOnly=yes techengy@spanhaul.techengysolutions.com \
  "cd ~/spanhaul-verify && php artisan test --filter=YourNewTest"

# 3. the full suite before every commit
bash /home/user/tools/bed-full.sh             # 697 tests / ~9,600 assertions / ~3.5 min
```

**`bed-full.sh` truncates failing-test diffs.** It is for the green run; when something is red, SSH in
and run the filter directly, or you will be reading a summary line instead of the assertion — that cost
a round trip on the parser work (§BN). Successive SSH connections are also rate-limited by the host: if
you get `kex_exchange_identification`, wait a minute and make ONE connection instead of retrying in a
loop.

The bed **must** be told to use its own public path after any tarball that contains `bootstrap/app.php`:
`python3 ~/bed-apply-public-path.py` (it is idempotent, and it prints "bed patch present"). Skip it and
tests fail against a stale `/home/techengy/public_html` — a fake failure that has already cost one
debugging session. The bed has no node/npm, and it keeps its own sqlite database.

### Step 6 — Commit

```bash
# The snapshot leaves ~300–500 `D public/build/...` deletions that are NOT real: the files are on disk.
# Resurrect them first (a `vite build` removes old hashed names), then stage the build.
git checkout -- $(git diff --name-only --diff-filter=D -- public/build)
git add -A -f public/build $(git status --porcelain -- public/build | grep '^??' | awk '{print $2}') \
        <explicit source paths>
git diff --cached --stat | tail -3      # review; expect sources + new hashed assets
bash deploy/guardrails/06-no-absolute-staging.sh   # proves no built asset is staged for deletion
git commit            # first line: what changed, for a person. Body: why.
```

**If guardrail 06 says a built asset is staged for deletion, you forgot the resurrect line.** And after a
snapshot, `deploy/guardrails/*.sh` come back mode 644: `chmod 755 deploy/guardrails/*.sh` (or
`git checkout -- deploy/guardrails/`) before staging, or the commit carries 11 mode-only changes nobody
wanted — that happened twice on 28 September.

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

### 6.2b The battery, and the screens that only exist after a tap

```bash
cd /home/user/spanhaul-code
export PUPPETEER_CACHE_DIR=/home/user/.cache/puppeteer
export LD_LIBRARY_PATH=/home/user/.local/chrome-libs/usr/lib/x86_64-linux-gnu
node preview/check-all.mjs          # 14 harnesses, ~2.5 min — run before every commit
node preview/render-check.mjs       # 358 page checks + 372 links
node preview/{scan-check,table-check,carton-reader}/check.mjs   # individually
```

The **phone audit** (`preview/mobile-audit`) walks all 68 screens in `resources/js/Pages` at 390×844 with
the real stylesheet and measures sideways scroll, off-screen content, overlaps, clipped fields, targets
under 44px and text under 12px. It fails guardrail 08 on any blocking finding. Two lessons worth carrying:

* **A screen that only appears after a tap is never measured.** A fixture may declare `interact:` — a
  function that drives the page the way a person would — and `check.mjs` performs it before measuring.
  Written for the receiving desk's AI preview (§BN) and the package picker (§BO).
* **Prove the interaction opened something.** The first version of the receive interaction "succeeded"
  while opening nothing (the fixture renders the single-package tab, so the button was never in the DOM)
  and the audit stayed green on an unseen screen. Every such probe here asserts the panel exists AND
  reads its contents back (`preview/mobile-audit/probe-*.mjs`). A green run with nothing on screen is
  the most expensive kind of green.

The same class of trap: a **full-page screenshot draws the fixed bottom bar over content it is not
actually covering** (the measured gap was ~100px). Before "fixing" a suspected overlap, measure it.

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

**Live:** `146d29f` — Phase 4 item 10, the offline receiving queue — on top of `aa32a65`/`43cea2c`
(the importer's price wherever the measurements are typed), `9a61e15`, `6860839` and the September work
below. Deploy webroots synced 5; health 200; the owner's queue is being worked one item at a time and
each delivery has a note in `notes/` and a section in `SPANHAUL-TAKEOVER-AUDIT.md` (through §CT).
**Phases 1–3 are complete; Phase 4 is in progress (item 10 shipped, item 11 next); Phase 5 has not
started.** The owner's instruction on 1 October was *"do phase 4 and 5"*.

**Shipped since 25 September:** house voice across all portals; per-portal PWAs that install correctly;
staff-first shared sign-in; the on-device carton reader (barcode ladder, then the printed number under a
pen — nothing leaves the phone by default, and the one path that sends the photo says so); the packing
list read by rules first with only unread lines reaching the model, and those lines named on screen; a
package picker so cargo can be added to a shipment from the Shipments page, on a card layout at phone
widths.

**Item 5 — the six printable documents — is COMPLETE** (bill/invoice, POD, delivery note, waybill, carton
labels at 88mm, batch manifest; the owner supplied the required contents on 28 September). **Part 1**
(`85ab459a`): `App\Support\BillContents` builds the bill's data for **both** doors (office and importer),
the customer's bill is in cedis only, and `BillContentsTest` asserts every line against the rendered page.
**Part 2** (`92df7666`): one presenter per document (`PodContents`, `DeliveryNoteContents`,
`WaybillContents`, plus `BillContents` and the existing labels/manifest data), each document in two
renderers — the browser print views in `resources/views/print/` and the table-based PDF templates in
`resources/views/pdf/` — so the page and the file cannot disagree. PDFs are mPDF ^8.3 (pinned in
`composer.json`/`composer.lock`, which is what the deploy's `composer install` reads) with a Chinese-capable
face committed at `resources/fonts/pdf/` (GB2312 + Latin, both weights, ~2.4 MB each): a browser falls back
to the phone's own fonts, a PDF cannot. Collection now records **who took the goods** (name, phone, relation)
on the package page and from the packages list, and that is what the POD prints.
`PrintableDocumentsTest` (23 tests) and `CollectionRecordTest` (7) hold it.

**Built since (the owner approved Option A on 28 September):** the **navigation reorganisation** —
five job-named groups in every portal (staff TODAY/CARGO/SHIPMENTS/MONEY/COMPANY, control
PLATFORM/COMPANIES/CARGO/RECORDS/SETUP, importer MY CARGO/PAPERWORK/HELP), the renames that end the
Alerts/Notifications collision (`What needs attention` / `Messages sent`, and in Chinese 待处理事项 /
已发送消息 — they used to be the same word, 通知), and empty groups folded away per role. No route
moved. The importer's documents page now links the POD, delivery note and waybill per shipment, and
"Ask the office" is one door that can start a report. `notes/navigation-reorganisation-20260928.txt`
is the spec; **`preview/nav/check.mjs` is the harness** (46 checks: five groups in order per role, no
empty group, ≤6 items, nothing lost against the routes as they were, route names re-checked against
`routes/web.php`). It is discovered by `preview/check-all.mjs` (16 harnesses now).

**Scanner:** the "flashes, then the phone's shutter opens" defect was the **`Permissions-Policy:
camera=()` header** (`app/Http/Middleware/AddSecurityHeaders.php`) refusing `getUserMedia` before any
prompt — the header now says `camera=(self)` and a test pins it.

The live reader is `readLive()` in `resources/js/lib/labelDecode.js`: **one pass per look** off
`LIVE_PASSES`, a 14-step ladder ordered cheapest-and-most-likely first (Code 128 alone across four
frames → other 1D symbologies → everything → two histogram rescues), with the loop looking back to
back and no sleep between looks. `TRY_HARDER` is required (without it the carton Code 128s do not read
at all), and the cost is the **format list**, not the frame: `preview/carton-reader/speed-probe.mjs`
prices a pass at 1–3 ms of canvas work against 29 ms (Code 128 only) to 323 ms (all eleven formats) of
decode — measured on the owner's photographs. The gate in `preview/carton-reader/check.mjs` is about
speed: first look for the everyday carton, ≤4 for the sideways waybill, aim-to-number < 0.7 s, median
look < 0.15 s. Do not "simplify" the format lists back into one list — that is the second the owner
complained about.

**Metering:** `Notification::scopeReached()` (`sent_at` + `provider_reference`) is the single test for
"the gateway took it" — every meter uses it. Never go back to `delivery_status IN ('sent','delivered')`.

**Next in hand:** item 6 (importer photo/evidence UI), item 7 (Google Drive mirror — waits on his Google
Cloud project), item 8 (read-only API v1 via Sanctum). One question is outstanding with the owner: are
sign-in codes billed (as today) or free — his last message said both; see the end of the nav note.

**An importer's paste is a TABLE, one row per carton** (`5474ce4`). The owner,
29–30 September 2026: *"The bulk paste cannot have one quantity same description
… the table has editable spaces by each one item."* The pre-alert dialog renders
one row per tracking number with its own cells — item, cartons, weight kg,
air/sea (his choice), editable until the carton is received in China (his
window). Columns pasted from a sheet fill the cells. The numbers still go as the
plain list, so the server's reading, dedupe and line-by-line reporting are
untouched; the per-row details travel in an optional `rows` field, and a paste
with none behaves exactly as before. `packages.expected_weight` (migration #34)
is the importer's estimate — NOT `actual_weight`, which the warehouse measures
and the air rate is charged on. Bounds mirror the desk's page reader: cartons
1–9,999, weight 0.01–100 t, mode air/sea, a row for a number not in the list adds
nothing, and claiming cargo fills only blanks. The refusal after receipt gives
the importer something to do rather than naming an internal status.

**The defect under it.** `ImporterPackageController::index` sent
`facets.companies` without `customer_id` — the id the pre-alert picker posts. The
picker bound to nothing, the form posted an empty id, and the server refused
every paste from that screen with *"Select a shipping company to pre-alert your
list."* Every other importer screen sends it. Proved by reverting. The test that
catches it asserts the page's own payload, and the harness fixture now mirrors
the server's shape — a fixture that doesn't is how the defect stayed invisible.
The harness's Inertia stub was also made faithful: it returned nothing from
`transform()` and ignored it when recording a visit, so a chained
`form.transform(...).post(...)` threw in the harness while working in production.

**A page of paper is read as a LIST, and every line is a field** (`c044efa`). The
scanner's *Take photo* reads labels; a packing list is not a label, so the page
reader lives on the receiving desk's own list (`receive.note-parse`), the
scanner's barcode-less photograph is offered back as a page, and the rendering
carries the page's own columns — tracking, mark, goods, cartons, weight — every
one editable, because the page is a handwriting read by a machine. Judgement is
the paste path's rule engine (`matchCustomer`/`scoreConfidence`/`isValidTracking`)
so the two doors cannot disagree. The columns travel to the records in a new
OPTIONAL `page_rows` field on the existing receive form: a package created from a
page gets the goods it describes, the cartons it counts and the weight it states
(the count decides volume, the weight decides the air rate — `CargoMeasure`); a
pasted list sends nothing there and is unchanged. Bounds: description trimmed to
255, cartons outside 1–9,999 dropped, weight outside 0–100 t dropped, and a
record that already holds words or a weight is **filled only where it is blank**.
The empty case is a fact to state: "not a list" and "a list whose lines carried
no number" are different, and the endpoint says which happened.

**Two traps from that build.** A test that watched the network for the receive
visit saw nothing — Inertia posts through axios over `XMLHttpRequest`, and
*Apply* fills the list while *Receive all* is what submits it; `preview/note-parse`
now reads the harness's Inertia stub, which records the visit. And `git checkout
-- public/build` after a build restores the OLD manifest over the new one — if
the deletions must be preserved for a rollback, restore them **before** the
build, never after.

**A consolidation is a GROUP, a shipment is a CONTAINER — and the same carton is in both** (`56a3b19`).
The owner's model (29 Sep 2026): a consolidation is one importer's grouped cartons; that importer may also
have loose cartons; both the group and the loose cartons travel on the SAME shipment; a shipment carries
several importers' groups. The data already said this (a carton has `consolidation_id` AND
`shipment_batch_id`) — do not add join tables for it. What was added: `Batches/Show.jsx` (opening a
shipment, grouped by importer, group-as-one-unit with singles beside it), the whole-group actions
(`consolidations.shipment.attach`, `batches.groups.attach|detach`, `batches.packages.detach`), and
`App\Support\BatchCargo` — ONE rule (`refusalsFor()`) and ONE grouping (`of()`) for the page, the actions
and the tests. Behaviour the owner chose explicitly: one carton not ready ⇒ NOTHING moves and the sentence
names that carton; and cargo may come off again (a carton, or a whole group). Cross-company records are
404, not 403 (`BelongsToCompany` scopes them away). Gate: `preview/batch-cargo` (19th harness).

**One rule for which measure leads: volume for sea, weight for air** (`2e9abd61`, `9cb0fb5c`). The
owner's words, looking at a sea shipment's card that showed only "10.00 kg": *"prioritize cbm if the
package is sea, and prioritize weight of the package is air, also in the documents."* The rule is
written ONCE in `app/Support/CargoMeasure.php` (`primary()`, `primaryLabel()`, `ordered()`,
`chargeBasis()`) and read by the shipment card and table, the load manifest, the waybill, the delivery
note, the proof of delivery, the bill and the carton labels, so paper and screen cannot disagree.
`ShipmentBatchController::cbmSumSelect()` is the volume the list never asked for (it uses
`Package::volumeExpression()`, the same SQL the records use). Both figures always print — prioritised,
not censored — the leading one marked "(charged on)" in heavier type, and the manifest adds a sentence
saying what the freight is charged on. Screens print CBM to 3 decimals and weight to 2, the same as the
paper, because the owner reads the card against the manifest. Nothing about the arithmetic changed:
this only orders figures that were already computed. Gate: `preview/row-menu` (also checks both rows'
figures at 390×844 and 1280×800); tests in `BatchGroupStatusTest` and `PrintableDocumentsTest`.

**The row action menu is placed from its trigger** (`9cb0fb5c`). `.row-menu` is `position: fixed`; with
no coordinates it sat at its STATIC position — past the right edge of the batches table on a desktop
("hides itself completely until you zoom in") and off the bottom of a 390px phone screen ("the three
dots don't do anything at all"). It now renders in a `createPortal` on `document.body` and is placed in
a `useLayoutEffect` from the button's rect, clamped (6 px gap, 8 px edge) and flipped above when there
is no room, closing when the page scrolls under it and re-placing on resize. Any future fixed layer:
give it coordinates from the element it belongs to, never trust `position: fixed` alone.

**The scanner opens already looking** (`c246610a`). The start of a scan is a camera (300–800 ms on a
phone) and the desk paid it for every carton, so the camera is now kept warm for a short window after a
scan and released at once on hidden/unmount/photo-path/window-expiry; the `<video>` element and the
panel are never unmounted (rebuilding them re-attaches to the camera, ~500 ms); the phone's own
detector takes every look for the first ten before the ladder shares them (fair alternation halved the
common case: 266 ms vs 705 ms measured); 720p instead of 1080p; `prewarm()` on pointerdown; one frame
(16 ms) between looks instead of 60. Measured finger-to-number, in the page: cold 483 ms → warm 166 ms.
Audit §CE. Do not "fix" the warm camera away: it is owned, timed, and released on every real signal.

**A look must never wait for a download** (`3d4c5d9c`). The scanner is a single-flight look loop; when
round 3 gave the ladder half the looks, the first look of a session parked on the decoder download and
the phone's own detector — the instant path — got no turn. `ensureZxing()` is now synchronous (module
present → ladder; absent → the look ends at once, and the detector takes every look until it lands),
`awaitZxing()` is the waiting variant for the PHOTO reader only, and `warmUp()` is what the scanner
calls at open. A look that waits is a scanner that feels broken. Gate: carton-reader §"the opener"
(1532 ms → 7 ms) + scan-soak's opener measurement. Audit §CD.

**The bulk receiving door reads the list, not just the first word** (`77d74f06`). Owner's 500:
a list pasted importer-first ("Adams\tJT0017898832423") was filed with the NAME as the tracking number
and the waybill as its mark; the batch then died on `Duplicate entry '4-Joshua'` because the paste's
dedupe was case-sensitive while MySQL's unique index is not. The door now asks
`PackingListParser::courierNumberIn()` before trusting a word as a number (the same code the AI preview
uses), dedupes and looks up on file by uppercase, and guards each insert so a refused row is NAMED on
screen instead of killing the batch. House-number lines (PL-0001) are unchanged and pinned by tests.
Watch the collation trap: a plain whereIn() is case-insensitive on MySQL and case-sensitive on the
SQLite bed — say what you mean with UPPER(). Audit §CC.

**A camera belongs to one scan; a look must be allowed to end** (`0fc9991f`). Two ways the scanner
could break under constant use, both found by `preview/scan-soak` (25 scans back to back): closing
the panel while the camera warmed up left the late stream live behind a closed panel (and the
double-tap guard was dead code — `stopLive()` cleared the flag it tested); and one promise that never
settled — the decoder download, the device detector — froze the single-flight loop for ever. Each
camera request now carries its scan (a late stream is stopped on arrival, one request in flight), and
every wait the reader does not own has a deadline (decoder 10 s, detector 1.5 s, give up after three).
Check-all is 17 harnesses now. Audit §CB.

**A video element is not an image** (`42647970`). The live scanner read nothing, ever, because the
reader sized each frame with `naturalWidth || width` and the live frame is a `<video>`: no
`naturalWidth`, and `width` is an HTML attribute that is 0 under CSS. Every frame was drawn 0×0.
No harness saw it — photographs answer `naturalWidth`, canvases answer `width`, and the harnesses
fed it only those. `preview/carton-reader` now streams a canvas into a real `<video>` and requires a
read from it. If you test a reader, test the frame source the app actually hands it. Audit §CA.

**One address, one portal — and no portal hands you to another** (`35c8c1a7`). Owner, 29 September
2026: *"It should open the freight portal. That alone."* Three rules now hold that, and each one is a
regression that actually happened:

1. `UsePortalIdentity` serves an account on a host only when that account belongs to it — an owner is
   not staff, a company member is not the owner. A mismatch is "this host does not know you": its own
   sign-in page. (Before this, the owner's console credentials typed into the FREIGHT sign-in left the
   browser authenticated as the owner on the staff host, and the staff dashboard sent it to
   `control.…/dashboard` — on every later opening of the app. Reproduced on the bed first; the
   reproduction is now `PortalStaysOnItsHostTest`.)
2. `UsePortalIdentity::stepAside()` replaces every `redirect()->route('owner.dashboard')` that used to
   live on staff screens, and it returns a **relative** `/login`: a relative path cannot leave the host
   it was asked on. It logs this browser out of this portal first (slot and remember-me), or the guest
   middleware bounces the dashboard back for ever.
3. `LoginRequest` refuses an account that belongs to the other portal, on the form, with a sentence in
   en/zh. Nothing is signed in, so nothing can be carried across.

The console is unaffected, and the owner's deliberately-started staff preview (SupportAccessController)
is the one crossing that is meant to happen — it stands the identity layer down on purpose via its
session keys, and `PortalStaysOnItsHostTest` pins it.

**Billing reads a fact, not a state** (`56b67fee`): `Notification::scopeReached()` — `sent_at` plus a
provider reference — is the one test for "the company paid for this message", and every meter reads it
(statement, per-package split, importer bill, free allowance). Do not go back to filtering on
`delivery_status`: a `read` row WAS sent, and a queued row that an old bug marked read was not.
`preview/scan-live/` holds the live scanner's twelve checks; `carton-reader` gates on aim-to-number time
and now runs the whole decode ladder a second time with the CPU throttled 4× (a phone-class clock), because
the owner reads labels on a phone. Two rules for the live path, learned the hard way and not to be undone:
the format list IS the cost of a look (Code 128 first, one pass per look — see the `labelDecode.js`
docblock for the measured table), and the decoder download must start when the scanner opens, not at the
first look (`loadZxing` has to stay the memoized promise in `TrackingLabelScanner.jsx`). Behind those: **item 11, the second warehouse** (next —
the warehouse record and its settings exist; the package lists, the cargo-details queue, the shipment's
own record, Ghana's view of the origin and the importer's supplier-card address do not use it yet), then
Phase 5: per-company switches, guided onboarding, sales pipeline (half built), 2FA, tenant export and
erasure. **Built 1 October:** the offline receiving queue (`146d29f`) — captures kept in the phone's own
database with no signal, sent when it returns, under the identifier the phone made up so nothing is
applied twice; a carton a colleague verified is a conflict the clerk settles (§CT). **Deferred by the owner, not cancelled:** the WhatsApp callback repair and the SMS delivery
status webhook — revisit before the WhatsApp switch-on.

**Waiting on the owner** (do not start the dependent work): the Google Cloud project for Drive; the
merchant account and Meta business verification (both switch-on gated); MoMo details for the bill's
payment block if they are not in company settings; retirement of the old `spanhaul-ops-20260912` key.

**Queued but not approved:** tenant domains (the answer he asked for is `notes/tenant-domains-20260928.md`
— per-company subdomain, addresses as data; he has not scheduled it).

**Workspace hygiene** (he asked on 28 September; do this whenever the workspace grows): delete what is
generated — `preview/*/shots`, `preview/*/dist`, `node_modules`, log files — keep the app, the records
(`audit/`, `notes/`, `evidence/`, `docs/`), the builders and the keys. Run `git reflog expire --expire=now
--all && git gc --prune=now` in the repo: on 28 September that took the workspace from **99 MB / 3,840
files to 78 MB / 882 files**, and 2,921 of the removed files were loose git objects. `.git` (60 MB) is
the floor because every commit carries the built assets, and that is deliberate — the server has no Node.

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
cd /home/user/spanhaul-code
[ -d node_modules ] || npm ci
[ -d preview/node_modules ] || (cd preview && npm ci)
bash /home/user/tools/browser-setup.sh
npm run build
bash deploy/guardrails/run-all.sh
node preview/render-check.mjs
node preview/check-all.mjs          # 14 harnesses (needs the two exports above)

# Bed
bash /home/user/tools/bed-sync.sh
ssh … 'cd ~/spanhaul-verify && php artisan test --filter=X'    # read failures here
bash /home/user/tools/bed-full.sh                              # green runs only

# Workspace hygiene
rm -rf preview/*/shots preview/*/dist
git reflog expire --expire=now --all && git gc --prune=now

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
