<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * One way the household could absorb the shortfall, taken from its own budget and wealth. The levers are listed from
 * the most available and reversible to the longest and most binding: indicative landmarks, never a recommendation.
 */
final class Lever
{
    public function __construct(
        public readonly LeverKind $kind,
        /** Amount the lever frees: per month for the budget, once for a reserve or a property. */
        public readonly int $amount,
        /** Months of the worst shortfall it would cover; null for the budget. */
        public readonly ?float $months = null,
        /** Name of the property, given by the user; empty for the other levers. */
        public readonly string $name = '',
        /** Budget only: further monthly saving still possible (savings not paused, wants cut to 30 %). */
        public readonly int $possible = 0,
        /** Main residence only: the other levers would not cover the shortfall. */
        public readonly bool $needed = false,
    ) {}

    /** Main residence that the other levers keep out of the plan. */
    public function isSpared(): bool
    {
        return $this->kind === LeverKind::MainResidence && !$this->needed;
    }
}
