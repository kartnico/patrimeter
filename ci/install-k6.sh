#!/bin/sh
# Installs k6 (load test) from its official release, in a pinned version with a verified checksum.
# Usage: sh ci/install-k6.sh
set -eu

version=2.4.0
sha256=5a5ecf23529ccf93135bc7e5b0c1cd5126ecf5f2672e22eed1556a0ab74abb87
archive="/tmp/k6-v$version-linux-amd64.tar.gz"

php -r '
$context = stream_context_create(["http" => ["follow_location" => 1, "timeout" => 120]]);
$data = file_get_contents($argv[1], false, $context);
if ($data === false || file_put_contents($argv[2], $data) === false) {
    exit(1);
}
' "https://github.com/grafana/k6/releases/download/v$version/k6-v$version-linux-amd64.tar.gz" "$archive"
echo "$sha256  $archive" | sha256sum -c -
tar -xzf "$archive" -C /usr/local/bin --strip-components=1 "k6-v$version-linux-amd64/k6"
k6 version
