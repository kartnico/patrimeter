#!/bin/sh
# Promote only a checked release, never the output of a branch or an obsolete pipeline. The public image stands beside
# the public code: ghcr.io/$GITHUB_REPOSITORY.
set -eu
: "${GITHUB_PACKAGES_TOKEN:?}" "${GITHUB_REPOSITORY:?}"
printf '%s\n' "$GITHUB_REPOSITORY" | grep -Eq '^[a-z0-9][a-z0-9-]*/[a-z0-9][a-z0-9._-]*$'
case "$GITHUB_REPOSITORY" in *[!a-z0-9_./-]*) exit 1;; esac
owner=${GITHUB_REPOSITORY%%/*} name=${GITHUB_REPOSITORY#*/}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
# One credentials file for buildah and skopeo: skopeo does not read buildah's default one (3.5.0 failed with a 403).
REGISTRY_AUTH_FILE="$work/auth.json"
export REGISTRY_AUTH_FILE
printf '%s' "$CI_REGISTRY_PASSWORD" | buildah login --username "$CI_REGISTRY_USER" --password-stdin "$CI_REGISTRY"
# The version comes from the labels of the tested image, pulled the way the releases up to 3.4.1 did.
buildah pull --quiet "docker://$CI_IMAGE" > /dev/null
IMAGE_VERSION=$(buildah inspect --type image --format '{{ index .OCIv1.Config.Labels "org.opencontainers.image.version" }}' "$CI_IMAGE")
printf '%s\n' "$IMAGE_VERSION" | grep -Eq '^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$'
# Never publish an old private version during the transition, even if it is still the newest tag.
: "${PUBLIC_FIRST_VERSION:?Set the first reviewed public tag}"
printf '%s\n' "$PUBLIC_FIRST_VERSION" | grep -Eq '^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$'
test "$(printf '%s\n' "$PUBLIC_FIRST_VERSION" "$IMAGE_VERSION" | sort -V | head -n 1)" = "$PUBLIC_FIRST_VERSION"
# A delayed retry or an older daily rebuild must not roll back latest. Fail closed on network errors.
tags=$(git ls-remote --refs --tags origin 'v*')
latest=$(printf '%s\n' "$tags" | sed -nE 's@^.*refs/tags/(v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*))$@\1@p' | sort -V | tail -n 1)
if [ "$latest" != "$IMAGE_VERSION" ]; then
    echo 'Superseded release: refusing to update public tags.' >&2
    exit 1
fi
# GitHub takes any user name with a token of the "classic" kind, the only one it accepts for images.
printf '%s' "$GITHUB_PACKAGES_TOKEN" | buildah login --username "$owner" --password-stdin ghcr.io
(umask 077 && printf 'Authorization: Bearer %s\n' "$GITHUB_PACKAGES_TOKEN" > "$work/token")
# What GitHub knows of the image, in $work/package; prints the status of the answer.
package() {
    curl -sS -o "$work/package" -w '%{http_code}' -H "@$work/token" -H 'Accept: application/vnd.github+json' \
        "https://api.github.com/orgs/$owner/packages/container/$name"
}
# Read the registry under the GitLab resource-group lock and do not treat lookup failures as an empty list: only the
# first publication, that of a tag, may find no image at all.
case "$CI_PIPELINE_ID" in ''|*[!0-9]*) exit 1;; esac
public="docker://ghcr.io/$GITHUB_REPOSITORY"
if [ "$(package)" = 404 ] && [ "${SECURITY_SCAN:-0}" != 1 ]; then
    echo "First publication of ghcr.io/$GITHUB_REPOSITORY."
    listed='{"Tags":[]}'
else
    listed=$(skopeo list-tags "$public")
fi
if [ "${SECURITY_SCAN:-0}" = 1 ]; then
    # A scheduled rebuild cannot introduce a release that never passed tag publication.
    printf '%s' "$listed" | jq -e --arg v "$IMAGE_VERSION" '.Tags | index($v) != null' >/dev/null
fi
newest=$(printf '%s' "$listed" | jq -er --arg v "$IMAGE_VERSION-" '
    [.Tags[] | select(startswith($v)) | ltrimstr($v) | capture("^[0-9]{8}-p(?<id>[0-9]+)$").id | tonumber] | max // 0')
if [ "$CI_PIPELINE_ID" -lt "$newest" ]; then
    echo 'Superseded rebuild: refusing to replace newer public images.' >&2
    exit 1
fi
# The dated build tag is unique to the pipeline and never written twice: a retry reuses it. vX.Y.Z and latest then point
# to its image.
exists() { printf '%s' "$listed" | jq -e --arg t "$1" '.Tags | index($t) != null' >/dev/null; }
digest() { skopeo inspect --format '{{.Digest}}' "$public:$1"; }
build=$(printf '%s' "$listed" | jq -r --arg v "$IMAGE_VERSION-" --arg p "-p$CI_PIPELINE_ID" \
    'first(.Tags[] | select(startswith($v) and endswith($p))) // empty')
if [ -z "$build" ]; then
    build="$IMAGE_VERSION-$(date -u +%Y%m%d)-p$CI_PIPELINE_ID"
    buildah push "$CI_IMAGE" "$public:$build"
fi
image=$(digest "$build")
for tag in "$IMAGE_VERSION" latest; do
    if exists "$tag" && [ "$(digest "$tag")" = "$image" ]; then
        echo "$tag already points to $build."
    else
        buildah push "$CI_IMAGE" "$public:$tag"
    fi
done
# GitHub creates an image private, and only its page can change that: the release waits until anyone can pull it.
if [ "$(package)" != 200 ] || ! jq -e '.visibility == "public"' "$work/package" >/dev/null; then
    echo "ghcr.io/$GITHUB_REPOSITORY is not public. Change its visibility once, then run this job again:" >&2
    echo "https://github.com/orgs/$owner/packages/container/$name/settings" >&2
    exit 1
fi
