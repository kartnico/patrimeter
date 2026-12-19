<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * A purchase of the Simulation › Crédit tab: the price of the thing, the down payment, the credit for the rest and,
 * when the user gives it, how the value of the thing changes each year (a car loses some, a house may keep it).
 * Amounts in cents, rates in basis points (−15 % = −1,500).
 */
final class Purchase
{
    public const int MIN_VALUE_CHANGE = -5_000;
    public const int MAX_VALUE_CHANGE = 2_000;

    public readonly Credit $credit;

    public function __construct(
        public readonly int $price,
        public readonly int $downPayment,
        int $months,
        int $rate,
        /** Yearly change of the value; null when the thing is not counted in the net worth (appliances, a trip). */
        public readonly ?int $valueChange = null,
    ) {
        if ($price > Credit::MAX_AMOUNT || $downPayment < 0 || ($valueChange !== null && ($valueChange < self::MIN_VALUE_CHANGE || $valueChange > self::MAX_VALUE_CHANGE))) {
            throw new \InvalidArgumentException('Achat hors limites.');
        }
        $this->credit = new Credit($price - $downPayment, $months, $rate);
    }

    /** Value of the thing $month months after the purchase, rounded to the cent; null when its change is not given. */
    public function value(int $month): ?int
    {
        if ($this->valueChange === null) {
            return null;
        }

        return (int) round((float) $this->price * (1.0 + (float) $this->valueChange / 10_000.0) ** ((float) $month / 12.0));
    }
}
