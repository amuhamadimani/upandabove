#!/bin/sh
# Run on this computer. Builds the CSS and JavaScript, sends the app to the server and starts it
# (or updates it). The server's settings, database and uploads stay as they are.
#
#   deploy/push.sh user@server
set -eu
cd "$(dirname "$0")/.."
. deploy/connect.sh
trap disconnect EXIT

npm run build

$SSH "$SERVER" "mkdir -p $APP_DIR"
# Only these go; nothing else on this computer (settings, local database, notes) leaves it.
rsync -az --delete -e "$SSH" \
    --exclude '.DS_Store' --exclude 'bootstrap/cache/*.php' --exclude 'database/*.sqlite*' \
    --exclude 'public/media' --exclude 'public/hot' --exclude 'public/storage' \
    .dockerignore Dockerfile artisan compose.yaml composer.json composer.lock \
    app bootstrap config database deploy docker public resources routes \
    "$SERVER:$APP_DIR/"
$SSH "$SERVER" "sh $APP_DIR/deploy/server.sh start"
