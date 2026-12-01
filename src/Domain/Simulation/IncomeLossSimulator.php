<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\JointAccount;

/**
 * Projection of an income loss, month by month over three years (pure, no database).
 *
 * Each month, the household's incomes are those of the budget, the income of the adult concerned replaced by the
 * scenario's; its spending is the needs, the wants after the cut and the savings unless paused. A shortfall is drawn
 * from the reserves in the order of their availability (ReserveDrawdown): emergency savings, euro funds, then shares
 * and exotic assets; what remains is "uncovered", to be found by letting out or selling a property, the main residence
 * last of all. A month that saves money rebuilds the emergency savings. No interest, no inflation, no tax: indicative
 * landmarks.
 */
final class IncomeLossSimulator
{
    /** A sale or a letting takes months: the plan suggests starting this long before the money is needed. */
    public const int PROPERTY_LEAD_MONTHS = 6;
    /** Shares of paper real estate are sold back within weeks or months. */
    public const int SHARES_LEAD_MONTHS = 3;
    /** Cut of the wants that the levers show as possible when the scenario cuts less. */
    public const int SUGGESTED_WANTS_CUT = 30;

    public static function simulate(HouseholdSituation $situation, IncomeLossScenario $scenario): SimulationResult
    {
        if (!$situation->hasAdult($scenario->adult)) {
            throw new \InvalidArgumentException('Cet adulte ne fait pas partie du foyer.');
        }
        $budgetCut = self::percentOf($situation->wants, $scenario->wantsCutPercent) + ($scenario->pauseSavings ? $situation->savings : 0);
        $spending = $situation->needs + $situation->wants + $situation->savings - $budgetCut;
        $otherIncomes = $situation->totalIncome() - $situation->income($scenario->adult);
        $drawdown = new ReserveDrawdown($situation->precaution, $situation->fondsEuros, $situation->actions, $situation->exotique);
        for ($number = 1; $number <= IncomeLossScenario::HORIZON_MONTHS; ++$number) {
            $drawdown->month($number, $otherIncomes + $scenario->incomeInMonth($number), $spending);
        }
        // What can be found before the main residence: the other properties and the shares of paper real estate.
        $otherEquity = self::equity($situation->otherProperties()) + self::equity($situation->realEstateShares());

        return new SimulationResult(
            $situation,
            $scenario,
            $drawdown->months,
            $drawdown->outlook(),
            $drawdown->worstGap > 0 ? self::levers($situation, $scenario, $drawdown->worstGap, $budgetCut, $drawdown->uncovered > $otherEquity) : [],
            self::plan($situation, $scenario, $drawdown, $spending - $otherIncomes, $budgetCut, $otherEquity),
            self::jointAccount($situation, $scenario),
            $budgetCut,
            $drawdown->precautionEmpty,
            $drawdown->fondsEurosEmpty,
            $drawdown->firstSale,
            $drawdown->firstUncovered,
            $drawdown->uncovered,
        );
    }

    /** @param list<PropertyAsset> $properties */
    private static function equity(array $properties): int
    {
        return array_sum(array_map(static fn(PropertyAsset $property): int => $property->equity, $properties));
    }

    /** Percentage of an amount, rounded to the nearest cent. */
    private static function percentOf(int $amount, int $percent): int
    {
        return intdiv($amount * $percent + 50, 100);
    }

    /** @return list<Lever> */
    private static function levers(HouseholdSituation $situation, IncomeLossScenario $scenario, int $worstGap, int $budgetCut, bool $mainNeeded): array
    {
        $levers = [];
        $possible = ($scenario->pauseSavings ? 0 : $situation->savings)
            + max(0, self::percentOf($situation->wants, self::SUGGESTED_WANTS_CUT) - self::percentOf($situation->wants, $scenario->wantsCutPercent));
        if ($budgetCut > 0 || $possible > 0) {
            $levers[] = new Lever(LeverKind::Budget, $budgetCut, possible: $possible);
        }
        foreach ([
            [LeverKind::Precaution, $situation->precaution],
            [LeverKind::FondsEuros, $situation->fondsEuros],
            [LeverKind::Actions, $situation->actions],
            [LeverKind::Exotique, $situation->exotique],
        ] as [$kind, $amount]) {
            if ($amount > 0) {
                $levers[] = new Lever($kind, $amount, $amount / $worstGap);
            }
        }
        foreach ($situation->realEstateShares() as $shares) {
            $levers[] = new Lever(LeverKind::RealEstateShares, $shares->equity, $shares->equity / $worstGap, $shares->name);
        }
        foreach ($situation->otherProperties() as $property) {
            $levers[] = new Lever(LeverKind::Property, $property->equity, $property->equity / $worstGap, $property->name);
        }
        foreach ($situation->mainResidences() as $property) {
            $levers[] = new Lever(LeverKind::MainResidence, $property->equity, $property->equity / $worstGap, $property->name, needed: $mainNeeded);
        }

        return $levers;
    }

