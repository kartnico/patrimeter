<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use Patrimeter\Tests\Support\CiPipeline;
use PHPUnit\Framework\TestCase;

/**
 * Daily Renovate pipeline (schedule with RENOVATE=1, docs/ci.md): Renovate runs, with the two light jobs that every
 * pipeline has (the CI image check and the space check of "composer") and the two that the badges of main read
 * (coverage, scorecard); and Renovate runs nowhere else. The rules of .gitlab-ci.yml are evaluated for the variables of
 * each pipeline (the subset of expressions the file uses).
 */
final class RenovatePipelineTest extends TestCase
{
    public function testOnlyRenovateAndTheBadgesRunInTheDailyPipeline(): void
    {
        $running = CiPipeline::runningJobs(['CI_PIPELINE_SOURCE' => 'schedule', 'CI_COMMIT_BRANCH' => 'main', 'RENOVATE' => '1']);

        self::assertSame(['ci-php-image', 'composer', 'coverage', 'renovate', 'scorecard'], $running);
    }

    /** A PHP update of Renovate also writes the license notices again (MR !101 failed on ThirdPartyLicensesTest). */
    public function testAPhpUpdateWritesTheLicenseNoticesAgain(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../ci/renovate-post-upgrade.sh');
        self::assertMatchesRegularExpression('/git diff --quiet -- composer\.lock;\s+then\s+php tools\/third-party-licenses\.php/', $script);
        $config = json_decode((string) file_get_contents(__DIR__ . '/../../renovate.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($config);
        $tasks = $config['postUpgradeTasks'] ?? null;
        self::assertIsArray($tasks);
        $filters = $tasks['fileFilters'] ?? null;
        self::assertIsArray($filters);
        self::assertContains('THIRD-PARTY-LICENSES.md', $filters, 'the file written is committed');
    }

    public function testRenovateRunsInNoOtherPipeline(): void
    {
        $pipelines = [
            'push on main' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_BRANCH' => 'main'],
            'branch' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_BRANCH' => 'feat/x'],
            'merge request' => ['CI_PIPELINE_SOURCE' => 'merge_request_event'],
            'tag' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_TAG' => 'v9.9.9'],
            'Monday' => ['CI_PIPELINE_SOURCE' => 'schedule', 'CI_COMMIT_BRANCH' => 'main', 'SECURITY_SCAN' => '1'],
        ];
        foreach ($pipelines as $name => $variables) {
            $running = CiPipeline::runningJobs($variables);
            self::assertNotContains('renovate', $running, $name);
            self::assertContains('composer', $running, "$name: the rules are evaluated");
        }
        self::assertContains('nuclei-production', CiPipeline::runningJobs($pipelines['Monday']));
        self::assertContains('k6', CiPipeline::runningJobs($pipelines['push on main']));
    }

    public function testPublicDestinationsRequireProtectedReleaseRefsAndExplicitOptIn(): void
    {
        $settings = ['PUBLIC_RELEASE_ENABLED' => '1', 'CI_COMMIT_REF_PROTECTED' => 'true'];
        $tag = ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_TAG' => 'v3.5.1'];
        $daily = ['CI_PIPELINE_SOURCE' => 'schedule', 'CI_COMMIT_BRANCH' => 'main', 'SECURITY_SCAN' => '1'];
        foreach (['container-publish', 'github-publish'] as $job) {
            self::assertContains($job, CiPipeline::runningJobs($tag + $settings));
            self::assertNotContains($job, CiPipeline::runningJobs($tag));
            self::assertNotContains($job, CiPipeline::runningJobs(['CI_COMMIT_REF_PROTECTED' => 'false'] + $tag + $settings));
            self::assertNotContains($job, CiPipeline::runningJobs(['CI_COMMIT_TAG' => 'preview'] + $tag + $settings));
            self::assertNotContains($job, CiPipeline::runningJobs(['RENOVATE' => '1'] + $tag + $settings));
        }
        self::assertContains('container-publish', CiPipeline::runningJobs($daily + $settings));
        self::assertNotContains('github-publish', CiPipeline::runningJobs($daily + $settings));
        self::assertNotContains('container-publish', CiPipeline::runningJobs(['CI_COMMIT_BRANCH' => 'stable'] + $daily + $settings));
    }
}
