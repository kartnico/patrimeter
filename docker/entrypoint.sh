#!/bin/bash
# Entry point of the Patrimeter image (docker/Dockerfile, docs/docker.md). First argument:
#   web        nginx and php-fpm (on a new version, backs up the database then applies the migrations);
#   scheduler  scheduled tasks (purges, database maintenance), like patrimeter-scheduler.service;
#   backup     daily backup of the database into /var/backups/patrimeter (patrimeter-backup);
#   selftest   check of the image when it is built (throwaway database, nothing is kept);
#   other      command run as is (patrimeter-console, patrimeter-restore, patrimeter-https, sh…).
set -euo pipefail

cd "$PATRIMETER_DIR"
ready="var/cache/prod/.patrimeter-ready"

www_data() {
    runuser -u www-data -- "$@"
}

console() {
    www_data php bin/console "$@"
}

# Volume directories, cache rebuilt for this image, database up to date. Only the « web » container does it; the
# others wait until it is done for this version (file $ready, which holds the version), so as not to rebuild the
# cache at the same time nor to start on the previous version's.
# The content of var/ belongs to the application (www-data): root changes only var itself, and does the rest as
# www-data, for install -d, chown and a redirection would follow a link planted there and hand over its target.
prepare() {
    install -d -o www-data -g www-data -m 0700 var
    rm -rf var/cache/prod
    chown -R www-data:www-data var
    www_data mkdir -p -m 0700 var/log var/uploads var/sessions
    console cache:warmup --no-interaction > /dev/null
    # New version (or migrations to apply) on an existing database: backup first, in the data volume (the three
    # latest are kept; restorable with patrimeter-restore). var/.patrimeter-version holds the last version started.
    # This backup stays local: the off-server copy of patrimeter.env belongs to the « backup » container, the only one
    # that mounts its destination (docs/docker.md), and would stop this container from starting.
    if [ -s var/patrimeter.sqlite ] && { [ "$(cat var/.patrimeter-version 2> /dev/null)" != "$(cat VERSION)" ] \
        || ! console doctrine:migrations:up-to-date --no-interaction > /dev/null 2>&1; }; then
        echo "patrimeter : nouvelle version $(cat VERSION) ; sauvegarde de la base avant la mise à jour."
        # patrimeter-backup (root) writes into this folder: never through a link.
        if [ -L var/backups-before-update ]; then rm var/backups-before-update; fi
        PATRIMETER_BACKUP_DIR="$PATRIMETER_DIR/var/backups-before-update" PATRIMETER_BACKUP_KEEP=3 \
            PATRIMETER_BACKUP_AGE_RECIPIENTS= PATRIMETER_BACKUP_COPY= patrimeter-backup
    fi
    console doctrine:migrations:migrate --no-interaction --allow-no-migration
    www_data sh -c 'cat VERSION > var/.patrimeter-version'
    # No admin account yet: the command that prints a setup code, never the code itself (this output is the log).
    console app:admin:setup-code --hint --no-interaction
    install -d -o www-data -g www-data /run/php
    www_data sh -c 'cat VERSION > "$1"' patrimeter "$ready"
}

wait_ready() {
    for _ in $(seq 1 120); do
        [ "$(cat "$ready" 2> /dev/null)" = "$(cat VERSION)" ] && return 0
        sleep 2
    done
    echo "patrimeter : le conteneur « web » n'a pas fini de démarrer (base et cache)." >&2
    exit 1
}

# nginx and php-fpm; the first one that stops stops the container, which its restart policy starts again.
serve() {
    php-fpm --nodaemonize --force-stderr &
    nginx -g 'daemon off;' &
    trap 'kill -TERM $(jobs -p) 2>/dev/null' TERM INT
    set +e
    wait -n
    status=$?
    kill -TERM $(jobs -p) 2>/dev/null
    wait
    return "$status"
}

# HTTPS without a reverse proxy, in front of the site started by selftest: the sign-in page, which must know that it is
# read over HTTPS (HSTS header). Throwaway certificate.
selftest_https() {
    local folder=/etc/patrimeter/certificate https served=1
    install -d -m 0700 "$folder"
    openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -days 1 -subj /CN=patrimeter.test \
        -addext subjectAltName=DNS:patrimeter.test -keyout "$folder/key.pem" -out "$folder/certificate.pem" 2> /dev/null
    DEFAULT_URI=https://patrimeter.test PATRIMETER_HTTPS_APPLICATION=127.0.0.1:8080 PATRIMETER_HTTPS_HTTP_PORT=8081 \
        patrimeter-https certificate &
    https=$!
    for _ in $(seq 1 30); do
        if DEFAULT_URI=https://patrimeter.test patrimeter-https check; then
            php -r '
                $context = stream_context_create(["http" => ["header" => "Host: patrimeter.test"], "ssl" => ["peer_name" => "patrimeter.test", "verify_peer" => false]]);
                $page = "https://127.0.0.1:8443/connexion";
                $headers = array_change_key_case((array) get_headers($page, true, $context));
                exit(isset($headers["strict-transport-security"]) && str_contains((string) file_get_contents($page, false, $context), "Patrimeter") ? 0 : 1);' && served=0
            break
        fi
        sleep 1
    done
    kill -TERM "$https" 2>/dev/null
    wait "$https" || true
    rm -rf /etc/patrimeter /run/patrimeter-https
    return "$served"
}

case "${1:-web}" in
    web)
        prepare
        serve
        ;;
    scheduler)
        wait_ready
        exec runuser -u www-data -- php bin/console messenger:consume scheduler_maintenance \
            --time-limit=3600 --memory-limit=128M --no-interaction
        ;;
    backup)
        wait_ready
        while true; do
            # Backup, then full check of the archive just made (the monthly test restore of a server, here every day).
            if ! patrimeter-backup; then
                echo "patrimeter : la sauvegarde a échoué ; nouvel essai dans une heure." >&2
            elif ! patrimeter-restore --check-latest; then
                echo "patrimeter : la dernière archive ne passe pas le contrôle ; nouvel essai dans une heure." >&2
            else
                sleep "${PATRIMETER_BACKUP_INTERVAL:-86400}" || sleep 3600
                continue
            fi
            sleep 3600
        done
        ;;
    selftest)
        # Throwaway secrets, empty database: full start, sign-in page served over HTTP then over HTTPS, then everything is
        # erased.
        export APP_SECRET="$(php -r 'echo bin2hex(random_bytes(32));')"
        export AUTH_SECRET_KEY="$(php -r 'echo base64_encode(random_bytes(32));')"
        export DEFAULT_URI=http://localhost:8080 TRUSTED_PROXIES=127.0.0.1
        prepare
        serve &
        server=$!
        for _ in $(seq 1 30); do
            if php -r 'exit(str_contains((string) @file_get_contents("http://127.0.0.1:8080/connexion"), "Patrimeter") ? 0 : 1);'; then
                ok=1
                break
            fi
            sleep 1
        done
        if [ "${ok:-0}" = 1 ] && ! selftest_https; then
            echo "patrimeter : la page de connexion ne répond pas en HTTPS." >&2
            exit 1
        fi
        kill -TERM "$server" 2>/dev/null
        wait "$server" || true
        rm -rf var/* var/.[!.]* /run/php
        [ "${ok:-0}" = 1 ] || { echo "patrimeter : la page de connexion ne répond pas." >&2; exit 1; }
        echo "Image contrôlée : migrations appliquées, page de connexion servie, en HTTPS aussi."
        ;;
    *)
        exec "$@"
        ;;
esac
