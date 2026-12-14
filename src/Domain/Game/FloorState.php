<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Game;

/**
 * State of a floor of the pyramid of habits this month. A floor once built that no longer holds (its condition, or
 * that of a floor below it, is no longer met) is to rebuild: the stake of the pyramid. Its stars stay earned.
 */
enum FloorState: string
{
    case Built = 'built';
    case Building = 'building';
    case Rebuild = 'rebuild';
    case Upcoming = 'upcoming';

    /** French source string, translated by the templates. */
    public function label(): string
    {
        return match ($this) {
            self::Built => 'Construit',
            self::Building => 'En construction',
            self::Rebuild => 'À reconstruire',
            self::Upcoming => 'À venir',
        };
    }
}
