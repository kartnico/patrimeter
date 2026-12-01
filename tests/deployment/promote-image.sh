#!/bin/sh
# Exercise the real promotion script without a registry, credentials or network access.
set -eu
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cat > "$work/git" <<'SH'
#!/bin/sh
printf 'abc\trefs/tags/v1.0.0\n'
SH
# Docker Hub: tags in $TAGS, their image in $DIGESTS ("tag digest" lines); a pushed tag points to the tested image.
cat > "$work/skopeo" <<'SH'
#!/bin/sh
# Same credentials file as buildah, or Docker Hub and the GitLab registry refuse the requests.
test -n "$REGISTRY_AUTH_FILE"
for last; do :; done
case "$1" in
    list-tags) [ "$REGISTRY_OK" = yes ] && cat "$TAGS" ;;
    inspect)
        if [ -e "$PUSHES" ] && grep -qx "$last" "$PUSHES"; then echo sha256:tested; exit 0; fi
        awk -v t="${last##*:}" '$1 == t { print $2; found = 1 } END { exit !found }' "$DIGESTS" ;;
    *) exit 1 ;;
esac
SH
cat > "$work/curl" <<'SH'
#!/bin/sh
[ "$REGISTRY_OK" = yes ] && cat "$SETTINGS"
SH
# Docker Hub refuses to rewrite a tag matched by an immutability rule, even with the same image.
cat > "$work/buildah" <<'SH'
#!/bin/sh
test -n "$REGISTRY_AUTH_FILE"
case "$1" in
    login) cat >/dev/null ;;
    push)
        tag=${3##*:}
        if jq -e --arg t "$tag" '.Tags | index($t) != null' "$TAGS" >/dev/null &&
            jq -e --arg t "$tag" 'any(.immutable_tags_settings.rules[]; . as $r | $t | test($r))' "$SETTINGS" >/dev/null; then
            exit 1
        fi
        printf '%s\n' "$3" >> "$PUSHES" ;;
    pull) : ;;
    inspect) echo v1.0.0 ;;
    *) exit 1 ;;
esac
SH
chmod +x "$work/git" "$work/skopeo" "$work/curl" "$work/buildah"
export PATH="$work:$PATH" TAGS="$work/tags" DIGESTS="$work/digests" SETTINGS="$work/settings" PUSHES="$work/pushes"
export REGISTRY_OK=yes
# Exercise tag and scheduled promotions independently of the pipeline that runs this fixture.
export SECURITY_SCAN=0
export CI_REGISTRY=local CI_IMAGE=local/test CI_REGISTRY_PASSWORD=test CI_REGISTRY_USER=test
export DOCKERHUB_REPOSITORY=test/example DOCKERHUB_USERNAME=test DOCKERHUB_TOKEN=test PUBLIC_FIRST_VERSION=v1.0.0
hub=docker://docker.io/test/example
today=$(date -u +%Y%m%d)
frozen='{"immutable_tags_settings":{"enabled":true,"rules":["^v[0-9]+\\.[0-9]+\\.[0-9]+(-[0-9]{8}-p[0-9]+)?$"]}}'
dated='{"immutable_tags_settings":{"enabled":true,"rules":["^v[0-9]+\\.[0-9]+\\.[0-9]+-[0-9]{8}-p[0-9]+$"]}}'
pushed() { printf '%s\n' "$@" | sed "s@^@$hub:@" | diff - "$PUSHES"; }

# Release: the dated build tag first, then the version and latest.
printf '%s\n' "$frozen" > "$SETTINGS"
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

# Another image under the immutable version tag: nothing more is published.
printf '%s\n' 'latest sha256:old' 'v1.0.0 sha256:other' 'v1.0.0-20261102-p203 sha256:tested' > "$DIGESTS"
if CI_PIPELINE_ID=203 sh ci/publish-image.sh; then exit 1; fi
test ! -e "$PUSHES"

# Daily rebuild with an immutable version tag: a new build tag and latest, the version stays on the release image.
printf '%s\n' '{"Tags":["latest","v1.0.0","v1.0.0-20261101-p200"]}' > "$TAGS"
printf '%s\n' 'latest sha256:old' 'v1.0.0 sha256:old' 'v1.0.0-20261101-p200 sha256:old' > "$DIGESTS"
SECURITY_SCAN=1 CI_PIPELINE_ID=204 sh ci/publish-image.sh
pushed "v1.0.0-$today-p204" latest
rm "$PUSHES"

# Daily rebuild when only the build tags are immutable: the version tag points to the new build, like latest.
printf '%s\n' "$dated" > "$SETTINGS"
SECURITY_SCAN=1 CI_PIPELINE_ID=205 sh ci/publish-image.sh
pushed "v1.0.0-$today-p205" v1.0.0 latest
