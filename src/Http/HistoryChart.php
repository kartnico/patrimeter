<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Patrimeter\Application\Projection\LongTermView;
use Patrimeter\Application\PropertyPortfolio;
use Patrimeter\Domain\Account;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\NetWorthCalculator;
use Patrimeter\Domain\NetWorthSnapshot;
use Patrimeter\Domain\Projection\OneOffEvent;
use Patrimeter\Domain\Projection\WealthProjection;
use Patrimeter\Twig\Curve\CurveMark;
use Patrimeter\Twig\Curve\CurvePoint;
use Patrimeter\Twig\Curve\WealthCurve;
use Patrimeter\Twig\MonthPicker;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * History of the net worth at the bottom of the wealth page, as a curve: period chosen in the query (periode), monthly
 * series up to the month shown, properties added and loans ended on the way.
 *
 * "Et demain ?" (periode=demain, own net worth of the current month only): the past, then the long-term projection year
 * after year with the user's assumptions, between the low and high ones; the main residence counts at its net value of
 * today. Each one-off event can be left out, to see what it changes (evenements, avec).
 */
final class HistoryChart
{
    /**
     * Periods offered: query value => [label (translated in the template), number of months before the one shown
     * (null: all)].
     *
     * @var array<int|string, array{string, ?int}>
     */
    public const array PERIODS = [
        '12' => ['1 an', 12],
        '60' => ['5 ans', 60],
        'tout' => ['Tout', null],
        self::FUTURE => ['Et demain ?', null],
    ];

    /** Period of the projection ("Et demain ?"). */
    public const string FUTURE = 'demain';

    private const string DEFAULT_PERIOD = 'tout';

    public function __construct(private readonly TranslatorInterface $translator) {}

    /** Period of the query, or the default one (everything). */
    public static function period(Request $request): string
    {
        $period = $request->query->getString('periode', self::DEFAULT_PERIOD);

        return isset(self::PERIODS[$period]) ? $period : self::DEFAULT_PERIOD;
    }

