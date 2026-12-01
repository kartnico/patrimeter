<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Month;

/**
 * What a simulation starts from: the budget in force this month (each adult's net income, the needs, wants and
 * savings groups) and the wealth that could absorb a shortfall, from the most available to the least: emergency
 * savings, euro funds, shares, exotic assets, then the properties (other properties before the main residence).
 * Amounts in cents; a level worth less than nothing counts as zero.
 */
final class HouseholdSituation
{
    public readonly int $precaution;
    public readonly int $fondsEuros;
    public readonly int $actions;
    public readonly int $exotique;

    /**
     * @param array<int, string>  $adults     adult => first name (one adult, or two for a couple)
     * @param array<int, int>     $incomes    adult => net monthly income
     * @param list<PropertyAsset> $properties properties with a positive net value
     */
    public function __construct(
        /** Month of the budget and of the wealth used. */
        public readonly Month $month,
        public readonly array $adults,
        public readonly array $incomes,
        /** Incomes of the children of working age, unchanged by the scenarios. */
        public readonly int $otherIncome,
        public readonly int $needs,
        public readonly int $wants,
        public readonly int $savings,
        int $precaution,
        int $fondsEuros,
        int $actions,
        int $exotique,
        public readonly array $properties = [],
        /** The household has at least one loan (a liability): the plan reminds it of the loan terms. */
        public readonly bool $hasLoans = false,
        /** Fixed share of the first adult in the joint account, in millionths; null when it follows the incomes. */
        public readonly ?int $fixedFirstShare = null,
    ) {
        if (!isset($adults[Household::FIRST_ADULT]) || count($adults) > 2 || (count($adults) === 2 && !isset($adults[Household::SECOND_ADULT]))) {
            throw new \InvalidArgumentException('Un foyer compte un ou deux adultes.');
        }
        foreach ([$otherIncome, $needs, $wants, $savings, ...array_values($incomes)] as $amount) {
            if ($amount < 0) {
                throw new \InvalidArgumentException('Montant du budget négatif.');
            }
        }
        $this->precaution = max(0, $precaution);
        $this->fondsEuros = max(0, $fondsEuros);
        $this->actions = max(0, $actions);
        $this->exotique = max(0, $exotique);
    }

    public function hasAdult(int $adult): bool
    {
        return isset($this->adults[$adult]);
    }

    public function isCouple(): bool
    {
        return count($this->adults) === 2;
    }

    public function name(int $adult): string
    {
        return $this->adults[$adult] ?? '';
    }

    public function income(int $adult): int
    {
        return $this->incomes[$adult] ?? 0;
    }

    /** The other adult of a couple; null when alone. */
    public function partnerOf(int $adult): ?int
    {
        foreach (array_keys($this->adults) as $other) {
            if ($other !== $adult) {
                return $other;
            }
        }

        return null;
    }

    /** Net monthly incomes of the whole household. */
    public function totalIncome(): int
    {
        $total = $this->otherIncome;
        foreach (array_keys($this->adults) as $adult) {
            $total += $this->income($adult);
        }

        return $total;
    }

    /** The adult who earns the most (the first one on a tie): the one the ready-made scenarios are about. */
    public function mainEarner(): int
    {
        $main = Household::FIRST_ADULT;
        foreach (array_keys($this->adults) as $adult) {
            if ($this->income($adult) > $this->income($main)) {
                $main = $adult;
            }
        }

        return $main;
    }

    /** Share of the adult in the household's incomes, from 0 to 1; null without any income. */
    public function incomeShare(int $adult): ?float
    {
        $total = $this->totalIncome();

        return $total > 0 ? $this->income($adult) / $total : null;
    }

    /** Money the household can draw on without selling a property: savings, euro funds and investments. */
    public function financialReserves(): int
    {
        return $this->precaution + $this->fondsEuros + $this->actions + $this->exotique;
    }

    /** @return list<PropertyAsset> properties other than the main residence, the most valuable first */
    public function otherProperties(): array
    {
        return self::byEquity(array_filter($this->properties, static fn(PropertyAsset $property): bool => !$property->mainResidence && !$property->shares));
    }

    /** @return list<PropertyAsset> shares of paper real estate, the most valuable first */
    public function realEstateShares(): array
    {
        return self::byEquity(array_filter($this->properties, static fn(PropertyAsset $property): bool => $property->shares));
    }

    /** @return list<PropertyAsset> the main residence(s), the most valuable first */
    public function mainResidences(): array
    {
        return self::byEquity(array_filter($this->properties, static fn(PropertyAsset $property): bool => $property->mainResidence));
    }

    /**
     * @param array<int, PropertyAsset> $properties
     *
     * @return list<PropertyAsset>
     */
    private static function byEquity(array $properties): array
    {
        $sorted = array_values($properties);
        usort($sorted, static fn(PropertyAsset $a, PropertyAsset $b): int => [$b->equity, $a->name] <=> [$a->equity, $b->name]);

        return $sorted;
    }
}
