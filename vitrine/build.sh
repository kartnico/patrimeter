#!/bin/sh
# Build with the pinned generator and package the very same files for FTP.
set -eu
cd "$(dirname "$0")"
hugo=${HUGO:-hugo}
version=$(cat .hugo-version)
case "$("$hugo" version)" in
    *" v$version "*|*" v$version+"*|*" v$version-"*) ;;
    *) echo "Hugo $version required (set HUGO to its executable)." >&2; exit 1 ;;
esac
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
"$hugo" --panicOnWarning --destination "$stage/site"
(cd "$stage/site" && zip -q -r "$stage/patrimeter-ftp.zip" .)
rm -rf dist
mv "$stage/site" dist
mv "$stage/patrimeter-ftp.zip" patrimeter-ftp.zip