    /**
     * Template variables: period, periods, series (up to $to), curve (null without any month), future (the projection
     * drawn, "Et demain ?" only) and future_events (those of the assumptions, counted or left out).
     *
     * @return array{period: string, periods: array<int|string, array{string, ?int}>, series: list<NetWorthSnapshot>, curve: ?WealthCurve, future: ?LongTermView, future_events: list<array{event: OneOffEvent, counted: bool}>}
     */
    public function view(Request $request, NetWorthCalculator $calculator, Month $to, ?LongTermView $future = null): array
    {
        $period = self::period($request);
        if ($period === self::FUTURE && $future === null) {
            $period = self::DEFAULT_PERIOD;
        }
        $first = $calculator->firstMonth();
        $series = [];
        if ($first !== null && $first->compare($to) <= 0) {
            $months = self::months($period);
            $from = $months === null ? $first : $to->addMonths(-$months);
            $series = $calculator->series($from->compare($first) < 0 ? $first : $from, $to);
        }
        $events = [];
        $future = $period === self::FUTURE ? $future : null;
        if ($future !== null) {
            $leftOut = self::eventsLeftOut($request, count($future->assumptions()->events));
            foreach ($future->assumptions()->events as $index => $event) {
                $events[] = ['event' => $event, 'counted' => !in_array($index, $leftOut, true)];
            }
            if ($leftOut !== []) {
                $future = new LongTermView(WealthProjection::run($future->projection->start, $future->assumptions()->withoutEvents($leftOut)));
            }
        }

        return [
            'period' => $period,
            'periods' => self::PERIODS,
            'series' => $series,
            'curve' => $series === [] ? null : $this->curve($series, $future),
            'future' => $future,
            'future_events' => $events,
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
     * Ranks of the one-off events left out: those the form (evenements) sends without their box checked (avec).
     *
     * @return list<int>
     */
    private static function eventsLeftOut(Request $request, int $count): array
    {
        if (!$request->query->has('evenements')) {
            return [];
        }
        $counted = is_array($request->query->all()['avec'] ?? null) ? $request->query->all('avec') : [];
        $leftOut = [];
        for ($index = 0; $index < $count; ++$index) {
            if (!in_array((string) $index, $counted, true)) {
                $leftOut[] = $index;
            }
        }

        return $leftOut;
    }

    /** @param non-empty-list<NetWorthSnapshot> $series */
    private function curve(array $series, ?LongTermView $future): WealthCurve
    {
        $locale = $this->translator->getLocale();
        $past = [];
        $marks = [];
        $before = null;
        foreach ($series as $at => $snapshot) {
            $names = [];
            foreach ($before === null ? [] : self::changes($before, $snapshot) as [$account, $added]) {
                $names[] = $this->translator->trans(match (true) {
                    $added => 'Bien ajouté : %name%',
                    $account->isLiability() => 'Crédit terminé : %name%',
                    default => 'Bien sorti : %name%',
                }, ['%name%' => $account->name]);
                if ($future === null) {
                    $marks[] = new CurveMark($at, $account->name, $added ? 'property' : ($account->isLiability() ? 'check' : 'logout'));
                }
            }
            $past[] = new CurvePoint($at, implode(' · ', [MonthPicker::capitalized($snapshot->month->label($locale)), ...$names]), [$snapshot->net(), $snapshot->assets(), $snapshot->liabilities()], $snapshot->month);
            $before = $snapshot;
        }

        return $future === null
            ? new WealthCurve($series[0]->month, $past, [], $marks)
            : new WealthCurve($series[0]->month, $past, $this->yearsToCome($future, count($past) - 1), self::eventsToCome($future, count($past) - 1));
    }

    /**
     * What changed from one month to the next, among the properties and the loans: added, sold or paid off.
     *
     * @return list<array{Account, bool}> the account, and whether it was added; the loans that start are left out: they come with their property
     */
    private static function changes(NetWorthSnapshot $before, NetWorthSnapshot $after): array
    {
        $old = self::propertiesAndLoans($before);
        $new = self::propertiesAndLoans($after);
        $added = array_filter(array_diff_key($new, $old), PropertyPortfolio::isProperty(...));

        return [
            ...array_map(static fn(Account $account): array => [$account, true], array_values($added)),
            ...array_map(static fn(Account $account): array => [$account, false], array_values(array_diff_key($old, $new))),
        ];
    }

    /** @return array<int, Account> those with a value that month, by identifier */
    private static function propertiesAndLoans(NetWorthSnapshot $snapshot): array
    {
        $accounts = [];
        foreach ($snapshot->levels as $level) {
            foreach ($level->lines as ['account' => $account]) {
                if ($account->isLiability() || PropertyPortfolio::isProperty($account)) {
                    $accounts[$account->id] = $account;
                }
            }
        }

        return $accounts;
    }

    /**
     * Projection from today on, one point a year; the main residence at its net value of today.
     *
     * @return list<CurvePoint>
     */
    private function yearsToCome(LongTermView $future, int $today): array
    {
        $residence = $future->projection->start->residence;
        $events = [];
        foreach ($future->assumptions()->events as $event) {
            $events[$event->year][] = $event->name;
        }
        $points = [];
        foreach ($future->chartYears() as $offset => $year) {
            $points[] = new CurvePoint(
                $today + 12 * $offset,
                implode(' · ', [$this->translator->trans('En %year%, en euros d\'aujourd\'hui', ['%year%' => $year->year]), ...($events[$year->year] ?? [])]),
                [$year->total() + $residence, $future->low()->year($offset)->total() + $residence, $future->high()->year($offset)->total() + $residence],
            );
        }

        return $points;
    }

    /** @return list<CurveMark> the one-off events counted, in the order of the years */
    private static function eventsToCome(LongTermView $future, int $today): array
    {
        $events = array_values(array_filter($future->assumptions()->events, static fn(OneOffEvent $event): bool => $event->year > $future->startYear() && $event->year <= $future->endYear()));
        usort($events, static fn(OneOffEvent $a, OneOffEvent $b): int => $a->year <=> $b->year);

        return array_map(static fn(OneOffEvent $event): CurveMark => new CurveMark($today + 12 * ($event->year - $future->startYear()), $event->name, 'calendar'), $events);
    }
}
