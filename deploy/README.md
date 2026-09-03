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
