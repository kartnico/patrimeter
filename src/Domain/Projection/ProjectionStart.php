<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Projection;

use Patrimeter\Domain\Level;
use Patrimeter\Domain\NetWorthSnapshot;

/**
 * Where a projection starts, read from the data of a month: net value of each level but the main residence (property
 * net of its loans and according to the shares owned, as the net worth counts it), spending of the budget (needs, and
 * needs and wants), split of the monthly saving between the levels, and the years of birth of the adults.
 */
final class ProjectionStart
{
    /**
     * @param array<string, int>   $values     level => net value (cents), main residence excepted
     * @param array<string, int>   $split      level => share of the monthly saving, in millionths (sum: 1 000 000)
     * @param array<int, int|null> $birthYears adult => year of birth, null if unknown
     */
    public function __construct(
        public readonly int $year,
        public readonly array $values,
        /** Needs and wants of the budget, a month (cents); null without budget: no target. */
        public readonly ?int $spending,
        /** Needs alone, a month (cents); null without budget. */
        public readonly ?int $needs,
        public readonly array $split,
        public readonly array $birthYears = [],
        /** Monthly saving of the budget (savings group), proposed as the starting assumption. */
        public readonly int $budgetSaving = 0,
        /** Net value of the main residence, kept as it is (history of the net worth: "Et demain ?"). */
        public readonly int $residence = 0,
    ) {}

    /**
     * Start from a month's net worth. Saving split: the budget's savings items tied to an account go to its level;
     * what is left, or everything without such items, follows the current weight of the financial levels (precaution,
     * euro funds, stocks, exotic; not real estate, which is not bought a month at a time), and to precaution if they are
     * all empty.
     *
     * @param array<string, int>   $linkedSavings level => monthly saving of the budget items tied to its accounts
     * @param array<int, int|null> $birthYears
     */
    public static function fromSnapshot(int $year, NetWorthSnapshot $snapshot, ?int $spending, ?int $needs, int $budgetSaving, array $linkedSavings, array $birthYears): self
    {
        $values = [];
        foreach (ProjectionAssumptions::levels() as $level) {
            $values[$level->value] = $snapshot->level($level)->net();
        }

        return new self($year, $values, $spending, $needs, self::split($values, $budgetSaving, $linkedSavings), $birthYears, $budgetSaving, $snapshot->level(Level::Residence)->net());
    }

    public function total(): int
    {
        return array_sum($this->values);
    }

    /**
     * @param array<string, int> $values
     * @param array<string, int> $linked
     *
     * @return array<string, int> level => millionths
     */
    private static function split(array $values, int $saving, array $linked): array
    {
        $levels = array_map(static fn(Level $level): string => $level->value, ProjectionAssumptions::levels());
        $shares = array_fill_keys($levels, 0.0);
        $linkedTotal = 0;
        foreach ($linked as $level => $amount) {
            if (isset($shares[$level]) && $amount > 0) {
                $shares[$level] += (float) $amount;
                $linkedTotal += $amount;
            }
        }
        $rest = max(0, $saving - $linkedTotal);
        if ($linkedTotal === 0) {
            $rest = max(1, $saving);
        }
        $financial = [Level::Precaution->value, Level::FondsEuros->value, Level::Actions->value, Level::Exotique->value];
        $weights = [];
        foreach ($financial as $level) {
            $weights[$level] = max(0, $values[$level] ?? 0);
        }
        $weightTotal = array_sum($weights);
        foreach ($financial as $level) {
            $shares[$level] += $weightTotal === 0
                ? ($level === Level::Precaution->value ? (float) $rest : 0.0)
                : (float) $rest * (float) $weights[$level] / (float) $weightTotal;
        }
        $sum = array_reduce($shares, static fn(float $total, float $share): float => $total + $share, 0.0);
        /** @var array<string, int> $split */
        $split = [];
        $given = 0;
        $largest = $levels[0];
        foreach ($levels as $level) {
            $part = (int) floor($shares[$level] / $sum * 1_000_000.0);
            $split[$level] = $part;
            $given += $part;
            $largest = $part > ($split[$largest] ?? 0) ? $level : $largest;
        }
        // Rounding: what is left goes to the largest share, so that the shares make exactly 100 %.
        $split[$largest] = ($split[$largest] ?? 0) + 1_000_000 - $given;

        return $split;
    }
}
