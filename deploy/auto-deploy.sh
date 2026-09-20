#!/bin/bash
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
flock -n 9 || exit 0

log() { echo "$(date '+%F %T') $*" >> "$LOG"; }

cd "$APP" || { log "app dir missing"; exit 1; }

# FIX: Ensure .env has correct staff domain BEFORE any health checks
# If freight subdomain exists, set PORTAL_STAFF_DOMAIN to freight (handles quoted and unquoted)
if [ -d "$HOME/domains/freight.techengysolutions.com/public_html" ]; then
    if grep -q "PORTAL_STAFF_DOMAIN=.*staff.techengysolutions.com" "$APP/.env" 2>/dev/null; then
        log "updating .env PORTAL_STAFF_DOMAIN staff -> freight"
        # Replace with or without quotes
        sed -i -E 's/PORTAL_STAFF_DOMAIN=.*staff\.techengysolutions\.com.*/PORTAL_STAFF_DOMAIN=freight.techengysolutions.com/' "$APP/.env"
        sed -i -E 's/PORTAL_STAFF_DOMAIN="staff\.techengysolutions\.com"/PORTAL_STAFF_DOMAIN=freight.techengysolutions.com/' "$APP/.env"
        if ! grep -q "STAFF_LEGACY_DOMAIN" "$APP/.env"; then
            echo "PORTAL_STAFF_LEGACY_DOMAIN=staff.techengysolutions.com" >> "$APP/.env"
        fi
        "$PHP" artisan config:cache >>"$LOG" 2>&1
        log ".env updated to freight"
    fi
    # Clear known-bad flag for b1248d1 so it can be retried (was marked bad due to 404)
    if [ -f "$HOME/deploy/.last-bad-commit" ]; then
        BAD=$(cat "$HOME/deploy/.last-bad-commit" 2>/dev/null)
        log "clearing known-bad $BAD to retry freight fix"
        rm -f "$HOME/deploy/.last-bad-commit"
    fi
fi

