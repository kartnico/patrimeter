<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * Example purchases of the Crédit tab, sized on the household's income of the month: a house, a car, household
 * appliances, bought without a down payment. Round prices, usual durations, example rates and changes of value (a
 * house keeps its price, a car loses 15 % a year, appliances are not counted), all of them to be changed in the form.
 */
enum CreditExample: string
{
    case House = 'maison';
    case Car = 'voiture';
    case Appliances = 'electromenager';

    /** Name shown (translation key). */
    public function label(): string
    {
        return match ($this) {
            self::House => 'Maison',
            self::Car => 'Voiture',
            self::Appliances => 'Électroménager',
        };
    }

    /** How the example is sized (translation key). */
    public function rule(): string
    {
        return match ($this) {
            self::House => 'Une mensualité de 30 % de vos revenus, sur 20 ans',
            self::Car => 'Six mois de revenus, sur 5 ans',
            self::Appliances => 'Un demi-mois de revenus, sur 2 ans',
        };
    }

    public function purchase(HouseholdSituation $situation): Purchase
    {
        $income = $situation->totalIncome();
        // Duration in months, example rate in basis points, and the step the amount is rounded down to.
        [$months, $rate, $step] = match ($this) {
            self::House => [240, 350, 500_000],
            self::Car => [60, 600, 50_000],
            self::Appliances => [24, 800, 10_000],
        };
        $amount = match ($this) {
            self::House => Credit::amountFor(intdiv($income * 30, 100), $months, $rate),
            self::Car => $income * 6,
            self::Appliances => intdiv($income, 2),
        };

        $valueChange = match ($this) {
            self::House => 0,
            self::Car => -1_500,
            self::Appliances => null,
        };

        return new Purchase(min(Credit::MAX_AMOUNT, max($step, intdiv($amount, $step) * $step)), 0, $months, $rate, $valueChange);
    }
}
