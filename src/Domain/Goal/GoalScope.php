<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Goal;

/**
 * What a savings goal measures: the whole net worth, the net worth without the main residence (which houses the
 * household and gives nothing to draw from: the measure of financial independence), one pyramid level, or chosen
 * accounts.
 */
enum GoalScope: string
{
    case NetWorth = 'net';
    case NetWorthWithoutResidence = 'net_excl_residence';
    case Level = 'level';
    case Accounts = 'accounts';

    public function label(): string
    {
        return match ($this) {
            self::NetWorth => 'Patrimoine net',
            self::NetWorthWithoutResidence => 'Patrimoine net hors résidence principale',
            self::Level => 'Un niveau de la pyramide',
            self::Accounts => 'Des comptes choisis',
        };
    }
}
