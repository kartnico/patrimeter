<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;

/**
 * SonarQube: the analysis blocks on the quality gate, reads the PHP coverage of the "coverage" job, runs on main and in
 * the full pipelines (Community keeps a single branch, never fed by a merge request), with a scanner pinned by its
 * version and its SHA-256, whose server and token come from the CI variables only. A failed gate is explained in the
 * job log, the token staying in the environment.
 */
final class SonarQubeJobTest extends TestCase
{
    public function testTheJobBlocksOnTheGateWithTheCoverageOfThePipeline(): void
    {
        $ci = Yaml::parseFile(__DIR__ . '/../../.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($ci);
        $job = $ci['sonarqube'] ?? null;
        self::assertIsArray($job);
        self::assertFalse($job['allow_failure'] ?? false, 'blocking, as every job of the project');
        self::assertEquals(
            [
                new TaggedValue('reference', ['.not-tag', 'rules']),
                new TaggedValue('reference', ['.not-security-scan', 'rules']),
                new TaggedValue('reference', ['.full-pipeline', 'rules']),
                ['if' => '$SONARQUBE == "1"'],
            ],
            $job['rules'] ?? null,
            'main, full pipelines and by hand; never a merge request pipeline of its own',
        );
        self::assertSame([['job' => 'coverage']], $job['needs'] ?? null, 'the clover report of the coverage job');
        self::assertSame(
            [
                'sh ci/install-sonar-scanner.sh',
                'sonar-scanner -Dsonar.host.url="$SONAR_HOST_URL" -Dsonar.projectVersion="$(cat VERSION)" || { sh ci/sonar-report.sh; exit 1; }',
            ],
            $job['script'] ?? null,
            'the token is read by the scanner from SONAR_TOKEN, never written in a command; a failed gate is explained',
        );

        $properties = (string) file_get_contents(__DIR__ . '/../../sonar-project.properties');
        self::assertStringContainsString("\nsonar.qualitygate.wait=true\n", $properties);
        self::assertStringContainsString("\nsonar.php.coverage.reportPaths=var/coverage/clover.xml\n", $properties);
        self::assertStringNotContainsString('sonar.token', $properties);
        self::assertStringNotContainsString('sonar.host.url', $properties);
    }

    public function testAFailedGateIsExplainedWithoutExposingTheToken(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../ci/sonar-report.sh');
        self::assertStringContainsString('getenv("SONAR_TOKEN")', $script, 'read by PHP from the environment');
        self::assertStringNotContainsString('$SONAR_TOKEN', $script, 'never on a command line');
        foreach (['/api/qualitygates/project_status?', '/api/issues/search?', '/api/hotspots/search?'] as $endpoint) {
            self::assertStringContainsString($endpoint, $script);
        }
        self::assertSame(2, substr_count($script, 'inNewCodePeriod=true'), 'the new code, which the gate judges');
    }

    public function testTheScannerIsPinnedByVersionAndChecksum(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../ci/install-sonar-scanner.sh');
        self::assertMatchesRegularExpression('/\nversion=\d+\.\d+\.\d+\.\d+\n/', $script);
        self::assertMatchesRegularExpression('/\nsha256=[0-9a-f]{64}\n/', $script);
        self::assertStringContainsString('sha256sum -c -', $script);
    }
}
