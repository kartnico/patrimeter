<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Application\Game;

use Patrimeter\Application\Game\ChallengeCard;
use Patrimeter\Application\Game\GameView;
use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\ChallengeResult;
use Patrimeter\Domain\Game\FirstStep;
use Patrimeter\Domain\Game\GameFacts;
use Patrimeter\Domain\Game\HabitPyramid;
use Patrimeter\Domain\Game\SaverLevel;
use Patrimeter\Domain\Game\SaverStage;
use Patrimeter\Domain\Game\StarAction;
use Patrimeter\Domain\Month;
use PHPUnit\Framework\TestCase;

/** The Défis page as GameView prepares it: cards of the challenges, their medal, the floor to work on. */
final class ChallengeCardTest extends TestCase
{
    public function testWhatIsMissingFollowsTheKeptStars(): void
    {
        $facts = new GameFacts(Month::fromString('2026-11'), completeMonths: 2);
        // Two stars kept from earlier months, while only two months are complete now.
        $card = self::card($facts, ['up_to_date' => 2], Challenge::UpToDate);

        self::assertSame('started', $card->state());
        self::assertSame('Pour la 3ᵉ étoile', $card->nextStarLabel());
        self::assertSame(10, $card->missing(), 'from this month\'s value up to the third threshold');
        self::assertSame(10, $card->left());
        self::assertSame(12, $card->missingParameters()['%next%']);
        self::assertFalse($card->isComplete());
    }

    public function testACompleteOrUnmeasurableChallengeHasNothingMissing(): void
    {
        $facts = new GameFacts(Month::fromString('2026-11'), passkeys: 2);

        $security = self::card($facts, ['security' => 2], Challenge::Security);
        self::assertTrue($security->isComplete());
        self::assertSame('complete', $security->state());
        self::assertNull($security->nextStarLabel());
        self::assertNull($security->missing());
        self::assertNull($security->action, 'nothing more to do');

        $goal = self::card($facts, [], Challenge::Goal);
        self::assertNull($goal->missing(), 'no goal: the card says what to do first');
        self::assertSame('new', $goal->state());
        self::assertSame('Pour la 1ʳᵉ étoile', $goal->nextStarLabel());
        self::assertSame(StarAction::Goal, $goal->action);
    }

    public function testAMedalIsUnderWayFromTheFirstMonth(): void
    {
        $facts = new GameFacts(Month::fromString('2026-11'), enteredMonths: [Month::fromString('2026-11')]);

        self::assertSame('started', self::card($facts, [], Challenge::Streak)->state(), 'one month of the three of the first star');
        self::assertSame('new', self::card($facts, [], Challenge::Security)->state());
        self::assertSame('started', self::card($facts, ['goal' => 1], Challenge::Goal)->state(), 'the star of a goal deleted since is kept');
    }

    public function testFirstStepsListTheStepsLeft(): void
    {
        $facts = new GameFacts(Month::fromString('2026-11'), accountCount: 2, hasHousehold: true);
        $card = self::card($facts, ['first_steps' => 2], Challenge::FirstSteps);

        self::assertSame(1, $card->missing(), 'one step for the next star');
        self::assertSame(3, $card->left(), 'three to the end');
        self::assertSame([FirstStep::MonthEntered, FirstStep::Property, FirstStep::Goal], $card->remainingSteps);
        self::assertSame(StarAction::MonthEntered, $card->action);
        self::assertSame(StarAction::Goal, self::card(new GameFacts($facts->month, [$facts->month], accountCount: 2, hasHousehold: true), [], Challenge::FirstSteps)->action, 'a property comes last');
    }

