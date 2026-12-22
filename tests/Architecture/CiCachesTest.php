<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * GitLab caches of .gitlab-ci.yml. A key holds a single archive, which the last job to finish replaces with its own
 * folders. Composer and Playwright download only what a new version lacks and delete what is no longer used: their
 * caches keep one key across the updates of the lock files.
 */
final class CiCachesTest extends TestCase
{
    /**
     * Two jobs that cache different folders under one key replace each other's files. In 4.2.1, "npm" and the
     * Playwright jobs both used package-lock.json as their key, so the browsers were downloaded again.
     */
    public function testJobsSharingAKeyCacheTheSameFolders(): void
    {
        $folders = [];
        foreach (self::caches() as $job => $caches) {
            foreach ($caches as $index => $cache) {
                $paths = self::strings($cache['paths'] ?? null);
                sort($paths);
                $folders[self::key($cache, $index)][$job] = implode(' ', $paths);
            }
        }
        self::assertNotEmpty($folders);
        foreach ($folders as $key => $jobs) {
            self::assertCount(1, array_unique($jobs), "cache $key: " . json_encode($jobs));
        }
    }

    /**
     * Keyed on a lock file, these caches would start empty at each update, once per runner slot. Every job that uses
     * them reads the same key, including the image build (container-image) and the installation check (deployment).
     */
    public function testTheDownloadCachesKeepOneKeyAcrossUpdates(): void
    {
        foreach (['.cache/composer' => 'composer', '.cache/ms-playwright' => 'playwright'] as $folder => $key) {
            $keys = [];
            foreach (self::caches() as $job => $caches) {
                foreach ($caches as $index => $cache) {
                    if (in_array($folder, self::strings($cache['paths'] ?? null), true)) {
                        $keys[$job] = self::key($cache, $index);
                    }
                }
            }
            self::assertGreaterThan(1, count($keys), "$folder: shared by several jobs");
            self::assertSame(array_fill_keys(array_keys($keys), $key), $keys, $folder);
        }
    }

    /**
     * Caches of each job, inherited through "extends" when it has none.
     *
     * @return array<string, list<array<mixed>>>
     */
    private static function caches(): array
    {
        $ci = Yaml::parseFile(__DIR__ . '/../../.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($ci);
        $caches = [];
        foreach ($ci as $name => $job) {
            if (!is_string($name) || str_starts_with($name, '.') || !is_array($job)
                || in_array($name, ['workflow', 'include', 'stages', 'variables', 'default'], true)) {
                continue;
            }
            $cache = self::cache($ci, $job);
            if ($cache === null) {
                continue;
            }
            $list = isset($cache['key']) || isset($cache['paths']) ? [$cache] : array_values($cache);
            $caches[$name] = array_map(static function (mixed $entry) use ($name): array {
                self::assertIsArray($entry, $name);

                return $entry;
            }, $list);
        }

        return $caches;
    }

    /**
     * @param array<mixed> $ci
     * @param array<mixed> $job
     *
     * @return array<mixed>|null
     */
    private static function cache(array $ci, array $job): ?array
    {
        if (array_key_exists('cache', $job)) {
            return is_array($job['cache']) ? $job['cache'] : null;
        }
        $extends = $job['extends'] ?? [];
        foreach (array_reverse(is_array($extends) ? $extends : [$extends]) as $parent) {
            $definition = is_string($parent) ? ($ci[$parent] ?? null) : null;
            $cache = is_array($definition) ? self::cache($ci, $definition) : null;
            if ($cache !== null) {
                return $cache;
            }
        }

        return null;
    }

    /**
     * Name of the archive on the runner, without the "-protected" suffix: a key written as text is used as is; a key
     * computed from files is prefixed by the position of the cache in its job ("0_", "1_"…).
     *
     * @param array<mixed> $cache
     */
    private static function key(array $cache, int $index): string
    {
        $key = $cache['key'] ?? 'default';
        if (is_string($key)) {
            return $key;
        }
        self::assertIsArray($key);
        $prefix = $key['prefix'] ?? null;

        return $index . '_' . (is_string($prefix) ? "$prefix-" : '') . implode(',', self::strings($key['files'] ?? null));
    }

    /** @return list<string> */
    private static function strings(mixed $values): array
    {
        self::assertIsArray($values);
        $strings = [];
        foreach ($values as $value) {
            self::assertIsString($value);
            $strings[] = $value;
        }

        return $strings;
    }
}
