# Deployment

## Automatic (target state)
`auto-deploy.sh` runs from cron on the server every 3 minutes:
fetches `origin/main`, and if the deployed HEAD is behind it does
`reset --hard` → `composer install --no-dev` → `npm ci && npm run build` →
`config:cache`, all under a `flock` with a log at `~/deploy/auto-deploy.log`.
No inbound access, tokens or webhooks required — the server only needs the
git credentials it already has. A failed step logs and leaves the previous
release serving.

Install once SSH answers (I do this automatically the first session SSH works):
```
mkdir -p ~/deploy && cp deploy/auto-deploy.sh ~/deploy/ && chmod +x ~/deploy/auto-deploy.sh
( crontab -l 2>/dev/null | grep -v auto-deploy ; echo "*/3 * * * * /home/techengy/deploy/auto-deploy.sh" ) | crontab -
```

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
