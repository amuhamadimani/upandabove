#!/bin/sh
# Run on this computer, once the domain points to the server. Connects it to the website, turns on
# HTTPS and gives the app its new address. Asks for the server password to sign in, and again for
# sudo. Safe to run again.
#
#   deploy/domain.sh user@server the.domain
set -eu
cd "$(dirname "$0")/.."
. deploy/connect.sh
DOMAIN=${2:?Usage: $0 user@server the.domain}
case $DOMAIN in
    *[!a-z0-9.-]*) echo "Give a domain in small letters, such as site.example.com." >&2; exit 2 ;;
esac
trap disconnect EXIT

rsync -az -e "$SSH" deploy/ "$SERVER:$APP_DIR/deploy/"
$SSH -t "$SERVER" "sudo sh $APP_DIR/deploy/server-domain.sh $DOMAIN"
$SSH "$SERVER" "sh $APP_DIR/deploy/server.sh set-url https://$DOMAIN"
echo "Done: https://$DOMAIN"
