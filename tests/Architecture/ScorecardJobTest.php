<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use Patrimeter\Tests\Support\CiPipeline;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * OpenSSF Scorecard: the job runs with a release pinned by its version and its SHA-256, never blocks, and the private
 * CI documentation links to the badge. The badges of main (Scorecard, coverage) are read by GitLab in the latest
 * successful pipeline of main: every pipeline of main, the daily ones included, produces them.
 */
final class ScorecardJobTest extends TestCase
{
    public function testEveryPipelineOfMainProducesWhatItsBadgesRead(): void
    {
        $pipelines = [
            'push' => ['CI_PIPELINE_SOURCE' => 'push'],
            'security' => ['CI_PIPELINE_SOURCE' => 'schedule', 'SECURITY_SCAN' => '1'],
            'Renovate' => ['CI_PIPELINE_SOURCE' => 'schedule', 'RENOVATE' => '1'],
        ];
        foreach ($pipelines as $name => $variables) {
            $running = CiPipeline::runningJobs($variables + ['CI_COMMIT_BRANCH' => 'main']);
            self::assertContains('scorecard', $running, $name);
            self::assertContains('coverage', $running, $name);
        }
        self::assertNotContains('scorecard', CiPipeline::runningJobs(['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_BRANCH' => 'feat/x']));
    }

    public function testTheJobUsesAPinnedReleaseAndProducesTheBadge(): void
    {
        $ci = Yaml::parseFile(__DIR__ . '/../../.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($ci);
        $job = $ci['scorecard'] ?? null;
        self::assertIsArray($job);
        self::assertTrue($job['allow_failure'] ?? false, 'informative: never blocks');
        self::assertSame(['python3 -B tests/deployment/scorecard.py', 'python3 -I ci/scorecard.py'], $job['script'] ?? null);
        $artifacts = $job['artifacts'] ?? null;
        self::assertIsArray($artifacts);
        self::assertSame(['scorecard/'], $artifacts['paths'] ?? null);

        $variables = $ci['variables'] ?? null;
        self::assertIsArray($variables);
        $version = $variables['SCORECARD_VERSION'] ?? null;
        $digest = $variables['SCORECARD_SHA256'] ?? null;
        self::assertIsString($version);
        self::assertIsString($digest);
        self::assertMatchesRegularExpression('/\A\d+\.\d+\.\d+\z/', $version);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $digest);
    }

    public function testTheCiGuideLinksToTheBadgeOfTheLatestScorecardOfMain(): void
    {
        self::assertStringContainsString(
            'https://gitlab.example.org/kartzone/patrimeter/-/jobs/artifacts/main/raw/scorecard/badge.svg?job=scorecard',
            (string) file_get_contents(__DIR__ . '/../../docs/ci.md'),
        );
    }
}
