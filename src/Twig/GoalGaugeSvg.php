<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

/**
 * Gauge of a savings goal in SVG: a ring that fills up from the top, clockwise, with the share of the target reached.
 * Decorative: the page writes this share in the middle of the ring. Colours through CSS classes (.goal-ring).
 */
final class GoalGaugeSvg
{
    private const float TURN = 2.0 * M_PI * 42.0;
    /** Half the thickness of the ring: its arc has round ends, which stay within the share drawn. */
    private const float END = 4.5;
    /** Shortest arc, without its round ends: a goal just started already shows a dot. */
    private const float SHORTEST = 0.1;

    /** @param int $percent share of the target reached, from 0 to 100 (GoalProgress::percent()) */
    public static function render(int $percent): string
    {
        [$start, $length] = $percent >= 100
            ? [0.0, self::TURN]
            : [self::END, max(self::SHORTEST, self::TURN * (float) $percent / 100.0 - 2.0 * self::END)];

        return sprintf(
            '<svg class="goal-ring" viewBox="0 0 100 100" aria-hidden="true"><g transform="rotate(-90 50 50)"><circle class="goal-ring-track" cx="50" cy="50" r="42"/>%s</g></svg>',
            $percent <= 0 ? '' : sprintf('<circle class="goal-ring-reached" cx="50" cy="50" r="42" stroke-dasharray="%.1f %.1f" stroke-dashoffset="%.1f"/>', $length, self::TURN, -$start),
        );
    }
}
