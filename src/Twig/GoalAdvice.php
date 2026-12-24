<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Goal\GoalProgress;
use Patrimeter\Domain\Money;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What to do about a savings goal, in two short sentences: the first one, in bold, is what matters. The figures behind
 * them stay in the details of the goal, folded.
 */
final readonly class GoalAdvice
{
    /**
     * Months left from which financial independence is a long way off: an effort of several thousand euros a month says
     * nothing useful, the share of the capital reached by then does.
     */
    private const int LONG_WAY = 60;

    public function __construct(private TranslatorInterface $translator) {}

    /** @return array{lead: string, detail: string} */
    public function of(GoalProgress $progress): array
    {
        return match (true) {
            $progress->required === null => $this->reached($progress),
            $progress->overdue => [
                'lead' => $this->translator->trans('Il manque encore %amount%.', ['%amount%' => $this->effort($progress->required)]),
                'detail' => $this->translator->trans('L\'échéance est passée : repoussez la date ou ajustez le montant.'),
            ],
            $progress->pace !== null && $progress->pace >= $progress->required => [
                'lead' => $this->translator->trans('Continuez ainsi.'),
                'detail' => $this->arrival($progress),
            ],
            $progress->plannedShortfall() === 0 => [
                'lead' => $this->translator->trans('Versez les %amount% par mois prévus à votre budget.', ['%amount%' => $this->amount((int) $progress->planned)]),
                'detail' => $this->translator->trans('L\'objectif sera tenu à temps.'),
            ],
            $progress->goal->isIndependence() && $progress->month->monthsUntil($progress->goal->targetMonth) >= self::LONG_WAY => $this->longWay($progress),
            default => [
                'lead' => $this->translator->trans('Mettez de côté %amount% par mois pour tenir la date.', ['%amount%' => $this->effort($progress->required)]),
                'detail' => $this->gap($progress),
            ],
        };
    }

    /** @return array{lead: string, detail: string} */
    private function reached(GoalProgress $progress): array
    {
        $more = $progress->value - $progress->goal->targetCents;

        return [
            'lead' => $this->translator->trans('Objectif atteint : bravo !'),
            'detail' => $more < 100 ? '' : $this->translator->trans('Vous avez même %amount% de plus.', ['%amount%' => $this->amount($more)]),
        ];
    }

    /** Month the target is reached at a pace that is enough. */
    private function arrival(GoalProgress $progress): string
    {
        $month = $progress->projectedMonth?->label($this->translator->getLocale()) ?? '';
        $early = -($progress->delayMonths() ?? 0);

        return match (true) {
            $month === '' => $this->translator->trans('L\'objectif sera tenu à temps.'),
            $early >= 24 => $this->translator->trans('À ce rythme, vous y serez en %month%, %years% ans plus tôt que prévu.', ['%month%' => $month, '%years%' => intdiv($early, 12)]),
            $early > 0 => $this->translator->trans('À ce rythme, vous y serez en %month%, %count% mois plus tôt que prévu.|À ce rythme, vous y serez en %month%, %count% mois plus tôt que prévu.', ['%month%' => $month, '%count%' => $early]),
            default => $this->translator->trans('À ce rythme, vous y serez en %month%, comme prévu.', ['%month%' => $month]),
        };
    }

    /** What the budget plans, or the pace of the last months, against the effort needed. */
    private function gap(GoalProgress $progress): string
    {
        $pace = $progress->pace;

        return match (true) {
            $progress->planned > 0 => $this->translator->trans('Votre budget en prévoit %planned% : ajoutez %missing%, ou repoussez la date.', [
                '%planned%' => $this->amount($progress->planned),
                '%missing%' => $this->effort((int) $progress->plannedShortfall()),
            ]),
            $pace === null => $this->translator->trans('Le rythme se mesurera à partir du mois prochain.'),
            $pace <= -100 => $this->translator->trans('En ce moment, le montant baisse de %amount% par mois.', ['%amount%' => $this->amount(-$pace)]),
            $pace < 100 || $progress->projectedMonth === null => $this->translator->trans('En ce moment, le montant ne progresse pas.'),
            default => $this->translator->trans('À votre rythme actuel, %amount% par mois, ce serait en %month%.', [
                '%amount%' => $this->amount($pace),
                '%month%' => $progress->projectedMonth->label($this->translator->getLocale()),
            ]),
        };
    }

    /**
     * Financial independence years ahead, at a pace that is not enough yet: the share of the capital by the target month.
     *
     * @return array{lead: string, detail: string}
     */
    private function longWay(GoalProgress $progress): array
    {
        $goal = $progress->goal;
        $locale = $this->translator->getLocale();
        $projected = $progress->valueInTargetMonth() ?? $progress->value;
        $rate = $goal->assumedReturn === null ? '' : Money::formatPercent($goal->assumedReturn / 100, $goal->assumedReturn % 100 === 0 ? 0 : 2, $locale);
        if ($projected >= $goal->targetCents) {
            // The assumed return makes up for a pace that would not be enough without it.
            return [
                'lead' => $this->translator->trans('Avec %rate% de rendement supposé par an, vous y serez en %month%.', ['%rate%' => $rate, '%month%' => ($progress->projectedWithReturn ?? $goal->targetMonth)->label($locale)]),
                'detail' => $this->translator->trans('Sans lui, il faudrait mettre de côté %amount% par mois.', ['%amount%' => $this->effort((int) $progress->required)]),
            ];
        }
        $percent = intdiv(max(0, $projected) * 100, $goal->targetCents);
        $values = ['%percent%' => Money::formatPercent((float) $percent, 0, $locale), '%month%' => $goal->targetMonth->label($locale)];

        return [
            'lead' => $this->translator->trans('Le chemin est long, et c\'est normal.'),
            'detail' => match (true) {
                $percent < 1 || $projected <= $progress->value => $this->translator->trans('Chaque versement compte.'),
                $rate === '' => $this->translator->trans('À votre rythme, vous aurez %percent% du capital en %month%.', $values),
                default => $this->translator->trans('À votre rythme, avec %rate% de rendement supposé par an, vous aurez %percent% du capital en %month%.', ['%rate%' => $rate] + $values),
            },
        ];
    }

    private function amount(int $cents): string
    {
        return Money::formatRounded($cents, $this->translator->getLocale());
    }

    /** What must still be saved: rounded up to the euro, so that following the sentence is always enough. */
    private function effort(int $cents): string
    {
        return $this->amount(intdiv($cents + 99, 100) * 100);
    }
}
