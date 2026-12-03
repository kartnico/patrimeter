<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Projection;

use Patrimeter\Domain\Level;

/** One year of a projection, in today's euros: net value of each level (main residence excepted) and the target. */
final class ProjectionYear
{
    /** @param array<string, int> $values level => net value (cents) */
    public function __construct(
        public readonly int $year,
        public readonly array $values,
        /** Target of financial independence that year (cents), null without budget. */
        public readonly ?int $target,
    ) {}

    public function total(): int
    {
        return array_sum($this->values);
    }

    public function value(Level $level): int
    {
        return $this->values[$level->value] ?? 0;
    }
}
