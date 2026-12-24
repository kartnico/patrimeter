<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Application\Game;

use Patrimeter\Application\Game\GameView;
use Patrimeter\Application\Game\NextStar;
use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\ChallengeResult;
use Patrimeter\Domain\Game\GameFacts;
use Patrimeter\Domain\Game\HabitPyramid;
use Patrimeter\Domain\Game\StarAction;
use Patrimeter\Domain\Month;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The star to aim at now: what gives one right away, then the nearest habit, then savings, then what is to be set up. */
final class NextStarTest extends TestCase
{
    /** Kept stars that leave a single challenge open: every other one is complete. */
    private const array ALL = ['first_steps' => 5, 'streak' => 3, 'up_to_date' => 3, 'precaution' => 3, 'no_consumer_credit' => 3, 'goal' => 3, 'budget' => 3, 'security' => 2, 'savings_rate' => 3];

    /**
     * Someone who has done everything there is to do this month: whatever is missing takes time, savings or a choice.
     *
     * @param array<string, mixed> $changes named arguments of GameFacts
     */
    private static function facts(array $changes = []): GameFacts
    {
        $month = Month::fromString('2026-11');

        /** @phpstan-ignore argument.type (named arguments of a test) */
        return new GameFacts(...$changes + [
            'month' => $month,
            'enteredMonths' => [Month::fromString('2026-10'), $month],
            'completeMonths' => 2,
            'monthComplete' => true,
            'accountCount' => 3,
            'hasHousehold' => true,
            'hasProperty' => true,
            'precautionMonths' => 1,
            'consumerCreditFreeMonths' => 2,
            'budgetMonths' => 2,
            'budgetEntered' => true,
            'goalCount' => 1,
            'goalName' => 'Apport',
            'goalPercent' => 30,
            'passkeys' => 2,
            'savingsRateTarget' => 10,
            'savingsRateMonths' => 2,
        ]);
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, int>, ?StarAction, Challenge, int, string}> */
    public static function situations(): iterable
    {
        $october = [Month::fromString('2026-10')];
        yield 'a new account: the first of the first steps' => [['enteredMonths' => [], 'completeMonths' => 0, 'monthComplete' => false, 'accountCount' => 0, 'hasHousehold' => false, 'hasProperty' => false, 'goalCount' => 0, 'goalPercent' => null, 'budgetMonths' => 0, 'budgetEntered' => false, 'passkeys' => 0], [], StarAction::Household, Challenge::FirstSteps, 1, 'Décrivez votre foyer'];
        yield 'then the accounts, before any balance' => [['enteredMonths' => [], 'completeMonths' => 0, 'monthComplete' => false, 'accountCount' => 0, 'hasProperty' => false, 'passkeys' => 0], ['first_steps' => 2], StarAction::Accounts, Challenge::FirstSteps, 1, 'Créez vos comptes'];
        yield 'the month to enter gives two stars at once' => [['enteredMonths' => $october, 'completeMonths' => 0, 'monthComplete' => false, 'passkeys' => 1], ['first_steps' => 4, 'security' => 1], StarAction::MonthEntered, Challenge::FirstSteps, 2, 'Saisissez les soldes %of_month%'];
        yield 'a month entered in part is worth completing' => [['completeMonths' => 5, 'monthComplete' => false], ['up_to_date' => 1] + self::ALL, StarAction::MonthCompleted, Challenge::UpToDate, 1, 'Complétez les soldes %of_month%'];
        yield 'the budget of the month' => [['budgetMonths' => 2, 'budgetEntered' => false, 'passkeys' => 1], ['budget' => 1, 'security' => 1] + self::ALL, StarAction::BudgetEntered, Challenge::Budget, 1, 'Enregistrez le budget %of_month%'];
        yield 'a passkey, when nothing else gives a star at once' => [['passkeys' => 1], ['security' => 1], StarAction::Passkey, Challenge::Security, 1, 'Enregistrez une passkey'];

        yield 'the nearest habit' => [['completeMonths' => 4, 'budgetMonths' => 3], ['streak' => 0, 'up_to_date' => 1, 'budget' => 2] + self::ALL, null, Challenge::Streak, 0, 'Encore %count% mois de saisie de suite.|Encore %count% mois de saisie de suite.'];
        yield 'a habit whose month is still to enter' => [['enteredMonths' => $october, 'completeMonths' => 1, 'monthComplete' => false], ['streak' => 1] + self::ALL, StarAction::MonthEntered, Challenge::Streak, 0, 'Encore %count% mois de saisie de suite.|Encore %count% mois de saisie de suite.'];
        yield 'savings, once the habits have all their stars' => [[], ['precaution' => 1, 'goal' => 1] + self::ALL, StarAction::SeeBudget, Challenge::Precaution, 0, 'Encore l\'équivalent de %count% mois de dépenses à mettre de côté.|Encore l\'équivalent de %count% mois de dépenses à mettre de côté.'];
        yield 'a consumer loan left to repay takes money, not time' => [['consumerCreditFreeMonths' => 0], ['no_consumer_credit' => 1, 'streak' => 2] + self::ALL, null, Challenge::Streak, 0, 'Encore %count% mois de saisie de suite.|Encore %count% mois de saisie de suite.'];
        yield 'so does a budget that saves less than the rate aimed at' => [['savingsRateMonths' => 0], ['savings_rate' => 0] + self::ALL, StarAction::SeeBudget, Challenge::SavingsRate, 0, 'Encore %count% mois de suite dont le budget prévoit au moins %rate% % d\'épargne.|Encore %count% mois de suite dont le budget prévoit au moins %rate% % d\'épargne.'];

        yield 'a savings rate to choose' => [['savingsRateTarget' => null, 'savingsRateMonths' => 0], ['savings_rate' => 0] + self::ALL, StarAction::SavingsRate, Challenge::SavingsRate, 0, 'Choisissez le taux d\'épargne que vous visez'];
        yield 'a goal deleted since' => [['goalCount' => 0, 'goalName' => null, 'goalPercent' => null], ['goal' => 1] + self::ALL, StarAction::Goal, Challenge::Goal, 0, 'Fixez un objectif d\'épargne'];
        yield 'a property comes last, as not everybody has one' => [['hasProperty' => false, 'savingsRateTarget' => null, 'savingsRateMonths' => 0], ['first_steps' => 4, 'savings_rate' => 0] + self::ALL, StarAction::SavingsRate, Challenge::SavingsRate, 0, 'Choisissez le taux d\'épargne que vous visez'];
        yield 'only a property left' => [['hasProperty' => false], ['first_steps' => 4] + self::ALL, StarAction::Property, Challenge::FirstSteps, 1, 'Ajoutez votre résidence ou un bien immobilier'];
    }

