<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Projection;

/**
 * Long-term projection of the net worth without the main residence, level by level, in today's euros (pure):
 *
 * - each year, each level grows at its real return, (1 + return) ÷ (1 + inflation) − 1, then receives its part of the
 *   year's saving (12 × the monthly saving × its share of the split), counted from the middle of the year, then the
 *   one-off events of that year;
 * - financial independence target: the capital whose withdrawals, at the withdrawal rate, cover the spending that the
 *   pensions will not: (spending − pensions) × 12 ÷ rate, plus the spending not covered yet until the departures
 *   (targetIn). Without pensions: spending × 12 ÷ rate;
 * - the year of independence is the first one whose total reaches the target of that year.
 *
 * Rates in floating point, amounts rounded to the cent; nothing is a forecast: everything follows from the user's
 * assumptions.
 */
final class WealthProjection
{
    /** Years computed, whatever the horizon shown: the target is looked for over 60 years. */
    public const int YEARS = 60;

    /** @param list<ProjectionYear> $years year 0 (today) then each following year */
    private function __construct(
        public readonly ProjectionStart $start,
        public readonly ProjectionAssumptions $assumptions,
        public readonly array $years,
        /** Year of financial independence (calendar year), null without target or never within 60 years. */
        public readonly ?int $independenceYear,
    ) {}

    public static function run(ProjectionStart $start, ProjectionAssumptions $assumptions, ?int $stopSavingFrom = null): self
    {
        /** @var array<string, float> $values */
        $values = [];
        foreach (ProjectionAssumptions::levels() as $level) {
            $values[$level->value] = (float) ($start->values[$level->value] ?? 0);
        }
        $inflation = (float) $assumptions->inflation / 10_000.0;
        $years = [new ProjectionYear($start->year, self::rounded($values), self::targetIn($start, $assumptions, $start->year, $start->spending))];
        for ($offset = 1; $offset <= self::YEARS; ++$offset) {
            $year = $start->year + $offset;
            $saving = $stopSavingFrom !== null && $year >= $stopSavingFrom ? 0.0 : 12.0 * (float) $assumptions->monthlySaving;
            foreach (ProjectionAssumptions::levels() as $level) {
                $real = (1.0 + (float) $assumptions->return($level) / 10_000.0) / (1.0 + $inflation) - 1.0;
                $part = $saving * (float) ($start->split[$level->value] ?? 0) / 1_000_000.0;
                $values[$level->value] = ($values[$level->value] ?? 0.0) * (1.0 + $real) + $part * (1.0 + $real / 2.0);
            }
            foreach ($assumptions->events as $event) {
                if ($event->year === $year) {
                    $values[$event->level->value] = ($values[$event->level->value] ?? 0.0) + (float) $event->amountCents;
                }
            }
            $years[] = new ProjectionYear($year, self::rounded($values), self::targetIn($start, $assumptions, $year, $start->spending));
        }

        return new self($start, $assumptions, $years, self::firstReached($years));
    }

    /**
     * Target of financial independence in $year for a monthly $spending (null: no target): what the pensions will not
     * cover once all the departures have come, (spending − pensions) × 12 ÷ rate, plus, for each year until the last
     * departure, the spending not covered yet that year beyond that same remainder (12 × the gap). A pension larger than
     * the spending never raises the target: only the spending counts.
     */
    public static function targetIn(ProjectionStart $start, ProjectionAssumptions $assumptions, int $year, ?int $spending): ?int
    {
        if ($spending === null || $spending <= 0) {
            return null;
        }
        /** @var array<int, int> $starts year of departure => pensions starting that year */
        $starts = [];
        foreach ($assumptions->pensions as $pension) {
            $from = $pension->startYear($start->birthYears[$pension->adult] ?? null);
            if ($from !== null) {
                $starts[$from] = ($starts[$from] ?? 0) + $pension->monthlyCents;
            }
        }
        $remainder = max(0, $spending - array_sum($starts));
        $bridge = 0;
        $last = $starts === [] ? $year : max(array_keys($starts));
        for ($t = $year; $t < $last; ++$t) {
            $paid = 0;
            foreach ($starts as $from => $monthly) {
                $paid += $from <= $t ? $monthly : 0;
            }
            $bridge += 12 * (max(0, $spending - $paid) - $remainder);
        }

        return intdiv($remainder * 12 * 10_000 + intdiv($assumptions->withdrawalRate, 2), $assumptions->withdrawalRate) + $bridge;
    }

    public function year(int $offset): ProjectionYear
    {
        return $this->years[max(0, min(self::YEARS, $offset))];
    }