    /**
     * Steps of the suggested plan, in the order of the months. $neededFromAdult is what the adult concerned must earn
     * for the household to make ends meet; $otherEquity, what the properties other than the main residence hold.
     *
     * @return list<PlanStep>
     */
    private static function plan(HouseholdSituation $situation, IncomeLossScenario $scenario, ReserveDrawdown $drawdown, int $neededFromAdult, int $budgetCut, int $otherEquity): array
    {
        if ($drawdown->firstShortfall === null && $drawdown->lowestIncome >= $situation->needs + $situation->wants + $situation->savings) {
            // Nothing to decide: the incomes cover the whole budget, savings included, even in the worst month.
            return [new PlanStep(PlanStepKind::NoShortfall, 1)];
        }
        $steps = $budgetCut > 0 ? [new PlanStep(PlanStepKind::Adjust, 1, $budgetCut)] : [];
        if ($drawdown->firstShortfall === null) {
            $steps[] = new PlanStep(PlanStepKind::NoShortfall, 1);

            return $steps;
        }
        if ($situation->precaution > 0) {
            $steps[] = new PlanStep(PlanStepKind::DrawPrecaution, $drawdown->firstShortfall, $drawdown->worstGap);
        }
        if ($drawdown->firstFondsEurosDraw !== null) {
            $steps[] = new PlanStep(PlanStepKind::DrawFondsEuros, $drawdown->firstFondsEurosDraw);
        }
        if ($drawdown->firstSale !== null) {
            $steps[] = new PlanStep(PlanStepKind::SellInvestments, $drawdown->firstSale);
        }
        if ($drawdown->firstUncovered !== null) {
            array_push($steps, ...self::propertySteps($situation, $drawdown, $drawdown->firstUncovered, $otherEquity));
        }
        // Back, before the end of the horizon, to an income above the spending: the surplus rebuilds the reserves used.
        // An income just equal to the spending leaves nothing to rebuild them with.
        $recovery = $scenario->periodMonths() + 1;
        if ($recovery <= IncomeLossScenario::HORIZON_MONTHS && $scenario->afterCents > $neededFromAdult) {
            $steps[] = new PlanStep(PlanStepKind::Rebuild, $recovery);
        }
        usort($steps, static fn(PlanStep $a, PlanStep $b): int => $a->month <=> $b->month);

        return $steps;
    }

    /**
     * Steps once the financial reserves no longer cover the shortfall, each one only when the previous ones do not
     * suffice: sell back shares of paper real estate, let out or sell another property, the main residence last, then
     * what stays uncovered. A step names its property only when it is the only one of its kind: the plan does not
     * choose between several.
     *
     * @return list<PlanStep>
     */
    private static function propertySteps(HouseholdSituation $situation, ReserveDrawdown $drawdown, int $firstUncovered, int $otherEquity): array
    {
        $steps = [];
        $shares = $situation->realEstateShares();
        if ($shares !== []) {
            $steps[] = new PlanStep(PlanStepKind::SellRealEstateShares, max(1, $firstUncovered - self::SHARES_LEAD_MONTHS), 0, self::onlyName($shares));
        }
        $others = $situation->otherProperties();
        $beyondShares = self::firstMonthAbove($drawdown->uncoveredByMonth, self::equity($shares));
        if ($others !== [] && $beyondShares !== null) {
            $steps[] = new PlanStep(PlanStepKind::Property, max(1, $beyondShares - self::PROPERTY_LEAD_MONTHS), 0, self::onlyName($others));
        }
        $mains = $situation->mainResidences();
        $mainEquity = self::equity($mains);
        $beyondOthers = self::firstMonthAbove($drawdown->uncoveredByMonth, $otherEquity);
        if ($mains !== [] && $beyondOthers !== null) {
            $steps[] = new PlanStep(PlanStepKind::MainResidence, max(1, $beyondOthers - self::PROPERTY_LEAD_MONTHS), 0, self::onlyName($mains));
        }
        $beyondAll = self::firstMonthAbove($drawdown->uncoveredByMonth, $otherEquity + $mainEquity);
        if ($beyondAll !== null) {
            $steps[] = new PlanStep(PlanStepKind::Uncovered, $beyondAll, $drawdown->uncovered - $otherEquity - $mainEquity);
        }

        return $steps;
    }

    /**
     * Name of the property when it is the only one of its kind; empty when there are several.
     *
     * @param list<PropertyAsset> $properties
     */
    private static function onlyName(array $properties): string
    {
        return count($properties) === 1 ? $properties[0]->name : '';
    }

    /** @param array<int, int> $cumulative month => amount */
    private static function firstMonthAbove(array $cumulative, int $threshold): ?int
    {
        foreach ($cumulative as $month => $amount) {
            if ($amount > $threshold) {
                return $month;
            }
        }

        return null;
    }

    private static function jointAccount(HouseholdSituation $situation, IncomeLossScenario $scenario): ?JointAccountImpact
    {
        $partner = $situation->partnerOf($scenario->adult);
        if ($partner === null) {
            return null;
        }
        if ($situation->fixedFirstShare !== null) {
            $share = $partner === Household::FIRST_ADULT ? $situation->fixedFirstShare : JointAccount::FULL - $situation->fixedFirstShare;

            return new JointAccountImpact($partner, $share, $share, true);
        }
        $partnerIncome = $situation->income($partner);

        return new JointAccountImpact(
            $partner,
            self::share($partnerIncome, $situation->income($scenario->adult)),
            self::share($partnerIncome, $scenario->lowestIncome()),
            false,
        );
    }

    /** Share of $income in $income + $other, in millionths, rounded like JointAccount::firstShare (half without incomes). */
    private static function share(int $income, int $other): int
    {
        $total = $income + $other;

        return $total === 0 ? JointAccount::HALF : intdiv($income * JointAccount::FULL * 2 + $total, 2 * $total);
    }
}
