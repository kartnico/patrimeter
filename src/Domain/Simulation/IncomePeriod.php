<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/** Stretch of a scenario during which the adult earns another monthly amount (benefits, part-time, nothing…). */
final class IncomePeriod
{
    public function __construct(
        /** Net monthly income during the period, in cents. */
        public readonly int $monthlyCents,
        /** Length of the period, in months. */
        public readonly int $months,
    ) {
        if ($monthlyCents < 0 || $monthlyCents > IncomeLossScenario::MAX_MONTHLY_CENTS) {
            throw new \InvalidArgumentException('Revenu de la période invalide.');
        }
        if ($months < 1 || $months > IncomeLossScenario::HORIZON_MONTHS) {
            throw new \InvalidArgumentException('Durée de la période invalide.');
        }
    }
}
