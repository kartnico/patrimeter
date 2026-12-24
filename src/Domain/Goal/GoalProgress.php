<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Goal;

use Patrimeter\Domain\Month;
use Patrimeter\Domain\NetWorthSnapshot;

/**
 * Where a savings goal stands in a month, computed from the statements only (pure):
 * - effort needed: what is still missing, divided by the months left until the target month;
 * - pace: average change of the perimeter over the last 6 months (fewer since the start of the goal), which smooths
 *   the ups and downs of the markets;
 * - status: Ahead from 120 % of the effort, On track from 100 %, Watch from 80 %, Late below (or target month passed);
 * - projected month at the current pace;
 * - with a real return assumed by the user (goal of financial independence), the same effort and projected month with
 *   that growth: each month the perimeter grows by the monthly rate ((1 + yearly rate)^(1/12) − 1), then the pace is
 *   added. Rates are computed in floating point, amounts are rounded to the cent.
 */
final class GoalProgress
{
    public const int PACE_MONTHS = 6;
    public const int WATCH_PERCENT = 80;
    public const int AHEAD_PERCENT = 120;
    /** Horizon of the projection with growth, in months (100 years). */
    public const int GROWTH_HORIZON = 1200;

    private function __construct(
        public readonly SavingsGoal $goal,
        public readonly Month $month,
        public readonly int $value,
        public readonly GoalStatus $status,
        /** Effort still needed each month (cents), or what is missing if the target month has passed; null once reached. */
        public readonly ?int $required,
        /** Average change per month over $paceMonths months (cents), null without history. */
        public readonly ?int $pace,
        public readonly int $paceMonths,
        /** Month the target is reached at the current pace; null if reached, or never at this pace. */
        public readonly ?Month $projectedMonth,
        public readonly bool $overdue,
        /** Savings planned each month by the household budget towards the goal's accounts (cents), or null. */
        public readonly ?int $planned = null,
        /** Effort needed each month with the assumed return (cents); null without one, once reached or overdue. */
        public readonly ?int $requiredWithReturn = null,
        /** Month the target is reached at the current pace with the assumed return; null if unknown or never. */
        public readonly ?Month $projectedWithReturn = null,
    ) {}

    /**
     * @param callable(Month): NetWorthSnapshot $snapshot net worth of a month
     * @param (callable(Month): ?int)|null      $target   target of the month (goal in months of spending), null: the goal's
     * @param ?int                              $planned  savings planned by the budget towards the goal's accounts
     */
    public static function of(SavingsGoal $goal, Month $month, callable $snapshot, ?callable $target = null, ?int $planned = null): self
    {
        $cents = $target === null ? null : $target($month);
        if ($cents !== null) {
            $goal = $goal->withTarget($cents);
        }
        $value = $goal->valueIn($snapshot($month));
        $missing = $goal->targetCents - $value;
        $paceMonths = max(0, min(self::PACE_MONTHS, $goal->startMonth->monthsUntil($month)));
        $pace = $paceMonths === 0 ? null : (int) round(($value - $goal->valueIn($snapshot($month->addMonths(-$paceMonths)))) / $paceMonths);
        if ($missing <= 0) {
            return new self($goal, $month, $value, GoalStatus::Reached, null, $pace, $paceMonths, null, false, $planned);
        }

        $monthsLeft = $month->monthsUntil($goal->targetMonth);
        $overdue = $monthsLeft <= 0;
        $required = $overdue ? $missing : (int) ceil($missing / $monthsLeft);
        // Beyond a hundred years, the date says nothing any more: not reached.
        $monthsToGo = $pace !== null && $pace > 0 ? (int) ceil($missing / $pace) : null;
        $projected = $monthsToGo !== null && $monthsToGo <= self::GROWTH_HORIZON ? $month->addMonths($monthsToGo) : null;
        $requiredWithReturn = null;
        $projectedWithReturn = null;
        if ($goal->assumedReturn !== null) {
            $rate = self::monthlyRate($goal->assumedReturn);
            $requiredWithReturn = $overdue ? null : self::payment($value, $goal->targetCents, $monthsLeft, $rate);
            if ($pace !== null) {
                $reached = self::monthsToReach($value, $goal->targetCents, $pace, $rate);
                $projectedWithReturn = $reached === null ? null : $month->addMonths($reached);
            }
        }

        return new self($goal, $month, $value, self::status($pace, $required, $overdue), $required, $pace, $paceMonths, $projected, $overdue, $planned, $requiredWithReturn, $projectedWithReturn);
    }

    /** Monthly rate equivalent to a yearly rate in basis points: (1 + rate)^(1/12) − 1. */
    public static function monthlyRate(int $yearlyBasisPoints): float
    {
        return (1.0 + (float) $yearlyBasisPoints / 10_000.0) ** (1.0 / 12.0) - 1.0;
    }

