<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Goal\GoalOverview;
use Patrimeter\Domain\Money;
use Patrimeter\Domain\Month;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * What the Goals page shows of a goal, prepared on the server:
 * - goal_gauge: the ring filled with the share of the target reached (GoalGaugeSvg);
 * - goal_flow: its flow (GoalFlowSvg);
 * - goal_advice: what to do, in two sentences (GoalAdvice);
 * - goal_figures: the figures behind it, line by line (GoalFigures);
 * - goal_chart: data of the projection chart drawn by goals.js (Chart.js) from the start to the target month: the value
 *   reached month after month (solid line over a shaded area), the planned trajectory (dashed), the projection at the
 *   current pace (dotted), with an assumed return the projection at the current pace with that growth (dashes and
 *   dots), and the target (thin line); its text description, shown under the chart, repeats the figures (screen
 *   readers, pages without JavaScript).
 */
final class GoalVisuals extends AbstractExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly GoalFlowSvg $flow,
        private readonly GoalAdvice $advice,
        private readonly GoalFigures $figures,
    ) {}

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('goal_gauge', GoalGaugeSvg::render(...), ['is_safe' => ['html']]),
            new TwigFunction('goal_flow', $this->flow->render(...), ['is_safe' => ['html']]),
            new TwigFunction('goal_advice', $this->advice->of(...)),
            new TwigFunction('goal_figures', $this->figures->of(...)),
            new TwigFunction('goal_chart', $this->chart(...)),
        ];
    }

    /**
     * Data of the projection chart (goals.js), amounts in cents, one point per month from the first measured month to
     * the target month (or the last measured one, if later); null where a line has no point. No chart before two months.
     *
     * @return array{locale: string, labels: list<string>, years: list<int>, months: list<string>, actual: list<?int>, plan: list<?int>, projection: list<?int>, growth: list<?int>|null, target: list<int>, names: array{actual: string, plan: string, projection: string, growth: string, target: string}, title: string, description: string}|null
     */
    public function chart(GoalOverview $overview): ?array
    {
        $series = $overview->series;
        if (count($series) < 2) {
            return null;
        }
        $locale = $this->translator->getLocale();
        $progress = $overview->progress;
        $goal = $progress->goal;
        $first = $series[0]['month'];
        $last = $series[count($series) - 1]['month'];
        $end = $goal->targetMonth->compare($last) > 0 ? $goal->targetMonth : $last;
        $months = Month::range($first, $end);
        $count = count($months);
        $index = static fn(Month $month): int => max(0, min($count - 1, $first->monthsUntil($month)));

        $actual = array_fill(0, $count, null);
        foreach ($series as $point) {
            $actual[$index($point['month'])] = $point['value'];
        }
        // Straight lines: only their two ends are given, Chart.js joins them (spanGaps).
        $plan = array_fill(0, $count, null);
        $plan[$index($goal->startMonth->compare($first) < 0 ? $first : $goal->startMonth)] = $goal->startCents;
        $plan[$index($goal->targetMonth)] = $goal->targetCents;
        $projectionLine = array_fill(0, $count, null);
        $projection = null;
        if ($progress->pace !== null && $progress->required !== null && !$progress->overdue && $goal->targetMonth->compare($last) > 0) {
            $projection = $progress->value + $progress->pace * $last->monthsUntil($goal->targetMonth);
            $projectionLine[$index($last)] = $progress->value;
            $projectionLine[$index($goal->targetMonth)] = $projection;
        }

        // With an assumed return: the value month after month from the last measured one, at the current pace.
        $growth = null;
        $growthEnd = null;
        $values = $progress->required !== null && !$progress->overdue && $goal->targetMonth->compare($last) > 0 ? $progress->growthValues($last->monthsUntil($goal->targetMonth)) : null;
        if ($values !== null) {
            $growth = array_fill(0, $count, null);
            foreach ($values as $offset => $cents) {
                $growth[$index($last->addMonths($offset))] = $cents;
            }
            $growth = array_values($growth);
            $growthEnd = $values === [] ? null : $values[array_key_last($values)];
        }

        $description = $this->translator->trans('Réalisé : %value% en %month%. Trajectoire prévue : %target% en %target_month%.', [
            '%value%' => Money::formatRounded($progress->value, $locale),
            '%month%' => $last->label($locale),
            '%target%' => Money::formatRounded($goal->targetCents, $locale),
            '%target_month%' => $goal->targetMonth->label($locale),
        ]);
        if ($projection !== null) {
            $description .= ' ' . $this->translator->trans('Au rythme actuel : %amount% en %month%.', [
                '%amount%' => Money::formatRounded($projection, $locale),
                '%month%' => $goal->targetMonth->label($locale),
            ]);
        }
        if ($growthEnd !== null && $goal->assumedReturn !== null) {
            $description .= ' ' . $this->translator->trans('Avec %rate% de rendement réel supposé par an : %amount% en %month%.', [
                '%rate%' => Money::formatPercent($goal->assumedReturn / 100, $goal->assumedReturn % 100 === 0 ? 0 : 2, $locale),
                '%amount%' => Money::formatRounded($growthEnd, $locale),
                '%month%' => $goal->targetMonth->label($locale),
            ]);
        }

        return [
            'locale' => $locale,
            'labels' => array_map(static fn(Month $month): string => $month->shortLabel($locale), $months),
            // Year of each month: a goal over more than five years is read by the year on the axis.
            'years' => array_map(static fn(Month $month): int => $month->year, $months),
            'months' => array_map(static fn(Month $month): string => $month->label($locale), $months),
            'actual' => array_values($actual),
            'plan' => array_values($plan),
            'projection' => array_values($projectionLine),
            'growth' => $growth,
            'target' => array_fill(0, $count, $goal->targetCents),
            'names' => [
                'actual' => $this->translator->trans('Réalisé'),
                'plan' => $this->translator->trans('Trajectoire prévue'),
                'projection' => $this->translator->trans('Au rythme actuel'),
                'growth' => $this->translator->trans('Avec le rendement supposé'),
                'target' => $this->translator->trans('Cible'),
            ],
            'title' => $this->translator->trans('Projection de l\'objectif %name%', ['%name%' => $goal->name]),
            'description' => $description,
        ];
    }
}
