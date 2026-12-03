<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain\Projection;

use Patrimeter\Domain\Level;
use Patrimeter\Domain\Projection\OneOffEvent;
use Patrimeter\Domain\Projection\Pension;
use Patrimeter\Domain\Projection\ProjectionAssumptions;
use Patrimeter\Domain\Projection\ProjectionStart;
use Patrimeter\Domain\Projection\WealthProjection;
use PHPUnit\Framework\TestCase;

/**
 * Long-term projection, in today's euros. Household of the examples: 100 000 € on the financial levels (all on the
 * precaution level), 2 000 € of spending a month (1 500 € of needs), 1 000 € saved a month; first adult born in 1988.
 */
final class WealthProjectionTest extends TestCase
{
    private const array ALL_PRECAUTION = ['precaution' => 1_000_000, 'fonds_euros' => 0, 'actions' => 0, 'immobilier' => 0, 'exotique' => 0];

    private static function start(?int $spending = 200_000, ?int $birth = 1988): ProjectionStart
    {
        return new ProjectionStart(2026, ['precaution' => 10_000_000, 'fonds_euros' => 0, 'actions' => 0, 'immobilier' => 0, 'exotique' => 0], $spending, $spending === null ? null : 150_000, self::ALL_PRECAUTION, [1 => $birth], 100_000);
    }

    /**
     * @param array<string, int> $returns
     * @param list<Pension>      $pensions
     * @param list<OneOffEvent>  $events
     */
    private static function assumptions(array $returns = [], int $inflation = 0, int $saving = 100_000, array $pensions = [], array $events = []): ProjectionAssumptions
    {
        return new ProjectionAssumptions(30, $saving, $returns + ['precaution' => 0, 'fonds_euros' => 0, 'actions' => 0, 'immobilier' => 0, 'exotique' => 0], $inflation, 400, $pensions, $events);
    }

    public function testWithoutReturnTheSavingsAddUpAndTheTargetIsSpendingTimes25(): void
    {
        $projection = WealthProjection::run(self::start(), self::assumptions());

        self::assertSame(10_000_000 + 10 * 12 * 100_000, $projection->year(10)->total());
        // 2 000 € × 12 ÷ 4 % = 600 000 €: 100 000 € + 12 000 € a year, reached after 42 years.
        self::assertSame(60_000_000, $projection->year(0)->target);
        self::assertSame(2026 + 42, $projection->independenceYear);
        self::assertSame(16, $projection->percentToday());
        self::assertSame(2068 - 1988, $projection->age(1, 2068));
        self::assertTrue($projection->assumptions->hasNoReturn());
    }

    public function testAReturnEqualToTheInflationChangesNothingInTodaysEuros(): void
    {
        $real = WealthProjection::run(self::start(), self::assumptions(['precaution' => 200], 200));
        $none = WealthProjection::run(self::start(), self::assumptions());

        self::assertEqualsWithDelta($none->year(30)->total(), $real->year(30)->total(), 2);
        self::assertFalse($real->assumptions->hasNoReturn());
    }

    public function testAHigherReturnBringsIndependenceCloser(): void
    {
        $projection = WealthProjection::run(self::start(), self::assumptions(['precaution' => 500], 200));

        self::assertNotNull($projection->independenceYear);
        self::assertLessThan(2068, $projection->independenceYear);
        self::assertGreaterThanOrEqual($projection->independenceYear, $projection->yearOnePointLower() ?? 9999);
        self::assertNull($projection->yearWithoutSaving(), '100 000 € at 3 % real alone stay below 600 000 € for 60 years');
    }

    public function testWithoutBudgetThereIsNoTarget(): void
    {
        $projection = WealthProjection::run(self::start(null), self::assumptions());

        self::assertNull($projection->year(0)->target);
        self::assertNull($projection->independenceYear);
        self::assertNull($projection->percentToday());
        self::assertNull($projection->savingFor(2050));
        self::assertNull($projection->needsCoveredYear());
        self::assertSame(10_000_000 + 12 * 100_000, $projection->year(1)->total(), 'the projection itself still runs');
    }

    public function testATargetNeverReachedGivesNoYear(): void
    {
        $projection = WealthProjection::run(self::start(10_000_000), self::assumptions(saving: 0));

        self::assertNull($projection->independenceYear);
        self::assertNull($projection->yearWithoutSaving());
        self::assertNull($projection->savingFor(2030), 'out of reach even with 100 000 € a month');
    }

    public function testAnUnknownYearOfBirthGivesNoAgeAndLeavesThePensionOut(): void
    {
        $pension = new Pension(1, 64, 100_000);
        $projection = WealthProjection::run(self::start(birth: null), self::assumptions(pensions: [$pension]));

        self::assertNull($projection->age(1, 2050));
        self::assertSame(60_000_000, $projection->year(0)->target, 'no year of departure: as without pension');
        self::assertNull($projection->coastYear());
    }

    public function testThePensionsLowerTheTargetPlusTheYearsUntilDeparture(): void
    {
        // Departure in 2052 with 1 000 € a month: in 2040, (2 000 − 1 000) × 12 ÷ 4 % = 300 000 €, plus 12 years of
        // 12 000 € until the departure = 144 000 €.
        $start = self::start(birth: 1988);
        $assumptions = self::assumptions(pensions: [new Pension(1, 64, 100_000)]);

        self::assertSame(30_000_000 + 14_400_000, WealthProjection::targetIn($start, $assumptions, 2040, 200_000));
        self::assertSame(30_000_000, WealthProjection::targetIn($start, $assumptions, 2052, 200_000), 'once retired');
        $projection = WealthProjection::run($start, $assumptions);
        self::assertNotNull($projection->independenceYear);
        self::assertLessThan($projection->yearWithoutPensions() ?? 9999, $projection->independenceYear);
    }

