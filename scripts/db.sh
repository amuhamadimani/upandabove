#!/bin/sh
# A private MySQL for work on this computer only: its own data folder (.mysql/), reached through a
# socket file, with no network port. It does not touch any other MySQL on the machine.
#
#   scripts/db.sh start | stop | status
set -eu

ROOT=$(cd "$(dirname "$0")/.." && pwd)
DIR="$ROOT/.mysql"
SOCK="$DIR/mysql.sock"
MYSQLD=${MYSQLD:-/opt/homebrew/opt/mysql/bin/mysqld}
MYSQL=${MYSQL:-/opt/homebrew/opt/mysql/bin/mysql}

sql() { "$MYSQL" --no-defaults -S "$SOCK" -uroot "$@"; }
up() { sql -e 'SELECT 1' >/dev/null 2>&1; }

# Reads KEY=value from .env, without quotes.
setting() { sed -n "s/^$1=//p" "$ROOT/.env" | head -n 1 | sed 's/^"\(.*\)"$/\1/'; }

# Writes KEY=value into .env, replacing the line for KEY (also a commented one).
put() {
  tmp=$(mktemp)
  grep -vE "^#? ?$1=" "$ROOT/.env" > "$tmp" || true
  printf '%s=%s\n' "$1" "$2" >> "$tmp"
  cat "$tmp" > "$ROOT/.env"
  rm -f "$tmp"
}

start() {
  mkdir -p "$DIR"
  chmod 700 "$DIR" # only this user can reach the socket
  if ! up; then
    [ -d "$DIR/data/mysql" ] || "$MYSQLD" --no-defaults --initialize-insecure --datadir="$DIR/data" --log-error="$DIR/error.log"
    "$MYSQLD" --no-defaults --datadir="$DIR/data" --socket="$SOCK" --pid-file="$DIR/mysqld.pid" \
      --log-error="$DIR/error.log" --skip-networking --mysqlx=OFF --daemonize
  fi

  [ -f "$ROOT/.env" ] || { echo "No .env file. Copy .env.example to .env first." >&2; exit 1; }
  password=$(setting DB_PASSWORD)
  if [ -z "$password" ]; then
    password=$(openssl rand -hex 24)
    put DB_PASSWORD "$password"
  fi
  put DB_SOCKET "\"$SOCK\""

  sql <<SQL
CREATE DATABASE IF NOT EXISTS upandabove CHARACTER SET utf8mb4;
CREATE DATABASE IF NOT EXISTS upandabove_test CHARACTER SET utf8mb4;
CREATE USER IF NOT EXISTS 'upandabove'@'localhost' IDENTIFIED BY '$password';
ALTER USER 'upandabove'@'localhost' IDENTIFIED BY '$password';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES ON upandabove.* TO 'upandabove'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES ON upandabove_test.* TO 'upandabove'@'localhost';
SQL
  echo "Database is running."
}

stop() {
  if ! up; then echo "Database is not running."; return; fi
  sql -e 'SHUTDOWN'
  echo "Database stopped."
}

case "${1:-}" in
  start) start ;;
  stop) stop ;;
  status) if up; then echo "Database is running."; else echo "Database is not running."; exit 1; fi ;;
  *) echo "Usage: scripts/db.sh start|stop|status" >&2; exit 2 ;;
esac
