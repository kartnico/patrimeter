#!/bin/sh
# Explains a failed SonarQube quality gate in the job log (job "sonarqube"): the conditions in error, then the open
# issues and the security hotspots to review in the new code. The scanner prints only its verdict and a link to the
# server, which asks for an account. PHP reads the token from SONAR_TOKEN: it appears in no command line.
# Usage: sh ci/sonar-report.sh (after the analysis; SONAR_HOST_URL and SONAR_TOKEN from the CI variables)
set -eu

php -r '
$server = rtrim((string) getenv("SONAR_HOST_URL"), "/");
$context = stream_context_create(["http" => [
    "header" => "Authorization: Basic " . base64_encode(getenv("SONAR_TOKEN") . ":"),
    "timeout" => 60,
]]);
// One answer of the server, or null when it fails (HTTP status in the message): each list is printed on its own.
$get = static function (string $path) use ($server, $context): ?array {
    $body = @file_get_contents($server . $path, false, $context);
    if ($body === false) {
        fwrite(STDERR, "SonarQube: " . trim(error_get_last()["message"] ?? "no answer to $path") . "\n");

        return null;
    }

    return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
};
$where = static fn(array $item): string => substr($item["component"], strlen("patrimeter:")) . ":" . ($item["line"] ?? 0);

$gate = $get("/api/qualitygates/project_status?projectKey=patrimeter");
foreach ($gate["projectStatus"]["conditions"] ?? [] as $condition) {
    if ($condition["status"] === "ERROR") {
        printf(
            "Quality gate: %s = %s (%s %s)\n",
            $condition["metricKey"],
            $condition["actualValue"] ?? "?",
            $condition["comparator"],
            $condition["errorThreshold"],
        );
    }
}
$issues = $get("/api/issues/search?components=patrimeter&inNewCodePeriod=true&resolved=false&ps=500");
foreach ($issues["issues"] ?? [] as $issue) {
    printf("%s %s %s\n", $where($issue), $issue["rule"], $issue["message"]);
}
$hotspots = $get("/api/hotspots/search?project=patrimeter&inNewCodePeriod=true&status=TO_REVIEW&ps=500");
foreach ($hotspots["hotspots"] ?? [] as $hotspot) {
    printf("%s hotspot %s %s\n", $where($hotspot), $hotspot["ruleKey"], $hotspot["message"]);
}
printf(
    "New code: %s open issue(s), %s security hotspot(s) to review.\n",
    $issues["paging"]["total"] ?? "?",
    $hotspots["paging"]["total"] ?? "?",
);
'
