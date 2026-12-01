<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/** One month of a projection: the household's incomes and spending, and the reserves left at the end of the month. */
final class ProjectionMonth
{
    public function __construct(
        /** Month of the projection, from 1. */
        public readonly int $number,
        /** Net incomes of the household. */
        public readonly int $income,
        /** Needs, wants after the cut, and savings unless paused. */
        public readonly int $spending,
        /** Emergency savings left. */
        public readonly int $precaution,
        /** Euro funds left. */
        public readonly int $fondsEuros,
        /** Shares and exotic assets left. */
        public readonly int $investments,
        /** Part of the month's shortfall that no financial reserve covered any more. */
        public readonly int $uncovered,
    ) {}

    /** Spending minus incomes: positive when the month lacks money, negative when it saves some. */
    public function gap(): int
    {
        return $this->spending - $this->income;
    }

    /** Financial reserves left at the end of the month. */
    public function reserves(): int
    {
        return $this->precaution + $this->fondsEuros + $this->investments;
    }
}