    public function testCoastFiIsTheYearFromWhichSavingIsNoLongerNeeded(): void
    {
        $projection = WealthProjection::run(self::start(), self::assumptions(['precaution' => 600], 0, pensions: [new Pension(1, 64, 100_000)]));

        $coast = $projection->coastYear();
        self::assertNotNull($coast);
        self::assertLessThanOrEqual(2052, $coast);
        $stopped = WealthProjection::run(self::start(), self::assumptions(['precaution' => 600], 0, pensions: [new Pension(1, 64, 100_000)]), $coast);
        self::assertLessThanOrEqual(2052, (int) $stopped->independenceYear, 'saving nothing from then on, still reached by the departure');
    }

    public function testAnEventMovesItsLevelOnItsYear(): void
    {
        $projection = WealthProjection::run(self::start(), self::assumptions(events: [new OneOffEvent('Héritage', 2030, 5_000_000, Level::Actions), new OneOffEvent('Travaux', 2031, -1_000_000, Level::Precaution)]));

        self::assertSame(0, $projection->year(3)->value(Level::Actions));
        self::assertSame(5_000_000, $projection->year(4)->value(Level::Actions));
        self::assertSame($projection->year(4)->total() + 12 * 100_000 - 1_000_000, $projection->year(5)->total());
    }

    public function testTheSavingNeededForAYearIsTheSmallestThatReachesIt(): void
    {
        $projection = WealthProjection::run(self::start(), self::assumptions(['precaution' => 400], 200));
        $saving = $projection->savingFor(2050);

        self::assertNotNull($saving);
        self::assertSame(0, $saving % 1_000, 'to the nearest 10 €');
        $with = WealthProjection::run(self::start(), self::assumptions(['precaution' => 400], 200, $saving));
        self::assertLessThanOrEqual(2050, (int) $with->independenceYear);
        $less = WealthProjection::run(self::start(), self::assumptions(['precaution' => 400], 200, $saving - 1_000));
        self::assertGreaterThan(2050, $less->independenceYear ?? 9999);
    }

    public function testLivingStandardsAndTheNeedsMilestone(): void
    {
        $projection = WealthProjection::run(self::start(), self::assumptions());

        self::assertSame(45_000_000, $projection->forSpending(150_000)['target'], 'needs alone: 1 500 € × 300');
        self::assertSame(75_000_000, $projection->forSpending(250_000)['target'], '+ 25 %');
        // 450 000 € of capital give 1 500 € a month at 4 %.
        self::assertSame($projection->forSpending(150_000)['year'], $projection->needsCoveredYear());
    }

    public function testTheSavingFollowsTheBudgetItemsThenTheWeightOfTheFinancialLevels(): void
    {
        $values = ['precaution' => 1_000_000, 'fonds_euros' => 3_000_000, 'actions' => 0, 'immobilier' => 20_000_000, 'exotique' => 0];
        $start = new \ReflectionMethod(ProjectionStart::class, 'split');
        // 1 000 € saved: 600 € tied to stocks, the 400 € left split 1/4 precaution, 3/4 euro funds (not real estate).
        self::assertSame(['precaution' => 100_000, 'fonds_euros' => 300_000, 'actions' => 600_000, 'immobilier' => 0, 'exotique' => 0], $start->invoke(null, $values, 100_000, ['actions' => 60_000]));
        // Nothing saved yet anywhere: precaution.
        self::assertSame(['precaution' => 1_000_000, 'fonds_euros' => 0, 'actions' => 0, 'immobilier' => 0, 'exotique' => 0], $start->invoke(null, array_fill_keys(array_keys($values), 0), 0, []));
    }

    /** Regression (3.13.0, review): a larger pension raised the target (its whole amount was bridged until departure). */
    public function testALargerPensionNeverRaisesTheTarget(): void
    {
        // 1 000 € of spending, departure in 10 years: until then, 1 000 € a month to cover, whatever the pension.
        $start = self::start(100_000, 1972);
        $small = self::assumptions(pensions: [new Pension(1, 64, 100_000)]);
        $large = self::assumptions(pensions: [new Pension(1, 64, 200_000)]);

        self::assertSame(12_000_000, WealthProjection::targetIn($start, $small, 2026, 100_000), '10 years × 12 000 €, then nothing');
        self::assertSame(12_000_000, WealthProjection::targetIn($start, $large, 2026, 100_000));
        self::assertSame(0, WealthProjection::targetIn($start, $large, 2036, 100_000), 'retired: covered');
    }

    public function testTwoPensionsCoverTheSpendingStepByStep(): void
    {
        // 3 000 € of spending; 1 000 € from 2036 (first adult born 1972) and 1 500 € from 2040 (second, born 1976):
        // remainder 500 € → 150 000 €; 2026–2035: 2 500 € × 12 × 10 = 300 000 €; 2036–2039: 1 500 € × 12 × 4 = 72 000 €.
        $start = new ProjectionStart(2026, ['precaution' => 0, 'fonds_euros' => 0, 'actions' => 0, 'immobilier' => 0, 'exotique' => 0], 300_000, 200_000, self::ALL_PRECAUTION, [1 => 1972, 2 => 1976]);
        $assumptions = self::assumptions(pensions: [new Pension(1, 64, 100_000), new Pension(2, 64, 150_000)]);

        self::assertSame(15_000_000 + 30_000_000 + 7_200_000, WealthProjection::targetIn($start, $assumptions, 2026, 300_000));
    }
}
