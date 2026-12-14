<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The security gate runs "when: always", so as to report even after a failure. With needs, GitLab starts such a job as
 * soon as one of them is skipped: a failed container-image skipped trivy-image, and the gate ran while ZAP and Nuclei
 * were still scanning, then blocked for their missing reports (pipelines 1187 and 1194, 3.9.1). Ordered by stage, it
 * waits for every job of the previous stages.
 */
final class SecurityGatePipelineTest extends TestCase
{
    /** Jobs whose reports the gate reads. */
    private const array REPORTS = ['npm-audit', 'semgrep', 'trivy', 'zap', 'nuclei', 'semgrep-sast', 'secret_detection', 'trivy-image', 'dependency-audit'];

    public function testTheGateWaitsForThePreviousStagesInsteadOfItsNeeds(): void
    {
        $gate = self::job('security-gate');

        self::assertArrayHasKey('needs', $gate, 'needs: null removes the needs inherited from .php');
        self::assertNull($gate['needs'], 'no needs: one skipped need would start the gate before the scanners end');
        $stages = self::stages();
        $gateStage = array_search($gate['stage'] ?? null, $stages, true);
        self::assertIsInt($gateStage);
        foreach (['security', 'performance'] as $stage) {
            self::assertGreaterThan(array_search($stage, $stages, true), $gateStage, "the gate comes after the $stage stage");
        }
    }

    public function testTheGateDownloadsOnlyTheReportsOfEarlierJobs(): void
    {
        $gate = self::job('security-gate');
        $stages = self::stages();

        self::assertSame(self::REPORTS, $gate['dependencies'] ?? null);
        foreach (self::REPORTS as $name) {
            $job = self::job($name);
            self::assertLessThan(
                array_search($gate['stage'], $stages, true),
                array_search($job['stage'] ?? null, $stages, true),
                "$name runs in an earlier stage than the gate",
            );
        }
    }

    /** @return list<string> */
    private static function stages(): array
    {
        $stages = self::pipeline()['stages'] ?? null;
        self::assertIsArray($stages);

        return array_values(array_filter($stages, is_string(...)));
    }

    /** @return array<mixed> */
    private static function job(string $name): array
    {
        $job = self::pipeline()[$name] ?? null;
        self::assertIsArray($job, $name);

        return $job;
    }

    /** @return array<mixed> */
    private static function pipeline(): array
    {
        $ci = Yaml::parseFile(__DIR__ . '/../../.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($ci);

        return $ci;
    }
}
