<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain\Goal;

use Patrimeter\Domain\Goal\GoalOutlook;
use Patrimeter\Tests\Support\GoalFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What the target of a goal will be made of in its target month: 12 000 € twelve months ahead (GoalFixtures). */
final class GoalOutlookTest extends TestCase
{
    /** @return iterable<string, array{int, int, array{int, int, int, int}}> value six months ago, value now => saved, coming, missing, spare */
    public static function outlooks(): iterable
    {
        yield 'too slow: what will be missing' => [600_000, 660_000, [660_000, 120_000, 420_000, 0]];
        yield 'just enough' => [600_000, 800_000, [800_000, 399_996, 4, 0]];
        yield 'more than enough: what goes beyond' => [600_000, 960_000, [960_000, 720_000, 0, 480_000]];
        yield 'no progress: nothing is coming' => [660_000, 660_000, [660_000, 0, 540_000, 0]];
        yield 'going down: nothing is coming either' => [700_000, 660_000, [660_000, 0, 540_000, 0]];
        yield 'nothing saved yet' => [0, 0, [0, 0, 1_200_000, 0]];
        yield 'reached' => [600_000, 1_200_000, [1_200_000, 0, 0, 0]];
        yield 'beyond the target: nothing more is projected' => [600_000, 1_500_000, [1_500_000, 0, 0, 300_000]];
    }

    /** @param array{int, int, int, int} $expected */
    #[DataProvider('outlooks')]
    public function testTheTargetIsMadeOfWhatIsSavedWhatIsComingAndWhatIsMissing(int $before, int $now, array $expected): void
    {
        $outlook = GoalOutlook::of(GoalFixtures::progress($before, $now));

        self::assertNotNull($outlook);
        self::assertSame($expected, [$outlook->saved, $outlook->coming, $outlook->missing, $outlook->spare]);
        self::assertSame($outlook->target + $outlook->spare, $outlook->saved + $outlook->coming + $outlook->missing);
        self::assertSame(1_200_000, $outlook->target);
    }

    public function testNothingIsComingOnceTheDateHasPassedNorBeforeThePaceIsKnown(): void
    {
        $overdue = GoalOutlook::of(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(targetMonth: '2026-10')));
        self::assertSame([660_000, 0, 540_000], [$overdue?->saved, $overdue?->coming, $overdue?->missing]);

        $recent = GoalOutlook::of(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(start: '2026-11')));
        self::assertSame([660_000, 0, 540_000], [$recent?->saved, $recent?->coming, $recent?->missing]);
    }

    public function testTheAssumedReturnAddsToThePace(): void
    {
        // 100 € a month and 12 % a year: 6 600 € grow to 7 392 €, the payments to 1 264,65 €.
        $outlook = GoalOutlook::of(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(assumedReturn: 1_200)));

        self::assertSame(79_200 + 126_465, $outlook?->coming);
        self::assertSame(1_200_000 - 660_000 - 205_665, $outlook->missing);
    }

    public function testThereIsNothingToDrawWithoutATargetNorForMoreOwedThanOwned(): void
    {
        self::assertNull(GoalOutlook::of(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(target: 0))));
        self::assertNull(GoalOutlook::of(GoalFixtures::progress(600_000, -1)));
        self::assertNotNull(GoalOutlook::of(GoalFixtures::progress(600_000, 0)));
        self::assertNotNull(GoalOutlook::of(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(target: 1))));
    }

    /** @return iterable<string, array{int, int, array{saved: int, coming: int, missing: int}}> */
    public static function shares(): iterable
    {
        yield 'they add up to 100' => [600_000, 660_000, ['saved' => 55, 'coming' => 10, 'missing' => 35]];
        // 72.53 %, 1.11 % and 26.36 %: rounded each on its own, they would add up to 99.
        yield 'what is saved is rounded down, the rest divided up' => [863_680, 870_330, ['saved' => 72, 'coming' => 1, 'missing' => 27]];
        yield 'nothing coming' => [660_000, 660_000, ['saved' => 55, 'coming' => 0, 'missing' => 45]];
        yield 'reached' => [600_000, 1_200_000, ['saved' => 100, 'coming' => 0, 'missing' => 0]];
        yield 'more than enough' => [600_000, 960_000, ['saved' => 80, 'coming' => 20, 'missing' => 0]];
    }

    /** @param array{saved: int, coming: int, missing: int} $expected */
    #[DataProvider('shares')]
    public function testTheSharesOfTheTargetAddUp(int $before, int $now, array $expected): void
    {
        $shares = GoalOutlook::of(GoalFixtures::progress($before, $now))?->shares() ?? [];

        self::assertSame($expected, $shares);
        self::assertSame(100, array_sum($shares));
    }
}
