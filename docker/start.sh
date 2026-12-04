#!/bin/sh
# Reads the server's settings into Laravel's caches, then runs the web server.
set -eu
cd /var/www/html
for task in config:cache route:cache view:cache; do
    runuser -u www-data -- php artisan "$task"
done
exec apache2-foreground
