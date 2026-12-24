<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Game;

/**
 * A month of the year of entries: before the first balances ever entered, entered, forgiven (the one missed month of the
 * year), missed, due or later.
 */
enum EntryMonthState: string
{
    case Before = 'before';
    case Entered = 'entered';
    case Forgiven = 'forgiven';
    case Missed = 'missed';
    case Due = 'due';
    case Later = 'later';

    /** French source string, translated by the templates. */
    public function label(): string
    {
        return match ($this) {
            self::Before => 'Avant vos débuts',
            self::Entered => 'Saisi',
            self::Forgiven => 'Pardonné',
            self::Missed => 'Oublié',
            self::Due => 'À saisir',
            self::Later => 'À venir',
        };
    }
}
