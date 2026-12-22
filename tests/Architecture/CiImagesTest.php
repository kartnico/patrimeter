<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use Patrimeter\Tests\Support\CiPipeline;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * CI images, ci/php/Dockerfile for the PHP jobs and ci/e2e/Dockerfile for the Playwright jobs: each tag is the start of
 * the SHA-256 of what builds the image, so that a change of the Dockerfile, of the installation scripts or of the base
 * image always gives a new image (built by the first pipeline that needs it), never an old image under the same name.
 */
final class CiImagesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../';

    /** Build job => [image, variable of its tag, files that build it, variables given to the build]. */
    private const array IMAGES = [
        'ci-php-image' => ['ci-php', 'CI_PHP_IMAGE', ['ci/php/Dockerfile', 'ci/install-php.sh', 'ci/install-composer.sh', 'ci/debsuryorg-archive-keyring.gpg'], ['DEBIAN_IMAGE']],
        'ci-e2e-image' => ['ci-e2e', 'CI_E2E_IMAGE', ['ci/e2e/Dockerfile', 'ci/install-php.sh', 'ci/debsuryorg-archive-keyring.gpg'], ['NODE_IMAGE', 'PHP_VERSION']],
    ];

    /** The tag, the Dockerfile and the build arguments of each job: those that ci/renovate-post-upgrade.sh hashes. */
    public function testEachTagFollowsWhatBuildsItsImage(): void
    {
        $ci = self::ci();
        $variables = $ci['variables'] ?? null;
        self::assertIsArray($variables);
        foreach (self::IMAGES as $job => [$image, $tagVariable, $files, $arguments]) {
            $content = implode('', array_map(static fn(string $file): string => (string) file_get_contents(self::ROOT . $file), $files));
            foreach ($arguments as $argument) {
                $value = $variables[$argument] ?? null;
                self::assertIsString($value, $argument);
                $content .= $value;
            }
            $tag = substr(hash('sha256', $content), 0, 12);
            self::assertSame("\$CI_REGISTRY_IMAGE/$image:$tag", $variables[$tagVariable] ?? null, "$tagVariable to update: sh ci/renovate-post-upgrade.sh");

            $definition = $ci[$job] ?? null;
            self::assertIsArray($definition);
            self::assertSame('.ci-image', $definition['extends'] ?? null, $job);
            self::assertSame([
                'TARGET_IMAGE' => '$' . $tagVariable,
                'DOCKERFILE' => $files[0],
                'BUILD_ARGS' => implode(' ', array_map(static fn(string $name): string => "--build-arg $name=\$$name", $arguments)),
            ], $definition['variables'] ?? null, $job);
        }
    }

    /**
     * Regression (4.2.1): OpenSSF Scorecard reads the base image in the Dockerfile, and a build argument without a
     * default is not pinned. The default is the image the job gives, which Renovate updates in both files (the default
     * of 4.2.0 had gone stale: Renovate did not read ci/php/Dockerfile).
     */
    public function testEachDockerfileShowsTheBaseImageItsJobGives(): void
    {
        $variables = self::ci()['variables'] ?? null;
        self::assertIsArray($variables);
        [$filePatterns, $imagePattern] = self::renovateImageManager();
        foreach (self::IMAGES as [, , $files, $arguments]) {
            [$dockerfile, $base] = [$files[0], $arguments[0]];
            $image = $variables[$base] ?? null;
            self::assertIsString($image);
            self::assertMatchesRegularExpression('/@sha256:[0-9a-f]{64}$/', $image, $base);
            $content = (string) file_get_contents(self::ROOT . $dockerfile);
            self::assertStringContainsString("\nARG $base=$image\nFROM \${" . $base . "}\n", $content, "$dockerfile: default of $base");
            $read = array_filter($filePatterns, static fn(string $pattern): bool => preg_match("#$pattern#", $dockerfile) === 1);
            self::assertNotEmpty($read, "$dockerfile: read by Renovate");
            self::assertMatchesRegularExpression("#$imagePattern#", "ARG $base=$image", "$dockerfile: updated by Renovate");
        }
    }

    public function testThePhpJobsUseTheirImageOnceBuilt(): void
    {
        $ci = self::ci();
        $template = $ci['.php'] ?? null;
        self::assertIsArray($template);
        self::assertSame('$CI_PHP_IMAGE', $template['image'] ?? null);
        $build = $ci['.ci-image'] ?? null;
        self::assertIsArray($build);
        self::assertSame('prepare', $build['stage'] ?? null);
        $php = $ci['ci-php-image'] ?? null;
        self::assertIsArray($php);
        self::assertArrayNotHasKey('rules', $php, 'in every pipeline: the PHP jobs need it');
        foreach (['composer', 'php-lint'] as $job) {
            $definition = $ci[$job] ?? null;
            self::assertIsArray($definition);
            self::assertSame(['ci-php-image'], $definition['needs'] ?? null, $job);
        }
    }

    /** The image of the Playwright jobs is built in every pipeline that runs one of them, and in no other. */
    public function testThePlaywrightJobsUseTheirImageInEachOfTheirPipelines(): void
    {
        $ci = self::ci();
        $template = $ci['.e2e'] ?? null;
        self::assertIsArray($template);
        self::assertSame('$CI_E2E_IMAGE', $template['image'] ?? null);
        self::assertContains('ci-e2e-image', (array) ($template['needs'] ?? []));
        foreach (['playwright', 'captures'] as $job) {
            self::assertSame('.e2e', is_array($ci[$job] ?? null) ? $ci[$job]['extends'] ?? null : null, $job);
        }

        $settings = ['PUBLIC_RELEASE_ENABLED' => '1', 'CI_COMMIT_REF_PROTECTED' => 'true'];
        $pipelines = [
            'branch' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_BRANCH' => 'feat/x'],
            'full branch' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_BRANCH' => 'feat/x', 'FULL_PIPELINE' => '1'],
            'merge request' => ['CI_PIPELINE_SOURCE' => 'merge_request_event'],
            'main' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_BRANCH' => 'main'],
            'stable' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_BRANCH' => 'stable'],
            'public tag' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_TAG' => 'v9.9.9'] + $settings,
            'private tag' => ['CI_PIPELINE_SOURCE' => 'push', 'CI_COMMIT_TAG' => 'v9.9.9'],
            'security' => ['CI_PIPELINE_SOURCE' => 'schedule', 'CI_COMMIT_BRANCH' => 'main', 'SECURITY_SCAN' => '1'],
            'Renovate' => ['CI_PIPELINE_SOURCE' => 'schedule', 'CI_COMMIT_BRANCH' => 'main', 'RENOVATE' => '1'],
        ];
        foreach ($pipelines as $name => $variables) {
            $running = CiPipeline::runningJobs($variables);
            $used = array_intersect(['playwright', 'captures'], $running) !== [];
            self::assertSame($used, in_array('ci-e2e-image', $running, true), $name);
        }
    }

    /**
     * Regression (pipeline 834): PHP 8.5 has no php8.5-opcache package (OPcache is part of PHP from 8.5 on), so asking
     * for it made apt fail and the image was never built. As in docker/Dockerfile, it is asked for 8.3 and 8.4 only.
     */
    public function testOpcacheIsAPackageUpToPhp84Only(): void
    {
        $php = (string) file_get_contents(self::ROOT . 'ci/php/Dockerfile');
        self::assertStringContainsString('for version in 8.3 8.4 8.5', $php);
        self::assertStringContainsString('case "$version" in 8.3|8.4) echo "php$version-opcache"', $php);
        self::assertStringNotContainsString('"php$version-opcache" unzip', $php, 'never asked for every version');
        $e2e = (string) file_get_contents(self::ROOT . 'ci/e2e/Dockerfile');
        self::assertStringContainsString('case "$PHP_VERSION" in 8.3|8.4) echo "php$PHP_VERSION-opcache"', $e2e);
    }

    /**
     * Regression (pipeline 840): "buildah manifest inspect" fails on a single image, so the image was rebuilt in every
     * pipeline although its tag was in the registry. The check adds the remote image to a local manifest list.
     */
    public function testAnImageIsBuiltOnlyWhenItsTagIsMissing(): void
    {
        $job = self::ci()['.ci-image'] ?? null;
        self::assertIsArray($job);
        $script = $job['script'] ?? null;
        self::assertIsList($script);
        $text = implode("\n", array_map(static fn(mixed $line): string => is_string($line) ? $line : '', $script));
        self::assertStringContainsString('buildah manifest add ci-image-check "docker://$TARGET_IMAGE"', $text);
        self::assertStringNotContainsString('manifest inspect', $text);
        self::assertLessThan(strpos($text, 'buildah --storage-driver vfs build'), strpos($text, 'exit 0'), 'the build is skipped');
    }

    /**
     * Regression (probe pipelines 1804 and 1806): with the storage driver from STORAGE_DRIVER alone, Buildah 1.46 mounts
     * the build context with the fuse-overlayfs of its storage.conf, which fails on the runner (no privileged mode).
     */
    public function testEveryBuildGivesItsStorageDriverOnTheCommandLine(): void
    {
        $script = '';
        foreach (self::ci() as $job) {
            foreach (['before_script', 'script'] as $key) {
                $commands = is_array($job) ? $job[$key] ?? null : null;
                if (!is_array($commands)) {
                    continue;
                }
                $lines = new \RecursiveIteratorIterator(new \RecursiveArrayIterator($commands, \RecursiveArrayIterator::CHILD_ARRAYS_ONLY));
                foreach ($lines as $line) {
                    $script .= (is_string($line) ? $line : '') . "\n";
                }
            }
        }

        self::assertSame(2, substr_count($script, 'buildah --storage-driver vfs build '), '.ci-image and container-image');
        self::assertDoesNotMatchRegularExpression('/\bbuildah build\b/', $script);
    }

    /**
     * File patterns and match string of the Renovate manager of the images pinned by tag and digest.
     *
     * @return array{list<string>, string}
     */
    private static function renovateImageManager(): array
    {
        $config = json_decode((string) file_get_contents(self::ROOT . 'renovate.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($config);
        $managers = $config['customManagers'] ?? null;
        self::assertIsArray($managers);
        foreach ($managers as $manager) {
            $strings = is_array($manager) ? $manager['matchStrings'] ?? null : null;
            $patterns = is_array($manager) ? $manager['managerFilePatterns'] ?? null : null;
            if (is_array($strings) && is_array($patterns) && is_string($strings[0] ?? null) && str_contains($strings[0], '_IMAGE[:=]')) {
                // "/…/" in renovate.json: the regular expression between the slashes.
                return [array_values(array_map(static fn(mixed $pattern): string => is_string($pattern) ? substr($pattern, 1, -1) : '', $patterns)), $strings[0]];
            }
        }
        self::fail('no Renovate manager for the images pinned by tag and digest');
    }

    /** @return array<mixed> */
    private static function ci(): array
    {
        $ci = Yaml::parseFile(self::ROOT . '.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($ci);

        return $ci;
    }
}
