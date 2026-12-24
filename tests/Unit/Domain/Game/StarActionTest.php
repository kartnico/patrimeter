<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain\Game;

use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\FirstStep;
use Patrimeter\Domain\Game\GameFacts;
use Patrimeter\Domain\Game\StarAction;
use Patrimeter\Domain\Month;
use PHPUnit\Framework\TestCase;

/** What can be done towards a star, and the challenges it advances. */
final class StarActionTest extends TestCase
{
    public function testEveryFirstStepIsAnAction(): void
    {
        foreach (FirstStep::cases() as $step) {
            $action = StarAction::from($step->value);
            self::assertContains(Challenge::FirstSteps, $action->advances(), $step->value);
            self::assertNotNull($action->sentence());
        }
    }

    public function testTheOrderOfTheSuggestions(): void
    {
        $first = [StarAction::Household, StarAction::Accounts, StarAction::MonthEntered, StarAction::MonthCompleted, StarAction::BudgetEntered, StarAction::Goal, StarAction::Passkey, StarAction::Property];

        self::assertSame(range(0, 7), array_map(static fn(StarAction $action): int => $action->position(), $first));
    }

    public function testEachActionAdvancesItsOwnChallenges(): void
    {
        self::assertSame([Challenge::FirstSteps, Challenge::Streak, Challenge::UpToDate], StarAction::MonthEntered->advances());
        self::assertSame([Challenge::UpToDate], StarAction::MonthCompleted->advances());
        self::assertSame([Challenge::Budget], StarAction::BudgetEntered->advances());
        self::assertSame([Challenge::Security], StarAction::Passkey->advances());
        foreach ([StarAction::SeeBudget, StarAction::SeeGoals, StarAction::SeeLoans] as $look) {
            self::assertSame([], $look->advances());
            self::assertNull($look->sentence(), 'something to look at, not to do');
        }
        self::assertSame([], StarAction::SavingsRate->advances(), 'the rate chosen may already be held, or not');
    }

    public function testAnotherValueGivesItsOwnStars(): void
    {
        $streak = Challenge::Streak->evaluate(new GameFacts(Month::fromString('2026-11'), [Month::fromString('2026-10'), Month::fromString('2026-11')]));

        self::assertSame([0, 0, 1, 1, 2, 3], array_map($streak->starsAt(...), [0, 2, 3, 5, 6, 12]));
        self::assertSame(0, $streak->stars());
    }
}
