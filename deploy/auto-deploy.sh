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

# FIX: Ensure .env has correct staff domain
if [ -d "$HOME/domains/freight.techengysolutions.com/public_html" ]; then
    if grep -q "PORTAL_STAFF_DOMAIN=.*staff.techengysolutions.com" "$APP/.env" 2>/dev/null; then
        log "updating .env PORTAL_STAFF_DOMAIN staff -> freight"
        sed -i -E 's/PORTAL_STAFF_DOMAIN=.*staff\.techengysolutions\.com.*/PORTAL_STAFF_DOMAIN=freight.techengysolutions.com/' "$APP/.env"
        if ! grep -q "STAFF_LEGACY_DOMAIN" "$APP/.env"; then
            echo "PORTAL_STAFF_LEGACY_DOMAIN=staff.techengysolutions.com" >> "$APP/.env"
        fi
        "$PHP" artisan config:cache >>"$LOG" 2>&1
    fi
    if [ -f "$HOME/deploy/.last-bad-commit" ]; then
        log "clearing known-bad $(cat $HOME/deploy/.last-bad-commit) to retry"
        rm -f "$HOME/deploy/.last-bad-commit"
    fi
fi

# FIX: Ensure all Spanhaul portals have real index.php, not placeholder
for D in "$HOME"/domains/*techengysolutions.com/public_html; do
    HOST=$(basename "$(dirname "$D")")
    # Only fix known Spanhaul hosts
    case "$HOST" in
        *freight*|*control*|*track*|*spanhaul*|*cargo*|*staff*) ;;
        *) continue ;;
    esac
    if [ ! -f "$D/index.php" ] || grep -q "placeholder for the subdomain" "$D/index.html" 2>/dev/null; then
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
MARK="$HOME/deploy/.deployed-commit"
# Done when the last successful deploy is the remote head. Comparing only HEAD with
# origin/main misses commits made on this server, which are never deployed.
if [ "$(cat "$MARK" 2>/dev/null)" = "$REMOTE" ]; then exit 0; fi

BADFILE="$HOME/deploy/.last-bad-commit"
if [ -f "$BADFILE" ] && [ "$(cat "$BADFILE")" = "$REMOTE" ]; then
    log "skipping known-bad $REMOTE"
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
    for D in "$HOME"/domains/*techengysolutions.com/public_html; do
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

COMPOSER_HASH=$(sha256sum composer.lock 2>/dev/null | cut -d' ' -f1)
if [ -f composer.json ] && [ -n "$COMPOSER" ] && [ -f "$COMPOSER" ] && { [ ! -f vendor/autoload.php ] || [ "$(cat "$HOME/deploy/.composer-lock-hash" 2>/dev/null)" != "$COMPOSER_HASH" ]; }; then
    if "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction -q >>"$LOG" 2>&1; then
        echo "$COMPOSER_HASH" > "$HOME/deploy/.composer-lock-hash"
    elif [ -f vendor/autoload.php ]; then
        log "composer failed but vendor present"
    else
        rollback "composer"
    fi
fi

# Frontend build on the server (Node 20 in ~/tools/node). Built output is
# not in git, so every deploy builds it from the commit just checked out.
export PATH="$HOME/tools/node/bin:$PATH"
if [ -x "$HOME/tools/node/bin/node" ] && [ -f package.json ]; then
    NPM_HASH=$(sha256sum package-lock.json 2>/dev/null | cut -d' ' -f1)
    if [ ! -d node_modules ] || [ "$(cat "$HOME/deploy/.npm-lock-hash" 2>/dev/null)" != "$NPM_HASH" ]; then
        npm ci --no-audit --no-fund --prefer-offline >>"$LOG" 2>&1 || rollback "npm ci"
        echo "$NPM_HASH" > "$HOME/deploy/.npm-lock-hash"
    fi
    # Rebuild only if something the frontend is built from has changed since the last deploy.
    FE_BASE=$(cat "$MARK" 2>/dev/null || echo "$LOCAL")
    if ! FE_CHANGED=$(git diff --name-only "$FE_BASE" HEAD -- resources public/images package.json package-lock.json vite.config.js tailwind.config.js postcss.config.js 2>/dev/null); then
        FE_CHANGED="unknown"
    fi
    if [ ! -f public/build/manifest.json ] || [ -n "$FE_CHANGED" ]; then
        npm run build >>"$LOG" 2>&1 || rollback "vite build"
    else
        log "frontend unchanged since ${FE_BASE:0:7}; build skipped"
    fi
    log "frontend built $(node -v) $(ls public/build/assets | wc -l) assets"
else
    log "no node on server; using committed/previous build"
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

SYNCED=0
for D in "$HOME"/domains/*techengysolutions.com/public_html; do
    HOST=$(basename "$(dirname "$D")")
    case "$HOST" in *freight*|*control*|*track*|*spanhaul*|*cargo*|*staff*) ;; *) continue ;; esac
    [ -f "$D/index.php" ] || continue
    TMP="$D/.build-new"
    rm -rf "$TMP" "$D/fonts" "$D/images"
    cp -r public/build "$TMP" && cp -r public/fonts public/images "$D/" >>"$LOG" 2>&1 || { log "static sync failed for $D"; rm -rf "$TMP"; continue; }
    mkdir -p "$APP/storage/app/public"
    [ -e "$D/storage" ] || ln -s "$APP/storage/app/public" "$D/storage"
    if [ -f "$TMP/manifest.json" ]; then
        rm -rf "$D/.build-prev"
        [ -d "$D/build" ] && mv "$D/build" "$D/.build-prev"
        rm -rf "$D/.build-failed"
        mv "$TMP" "$D/build"
        SYNCED=$((SYNCED+1))
    else
        rm -rf "$TMP"
        log "manifest missing for $D"
    fi
done

for D in "$HOME"/domains/*techengysolutions.com/public_html; do
    HOST=$(basename "$(dirname "$D")")
    case "$HOST" in *freight*|*control*|*track*|*spanhaul*|*cargo*|*staff*) ;; *) continue ;; esac
    [ -f "$D/index.php" ] || continue
    CODE=$(curl -sL -o /dev/null -w '%{http_code}' --max-redirs 2 --max-time 10 "https://$HOST/health" 2>/dev/null)
    if [ "$CODE" = "000" ]; then log "health skip $HOST"; continue; fi
    if [ "$CODE" != "200" ]; then rollback "live health $HOST (got $CODE)"; fi
done
# robots.txt per webroot. Each webroot is its own docroot, so this cannot be a
# single public/ file: the website and the tracking host invite crawlers and
# point them at the website's sitemap, and the three portals tell crawlers to
# stay out. (Owner, 26 Sep 2026: "Customer portal on track and public on
# spanhaul" — before that the website lived on the tracking host, and only it
# had a robots.txt at all.)
for D in "$HOME"/domains/*techengysolutions.com/public_html; do
    HOST=$(basename "$(dirname "$D")")
    case "$HOST" in
        spanhaul.*|track.*)
            cat > "$D/robots.txt" <<'ROBOTS'
User-agent: *
Allow: /
Disallow: /login
Disallow: /verify
Disallow: /set-pin
Disallow: /dashboard
Disallow: /packages
Disallow: /documents
Disallow: /problems
Disallow: /estimates
Disallow: /join/
Disallow: /payments
Disallow: /track/chat

Sitemap: https://spanhaul.techengysolutions.com/sitemap.xml
ROBOTS
            ;;
        freight.*|staff.*|control.*)
            printf 'User-agent: *\nDisallow: /\n' > "$D/robots.txt"
            ;;
    esac
done

[ "$SYNCED" -gt 0 ] && log "webroots synced: $SYNCED"

cp "$APP/deploy/auto-deploy.sh" "$HOME/deploy/auto-deploy.sh" 2>/dev/null
rm -f "$BADFILE"
echo "$REMOTE" > "$MARK"
log "deploy done $(git rev-parse --short HEAD)"
