<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use Patrimeter\Twig\VersionExtension;
use PHPUnit\Framework\TestCase;

/** Public container image (docs/ci.md): beside the public code on GitHub, under one address that compose.yaml knows. */
final class PublicImageTest extends TestCase
{
    public function testTheInstallationKnowsTheAddressOfTheImage(): void
    {
        $image = str_replace('https://github.com/', 'ghcr.io/', VersionExtension::PROJECT_URL);

        self::assertSame(2, substr_count(self::file('docker/compose.yaml'), 'image: ${PATRIMETER_IMAGE:-' . $image . ':latest}'));
        foreach (['README.md', 'README.en.md', 'docs/docker.md', 'docs/docker.en.md', 'docs/ci.md'] as $page) {
            self::assertStringContainsString($image, self::file($page), $page);
        }
    }

    public function testNoPageOfTheInstallationNamesAnotherRegistry(): void
    {
        foreach (['README', 'docs/docker', 'docs/synology', 'docs/mise-a-jour', 'docs/technologies'] as $page) {
            foreach (['.md', '.en.md'] as $language) {
                self::assertDoesNotMatchRegularExpression('~docker\.io|hub\.docker\.com|Docker Hub~i', self::file($page . $language), $page . $language);
            }
        }
    }

    private static function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }
}
