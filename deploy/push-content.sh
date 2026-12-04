#!/bin/sh
# Run on this computer, once, after the first deploy/push.sh. Copies this computer's content
# (works, clients, scopes, accounts, uploads) to the server. It refuses if the server already has
# works, so it can't replace anything people made there.
#
#   deploy/push-content.sh user@server
set -eu
cd "$(dirname "$0")/.."
. deploy/connect.sh
dump=$(mktemp)
files=$(mktemp)
trap 'rm -f "$dump" "$files"; disconnect' EXIT

scripts/db.sh start
# Taken completely first, so a half-made copy is never loaded. Sign-ins and caches stay behind.
"${MYSQLDUMP:-/opt/homebrew/opt/mysql/bin/mysqldump}" --no-defaults -S "$PWD/.mysql/mysql.sock" -uroot \
    --single-transaction --no-tablespaces --set-gtid-purged=OFF \
    --ignore-table=upandabove.sessions --ignore-table=upandabove.cache --ignore-table=upandabove.cache_locks \
    upandabove > "$dump"
COPYFILE_DISABLE=1 tar --no-xattrs -cf "$files" storage/app/media public/media

$SSH "$SERVER" "sh $APP_DIR/deploy/server.sh must-be-empty"
# The files before the database: if either stops half way, the server still counts as empty.
$SSH "$SERVER" "sh $APP_DIR/deploy/server.sh load-files" < "$files"
$SSH "$SERVER" "sh $APP_DIR/deploy/server.sh load-database" < "$dump"
echo "The content is on the server."
