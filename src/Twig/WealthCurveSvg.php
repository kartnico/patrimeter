<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Money;
use Patrimeter\Twig\Curve\CurveMark;
use Patrimeter\Twig\Curve\CurvePoint;
use Patrimeter\Twig\Curve\WealthCurve;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Curve of the net worth, in SVG drawn on the server (ChartFrame): the net worth as a filled line, what is owned as a
 * thin one, what is owed as a dashed one, each named at its end; above them, an icon when a property was added or a loan
 * ended. For "Et demain ?", the past stops today, then comes the projection with the user's assumptions, between the low
 * and the high ones. curve.js moves the cursor and the figures read above the curve; without it, they stay on the last
 * month.
 * No inline style: colours through CSS classes, in both themes. The page gives the same figures in a table.
 */
final class WealthCurveSvg extends AbstractExtension
{
    /** Side of a mark, and the space kept between two of them or between a mark and its line. */
    private const float MARK = 22.0;
    private const float SPACE = 6.0;
    /** Average width of a character of the labels, to know where they fit. */
    private const float CHARACTER = 6.8;
    private const float LINE = 16.0;
    /** Longest name written on the curve; the reading line gives it in full. */
    private const int NAME_MAX = 26;
    /** Longest curve whose months are named under the axis, instead of its years. */
    private const int MONTHS_NAMED = 14;
    /** Positions sent to the script, in ten-thousandths of the area of the data. */
    private const int RATIO = 10_000;

