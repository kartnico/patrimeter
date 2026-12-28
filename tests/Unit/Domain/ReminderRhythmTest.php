<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain;

use Patrimeter\Domain\ReminderKind;
use Patrimeter\Domain\ReminderRhythm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReminderRhythmTest extends TestCase
{
    /** @return iterable<string, array{string, string, list<string>}> code, last time until Monday 28 December 2026 at 10:30, next ones */
    public static function rhythms(): iterable
    {
        yield 'a date' => ['date:25', '2026-12-25', ['2027-01-25', '2027-02-25', '2027-03-25']];
        yield 'the first day' => ['date:1', '2026-12-01', ['2027-01-01', '2027-02-01', '2027-03-01']];
        yield 'the last day, whatever the month' => ['date:last', '2026-11-30', ['2026-12-31', '2027-01-31', '2027-02-28']];
        yield 'the first Monday' => ['weekday:1:1', '2026-12-07', ['2027-01-04', '2027-02-01', '2027-03-01', '2027-04-05']];
        yield 'the second Thursday' => ['weekday:2:4', '2026-12-10', ['2027-01-14', '2027-02-11', '2027-03-11']];
        yield 'the fourth Sunday' => ['weekday:4:7', '2026-12-27', ['2027-01-24', '2027-02-28', '2027-03-28']];
        yield 'the last Friday, the fourth or the fifth' => ['weekday:last:5', '2026-12-25', ['2027-01-29', '2027-02-26', '2027-03-26', '2027-04-30']];
        yield 'every Monday, today included' => ['week:1', '2026-12-28', ['2027-01-04', '2027-01-11']];
        yield 'every Sunday, over the new year' => ['week:7', '2026-12-27', ['2027-01-03', '2027-01-10']];
    }

    /** @param list<string> $next */
    #[DataProvider('rhythms')]
    public function testComesOnItsDays(string $code, string $last, array $next): void
    {
        $rhythm = ReminderRhythm::tryFrom($code, 9);
        self::assertNotNull($rhythm);
        self::assertSame($code, $rhythm->code());

        $time = new \DateTimeImmutable('2026-12-28 10:30', new \DateTimeZone('Europe/Paris'));
        self::assertSame("$last 09:00", $rhythm->lastUntil($time)->format('Y-m-d H:i'));
        foreach ($next as $day) {
            $time = $rhythm->nextAfter($time);
            self::assertSame("$day 09:00", $time->format('Y-m-d H:i'));
            self::assertEquals($time, $rhythm->lastUntil($time), 'the moment itself counts');
        }
    }

    public function testWaitsForItsHour(): void
    {
        $rhythm = ReminderRhythm::tryFrom('week:1', 18);
        self::assertNotNull($rhythm);

        $morning = new \DateTimeImmutable('2026-12-28 10:30', new \DateTimeZone('Europe/Paris'));
        self::assertSame('2026-12-21 18:00', $rhythm->lastUntil($morning)->format('Y-m-d H:i'));
        self::assertSame('2026-12-28 18:00', $rhythm->nextAfter($morning)->format('Y-m-d H:i'));
        // The clocks change on 28 March 2027: still at the hour of the day.
        self::assertSame('2027-03-29 18:00 +0200', $rhythm->nextAfter($morning->setDate(2027, 3, 26))->format('Y-m-d H:i O'));
    }

    public function testRefusesWhatIsNotOffered(): void
    {
        foreach (['', 'date', 'date:0', 'date:29', 'date:01', 'date:25 ', 'weekday:5:1', 'weekday:1:8', 'weekday:1', 'week:0', 'week:last', 'week:1:1', "week:1\n", 'day:1'] as $code) {
            self::assertNull(ReminderRhythm::tryFrom($code, 9), $code);
        }
        self::assertNull(ReminderRhythm::tryFrom('week:1', 6));
        self::assertNull(ReminderRhythm::tryFrom('week:1', 22));
        self::assertSame(ReminderKind::Week, ReminderRhythm::tryFrom('week:1', 21)?->kind);
    }
}
