<?php

declare(strict_types=1);

namespace Patrimeter\Application\Projection;

use Patrimeter\Domain\Projection\WealthProjection;

/**
 * Card of a set of assumptions at the top of Simulation › Long term: the low assumptions (the returns of the set shown
 * − 1.5 point), the set shown (a set saved, or the starting values), the high ones (+ 1.5 point), then the starting
 * values and the other sets saved. A card opens the page with its results.
 */
final class AssumptionCard
{
    /** @param array<string, int|string> $query address of the page that shows this card's results */
    public function __construct(
        /** low, high, defaults (the starting values) or saved */
        public readonly string $kind,
        /** Name of a saved set; null for the others (named by the page). */
        public readonly ?string $name,
        public readonly array $query,
        public readonly WealthProjection $projection,
        public readonly bool $selected,
    ) {}

    /** Age of the first adult the year of independence, null if unknown or never. */
    public function age(): ?int
    {
        $year = $this->projection->independenceYear;

        return $year === null ? null : $this->projection->age(1, $year);
    }
}
