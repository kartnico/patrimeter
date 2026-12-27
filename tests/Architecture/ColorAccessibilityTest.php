<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Colour accessibility, checked on app.css in both themes (user documentation, Accessibility page), and for the texts
 * of the documentation's own site:
 * - WCAG 2.2 contrasts: 4.5:1 for text (1.4.3), 3:1 for field borders, focus and graphical elements (1.4.11);
 * - pyramid levels, budget groups (50/30/20 rule) and the reserves of the Simulation page, distinct two by two for
 *   normal vision and for the three colour blindnesses (simulation by Machado, Oliveira and Fernandes, 2009), gap
 *   measured in CIE76 ΔE.
 */
final class ColorAccessibilityTest extends TestCase
{
    private const string CSS = __DIR__ . '/../../assets/styles/app.css';

    /** Colours of the documentation's site: those of patrimeter.fr, over Zensical's own. */
    private const string DOCUMENTATION_CSS = __DIR__ . '/../../documentation/theme.css';

    private const array LEVELS = ['residence', 'precaution', 'fonds_euros', 'actions', 'immobilier', 'exotique'];

    /** Budget groups and remaining money (flow chart, 50/30/20 rule). */
    private const array GROUPS = ['needs', 'wants', 'savings', 'available'];

    /**
     * Reserves of the Simulation page (chart and strips of the scenarios): the colours of the budget flows, with the
     * months not covered (danger) and the months that draw on nothing (surface-2) beside them on the strips.
     */
    private const array SIMULATION = ['sim-precaution', 'sim-fonds-euros', 'sim-investments', 'danger', 'surface-2'];

    /** Minimal gap between two levels, for each simulated vision. */
    private const float MIN_DELTA_E = 12.0;

    /** Text on background: [text, background]. */
    private const array TEXT_PAIRS = [
        ['text', 'bg'], ['text', 'surface'], ['text', 'surface-2'],
        ['muted', 'bg'], ['muted', 'surface'], ['muted', 'surface-2'],
        // Stronger shade of the secondary text, wherever it may sit.
        ['muted-strong', 'bg'], ['muted-strong', 'surface'], ['muted-strong', 'surface-2'], ['muted-strong', 'primary-soft'],
        ['muted-strong', 'star-soft'],
        // primary, danger and carried on their soft background: also the status pills of the goals.
        ['primary', 'surface'], ['primary', 'primary-soft'], ['primary-text', 'primary'],
        // Sign-in buttons of the administration.
        ['admin-sign-in-text', 'admin-sign-in'],
        // Links under the pointer.
        ['primary-hover', 'bg'], ['primary-hover', 'surface'], ['primary-hover', 'surface-2'],
        ['danger', 'surface'], ['danger', 'danger-soft'],
        ['positive', 'surface'], ['negative', 'surface'],
        ['carried', 'surface'], ['carried', 'carried-soft'],
        // Recommendations: text of the findings on their tinted background, net worth change on the budget tiles.
        ['text', 'danger-soft'], ['text', 'carried-soft'], ['text', 'primary-soft'],
        ['positive', 'surface-2'], ['negative', 'surface-2'],
        // Stars of the challenges: on the cards, on their tinted background (total, icons).
        ['star', 'surface'], ['star', 'star-soft'], ['text', 'star-soft'],
        // Défis page: score of a star on a tile, the next star on its soft background, what is left under a medal.
        ['star', 'surface-2'], ['muted', 'star-soft'], ['muted', 'primary-soft'], ['grp-needs', 'surface'],
        // Pyramid of habits: floors to rebuild (hatched with the surface), upcoming floors (and testHabitFloors).
        ['rebuild', 'rebuild-soft'], ['rebuild', 'surface'], ['text', 'primary-soft'],
        ['muted-strong', 'surface-2'],
        // Family account: a member file to update, under the perimeter choice (page background).
        ['carried', 'bg'],
        // Admonitions in the colours of Material for MkDocs: the text keeps --text on their tint.
        ['text', 'adm-note-soft'], ['text', 'adm-success-soft'], ['text', 'adm-warning-soft'], ['text', 'adm-danger-soft'],
        ['muted', 'adm-note-soft'], ['muted', 'adm-warning-soft'],
        // Warnings outside the admonitions: goal to watch, stale family file, simulation chip.
        ['warning', 'surface'], ['warning', 'bg'], ['warning', 'surface-2'], ['warning', 'adm-warning-soft'],
    ];

