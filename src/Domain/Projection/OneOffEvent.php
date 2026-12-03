<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Projection;

use Patrimeter\Domain\Level;
use Patrimeter\Domain\Money;

/**
 * One-off event of the projection: an inheritance, a purchase, works… A signed amount in today's euros (positive: put
 * into the level; negative: taken from it), at the end of a year, on a level other than the main residence.
 */
final class OneOffEvent
{
    public const int NAME_MAX = 60;

    public function __construct(
        public readonly string $name,
        public readonly int $year,
        public readonly int $amountCents,
        public readonly Level $level,
    ) {
        $length = mb_strlen($name);
        if ($length < 1 || $length > self::NAME_MAX || preg_match('/[\x00-\x1F\x7F]/u', $name) === 1
            || $level === Level::Residence || abs($amountCents) > Money::MAX_CENTS || $amountCents === 0) {
            throw new \InvalidArgumentException('Événement invalide.');
        }
    }
}
