<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Manifest of the installed application (assets/pwa): what Chromium requires to install a site, and icons whose name
 * follows their content, as the browsers keep the files of /assets/ for a year. Icons drawn by tools/app-icons.mjs.
 */
final class WebManifestTest extends TestCase
{
    private const string FOLDER = __DIR__ . '/../../assets/pwa/';

    public function testTheManifestOpensTheWholeSiteInItsOwnWindow(): void
    {
        $manifest = self::manifest();

        self::assertSame(['/', '/', '/'], [$manifest['id'], $manifest['start_url'], $manifest['scope']]);
        self::assertSame('standalone', $manifest['display']);
        self::assertSame('Patrimeter', $manifest['name']);
    }

    public function testEachIconHasTheSizeAnnouncedAndTheHashOfItsContent(): void
    {
        $icons = self::manifest()['icons'];
        self::assertIsArray($icons);

        $found = [];
        foreach ($icons as $icon) {
            self::assertIsArray($icon);
            self::assertIsString($icon['src']);
            $path = self::FOLDER . $icon['src'];
            $size = getimagesize($path);
            self::assertIsArray($size, $icon['src']);
            self::assertSame($icon['sizes'], "$size[0]x$size[1]", $icon['src']);
            self::assertStringContainsString('-' . substr((string) hash_file('sha256', $path), 0, 12) . '.digested.', $icon['src']);
            $found[] = [$icon['purpose'], $icon['sizes']];
        }
        self::assertSame([['any', '192x192'], ['any', '512x512'], ['maskable', '512x512']], $found);
    }

    /** iOS fills the transparent parts of its icon in black. */
    public function testTheIconOfIosHasNoTransparency(): void
    {
        $size = getimagesize(self::FOLDER . 'apple-touch-icon.png');
        self::assertIsArray($size);
        self::assertSame([180, 180], [$size[0], $size[1]]);
        // Colour type of a PNG, 26th byte: 2 is RGB, without the alpha channel.
        self::assertSame(2, ord((string) file_get_contents(self::FOLDER . 'apple-touch-icon.png', offset: 25, length: 1)));
    }

    /** @return array<mixed> */
    private static function manifest(): array
    {
        $manifest = json_decode((string) file_get_contents(self::FOLDER . 'manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);

        return $manifest;
    }
}
