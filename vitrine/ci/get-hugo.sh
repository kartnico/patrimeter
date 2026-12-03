#!/bin/sh
# Fetch the build-only Linux amd64 executable, not part of the published site.
set -eu
cd "$(dirname "$0")/.."
case "$(uname -sm)" in 'Linux x86_64') ;; *) echo 'Install the pinned Hugo for this platform and set HUGO.' >&2; exit 1;; esac
version=$(cat .hugo-version)
archive="hugo_${version}_linux-amd64.tar.gz"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
curl --fail --silent --show-error --location "https://github.com/gohugoio/hugo/releases/download/v$version/$archive" -o "$tmp/$archive"
(cd "$tmp" && sha256sum -c -) < ci/hugo-linux-amd64.sha256
tar -xzf "$tmp/$archive" -C "$tmp" hugo
mkdir -p .tools
install -m 755 "$tmp/hugo" .tools/hugo
