<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Game;

use Patrimeter\Domain\Month;

/**
 * The twelve months of a calendar year as the entry streak sees them: before the first one entered, entered, forgiven
 * (the missed month of the year that the streak forgives), missed, due (this month, not entered yet) or later. Months and
 * states only, never an amount.
 */
final class EntryYear
{
    /** @param list<array{month: Month, state: EntryMonthState}> $months */
    private function __construct(
        public readonly int $year,
        public readonly array $months,
    ) {}

    /** @param list<Month> $entered months with balances entered, ascending */
    public static function of(array $entered, Month $current, int $year): self
    {
        $isEntered = [];
        foreach ($entered as $month) {
            $isEntered[$month->toString()] = true;
        }
        // The streak as it stood at the end of that year (or now, for this year) tells which missed month it forgave.
        $december = Month::fromString(sprintf('%04d-12', $year));
        $forgiven = [];
        foreach (Streak::of($entered, $december->compare($current) < 0 ? $december : $current)->jokers as $joker) {
            $forgiven[$joker->toString()] = true;
        }
        $months = [];
        for ($number = 1; $number <= 12; ++$number) {
            $month = Month::fromString(sprintf('%04d-%02d', $year, $number));
            $key = $month->toString();
            $state = match (true) {
                isset($isEntered[$key]) => EntryMonthState::Entered,
                $month->compare($current) > 0 => EntryMonthState::Later,
                $month->equals($current) => EntryMonthState::Due,
                $entered === [] || $month->compare($entered[0]) < 0 => EntryMonthState::Before,
                isset($forgiven[$key]) => EntryMonthState::Forgiven,
                default => EntryMonthState::Missed,
            };
            $months[] = ['month' => $month, 'state' => $state];
        }

        return new self($year, $months);
    }

    public function count(EntryMonthState $state): int
    {
        return count(array_filter($this->months, static fn(array $month): bool => $month['state'] === $state));
    }
}
