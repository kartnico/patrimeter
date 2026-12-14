<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Game;

use Patrimeter\Domain\Month;

/**
 * Level reached with the stars earned (the best of each challenge, never lost). Six levels, from 0 stars up to the most
 * every challenge can give together (maxStars()). Kept for the API (level number, count, next threshold): the screens
 * show the pyramid of habits instead.
 */
final class SaverLevel
{
    /** Stars needed for each level. */
    private const array THRESHOLDS = [0, 4, 8, 13, 18, 24];

    private function __construct(
        public readonly int $number,
        public readonly ?int $next,
    ) {}

    public static function of(int $stars): self
    {
        $number = 0;
        $next = null;
        foreach (self::THRESHOLDS as $threshold) {
            if ($stars < $threshold) {
                $next = $threshold;
                break;
            }
            ++$number;
        }

        return new self($number, $next);
    }

    /** Most stars that can be earned together. */
    public static function maxStars(): int
    {
        return array_sum(array_map(static fn(Challenge $challenge): int => $challenge->evaluate(new GameFacts(Month::fromString('2000-01')))->maxStars(), Challenge::cases()));
    }

    public static function count(): int
    {
        return count(self::THRESHOLDS);
    }
}
