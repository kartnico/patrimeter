#!/bin/sh
# Exercise the real promotion script without a registry, credentials or network access.
set -eu
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cat > "$work/git" <<'SH'
#!/bin/sh
printf 'abc\trefs/tags/v1.0.0\n'
SH
# Registry: tags in $TAGS, their image in $DIGESTS ("tag digest" lines); a pushed tag points to the tested image. Without
# any image ($STATUS 404), it has no list to give.
cat > "$work/skopeo" <<'SH'
#!/bin/sh
# Same credentials file as buildah, or both registries refuse the requests.
test -n "$REGISTRY_AUTH_FILE"
for last; do :; done
case "$1" in
    list-tags) [ "$REGISTRY_OK" = yes ] && { [ "$STATUS" != 404 ] || [ -e "$PUSHES" ]; } && cat "$TAGS" ;;
    inspect)
        if [ -e "$PUSHES" ] && grep -qx "$last" "$PUSHES"; then echo sha256:tested; exit 0; fi
        awk -v t="${last##*:}" '$1 == t { print $2; found = 1 } END { exit !found }' "$DIGESTS" ;;
    *) exit 1 ;;
esac
SH
# GitHub: what it knows of the image. The token never shows in a command line, only in a file closed to the others.
cat > "$work/curl" <<'SH'
#!/bin/sh
[ "$REGISTRY_OK" = yes ] || exit 7
case "$*" in *"$GITHUB_PACKAGES_TOKEN"*) exit 1;; esac
for argument; do case "$argument" in @*) test "$(stat -c %a "${argument#@}")" = 600;; https://*) url=$argument;; esac; done
test "$url" = https://api.github.com/orgs/test/packages/container/example
while [ "$1" != -o ]; do shift; done
printf '{"visibility":"%s"}\n' "$VISIBILITY" > "$2"
if [ -e "$PUSHES" ]; then printf 200; else printf '%s' "$STATUS"; fi
SH
cat > "$work/buildah" <<'SH'
#!/bin/sh
test -n "$REGISTRY_AUTH_FILE"
case "$1" in
    login) cat >/dev/null ;;
    push) printf '%s\n' "$3" >> "$PUSHES" ;;
    pull) : ;;
    inspect) echo v1.0.0 ;;
    *) exit 1 ;;
esac
SH
chmod +x "$work/git" "$work/skopeo" "$work/curl" "$work/buildah"
export PATH="$work:$PATH" TAGS="$work/tags" DIGESTS="$work/digests" PUSHES="$work/pushes"
export REGISTRY_OK=yes STATUS=200 VISIBILITY=public
# Exercise tag and scheduled promotions independently of the pipeline that runs this fixture.
export SECURITY_SCAN=0
export CI_REGISTRY=local CI_IMAGE=local/test CI_REGISTRY_PASSWORD=test CI_REGISTRY_USER=test
export GITHUB_REPOSITORY=test/example GITHUB_PACKAGES_TOKEN=ghp_offline PUBLIC_FIRST_VERSION=v1.0.0
today=$(date -u +%Y%m%d)
pushed() { printf '%s\n' "$@" | sed 's@^@docker://ghcr.io/test/example:@' | diff - "$PUSHES"; }

# Release: the dated build tag first, then the version and latest.
printf '%s\n' '{"Tags":["latest","v1.0.0-20261101-p200","v0.9.0-20261001-p999"]}' > "$TAGS"
printf '%s\n' 'latest sha256:old' 'v1.0.0-20261101-p200 sha256:old' > "$DIGESTS"
CI_PIPELINE_ID=201 sh ci/publish-image.sh
pushed "v1.0.0-$today-p201" v1.0.0 latest
rm "$PUSHES"

# Refused: an older pipeline, a rebuild of a version never published, an unreachable registry.
if CI_PIPELINE_ID=199 sh ci/publish-image.sh; then exit 1; fi
if SECURITY_SCAN=1 CI_PIPELINE_ID=202 sh ci/publish-image.sh; then exit 1; fi
if REGISTRY_OK=no CI_PIPELINE_ID=202 sh ci/publish-image.sh; then exit 1; fi
test ! -e "$PUSHES"

# Retry after a partial promotion: the build tag and the version already point to the image, only latest is missing.
printf '%s\n' '{"Tags":["latest","v1.0.0","v1.0.0-20261101-p200","v1.0.0-20261102-p203"]}' > "$TAGS"
printf '%s\n' 'latest sha256:old' 'v1.0.0 sha256:tested' 'v1.0.0-20261102-p203 sha256:tested' > "$DIGESTS"
CI_PIPELINE_ID=203 sh ci/publish-image.sh
pushed latest
rm "$PUSHES"

# Daily rebuild: a new build tag, to which the version and latest then point.
printf '%s\n' '{"Tags":["latest","v1.0.0","v1.0.0-20261101-p200"]}' > "$TAGS"
printf '%s\n' 'latest sha256:old' 'v1.0.0 sha256:old' 'v1.0.0-20261101-p200 sha256:old' > "$DIGESTS"
SECURITY_SCAN=1 CI_PIPELINE_ID=205 sh ci/publish-image.sh
pushed "v1.0.0-$today-p205" v1.0.0 latest
rm "$PUSHES"

# First publication: a release creates the image, which GitHub keeps private; the job waits for it to be made public,
# then finds everything in place. A daily rebuild never creates it.
export STATUS=404
if SECURITY_SCAN=1 CI_PIPELINE_ID=206 sh ci/publish-image.sh; then exit 1; fi
test ! -e "$PUSHES"
if VISIBILITY=private CI_PIPELINE_ID=207 sh ci/publish-image.sh; then exit 1; fi
pushed "v1.0.0-$today-p207" v1.0.0 latest
printf '{"Tags":["latest","v1.0.0","v1.0.0-%s-p207"]}\n' "$today" > "$TAGS"
CI_PIPELINE_ID=207 STATUS=200 sh ci/publish-image.sh
pushed "v1.0.0-$today-p207" v1.0.0 latest