    /**
     * Value of the perimeter month after month with the assumed return and the current pace (no pace: no new savings),
     * from this month ($months + 1 values, the first one today's); null without an assumed return.
     *
     * @return list<int>|null
     */
    public function growthValues(int $months): ?array
    {
        if ($this->goal->assumedReturn === null) {
            return null;
        }
        $rate = self::monthlyRate($this->goal->assumedReturn);
        $values = [$this->value];
        $value = (float) $this->value;
        for ($k = 1; $k <= $months; ++$k) {
            $value = $value * (1.0 + $rate) + (float) ($this->pace ?? 0);
            $values[] = (int) round($value);
        }

        return $values;
    }

    /**
     * Value of the perimeter in the target month at the current pace, with the assumed return if there is one; null if
     * there is nothing left to project (target reached, target month passed) or no pace yet.
     */
    public function valueInTargetMonth(): ?int
    {
        if ($this->pace === null || $this->required === null || $this->overdue) {
            return null;
        }
        $months = $this->month->monthsUntil($this->goal->targetMonth);

        return $this->growthValues($months)[$months] ?? $this->value + $this->pace * $months;
    }

    /** Saving needed each month to go from $value to $target in $months at $rate (0 if growth alone is enough). */
    private static function payment(int $value, int $target, int $months, float $rate): int
    {
        if (abs($rate) < 1e-12) {
            return (int) ceil(($target - $value) / max(1, $months));
        }
        $factor = (1.0 + $rate) ** (float) $months;
        $missing = (float) $target - (float) $value * $factor;

        return $missing <= 0 ? 0 : (int) ceil($missing * $rate / ($factor - 1.0));
    }

    /** Months for $value growing at $rate plus $pace each month to reach $target; null beyond the horizon. */
    private static function monthsToReach(int $value, int $target, int $pace, float $rate): ?int
    {
        $current = (float) $value;
        for ($k = 1; $k <= self::GROWTH_HORIZON; ++$k) {
            $current = $current * (1.0 + $rate) + (float) $pace;
            if ($current >= (float) $target) {
                return $k;
            }
        }

        return null;
    }

    /**
     * Status of the goal in each of the last $count months up to $month, from its start month (oldest first).
     *
     * @param callable(Month): NetWorthSnapshot $snapshot
     * @param (callable(Month): ?int)|null      $target
     *
     * @return list<self>
     */
    public static function history(SavingsGoal $goal, Month $month, callable $snapshot, int $count = self::PACE_MONTHS, ?callable $target = null): array
    {
        $first = $month->addMonths(1 - $count);
        if ($first->compare($goal->startMonth) < 0) {
            $first = $goal->startMonth;
        }

        return $first->compare($month) > 0 ? [] : array_map(static fn(Month $m): self => self::of($goal, $m, $snapshot, $target), Month::range($first, $month));
    }

    /** Share of the target reached, from 0 to 100. */
    public function percent(): int
    {
        if ($this->goal->targetCents <= 0) {
            return 100;
        }

        return max(0, min(100, intdiv(max(0, $this->value) * 100, $this->goal->targetCents)));
    }

    /**
     * Share of the target that the planned trajectory (straight from the starting point to the target) gives for this
     * month, from 0 to 100: where the goal should stand today, shown on the gauge next to the share reached.
     */
    public function expectedPercent(): int
    {
        $goal = $this->goal;
        if ($goal->targetCents <= 0) {
            return 100;
        }
        $total = $goal->startMonth->monthsUntil($goal->targetMonth);
        $elapsed = max(0, min($total, $goal->startMonth->monthsUntil($this->month)));
        $planned = $total <= 0 ? $goal->targetCents : $goal->startCents + intdiv(($goal->targetCents - $goal->startCents) * $elapsed, $total);

        return max(0, min(100, intdiv(max(0, $planned) * 100, $goal->targetCents)));
    }

    /** What the budget's planned savings lack to cover the effort needed each month (cents), 0 if enough, null if unknown. */
    public function plannedShortfall(): ?int
    {
        return $this->planned === null || $this->required === null || $this->overdue ? null : max(0, $this->required - $this->planned);
    }

    /** Months between the target month and the projected month (positive: later than planned), or null. */
    public function delayMonths(): ?int
    {
        return $this->projectedMonth === null ? null : $this->goal->targetMonth->monthsUntil($this->projectedMonth);
    }

    private static function status(?int $pace, int $required, bool $overdue): GoalStatus
    {
        return match (true) {
            $overdue => GoalStatus::Late,
            $pace === null => GoalStatus::TooEarly,
            $pace * 100 >= $required * self::AHEAD_PERCENT => GoalStatus::Ahead,
            $pace >= $required => GoalStatus::OnTrack,
            $pace * 100 >= $required * self::WATCH_PERCENT => GoalStatus::Watch,
            default => GoalStatus::Late,
        };
    }
}
