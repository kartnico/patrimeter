<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * What a purchase on credit would do: to the household's budget of the month, its monthly payment taken first from
 * the income the budget leaves unallocated, then from the savings, then from the wants, what is still missing being a
 * shortfall; to its net worth, month after month while the credit runs.
 */
final class CreditResult
{
    /** Above this share of the income (basis points), banks seldom lend (HCSF, current loans included). */
    public const int USUAL_MAX_SHARE = 3_500;

    public readonly Credit $credit;
    public readonly int $payment;
    /** What the budget of the month does not allocate yet: the income less the needs, the wants and the savings. */
    public readonly int $unallocated;
    public readonly int $fromFree;
    public readonly int $fromSavings;
    public readonly int $fromWants;
    public readonly int $shortfall;
    /** Share of the household's income taken by the payment, in basis points; null without income. */
    public readonly ?int $share;

    public function __construct(
        public readonly Purchase $purchase,
        public readonly HouseholdSituation $situation,
    ) {
        $this->credit = $purchase->credit;
        $this->payment = $this->credit->monthlyPayment();
        $income = $situation->totalIncome();
        $this->unallocated = max(0, $income - $situation->needs - $situation->wants - $situation->savings);
        $this->fromFree = min($this->payment, $this->unallocated);
        $this->fromSavings = min($this->payment - $this->fromFree, $situation->savings);
        $this->fromWants = min($this->payment - $this->fromFree - $this->fromSavings, $situation->wants);
        $this->shortfall = $this->payment - $this->fromFree - $this->fromSavings - $this->fromWants;
        $this->share = $income > 0 ? intdiv($this->payment * 10_000 + intdiv($income, 2), $income) : null;
    }

    /** Covered by what is unallocated and the savings, tight when the wants must shrink, critical with a shortfall. */
    public function outlook(): Outlook
    {
        return match (true) {
            $this->shortfall > 0 => Outlook::Critical,
            $this->fromWants > 0 => Outlook::Tight,
            default => Outlook::Covered,
        };
    }

    public function isAboveUsualShare(): bool
    {
        return $this->share !== null && $this->share > self::USUAL_MAX_SHARE;
    }

    /** The down payment is more than the savings and investments the household could draw on without selling a property. */
    public function isDownPaymentAboveReserves(): bool
    {
        return $this->purchase->downPayment > $this->situation->financialReserves();
    }

    /**
     * The net worth month after month, from the purchase (month 0) to the last payment, with the purchase and without
     * it. With it: the net worth of today, less the down payment, plus the value of the thing (nothing when its change
     * is not given), less the capital still owed, the payments coming out of the income. Without it: the net worth of
     * today, plus the payments made so far, saved instead. The gap between the two is what the purchase costs: the
     * interest paid and the value lost. Neither the other savings nor the returns are counted.
     *
     * @return non-empty-list<array{month: int, owed: int, value: ?int, wealth: int, without: int}>
     */
    public function timeline(): array
    {
        $today = $this->situation->netWorth;
        $owed = $this->credit->amount;
        $interest = 0;
        $timeline = [['month' => 0, 'owed' => $owed, 'value' => $this->purchase->value(0), 'wealth' => 0, 'without' => $today]];
        foreach ($this->credit->schedule() as $index => $month) {
            $interest += $month['interest'];
            $timeline[] = ['month' => $index + 1, 'owed' => $month['owed'], 'value' => $this->purchase->value($index + 1), 'wealth' => 0, 'without' => $today + $owed - $month['owed'] + $interest];
        }
        foreach ($timeline as $index => $point) {
            $timeline[$index]['wealth'] = $today - $this->purchase->downPayment + ($point['value'] ?? 0) - $point['owed'];
        }

        return $timeline;
    }

    /**
     * The same at the purchase, then at the end of each year of the credit, the last point being the last payment.
     *
     * @return list<array{month: int, owed: int, value: ?int, wealth: int, without: int}>
     */
    public function years(): array
    {
        $timeline = $this->timeline();
        $last = array_key_last($timeline);

        return array_values(array_filter($timeline, static fn(array $point): bool => $point['month'] % 12 === 0 || $point['month'] === $last));
    }
}
