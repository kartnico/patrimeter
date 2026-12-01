<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * Real estate the household could turn into money: a property, sold or let out over several months, or shares of paper
 * real estate (SCPI, OPCI, SIIC, SCI), sold back within weeks or months at a price that varies.
 */
final class PropertyAsset
{
    public function __construct(
        /** Name given by the user (data, shown escaped). */
        public readonly string $name,
        /** On the residence level of the pyramid: always the last resort. */
        public readonly bool $mainResidence,
        /** Retained value minus the loans tied to it, in cents (zero or more). */
        public readonly int $equity,
        /** Shares of paper real estate rather than a property: they are sold back, never let out. */
        public readonly bool $shares = false,
    ) {
        if ($mainResidence && $shares) {
            throw new \InvalidArgumentException('Une résidence principale n\'est pas de l\'immobilier papier.');
        }
        if ($equity < 0) {
            throw new \InvalidArgumentException('Valeur nette négative.');
        }
    }
}
