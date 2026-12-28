<?php

declare(strict_types=1);

namespace Patrimeter\Twig\Curve;

use Patrimeter\Domain\Month;

/**
 * What the curve of the net worth draws (WealthCurveSvg), prepared from the history: one point a month, then one a year
 * for the projection; what happened on the way; and the scale of the amounts, which starts at zero, or below it when the
 * net worth has been negative.
 */
final readonly class WealthCurve
{
    /** Spaces between the lines across the chart, at most. */
    private const int SPACES = 5;
    /** Smallest step between two lines: 10 euros. */
    private const int SMALLEST_STEP = 1_000;

    /** Months between the first and the last point. */
    public int $span;
    /** Lowest and highest amounts of the scale, multiples of the step between two lines. */
    public int $low;
    public int $high;
    public int $step;
    /** Whether something is owed: without any debt, what is owned and the net worth are the same line. */
    public bool $hasDebts;

    /**
     * @param non-empty-list<CurvePoint> $past
     * @param list<CurvePoint>           $future years to come, the first one today
     * @param list<CurveMark>            $marks
     */
    public function __construct(
        public Month $from,
        public array $past,
        public array $future = [],
        public array $marks = [],
    ) {
        $points = [...$past, ...$future];
        $this->span = $points[count($points) - 1]->at;
        $this->hasDebts = array_filter($past, static fn(CurvePoint $point): bool => $point->values[2] !== 0) !== [];
        $values = array_merge(...array_map(static fn(CurvePoint $point): array => $point->values, $points));
        $lowest = min(0, ...$values);
        $highest = max(self::SMALLEST_STEP, ...$values);
        $this->step = self::step($lowest, $highest);
        $this->low = -$this->step * self::spaces(-$lowest, $this->step);
        $this->high = $this->step * self::spaces($highest, $this->step);
    }

    /** The month shown: the last one of the past. */
    public function today(): CurvePoint
    {
        return $this->past[count($this->past) - 1];
    }

    /** Round step between two lines: 1, 2, 2.5 or 5, then zeros. */
    private static function step(int $lowest, int $highest): int
    {
        for ($unit = self::SMALLEST_STEP; ; $unit *= 10) {
            foreach ([10, 20, 25, 50] as $tenths) {
                $step = intdiv($unit * $tenths, 10);
                if (self::spaces(-$lowest, $step) + self::spaces($highest, $step) <= self::SPACES) {
                    return $step;
                }
            }
        }
    }

    /** Steps needed to reach an amount, from zero. */
    private static function spaces(int $amount, int $step): int
    {
        return intdiv($amount + $step - 1, $step);
    }
}
