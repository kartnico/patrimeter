<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * A loan of the Simulation page, Crédit tab: the amount borrowed, its duration and its yearly rate, fixed and
 * insurance aside, repaid by constant monthly payments. Amounts in cents, the rate in basis points (3.5 % = 350).
 */
final class Credit
{
    public const int MIN_AMOUNT = 10_000;
    public const int MAX_AMOUNT = 500_000_000;
    public const int MAX_MONTHS = 360;
    public const int MAX_RATE = 2_000;
    /** A monthly rate in basis points is the yearly one over 12, and a basis point is 1/10,000. */
    private const int MONTHLY_DIVISOR = 120_000;

    public function __construct(
        public readonly int $amount,
        public readonly int $months,
        public readonly int $rate,
    ) {
        if ($amount < self::MIN_AMOUNT || $amount > self::MAX_AMOUNT || $months < 1 || $months > self::MAX_MONTHS || $rate < 0 || $rate > self::MAX_RATE) {
            throw new \InvalidArgumentException('Crédit hors limites.');
        }
    }

    /**
     * Monthly payment, rounded up to the cent so that the last one, which settles the rounding (years()), is never
     * larger than the others.
     */
    public function monthlyPayment(): int
    {
        if ($this->rate === 0) {
            return intdiv($this->amount + $this->months - 1, $this->months);
        }
        $monthly = self::monthly($this->rate);

        return (int) ceil((float) $this->amount * $monthly / (1.0 - (1.0 + $monthly) ** -$this->months) - 1e-6);
    }

    /** The amount that a monthly payment repays over $months at $rate (the examples sized on a payment). */
    public static function amountFor(int $payment, int $months, int $rate): int
    {
        if ($rate === 0) {
            return $payment * $months;
        }

        return (int) round((float) $payment * (1.0 - (1.0 + self::monthly($rate)) ** -$months) / self::monthly($rate));
    }

    /**
     * Repayment month by month: the interest of each month and the capital still owed after its payment. Interest of a
     * month: the capital owed times the monthly rate, rounded down to the cent; with the payment rounded up, each month
     * repays some capital, even for a small loan over a long time, and the last one settles the rest.
     *
     * @return list<array{interest: int, owed: int}> the first month first
     */
    public function schedule(): array
    {
        $payment = $this->monthlyPayment();
        $owed = $this->amount;
        $schedule = [];
        for ($month = 1; $month <= $this->months; ++$month) {
            $interest = intdiv($owed * $this->rate, self::MONTHLY_DIVISOR);
            $owed -= $month === $this->months ? $owed : min($owed, $payment - $interest);
            $schedule[] = ['interest' => $interest, 'owed' => $owed];
        }

        return $schedule;
    }

    /** Cost of the credit: all the interest paid. */
    public function interest(): int
    {
        return array_sum(array_column($this->schedule(), 'interest'));
    }

    private static function monthly(int $rate): float
    {
        return (float) $rate / (float) self::MONTHLY_DIVISOR;
    }
}
