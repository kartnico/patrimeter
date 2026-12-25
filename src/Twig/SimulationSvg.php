<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Money;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\SimulationResult;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Drawings of the Simulation page, in SVG (no inline style: colours through CSS classes, both themes):
 * - the chart of the reserves over the horizon (ChartFrame): emergency savings, euro funds and investments stacked, and below the
 *   axis a mark for each month that no reserve covers any more;
 * - the strip of a scenario card: the months on a neutral track, those no reserve covers in red, a notch at the end of
 *   each year.
 * Each part carries its key (data-part) for the highlight of the page (app.js initHighlights). The page says the same in
 * words and in a table: colour never carries the information alone.
 */
final class SimulationSvg
{
    /** Marks of the months that no reserve covers, then labels of the months, from the axis. */
    private const float MARKS = 8.0;
    private const float MARK_HEIGHT = 8.0;
    private const float LABELS = 36.0;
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

        return ChartFrame::render('sim-chart', $this->summary($result), function (ChartFrame $frame) use ($result, $points, $scale, $locale): array {
            $last = IncomeLossScenario::HORIZON_MONTHS;
            $svg = [];
            // Bands stacked from the bottom, each between the total below it and its own top: one faded by the highlight
            // does not show another through it.
            foreach (['precaution' => 1, 'fonds-euros' => 2, 'investments' => 3] as $part => $layers) {
                $top = [];
                $bottom = [];
                foreach ($points as $index => $values) {
                    $top[] = sprintf('%.1f %.1f', $frame->x($index, $last), $frame->y(array_sum(array_slice($values, 0, $layers)), $scale));
                    $bottom[] = sprintf('%.1f %.1f', $frame->x($index, $last), $frame->y(array_sum(array_slice($values, 0, $layers - 1)), $scale));
                }
                $svg[] = sprintf('<path class="sim-area sim-%1$s" data-part="%1$s" d="M%2$sL%3$sZ"/>', $part, implode('L', $top), implode('L', array_reverse($bottom)));
            }
            foreach ($result->months as $month) {
                if ($month->uncovered > 0) {
                    $svg[] = sprintf('<rect class="sim-uncovered" data-part="uncovered" x="%.1f" y="%.1f" width="%.1f" height="%.1f"/>', $frame->x($month->number - 1, $last) + 1.0, $frame->bottom + self::MARKS, $frame->x(1, $last) - $frame->x(0, $last) - 2.0, self::MARK_HEIGHT);
                }
            }
            $svg[] = $frame->line('sim-axis', $frame->bottom);
            $svg[] = $frame->line('sim-grid', $frame->top);
            $svg[] = $frame->amount($frame->top, Money::formatRounded($scale, $locale));
            $svg[] = $frame->amount($frame->bottom, Money::formatRounded(0, $locale));
            foreach (self::TICKS as $tick) {
                $class = match ($tick) {
                    1 => 'sim-label is-start',
                    $last => 'sim-label is-end',
                    default => 'sim-label',
                };
                $svg[] = ChartFrame::text($frame->x($tick === 1 ? 0 : $tick, $last), $frame->bottom + self::LABELS, $class, $this->translator->trans('Mois %number%', ['%number%' => $tick]));
            }

            return $svg;
        });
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

        return implode($this->translator->trans(' ; '), $parts) . '.';
    }
}
