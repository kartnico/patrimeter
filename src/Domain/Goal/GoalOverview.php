<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Goal;

use Patrimeter\Domain\Month;

/** All that the Goals page shows about a savings goal in a month (GoalBook::overview()). */
final readonly class GoalOverview
{
    /**
     * @param list<GoalPart>                       $parts   what makes up its value (SavingsGoal::partsIn())
     * @param list<GoalProgress>                   $history where it stood in each of the last months, oldest first
     * @param list<array{month: Month, value: int}> $series value of its perimeter month after month
     */
    public function __construct(
        public GoalProgress $progress,
        public array $parts,
        public array $history,
        public array $series,
    ) {}
}
