<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig;

use Patrimeter\Application\Game\ChallengeCard;
use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\GameFacts;
use Patrimeter\Domain\Month;
use Patrimeter\Twig\MedalSvg;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Medal of a challenge in SVG: as many arcs as stars, those earned in colour, the whole ring filled whatever their number. */
final class MedalSvgTest extends TestCase
{
    /** @return iterable<string, array{Challenge, int, int, string}> challenge, stars kept, arcs, class of the colour */
    public static function medals(): iterable
    {
        yield 'under way' => [Challenge::Streak, 2, 3, 'is-needs'];
        yield 'every star earned' => [Challenge::FirstSteps, 5, 5, 'is-savings'];
        yield 'not started' => [Challenge::Security, 0, 2, 'is-available'];
    }

    #[DataProvider('medals')]
    public function testOneArcForEachStar(Challenge $challenge, int $stars, int $arcs, string $colour): void
    {
        $svg = MedalSvg::render(new ChallengeCard($challenge->evaluate(new GameFacts(Month::fromString('2026-11'))), $stars));

        $medal = new \SimpleXMLElement($svg);
        self::assertSame("medal $colour", (string) $medal['class']);
        self::assertSame('true', (string) $medal['aria-hidden'], 'the stars are said in words beside it');
        self::assertStringNotContainsString('style=', $svg, 'no inline style (CSP)');
        $ring = array_values($medal->xpath('g/circle') ?? []);
        self::assertCount($arcs, $ring);
        self::assertCount($stars, $medal->xpath('g/circle[@class="medal-arc is-earned"]') ?? []);

        // Each arc and the gap after it take their part of the turn, one after the other.
        $turn = 2.0 * M_PI * 42.0;
        foreach ($ring as $index => $arc) {
            [$drawn, $blank] = array_map(floatval(...), explode(' ', (string) $arc['stroke-dasharray']));
            self::assertEqualsWithDelta($turn / $arcs - 9.0, $drawn, 0.06);
            self::assertEqualsWithDelta($turn, $drawn + $blank, 0.11);
            self::assertEqualsWithDelta(-$turn / $arcs * (float) $index - 4.5, (float) $arc['stroke-dashoffset'], 0.06);
        }
        self::assertCount(1, $medal->xpath('path[@class="medal-icon"]') ?? []);
    }
}
