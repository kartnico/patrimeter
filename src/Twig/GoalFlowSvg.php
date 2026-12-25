<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Goal\GoalOutlook;
use Patrimeter\Domain\Goal\GoalOverview;
use Patrimeter\Domain\Goal\GoalPart;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Money;
use Patrimeter\Twig\Flow\FlowDiagram;
use Patrimeter\Twig\Flow\FlowFrame;
use Patrimeter\Twig\Flow\FlowLink;
use Patrimeter\Twig\Flow\FlowNode;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Flow of a savings goal (FlowDiagram, GoalOutlook), from left to right: what is saved, account by account or level by
 * level, then what makes up the target, then the target. One meaning for each colour of the budget flow: green, saved;
 * blue, on its way at the pace of the last months; orange, missing; grey, beyond the target. Drawn for a phone without
 * the accounts.
 */
final readonly class GoalFlowSvg
{
    private const array WIDE = [0.0, 300.0, 660.0];
    private const array NARROW = [0.0, 218.0];
    private const float HEIGHT = 180.0;
    /** Accounts or levels drawn, at most: beyond, the smallest ones are brought together. */
    private const int MOST_PARTS = 6;
    /** Least amount drawn, in cents: under it, its label would read 0 €. */
    private const int LEAST = 50;

    public function __construct(private TranslatorInterface $translator) {}

    /** Drawing for a computer then for a phone; empty string if there is nothing to draw (GoalOutlook::of()). */
    public function render(GoalOverview $overview): string
    {
        $goal = $overview->progress->goal;
        $outlook = GoalOutlook::of($overview->progress);
        if ($outlook === null) {
            return '';
        }
        $parts = $this->parts($overview->parts);
        $nodes = $this->nodes($outlook, $goal, $parts, true);
        $label = $this->translator->trans('Objectif %name%', ['%name%' => $goal->name]) . '. '
            . implode($this->translator->trans(' ; '), array_map(fn(FlowNode $node): string => $this->translator->trans('%name% : %amount%', ['%name%' => $node->name, '%amount%' => $node->detail]), $nodes)) . '.';
        // Without accounts to draw, what is saved starts the flow.
        $wide = $parts === [] ? [self::WIDE[0], self::WIDE[2]] : self::WIDE;

        return (new FlowDiagram($nodes, self::links($outlook, $parts)))->render(FlowFrame::wide($wide, self::HEIGHT), $label)
            . (new FlowDiagram($this->nodes($outlook, $goal, [], false), self::links($outlook, [])))->render(FlowFrame::narrow(self::NARROW, self::HEIGHT), $label);
    }

    /**
     * @param list<array{string, int}> $parts
     *
     * @return non-empty-array<string, FlowNode>
     */
    private function nodes(GoalOutlook $outlook, SavingsGoal $goal, array $parts, bool $wide): array
    {
        $locale = $this->translator->getLocale();
        $amount = static fn(int $cents): string => Money::formatRounded($cents, $locale);
        // Beyond the target, the shares of it no longer say anything.
        $shares = $outlook->spare > 0 ? [] : $outlook->shares();
        $share = static fn(string $part): string => ($shares[$part] ?? 0) > 0 ? ' · ' . Money::formatPercent((float) $shares[$part], 0, $locale) : '';
        $column = $parts === [] ? 0 : 1;

        $nodes = [];
        foreach ($parts as $index => [$name, $cents]) {
            $nodes["part-$index"] = new FlowNode(0, $name, $amount($cents), $cents, 'is-savings', "part-$index saved goal");
        }
        if ($outlook->saved >= self::LEAST) {
            $nodes['saved'] = new FlowNode($column, $this->translator->trans('Déjà épargné'), $amount($outlook->saved) . $share('saved'), $outlook->saved, 'is-savings', 'saved goal');
        }
        if ($outlook->coming >= self::LEAST) {
            $nodes['coming'] = new FlowNode($column, $this->translator->trans('À votre rythme'), '+' . $amount($outlook->coming) . $share('coming'), $outlook->coming, 'is-needs', 'coming goal');
        }
        if ($outlook->missing >= self::LEAST) {
            $nodes['missing'] = new FlowNode($column, $this->translator->trans('Il manque'), $amount($outlook->missing) . $share('missing'), $outlook->missing, 'is-wants', 'missing goal');
        }
        $target = $amount($outlook->target);
        $nodes['goal'] = new FlowNode($column + 1, $wide ? $this->translator->trans('Objectif · %amount%', ['%amount%' => $target]) : $target, $goal->targetMonth->shortLabel($locale), $outlook->target, 'is-budget', 'goal', whole: true);
        if ($outlook->spare >= self::LEAST) {
            $nodes['spare'] = new FlowNode($column + 1, $this->translator->trans('En plus'), $amount($outlook->spare), $outlook->spare, 'is-available', 'spare');
        }

        return $nodes;
    }

    /**
     * What is saved fills the target first, then what is coming; the last one keeps what goes beyond.
     *
     * @param list<array{string, int}> $parts
     *
     * @return list<FlowLink>
     */
    private static function links(GoalOutlook $outlook, array $parts): array
    {
        $links = [];
        foreach ($parts as $index => [, $cents]) {
            $links[] = new FlowLink("part-$index", 'saved', $cents, 'is-savings', "part-$index saved goal");
        }
        $room = $outlook->target;
        foreach (['saved' => ['is-savings', $outlook->saved], 'coming' => ['is-needs', $outlook->coming], 'missing' => ['is-wants', $outlook->missing]] as $key => [$colour, $cents]) {
            $useful = min($cents, $room);
            $room -= $useful;
            if ($useful >= self::LEAST) {
                $links[] = new FlowLink($key, 'goal', $useful, $colour, "$key goal");
            }
            if ($cents - $useful >= self::LEAST) {
                $links[] = new FlowLink($key, 'spare', $cents - $useful, 'is-available', 'spare');
            }
        }

        return $links;
    }

    /**
     * Accounts or levels to draw, with their amount; none if one of them owes more than it owns, as a flow has no place
     * for a debt.
     *
     * @param list<GoalPart> $parts from the largest to the smallest
     *
     * @return list<array{string, int}>
     */
    private function parts(array $parts): array
    {
        if (array_filter($parts, static fn(GoalPart $part): bool => $part->cents < 0) !== []) {
            return [];
        }
        $named = array_map(fn(GoalPart $part): array => [
            $part->source instanceof Level ? $this->translator->trans($part->source->label(), [], 'levels') : $part->source->name,
            $part->cents,
        ], array_values(array_filter($parts, static fn(GoalPart $part): bool => $part->cents >= self::LEAST)));
        if (count($named) <= self::MOST_PARTS) {
            return $named;
        }

        return [
            ...array_slice($named, 0, self::MOST_PARTS - 1),
            [$this->translator->trans('Autres comptes'), array_sum(array_column(array_slice($named, self::MOST_PARTS - 1), 1))],
        ];
    }
}
