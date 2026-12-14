<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Game;

/**
 * Floor of the pyramid of habits (the saver profile of version 3), computed each month: the highest floor whose
 * condition is met along with those of every floor below. Built on habits and safety only, never on the split between
 * the levels nor on risk; it describes where the user stands and is not a suitability test. The values stay those of
 * the saver stages, read by the API.
 */
enum SaverStage: string
{
    case Discovery = 'discovery';
    case Organized = 'organized';
    case Protected = 'protected';
    case Serene = 'serene';
    case Builder = 'builder';

    public function label(): string
    {
        return match ($this) {
            self::Discovery => 'Faire le point',
            self::Organized => 'Prendre le rythme',
            self::Protected => 'Se protéger',
            self::Serene => 'Alléger ses crédits',
            self::Builder => 'Construire',
        };
    }

    /** Rank of the floor, from 1 (the base). */
    public function number(): int
    {
        return (int) array_search($this, self::cases(), true) + 1;
    }

    /**
     * Challenges that belong to this floor: those that build its habit. Each challenge belongs to exactly one floor.
     *
     * @return list<Challenge>
     */
    public function challenges(): array
    {
        return match ($this) {
            self::Discovery => [Challenge::FirstSteps],
            self::Organized => [Challenge::Streak, Challenge::UpToDate, Challenge::Budget],
            self::Protected => [Challenge::Precaution, Challenge::Security],
            self::Serene => [Challenge::NoConsumerCredit],
            self::Builder => [Challenge::Goal, Challenge::SavingsRate],
        };
    }

    public function requirement(): string
    {
        return match ($this) {
            self::Discovery => 'Saisir les soldes d\'un premier mois.',
            self::Organized => 'Saisir le solde de tous vos comptes pendant trois mois.',
            self::Protected => 'Avoir sur l\'épargne de précaution autant de mois de dépenses que votre cible.',
            self::Serene => 'N\'avoir plus aucun crédit à la consommation à rembourser.',
            self::Builder => 'Atteindre un objectif d\'épargne et saisir douze mois de suite.',
        };
    }

    public function isMet(GameFacts $facts): bool
    {
        return match ($this) {
            self::Discovery => $facts->enteredMonths !== [],
            self::Organized => $facts->completeMonths >= 3,
            self::Protected => $facts->precautionMonths !== null && $facts->precautionMonths >= max(1, $facts->precautionTarget),
            self::Serene => $facts->consumerCreditFreeMonths >= 1,
            self::Builder => $facts->goalReached && $facts->streak()->length >= 12,
        };
    }

    /**
     * How far the user is from this stage's condition, when it can be counted: the value measured, capped at the
     * target, and the target. Null when the condition is a yes or no (Serene) or cannot be measured yet (no budget).
     *
     * @return array{value: int, target: int}|null
     */
    public function measure(GameFacts $facts): ?array
    {
        [$value, $target] = match ($this) {
            self::Discovery => [count($facts->enteredMonths), 1],
            self::Organized => [$facts->completeMonths, 3],
            self::Protected => [$facts->precautionMonths, max(1, $facts->precautionTarget)],
            self::Serene => [null, 0],
            self::Builder => [$facts->streak()->length, 12],
        };

        return $value === null ? null : ['value' => min($value, $target), 'target' => $target];
    }

    /** What measure() counts, for the bar towards this stage (French source string); null without a measure. */
    public function measureLabel(): ?string
    {
        return match ($this) {
            self::Discovery => 'Mois saisis',
            self::Organized => 'Mois où tous les comptes sont saisis',
            self::Protected => 'Mois de dépenses de côté',
            self::Serene => null,
            self::Builder => 'Mois de saisie de suite',
        };
    }

    /** The floor reached (built with every floor below it), or null before the first month entered. */
    public static function of(GameFacts $facts): ?self
    {
        $reached = null;
        foreach (self::cases() as $stage) {
            if (!$stage->isMet($facts)) {
                break;
            }
            $reached = $stage;
        }

        return $reached;
    }

    /** The stage after this one, or null for the last one. */
    public function next(): ?self
    {
        return match ($this) {
            self::Discovery => self::Organized,
            self::Organized => self::Protected,
            self::Protected => self::Serene,
            self::Serene => self::Builder,
            self::Builder => null,
        };
    }
}
