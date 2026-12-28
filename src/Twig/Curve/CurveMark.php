<?php

declare(strict_types=1);

namespace Patrimeter\Twig\Curve;

/** What happened (a property added, a loan ended), or is to come (a one-off event of the assumptions), on the curve. */
final readonly class CurveMark
{
    /**
     * @param int    $at   months since the first point of the curve
     * @param string $icon name of its icon (Icons)
     */
    public function __construct(
        public int $at,
        public string $name,
        public string $icon,
    ) {}
}
