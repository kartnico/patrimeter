<?php

declare(strict_types=1);

namespace Patrimeter\Domain;

/**
 * Time that a consumer has to go back on a contract made online: fourteen days, without the day of the contract, until the
 * end of the last one; a last day that is a Saturday, a Sunday or a public holiday gives way to the next working day
 * (French consumer code, L. 221-18 and L. 221-19).
 */
final class WithdrawalPeriod
{
    private const int DAYS = 14;
    /** Public holidays in France that keep their date, MM-DD. */
    private const array HOLIDAYS = ['01-01', '05-01', '05-08', '07-14', '08-15', '11-01', '11-11', '12-25'];
    /** The others, in days after Easter Sunday: Easter Monday, Ascension Day and Whit Monday. */
    private const array AFTER_EASTER = [1, 39, 50];

    /** Last day, included, for a contract made at this time (in the time zone of the application). */
    public static function lastDay(\DateTimeImmutable $contract): \DateTimeImmutable
    {
        $day = self::after($contract->setTime(0, 0), self::DAYS);
        while (!self::isWorkingDay($day)) {
            $day = self::after($day, 1);
        }

        return $day;
    }

    /** The seller pays back within as many days, those off included (L. 221-24). */
    public static function refundBy(\DateTimeImmutable $withdrawal): \DateTimeImmutable
    {
        return self::after($withdrawal->setTime(0, 0), self::DAYS);
    }

    private static function isWorkingDay(\DateTimeImmutable $day): bool
    {
        $easter = self::easter($day);

        return (int) $day->format('N') < 6
            && !in_array($day->format('m-d'), self::HOLIDAYS, true)
            && !in_array($day->format('Y-m-d'), array_map(static fn(int $days): string => self::after($easter, $days)->format('Y-m-d'), self::AFTER_EASTER), true);
    }

    /** Easter Sunday of the year of this day (Gregorian calendar, Meeus's algorithm). */
    private static function easter(\DateTimeImmutable $day): \DateTimeImmutable
    {
        $year = (int) $day->format('Y');
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $n = $h + $l - 7 * intdiv($a + 11 * $h + 22 * $l, 451) + 114;

        return $day->setDate($year, intdiv($n, 31), $n % 31 + 1);
    }

    private static function after(\DateTimeImmutable $day, int $days): \DateTimeImmutable
    {
        return $day->add(new \DateInterval("P{$days}D"));
    }
}
