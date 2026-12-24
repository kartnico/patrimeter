<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Goal\GoalOverview;
use Patrimeter\Domain\Goal\GoalPart;
use Patrimeter\Domain\Goal\GoalProgress;
use Patrimeter\Domain\Goal\GoalScope;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Money;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Figures behind a savings goal, line by line, for its folded details: where it started, what it measures and what is
 * saved, the target, then the effort needed, the pace it is compared with and where that pace leads.
 */
final readonly class GoalFigures
{
    public function __construct(private TranslatorInterface $translator) {}

    /** @return list<array{label: string, value: string, notes: list<string>}> */
    public function of(GoalOverview $overview): array
    {
        $progress = $overview->progress;
        $goal = $progress->goal;
        $figures = [
            self::figure($this->translator->trans('Point de départ'), $this->amount($goal->startCents), [$goal->startMonth->label($this->locale())]),
            self::figure($this->translator->trans('Montant actuel'), $this->amount($progress->value), [
                $this->perimeter($goal),
                ...array_map($this->part(...), $overview->parts),
                $progress->required === null ? '' : $this->translator->trans('%percent% de la cible ; la trajectoire prévue en donne %expected% ce mois-ci', ['%percent%' => $this->percent($progress->percent()), '%expected%' => $this->percent($progress->expectedPercent())]),
            ]),
            self::figure($this->translator->trans('Cible'), $this->amount($goal->targetCents), [$goal->targetMonth->label($this->locale()), $this->rule($goal)]),
        ];

        return $progress->required === null || $progress->overdue ? $figures : [...$figures, ...$this->effort($progress, $progress->required)];
    }

    /** @return list<array{label: string, value: string, notes: list<string>}> */
    private function effort(GoalProgress $progress, int $required): array
    {
        $return = $progress->goal->assumedReturn;
        $figures = [
            self::figure($this->translator->trans('Effort nécessaire'), $this->monthly($required), [
                $progress->requiredWithReturn === null || $return === null ? '' : $this->translator->trans('%amount% / mois avec %rate% de rendement réel supposé', [
                    '%amount%' => $this->amount($progress->requiredWithReturn),
                    '%rate%' => Money::formatPercent($return / 100, $return % 100 === 0 ? 0 : 2, $this->locale()),
                ]),
            ]),
        ];
        if ($progress->planned !== null) {
            $figures[] = self::figure($this->translator->trans('Prévu au budget'), $this->monthly($progress->planned));
        }
        if ($progress->pace === null) {
            return [...$figures, self::figure($this->translator->trans('Rythme constaté'), $this->translator->trans('à mesurer'), [$this->translator->trans('à partir du mois prochain')])];
        }
        $figures[] = self::figure($this->translator->trans('Rythme constaté'), $this->monthly($progress->pace), [
            $this->translator->trans('moyenne du dernier mois|moyenne des %count% derniers mois', ['%count%' => $progress->paceMonths]),
        ]);
        $figures[] = self::figure($this->translator->trans('Atteint à ce rythme'), $progress->projectedMonth?->label($this->locale()) ?? $this->translator->trans('pas dans les 100 ans'), [
            $this->delay($progress),
            match (true) {
                $return === null => '',
                $progress->projectedWithReturn === null => $this->translator->trans('pas dans les 100 ans non plus avec le rendement supposé'),
                default => $this->translator->trans('%month% avec le rendement supposé', ['%month%' => $progress->projectedWithReturn->label($this->locale())]),
            },
        ]);

        return $figures;
    }

    private function perimeter(SavingsGoal $goal): string
    {
        return match ($goal->scope) {
            GoalScope::Level => $goal->level === null ? '' : $this->translator->trans('Mesuré sur le niveau %level%', ['%level%' => $this->translator->trans($goal->level->label(), [], 'levels')]),
            GoalScope::Accounts => $this->translator->trans('Mesuré sur %count% compte choisi|Mesuré sur %count% comptes choisis', ['%count%' => count($goal->accountIds)]),
            GoalScope::NetWorthWithoutResidence => $this->translator->trans('Mesuré sur le patrimoine net hors résidence principale'),
            GoalScope::NetWorth => $this->translator->trans('Mesuré sur le patrimoine net'),
        };
    }

    /** An account or a level, which the flow leaves out on a phone; the colon stays on the line of the name. */
    private function part(GoalPart $part): string
    {
        return str_replace(' :', "\u{A0}:", $this->translator->trans('%name% : %amount%', [
            '%name%' => $part->source instanceof Level ? $this->translator->trans($part->source->label(), [], 'levels') : $part->source->name,
            '%amount%' => Money::formatRounded($part->cents, $this->locale()),
        ]));
    }

    /** How the target follows the spending of the budget; empty for an amount. */
    private function rule(SavingsGoal $goal): string
    {
        return match (true) {
            $goal->spendingMonths !== null => $this->translator->trans('%count% mois de dépenses du budget|%count% mois de dépenses du budget', ['%count%' => $goal->spendingMonths]),
            $goal->withdrawalRate !== null => $this->translator->trans('%expenses% de dépenses par an au budget ÷ %rate%', [
                '%expenses%' => Money::formatRounded((int) round($goal->targetCents * $goal->withdrawalRate / 10_000), $this->locale()),
                '%rate%' => Money::formatPercent($goal->withdrawalRate / 100, $goal->withdrawalRate % 100 === 0 ? 0 : 1, $this->locale()),
            ]),
            default => '',
        };
    }

    private function delay(GoalProgress $progress): string
    {
        $months = $progress->delayMonths() ?? 0;

        return match (true) {
            $months >= 24 => $this->translator->trans('%years% ans après la date prévue', ['%years%' => intdiv($months, 12)]),
            $months > 0 => $this->translator->trans('%count% mois après la date prévue|%count% mois après la date prévue', ['%count%' => $months]),
            default => '',
        };
    }

    private function amount(int $cents): string
    {
        return Money::format($cents, false, $this->locale());
    }

    private function monthly(int $cents): string
    {
        return $this->translator->trans('%amount% / mois', ['%amount%' => $this->amount($cents)]);
    }

    private function percent(int $percent): string
    {
        return Money::formatPercent((float) $percent, 0, $this->locale());
    }

    private function locale(): string
    {
        return $this->translator->getLocale();
    }

    /**
     * @param list<string> $notes the empty ones are left out
     *
     * @return array{label: string, value: string, notes: list<string>}
     */
    private static function figure(string $label, string $value, array $notes = []): array
    {
        return ['label' => $label, 'value' => $value, 'notes' => array_values(array_filter($notes, static fn(string $note): bool => $note !== ''))];
    }
}
