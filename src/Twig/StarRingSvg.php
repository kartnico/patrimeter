<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

/**
 * Ring of all the stars in SVG, beside the star to aim at now: those earned in green, from the top, then the next ones in
 * orange, around a star drawn like the one of the menu. Decorative: the sentence beside it gives the numbers. Colours
 * through CSS classes (.star-ring).
 */
final class StarRingSvg
{
    private const float RADIUS = 42.0;
    private const float TURN = 2.0 * M_PI * self::RADIUS;
    /** From the end of an arc to the middle of the gap before the next one: half its thickness (round end), and 1.5. */
    private const float REACH = 5.5;
    /** Shortest arc of the next star, without its round ends: always seen, whatever its share of the ring. */
    private const float SHORTEST = 7.0;

    /** @param int $next stars aimed at (0 once they are all earned) */
    public static function render(int $stars, int $next, int $total): string
    {
        return sprintf(
            '<svg class="star-ring" viewBox="0 0 100 100" aria-hidden="true"><g transform="rotate(-90 50 50)"><circle class="star-ring-track" cx="50" cy="50" r="42"/>%s</g><path class="star-ring-icon" transform="translate(27 26) scale(1.92)" d="%s"/></svg>',
            $stars >= $total ? '<circle class="star-ring-earned" cx="50" cy="50" r="42"/>' : self::arcs($stars, max(1, $next), $total),
            Icons::PATHS['star'],
        );
    }

    /** The arc of the next stars follows the one of the stars earned; near the end of the turn, it takes its room on it. */
    private static function arcs(int $stars, int $next, int $total): string
    {
        $length = max(self::SHORTEST, self::TURN * (float) $next / (float) $total - 2.0 * self::REACH);
        $earned = min(self::TURN * (float) $stars / (float) $total - self::REACH, self::TURN - $length - 4.0 * self::REACH);
        if ($stars === 0) {
            return self::arc('next', 0.0, $length);
        }

        return self::arc('earned', 0.0, max(0.1, $earned)) . self::arc('next', max(0.1, $earned) + 2.0 * self::REACH, $length);
    }

    private static function arc(string $name, float $start, float $length): string
    {
        return sprintf('<circle class="star-ring-%s" cx="50" cy="50" r="42" stroke-dasharray="%.1f %.1f" stroke-dashoffset="%.1f"/>', $name, $length, self::TURN, -$start);
    }
}
