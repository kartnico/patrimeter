#!/bin/sh
# Installs vacuum (daveshanley/vacuum, MIT license; job "openapi-lint", docs/ci.md), the OpenAPI linter, from its
# official release, in a pinned version with a verified checksum. CI tool only, never in production.
# Usage: sh ci/install-vacuum.sh
set -eu

version=0.43.2
sha256=254ddc2bdf7a410d5db4956dcbba5c916bf14d6897d9788938de6d7ea2f8e2e9
archive="/tmp/vacuum_${version}_linux_x86_64.tar.gz"

php -r '
$context = stream_context_create(["http" => ["follow_location" => 1, "timeout" => 120]]);
$data = file_get_contents($argv[1], false, $context);
if ($data === false || file_put_contents($argv[2], $data) === false) {
    exit(1);
}
' "https://github.com/daveshanley/vacuum/releases/download/v$version/vacuum_${version}_linux_x86_64.tar.gz" "$archive"
echo "$sha256  $archive" | sha256sum -c -
tar -xzf "$archive" -C /usr/local/bin vacuum
chmod 0755 /usr/local/bin/vacuum
vacuum version
