<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain\Game;

use Patrimeter\Domain\Game\EntryMonthState;
use Patrimeter\Domain\Game\EntryYear;
use Patrimeter\Domain\Month;
use PHPUnit\Framework\TestCase;

/** The twelve months of a year of entries: before the first one, entered, forgiven by the streak, missed, due and later. */
final class EntryYearTest extends TestCase
{
    public function testThisYearShowsTheForgivenMonthTheDueOneAndTheLaterOnes(): void
    {
        // January to October entered except May; November (this month) not entered yet.
        $entered = self::months('2026', [1, 2, 3, 4, 6, 7, 8, 9, 10]);
        $year = EntryYear::of($entered, Month::fromString('2026-11'), 2026);

        self::assertSame(
            ['entered', 'entered', 'entered', 'entered', 'forgiven', 'entered', 'entered', 'entered', 'entered', 'entered', 'due', 'later'],
            self::states($year),
        );
        self::assertSame(9, $year->count(EntryMonthState::Entered));
        self::assertSame(1, $year->count(EntryMonthState::Forgiven));
    }

    public function testAPastYearForgivesOneMonthOnlyAndShowsTheOthersMissed(): void
    {
        // 2025: a gap in March (forgiven, the month before entered), then a gap of two months in August and September.
        $entered = self::months('2025', [1, 2, 4, 5, 6, 7, 10, 11, 12]);
        $year = EntryYear::of($entered, Month::fromString('2026-11'), 2025);

        $states = self::states($year);
        self::assertSame('missed', $states[7]);
        self::assertSame('missed', $states[8]);
        self::assertSame(0, $year->count(EntryMonthState::Due));
        self::assertSame(0, $year->count(EntryMonthState::Later));
        self::assertSame(9, $year->count(EntryMonthState::Entered));
    }

    /** Nobody missed the months before they started. */
    public function testTheMonthsBeforeTheFirstOneAreNotMissed(): void
    {
        $year = EntryYear::of(self::months('2026', [8, 10]), Month::fromString('2026-11'), 2026);
        self::assertSame(['before', 'before', 'before', 'before', 'before', 'before', 'before', 'entered', 'forgiven', 'entered', 'due', 'later'], self::states($year));

        $none = self::states(EntryYear::of([], Month::fromString('2026-11'), 2026));
        self::assertSame(['before', 'due', 'later'], [$none[9], $none[10], $none[11]]);
    }

    /**
     * @param list<int> $numbers
     *
     * @return list<Month>
     */
    private static function months(string $year, array $numbers): array
    {
        return array_map(static fn(int $number): Month => Month::fromString(sprintf('%s-%02d', $year, $number)), $numbers);
    }

    /** @return list<string> */
    private static function states(EntryYear $year): array
    {
        return array_map(static fn(array $month): string => $month['state']->value, $year->months);
    }
}
