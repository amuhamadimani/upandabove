#!/bin/sh
# Runs on the server. Makes its settings file on the first install, with new random secrets.
# An existing file is never replaced.
set -eu
cd "$(dirname "$0")/.."
[ -f .env ] && exit 0
umask 077
cat > .env <<EOF
APP_URL=http://localhost:8002
APP_PORT=8002
APP_KEY=base64:$(openssl rand -base64 32)
DB_PASSWORD=$(openssl rand -hex 24)
DB_ROOT_PASSWORD=$(openssl rand -hex 24)
EOF
echo "Made the server's settings file (.env) with new passwords."
