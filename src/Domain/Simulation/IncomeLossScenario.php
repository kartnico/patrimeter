<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

use Patrimeter\Domain\Budget\Household;

/**
 * "What if": one adult of the household earns less for a while. Their income follows one or two periods (each with
 * its own monthly amount), then the amount "after" (a new job, the same pay, nothing); the household reacts at once
 * by pausing its monthly savings and cutting its wants by a percentage. Amounts in cents, entered by the user:
 * Patrimeter never estimates benefits or any other right.
 */
final class IncomeLossScenario
{
    /** Length of every projection: three years. */
    public const int HORIZON_MONTHS = 36;
    public const int MAX_PERIODS = 2;
    /** Name of a saved scenario: valid UTF-8, no control character, 60 characters at most. */
    public const string NAME_PATTERN = '/\A[^\p{Cc}]{1,60}\z/u';
    /** Highest monthly amount accepted (one million euros): guards against an absurd entry. */
    public const int MAX_MONTHLY_CENTS = 100_000_000;

    /**
     * @param list<IncomePeriod> $periods one or two periods, together within the horizon
     */
    public function __construct(
        /** Identifier of a saved scenario; 0 for a preset or a scenario not saved. */
        public readonly int $id,
        /** Name chosen by the user; empty for a scenario not saved. */
        public readonly string $name,
        /** Adult whose income changes (Household::FIRST_ADULT or SECOND_ADULT). */
        public readonly int $adult,
        public readonly array $periods,
        /** Monthly income of the adult once the periods are over. */
        public readonly int $afterCents,
        /** The household stops its monthly savings (the savings group of the budget) from the first month. */
        public readonly bool $pauseSavings,
        /** Cut applied to the wants group of the budget, in percent (0 to 100). */
        public readonly int $wantsCutPercent,
    ) {
        if ($adult !== Household::FIRST_ADULT && $adult !== Household::SECOND_ADULT) {
            throw new \InvalidArgumentException('Adulte inconnu.');
        }
        if ($name !== '' && preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new \InvalidArgumentException('Nom de scénario invalide.');
        }
        if ($periods === [] || count($periods) > self::MAX_PERIODS) {
            throw new \InvalidArgumentException('Une ou deux périodes sont attendues.');
        }
        if (array_sum(array_map(static fn(IncomePeriod $period): int => $period->months, $periods)) > self::HORIZON_MONTHS) {
            throw new \InvalidArgumentException('Les périodes dépassent 36 mois.');
        }
        if ($afterCents < 0 || $afterCents > self::MAX_MONTHLY_CENTS) {
            throw new \InvalidArgumentException('Revenu après les périodes invalide.');
        }
        if ($wantsCutPercent < 0 || $wantsCutPercent > 100) {
            throw new \InvalidArgumentException('Réduction des envies invalide.');
        }
    }

    public function firstPeriod(): IncomePeriod
    {
        return $this->periods[0] ?? throw new \LogicException('Scénario sans période.');
    }

    public function secondPeriod(): ?IncomePeriod
    {
        return $this->periods[1] ?? null;
    }

    /** Income of the adult in the given month of the projection (1 to HORIZON_MONTHS). */
    public function incomeInMonth(int $month): int
    {
        $end = 0;
        foreach ($this->periods as $period) {
            $end += $period->months;
            if ($month <= $end) {
                return $period->monthlyCents;
            }
        }

        return $this->afterCents;
    }

    /** Months covered by the periods; the "after" amount applies from the next one. */
    public function periodMonths(): int
    {
        return array_sum(array_map(static fn(IncomePeriod $period): int => $period->months, $this->periods));
    }

    /** Lowest income of the adult over the horizon. */
    public function lowestIncome(): int
    {
        $lowest = $this->periodMonths() < self::HORIZON_MONTHS ? $this->afterCents : PHP_INT_MAX;
        foreach ($this->periods as $period) {
            $lowest = min($lowest, $period->monthlyCents);
        }

        return $lowest;
    }

    public function withId(int $id): self
    {
        return new self($id, $this->name, $this->adult, $this->periods, $this->afterCents, $this->pauseSavings, $this->wantsCutPercent);
    }

    public function withName(string $name): self
    {
        return new self($this->id, $name, $this->adult, $this->periods, $this->afterCents, $this->pauseSavings, $this->wantsCutPercent);
    }

    /** Same scenario with the same settings (the name and the identifier aside). */
    public function sameSettingsAs(self $other): bool
    {
        return $this->adult === $other->adult && self::periodValues($this->periods) === self::periodValues($other->periods)
            && $this->afterCents === $other->afterCents && $this->pauseSavings === $other->pauseSavings
            && $this->wantsCutPercent === $other->wantsCutPercent;
    }

    /**
     * @param list<IncomePeriod> $periods
     *
     * @return list<array{int, int}> monthly amount and length of each period
     */
    private static function periodValues(array $periods): array
    {
        return array_map(static fn(IncomePeriod $period): array => [$period->monthlyCents, $period->months], $periods);
    }
}
