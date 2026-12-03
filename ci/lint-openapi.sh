#!/bin/sh
# Lints the OpenAPI descriptions (docs/openapi.yaml and its English translation) with vacuum: all the OpenAPI and OWASP
# rules of ci/vacuum/ruleset.yaml, the findings excepted one by one in ci/vacuum/ignore.yaml. Any other finding, even
# a mere hint, fails. Reports in <directory> (GitLab Code Quality, JUnit, HTML) when one is given.
# Offline: no update check, no remote reference.
# Usage: sh ci/lint-openapi.sh [directory]
set -eu
cd "$(dirname "$0")/.."

reports="${1:-}"
status=0
for spec in docs/openapi.yaml docs/openapi.en.yaml; do
    name="$(basename "$spec" .yaml)"
    set -- lint "$spec" --ruleset ci/vacuum/ruleset.yaml --ignore-file ci/vacuum/ignore.yaml --fail-severity hint \
        --no-update-check --remote=false --no-banner --no-style
    if [ -z "$reports" ]; then
        set -- "$@" --details --no-clip
    else
        mkdir -p "$reports"
        set -- "$@" --format text --format gitlab --format junit --format html \
            --output "gitlab=$reports/$name.codequality.json" --output "junit=$reports/$name.junit.xml" \
            --output "html=$reports/$name.html"
    fi
    vacuum "$@" || status=1
done
if [ -n "$reports" ]; then
    # GitLab takes a single Code Quality report per job: the findings of both descriptions in one file.
    php -r '
$all = [];
foreach (array_slice($argv, 2) as $file) {
    $findings = json_decode((string) file_get_contents($file), true);
    $all = array_merge($all, is_array($findings) ? $findings : []);
}
file_put_contents($argv[1], json_encode($all, JSON_THROW_ON_ERROR));
' "$reports/codequality.json" "$reports/openapi.codequality.json" "$reports/openapi.en.codequality.json"
fi
exit "$status"
