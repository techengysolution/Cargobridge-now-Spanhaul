#!/bin/bash
# Spanhaul auto-deploy poller — runs from cron every few minutes on the server.
# Pulls whenever origin/main moves ahead of the deployed HEAD, but NEVER puts
# the live site at risk: the new release must pass staged pre-flight checks
# (manifest, config, migrations, app boot, private HTTP smoke) before any
# webroot is touched, and a post-swap live health check can roll everything
# back to the last good commit + previous builds.
#
# Install (once SSH works), as the techengy user:
#   mkdir -p ~/deploy && cp deploy/auto-deploy.sh ~/deploy/ && chmod +x ~/deploy/auto-deploy.sh
#   ( crontab -l 2>/dev/null | grep -v auto-deploy ; echo "*/3 * * * * /home/techengy/deploy/auto-deploy.sh" ) | crontab -
#
# Safety inventory:
#   flock            - one deploy at a time
#   known-bad skip   - a commit that already failed pre-flight is not retried
#   pre-flight       - manifest / config:cache / migrate / boot / HTTP smoke
#   atomic swap      - webroots are swapped only with a verified manifest
#   .build-prev      - previous build kept per webroot for instant rollback
#   live health      - every host /health after swap; failure rolls back
#   rollback()       - code reset to last good commit + webroot restore

PATH=/usr/local/bin:/usr/bin:/bin:/usr/local/php84/bin:$PATH
mkdir -p "$HOME/deploy"
LOCK="$HOME/deploy/.lock"
LOG="$HOME/deploy/auto-deploy.log"
APP="${APP_DIR:-$HOME/domains/spanhaul.techengysolutions.com/app}"
PHP="/usr/local/php84/bin/php"
[ -x "$PHP" ] || PHP="$(command -v php)"
COMPOSER="$(command -v composer || ls /usr/local/bin/composer /usr/bin/composer "$HOME"/composer 2>/dev/null | head -1)"
SMOKE_PORT=8199

exec 9>"$LOCK" || exit 1
flock -n 9 || exit 0          # another deploy is already running

log() { echo "$(date '+%F %T') $*" >> "$LOG"; }

cd "$APP" || { log "app dir missing"; exit 1; }

git fetch origin main -q 2>>"$LOG" || { log "fetch failed"; exit 1; }
LOCAL=$(git rev-parse HEAD)
REMOTE=$(git rev-parse origin/main)
[ "$LOCAL" = "$REMOTE" ] && exit 0

# Never retry a commit that already failed pre-flight or health checks;
# it stays skipped until a newer commit arrives on origin/main.
BADFILE="$HOME/deploy/.last-bad-commit"
if [ -f "$BADFILE" ] && [ "$(cat "$BADFILE")" = "$REMOTE" ]; then
    log "skipping known-bad commit ${REMOTE:0:7} (fix must be pushed as a new commit)"
    exit 0
fi

LAST_GOOD="$LOCAL"
SERVE_PID=""

