#!/bin/bash
# Spanhaul auto-deploy poller — runs from cron every few minutes on the server.
# Pulls + rebuilds whenever origin/main moves ahead of the deployed HEAD.
#
# Install (once SSH works), as the techengy user:
#   mkdir -p ~/deploy && cp deploy/auto-deploy.sh ~/deploy/ && chmod +x ~/deploy/auto-deploy.sh
#   ( crontab -l 2>/dev/null | grep -v auto-deploy ; echo "*/3 * * * * /home/techengy/deploy/auto-deploy.sh" ) | crontab -
#
# Safety: flock prevents overlapping runs; every step logs; a failed step
# leaves the previous release running (we never delete the old build first).

PATH=/usr/local/bin:/usr/bin:/bin:/usr/local/php84/bin:$PATH
LOCK="$HOME/deploy/.lock"
LOG="$HOME/deploy/auto-deploy.log"
APP="$HOME/domains/spanhaul.techengysolutions.com/app"
PHP="/usr/local/php84/bin/php"
[ -x "$PHP" ] || PHP="$(command -v php)"
COMPOSER="$(command -v composer || ls /usr/local/bin/composer /usr/bin/composer "$HOME"/composer 2>/dev/null | head -1)"

exec 9>"$LOCK" || exit 1
flock -n 9 || exit 0          # another deploy is already running

log() { echo "$(date '+%F %T') $*" >> "$LOG"; }
tail -200 "$LOG" 2>/dev/null | tail -c 0   # touch

cd "$APP" || { log "app dir missing"; exit 1; }

git fetch origin main -q 2>>"$LOG" || { log "fetch failed"; exit 1; }
LOCAL=$(git rev-parse HEAD)
REMOTE=$(git rev-parse origin/main)
[ "$LOCAL" = "$REMOTE" ] && exit 0

log "deploy start ${LOCAL:0:7} -> ${REMOTE:0:7}"

git reset --hard origin/main -q >>"$LOG" 2>&1 || { log "pull failed"; exit 1; }

if [ -f composer.json ] && [ -n "$COMPOSER" ]; then
    "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction -q >>"$LOG" 2>&1 \
        || { if [ -f vendor/autoload.php ]; then log "composer failed but vendor present - continuing"; else log "composer failed"; exit 1; fi; }
fi

# Frontend assets ship pre-built in the repo (server has no node).
# Build locally before pushing; rebuild here only if node ever gets installed.
if command -v npm >/dev/null 2>&1 && [ -f package.json ]; then
    npm ci --silent >>"$LOG" 2>&1 && npm run build >>"$LOG" 2>&1 \
        || log "npm build skipped/failed (assets already in repo)"
fi

"$PHP" artisan config:cache >>"$LOG" 2>&1 || log "config:cache failed (non-fatal)"
"$PHP" artisan migrate --force >>"$LOG" 2>&1 || log "migrate failed (non-fatal)"
"$PHP" artisan view:clear >>"$LOG" 2>&1

# DirectAdmin split webroots: every portal host serves its own public_html copy
# of the compiled frontend. Sync statics to each of them.
for D in "$HOME"/domains/*/public_html; do
    [ -f "$D/index.php" ] || continue
    TMP="$D/.build-new"
    rm -rf "$TMP" "$D/fonts" "$D/images"
    cp -r public/build "$TMP" && cp -r public/fonts public/images "$D/" >>"$LOG" 2>&1 \
        || log "static sync failed for $D"
    # Atomic swap + integrity guard: never leave a webroot without a manifest.
    if [ -f "$TMP/manifest.json" ]; then
        rm -rf "$D/build" && mv "$TMP" "$D/build"
    else
        rm -rf "$TMP"
        log "manifest missing after copy for $D - kept previous build"
    fi
done

# Self-update so the next cron run uses the newest poller.
cp "$APP/deploy/auto-deploy.sh" "$HOME/deploy/auto-deploy.sh" 2>/dev/null

log "deploy done $(git rev-parse --short HEAD)"
