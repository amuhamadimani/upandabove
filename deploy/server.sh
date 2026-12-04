#!/bin/sh
# Runs on the server; deploy/push.sh and deploy/push-content.sh call it.
#   server.sh start | must-be-empty | load-database | load-files | set-url https://the.domain
set -eu
cd "$(dirname "$0")/.."

database() {
    docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u"$MYSQL_USER" "$MYSQL_DATABASE" "$@"' mysql "$@"
}

case "${1:-}" in
    start)
        sh deploy/setup-env.sh
        docker compose up -d --build --wait
        docker compose exec -T -u www-data app php artisan migrate --force
        echo "The website is running."
        ;;
    must-be-empty)
        works=$(database -N -e 'SELECT COUNT(*) FROM works' < /dev/null)
        if [ "$works" != 0 ]; then
            echo "The server already has $works works, so nothing was copied or changed." >&2
            exit 1
        fi
        ;;
    load-database)
        database
        ;;
    load-files)
        docker compose exec -T app sh -c 'tar -xf - -C /var/www/html && chown -R www-data:www-data storage/app/media public/media'
        ;;
    set-url)
        case "${2:-}" in
            https://*) ;;
            *) echo "Usage: server.sh set-url https://the.domain" >&2; exit 2 ;;
        esac
        # Written into the same file, so it stays readable by its owner only.
        settings=$(sed "s#^APP_URL=.*#APP_URL=$2#" .env)
        printf '%s\n' "$settings" > .env
        docker compose up -d --wait
        ;;
    *)
        echo "Usage: server.sh start|must-be-empty|load-database|load-files|set-url" >&2
        exit 2
        ;;
esac