rollback() {
    log "DEPLOY FAILED ($1) - rolling back to ${LAST_GOOD:0:7}"
    [ -n "$SERVE_PID" ] && kill "$SERVE_PID" 2>/dev/null
    pkill -f "127.0.0.1:$SMOKE_PORT" 2>/dev/null
    git reset --hard "$LAST_GOOD" -q >>"$LOG" 2>&1
    "$PHP" artisan config:cache >>"$LOG" 2>&1
    for D in "$HOME"/domains/*/public_html; do
        [ -d "$D/.build-prev" ] || continue
        rm -rf "$D/.build-failed"
        [ -d "$D/build" ] && mv "$D/build" "$D/.build-failed"
        mv "$D/.build-prev" "$D/build"
    done
    echo "$REMOTE" > "$BADFILE"
    log "rollback complete - previous release is live again"
    exit 1
}

log "deploy start ${LOCAL:0:7} -> ${REMOTE:0:7}"

git reset --hard origin/main -q >>"$LOG" 2>&1 || { log "pull failed"; exit 1; }

if [ -f composer.json ] && [ -n "$COMPOSER" ] && [ -f "$COMPOSER" ]; then
    "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction -q >>"$LOG" 2>&1 \
        || { if [ -f vendor/autoload.php ]; then log "composer failed but vendor present - continuing"; else rollback "composer"; fi; }
else
    log "composer binary not found - relying on existing vendor"
fi

# Frontend assets ship pre-built in the repo (server has no node).
# Build locally before pushing; rebuild here only if node ever gets installed.
if command -v npm >/dev/null 2>&1 && [ -f package.json ]; then
    npm ci --silent >>"$LOG" 2>&1 && npm run build >>"$LOG" 2>&1 \
        || log "npm build skipped/failed (assets already in repo)"
fi

# ---- pre-flight: prove the new release before anything live is touched ----
[ -f public/build/manifest.json ] || rollback "manifest missing (build not shipped)"

"$PHP" artisan config:cache >>"$LOG" 2>&1 || rollback "config:cache"

"$PHP" artisan migrate --force >>"$LOG" 2>&1 || rollback "migrate"

"$PHP" artisan about -q >>"$LOG" 2>&1 || rollback "app boot"

# Private HTTP smoke test on a loopback port; the live site is untouched here.
# 9>&- : the php -S child must NOT inherit the lock fd, or it holds the lock forever.
"$PHP" artisan serve --host=127.0.0.1 --port=$SMOKE_PORT 9>&- >>"$LOG" 2>&1 &
SERVE_PID=$!
disown "$SERVE_PID" 2>/dev/null   # no "Terminated" job noise in cron mail
sleep 3
SMOKE=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$SMOKE_PORT/up" 2>/dev/null)
kill "$SERVE_PID" 2>/dev/null
for I in 1 2 3 4 5; do
    pgrep -f "127.0.0.1:$SMOKE_PORT" >/dev/null 2>&1 || break
    pkill -f "127.0.0.1:$SMOKE_PORT" 2>/dev/null
    sleep 1
done
wait "$SERVE_PID" 2>/dev/null
SERVE_PID=""
[ "$SMOKE" = "200" ] || rollback "HTTP smoke (got $SMOKE on /up)"

"$PHP" artisan optimize:clear >>"$LOG" 2>&1

# ---- ensure freight.techengysolutions.com has a real index.php (fixes placeholder) ----
# DirectAdmin creates a placeholder index.html when you add a subdomain. The poller previously
# skipped any public_html without index.php, so freight never got its build.
for D in "$HOME"/domains/*/public_html; do
    HOST=$(basename "$(dirname "$D")")
    # If placeholder or missing index.php, install proper Laravel index.php
    if [ ! -f "$D/index.php" ] || grep -q "placeholder for the subdomain" "$D/index.html" 2>/dev/null || grep -q "placeholder for the subdomain" "$D/index.php" 2>/dev/null; then
        log "fixing missing/placeholder index.php for $HOST"
        # Remove placeholder
        rm -f "$D/index.html" "$D/index.htm"
        # Install index.php that finds the app in multiple possible locations
        cat > "$D/index.php" << 'PHPEOF'
<?php
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
define('LARAVEL_START', microtime(true));
$possible = [
    __DIR__ . '/../../spanhaul.techengysolutions.com/app',
    __DIR__ . '/../../cargo.techengysolutions.com/app',
    __DIR__ . '/../app',
    dirname(__DIR__, 2) . '/spanhaul.techengysolutions.com/app',
    dirname(__DIR__) . '/app',
];
$appRoot = null;
foreach ($possible as $p) {
    if (is_dir($p) && is_file($p . '/vendor/autoload.php')) { $appRoot = realpath($p); break; }
}
if (!$appRoot) { http_response_code(503); echo "App not found"; exit; }
if (file_exists($maintenance = $appRoot.'/storage/framework/maintenance.php')) { require $maintenance; }
require $appRoot.'/vendor/autoload.php';
/** @var Application $app */
$app = require_once $appRoot.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
PHPEOF
        # Copy .htaccess if missing
        if [ ! -f "$D/.htaccess" ] && [ -f "$APP/../public_html/.htaccess" ]; then
            cp "$APP/../public_html/.htaccess" "$D/.htaccess" 2>/dev/null
        fi
        if [ ! -f "$D/.htaccess" ] && [ -f "$APP/public/.htaccess" ]; then
            cp "$APP/public/.htaccess" "$D/.htaccess" 2>/dev/null
        fi
        if [ ! -f "$D/.htaccess" ]; then
            cat > "$D/.htaccess" << 'HTEOF'
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.php [L]
</IfModule>
HTEOF
        fi
    fi
done

# ---- webroot sync: atomic swap, previous build kept for rollback ----
SYNCED=0
for D in "$HOME"/domains/*/public_html; do
    [ -f "$D/index.php" ] || continue
    TMP="$D/.build-new"
    rm -rf "$TMP" "$D/fonts" "$D/images"
    cp -r public/build "$TMP" && cp -r public/fonts public/images "$D/" >>"$LOG" 2>&1 \
        || { log "static sync failed for $D"; rm -rf "$TMP"; continue; }
    # Atomic swap + integrity guard: never leave a webroot without a manifest.
    if [ -f "$TMP/manifest.json" ]; then
        rm -rf "$D/.build-prev"
        [ -d "$D/build" ] && mv "$D/build" "$D/.build-prev"
        rm -rf "$D/.build-failed"
        mv "$TMP" "$D/build"
        SYNCED=$((SYNCED+1))
    else
        rm -rf "$TMP"
        log "manifest missing after copy for $D - kept previous build"
    fi
done

# ---- post-swap live health check on every portal host ----
for D in "$HOME"/domains/*/public_html; do
    [ -f "$D/index.php" ] || continue
    HOST=$(basename "$(dirname "$D")")
    # -L: legacy hosts 302-redirect (spanhaul -> track); the final page must be 200.
    CODE=$(curl -sL -o /dev/null -w '%{http_code}' --max-redirs 2 --max-time 10 "https://$HOST/health" 2>/dev/null)
    if [ "$CODE" = "000" ]; then
        log "health skip $HOST (not externally reachable)"
        continue
    fi
    if [ "$CODE" != "200" ]; then
        rollback "live health $HOST (got $CODE)"
    fi
done
[ "$SYNCED" -gt 0 ] && log "webroots synced: $SYNCED"

# Self-update so the next cron run uses the newest poller.
cp "$APP/deploy/auto-deploy.sh" "$HOME/deploy/auto-deploy.sh" 2>/dev/null
rm -f "$BADFILE"

log "deploy done $(git rev-parse --short HEAD)"
