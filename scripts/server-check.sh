#!/bin/sh
# Shows what a server already has before the app is installed. Reads only; changes nothing.
# Run from this computer: ssh USER@HOST 'sh -s' < scripts/server-check.sh
PATH="$PATH:/usr/local/sbin:/usr/sbin:/sbin"

echo "== System"
grep -E '^(PRETTY_NAME|ID|VERSION_ID)=' /etc/os-release
echo "arch: $(uname -m), CPUs: $(nproc)"
free -h
df -h /

echo "== User"
id

echo "== Programs"
for name in nginx apache2 httpd caddy php composer mysql mariadb ffmpeg node git rsync certbot docker; do
    printf '%s: %s\n' "$name" "$(command -v "$name" || echo 'not installed')"
done
php -v 2>/dev/null | head -n 1
php -m 2>/dev/null | tr '\n' ' '
echo
mysql --version 2>/dev/null
ffmpeg -hide_banner -encoders 2>/dev/null | grep -c libx264 | sed 's/^/ffmpeg libx264: /'

echo "== Open web and database ports"
ss -tln 2>/dev/null | grep -E ':(80|443|3306|8080) '

echo "== Websites already here"
ls -d /var/www/* /etc/nginx/sites-enabled/* /etc/nginx/conf.d/* /etc/apache2/sites-enabled/* 2>/dev/null
docker ps --format '{{.Names}} {{.Image}} {{.Ports}}' 2>/dev/null

echo "== Control panels"
ls -d /usr/local/cpanel /usr/local/psa /usr/local/CyberCP /www/server/panel /usr/local/hestia 2>/dev/null || echo "none found"

echo "== Done"
