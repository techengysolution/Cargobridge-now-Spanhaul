# Deployment

## Automatic (target state)
`auto-deploy.sh` runs from cron on the server every 3 minutes:
fetches `origin/main`, and if the deployed HEAD is behind it does
`reset --hard` → `composer install --no-dev` → `npm ci && npm run build` →
`config:cache`, all under a `flock` with a log at `~/deploy/auto-deploy.log`.
No inbound access, tokens or webhooks required — the server only needs the
git credentials it already has. A failed step logs and leaves the previous
release serving.

**Already installed since 5 Sep 2026** — the `*/3 * * * * /home/techengy/deploy/auto-deploy.sh`
line is in the account crontab (verified 13 Sep). If the line is ever missing, restore it through
DirectAdmin → Advanced Features → Cron Jobs.

**Never pipe-rewrite that crontab** with an idiom like
`( crontab -l | grep -v x ; echo "new line" ) | crontab -`. This account's crontab is
DirectAdmin-managed (`#direct_crons enabled` header), and on 12 Sep 2026 exactly that pattern
collapsed the file to a single line — poller, scheduler and all three backup jobs gone, silently,
while every URL kept returning 200. Any new recurring work belongs in `routes/console.php`
(the `*/1` `schedule:run` line is the app's scheduler entry point), not in a new cron line.

Bootstrap on a brand-new account only (do NOT run when the crontab already has jobs):
```
mkdir -p ~/deploy && cp deploy/auto-deploy.sh ~/deploy/ && chmod +x ~/deploy/auto-deploy.sh
```
then add the `*/3` line via the DirectAdmin cron UI.

## Manual (fallback)
```
cd ~/domains/spanhaul.techengysolutions.com/app
git pull origin main
composer install --no-dev -o
npm ci && npm run build
php artisan config:cache
```

## Local workspace guard-rails (agent sessions)
- Snapshots wipe `public/build` and `node_modules` (excluded directory names) and roll back `.git/config`; the build survives only in git.
- After any restore: re-set git identity/remote/sshCommand, then check `git status --short` FIRST. `D public/build/...` lines mean the wipe happened - run `git restore public/build` before committing anything.
- NEVER use `git add -A`. Stage explicit paths. A local `.git/hooks/pre-commit` guard aborts any commit that deletes >20 tracked `public/build` files with zero additions (the exact accident that caused the 2026-09-03 asset outage).
- Real builds still commit fine: `npm run build && git add -f public/build` (deletions + additions pass the guard).

## SMS (Arkesel) go-live
1. Create an Arkesel account and register the alphanumeric sender ID `TECHENGY` (business: Techengy Solutions). Approval takes a few business days.
2. On the server `.env` (app worktree) add:
   - `ARKESEL_API_KEY=<key from Arkesel dashboard>`
   - `SMS_SENDER_ID=TECHENGY`
   - `NOTIFICATION_SIMULATION=false`
   then `php artisan config:cache`.
3. Until the key exists the system stays in simulation/app mode automatically; WhatsApp remains available per customer as a second channel.

## Deploy safety (poller v4)
Every cycle now proves the release before the live site can feel it:
1. known-bad skip: a commit that already failed is never retried (fix = new commit);
2. pre-flight after pull: manifest present, `config:cache`, `migrate --force`, app boot (`artisan about`), private HTTP smoke on 127.0.0.1:8199 `/up`;
3. webroot swap stays atomic and keeps `.build-prev` per host;
4. post-swap live `/health` on every portal host; any failure rolls the code back to the last good commit and restores `.build-prev` builds;
5. rollback writes `.last-bad-commit` so cron does not hammer the broken release.

Known past incidents (fixed in v4): the loopback smoke server inherited the
flock fd and, orphaned, blocked every later cycle (`9>&-` + reap loop now);
the post-swap health probe treated the legacy host's 302 redirect as failure
(`curl -sL` now follows it).


## Webroot `.htaccess` asset cache stanza (applied to all 4 hosts 13 Sep 2026)
The poller never touches `public_html/.htaccess` files, so this lives outside
git on purpose — but any NEW webroot needs it re-applied verbatim:

```
    <IfModule mod_setenvif.c>
        SetEnvIf Request_URI "^/build/assets/" SPANHAUL_IMMUT
    </IfModule>
    <IfModule mod_headers.c>
        Header set Cache-Control "public, max-age=31536000, immutable" env=SPANHAUL_IMMUT
    </IfModule>
```

Scoped to `/build/assets/` only: content-hashed filenames may cache forever;
`/build/manifest.json` must NOT (it changes to point at new hashes each deploy).
The `<IfModule>` wrappers make a mistake impossible to take the site down —
unsupported modules ignore the block silently. Verify after applying:
`curl -sI https://<host>/build/assets/<any>.js | grep -i immutable` → 1 line.
