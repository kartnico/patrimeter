<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Money;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\SimulationResult;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Drawings of the Simulation page, in SVG (no inline style: colours through CSS classes, both themes):
 * - the chart of the reserves over the horizon: emergency savings, euro funds and investments stacked, and below the
 *   axis a mark for each month that no reserve covers any more;
 * - the strip of a scenario card: the months on a neutral track, those no reserve covers in red, a notch at the end of
 *   each year.
 * Each part carries its key (data-part) for the highlight of the page (app.js initHighlights). The page says the same in
 * words and in a table: colour never carries the information alone.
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
        // Bands stacked from the bottom, each between the total below it and its own top: one faded by the highlight
        // does not show another through it.
        foreach (['precaution' => 1, 'fonds-euros' => 2, 'investments' => 3] as $part => $layers) {
            $top = [];
            $bottom = [];
            foreach ($points as $index => $values) {
                $top[] = sprintf('%.1f %.1f', $this->x($index), $this->y(array_sum(array_slice($values, 0, $layers)), $scale));
                $bottom[] = sprintf('%.1f %.1f', $this->x($index), $this->y(array_sum(array_slice($values, 0, $layers - 1)), $scale));
            }
            $svg[] = sprintf('<path class="sim-area sim-%1$s" data-part="%1$s" d="M%2$sL%3$sZ"/>', $part, implode('L', $top), implode('L', array_reverse($bottom)));
        }
        foreach ($result->months as $month) {
            if ($month->uncovered > 0) {
                $svg[] = sprintf('<rect class="sim-uncovered" data-part="uncovered" x="%.1f" y="%.1f" width="%.1f" height="%.1f"/>', $this->x($month->number - 1) + 1.0, self::MARK_Y, $this->x(1) - $this->x(0) - 2.0, self::MARK_HEIGHT);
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

    /**
     * Strip of a scenario card: the 36 months on a neutral track, the months no reserve covers in red, a notch and a
     * label at the end of each year. Decorative, the card says the same in words ("Plus aucune réserve financière au
     * mois 30").
     */
    public function strip(SimulationResult $result): string
    {
        $gaps = [];
        $start = null;
        $count = count($result->months);
        foreach ($result->months as $index => $month) {
            if ($month->uncovered > 0) {
                $start ??= $index;
            } elseif ($start !== null) {
                $gaps[] = sprintf('<rect class="sim-gap" x="%d" y="0" width="%d" height="1"/>', $start, $index - $start);
                $start = null;
            }
        }
        if ($start !== null) {
            $gaps[] = sprintf('<rect class="sim-gap" x="%d" y="0" width="%d" height="1"/>', $start, $count - $start);
        }

        // Time markers: a notch at the end of each year, and the years written under the strip.
        $ticks = [];
        $years = [];
        for ($months = 12; $months <= $count; $months += 12) {
            if ($months < $count) {
                $ticks[] = sprintf('<rect class="sim-tick" x="%.2F" y="0" width="0.24" height="1"/>', (float) $months - 0.12);
            }
            $years[] = '<span>' . htmlspecialchars($this->translator->trans('%count% an|%count% ans', ['%count%' => intdiv($months, 12)]), ENT_QUOTES | ENT_HTML5) . '</span>';
        }

        return sprintf(
            '<span class="sim-timeline" aria-hidden="true"><svg class="sim-strip" viewBox="0 0 %1$d 1" preserveAspectRatio="none"><rect class="sim-track" x="0" y="0" width="%1$d" height="1"/>%2$s%3$s</svg><span class="sim-years">%4$s</span></span>',
            max(1, $count),
            implode('', $gaps),
            implode('', $ticks),
            implode('', $years),
        );
    }

    /** What the chart of the reserves shows, said in words for screen readers. */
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
