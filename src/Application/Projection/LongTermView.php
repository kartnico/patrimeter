<?php

declare(strict_types=1);

namespace Patrimeter\Application\Projection;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Projection\ProjectionAssumptions;
use Patrimeter\Domain\Projection\ProjectionYear;
use Patrimeter\Domain\Projection\WealthProjection;

/**
 * What the Long term tab shows of a projection, prepared for the template: the figures at 10, 20 and 30 years (within
 * the horizon), the table every five years, the age of the first adult on the way, the levers (saving for a given age,
 * no new saving, one point less) and the address of "Suivre comme objectif".
 */
final class LongTermView
{
    /** Age for which the saving needed is given, if it is still to come. */
    public const int LEVER_AGE = 55;

    /** Low and high assumptions: the returns of the reference ∓ 1.5 point, computed once. */
    private ?WealthProjection $low = null;
    private ?WealthProjection $high = null;

    /**
     * $reference: the set entered, when the projection shown is already its low or high variant; the comparison and
     * the low and high assumptions stay around it (never shifted twice).
     */
    public function __construct(
        public readonly WealthProjection $projection,
        private readonly ?WealthProjection $reference = null,
    ) {}

    /** The set entered: the comparison's solid line, whatever card is open. */
    public function reference(): WealthProjection
    {
        return $this->reference ?? $this->projection;
    }

    public function low(): WealthProjection
    {
        return $this->low ??= WealthProjection::run($this->projection->start, $this->reference()->assumptions->shifted(-ProjectionAssumptions::SPREAD));
    }

    public function high(): WealthProjection
    {
        return $this->high ??= WealthProjection::run($this->projection->start, $this->reference()->assumptions->shifted(ProjectionAssumptions::SPREAD));
    }

    /** The pensions entered count for the target (one at least with a known year of birth). */
    public function hasPensions(): bool
    {
        foreach ($this->assumptions()->pensions as $pension) {
            if ($pension->startYear($this->projection->start->birthYears[$pension->adult] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    public function yearWithoutPensions(): ?int
    {
        return $this->projection->yearWithoutPensions();
    }

    /**
     * Three living standards: the needs alone, needs and wants (the budget), and 25 % more; for each, the spending a
     * month, the target and the year it would be reached. Empty without budget.
     *
     * @return list<array{kind: string, spending: int, target: ?int, year: ?int, age: ?int}>
     */
    public function livingStandards(): array
    {
        $start = $this->projection->start;
        if ($start->spending === null || $start->needs === null) {
            return [];
        }
        $standards = [];
        foreach (['needs' => $start->needs, 'current' => $start->spending, 'comfortable' => intdiv($start->spending * 5 + 2, 4)] as $kind => $spending) {
            $found = $this->projection->forSpending($spending);
            $standards[] = ['kind' => $kind, 'spending' => $spending, 'target' => $found['target'], 'year' => $found['year'], 'age' => $this->age($found['year'])];
        }

        return $standards;
    }

    /**
     * Milestones on the way, in the order of the years: the income of the net worth covers the needs; no need to save
     * any more (with a pension); independence with the pensions; independence without them.
     *
     * @return list<array{kind: string, year: int, age: ?int}>
     */
    public function milestones(): array
    {
        $milestones = [];
        $add = function (string $kind, ?int $year) use (&$milestones): void {
            if ($year !== null) {
                $milestones[] = ['kind' => $kind, 'year' => $year, 'age' => $this->age($year)];
            }
        };
        $add('needs', $this->projection->needsCoveredYear());
        if ($this->hasPensions()) {
            $add('coast', $this->projection->coastYear());
            $add('independence_pensions', $this->independenceYear());
            $add('independence', $this->yearWithoutPensions());
        } else {
            $add('independence', $this->independenceYear());
        }
        usort($milestones, static fn(array $a, array $b): int => $a['year'] <=> $b['year']);

        return $milestones;
    }

    public function assumptions(): ProjectionAssumptions
    {
        return $this->projection->assumptions;
    }

    public function startYear(): int
    {
        return $this->projection->start->year;
    }

    public function endYear(): int
    {
        return $this->startYear() + $this->assumptions()->horizon;
    }

    /** @return list<ProjectionYear> at 10, 20 and 30 years, within the horizon (the horizon itself last if shorter) */
    public function figures(): array
    {
        $offsets = array_values(array_unique(array_map(fn(int $offset): int => min($offset, $this->assumptions()->horizon), [10, 20, 30])));

        return array_map($this->projection->year(...), $offsets);
    }

    /** @return list<ProjectionYear> every five years from five years on, up to the horizon */
    public function table(): array
    {
        return array_map($this->projection->year(...), range(5, $this->assumptions()->horizon, 5));
    }

    /** @return list<ProjectionYear> every year up to the horizon (chart) */
    public function chartYears(): array
    {
        return array_slice($this->projection->years, 0, $this->assumptions()->horizon + 1);
    }

    /** @return list<Level> */
    public function levels(): array
    {
        return ProjectionAssumptions::levels();
    }

    public function target(): ?int
    {
        return $this->projection->year(0)->target;
    }

    public function independenceYear(): ?int
    {
        return $this->projection->independenceYear;
    }

    /** Age of the first adult in a year, null if unknown. */
    public function age(?int $year): ?int
    {
        return $year === null ? null : $this->projection->age(Household::FIRST_ADULT, $year);
    }

    /** Year when the first adult reaches LEVER_AGE, if still to come. */
    public function leverYear(): ?int
    {
        $birth = $this->projection->start->birthYears[Household::FIRST_ADULT] ?? null;

        return $birth === null || $birth + self::LEVER_AGE <= $this->startYear() ? null : $birth + self::LEVER_AGE;
    }

    public function savingForLeverAge(): ?int
    {
        $year = $this->leverYear();

        return $year === null ? null : $this->projection->savingFor($year);
    }

    public function yearWithoutSaving(): ?int
    {
        return $this->projection->yearWithoutSaving();
    }

    public function yearOnePointLower(): ?int
    {
        return $this->projection->yearOnePointLower();
    }

    /**
     * Query of "Suivre comme objectif": a goal of financial independence with the same withdrawal rate, reached in
     * December of the year found (or of the horizon), and the average real return of the levels weighted by today's
     * values, if any return is assumed.
     *
     * @return array<string, string>
     */
    public function goalQuery(): array
    {
        $assumptions = $this->assumptions();
        $query = [
            'cible' => 'independance',
            'retrait' => self::percent($assumptions->withdrawalRate),
            'mois' => sprintf('%04d-12', $this->independenceYear() ?? $this->endYear()),
        ];
        if (!$assumptions->hasNoReturn()) {
            $weights = 0;
            $sum = 0.0;
            $inflation = (float) $assumptions->inflation / 10_000.0;
            foreach (ProjectionAssumptions::levels() as $level) {
                $value = max(0, $this->projection->start->values[$level->value] ?? 0);
                $real = (1.0 + (float) $assumptions->return($level) / 10_000.0) / (1.0 + $inflation) - 1.0;
                $sum += (float) $value * $real;
                $weights += $value;
            }
            if ($weights > 0) {
                $query['rendement'] = self::percent((int) round($sum / (float) $weights * 10_000.0 / 25.0) * 25);
            }
        }

        return $query;
    }

    private static function percent(int $basisPoints): string
    {
        return rtrim(rtrim(number_format((float) $basisPoints / 100.0, 2, '.', ''), '0'), '.');
    }
}