    /** Components and graphical elements: [element, background]. */
    private const array GRAPHIC_PAIRS = [
        ['field-border', 'surface'], ['field-border', 'surface-2'], ['field-border', 'bg'],
        ['focus', 'surface'], ['focus', 'bg'],
        ['primary', 'surface-2'],
        // Emergency savings gauge and bars of the savings payments: bar on its track.
        ['danger', 'surface-2'], ['carried', 'surface-2'], ['warning', 'surface-2'], ['grp-savings', 'surface-2'],
        ['warning', 'adm-warning-soft'],
        // Stars drawn (icons, earned stars), on the cards and on the star total; the forgiven month of the year.
        ['star-fill', 'surface'], ['star-fill', 'star-soft'], ['star-fill', 'bg'],
        // Ring of the stars beside the next one, on its soft background: earned, to earn.
        ['grp-savings', 'primary-soft'], ['grp-wants', 'primary-soft'],
        // Medals and months entered (their tick in the colour of the surface), month due, flame of the streak.
        ['grp-savings', 'surface'], ['grp-needs', 'surface'], ['grp-available', 'surface'], ['grp-wants', 'surface'], ['grp-wants', 'surface-2'],
        // Pyramid of habits: the missed months of the year, the floors.
        ['rebuild', 'surface'], ['primary', 'surface'],
    ];

    /** Simulation matrices (severity 1), on linear RGB. */
    private const array VISIONS = [
        'vision normale' => [[1.0, 0.0, 0.0], [0.0, 1.0, 0.0], [0.0, 0.0, 1.0]],
        'protanopie' => [[0.152286, 1.052583, -0.204868], [0.114503, 0.786281, 0.099216], [-0.003882, -0.048116, 1.051998]],
        'deutéranopie' => [[0.367322, 0.860646, -0.227968], [0.280085, 0.672501, 0.047413], [-0.011820, 0.042940, 0.968881]],
        'tritanopie' => [[1.255528, -0.076749, -0.178779], [-0.078411, 0.930809, 0.147602], [0.004733, 0.691367, 0.303900]],
    ];

    /** @return iterable<string, array{array<string, string>}> */
    public static function themes(): iterable
    {
        $css = (string) file_get_contents(self::CSS);
        $light = self::variables(self::block($css, ':root {'));
        // Explicit dark theme; the block of the system theme must be identical.
        $darkExplicit = self::variables(self::block($css, ':root[data-theme="dark"] {'));
        $darkSystem = self::variables(self::block($css, ':root:not([data-theme="light"]) {'));
        self::assertSame($darkExplicit, $darkSystem, 'le jeu sombre est défini deux fois dans app.css : modifier les deux');
        // The dark theme gives the accent its dark shades; the primary colour keeps pointing to it.
        self::assertArrayNotHasKey('primary', $darkExplicit, 'le thème sombre redéfinit les --accent-*, pas --primary');

        yield 'thème clair' => [self::resolved($light)];
        yield 'thème sombre' => [self::resolved(array_merge($light, $darkExplicit))];
    }

    /** The browser's bar on a phone (meta theme-color) takes the light shade of the forest accent, the only one. */
    public function testThemeColorIsTheLightShadeOfTheAccent(): void
    {
        $light = self::variables(self::block((string) file_get_contents(self::CSS), ':root {'));
        $base = (string) file_get_contents(__DIR__ . '/../../templates/base.html.twig');
        self::assertStringContainsString(sprintf('<meta name="theme-color" content="%s">', $light['accent-forest'] ?? ''), $base);
        self::assertStringNotContainsString('data-accent', (string) file_get_contents(self::CSS), 'one accent, no choice');
        self::assertStringNotContainsString('data-density', (string) file_get_contents(self::CSS), 'one density, no choice');
    }

    /** @param array<string, string> $colors */
    #[DataProvider('themes')]
    public function testTextContrast(array $colors): void
    {
        foreach (self::TEXT_PAIRS as [$text, $background]) {
            self::assertGreaterThanOrEqual(4.5, self::contrast($colors[$text], $colors[$background]), "--$text sur --$background");
        }
        foreach (self::LEVELS as $level) {
            self::assertGreaterThanOrEqual(4.5, self::contrast($colors['lvl-text'], $colors["lvl-$level"]), "texte de la pyramide sur --lvl-$level");
        }
    }

