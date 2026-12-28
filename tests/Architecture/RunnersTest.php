<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The jobs share several runners (docs/ci.md): each one takes any job, except those that need the large runner, which go
 * without a tag, and checks its own disk before the clone.
 */
final class RunnersTest extends TestCase
{
    /** Several processes at once (browser, application, scanner, Java and Node.js, mutation tests), load measures, images built or read whole. */
    private const array LARGE_RUNNER = [
        'ci-php-image', 'ci-e2e-image', 'infection', 'sonarqube', 'playwright', 'captures', 'deployment', 'k6',
        'zap', 'nuclei', 'container-image', 'container-smoke', 'trivy-image',
    ];

    public function testEveryJobRunsOnAnyRunnerAndChecksItsDisk(): void
    {
        $ci = self::pipeline();
        $default = $ci['default'] ?? null;
        self::assertIsArray($default);
        self::assertSame(['docker_executor'], $default['tags'] ?? null);
        self::assertStringContainsString('RUNNER_MIN_FREE_GB', json_encode($default['hooks'] ?? null, JSON_THROW_ON_ERROR));
        $large = [];
        foreach ($ci as $name => $job) {
            if (is_array($job) && $name !== 'default') {
                if (array_key_exists('tags', $job)) {
                    self::assertSame([], $job['tags'], "$name: any runner, or the large one");
                    $large[] = $name;
                }
                self::assertArrayNotHasKey('hooks', $job, "$name keeps the check of the disk");
                self::assertArrayNotHasKey('inherit', $job, "$name keeps the defaults");
            }
        }
        self::assertEqualsCanonicalizing(self::LARGE_RUNNER, $large);
    }

    /** A job in the CI image waits for the job that builds it, directly or through the jobs it needs. */
    public function testTheJobsInTheCiImageWaitForIt(): void
    {
        $ci = self::pipeline();
        $checked = 0;
        foreach ($ci as $name => $job) {
            if (is_string($name) && is_array($job) && in_array('.php', (array) ($job['extends'] ?? []), true)) {
                ++$checked;
                self::assertTrue(self::waitsForTheImage($ci, $name), $name);
            }
        }
        self::assertGreaterThan(5, $checked);
    }

    /** @param array<mixed> $ci */
    private static function waitsForTheImage(array $ci, string $name): bool
    {
        if ($name === 'ci-php-image') {
            return true;
        }
        $job = $ci[$name] ?? null;
        self::assertIsArray($job, $name);
        // Without "needs", a job waits for the stages before its own; those of .php need "composer".
        if (!is_array($job['needs'] ?? null)) {
            return true;
        }
        foreach ($job['needs'] as $need) {
            $needed = is_array($need) ? $need['job'] ?? null : $need;
            if (is_string($needed) && self::waitsForTheImage($ci, $needed)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<mixed> */
    private static function pipeline(): array
    {
        $ci = Yaml::parseFile(__DIR__ . '/../../.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($ci);

        return $ci;
    }
}
