<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain\Game;

use Patrimeter\Domain\Game\FloorState;
use Patrimeter\Domain\Game\GameFacts;
use Patrimeter\Domain\Game\HabitPyramid;
use Patrimeter\Domain\Game\SaverStage;
use Patrimeter\Domain\Month;
use PHPUnit\Framework\TestCase;

/** The pyramid of habits: floors built from the base, the floor to work on, and the floors to rebuild. */
final class HabitPyramidTest extends TestCase
{
    public function testBeforeAnyEntryTheBaseIsUnderConstruction(): void
    {
        $pyramid = HabitPyramid::of(new GameFacts(self::month()), null);

        self::assertNull($pyramid->reached());
        self::assertSame(0, $pyramid->builtCount());
        self::assertSame(SaverStage::Discovery, $pyramid->current());
        self::assertSame([FloorState::Building, FloorState::Upcoming, FloorState::Upcoming, FloorState::Upcoming, FloorState::Upcoming], self::states($pyramid));
    }

    public function testTheFloorToWorkOnIsTheLowestThatDoesNotHold(): void
    {
        // Entered and complete, no emergency savings yet, no consumer loan: floor 4 is met but stands on floor 3.
        $pyramid = HabitPyramid::of(self::organized(precautionMonths: 2, creditFree: 3), null);

        self::assertSame(SaverStage::Organized, $pyramid->reached());
        self::assertSame(SaverStage::Protected, $pyramid->current());
        self::assertSame(['value' => 2, 'target' => 4], $pyramid->measure());
        self::assertSame([FloorState::Built, FloorState::Built, FloorState::Building, FloorState::Upcoming, FloorState::Upcoming], self::states($pyramid));
    }

    public function testAFloorBuiltBeforeThatNoLongerHoldsIsToRebuildAndKeepsTheBest(): void
    {
        // Floor 4 was reached on an earlier month; the emergency savings are now under the target.
        $pyramid = HabitPyramid::of(self::organized(precautionMonths: 2, creditFree: 3), SaverStage::Serene);

        self::assertSame(SaverStage::Protected, $pyramid->current());
        self::assertSame(SaverStage::Serene, $pyramid->best(), 'the highest floor ever reached is never lowered');
        self::assertSame([FloorState::Built, FloorState::Built, FloorState::Rebuild, FloorState::Rebuild, FloorState::Upcoming], self::states($pyramid));
    }

    public function testTheBestFloorRisesWithTheFloorReached(): void
    {
        $pyramid = HabitPyramid::of(self::organized(precautionMonths: 4, creditFree: 3), SaverStage::Organized);

        self::assertSame(SaverStage::Serene, $pyramid->reached());
        self::assertSame(SaverStage::Serene, $pyramid->best());
        self::assertSame(SaverStage::Builder, $pyramid->current());
        self::assertSame(4, $pyramid->builtCount());
    }

    public function testFiveFloorsThatHoldLeaveNothingToWorkOn(): void
    {
        $month = self::month();
        $entered = array_map(static fn(int $back): Month => $month->addMonths(-$back), range(11, 0));
        $facts = new GameFacts($month, enteredMonths: $entered, completeMonths: 12, precautionMonths: 6, precautionTarget: 4, consumerCreditFreeMonths: 12, goalReached: true);
        $pyramid = HabitPyramid::of($facts, null);

        self::assertNull($pyramid->current());
        self::assertNull($pyramid->measure());
        self::assertSame(5, $pyramid->builtCount());
        self::assertSame(array_fill(0, 5, FloorState::Built), self::states($pyramid));
    }

    public function testFloorsAreNumberedFromTheBase(): void
    {
        self::assertSame([1, 2, 3, 4, 5], array_map(static fn(SaverStage $floor): int => $floor->number(), SaverStage::cases()));
    }

    private static function month(): Month
    {
        return Month::fromString('2026-11');
    }

    private static function organized(int $precautionMonths, int $creditFree): GameFacts
    {
        $month = self::month();

        return new GameFacts($month, enteredMonths: [$month->addMonths(-2), $month->previous(), $month], completeMonths: 3, precautionMonths: $precautionMonths, precautionTarget: 4, consumerCreditFreeMonths: $creditFree);
    }

    /** @return list<FloorState> */
    private static function states(HabitPyramid $pyramid): array
    {
        return array_map(static fn(array $floor): FloorState => $floor['state'], $pyramid->floors());
    }
}
