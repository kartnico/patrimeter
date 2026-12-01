<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * Outcome of a scenario over the horizon: month by month, the household's incomes and spending and the reserves left;
 * how serious it is; the levers the household holds and the plan they suggest; for a couple, the joint account.
 */
final class SimulationResult
{
    /**
     * @param list<ProjectionMonth> $months one per month of the horizon
     * @param list<Lever>           $levers from the most available to the most binding; empty without shortfall
     * @param list<PlanStep>        $plan   in the order of the months
     */
    public function __construct(
        public readonly HouseholdSituation $situation,
        public readonly IncomeLossScenario $scenario,
        public readonly array $months,
        public readonly Outlook $outlook,
        public readonly array $levers,
        public readonly array $plan,
        public readonly ?JointAccountImpact $jointAccount,
        /** Monthly spending saved by the scenario's reactions (savings paused, wants cut). */
        public readonly int $budgetCut,
        /** First month that leaves the emergency savings at zero; null if never. */
        public readonly ?int $precautionEmptyMonth,
        /** First month that leaves the euro funds at zero; null if never. */
        public readonly ?int $fondsEurosEmptyMonth,
        /** First month investments would have to be sold; null if never. */
        public readonly ?int $firstSaleMonth,
        /** First month no financial reserve covers the shortfall any more; null if never. */
        public readonly ?int $firstUncoveredMonth,
        /** Shortfall left once every financial reserve is used up, summed over the horizon. */
        public readonly int $uncovered,
    ) {}

    /** Largest monthly shortfall over the horizon (zero when the incomes always cover the spending). */
    public function worstGap(): int
    {
        return max(0, ...array_map(static fn(ProjectionMonth $month): int => $month->gap(), $this->months));
    }

    /**
     * Lowest monthly incomes of the household over the projected months: an amount the table shows, never today's
     * incomes when the scenario raises them.
     */
    public function lowestIncome(): int
    {
        $incomes = array_map(static fn(ProjectionMonth $month): int => $month->income, $this->months);

        return $incomes === [] ? 0 : min($incomes);
    }

    /** Fall of the household's incomes in the worst month against today's, from 0 to 1; null without incomes today. */
    public function incomeDrop(): ?float
    {
        $today = $this->situation->totalIncome();

        return $today > 0 ? max(0.0, 1.0 - (float) $this->lowestIncome() / (float) $today) : null;
    }

    public function hasShortfall(): bool
    {
        return $this->worstGap() > 0;
    }

    /**
     * Months the household holds without selling anything (investments or property): the emergency savings and the
     * euro funds last that long. Null when they last the whole horizon.
     */
    public function autonomyMonths(): ?int
    {
        $limit = $this->firstSaleMonth ?? $this->firstUncoveredMonth;

        return $limit === null ? null : $limit - 1;
    }

    /** Highest financial reserves over the horizon, start included: the scale of the chart. */
    public function highestReserves(): int
    {
        return max($this->situation->financialReserves(), ...array_map(static fn(ProjectionMonth $month): int => $month->reserves(), $this->months));
    }
}
