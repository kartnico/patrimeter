#!/bin/bash
# HTTPS without a reverse proxy (docs/docker.md § 3), in a container of its own (docker/compose.yaml): nginx
# (docker/nginx-https.conf) holds the certificate and passes the requests on to the application. First argument:
#   certificate  your own certificate: certificate.pem, followed by its chain, and key.pem in /etc/patrimeter/certificate;
#   letsencrypt  a certificate from Let's Encrypt, asked for then renewed by uacme, kept in /var/lib/patrimeter-https;
#   check        health check of this container: the site answers over HTTPS.
set -euo pipefail

# The PATRIMETER_HTTPS_… variables only serve the tests: folder standing for the root of the container, address of the
# application, HTTP port, ACME server.
root="${PATRIMETER_HTTPS_ROOT:-}"
work="$root/run/patrimeter-https"
own="$root/etc/patrimeter/certificate"
state="$root/var/lib/patrimeter-https"
application="${PATRIMETER_HTTPS_APPLICATION:-app:8080}"
http_port="${PATRIMETER_HTTPS_HTTP_PORT:-8080}"
directory="${PATRIMETER_HTTPS_ACME:-https://acme-v02.api.letsencrypt.org/directory}"

say() {
    echo "patrimeter : $1"
}

# Name of the site: the one of its public address, the only one in the certificate.
if [[ ! "${DEFAULT_URI:-}" =~ ^https://([A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?)/?$ ]]; then
    say "DEFAULT_URI (patrimeter.env) doit être l'adresse du site en https://, sans port ni chemin, comme https://patrimeter.example.fr." >&2
    exit 1
fi
name="${BASH_REMATCH[1],,}"

# nginx and uacme face the Internet: they start without the secrets of patrimeter.env.
clean() {
    env -i PATH="$PATH" "$@"
}

# Configuration of nginx for this name, with its HTTPS part ("https") or without ("http").
configure() {
    local resolver
    resolver="$(sed -n 's/^nameserver[[:space:]]*//p' /etc/resolv.conf | head -n 1)"
    case "$resolver" in *:*) resolver="[$resolver]" ;; esac
    sed -e "s|@WORK@|$work|g; s|@NAME@|$name|g; s|@HTTP_PORT@|$http_port|g; s|@APPLICATION@|$application|g" \
        -e "s|@RESOLVER@|${resolver:-127.0.0.11}|g" \
        -e "$([ "$1" = https ] || echo '/# <https>/,/# <\/https>/d')" \
        "$root/etc/nginx/patrimeter-https.conf" > "$work/nginx.conf"
    clean nginx -t -q -c "$work/nginx.conf"
}

# Uses this certificate, followed by its chain, and its key: the site answers over HTTPS from now on.
use() {
    install -m 0600 "$1" "$work/certificate.pem"
    install -m 0600 "$2" "$work/key.pem"
    configure https
    clean nginx -s reload -c "$work/nginx.conf"
    say "$name est servi en HTTPS, avec un certificat valable jusqu'au $(expiry "$1")."
}

# Last day of a certificate.
expiry() {
    date -d "$(openssl x509 -in "$1" -noout -enddate | cut -d= -f2)" +%d/%m/%Y
}

# What prevents your own certificate from being used, in words; nothing when it is fine.
fault() {
    local certificate="$own/certificate.pem" key="$own/key.pem" public
    if [ ! -s "$certificate" ] || [ ! -s "$key" ]; then
        echo "déposez certificate.pem et key.pem dans le dossier certificate, à côté de compose.yaml."
    elif ! public="$(openssl x509 -in "$certificate" -noout -pubkey 2> /dev/null)"; then
        echo "certificate.pem n'est pas un certificat au format PEM."
    elif ! openssl pkey -in "$key" -passin pass: -noout 2> /dev/null; then
        echo "key.pem n'est pas une clé privée au format PEM, sans mot de passe."
    elif [ "$(openssl pkey -in "$key" -passin pass: -pubout)" != "$public" ]; then
        echo "key.pem n'est pas la clé de certificate.pem."
    elif ! openssl x509 -in "$certificate" -noout -checkhost "$name" | grep -q 'does match'; then
        echo "certificate.pem n'est pas au nom de $name, celui de DEFAULT_URI."
    elif ! openssl x509 -in "$certificate" -noout -checkend 0 > /dev/null; then
        echo "certificate.pem a expiré : remplacez-le."
    fi
}

# Your own certificate: used as soon as its two files are there, then again when they are replaced. A fault is said once,
# and leaves the certificate already used in place.
watch_certificate() {
    local seen='' now problem
    while true; do
        now="$({ cat "$own/certificate.pem" "$own/key.pem" 2> /dev/null || true; } | sha256sum)"
        if [ "$now" != "$seen" ]; then
            seen="$now"
            problem="$(fault)"
            if [ -z "$problem" ]; then
                use "$own/certificate.pem" "$own/key.pem"
            else
                say "$problem" >&2
            fi
        fi
        sleep 60
    done
}

# Let's Encrypt: uacme asks for a certificate, then for a new one when the server says it is time (asked every 6 hours, as
# it recommends). Without any certificate, a new attempt every 15 minutes: it refuses more than 5 failures an hour.
watch_letsencrypt() {
    local certificate="$state/$name/cert.pem" key="$state/private/$name/key.pem" status
    install -d -m 0700 "$state"
    if [ -s "$certificate" ]; then use "$certificate" "$key"; fi
    while true; do
        # The account comes first, and uacme refuses to create it twice.
        if [ ! -s "$certificate" ]; then acme new 2>&1 | grep -v 'Account already exists' || true; fi
        status=0
        acme issue "$name" || status=$?
        if [ "$status" = 0 ]; then
            use "$certificate" "$key"
        elif [ "$status" != 1 ] && [ -s "$certificate" ]; then
            say "le certificat de $name n'a pas pu être renouvelé ; celui-ci reste valable jusqu'au $(expiry "$certificate"). Nouvel essai dans 6 heures." >&2
        elif [ "$status" != 1 ]; then
            say "pas encore de certificat pour $name. Ce nom doit pointer vers ce serveur, et le port 80 être ouvert depuis Internet (routeur, pare-feu). Nouvel essai dans 15 minutes." >&2
            sleep 900
            continue
        fi
        sleep 21600
    done
}

acme() {
    clean UACME_CHALLENGE_PATH="$work/acme/.well-known/acme-challenge" \
        uacme --yes --type EC --confdir "$state" --acme-url "$directory" --hook /usr/share/uacme/uacme.sh "$@"
}

case "${1:-}" in
    certificate | letsencrypt)
        install -d -m 0755 "$work" "$work/acme/.well-known/acme-challenge"
        rm -f "$work/nginx.pid"
        configure http
        env -i PATH="$PATH" nginx -c "$work/nginx.conf" -g 'daemon off;' &
        until [ -s "$work/nginx.pid" ]; do
            kill -0 "$!" 2> /dev/null || exit 1
            sleep 0.1
        done
        "watch_$1" &
        # The first one that stops stops the container, which its restart policy starts again.
        trap 'kill -TERM $(jobs -p) 2> /dev/null' TERM INT
        set +e
        wait -n
        status=$?
        kill -TERM $(jobs -p) 2> /dev/null
        wait
        exit "$status"
        ;;
    check)
        exec php -r '
            $context = stream_context_create(["http" => ["header" => "Host: $argv[1]"], "ssl" => ["peer_name" => $argv[1], "verify_peer" => false]]);
            exit(@file_get_contents("https://127.0.0.1:8443/sante", false, $context) === false ? 1 : 0);' "$name"
        ;;
    *)
        say "certificate, letsencrypt ou check." >&2
        exit 2
        ;;
esac
