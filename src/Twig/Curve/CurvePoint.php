<?php

declare(strict_types=1);

namespace Patrimeter\Twig\Curve;

use Patrimeter\Domain\Month;

/** A month of the past on the curve of the net worth, or a year to come. */
final readonly class CurvePoint
{
    /**
     * @param int                  $at     months since the first point of the curve
     * @param string               $label  its date, and what happened then
     * @param array{int, int, int} $values in cents: net, owned and owed; for a year to come, with the user's assumptions, the low and the high ones
     * @param ?Month               $month  month to open, null for a year to come
     */
    public function __construct(
        public int $at,
        public string $label,
        public array $values,
        public ?Month $month = null,
    ) {}
}