    /** Texts, links and titles of the documentation, on the page and on a block of code, in both of its themes. */
    public function testTheTextsOfTheDocumentationStayReadable(): void
    {
        $css = (string) file_get_contents(self::DOCUMENTATION_CSS);
        foreach (['default', 'slate'] as $scheme) {
            $colors = self::variables(self::block($css, "[data-md-color-scheme=\"$scheme\"] {"));
            foreach (['default-fg-color', 'default-fg-color--light', 'primary-fg-color', 'accent-fg-color'] as $text) {
                foreach (['default-bg-color', 'code-bg-color'] as $background) {
                    self::assertGreaterThanOrEqual(4.5, self::contrast($colors["md-$text"] ?? '', $colors["md-$background"] ?? ''), "$scheme : $text sur $background");
                }
            }
        }
    }

    /** @param array<string, string> $colors */
    #[DataProvider('themes')]
    public function testGraphicContrast(array $colors): void
    {
        foreach (self::GRAPHIC_PAIRS as [$element, $background]) {
            self::assertGreaterThanOrEqual(3.0, self::contrast($colors[$element], $colors[$background]), "--$element sur --$background");
        }
        foreach (self::LEVELS as $level) {
            self::assertGreaterThanOrEqual(3.0, self::contrast($colors["lvl-$level"], $colors['surface']), "aire --lvl-$level du graphique sur --surface");
        }
        foreach (self::GROUPS as $group) {
            self::assertGreaterThanOrEqual(3.0, self::contrast($colors["grp-$group"], $colors['surface']), "flux --grp-$group du budget sur --surface");
        }
        foreach (array_slice(self::SIMULATION, 0, 3) as $reserve) {
            foreach (['surface', 'surface-2'] as $background) {
                self::assertGreaterThanOrEqual(3.0, self::contrast($colors[$reserve], $colors[$background]), "réserve --$reserve de la simulation sur --$background");
            }
        }
    }

    /**
     * Floors of the pyramid of habits, each in the colour of the level at the same height (app.css): the text stays
     * readable on a floor still faint (15 % of its colour) and on the part built of the floor under construction (a
     * quarter of the colour over it), and the ring of the floor's badge stands out on its panel.
     *
     * @param array<string, string> $colors
     */
    #[DataProvider('themes')]
    public function testHabitFloors(array $colors): void
    {
        foreach (array_slice(self::LEVELS, 0, 5) as $level) {
            $faint = self::blend($colors["lvl-$level"], $colors['surface-2'], 0.15);
            foreach ([['muted-strong', $faint], ['text', $faint], ['text', self::blend($colors["lvl-$level"], $faint, 0.25)]] as [$text, $background]) {
                self::assertGreaterThanOrEqual(4.5, self::contrast($colors[$text], $background), "--$text sur l'étage --lvl-$level");
            }
            self::assertGreaterThanOrEqual(3.0, self::contrast($colors["lvl-$level"], $colors['surface-2']), "anneau --lvl-$level sur --surface-2");
        }
    }

    /** @param array<string, string> $colors */
    #[DataProvider('themes')]
    public function testLevelsStayDistinctForColourBlindPeople(array $colors): void
    {
        self::assertDistinct($colors, 'lvl', self::LEVELS);
    }

    /** @param array<string, string> $colors */
    #[DataProvider('themes')]
    public function testBudgetGroupsStayDistinctForColourBlindPeople(array $colors): void
    {
        self::assertDistinct($colors, 'grp', self::GROUPS);
    }

    /**
     * The three reserves of the simulation, told apart whatever the vision (colours of the budget flows), and from the
     * months not covered and the months without a draw.
     *
     * @param array<string, string> $colors
     */
    #[DataProvider('themes')]
    public function testSimulationReservesStayDistinctForColourBlindPeople(array $colors): void
    {
        self::assertDistinct($colors, '', self::SIMULATION);
    }

    /**
     * @param array<string, string> $colors
     * @param list<string>          $names
     */
    private static function assertDistinct(array $colors, string $prefix, array $names): void
    {
        foreach (self::VISIONS as $vision => $matrix) {
            foreach ($names as $i => $a) {
                foreach (array_slice($names, $i + 1) as $b) {
                    $delta = self::deltaE(self::simulate($colors[ltrim("$prefix-$a", '-')], $matrix), self::simulate($colors[ltrim("$prefix-$b", '-')], $matrix));
                    self::assertGreaterThanOrEqual(self::MIN_DELTA_E, $delta, "$a et $b trop proches ($vision)");
                }
            }
        }
    }

