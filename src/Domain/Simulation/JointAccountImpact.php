<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * For a couple: how the transfer to the joint account would be shared out. Split by incomes, the partner's share
 * grows as the other income falls; with a fixed split, it does not move, which may no longer be bearable.
 */
final class JointAccountImpact
{
    public function __construct(
        /** The adult whose income does not change. */
        public readonly int $partner,
        /** Their share today, in millionths. */
        public readonly int $shareBefore,
        /** Their share in the month the other income is the lowest, in millionths. */
        public readonly int $shareAtWorst,
        /** The couple chose a fixed split (the shares stay the same). */
        public readonly bool $fixed,
    ) {}
}