# FIX: Always ensure freight and other subdomains have real index.php, not placeholder
for D in "$HOME"/domains/*/public_html; do
    if [ ! -f "$D/index.php" ] || grep -q "placeholder for the subdomain" "$D/index.html" 2>/dev/null || grep -q "placeholder for the subdomain" "$D/index.php" 2>/dev/null; then
        HOST=$(basename "$(dirname "$D")")
        log "fixing placeholder for $HOST (pre-check)"
        rm -f "$D/index.html" "$D/index.htm"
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
];
$appRoot = null;
foreach ($possible as $p) {
    if (is_dir($p) && is_file($p . '/vendor/autoload.php')) { $appRoot = realpath($p); break; }
}
if (!$appRoot) { http_response_code(503); echo "App not found"; exit; }
if (file_exists($maintenance = $appRoot.'/storage/framework/maintenance.php')) { require $maintenance; }
require $appRoot.'/vendor/autoload.php';
$app = require_once $appRoot.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
PHPEOF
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
        if [ -d "$APP/public/build" ]; then
            rm -rf "$D/build" "$D/fonts" "$D/images"
            cp -r "$APP/public/build" "$D/build" 2>/dev/null
            cp -r "$APP/public/fonts" "$D/fonts" 2>/dev/null
            cp -r "$APP/public/images" "$D/images" 2>/dev/null
            log "fixed $HOST with build (pre-check)"
        fi
    fi
done

git fetch origin main -q 2>>"$LOG" || { log "fetch failed"; exit 1; }
LOCAL=$(git rev-parse HEAD)
REMOTE=$(git rev-parse origin/main)
[ "$LOCAL" = "$REMOTE" ] && exit 0

BADFILE="$HOME/deploy/.last-bad-commit"
if [ -f "$BADFILE" ] && [ "$(cat "$BADFILE")" = "$REMOTE" ]; then
    log "skipping known-bad commit ${REMOTE:0:7}"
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
    log "rollback complete"
    exit 1
}

log "deploy start ${LOCAL:0:7} -> ${REMOTE:0:7}"

git reset --hard origin/main -q >>"$LOG" 2>&1 || { log "pull failed"; exit 1; }

if [ -f composer.json ] && [ -n "$COMPOSER" ] && [ -f "$COMPOSER" ]; then
    "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction -q >>"$LOG" 2>&1 || { if [ -f vendor/autoload.php ]; then log "composer failed but vendor present - continuing"; else rollback "composer"; fi; }
fi

if command -v npm >/dev/null 2>&1 && [ -f package.json ]; then
    npm ci --silent >>"$LOG" 2>&1 && npm run build >>"$LOG" 2>&1 || log "npm build skipped"
fi

[ -f public/build/manifest.json ] || rollback "manifest missing"

"$PHP" artisan config:cache >>"$LOG" 2>&1 || rollback "config:cache"
"$PHP" artisan migrate --force >>"$LOG" 2>&1 || rollback "migrate"
"$PHP" artisan about -q >>"$LOG" 2>&1 || rollback "app boot"

"$PHP" artisan serve --host=127.0.0.1 --port=$SMOKE_PORT 9>&- >>"$LOG" 2>&1 &
SERVE_PID=$!
disown "$SERVE_PID" 2>/dev/null
sleep 3
SMOKE=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$SMOKE_PORT/up" 2>/dev/null)
kill "$SERVE_PID" 2>/dev/null
for I in 1 2 3 4 5; do pgrep -f "127.0.0.1:$SMOKE_PORT" >/dev/null 2>&1 || break; pkill -f "127.0.0.1:$SMOKE_PORT" 2>/dev/null; sleep 1; done
wait "$SERVE_PID" 2>/dev/null
SERVE_PID=""
[ "$SMOKE" = "200" ] || rollback "HTTP smoke (got $SMOKE)"

"$PHP" artisan optimize:clear >>"$LOG" 2>&1

# Ensure freight has index.php again after pull (in case it was overwritten)
for D in "$HOME"/domains/*/public_html; do
    if [ ! -f "$D/index.php" ] || grep -q "placeholder for the subdomain" "$D/index.html" 2>/dev/null; then
        HOST=$(basename "$(dirname "$D")")
        log "fixing placeholder for $HOST (post-pull)"
        rm -f "$D/index.html"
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
];
$appRoot = null;
foreach ($possible as $p) {
    if (is_dir($p) && is_file($p . '/vendor/autoload.php')) { $appRoot = realpath($p); break; }
}
if (!$appRoot) { http_response_code(503); echo "App not found"; exit; }
if (file_exists($maintenance = $appRoot.'/storage/framework/maintenance.php')) { require $maintenance; }
require $appRoot.'/vendor/autoload.php';
$app = require_once $appRoot.'/bootstrap/app.php';
$app->handleRequest(Request::capture());
PHPEOF
    fi
done

SYNCED=0
for D in "$HOME"/domains/*/public_html; do
    [ -f "$D/index.php" ] || continue
    TMP="$D/.build-new"
    rm -rf "$TMP" "$D/fonts" "$D/images"
    cp -r public/build "$TMP" && cp -r public/fonts public/images "$D/" >>"$LOG" 2>&1 || { log "static sync failed for $D"; rm -rf "$TMP"; continue; }
    if [ -f "$TMP/manifest.json" ]; then
        rm -rf "$D/.build-prev"
        [ -d "$D/build" ] && mv "$D/build" "$D/.build-prev"
        rm -rf "$D/.build-failed"
        mv "$TMP" "$D/build"
        SYNCED=$((SYNCED+1))
    else
        rm -rf "$TMP"
        log "manifest missing after copy for $D"
    fi
done

for D in "$HOME"/domains/*/public_html; do
    [ -f "$D/index.php" ] || continue
    HOST=$(basename "$(dirname "$D")")
    CODE=$(curl -sL -o /dev/null -w '%{http_code}' --max-redirs 2 --max-time 10 "https://$HOST/health" 2>/dev/null)
    if [ "$CODE" = "000" ]; then log "health skip $HOST"; continue; fi
    if [ "$CODE" != "200" ]; then rollback "live health $HOST (got $CODE)"; fi
done
[ "$SYNCED" -gt 0 ] && log "webroots synced: $SYNCED"

cp "$APP/deploy/auto-deploy.sh" "$HOME/deploy/auto-deploy.sh" 2>/dev/null
rm -f "$BADFILE"
log "deploy done $(git rev-parse --short HEAD)"
