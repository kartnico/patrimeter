<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;

/** Each day, the latest published version is built again with the packages of the day, checked, then published again. */
final class ContainerImageJobTest extends TestCase
{
    /**
     * The "container-image" job rebuilds that version from its own code, with main's CI configuration: it must find its
     * Dockerfile wherever it is (regression of 2026-11-16: the pipeline checked out v2.14.0, whose Dockerfile is at the
     * root, and looked for docker/Dockerfile).
     */
    public function testTheRebuildUsesTheDockerfileOfTheCheckedOutVersion(): void
    {
        $script = implode("\n", $this->script());

        $checkout = $this->position($script, 'git -c advice.detachedHead=false checkout');
        $fallback = $this->position($script, '[ -f "$dockerfile" ] || dockerfile=Dockerfile');
        $build = $this->position($script, '--file "$context/tree/$dockerfile"');
        self::assertGreaterThan($checkout, $fallback, 'the Dockerfile is looked for after the checkout');
        self::assertGreaterThan($fallback, $build, 'the build uses the Dockerfile found');
        self::assertFileExists(__DIR__ . '/../../docker/Dockerfile', 'the current versions keep it in docker/');
    }

    /** Regression of 2026-12-25: a mirror unreachable for a minute left the image of the day unpublished. */
    public function testAPassingNetworkCutDoesNotPreventThePublication(): void
    {
        self::assertSame(['max' => 2, 'when' => 'script_failure'], $this->job('container-publish')['retry'] ?? null);
    }

    /** What only serves development leaves neither with the image nor with the archive: among it, the skills of Claude Code. */
    public function testTheToolsOfTheDevelopersStayInTheRepository(): void
    {
        $image = (array) file(__DIR__ . '/../../.dockerignore', FILE_IGNORE_NEW_LINES);
        $archive = (string) file_get_contents(__DIR__ . '/../../ci/build-release.sh');
        foreach (['.claude', '.githooks', 'documentation', 'tests'] as $folder) {
            self::assertDirectoryExists(__DIR__ . "/../../$folder");
            self::assertContains($folder, $image, 'image');
            self::assertStringContainsString("':(exclude)$folder'", $archive, 'archive');
        }
    }

    /** @return array<mixed> definition of a job, as written in .gitlab-ci.yml */
    private function job(string $name): array
    {
        $ci = Yaml::parseFile(__DIR__ . '/../../.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($ci);
        self::assertIsArray($ci[$name] ?? null);

        return $ci[$name];
    }

    /** @return list<string> commands of the job "container-image" */
    private function script(): array
    {
        $script = [];
        foreach ((array) ($this->job('container-image')['script'] ?? []) as $command) {
            if (is_string($command)) {
                $script[] = $command;
            } elseif (!$command instanceof TaggedValue) {
                self::fail('unexpected command in the container-image job');
            }
        }

        return $script;
    }

    private function position(string $script, string $needle): int
    {
        $position = strpos($script, $needle);
        self::assertNotFalse($position, "container-image runs $needle");

        return $position;
    }
}
