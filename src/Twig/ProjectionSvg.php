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
 * Chart of the Long term tab, in SVG drawn on the server (no inline style: colours through the classes of the levels,
 * both themes): the levels of the net worth without the main residence stacked year after year, the target of
 * financial independence as a dashed line, and a vertical line at the year it is reached. Each part carries its key
 * (data-part: the level, the set of assumptions, the target) for the highlight of the page (app.js initHighlights).
 * The page says the same in words and in a table: colour never carries the information alone.
 */
final class ProjectionSvg extends AbstractExtension
{
    private const float LEFT = 80.0;
    private const float RIGHT = 985.0;
    private const float TOP = 20.0;
    private const float BOTTOM = 300.0;
    private const float LABEL_Y = 326.0;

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
        $count = count($years) - 1;
        $target = $view->target();
        $highest = max(1, $target ?? 1, ...array_map(static fn($year): int => self::positiveTotal($year->values), $years));
        $scale = (int) ceil((float) $highest * 1.08);
        $x = static fn(int $index): float => self::LEFT + (self::RIGHT - self::LEFT) * (float) $index / (float) max(1, $count);
        $y = static fn(int $cents): float => self::BOTTOM - (self::BOTTOM - self::TOP) * (float) max(0, $cents) / (float) $scale;

        $svg = [];
        foreach ([1, 2] as $step) {
            $value = intdiv($scale * $step, 3);
            $svg[] = sprintf('<line class="sim-grid" x1="%.1f" y1="%.1f" x2="%.1f" y2="%2$.1f"/>', self::LEFT, $y($value), self::RIGHT);
            $svg[] = $this->text(self::LEFT - 6.0, $y($value) + 4.0, 'sim-label is-end', Money::formatRounded($value, $locale));
        }
        // Levels stacked from the bottom; a negative level (loan larger than its property) is drawn as nothing.
        $below = array_fill(0, $count + 1, 0);
        foreach ($view->levels() as $level) {
            $top = [];
            $bottom = [];
            foreach ($years as $index => $year) {
                $upper = $below[$index] + max(0, $year->value($level));
                $top[] = sprintf('%.1f %.1f', $x($index), $y($upper));
                $bottom[] = sprintf('%.1f %.1f', $x($index), $y($below[$index]));
                $below[$index] = $upper;
            }
            $svg[] = sprintf('<path class="proj-area level-%1$s" data-part="%1$s" d="M%2$sL%3$sZ"/>', $level->value, implode('L', $top), implode('L', array_reverse($bottom)));
        }
        if ($target !== null) {
            $svg[] = sprintf('<line class="proj-target" data-part="target" x1="%.1f" y1="%.1f" x2="%.1f" y2="%2$.1f"/>', self::LEFT, $y($target), self::RIGHT);
            $svg[] = $this->text(self::LEFT + 4.0, $y($target) - 6.0, 'sim-label proj-target-label', $this->translator->trans('Cible : %amount%', ['%amount%' => Money::formatRounded($target, $locale)]));
        }
        $reached = $view->independenceYear();
        if ($reached !== null && $reached - $view->startYear() <= $count) {
            $svg[] = sprintf('<line class="proj-reached" data-part="target" x1="%.1f" y1="%.1f" x2="%1$.1f" y2="%.1f"/>', $x($reached - $view->startYear()), self::TOP, self::BOTTOM);
        }
        $svg[] = sprintf('<line class="sim-axis" x1="%.1f" y1="%.1f" x2="%.1f" y2="%2$.1f"/>', self::LEFT, self::BOTTOM, self::RIGHT);
        $svg[] = $this->text(self::LEFT, self::LABEL_Y, 'sim-label is-start', (string) $view->startYear());
        $svg[] = $this->text(($x(0) + $x($count)) / 2.0, self::LABEL_Y, 'sim-label', (string) ($view->startYear() + intdiv($count, 2)));
        $svg[] = $this->text(self::RIGHT, self::LABEL_Y, 'sim-label is-end', (string) $view->endYear());

        $label = $this->translator->trans('Patrimoine hors résidence principale projeté par niveau de %from% à %to%, en euros d\'aujourd\'hui.', ['%from%' => $view->startYear(), '%to%' => $view->endYear()]);
        if ($target !== null) {
            $label .= ' ' . ($reached === null
                ? $this->translator->trans('Cible de %amount% non atteinte.', ['%amount%' => Money::formatRounded($target, $locale)])
                : $this->translator->trans('Cible de %amount% atteinte en %year%.', ['%amount%' => Money::formatRounded($target, $locale), '%year%' => $reached]));
        }

