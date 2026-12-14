<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use Patrimeter\Tests\Support\CiPipeline;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Supply chain checks of the pipeline (docs/ci.md, "Chaîne d'approvisionnement"): the dependency audits are required in
 * every merge request (a merge waits for a green pipeline), block by themselves, and run again every day; secrets are
 * looked for in the repository and in the image; the alerts of the public GitHub repository (CodeQL, secret scanning,
 * Dependabot vulnerability and malware alerts) are read every day, never in a pipeline that would block a fix.
 */
final class SupplyChainPipelineTest extends TestCase
{
    /** Required audits: in every merge request and branch pipeline, blocking. */
    private const array REQUIRED = ['composer-audit', 'npm-audit', 'dependency-audit', 'gitleaks'];

    private const array MERGE_REQUEST = ['CI_PIPELINE_SOURCE' => 'merge_request_event'];

    private const array DAILY = ['CI_PIPELINE_SOURCE' => 'schedule', 'CI_COMMIT_BRANCH' => 'main', 'SECURITY_SCAN' => '1'];

    public function testDependencyAuditsAreRequiredInEveryMergeRequest(): void
    {
        $mergeRequest = CiPipeline::runningJobs(self::MERGE_REQUEST);
        $branch = CiPipeline::runningJobs(['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_BRANCH' => 'feat/x']);

        foreach (self::REQUIRED as $name) {
            self::assertContains($name, $mergeRequest, "$name runs in a merge request pipeline");
            self::assertContains($name, $branch, "$name runs in a branch pipeline");
            self::assertNotTrue(self::job($name)['allow_failure'] ?? false, "$name blocks: a merge waits for it");
        }
    }

    public function testAuditsRunAgainEveryDayWithTheAlertsOfGitHub(): void
    {
        $daily = CiPipeline::runningJobs(self::DAILY);

        foreach ([...self::REQUIRED, 'github-security', 'trivy', 'trivy-image', 'security-gate'] as $name) {
            self::assertContains($name, $daily, "$name runs in the daily security scan");
        }
    }

    public function testTheAlertsOfGitHubNeverBlockAFixOnMainOrATag(): void
    {
        $pipelines = [
            'main' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_BRANCH' => 'main'],
            'tag' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_TAG' => 'v9.9.9'],
            'merge request' => self::MERGE_REQUEST,
        ];
        foreach ($pipelines as $name => $variables) {
            self::assertNotContains('github-security', CiPipeline::runningJobs($variables), $name);
        }
        self::assertContains('github-security', CiPipeline::runningJobs(['GITHUB_SECURITY_SCAN' => '1'] + $pipelines['main']));
    }

    public function testOnlyANetworkFailureIsRetried(): void
    {
        foreach (['dependency-audit', 'github-security'] as $name) {
            $retry = self::job($name)['retry'] ?? null;
            self::assertIsArray($retry, $name);
            self::assertSame([75], $retry['exit_codes'] ?? null, "$name: a finding must never be retried away");
            self::assertArrayNotHasKey('when', $retry, $name);
        }
    }

    public function testEachScriptIsTestedOfflineBeforeItRuns(): void
    {
        foreach (['dependency-audit' => 'dependency-audit', 'github-security' => 'github-security'] as $job => $script) {
            $commands = self::job($job)['script'] ?? null;
            self::assertIsArray($commands);
            self::assertSame("python3 -B tests/deployment/$script.py", $commands[0] ?? null);
            $run = $commands[1] ?? null;
            self::assertIsString($run);
            self::assertStringStartsWith("python3 -I ci/$script.py ", $run);
        }
    }

    public function testTheMergeRequestReviewHasGitToReadTheBaseLockFiles(): void
    {
        // ci/dependency-audit.py reads the lock files of the merge request base with "git show"; the Python image has
        // no git (pipeline 1539: FileNotFoundError).
        $ci = Yaml::parseFile(__DIR__ . '/../../.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($ci);
        self::assertSame('$PYTHON_IMAGE', self::job('dependency-audit')['image'] ?? null);
        $variables = $ci['variables'] ?? null;
        self::assertIsArray($variables);
        $image = $variables['PYTHON_IMAGE'] ?? null;
        self::assertIsString($image);
        self::assertStringContainsString('/python:', $image);
        $before = self::job('dependency-audit')['before_script'] ?? null;
        self::assertIsArray($before);
        self::assertSame(['[ -z "$CI_MERGE_REQUEST_DIFF_BASE_SHA" ] || command -v git >/dev/null || (apt-get update -qq && apt-get install -y -qq --no-install-recommends git)'], $before);
    }

    public function testInstalledNpmPackagesAreCheckedAgainstTheirRegistrySignatures(): void
    {
        $commands = self::job('npm-audit')['script'] ?? null;
        self::assertIsArray($commands);

        self::assertContains('npm ci --ignore-scripts --no-audit --no-fund', $commands, 'no package script runs');
        self::assertContains('npm audit signatures', $commands);
        self::assertLessThan(array_search('npm audit signatures', $commands, true), array_search('npm ci --ignore-scripts --no-audit --no-fund', $commands, true));
    }

    public function testThePublishedImageIsScannedForSecrets(): void
    {
        $commands = self::job('trivy-image')['script'] ?? null;
        self::assertIsArray($commands);

        self::assertContains('trivy image --scanners vuln,secret --ignore-unfixed --format json --output reports/trivy-image.json --cache-dir .cache/trivy "$CI_IMAGE"', $commands);
    }

    /** @return array<mixed> */
    private static function job(string $name): array
    {
        $ci = Yaml::parseFile(__DIR__ . '/../../.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($ci);
        $job = $ci[$name] ?? null;
        self::assertIsArray($job, $name);

        return $job;
    }
}
