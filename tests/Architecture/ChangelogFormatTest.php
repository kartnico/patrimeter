<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Changelogs and release notes, since 4.7.0, in the form of the Carbure project (docs/developpement.md § 5): sections
 * always in the same order, then one short line for each change, « type(area): sentence », the same ones in both languages.
 */
final class ChangelogFormatTest extends TestCase
{
    /** Sections, in their order: French => English. */
    private const array SECTIONS = [
        '⚠️ Installation' => '⚠️ Installation',
        '🔒 Sécurité' => '🔒 Security',
        '✨ Nouveautés' => '✨ Features',
        '🐛 Corrections' => '🐛 Fixes',
        '📚 Documentation' => '📚 Documentation',
        '📦 Dépendances' => '📦 Dependencies',
        'Autres changements' => 'Other changes',
    ];

    private const string ENTRY = '/\A(feat|fix|security|perf|docs|build|ci|refactor|test|chore)\([\p{Ll}0-9-]+\): (?!\s).+(?<![.;])\z/u';

    /** A change is told in one sentence: its details are in the documentation. */
    private const int LONGEST = 230;

    public function testEveryVersionReadsTheSameWay(): void
    {
        $french = self::versions('CHANGELOG.md');
        $english = self::versions('CHANGELOG.en.md');
        self::assertSame(array_keys($french), array_keys($english));
        foreach ($french as $version => $sections) {
            self::assertSame(array_values(array_intersect(array_keys(self::SECTIONS), array_keys($sections))), array_keys($sections), "$version : rubriques connues, dans leur ordre");
            self::assertSame(array_map(static fn(string $title): string => self::SECTIONS[$title], array_keys($sections)), array_keys($english[$version]), $version);
            foreach (array_combine(array_keys($sections), array_values($english[$version])) as $title => $translated) {
                self::assertNotSame([], $sections[$title], "$version, $title : rubrique vide");
                self::assertSame(array_map(self::type(...), $sections[$title]), array_map(self::type(...), $translated), "$version, $title : les mêmes changements en anglais");
            }
        }
    }

    /** At the foot of both files, each version compared with the one before, on the repository that everyone can read. */
    public function testEveryVersionLinksToItsChangesOnThePublicRepository(): void
    {
        foreach (['CHANGELOG.md', 'CHANGELOG.en.md'] as $file) {
            $text = (string) file_get_contents(__DIR__ . "/../../$file");
            preg_match_all('/^## \[([\d.]+)\]/m', $text, $matches);
            foreach ($matches[1] as $i => $version) {
                if (version_compare($version, '4.7.0', '<')) {
                    break;
                }
                $link = sprintf('[%1$s]: https://github.com/kartzone-org/patrimeter/compare/v%2$s...v%1$s', $version, $matches[1][$i + 1] ?? '');
                self::assertStringContainsString("\n$link\n", $text, $file);
            }
        }
    }

    /** What the form refuses, on a changelog of the test. */
    public function testAnEntryIsOneShortLineWithItsTypeAndItsArea(): void
    {
        self::assertSame('feat', self::type('feat(budget): un encadré présente Carbure'));
        foreach (['Un encadré présente Carbure', 'feat: un encadré', 'feat(Budget): un encadré', 'feat(budget): un encadré.', 'nouveau(budget): un encadré'] as $refused) {
            self::assertDoesNotMatchRegularExpression(self::ENTRY, $refused);
        }
    }

    private static function type(string $entry): string
    {
        self::assertMatchesRegularExpression(self::ENTRY, $entry);
        self::assertLessThanOrEqual(self::LONGEST, mb_strlen($entry), $entry);

        return explode('(', $entry)[0];
    }

    /** @return array<string, array<string, list<string>>> entries by section, by version, from 4.7.0 on */
    private static function versions(string $file): array
    {
        $versions = [];
        foreach (array_slice(explode("\n## [", (string) file_get_contents(__DIR__ . "/../../$file")), 1) as $text) {
            $version = explode(']', $text)[0];
            if (version_compare($version, '4.7.0', '<')) {
                break;
            }
            $sections = [];
            $title = '';
            // An entry may go on on the next line, indented.
            foreach (explode("\n", (string) preg_replace('/\n {2,}/', ' ', $text)) as $line) {
                if (str_starts_with($line, '### ')) {
                    $title = substr($line, 4);
                    $sections[$title] = [];
                } elseif (str_starts_with($line, '- ')) {
                    $sections[$title][] = substr($line, 2);
                }
            }
            $versions[$version] = $sections;
        }

        return $versions;
    }
}
