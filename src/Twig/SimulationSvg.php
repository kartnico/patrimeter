<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Money;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\ProjectionMonth;
use Patrimeter\Domain\Simulation\SimulationResult;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Drawings of the Simulation page, in SVG (no inline style: colours through CSS classes, both themes):
 * - the chart of the reserves over the horizon: emergency savings, euro funds and investments stacked, and below the
 *   axis a mark for each month that no reserve covers any more;
 * - the strip of a scenario card: one cell per month, in the colour of the deepest reserve used that month.
 * The page says the same in words and in a table: colour never carries the information alone.
 */
final class SimulationSvg
{
    /** Room on the left for the amounts of the scale ("113 584 €"). */
    private const float LEFT = 86.0;
    private const float RIGHT = 632.0;
    private const float TOP = 14.0;
    private const float BOTTOM = 186.0;
    private const float MARK_Y = 194.0;
    private const float MARK_HEIGHT = 8.0;
    private const float LABEL_Y = 222.0;
    /** Months labelled on the axis. */
    private const array TICKS = [1, 12, 24, 36];

    public function __construct(private readonly TranslatorInterface $translator) {}

    /** Chart of the reserves, month 0 being today. */
    public function chart(SimulationResult $result, string $locale): string
    {
        $scale = max(1, $result->highestReserves());
        $situation = $result->situation;
        $points = [[$situation->precaution, $situation->fondsEuros, $situation->actions + $situation->exotique]];
        foreach ($result->months as $month) {
            $points[] = [$month->precaution, $month->fondsEuros, $month->investments];
        }
        $svg = [];
        // Bands from the top down, so that each lower one is drawn over the one above it.
        foreach ([['sim-investments', 3], ['sim-fonds-euros', 2], ['sim-precaution', 1]] as [$class, $layers]) {
            $top = [];
            foreach ($points as $index => $values) {
                $top[] = sprintf('%.1f %.1f', $this->x($index), $this->y(array_sum(array_slice($values, 0, $layers)), $scale));
            }
            $svg[] = sprintf('<path class="sim-area %s" d="M%.1f %.1fL%sL%.1f %.1fZ"/>', $class, self::LEFT, self::BOTTOM, implode('L', $top), self::RIGHT, self::BOTTOM);
        }
        foreach ($result->months as $month) {
            if ($month->uncovered > 0) {
                $svg[] = sprintf('<rect class="sim-uncovered" x="%.1f" y="%.1f" width="%.1f" height="%.1f"/>', $this->x($month->number - 1) + 1.0, self::MARK_Y, $this->x(1) - $this->x(0) - 2.0, self::MARK_HEIGHT);
            }
        }
        $svg[] = sprintf('<line class="sim-axis" x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f"/>', self::LEFT, self::BOTTOM, self::RIGHT, self::BOTTOM);
        $svg[] = sprintf('<line class="sim-grid" x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f"/>', self::LEFT, self::TOP, self::RIGHT, self::TOP);
        $svg[] = $this->text(self::LEFT - 6.0, self::TOP + 4.0, 'sim-label is-end', Money::formatRounded($scale, $locale));
        $svg[] = $this->text(self::LEFT - 6.0, self::BOTTOM + 4.0, 'sim-label is-end', Money::formatRounded(0, $locale));
        foreach (self::TICKS as $tick) {
            $class = match ($tick) {
                1 => 'sim-label is-start',
                IncomeLossScenario::HORIZON_MONTHS => 'sim-label is-end',
                default => 'sim-label',
            };
            $x = $tick === 1 ? $this->x(0) : $this->x($tick);
            $svg[] = $this->text($x, self::LABEL_Y, $class, $this->translator->trans('Mois %number%', ['%number%' => $tick]));
        }

        return sprintf(
            '<svg class="sim-chart" viewBox="0 0 640 232" role="img" aria-label="%s">%s</svg>',
            htmlspecialchars($this->summary($result), ENT_QUOTES | ENT_HTML5),
            implode('', $svg),
        );
    }

    /** Strip of a scenario card: decorative, the card says the same in words. */
    public function strip(SimulationResult $result): string
    {
        $cells = [];
        $previous = [$result->situation->precaution, $result->situation->fondsEuros, $result->situation->actions + $result->situation->exotique];
        foreach ($result->months as $month) {
            $cells[] = sprintf('<rect class="sim-cell %s" x="%d" y="0" width="9" height="10"/>', self::source($month, $previous), ($month->number - 1) * 10);
            $previous = [$month->precaution, $month->fondsEuros, $month->investments];
        }

        return '<svg class="sim-strip" viewBox="0 0 359 10" preserveAspectRatio="none" aria-hidden="true">' . implode('', $cells) . '</svg>';
    }

    /**
     * Deepest reserve used in the month: none, emergency savings, euro funds, investments, or none left.
     *
     * @param array{int, int, int} $previous reserves at the end of the month before
     */
    private static function source(ProjectionMonth $month, array $previous): string
    {
        return match (true) {
            $month->uncovered > 0 => 'is-uncovered',
            $month->investments < $previous[2] => 'is-investments',
            $month->fondsEuros < $previous[1] => 'is-fonds-euros',
            $month->precaution < $previous[0] => 'is-precaution',
            default => 'is-none',
        };
    }

    /** What the chart shows, said in words for screen readers. */
    private function summary(SimulationResult $result): string
    {
        $parts = [$this->translator->trans('Épargne disponible sur 36 mois')];
        if ($result->precautionEmptyMonth !== null) {
            $parts[] = $this->translator->trans('épargne de précaution épuisée au mois %number%', ['%number%' => $result->precautionEmptyMonth]);
        }
        if ($result->fondsEurosEmptyMonth !== null) {
            $parts[] = $this->translator->trans('fonds euros épuisés au mois %number%', ['%number%' => $result->fondsEurosEmptyMonth]);
        }
        if ($result->firstUncoveredMonth !== null) {
            $parts[] = $this->translator->trans('mois non couverts à partir du mois %number%', ['%number%' => $result->firstUncoveredMonth]);
        }

        return implode(' ; ', $parts) . '.';
    }

    private function x(int $index): float
    {
        return self::LEFT + (float) $index * (self::RIGHT - self::LEFT) / (float) IncomeLossScenario::HORIZON_MONTHS;
    }

    private function y(int $cents, int $scale): float
    {
        return self::BOTTOM - (float) max(0, $cents) / (float) $scale * (self::BOTTOM - self::TOP);
    }

    private function text(float $x, float $y, string $class, string $content): string
    {
        return sprintf('<text class="%s" x="%.1f" y="%.1f">%s</text>', $class, $x, $y, htmlspecialchars($content, ENT_QUOTES | ENT_HTML5));
    }
}
