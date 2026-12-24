<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Game;

/**
 * What can be done towards the next star of a challenge, in the order it is suggested: the first steps, the balances and
 * the budget of the month, a goal, a passkey, a property for those who have one; then what is chosen or looked at, for a
 * star that takes longer. The first five values are those of the first steps (FirstStep). Texts are the French source
 * strings, translated by the templates.
 */
enum StarAction: string
{
    case Household = 'household';
    case Accounts = 'accounts';
    case MonthEntered = 'month_entered';
    case MonthCompleted = 'month_completed';
    case BudgetEntered = 'budget_entered';
    case Goal = 'goal';
    case Passkey = 'passkey';
    case Property = 'property';
    case SavingsRate = 'savings_rate';
    case SeeBudget = 'see_budget';
    case SeeGoals = 'see_goals';
    case SeeLoans = 'see_loans';

    /** What to do; null when there is only something to look at. %of_month%: the current month. */
    public function sentence(): ?string
    {
        return match ($this) {
            self::Household => 'Décrivez votre foyer',
            self::Accounts => 'Créez vos comptes',
            self::MonthEntered => 'Saisissez les soldes %of_month%',
            self::MonthCompleted => 'Complétez les soldes %of_month%',
            self::BudgetEntered => 'Enregistrez le budget %of_month%',
            self::Goal => 'Fixez un objectif d\'épargne',
            self::Passkey => 'Enregistrez une passkey',
            self::Property => 'Ajoutez votre résidence ou un bien immobilier',
            self::SavingsRate => 'Choisissez le taux d\'épargne que vous visez',
            self::SeeBudget, self::SeeGoals, self::SeeLoans => null,
        };
    }

    /** Button that leads there. */
    public function button(): string
    {
        return match ($this) {
            self::Household => 'Décrire le foyer',
            self::Accounts => 'Créer les comptes',
            self::MonthEntered => 'Saisir le mois',
            self::MonthCompleted => 'Compléter le mois',
            self::BudgetEntered => 'Saisir le budget',
            self::Goal => 'Nouvel objectif',
            self::Passkey => 'Ajouter une passkey',
            self::Property => 'Créer un bien immobilier',
            self::SavingsRate => 'Choisir le taux',
            self::SeeBudget => 'Voir le budget',
            self::SeeGoals => 'Voir les objectifs',
            self::SeeLoans => 'Voir les comptes',
        };
    }

    /** Rank in the order of the suggestions. */
    public function position(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /**
     * Challenges whose measure goes up by one as soon as it is done.
     *
     * @return list<Challenge>
     */
    public function advances(): array
    {
        return match ($this) {
            self::Household, self::Accounts, self::Goal, self::Property => [Challenge::FirstSteps],
            self::MonthEntered => [Challenge::FirstSteps, Challenge::Streak, Challenge::UpToDate],
            self::MonthCompleted => [Challenge::UpToDate],
            self::BudgetEntered => [Challenge::Budget],
            self::Passkey => [Challenge::Security],
            self::SavingsRate, self::SeeBudget, self::SeeGoals, self::SeeLoans => [],
        };
    }
}
