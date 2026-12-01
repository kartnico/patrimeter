<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * The household's financial reserves while IncomeLossSimulator projects a scenario, month after month (pure, mutable).
 *
 * A month that lacks money draws on the emergency savings, then the euro funds, then the shares and exotic assets;
 * what they no longer cover is "uncovered". A month that saves money rebuilds the emergency savings first. Along the
 * way, it notes the months the plan relies on. Its public fields are read once the last month is recorded.
 *
 * @internal
 */
final class ReserveDrawdown
{
    /** @var list<ProjectionMonth> */
    public array $months = [];
    /** First month whose spending exceeds the incomes; null if none. */
    public ?int $firstShortfall = null;
    /** First month that leaves the emergency savings at zero; null if none. */
    public ?int $precautionEmpty = null;
    /**
     * First month that draws on the euro funds; null if none. It can come after $precautionEmpty: a month whose
     * shortfall the emergency savings cover exactly leaves them at zero without touching the euro funds.
     */
    public ?int $firstFondsEurosDraw = null;
    /** First month that leaves the euro funds at zero; null if none. */
    public ?int $fondsEurosEmpty = null;
    /** First month that sells shares or exotic assets; null if none. */
    public ?int $firstSale = null;
    /** First month no financial reserve covers in full; null if none. */
    public ?int $firstUncovered = null;
    /** Euro funds drawn over the horizon. */
    public int $fromFondsEuros = 0;
    /** Shares and exotic assets sold over the horizon. */
    public int $fromInvestments = 0;
    /** Shortfall that no financial reserve covered, summed over the horizon. */
    public int $uncovered = 0;
    /** @var array<int, int> uncovered shortfall summed up to each month (month => amount) */
    public array $uncoveredByMonth = [];
    /** Lowest monthly incomes of the household. */
    public int $lowestIncome = PHP_INT_MAX;
    /** Largest monthly shortfall; zero when the incomes always cover the spending. */
    public int $worstGap = 0;

    public function __construct(
        private int $precaution,
        private int $fondsEuros,
        private int $actions,
        private int $exotique,
    ) {}

    /** Records month $number of the projection: the household's incomes against its spending. */
    public function month(int $number, int $income, int $spending): void
    {
        $this->lowestIncome = min($this->lowestIncome, $income);
        $gap = $spending - $income;
        $this->worstGap = max($this->worstGap, $gap);
        $left = 0;
        if ($gap > 0) {
            $left = $this->cover($number, $gap);
        } else {
            // A month that saves money rebuilds the emergency savings first.
            $this->precaution -= $gap;
        }
        $this->uncoveredByMonth[$number] = $this->uncovered;
        $this->months[] = new ProjectionMonth($number, $income, $spending, $this->precaution, $this->fondsEuros, $this->actions + $this->exotique, $left);
    }

    /** How serious the projection is: the deepest reserve it had to draw on. */
    public function outlook(): Outlook
    {
        return match (true) {
            $this->fromInvestments > 0 || $this->uncovered > 0 => Outlook::Critical,
            $this->fromFondsEuros > 0 => Outlook::Tight,
            default => Outlook::Covered,
        };
    }

    /** Draws a month's shortfall from the reserves, in their order; returns what none of them covered. */
    private function cover(int $number, int $gap): int
    {
        $this->firstShortfall ??= $number;
        $gap = self::draw($this->precaution, $gap);
        if ($this->precaution === 0) {
            $this->precautionEmpty ??= $number;
        }
        $gap = $this->sellInvestments($number, $this->drawFondsEuros($number, $gap));
        if ($gap > 0) {
            $this->firstUncovered ??= $number;
            $this->uncovered += $gap;
        }

        return $gap;
    }

    private function drawFondsEuros(int $number, int $gap): int
    {
        if ($gap === 0) {
            return 0;
        }
        $left = self::draw($this->fondsEuros, $gap);
        if ($left < $gap) {
            $this->firstFondsEurosDraw ??= $number;
            $this->fromFondsEuros += $gap - $left;
        }
        if ($this->fondsEuros === 0) {
            $this->fondsEurosEmpty ??= $number;
        }

        return $left;
    }

    private function sellInvestments(int $number, int $gap): int
    {
        if ($gap === 0) {
            return 0;
        }
        $left = self::draw($this->exotique, self::draw($this->actions, $gap));
        if ($left < $gap) {
            $this->firstSale ??= $number;
            $this->fromInvestments += $gap - $left;
        }

        return $left;
    }

    /** Takes what it can of $gap from $reserve; returns what is left to find. */
    private static function draw(int &$reserve, int $gap): int
    {
        $taken = min($reserve, $gap);
        $reserve -= $taken;

        return $gap - $taken;
    }
}
