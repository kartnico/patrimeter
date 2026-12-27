#!/bin/sh
# Replaces certbot in the container of the "deployment" job, which Let's Encrypt cannot reach: the same command as the
# installation procedure. Checks that the server answers its verification over HTTP, then gives the certificate already
# made for the tests, where certbot would leave a real one.
set -eu

while [ "$#" -gt 0 ]; do
    case "$1" in
        --webroot-path) webroot="$2" && shift ;;
        --domain) name="$2" && shift ;;
        --deploy-hook) hook="$2" && shift ;;
    esac
    shift
done

folder="$webroot/.well-known/acme-challenge"
mkdir -p "$folder"
echo 'essai de certbot' > "$folder/essai"
test "$(curl -fsS "http://$name/.well-known/acme-challenge/essai")" = 'essai de certbot'
rm "$folder/essai"

install -d -m 0700 /etc/letsencrypt/live "/etc/letsencrypt/live/$name"
install -m 0644 "/etc/ssl/certs/$name.pem" "/etc/letsencrypt/live/$name/fullchain.pem"
install -m 0600 "/etc/ssl/private/$name.key" "/etc/letsencrypt/live/$name/privkey.pem"
sh -c "$hook"