    /** What each challenge offers to do now: the balances and the budget of the month, or where its progress is read. */
    public function testEachChallengeLeadsToWhatAdvancesIt(): void
    {
        $month = Month::fromString('2026-11');
        $entered = new GameFacts($month, [$month], accountCount: 1, hasHousehold: true, precautionMonths: 1, goalCount: 1, goalPercent: 10, savingsRateTarget: 10);
        self::assertNull(self::card($entered, [], Challenge::Streak)->action, 'entered: come back next month');
        self::assertSame(StarAction::MonthCompleted, self::card($entered, [], Challenge::UpToDate)->action, 'a balance is still missing');
        self::assertSame(StarAction::BudgetEntered, self::card($entered, [], Challenge::Budget)->action);
        self::assertSame(StarAction::BudgetEntered, self::card($entered, [], Challenge::SavingsRate)->action, 'no budget to measure the rate');
        self::assertSame(StarAction::SeeBudget, self::card($entered, [], Challenge::Precaution)->action);
        self::assertSame(StarAction::SeeGoals, self::card($entered, [], Challenge::Goal)->action);
        self::assertSame(StarAction::SeeLoans, self::card($entered, [], Challenge::NoConsumerCredit)->action);

        $new = new GameFacts($month);
        foreach ([Challenge::Streak, Challenge::UpToDate, Challenge::NoConsumerCredit] as $challenge) {
            self::assertSame(StarAction::Accounts, self::card($new, [], $challenge)->action, $challenge->value);
        }
        foreach ([Challenge::Budget, Challenge::Precaution] as $challenge) {
            self::assertSame(StarAction::Household, self::card($new, [], $challenge)->action, $challenge->value);
        }
        self::assertSame(StarAction::SavingsRate, self::card($new, [], Challenge::SavingsRate)->action);

        $kept = new GameFacts($month, [$month], completeMonths: 1, monthComplete: true, accountCount: 1, hasHousehold: true, consumerCreditFreeMonths: 1, budgetMonths: 1, budgetEntered: true, savingsRateTarget: 10, savingsRateMonths: 1);
        foreach ([Challenge::UpToDate, Challenge::Budget, Challenge::NoConsumerCredit, Challenge::SavingsRate] as $challenge) {
            self::assertNull(self::card($kept, [], $challenge)->action, $challenge->value);
        }
    }

    public function testEachChallengeBelongsToOneFloor(): void
    {
        $view = self::view(new GameFacts(Month::fromString('2026-11')), ['streak' => 2, 'up_to_date' => 1, 'security' => 1]);

        $challenges = array_merge(...array_map(static fn(SaverStage $floor): array => $floor->challenges(), SaverStage::cases()));
        self::assertEqualsCanonicalizing(Challenge::cases(), $challenges);
        self::assertCount(count(Challenge::cases()), array_unique(array_map(static fn(Challenge $challenge): string => $challenge->value, $challenges)));

        $stars = static fn(SaverStage $floor): array => array_map(static fn(ChallengeCard $card): array => [$card->challenge(), $card->stars], $view->floorCards($floor));
        self::assertSame([[Challenge::Budget, 0], [Challenge::UpToDate, 1], [Challenge::Streak, 2]], $stars(SaverStage::Organized), 'from the easiest to win to the hardest');
        self::assertSame([[Challenge::Security, 1], [Challenge::Precaution, 0]], $stars(SaverStage::Protected));
        self::assertSame(4, $view->totalStars());
        self::assertSame(SaverLevel::maxStars(), $view->maxStars());
    }

    public function testTheFloorToWorkOnAndHowFarItIs(): void
    {
        $none = self::view(new GameFacts(Month::fromString('2026-11')), []);
        self::assertNull($none->stage());
        self::assertSame(SaverStage::Discovery, $none->pyramid->current());
        self::assertSame(['value' => 0, 'target' => 1], $none->pyramid->measure());

        $month = Month::fromString('2026-11');
        $organized = self::view(new GameFacts($month, enteredMonths: [Month::fromString('2026-10'), $month], completeMonths: 4, precautionMonths: 2, precautionTarget: 6), []);
        self::assertSame(SaverStage::Organized, $organized->stage());
        self::assertSame(SaverStage::Protected, $organized->pyramid->current());
        self::assertSame(['value' => 2, 'target' => 6], $organized->pyramid->measure());
        self::assertNull(SaverStage::Serene->measure(new GameFacts($month)), 'a yes or no condition has no bar');
        self::assertNull(SaverStage::Protected->measure(new GameFacts($month)), 'no budget: nothing to count yet');
    }

    /** @param array<string, int> $best */
    private static function card(GameFacts $facts, array $best, Challenge $challenge): ChallengeCard
    {
        foreach (self::view($facts, $best)->cards() as $card) {
            if ($card->challenge() === $challenge) {
                return $card;
            }
        }
        self::fail($challenge->value);
    }

    /** @param array<string, int> $best */
    private static function view(GameFacts $facts, array $best): GameView
    {
        $results = array_map(static fn(Challenge $challenge): ChallengeResult => $challenge->evaluate($facts), Challenge::cases());

        return new GameView($facts, $results, $best, HabitPyramid::of($facts, null));
    }
}
