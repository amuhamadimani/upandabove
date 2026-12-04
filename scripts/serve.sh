#!/bin/sh
# Runs the website and CMS on this computer: starts the private database, then PHP's web server
# with the same upload limits as public/.user.ini (which only a real host reads).
#
#   scripts/serve.sh            http://127.0.0.1:8000  and the CMS at /admin
set -eu
ROOT=$(cd "$(dirname "$0")/.." && pwd)
"$ROOT/scripts/db.sh" start
cd "$ROOT/public"
echo "Website: http://127.0.0.1:${PORT:-8000}   CMS: http://127.0.0.1:${PORT:-8000}/admin"
# Several workers, so the site still answers while a video is being compressed.
PHP_CLI_SERVER_WORKERS=4 exec php -d upload_max_filesize=52M -d post_max_size=55M -d memory_limit=256M \
  -S "127.0.0.1:${PORT:-8000}" "$ROOT/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"
