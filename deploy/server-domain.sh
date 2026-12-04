#!/bin/sh
# Runs on the server as root; deploy/domain.sh calls it. Connects a domain to the app: adds one
# Nginx site of its own, then asks certbot for HTTPS. Other websites' files are not edited.
#
#   sudo sh deploy/server-domain.sh the.domain
set -eu
cd "$(dirname "$0")"
domain=${1:-}
available=/etc/nginx/sites-available/upandabove
enabled=/etc/nginx/sites-enabled/upandabove

stop() { echo "$1" >&2; exit 1; }

printf '%s' "$domain" | grep -qxE '[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+' \
    || stop "Give a domain in small letters, such as site.example.com. Nothing was changed."
curl -fsS -o /dev/null http://127.0.0.1:8002/up \
    || stop "The website isn't answering on this server: run deploy/push.sh first. Nothing was changed."
certbot plugins 2>/dev/null | grep -q nginx \
    || stop "certbot can't work with Nginx here (its Nginx plugin is missing). Nothing was changed."

made=
if [ -e "$available" ]; then
    # Kept as it is: certbot has added HTTPS to it.
    grep -qF "server_name $domain;" "$available" || stop "$available is for another domain. Nothing was changed."
else
    escaped=$(printf '%s' "$domain" | sed 's/\./\\./g')
    # The files are named one by one: that way every grep follows the links in sites-enabled.
    if grep -qsE "server_name[^;]*[[:space:]]$escaped([[:space:];]|\$)" /etc/nginx/sites-enabled/* /etc/nginx/conf.d/*; then
        stop "Another website on this server already uses $domain. Nothing was changed."
    fi
    sed "s/server_name DOMAIN;/server_name $domain;/" nginx-site.conf > "$available"
    made=yes
fi

linked=
if [ ! -e "$enabled" ]; then
    ln -s "$available" "$enabled"
    linked=yes
fi

# A mistake must not stay behind: it would break the next reload for every website here.
if ! nginx -t; then
    [ -z "$linked" ] || rm -f "$enabled"
    [ -z "$made" ] || rm -f "$available"
    stop "Nginx refused the settings, so they were taken back. Your other websites are as before."
fi
systemctl reload nginx

# Asks its own questions the first time on a server.
certbot --nginx --redirect -d "$domain"
