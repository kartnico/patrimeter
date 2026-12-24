<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Application\Projection\LongTermView;
use Patrimeter\Domain\Money;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Charts of the Long term tab, in SVG drawn on the server (ChartFrame; no inline style: colours through the classes of the
 * levels, both themes): the levels of the net worth without the main residence stacked year after year, the target of
 * financial independence as a dashed line, and a vertical line at the year it is reached. Each part carries its key
 * (data-part: the level, the set of assumptions, the target) for the highlight of the page (app.js initHighlights).
 * The page says the same in words and in a table: colour never carries the information alone.
 */
final class ProjectionSvg extends AbstractExtension
{
    /** Labels of the years, from the axis. */
    private const float LABELS = 24.0;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly RequestStack $requests,
    ) {}

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('projection_chart', $this->chart(...), ['is_safe' => ['html']]),
            new TwigFunction('projection_comparison', $this->comparison(...), ['is_safe' => ['html']]),
        ];
    }

    public function chart(LongTermView $view): string
    {
        $locale = $this->requests->getCurrentRequest()?->getLocale() ?? 'fr';
        $years = $view->chartYears();
        $last = count($years) - 1;
        $target = $view->target();
        $scale = self::scale($target, array_map(static fn($year): int => self::positiveTotal($year->values), $years));
        $reached = $view->independenceYear();

        $label = $this->translator->trans('Patrimoine hors résidence principale projeté par niveau de %from% à %to%, en euros d\'aujourd\'hui.', ['%from%' => $view->startYear(), '%to%' => $view->endYear()]);
        if ($target !== null) {
            $label .= ' ' . ($reached === null
                ? $this->translator->trans('Cible de %amount% non atteinte.', ['%amount%' => Money::formatRounded($target, $locale)])
                : $this->translator->trans('Cible de %amount% atteinte en %year%.', ['%amount%' => Money::formatRounded($target, $locale), '%year%' => $reached]));
        }

        return ChartFrame::render('sim-chart proj-chart', $label, function (ChartFrame $frame) use ($view, $years, $last, $target, $scale, $reached, $locale): array {
            $svg = self::grid($frame, $scale, $locale);
            // Levels stacked from the bottom; a negative level (loan larger than its property) is drawn as nothing.
            $below = array_fill(0, $last + 1, 0);
            foreach ($view->levels() as $level) {
                $top = [];
                $bottom = [];
                foreach ($years as $index => $year) {
                    $upper = $below[$index] + max(0, $year->value($level));
                    $top[] = sprintf('%.1f %.1f', $frame->x($index, $last), $frame->y($upper, $scale));
                    $bottom[] = sprintf('%.1f %.1f', $frame->x($index, $last), $frame->y($below[$index], $scale));
                    $below[$index] = $upper;
                }
                $svg[] = sprintf('<path class="proj-area level-%1$s" data-part="%1$s" d="M%2$sL%3$sZ"/>', $level->value, implode('L', $top), implode('L', array_reverse($bottom)));
            }
            if ($target !== null) {
                $svg[] = $frame->line('proj-target', $frame->y($target, $scale), 'target');
                $svg[] = ChartFrame::text($frame->left + 4.0, $frame->y($target, $scale) - 6.0, 'sim-label proj-target-label', $this->translator->trans('Cible : %amount%', ['%amount%' => Money::formatRounded($target, $locale)]));
            }
            if ($reached !== null && $reached - $view->startYear() <= $last) {
                $svg[] = sprintf('<line class="proj-reached" data-part="target" x1="%.1f" y1="%.1f" x2="%1$.1f" y2="%.1f"/>', $frame->x($reached - $view->startYear(), $last), $frame->top, $frame->bottom);
            }

            return [...$svg, ...self::years($frame, $view), ChartFrame::text(($frame->left + $frame->right) / 2.0, $frame->bottom + self::LABELS, 'sim-label', (string) ($view->startYear() + intdiv($last, 2)))];
        });
    }

    /**
     * Comparison of the three sets of assumptions: the total year after year with the low assumptions (dashes), the
     * user's own (solid line) and the high ones (dashes and dots), the target dotted, and a ring where each one reaches
     * it. Told apart by their line, not only by their colour.
     */
    public function comparison(LongTermView $view): string
    {
        $locale = $this->requests->getCurrentRequest()?->getLocale() ?? 'fr';
        $last = $view->assumptions()->horizon;
        $runs = ['low' => $view->low(), 'yours' => $view->reference(), 'high' => $view->high()];
        $target = $view->target();
        $totals = [];
        foreach ($runs as $kind => $run) {
            $totals[$kind] = array_map(static fn(int $index): int => $run->year($index)->total(), range(0, $last));
        }
        $scale = self::scale($target, array_merge(...array_values($totals)));

        $years = array_map(static fn($run): string => $run->independenceYear === null ? '—' : (string) $run->independenceYear, $runs);
        $label = $this->translator->trans('Patrimoine hors résidence principale de %from% à %to% selon trois jeux d\'hypothèses ; cible atteinte en %low% (basses), %yours% (les vôtres), %high% (hautes).', [
            '%from%' => $view->startYear(), '%to%' => $view->endYear(), '%low%' => $years['low'], '%yours%' => $years['yours'], '%high%' => $years['high'],
        ]);

        return ChartFrame::render('sim-chart proj-chart', $label, static function (ChartFrame $frame) use ($view, $runs, $totals, $last, $target, $scale, $locale): array {
            $svg = self::grid($frame, $scale, $locale);
            if ($target !== null) {
                $svg[] = $frame->line('proj-compare-target', $frame->y($target, $scale), 'target');
            }
            foreach ($runs as $kind => $run) {
                $points = array_map(static fn(int $index, int $total): string => sprintf('%.1f,%.1f', $frame->x($index, $last), $frame->y($total, $scale)), array_keys($totals[$kind]), $totals[$kind]);
                $svg[] = sprintf('<polyline class="proj-line is-%1$s" data-part="%1$s" points="%2$s"/>', $kind, implode(' ', $points));
                $reached = $run->independenceYear;
                if ($reached !== null && $target !== null && $reached - $view->startYear() <= $last) {
                    $offset = $reached - $view->startYear();
                    $svg[] = sprintf('<circle class="proj-reach" data-part="%s" cx="%.1f" cy="%.1f" r="6"/>', $kind, $frame->x($offset, $last), $frame->y($run->year($offset)->target ?? $target, $scale));
                }
            }

            return [...$svg, ...self::years($frame, $view)];
        });
    }

    /**
     * Highest amount drawn, with some room above.
     *
     * @param list<int> $totals
     */
    private static function scale(?int $target, array $totals): int
    {
        return (int) ceil((float) max(1, $target ?? 1, ...$totals) * 1.08);
    }

    /** @return list<string> two lines across the chart, with their amount */
    private static function grid(ChartFrame $frame, int $scale, string $locale): array
    {
        $svg = [];
        foreach ([1, 2] as $step) {
            $value = intdiv($scale * $step, 3);
            $svg[] = $frame->line('sim-grid', $frame->y($value, $scale));
            $svg[] = $frame->amount($frame->y($value, $scale), Money::formatRounded($value, $locale));
        }

        return $svg;
    }

    /** @return list<string> the axis, with its first and last years */
    private static function years(ChartFrame $frame, LongTermView $view): array
    {
        return [
            $frame->line('sim-axis', $frame->bottom),
            ChartFrame::text($frame->left, $frame->bottom + self::LABELS, 'sim-label is-start', (string) $view->startYear()),
            ChartFrame::text($frame->right, $frame->bottom + self::LABELS, 'sim-label is-end', (string) $view->endYear()),
        ];
    }

    /** @param array<string, int> $values */
    private static function positiveTotal(array $values): int
    {
        return array_sum(array_map(static fn(int $value): int => max(0, $value), $values));
    }
}
