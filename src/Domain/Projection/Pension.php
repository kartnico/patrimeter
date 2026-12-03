<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Projection;

/**
 * Retirement pension of an adult of the household, as the user estimates it (career statement, official simulator):
 * Patrimeter does not compute pension rights. Net amount a month in today's euros, from the year of departure.
 */
final class Pension
{
    public const int MIN_AGE = 50;
    public const int MAX_AGE = 75;
    /** Largest pension: 100 000 € a month. */
    public const int MAX_CENTS = 10_000_000;

    public function __construct(
        public readonly int $adult,
        /** Age of departure, in years. */
        public readonly int $age,
        public readonly int $monthlyCents,
    ) {
        if ($age < self::MIN_AGE || $age > self::MAX_AGE || $monthlyCents < 0 || $monthlyCents > self::MAX_CENTS) {
            throw new \InvalidArgumentException('Pension invalide.');
        }
    }

    /** Year of departure, from the adult's year of birth (null: unknown, the pension is then left out). */
    public function startYear(?int $birthYear): ?int
    {
        return $birthYear === null ? null : $birthYear + $this->age;
    }
}
