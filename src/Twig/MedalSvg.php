<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Application\Game\ChallengeCard;

/**
 * Medal of a challenge in SVG: its icon in a ring cut into as many arcs as it has stars, from the top, those earned in
 * colour. The colours are those of the budget flows, with the same meaning as on the goals: green, every star earned;
 * blue, under way; grey, not started. Decorative: the stars are said in words beside it.
 */
final class MedalSvg
{
    private const float RADIUS = 42.0;
    private const float GAP = 9.0;
    private const array COLOURS = ['complete' => 'is-savings', 'started' => 'is-needs', 'new' => 'is-available'];

    public static function render(ChallengeCard $card): string
    {
        $slot = 2.0 * M_PI * self::RADIUS / (float) $card->result->maxStars();
        $arcs = '';
        for ($star = 0; $star < $card->result->maxStars(); ++$star) {
            $arcs .= sprintf(
                '<circle class="medal-arc%s" cx="50" cy="50" r="%.0f" stroke-dasharray="%.1f %.1f" stroke-dashoffset="%.1f"/>',
                $star < $card->stars ? ' is-earned' : '',
                self::RADIUS,
                $slot - self::GAP,
                2.0 * M_PI * self::RADIUS - $slot + self::GAP,
                -$slot * (float) $star - self::GAP / 2.0,
            );
        }

        return sprintf(
            '<svg class="medal %s" viewBox="0 0 100 100" aria-hidden="true"><circle class="medal-disc" cx="50" cy="50" r="36"/><g transform="rotate(-90 50 50)">%s</g><path class="medal-icon" transform="translate(30.5 30.5) scale(1.625)" d="%s"/></svg>',
            self::COLOURS[$card->state()] ?? '',
            $arcs,
            Icons::PATHS[$card->challenge()->icon()] ?? '',
        );
    }
}
