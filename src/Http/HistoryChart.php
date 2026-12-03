<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Patrimeter\Application\Projection\LongTermView;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\NetWorthCalculator;
use Patrimeter\Domain\NetWorthSnapshot;
use Patrimeter\Domain\Projection\ProjectionYear;
use Patrimeter\Domain\Projection\WealthProjection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * History of the net worth at the bottom of the wealth page: period and view chosen in the query
 * (periode, vue), monthly series up to the month shown, and data for Chart.js (history.js).
 *
 * "Et demain ?" (periode=demain, own net worth of the current month only): the last 12 months, then the long-term
 * projection year after year with the user's assumptions, and the band between the low and high ones; the main
 * residence counts at its net value of today. Net total view only.
 */
final class HistoryChart
{
    /**
     * Periods offered: query value => [label (translated in the template), number of months (null = all)].
     *
     * @var array<int|string, array{string, ?int}>
     */
    public const array PERIODS = [
        '12' => ['12 mois', 12],
        '24' => ['2 ans', 24],
        '60' => ['5 ans', 60],
        'tout' => ['Tout', null],
        self::FUTURE => ['Et demain ?', 12],
    ];

    /** Period of the projection ("Et demain ?"). */
    public const string FUTURE = 'demain';

    /** @var array<string, string> */
    public const array MODES = [
        'total' => 'Net total',
        'niveaux' => 'Par niveau',
    ];

    private const string DEFAULT_PERIOD = '12';
    private const string DEFAULT_MODE = 'total';

    /** JSON inserted in the page: no character can close the <script> element. */
    private const int JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    public function __construct(private readonly TranslatorInterface $translator) {}

    /** Period of the query, or the default one (12 months). */
    public static function period(Request $request): string
    {
        $period = $request->query->getString('periode', self::DEFAULT_PERIOD);

        return isset(self::PERIODS[$period]) ? $period : self::DEFAULT_PERIOD;
    }

    /** View of the query, or the default one (net total). */
    public static function mode(Request $request): string
    {
        $mode = $request->query->getString('vue', self::DEFAULT_MODE);

        return isset(self::MODES[$mode]) ? $mode : self::DEFAULT_MODE;
    }

    /**
     * Template variables: period, mode, periods, modes, series (up to $to) and chart_json.
     *
     * @return array{period: string, mode: string, periods: array<int|string, array{string, ?int}>, modes: array<string, string>, series: list<NetWorthSnapshot>, chart_json: string, future: ?LongTermView}
     */
    public function view(Request $request, NetWorthCalculator $calculator, Month $to, ?LongTermView $future = null): array
    {
        $period = self::period($request);
        if ($period === self::FUTURE && $future === null) {
            $period = self::DEFAULT_PERIOD;
        }
        $future = $period === self::FUTURE ? $future : null;
        $mode = $future === null ? self::mode($request) : self::DEFAULT_MODE;
        $first = $calculator->firstMonth();
        $series = [];
        if ($first !== null && $first->compare($to) <= 0) {
            $months = self::months($period);
            $from = $months === null ? $first : $to->addMonths(-($months - 1));
            if ($from->compare($first) < 0) {
                $from = $first;
            }
            $series = $calculator->series($from, $to);
        }

        return [
            'period' => $period,
            'mode' => $mode,
            'periods' => self::PERIODS,
            'modes' => self::MODES,
            'series' => $series,
            'chart_json' => json_encode($this->chartData($series, $mode, $future), self::JSON_FLAGS),
            'future' => $future,
        ];
    }

    /** Number of months of a period (null: all); numeric keys of PERIODS are integers in PHP. */
    private static function months(string $period): ?int
    {
        foreach (self::PERIODS as $key => [, $months]) {
            if ((string) $key === $period) {
                return $months;
            }
        }

        return null;
    }

    /**
     * Data for Chart.js (amounts in cents, converted in the browser).
     *
     * @param list<NetWorthSnapshot> $series
     *
     * @return array<string, mixed>
     */
    private function chartData(array $series, string $mode, ?LongTermView $future = null): array
    {
        $locale = $this->translator->getLocale();
        $levels = [];
        foreach (Level::ordered() as $level) {
            $levels[] = [
                'code' => $level->value,
                'label' => $this->translator->trans($level->label(), [], 'levels'),
                'data' => array_map(static fn(NetWorthSnapshot $s): int => $s->level($level)->net(), $series),
            ];
        }

        return [
            'mode' => $mode,
            'locale' => $locale,
            'total_label' => $this->translator->trans('Patrimoine net'),
            'labels' => array_map(static fn(NetWorthSnapshot $s): string => $s->month->shortLabel($locale), $series),
            'months' => array_map(static fn(NetWorthSnapshot $s): string => $s->month->label($locale), $series),
            'total' => array_map(static fn(NetWorthSnapshot $s): int => $s->net(), $series),
            'levels' => $levels,
        ] + ($future === null ? [] : $this->futureData($future, count($series)));
    }

    /**
     * Projection after the past months: one point a year from today (the last past month), the main residence at its
     * net value of today; null before.
     *
     * @return array<string, mixed>
     */
    private function futureData(LongTermView $future, int $past): array
    {
        $years = $future->chartYears();
        $lines = [];
        foreach (['future' => $future->projection, 'future_low' => $future->low(), 'future_high' => $future->high()] as $key => $run) {
            $lines[$key] = self::futureLine($run, $years, $past, $future->projection->start->residence);
        }

        return [
            'future_labels' => array_map(static fn(ProjectionYear $year): string => (string) $year->year, array_slice($years, 1)),
            ...$lines,
            'future_label' => $this->translator->trans('Vos hypothèses'),
            'band_label' => $this->translator->trans('Entre hypothèses basses et hautes'),
        ];
    }

    /**
     * Net worth of a projection on the chart: nothing before the last past month, then one point a year from it.
     *
     * @param list<ProjectionYear> $years
     *
     * @return list<?int>
     */
    private static function futureLine(WealthProjection $run, array $years, int $past, int $residence): array
    {
        $line = array_fill(0, max(0, $past - 1), null);
        foreach (array_keys($years) as $offset) {
            $line[] = $run->year($offset)->total() + $residence;
        }

        return $line;
    }
}
