<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Projection;

use Patrimeter\Domain\Level;

/**
 * Assumptions of a long-term projection, all chosen by the user (none is a forecast): horizon, monthly saving, yearly
 * return of each level before inflation (0 % by default: Patrimeter suggests none), inflation, withdrawal rate of
 * financial independence, retirement pensions and one-off events. Rates in basis points (250 = 2.5 %).
 */
final class ProjectionAssumptions
{
    public const int HORIZON_MIN = 10;
    public const int HORIZON_MAX = 40;
    public const int DEFAULT_HORIZON = 30;
    /** Returns from −2 % to 10 % a year, by half points. */
    public const int RETURN_MIN = -200;
    public const int RETURN_MAX = 1000;
    public const int INFLATION_MAX = 600;
    public const int DEFAULT_INFLATION = 200;
    public const int WITHDRAWAL_MIN = 300;
    public const int WITHDRAWAL_MAX = 500;
    public const int DEFAULT_WITHDRAWAL = 400;
    /** Largest monthly saving: 100 000 € a month. */
    public const int SAVING_MAX = 10_000_000;
    /** Shift of the low and high assumptions: the user's returns ∓ 1.5 point. */
    public const int SPREAD = 150;
    public const int MAX_PENSIONS = 2;
    public const int MAX_EVENTS = 10;

    /**
     * @param array<string, int> $returns  level (Level value, main residence excepted) => yearly return, basis points
     * @param list<Pension>      $pensions
     * @param list<OneOffEvent>  $events
     */
    public function __construct(
        public readonly int $horizon,
        public readonly int $monthlySaving,
        public readonly array $returns,
        public readonly int $inflation,
        public readonly int $withdrawalRate,
        public readonly array $pensions = [],
        public readonly array $events = [],
    ) {
        if ($horizon < self::HORIZON_MIN || $horizon > self::HORIZON_MAX || $monthlySaving < 0 || $monthlySaving > self::SAVING_MAX
            || $inflation < 0 || $inflation > self::INFLATION_MAX || $withdrawalRate < self::WITHDRAWAL_MIN || $withdrawalRate > self::WITHDRAWAL_MAX
            || count($pensions) > self::MAX_PENSIONS || count($events) > self::MAX_EVENTS) {
            throw new \InvalidArgumentException('Hypothèses invalides.');
        }
        foreach (self::levels() as $level) {
            $return = $returns[$level->value] ?? 0;
            // Room for the low and high variants (∓ 1.5 point) and for one point less from the low one.
            if ($return < self::RETURN_MIN - self::SPREAD - 100 || $return > self::RETURN_MAX + self::SPREAD) {
                throw new \InvalidArgumentException('Rendement invalide.');
            }
        }
    }

    /** Default assumptions: no return on any level (the user enters theirs), 2 % inflation, 4 % withdrawal rate. */
    public static function defaults(int $monthlySaving): self
    {
        return new self(self::DEFAULT_HORIZON, max(0, min(self::SAVING_MAX, $monthlySaving)), array_fill_keys(array_map(static fn(Level $level): string => $level->value, self::levels()), 0), self::DEFAULT_INFLATION, self::DEFAULT_WITHDRAWAL);
    }

    /** @return list<Level> levels projected: all but the main residence */
    public static function levels(): array
    {
        return array_values(array_filter(Level::ordered(), static fn(Level $level): bool => $level !== Level::Residence));
    }

    public function return(Level $level): int
    {
        return $this->returns[$level->value] ?? 0;
    }

    /** No return assumed on any level: the projection only adds up the savings. */
    public function hasNoReturn(): bool
    {
        foreach (self::levels() as $level) {
            if ($this->return($level) !== 0) {
                return false;
            }
        }

        return true;
    }

    /** Same assumptions with every return shifted by $points basis points (low and high assumptions, 1 point less). */
    public function shifted(int $points): self
    {
        $returns = [];
        foreach (self::levels() as $level) {
            $returns[$level->value] = $this->return($level) + $points;
        }

        return new self($this->horizon, $this->monthlySaving, $returns, $this->inflation, $this->withdrawalRate, $this->pensions, $this->events);
    }

    /**
     * Same assumptions without some of the one-off events, to see what the others change.
     *
     * @param list<int> $indexes ranks of these events
     */
    public function withoutEvents(array $indexes): self
    {
        return new self($this->horizon, $this->monthlySaving, $this->returns, $this->inflation, $this->withdrawalRate, $this->pensions, array_values(array_diff_key($this->events, array_flip($indexes))));
    }

    public function withSaving(int $monthlySaving): self
    {
        return new self($this->horizon, $monthlySaving, $this->returns, $this->inflation, $this->withdrawalRate, $this->pensions, $this->events);
    }
}
