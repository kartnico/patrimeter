<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/** Nothing is kept for nobody: each icon, each Twig function or filter and each template is used somewhere. */
final class UnusedTemplatePartsTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    public function testEveryIconIsShown(): void
    {
        $icons = self::read('src/Twig/Icons.php');
        self::assertGreaterThan(20, preg_match_all("/^ {8}'([\\w-]+)' => '/m", $icons, $names));
        $users = str_replace($icons, '', self::contents('src')) . self::contents('templates') . self::contents('assets/js');
        self::assertSame([], array_values(array_filter($names[1], static fn(string $name): bool => !str_contains($users, "'$name'"))));
    }

    public function testEveryTwigFunctionAndFilterIsCalled(): void
    {
        self::assertGreaterThan(20, preg_match_all("/(?:new Twig|AsTwig)(Function|Filter)\\('(\\w+)'/", self::contents('src'), $names, PREG_SET_ORDER));
        $templates = self::contents('templates');
        $unused = [];
        foreach ($names as [, $kind, $name]) {
            if (preg_match($kind === 'Function' ? "/\\b$name\\(/" : "/\\|\\s*$name\\b/", $templates) !== 1) {
                $unused[] = $name;
            }
        }
        self::assertSame([], $unused);
    }

    public function testEveryTemplateIsRendered(): void
    {
        $code = self::contents('src') . self::contents('templates') . self::contents('config');
        $unused = [];
        foreach (self::files('templates') as $file) {
            $name = substr($file, strlen(self::ROOT . '/templates/'));
            // The emails are named without their extension (AccountMailer), the error pages by Symfony.
            if (!str_contains($code, $name) && !str_starts_with($name, 'bundles/') && !str_contains($code, "'" . basename($name, '.txt.twig') . "'")) {
                $unused[] = $name;
            }
        }
        self::assertSame([], $unused);
    }

    private static function contents(string $directory): string
    {
        return implode("\n", array_map(static fn(string $file): string => (string) file_get_contents($file), self::files($directory)));
    }

    private static function read(string $file): string
    {
        return (string) file_get_contents(self::ROOT . '/' . $file);
    }

    /** @return list<string> */
    private static function files(string $directory): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/' . $directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $files[] = $file->getPathname();
        }

        return $files;
    }
}