        return sprintf('<svg class="sim-chart proj-chart" viewBox="0 0 1000 340" role="img" aria-label="%s">%s</svg>', self::escape($label), implode('', $svg));
    }

    /**
     * Comparison of the three sets of assumptions: the total year after year with the low assumptions (dashes), the
     * user's own (solid line) and the high ones (dashes and dots), the target dotted, and a ring where each one reaches
     * it. Told apart by their line, not only by their colour.
     */
    public function comparison(LongTermView $view): string
    {
        $locale = $this->requests->getCurrentRequest()?->getLocale() ?? 'fr';
        $count = $view->assumptions()->horizon;
        $runs = ['low' => $view->low(), 'yours' => $view->reference(), 'high' => $view->high()];
        $target = $view->target();
        $highest = $target ?? 1;
        foreach ($runs as $run) {
            for ($index = 0; $index <= $count; ++$index) {
                $highest = max($highest, $run->year($index)->total());
            }
        }
        $scale = (int) ceil((float) max(1, $highest) * 1.08);
        $x = static fn(int $index): float => self::LEFT + (self::RIGHT - self::LEFT) * (float) $index / (float) max(1, $count);
        $y = static fn(int $cents): float => self::BOTTOM - (self::BOTTOM - self::TOP) * (float) max(0, $cents) / (float) $scale;

        $svg = [];
        foreach ([1, 2] as $step) {
            $value = intdiv($scale * $step, 3);
            $svg[] = sprintf('<line class="sim-grid" x1="%.1f" y1="%.1f" x2="%.1f" y2="%2$.1f"/>', self::LEFT, $y($value), self::RIGHT);
            $svg[] = $this->text(self::LEFT - 6.0, $y($value) + 4.0, 'sim-label is-end', Money::formatRounded($value, $locale));
        }
        if ($target !== null) {
            $svg[] = sprintf('<line class="proj-compare-target" data-part="target" x1="%.1f" y1="%.1f" x2="%.1f" y2="%2$.1f"/>', self::LEFT, $y($target), self::RIGHT);
        }
        foreach ($runs as $kind => $run) {
            $points = [];
            for ($index = 0; $index <= $count; ++$index) {
                $points[] = sprintf('%.1f,%.1f', $x($index), $y($run->year($index)->total()));
            }
            $svg[] = sprintf('<polyline class="proj-line is-%1$s" data-part="%1$s" points="%2$s"/>', $kind, implode(' ', $points));
            $reached = $run->independenceYear;
            if ($reached !== null && $target !== null && $reached - $view->startYear() <= $count) {
                $offset = $reached - $view->startYear();
                $svg[] = sprintf('<circle class="proj-reach" data-part="%s" cx="%.1f" cy="%.1f" r="6"/>', $kind, $x($offset), $y($run->year($offset)->target ?? $target));
            }
        }
        $svg[] = sprintf('<line class="sim-axis" x1="%.1f" y1="%.1f" x2="%.1f" y2="%2$.1f"/>', self::LEFT, self::BOTTOM, self::RIGHT);
        $svg[] = $this->text(self::LEFT, self::LABEL_Y, 'sim-label is-start', (string) $view->startYear());
        $svg[] = $this->text(self::RIGHT, self::LABEL_Y, 'sim-label is-end', (string) $view->endYear());

        $years = array_map(static fn(?int $year): string => $year === null ? '—' : (string) $year, array_map(static fn($run): ?int => $run->independenceYear, $runs));
        $label = $this->translator->trans('Patrimoine hors résidence principale de %from% à %to% selon trois jeux d\'hypothèses ; cible atteinte en %low% (basses), %yours% (les vôtres), %high% (hautes).', [
            '%from%' => $view->startYear(), '%to%' => $view->endYear(), '%low%' => $years['low'], '%yours%' => $years['yours'], '%high%' => $years['high'],
        ]);

        return sprintf('<svg class="sim-chart proj-chart" viewBox="0 0 1000 340" role="img" aria-label="%s">%s</svg>', self::escape($label), implode('', $svg));
    }

    /** @param array<string, int> $values */
    private static function positiveTotal(array $values): int
    {
        return array_sum(array_map(static fn(int $value): int => max(0, $value), $values));
    }

    private function text(float $x, float $y, string $class, string $text): string
    {
        return sprintf('<text class="%s" x="%.1f" y="%.1f">%s</text>', $class, $x, $y, self::escape($text));
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
