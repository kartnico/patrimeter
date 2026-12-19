<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

use Patrimeter\Domain\AdviceSeverity;

/**
 * How serious a scenario is, from the deepest reserve the household would have to use: the emergency savings alone
 * (covered), the euro funds too (tight), or more, investments or a property (critical). For a credit (CreditResult):
 * its payment fits without touching the wants (covered), the wants must shrink (tight), or money is missing (critical).
 */
enum Outlook: string
{
    case Covered = 'covered';
    case Tight = 'tight';
    case Critical = 'critical';

    /** Severity shown with the same tag and colours as the advice of the wealth page. */
    public function severity(): AdviceSeverity
    {
        return match ($this) {
            self::Covered => AdviceSeverity::Ok,
            self::Tight => AdviceSeverity::Warning,
            self::Critical => AdviceSeverity::Alert,
        };
    }

    /** Short label (translation key). */
    public function label(): string
    {
        return match ($this) {
            self::Covered => 'Couverte',
            self::Tight => 'Tendue',
            self::Critical => 'Critique',
        };
    }
}
