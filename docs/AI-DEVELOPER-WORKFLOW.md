# AI Developer Workflow — How This Workspace Stays Small, Safe, and Shippable

This document is for **any AI developer (or human) taking over Spanhaul**. It codifies the workflow you loved: fast, production-safe, workspace-size aware.

Read this + `TAKEOVER.md` + `NEW-SESSION-PROMPT.md` before touching code.

---

## 1. Workspace Size — Why It Matters

Arena snapshots are **best-effort capped at ~128 MB or 10,000 files**. Anything bigger gets truncated and the next session starts broken.

**Excluded from snapshots (do NOT try to persist):**
```
.arena, .cache, .local, .mypy_cache, .next, .nox, .npm, .nuxt, .output,
.parcel-cache, .pytest_cache, .ruff_cache, .svelte-kit, .tox, .turbo,
.venv, .vite, __pycache__, build, coverage, dist, node_modules, out, target,
.git/config, .git/credentials, .git-credentials, .netrc
```
Plus: `vendor/` is technically persisted but **should be treated as disposable**.

**What we do to stay small:**

1. **Never commit `node_modules`, `vendor`, or `public/build` noise manually** — build emits ~120 files, repo tracks ~230 stale extras. Only commit real changes.
2. **Keep `/home/user/uploads/` clean** — sample photos like STO labels are for testing, delete after test or move to `/tmp`. That 4.7M JPG you saw = 6M base64, blows validation and snapshot.
3. **Compress images before OCR tests** — thumbnail to 1024px, JPEG 70% = 98k vs 4.7M. Use PIL:
   ```python
   img.thumbnail((1024,1024)); buf save JPEG quality 70
   ```
4. **Delete one-off test files** — `/tmp/test_b64.txt`, `/tmp/payload*.json` etc after use.
5. **Run `du -sh . && du -sh public/build && ls -lh ~/uploads 2>/dev/null`** at start and before push to see size.
6. **Current healthy size:** repo ~270M with `node_modules`, but snapshot without excluded dirs = ~15-20M. That's intentional.

**Snapshot hygiene checklist (run every session):**
```bash
# 1. Check size
du -sh . ; du -sh public/build 2>/dev/null; ls ~/uploads 2>/dev/null

# 2. Clean temp
rm -rf /tmp/test* /tmp/payload* /tmp/*.log

# 3. Verify no huge files accidentally added
git status --porcelain | head -n 50
find . -type f -size +5M | grep -v node_modules | grep -v vendor | head

# 4. Restore build if mass D lines (snapshot wiped build)
git status --short public/build | head
git restore public/build  # if you see mass D
```

---

## 2. Session Start — Zero Guesswork

```bash
# PHP + extensions (Debian 13)
sudo apt-get update && sudo apt-get install -y php-cli php-mbstring php-xml php-sqlite3 php-curl php-zip php-bcmath php-intl php-gd php-dom

# Composer
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
chmod +x /usr/local/bin/composer

# App deps
cd ~/spanhaul
composer install
npm ci
npm i jsdom --no-save   # for render-check

# Git remote (snapshot wipes .git/config)
git remote add origin git@github.com:techengysolution/Cargobridge-now-Spanhaul.git || git remote set-url origin git@github.com:techengysolution/Cargobridge-now-Spanhaul.git
chmod 600 ~/.ssh/spanhaul-push-20260910 ~/.ssh/spanhaul-ops-20260912
git config user.email "dev@spanhaul.local"
git config user.name "Spanhaul Dev"
git config core.sshCommand "ssh -i ~/.ssh/spanhaul-push-20260910 -o IdentitiesOnly=yes -o StrictHostKeyChecking=no"

# Verify live before touching
curl -s https://spanhaul.techengysolutions.com/health
git log --oneline -3
cat ~/spanhaul/TAKEOVER.md | head -n 50
```

---

## 3. Build → Test → Push — Non-Negotiable Order

**Never claim passing until you actually ran it.**

```bash
npm ci
npm run build          # must be BEFORE tests (Vite manifest needed)
php artisan test       # full suite green
node preview/render-check.mjs  # 0 dead links
```

**Why order matters:**
- `tailwind.config.js` scans `vendor/` + `storage/framework/views/` → bundle changes if vendor present or views stale. Build **before** `composer install` and `artisan test`, or clear views: `php artisan view:clear`
- `VITE_APP_NAME` is inlined at build time — needs `.env` with `VITE_APP_NAME="Spanhaul"` or chunks rehash. CI builds without .env legitimately differ — never commit CI's build output.
- `public/build` in repo has ~230 files, fresh build emits ~120. Extra D lines are stale leftovers — committing their deletion caused 2026-09-03 outage. Local pre-commit hook blocks mass delete with zero additions.

**Stage explicit paths:**
```bash
git add app/Http/Controllers/Whatever.php routes/web.php resources/js/Pages/... public/build
git commit -m "feat: ..."
# never git add -A
```

---

## 4. Deploy — Poller, Not Direct SSH

- Server: `~/domains/spanhaul.techengysolutions.com/app` is the worktree poller updates
- Automation: `~/deploy/auto-deploy.sh` cron `*/3 * * * *`, log `~/deploy/auto-deploy.log`, locks `~/deploy/.lock`, bad commit marker `~/deploy/.last-bad-commit`
- Flow: fetch → known-bad skip → reset --hard → composer install → pre-flight (manifest, config:cache, migrate, boot, smoke /up on 127.0.0.1:8199) → atomic webroot swap per host (keeps `.build-prev`) → live health `/health` on all hosts → rollback on fail → self-upgrade script → clear bad marker
- Your duty: commit `public/build` (with manifest), push to `main`, watch log: `tail -f ~/deploy/auto-deploy.log`, verify `curl https://spanhaul.techengysolutions.com/health` ×4 hosts
- Manual fallback (if poller stuck): `cd ~/domains/spanhaul.techengysolutions.com/app && git pull origin main && composer install --no-dev -o && php84 artisan config:cache`
- **Never rewrite crontab via `(crontab -l | grep -v) | crontab -`** — 12 Sep it deleted deploy + queue + backups silently. Edit file by hand, verify line count, ensure `auto-deploy.sh` + `schedule:run` still present.

