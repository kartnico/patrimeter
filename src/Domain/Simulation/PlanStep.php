<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * Step of the plan drawn from a projection: what the household would do, and from which month. The page words it;
 * the amounts and names it needs travel with it.
 */
final class PlanStep
{
    public function __construct(
        public readonly PlanStepKind $kind,
        /** Month of the projection the step starts in, from 1. */
        public readonly int $month,
        /** Amount the step is about (monthly draw, shortfall left…), in cents; 0 when none. */
        public readonly int $amount = 0,
        /** Name of the property concerned (user data); empty for the other steps, or when several properties are. */
        public readonly string $name = '',
    ) {}
}