    /**
     * @param array<string, mixed> $facts
     * @param array<string, int>   $kept
     */
    #[DataProvider('situations')]
    public function testTheStarToAimAt(array $facts, array $kept, ?StarAction $action, Challenge $challenge, int $gain, string $sentence): void
    {
        $next = NextStar::of(self::view(self::facts($facts), $kept), static fn(): bool => true);

        self::assertNotNull($next);
        self::assertSame([$action, $challenge, $gain], [$next->action, $next->card->challenge(), $next->gain]);
        self::assertSame($sentence, $next->sentence());
    }

    public function testAnActionOutOfReachIsNotSuggested(): void
    {
        $noPasskey = static fn(StarAction $action): bool => $action !== StarAction::Passkey;
        $facts = self::facts(['passkeys' => 0]);

        self::assertSame(Challenge::Streak, NextStar::of(self::view($facts, ['security' => 0, 'streak' => 1] + self::ALL), $noPasskey)?->card->challenge());
        self::assertNull(NextStar::of(self::view($facts, ['security' => 0] + self::ALL), $noPasskey), 'nothing left that this account can earn');
    }

    public function testNoStarIsLeftOnceTheyAreAllEarned(): void
    {
        $view = self::view(self::facts(), self::ALL);

        self::assertSame($view->maxStars(), $view->totalStars());
        self::assertNull(NextStar::of($view, static fn(): bool => true));
    }

    /** @param array<string, int> $kept */
    private static function view(GameFacts $facts, array $kept): GameView
    {
        $results = array_map(static fn(Challenge $challenge): ChallengeResult => $challenge->evaluate($facts), Challenge::cases());
        foreach ($results as $result) {
            // As Game::view() does: a star reached this month is kept.
            $kept[$result->challenge->value] = max($kept[$result->challenge->value] ?? 0, $result->stars());
        }

        return new GameView($facts, $results, $kept, null, false, HabitPyramid::of($facts, null));
    }
}