---

## 5. Production Safety — Highest Priority

- **Never offline intentionally**, no destructive DB, no blind config replace, have rollback
- `.env` lives only on server, never in git. After edit: `php84 artisan config:cache` and read back via `php84 artisan tinker --execute="echo config(...)"` — cached config is what app uses
- Secrets never in chat/docs/git — not API keys, .env values, private keys. Report count/boolean, never value
- **Key inventory CLOSED (12 Sep 2026):** reuse existing keys, do NOT mint new:
  - `spanhaul_server_20260905` server read-only (poller)
  - `spanhaul-push-20260910` push read/write (dev)
  - `spanhaul_dev_20260902` DirectAdmin panel — do not delete
  - `spanhaul-ops-20260912` dev shell in `authorized_keys`
  - GitHub has exactly 2 deploy keys matching above. Rotate only on compromise/offboarding
- After snapshot restore: `chmod 600` keys, `chmod +x` composer phar, re-add git remote, `composer reinstall tightenco/ziggy` if login 500, `git restore public/build` if mass D

---

## 6. Owner Communication — Non-Technical

- Plain English, short, numbered steps, **one command per line** (multi-line pastes break terminal)
- Say what to type, expected output, common mistake
- Never ask owner to run what you can run via `spanhaul-ops-20260912` SSH
- Finish every reply with completed result, not plan
- Business rules that must survive any change:
  - Tracking numbers primary UI, shared links prefill tracking number
  - SMS preferred, SMS-first fallback in `CustomerNotificationService`/`PackageWorkflowService` must survive
  - Never rename `cargobridge_*` templates
  - Preserve dev key `spanhaul_dev_20260902`, enquiries to `info@techengysolutions.com`
  - Do not expand scope without approval

---

## 7. Feature Patterns We Use

**AI Vision (Gemini) — when to use:**
- Primary model `config('ai.model','gemini-3.5-flash')` + fallback loop `[primary, 3.5-flash, 3.6-flash, 3-flash-preview, flash-latest]` continue on NOT_FOUND/UNAVAILABLE 404/503, log `Gemini parse attempt failed model+error` to `csp-*.log`
- Vision needs `maxOutputTokens 600` (3.5-flash thinking uses ~300 tokens, 150 truncates with MAX_TOKENS)
- Image validation `max:10000000` for phone photos, compress client-side to 1280px JPEG 70%
- Prompt: return ONLY tracking, ignore phone 11 digits starting 1, ignore Chinese/handwritten
- Tested with STO `773429255526095` label

**Phone-native barcode scanner first (user preference):**
- Use `BarcodeDetector` API (Chrome/Android) for instant `code_128`, `ean_13` etc — no AI, offline, fastest
- Request camera via `getUserMedia({video:{facingMode:{ideal:'environment'}}})` on button click — triggers native Allow dialog
- Handle `NotAllowedError` → guide to lock icon → Permissions → Allow → Retry, don't require manual Chrome settings page
- Show `✓ Phone barcode scanner ready` vs `⚠ not supported — AI fallback available`
- Capture → try BarcodeDetector on captured frame, only show "Try AI OCR (fallback)" button if fails or not supported
- This satisfies: "shouldn't use AI, use normal default barcode scanner unless not supported"

**Camera component robustness:**
- Attach stream via `useEffect` watching `open+stream+videoRef`, not setTimeout
- `video.srcObject = stream`, `onloadedmetadata → play()`, handle autoplay block
- Keep `streamRef` for cleanup, stop tracks on close/unmount
- Show "Requesting camera permission… Tap Allow" overlay, not black

---

## 8. Verification Checklist Before Push

```
[ ] npm ci && npm run build — built, no vite not found
[ ] php artisan test — green (or known pre-existing fails documented)
[ ] node preview/render-check.mjs — 0 dead
[ ] git status --porcelain — only intended files, no mass D in public/build unless real
[ ] du -sh . — under 300M with node_modules, public/build ~1-2M
[ ] No secrets in diff: git diff --cached | grep -i api_key etc
[ ] Commit message explains what + why + tested
[ ] Push with GIT_SSH_COMMAND using spanhaul-push-20260910, chmod 600
[ ] Watch ~/deploy/auto-deploy.log → deploy done <new sha>
[ ] curl /health ×4 hosts 200
```

---

## 9. For Next AI — Copy This Flow

If you are a new AI session, do this verbatim:

1. Read `TAKEOVER.md` fully, then this file
2. Run size check + git status + health curl — report what you see, not what you assume
3. Rebuild toolchain per §2 if snapshot wiped
4. Make changes in small, explicit file adds
5. Build → test → render-check → push → watch deploy log → verify health
6. Keep workspace clean: delete /tmp, compress images, don't add >5M files
7. Never mint keys, never expose secrets, never offline prod
8. Finish with plain-English summary for owner + technical summary for dev

This is the flow that kept deploys green from `b7c1c86` to `41febd2` with zero downtime and snapshot under limit.

---
*Last updated: 2026-09-20 — includes tracking label scanner (phone native first, AI fallback), camera permission fix, workspace size hygiene.*
