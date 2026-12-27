<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig;

use Patrimeter\Twig\GoalGaugeSvg;
use PHPUnit\Framework\TestCase;

/** Gauge of a savings goal: a ring filled from the top by the share of the target reached, its round ends included. */
final class GoalGaugeSvgTest extends TestCase
{
    private const float TURN = 2.0 * M_PI * 42.0;
    private const float ROUND_END = 4.5;

    public function testTheArcDrawsTheShareReached(): void
    {
        $before = 0.0;
        for ($percent = 4; $percent < 100; ++$percent) {
            [$length, $turn, $start] = self::arc($percent);
            self::assertEqualsWithDelta(self::TURN, $turn, 0.1);
            self::assertEqualsWithDelta(self::ROUND_END, $start, 0.01, 'its first round end begins at the top');
            self::assertEqualsWithDelta(self::TURN * (float) $percent / 100.0, $start + $length + self::ROUND_END, 0.1, "$percent %");
            self::assertGreaterThan($before, $length);
            $before = $length;
        }
    }

    public function testAGoalJustStartedShowsADot(): void
    {
        foreach ([1, 2, 3] as $percent) {
            self::assertSame(0.1, self::arc($percent)[0], "$percent %");
        }
    }

    public function testNothingReachedLeavesTheRingEmptyAndTheTargetClosesIt(): void
    {
        self::assertStringNotContainsString('goal-ring-reached', GoalGaugeSvg::render(0));
        [$length, $turn, $start] = self::arc(100);
        self::assertSame([$turn, 0.0], [$length, $start], 'a whole circle');
    }

    public function testItIsDecorativeAndWithoutInlineStyle(): void
    {
        $svg = GoalGaugeSvg::render(72);

        self::assertStringContainsString('aria-hidden="true"', $svg, 'the page writes the share in its middle');
        self::assertStringNotContainsString('style=', $svg);
    }

    /** @return array{float, float, float} length of the arc, whole turn, start */
    private static function arc(int $percent): array
    {
        $circle = (new \SimpleXMLElement(GoalGaugeSvg::render($percent)))->xpath('g/circle[@class="goal-ring-reached"]')[0] ?? self::fail("$percent %: no arc");
        [$length, $turn] = array_map(floatval(...), explode(' ', (string) $circle['stroke-dasharray']));

        return [$length, $turn, abs((float) $circle['stroke-dashoffset'])];
    }
}
