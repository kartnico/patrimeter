#!/bin/sh
# Installs vacuum (daveshanley/vacuum, MIT license; job "openapi-lint", docs/ci.md), the OpenAPI linter, from its
# official release, in a pinned version with a verified checksum. CI tool only, never in production.
# Usage: sh ci/install-vacuum.sh
set -eu

version=0.43.0
sha256=dda7f381ad4429b0a788b888e646989554246c0116e93b7cf577b1ed1e8864c5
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