    private static function block(string $css, string $selector): string
    {
        $start = strpos($css, $selector);
        self::assertNotFalse($start, "bloc $selector absent de app.css");
        $open = $start + strlen($selector);
        $end = strpos($css, '}', $open);
        self::assertNotFalse($end);

        return substr($css, $open, $end - $open);
    }

    /** @return array<string, string> colours of a block: a hexadecimal value, or a reference var(--name) */
    private static function variables(string $block): array
    {
        preg_match_all('/--([a-z0-9_-]+):\s*(#[0-9a-f]{6}|var\(--[a-z0-9_-]+\))\s*;/i', $block, $matches, PREG_SET_ORDER);
        $variables = [];
        foreach ($matches as $match) {
            $variables[$match[1]] = strtolower($match[2]);
        }

        return $variables;
    }

    /**
     * Colours with each reference var(--name) replaced by the value it points to, as the browser computes them.
     *
     * @param array<string, string> $variables
     *
     * @return array<string, string>
     */
    private static function resolved(array $variables): array
    {
        foreach ($variables as $name => $value) {
            for ($depth = 0; preg_match('/\Avar\(--([a-z0-9_-]+)\)\z/', $value, $reference) === 1; ++$depth) {
                self::assertLessThan(5, $depth, "--$name : références en boucle");
                self::assertArrayHasKey($reference[1], $variables, "--$name renvoie à --{$reference[1]}, absente");
                $value = $variables[$reference[1]];
            }
            $variables[$name] = $value;
        }

        return $variables;
    }

    /** @return array{float, float, float} */
    private static function linear(string $hex): array
    {
        $channel = static function (int $offset) use ($hex): float {
            $c = hexdec(substr($hex, $offset, 2)) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return [$channel(1), $channel(3), $channel(5)];
    }

    /** @param array{float, float, float} $rgb */
    private static function luminance(array $rgb): float
    {
        return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
    }

    /** Colour $top laid with the opacity $ratio over $bottom, as the browser composes them (in sRGB). */
    private static function blend(string $top, string $bottom, float $ratio): string
    {
        $mix = '#';
        foreach ([1, 3, 5] as $offset) {
            $mix .= sprintf('%02x', (int) round(hexdec(substr($top, $offset, 2)) * $ratio + hexdec(substr($bottom, $offset, 2)) * (1 - $ratio)));
        }

        return $mix;
    }

    private static function contrast(string $a, string $b): float
    {
        $la = self::luminance(self::linear($a));
        $lb = self::luminance(self::linear($b));

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * @param list<list<float>> $matrix
     *
     * @return array{float, float, float}
     */
    private static function simulate(string $hex, array $matrix): array
    {
        $rgb = self::linear($hex);
        $out = [];
        foreach ($matrix as $row) {
            $out[] = max(0.0, min(1.0, $row[0] * $rgb[0] + $row[1] * $rgb[1] + $row[2] * $rgb[2]));
        }

        return [$out[0], $out[1], $out[2]];
    }

    /**
     * CIE76 gap between two colours in linear RGB (D65 white).
     *
     * @param array{float, float, float} $a
     * @param array{float, float, float} $b
     */
    private static function deltaE(array $a, array $b): float
    {
        $la = self::lab($a);
        $lb = self::lab($b);

        return sqrt(($la[0] - $lb[0]) ** 2 + ($la[1] - $lb[1]) ** 2 + ($la[2] - $lb[2]) ** 2);
    }

    /**
     * @param array{float, float, float} $rgb
     *
     * @return array{float, float, float}
     */
    private static function lab(array $rgb): array
    {
        $f = static fn(float $t): float => $t > 0.008856 ? $t ** (1 / 3) : 7.787 * $t + 16 / 116;
        $x = $f((0.4124 * $rgb[0] + 0.3576 * $rgb[1] + 0.1805 * $rgb[2]) / 0.95047);
        $y = $f(0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2]);
        $z = $f((0.0193 * $rgb[0] + 0.1192 * $rgb[1] + 0.9505 * $rgb[2]) / 1.08883);

        return [116 * $y - 16, 500 * ($x - $y), 200 * ($y - $z)];
    }
}