    public function __construct(private readonly TranslatorInterface $translator) {}

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('wealth_curve', $this->render(...), ['is_safe' => ['html']]),
            new TwigFunction('wealth_curve_data', $this->data(...), ['is_safe' => ['html']]),
        ];
    }

    public function render(WealthCurve $curve): string
    {
        return ChartFrame::curve('curve-chart', $this->summary($curve), fn(ChartFrame $frame): array => [
            ...$this->amounts($frame, $curve),
            ...$this->tomorrow($frame, $curve),
            ...self::lines($frame, $curve),
            ...$this->dates($frame, $curve),
            ...self::marks($frame, $curve),
            ...$this->ends($frame, $curve),
            self::cursor($frame, $curve),
        ], $curve->future === [] && $curve->marks !== [] ? self::MARK + self::SPACE : 0.0);
    }

    /**
     * Points of the curve for curve.js, in JSON: position on the axis of the dates, label, amounts written as in the
     * page, their positions on the axis of the amounts, and the month to open.
     */
    public function data(WealthCurve $curve): string
    {
        $locale = $this->translator->getLocale();
        $points = array_map(static fn(CurvePoint $point): array => [
            intdiv($point->at * self::RATIO, max(1, $curve->span)),
            $point->label,
            array_map(static fn(int $cents): string => Money::formatRounded($cents, $locale), $point->values),
            array_map(static fn(int $cents): int => intdiv(($cents - $curve->low) * self::RATIO, $curve->high - $curve->low), $point->values),
            $point->month?->toString(),
        ], [...$curve->past, ...array_slice($curve->future, 1)]);

        // No character can close the <script> element.
        return json_encode(['past' => count($curve->past), 'points' => $points], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** What the curve shows, said in words for screen readers. */
    private function summary(WealthCurve $curve): string
    {
        $locale = $this->translator->getLocale();
        $today = $curve->today();
        $text = $this->translator->trans('Courbe du patrimoine net, %of_from% à %to% : de %start% à %end%.', [
            '%of_from%' => $curve->from->ofLabel($locale), '%to%' => ($today->month ?? $curve->from)->label($locale),
            '%start%' => Money::formatRounded($curve->past[0]->values[0], $locale), '%end%' => Money::formatRounded($today->values[0], $locale),
        ]);
        $last = $curve->future === [] ? null : $curve->future[count($curve->future) - 1];

        return $text . ($last === null ? '' : ' ' . $this->translator->trans('Puis, selon vos hypothèses, %amount% en %year%.', [
            '%amount%' => Money::formatRounded($last->values[0], $locale), '%year%' => $curve->from->addMonths($last->at)->year,
        ]));
    }

    /** @return list<string> a line for each step of the scale, with its amount */
    private function amounts(ChartFrame $frame, WealthCurve $curve): array
    {
        $svg = [];
        for ($cents = $curve->low; $cents <= $curve->high; $cents += $curve->step) {
            $y = self::y($frame, $curve, $cents);
            $svg[] = $frame->line($cents === 0 ? 'curve-zero' : 'curve-grid', $y);
            $svg[] = ChartFrame::text($frame->left - 8.0, $y + 4.0, 'curve-label is-end', Money::formatShort($cents, $this->translator->getLocale()));
        }

        return $svg;
    }

    /** @return list<string> the months under the axis, or the years of a longer curve */
    private function dates(ChartFrame $frame, WealthCurve $curve): array
    {
        $locale = $this->translator->getLocale();
        $at = [];
        if ($curve->span <= self::MONTHS_NAMED) {
            $step = $curve->span <= 4 ? 1 : ($frame->isWide() ? 2 : 4);
            for ($months = $curve->span % $step; $months <= $curve->span; $months += $step) {
                $month = $curve->from->addMonths($months);
                // The year with the first and the last one: between them, the months are enough.
                $at[$months] = $at === [] || $months === $curve->span ? $month->shortLabel($locale) : $month->shortName($locale);
            }
        } else {
            // The Januaries, all of them if they fit.
            $years = (int) ceil($curve->span / 12);
            $step = 12 * (int) ceil($years / ($frame->isWide() ? 9 : 5));
            for ($months = (13 - $curve->from->month) % 12; $months <= $curve->span; $months += $step) {
                $at[$months] = (string) $curve->from->addMonths($months)->year;
            }
        }

        return array_map(static fn(int $months, string $label): string => ChartFrame::text(self::x($frame, $curve, $months), $frame->bottom + 20.0, 'curve-label', $label), array_keys($at), $at);
    }

    /** @return list<string> the area of the net worth, then what is owned, what is owed and the net worth */
    private static function lines(ChartFrame $frame, WealthCurve $curve): array
    {
        $net = self::path($frame, $curve, $curve->past, 0);
        $zero = self::y($frame, $curve, 0);
        $svg = [sprintf('<path class="curve-area" d="M%1$sL%2$.1f %4$.1fL%3$.1f %4$.1fZ"/>', $net, self::x($frame, $curve, $curve->today()->at), $frame->left, $zero)];
        if ($curve->hasDebts) {
            $svg[] = sprintf('<path class="curve-line is-owned" d="M%s"/>', self::path($frame, $curve, $curve->past, 1));
            $svg[] = sprintf('<path class="curve-line is-owed" d="M%s"/>', self::path($frame, $curve, $curve->past, 2));
        }
        $svg[] = sprintf('<path class="curve-line is-net" d="M%s"/>', $net);

        return $svg;
    }

    /** @return list<string> the projection: the area between the low and the high assumptions, and the user's own as dashes */
    private function tomorrow(ChartFrame $frame, WealthCurve $curve): array
    {
        if ($curve->future === []) {
            return [];
        }
        $now = self::x($frame, $curve, $curve->today()->at);
        $low = self::path($frame, $curve, $curve->future, 1);
        $high = self::path($frame, $curve, $curve->future, 2);

        return [
            sprintf('<rect class="curve-tomorrow" x="%.1f" y="%.1f" width="%.1f" height="%.1f"/>', $now, $frame->top, $frame->right - $now, $frame->bottom - $frame->top),
            sprintf('<path class="curve-band" d="M%sL%sZ"/>', $high, implode('L', array_reverse(explode('L', $low)))),
            sprintf('<path class="curve-line is-bound" d="M%sM%s"/>', $high, $low),
            sprintf('<path class="curve-line is-yours" d="M%s"/>', self::path($frame, $curve, $curve->future, 0)),
            sprintf('<path class="curve-today" d="M%.1f %.1fV%.1f"/>', $now, $frame->top, $frame->bottom),
            ChartFrame::text($now + self::SPACE, $frame->top + 12.0, 'curve-label is-start is-name', $this->translator->trans('Aujourd\'hui')),
        ];
    }

    /** @return list<string> an icon above the lines for the past, a dotted line for a year to come */
    private static function marks(ChartFrame $frame, WealthCurve $curve): array
    {
        $svg = [];
        $previous = $frame->left - self::MARK;
        foreach ($curve->marks as $rank => $mark) {
            $x = self::x($frame, $curve, $mark->at);
            if ($mark->at > $curve->today()->at) {
                $y = $frame->top + 12.0 + self::LINE * (float) ($rank % 4 + 1);
                $svg[] = sprintf('<path class="curve-mark-line" d="M%.1f %.1fV%.1f"/>', $x, $y - 10.0, $frame->bottom);
                $svg[] = self::name($mark, $x, $y, $x + self::SPACE + self::width($mark) <= $frame->right);
                continue;
            }
            $svg[] = sprintf('<path class="curve-mark-line" d="M%.1f %.1fV%.1f"/>', $x, $frame->top - self::SPACE, $frame->bottom);
            // Too close to the one before: its line alone; the reading line says what it is.
            if ($x - $previous < self::MARK + self::SPACE) {
                continue;
            }
            $svg[] = sprintf('<g class="curve-mark" transform="translate(%.1f %.1f)"><rect width="22" height="22" rx="6"/><path transform="translate(3.5 3.5) scale(.625)" d="%s"/></g>', $x - self::MARK / 2.0, $frame->top - self::MARK - self::SPACE, Icons::PATHS[$mark->icon]);
            // Its name on its left, when there is room after the mark before; never on a phone.
            if ($frame->isWide() && $x - self::MARK - self::SPACE - self::width($mark) > $previous) {
                $svg[] = self::name($mark, $x - self::MARK / 2.0, $frame->top - self::SPACE - 6.5, false);
            }
            $previous = $x;
        }

        return $svg;
    }

    /** @return list<string> the name of each line, at its right end */
    private function ends(ChartFrame $frame, WealthCurve $curve): array
    {
        [$net, $second, $third] = ($curve->future === [] ? $curve->today() : $curve->future[count($curve->future) - 1])->values;
        $ends = match (true) {
            $curve->future !== [] => [
                ['y' => $net, 'class' => 'is-net', 'name' => $this->translator->trans('Vous')],
                ['y' => $second, 'class' => 'is-low', 'name' => $this->translator->trans('Basses')],
                ['y' => $third, 'class' => 'is-high', 'name' => $this->translator->trans('Hautes')],
            ],
            $curve->hasDebts => [
                ['y' => $net, 'class' => 'is-net', 'name' => $this->translator->trans('Net')],
                ['y' => $second, 'class' => 'is-owned', 'name' => $this->translator->trans('Brut')],
                ['y' => $third, 'class' => 'is-owed', 'name' => $this->translator->trans('Dettes')],
            ],
            default => [['y' => $net, 'class' => 'is-net', 'name' => $this->translator->trans('Net')]],
        };
        // From the top; two lines that end close to each other have their names one under the other.
        usort($ends, static fn(array $a, array $b): int => $b['y'] <=> $a['y']);
        $svg = [];
        $previous = 0.0;
        foreach ($ends as ['y' => $cents, 'class' => $class, 'name' => $name]) {
            $previous = max(self::y($frame, $curve, $cents) + 4.0, $previous + self::LINE);
            $svg[] = ChartFrame::text($frame->right + 8.0, $previous, "curve-label is-start $class", $name);
        }

        return $svg;
    }

    /** Where the figures are read: on the month shown until the script moves it. */
    private static function cursor(ChartFrame $frame, WealthCurve $curve): string
    {
        $today = $curve->today();
        $x = self::x($frame, $curve, $today->at);
        $dots = '';
        foreach ($curve->hasDebts || $curve->future !== [] ? ['is-net', 'is-owned', 'is-owed'] : ['is-net'] as $rank => $class) {
            $dots .= sprintf('<circle class="%s" cx="%.1f" cy="%.1f" r="%d"/>', $class, $x, self::y($frame, $curve, $today->values[$rank]), $rank === 0 ? 5 : 4);
        }

        return sprintf('<g class="curve-cursor"><line x1="%1$.1f" y1="%2$.1f" x2="%1$.1f" y2="%3$.1f"/>%4$s</g>', $x, $frame->top, $frame->bottom, $dots);
    }

    private static function name(CurveMark $mark, float $x, float $y, bool $after): string
    {
        return ChartFrame::text($x + ($after ? self::SPACE : -self::SPACE), $y, 'curve-label is-name ' . ($after ? 'is-start' : 'is-end'), self::shortened($mark));
    }

    private static function shortened(CurveMark $mark): string
    {
        return mb_strlen($mark->name) > self::NAME_MAX ? rtrim(mb_substr($mark->name, 0, self::NAME_MAX - 1)) . '…' : $mark->name;
    }

    private static function width(CurveMark $mark): float
    {
        return self::CHARACTER * (float) mb_strlen(self::shortened($mark));
    }

    /** @param list<CurvePoint> $points */
    private static function path(ChartFrame $frame, WealthCurve $curve, array $points, int $value): string
    {
        return implode('L', array_map(static fn(CurvePoint $point): string => sprintf('%.1f %.1f', self::x($frame, $curve, $point->at), self::y($frame, $curve, $point->values[$value] ?? 0)), $points));
    }

    private static function x(ChartFrame $frame, WealthCurve $curve, int $at): float
    {
        return $frame->x($at, $curve->span);
    }

    private static function y(ChartFrame $frame, WealthCurve $curve, int $cents): float
    {
        return $frame->y($cents - $curve->low, $curve->high - $curve->low);
    }
}
