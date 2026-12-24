<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig;

use Patrimeter\Twig\StarRingSvg;
use PHPUnit\Framework\TestCase;

/** Ring of all the stars in SVG: the arc of the stars earned, then the one of the next star, never one over the other. */
final class StarRingSvgTest extends TestCase
{
    private const float TURN = 2.0 * M_PI * 42.0;
    /** Two round ends and the gap between them. */
    private const float APART = 11.0;

    public function testTheArcsGrowWithTheStarsAndNeverOverlap(): void
    {
        $before = 0.0;
        for ($stars = 1; $stars < 28; ++$stars) {
            foreach ([1, 2, 3] as $next) {
                [$earned, $aimed] = self::arcs(StarRingSvg::render($stars, $next, 28));
                self::assertSame(['star-ring-earned', 'star-ring-next'], [$earned['class'], $aimed['class']], "$stars stars");
                self::assertEqualsWithDelta($earned['start'] + $earned['length'] + self::APART, $aimed['start'], 0.21, "$stars stars, $next more: a gap between them");
                self::assertLessThanOrEqual(self::TURN - self::APART + 0.21, $aimed['start'] + $aimed['length'], "$stars stars, $next more: a gap before the top");
                self::assertGreaterThanOrEqual(7.0, $aimed['length'], 'always seen');
            }
            [$earned] = self::arcs(StarRingSvg::render($stars, 1, 28));
            self::assertGreaterThanOrEqual($before, $earned['length']);
            $before = $earned['length'];
        }
    }

    public function testTheFirstStarStartsTheRingAndTheLastOneClosesIt(): void
    {
        self::assertSame([['class' => 'star-ring-next', 'start' => 0.0, 'length' => 7.0]], self::arcs(StarRingSvg::render(0, 1, 28)));
        self::assertSame([], self::arcs(StarRingSvg::render(28, 0, 28)), 'a whole circle, no arc');
        self::assertStringContainsString('<circle class="star-ring-earned" cx="50" cy="50" r="42"/>', StarRingSvg::render(28, 0, 28));
        // A star that takes longer (nothing to earn right away) is still the one aimed at.
        self::assertCount(2, self::arcs(StarRingSvg::render(12, 0, 28)));
    }

    public function testItIsDecorativeAndWithoutInlineStyle(): void
    {
        $svg = StarRingSvg::render(19, 1, 28);

        self::assertStringContainsString('aria-hidden="true"', $svg, 'the sentence beside it gives the numbers');
        self::assertStringNotContainsString('style=', $svg);
    }

    /** @return list<array{class: string, start: float, length: float}> */
    private static function arcs(string $svg): array
    {
        $arcs = [];
        foreach ((new \SimpleXMLElement($svg))->xpath('g/circle[@stroke-dasharray]') ?? [] as $arc) {
            $arcs[] = ['class' => (string) $arc['class'], 'start' => abs((float) $arc['stroke-dashoffset']), 'length' => (float) explode(' ', (string) $arc['stroke-dasharray'])[0]];
        }

        return $arcs;
    }
}
