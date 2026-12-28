<?php

declare(strict_types=1);

namespace Patrimeter\Domain;

/**
 * When a user wants to be reminded to enter the month: on a date of the month (the 25th, the last day), on a weekday of the
 * month (the first Monday, the last Friday) or on a weekday of every week, from an hour of the day.
 *
 * Kept as a short text (code): "date:25", "date:last", "weekday:1:1", "weekday:last:5", "week:1"; the weekdays go from 1
 * (Monday) to 7 (Sunday).
 */
final readonly class ReminderRhythm
{
    public const string LAST = 'last';
    /** Hours offered: never in the night. */
    public const int FIRST_HOUR = 7;
    public const int LAST_HOUR = 21;

    private function __construct(
        public ReminderKind $kind,
        /** Date of the month, or rank of the weekday in the month; null: the last one (nothing to say for a week). */
        public ?int $rank,
        /** From 1 (Monday) to 7; 0 for a date. */
        public int $weekday,
        public int $hour,
    ) {}

    /** Null if the code or the hour is not one of those offered. */
    public static function tryFrom(string $code, int $hour): ?self
    {
        return match (true) {
            $hour < self::FIRST_HOUR || $hour > self::LAST_HOUR => null,
            preg_match('/\Adate:(last|[1-9]|1\d|2[0-8])\z/', $code, $parts) === 1 => new self(ReminderKind::Date, self::rank($parts[1]), 0, $hour),
            preg_match('/\Aweekday:(last|[1-4]):([1-7])\z/', $code, $parts) === 1 => new self(ReminderKind::Weekday, self::rank($parts[1]), (int) $parts[2], $hour),
            preg_match('/\Aweek:([1-7])\z/', $code, $parts) === 1 => new self(ReminderKind::Week, null, (int) $parts[1], $hour),
            default => null,
        };
    }

    public function code(): string
    {
        $rank = $this->rank ?? self::LAST;

        return $this->kind->value . match ($this->kind) {
            ReminderKind::Date => ":$rank",
            ReminderKind::Weekday => ":$rank:$this->weekday",
            ReminderKind::Week => ":$this->weekday",
        };
    }

    /** The last time it came, at this moment or before. */
    public function lastUntil(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        $time = $this->around($moment);

        return $time <= $moment ? $time : $this->around($this->shifted($moment, -1));
    }

    /** The next time it comes, after this moment. */
    public function nextAfter(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        $time = $this->around($moment);

        return $time > $moment ? $time : $this->around($this->shifted($moment, 1));
    }

    private static function rank(string $rank): ?int
    {
        return $rank === self::LAST ? null : (int) $rank;
    }

    /** When it comes in the month of a date, or in its week. */
    private function around(\DateTimeImmutable $date): \DateTimeImmutable
    {
        [$year, $month] = [(int) $date->format('Y'), (int) $date->format('n')];

        $day = match ($this->kind) {
            ReminderKind::Date => $date->setDate($year, $month, $this->rank ?? (int) $date->format('t')),
            ReminderKind::Weekday => $date->setDate($year, $month, $this->dayOfTheWeekday($date->setDate($year, $month, 1))),
            ReminderKind::Week => $date->setISODate((int) $date->format('o'), (int) $date->format('W'), $this->weekday),
        };

        return $day->setTime($this->hour, 0);
    }

    /** Day of the month of this weekday: the first one, then a week later for each rank; the last one that fits otherwise. */
    private function dayOfTheWeekday(\DateTimeImmutable $firstOfMonth): int
    {
        $day = 1 + ($this->weekday - (int) $firstOfMonth->format('N') + 7) % 7;

        return $day + 7 * ($this->rank === null ? intdiv((int) $firstOfMonth->format('t') - $day, 7) : $this->rank - 1);
    }

    /** The month or the week before (-1) or after (1): its first day, which every month has. */
    private function shifted(\DateTimeImmutable $date, int $step): \DateTimeImmutable
    {
        return $this->kind === ReminderKind::Week
            ? $date->setISODate((int) $date->format('o'), (int) $date->format('W') + $step)
            : $date->setDate((int) $date->format('Y'), (int) $date->format('n') + $step, 1);
    }
}
