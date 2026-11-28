#!/bin/sh
# Exercise updater failure paths on temporary directories, without root, real services or database access.
set -eu
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
export PATH="$work/bin:$PATH" PATRIMETER_DIR="$work/site" PATRIMETER_BACKUP_DIR="$work/backups" PHP=8.3
mkdir -p "$work/bin" "$work/code/docs/update" "$work/site/var" "$work/site.previous/.rollback"
printf 'old\n' > "$work/site/VERSION"
printf 'settings\n' > "$work/site/.env.local"
printf 'live\n' > "$work/site/var/data"
printf 'older\n' > "$work/site.previous/VERSION"
printf 'new\n' > "$work/code/VERSION"
sed "s@/usr/local/sbin/patrimeter-@${work}/bin/patrimeter-@g" docs/update/patrimeter-update.sh > "$work/updater"
printf '%s\n' 'exit 85' > "$work/code/docs/update/patrimeter-update.sh"
archive="$work/new.tar.gz"
tar -C "$work" -czf "$archive" code
printf '%s\n' '#!/bin/sh' 'echo 0' > "$work/bin/id"
printf '%s\n' '#!/bin/sh' 'exit 0' > "$work/bin/chown"
printf '%s\n' '#!/bin/sh' 'case "$1 $2" in start*|restart*|"enable --now") test ! -e /proc/$$/fd/9 || exit 82;; esac' \
    'echo "$1" > "$PATRIMETER_DIR.state"' > "$work/bin/systemctl"
printf '%s\n' '#!/bin/sh' 'touch "$PATRIMETER_BACKUP_DIR/patrimeter-test.sqlite.gz" "$PATRIMETER_BACKUP_DIR/patrimeter-test.sqlite.gz.sha256"' > "$work/bin/patrimeter-backup"
printf '%s\n' '#!/bin/sh' 'test "$1" = --check || test "${FAIL_RESTORE:-0}" = 0' > "$work/bin/patrimeter-restore"
cat > "$work/bin/mv" <<'SH'
#!/bin/sh
set -eu
if [ "${FAIL_FROM:-}" = "$2" ] && [ "$1" = -T ] && [ ! -e "$PATRIMETER_DIR.injected" ]; then
    touch "$PATRIMETER_DIR.injected"
    exit 71
fi
exec /bin/mv "$@"
SH
chmod +x "$work/bin/"*
reject() { if sh "$work/updater" "$@"; then echo 'unexpected success' >&2; exit 1; fi; }
reject "$archive"
(cd "$work" && sha256sum code/VERSION > new.tar.gz.sha256)
reject "$archive"
test ! -e "$work/site.state"
(cd "$work" && sha256sum new.tar.gz > new.tar.gz.sha256)
(flock -x 8; reject "$archive"; reject --rollback; reject --apply) 8>>"$work/site.update.lock"
test ! -e "$work/site.state"
for source in "$work/site/var" "$work/site.previous" "$work/site" "$work/site.new"; do
    export FAIL_FROM="$source"
    rm -f "$work/site.injected"
    reject "$archive"
    test -e "$work/site.injected"
    test "$(cat "$work/site/VERSION")" = old && test "$(cat "$work/site/var/data")" = live
    test "$(cat "$work/site.previous/VERSION")" = older && test -d "$work/site.previous/.rollback"
    test "$(cat "$work/site.state")" = start && test ! -e "$work/site/.rollback"
done
unset FAIL_FROM
reject "$archive"
test "$(cat "$work/site/VERSION")" = new
for source in "$work/site" "$work/site.previous"; do
    export FAIL_FROM="$source"
    rm -f "$work/site.injected"
    reject --rollback
    test -e "$work/site.injected" && test "$(cat "$work/site/var/data")" = live
    test "$(cat "$work/site/VERSION")" = new && test "$(cat "$work/site.previous/VERSION")" = old
done
unset FAIL_FROM
FAIL_RESTORE=1 reject --rollback
test "$(cat "$work/site/var/data")" = live
cat > "$work/bin/runuser" <<'SH'
#!/bin/sh
set -eu
test "$PWD" = "$PATRIMETER_DIR"
test "$*" = '-u www-data -- php bin/console cache:warmup --no-interaction'
test "$(cat "$PATRIMETER_DIR.state")" = stop
test "${FAIL_WARMUP:-0}" = 0
touch var/warmed
SH
chmod +x "$work/bin/runuser"
FAIL_WARMUP=1 reject --rollback
test "$(cat "$work/site/VERSION")" = new
sh "$work/updater" --rollback
test -f "$work/site/var/warmed"
test "$(cat "$work/site/VERSION")" = old && test "$(cat "$work/site/var/data")" = live

# Run the real apply phase with inert system tools; no package, service or system path is modified.
for tool in install runuser; do cp "$work/bin/chown" "$work/bin/$tool"; done
mkdir -p "$work/backups"
printf '%s\n' obsolete > "$work/backups/before-update.archive"
cp "$work/updater" "$work/code/docs/update/patrimeter-update.sh"
tar -C "$work" -czf "$archive" code
(cd "$work" && sha256sum new.tar.gz > new.tar.gz.sha256)
sh "$work/updater" "$archive"
test "$(cat "$work/site/VERSION")" = new
test ! -e "$work/backups/before-update.archive"