    /** Share of today's target reached today, from 0 to 100; null without target. */
    public function percentToday(): ?int
    {
        $target = $this->years[0]->target;

        return $target === null || $target <= 0 ? null : max(0, min(100, intdiv(max(0, $this->years[0]->total()) * 100, $target)));
    }

    /** Age of an adult in a year, null if their year of birth is unknown. */
    public function age(int $adult, int $year): ?int
    {
        $birth = $this->start->birthYears[$adult] ?? null;

        return $birth === null ? null : $year - $birth;
    }

    /** Year of independence without counting the pensions (null: never within 60 years, or no target). */
    public function yearWithoutPensions(): ?int
    {
        return $this->assumptions->pensions === [] ? $this->independenceYear : self::run($this->start, $this->without(pensions: true))->independenceYear;
    }

    /** Year of independence with no new saving from next year. */
    public function yearWithoutSaving(): ?int
    {
        return self::run($this->start, $this->assumptions, $this->start->year + 1)->independenceYear;
    }

    /** Year of independence with every return one point lower. */
    public function yearOnePointLower(): ?int
    {
        return self::run($this->start, $this->assumptions->shifted(-100))->independenceYear;
    }

    /**
     * Year of independence for another monthly spending (living standards: needs alone, needs and wants, + 25 %).
     *
     * @return array{target: ?int, year: ?int}
     */
    public function forSpending(int $spending): array
    {
        $start = new ProjectionStart($this->start->year, $this->start->values, $spending, $this->start->needs, $this->start->split, $this->start->birthYears, $this->start->budgetSaving, $this->start->residence);
        $run = self::run($start, $this->assumptions);

        return ['target' => $run->years[0]->target, 'year' => $run->independenceYear];
    }

    /**
     * Monthly saving that would bring independence by $year, to the nearest 10 €; null if out of reach even with the
     * largest saving, or without target.
     */
    public function savingFor(int $year): ?int
    {
        if ($this->years[0]->target === null) {
            return null;
        }
        $reaches = fn(int $saving): bool => ($found = self::run($this->start, $this->assumptions->withSaving($saving))->independenceYear) !== null && $found <= $year;
        if (!$reaches(ProjectionAssumptions::SAVING_MAX)) {
            return null;
        }
        $low = 0;
        $high = intdiv(ProjectionAssumptions::SAVING_MAX, 1_000);
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($reaches($middle * 1_000)) {
                $high = $middle;
            } else {
                $low = $middle + 1;
            }
        }

        return $low * 1_000;
    }

    /**
     * "No need to save any more" (Coast FI): first year from which, saving nothing more, the target would still be
     * reached by the first departure in retirement; null without pension (no date to reach) or if never.
     */
    public function coastYear(): ?int
    {
        $retirement = null;
        foreach ($this->assumptions->pensions as $pension) {
            $from = $pension->startYear($this->start->birthYears[$pension->adult] ?? null);
            $retirement = $from === null ? $retirement : min($retirement ?? $from, $from);
        }
        if ($retirement === null || $this->years[0]->target === null) {
            return null;
        }
        for ($year = $this->start->year + 1; $year <= $retirement; ++$year) {
            $found = self::run($this->start, $this->assumptions, $year)->independenceYear;
            if ($found !== null && $found <= $retirement) {
                return $year;
            }
        }

        return null;
    }

    /** First year when the yearly income of the net worth, at the withdrawal rate, covers the needs alone. */
    public function needsCoveredYear(): ?int
    {
        $needs = $this->start->needs;
        if ($needs === null || $needs <= 0) {
            return null;
        }
        foreach ($this->years as $year) {
            if ($year->total() * $this->assumptions->withdrawalRate >= $needs * 12 * 10_000) {
                return $year->year;
            }
        }

        return null;
    }

    private function without(bool $pensions): ProjectionAssumptions
    {
        $a = $this->assumptions;

        return new ProjectionAssumptions($a->horizon, $a->monthlySaving, $a->returns, $a->inflation, $a->withdrawalRate, $pensions ? [] : $a->pensions, $a->events);
    }

    /** @param list<ProjectionYear> $years */
    private static function firstReached(array $years): ?int
    {
        foreach ($years as $year) {
            if ($year->target !== null && $year->total() >= $year->target) {
                return $year->year;
            }
        }

        return null;
    }

    /**
     * @param array<string, float> $values
     *
     * @return array<string, int>
     */
    private static function rounded(array $values): array
    {
        return array_map(static fn(float $value): int => (int) round($value), $values);
    }
}
