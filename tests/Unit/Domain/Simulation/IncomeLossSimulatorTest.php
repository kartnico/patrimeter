<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain\Simulation;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Simulation\HouseholdSituation;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomeLossSimulator;
use Patrimeter\Domain\Simulation\IncomePeriod;
use Patrimeter\Domain\Simulation\Lever;
use Patrimeter\Domain\Simulation\LeverKind;
use Patrimeter\Domain\Simulation\Outlook;
use Patrimeter\Domain\Simulation\PlanStep;
use Patrimeter\Domain\Simulation\PlanStepKind;
use Patrimeter\Domain\Simulation\PropertyAsset;
use Patrimeter\Domain\Simulation\ScenarioPreset;
use PHPUnit\Framework\TestCase;

/**
 * Income loss projection, on the household of the documentation: Camille earns €4,200 a month, Sam €1,600; needs
 * €3,100, wants €1,100, savings €1,600; €13,500 of emergency savings, €24,000 of euro funds, €31,000 of shares, a flat
 * in Biarritz worth €150,000 net of its loan and a house (main residence) worth €180,000 net.
 */
final class IncomeLossSimulatorTest extends TestCase
{
    private const int CAMILLE = Household::FIRST_ADULT;
    private const int SAM = Household::SECOND_ADULT;

    public function testWithoutAnyIncomeTheReservesLastInTheOrderOfTheirAvailability(): void
    {
        $result = IncomeLossSimulator::simulate(self::household(), ScenarioPreset::NoIncome->scenario(self::household()));

        self::assertSame(self::CAMILLE, $result->scenario->adult, 'the ready-made scenarios are about the main earner');
        self::assertSame(2_600_00, $result->worstGap(), 'savings paused: €4,200 of spending against Sam\'s €1,600');
        self::assertSame(1_600_00, $result->lowestIncome());
        self::assertEqualsWithDelta(0.724, $result->incomeDrop(), 0.001);
        // €13,500 / €2,600: five months and part of the sixth; then the euro funds, until the fifteenth month.
        self::assertSame(6, $result->precautionEmptyMonth);
        self::assertSame(15, $result->fondsEurosEmptyMonth);
        self::assertSame(15, $result->firstSaleMonth);
        self::assertSame(14, $result->autonomyMonths(), 'months held without selling anything');
        // €68,500 of financial reserves for €2,600 a month: uncovered from the 27th month on.
        self::assertSame(27, $result->firstUncoveredMonth);
        self::assertSame(36 * 2_600_00 - 68_500_00, $result->uncovered);
        self::assertSame(Outlook::Critical, $result->outlook);
        self::assertSame(1_600_00, $result->levers[0]->amount, 'the savings paused');
    }

    public function testTheLeversGoFromTheMostAvailableToTheMainResidenceLast(): void
    {
        $result = IncomeLossSimulator::simulate(self::household(), ScenarioPreset::NoIncome->scenario(self::household()));

        self::assertSame(
            [LeverKind::Budget, LeverKind::Precaution, LeverKind::FondsEuros, LeverKind::Actions, LeverKind::Property, LeverKind::MainResidence],
            array_map(static fn(Lever $lever): LeverKind => $lever->kind, $result->levers),
        );
        [$budget, $precaution, , , $flat, $house] = $result->levers;
        self::assertSame(1_600_00, $budget->amount, 'savings paused');
        self::assertSame(330_00, $budget->possible, 'the wants cut by 30 % would free €330 more');
        self::assertEqualsWithDelta(13_500 / 2_600, $precaution->months, 0.0001);
        self::assertSame('Appartement à Biarritz', $flat->name);
        self::assertEqualsWithDelta(150_000 / 2_600, $flat->months, 0.0001);
        self::assertSame('Maison', $house->name);
        self::assertTrue($house->isSpared(), 'the flat covers the shortfall left: the house stays out of the plan');
    }

    public function testThePlanStartsLettingOrSellingTheOtherPropertySixMonthsBeforeTheReservesRunOut(): void
    {
        $result = IncomeLossSimulator::simulate(self::household(), ScenarioPreset::NoIncome->scenario(self::household()));

        self::assertSame([
            [PlanStepKind::Adjust, 1],
            [PlanStepKind::DrawPrecaution, 1],
            [PlanStepKind::DrawFondsEuros, 6],
            [PlanStepKind::SellInvestments, 15],
            [PlanStepKind::Property, 21],
        ], self::steps($result->plan));
        self::assertSame('Appartement à Biarritz', $result->plan[4]->name);
        self::assertSame(2_600_00, $result->plan[1]->amount, 'largest monthly draw');
    }

    public function testAShortAndPartialLossIsCoveredByTheEmergencySavingsAndThenRebuilt(): void
    {
        $result = IncomeLossSimulator::simulate(self::household(), ScenarioPreset::ReducedYear->scenario(self::household()));

        self::assertSame(80_00, $result->worstGap(), '60 % of €4,200 and Sam\'s €1,600 against €4,200 of spending');
        self::assertSame(Outlook::Covered, $result->outlook);
        self::assertNull($result->precautionEmptyMonth);
        self::assertNull($result->autonomyMonths());
        self::assertSame(13_500_00 - 12 * 80_00, $result->months[11]->precaution);
        // From the 13th month, Camille's income is back: the €1,600 saved each month rebuild the emergency savings.
        self::assertSame(13_500_00 - 12 * 80_00 + 1_600_00, $result->months[12]->precaution);
        self::assertSame([[PlanStepKind::Adjust, 1], [PlanStepKind::DrawPrecaution, 1], [PlanStepKind::Rebuild, 13]], self::steps($result->plan));
    }

    public function testAJobLossThatOutlastsTheEmergencySavingsIsTight(): void
    {
        $result = IncomeLossSimulator::simulate(self::household(), ScenarioPreset::JobLoss->scenario(self::household()));

        // €80 a month for 18 months, then €2,600 for 6 months: the emergency savings run out in the 23rd month.
        self::assertSame(23, $result->precautionEmptyMonth);
        self::assertNull($result->fondsEurosEmptyMonth);
        self::assertSame(Outlook::Tight, $result->outlook);
        self::assertSame(24_000_00 - (18 * 80_00 + 6 * 2_600_00 - 13_500_00), $result->months[23]->fondsEuros);
        self::assertSame(
            [[PlanStepKind::Adjust, 1], [PlanStepKind::DrawPrecaution, 1], [PlanStepKind::DrawFondsEuros, 23], [PlanStepKind::Rebuild, 25]],
            self::steps($result->plan),
        );
    }

    public function testTheMainResidenceComesUpOnlyWhenNothingElseIsEnough(): void
    {
        $household = self::household(properties: [new PropertyAsset('Studio', false, 10_000_00), new PropertyAsset('Maison', true, 180_000_00)]);
        $result = IncomeLossSimulator::simulate($household, ScenarioPreset::NoIncome->scenario($household));

        // €25,100 left uncovered, more than the studio's €10,000: the house becomes the last resort.
        $house = array_values(array_filter($result->levers, static fn(Lever $lever): bool => $lever->kind === LeverKind::MainResidence))[0] ?? null;
        self::assertNotNull($house);
        self::assertTrue($house->needed);
        self::assertFalse($house->isSpared());
        self::assertSame([PlanStepKind::Property, 21], [$result->plan[4]->kind, $result->plan[4]->month]);
        self::assertSame(PlanStepKind::MainResidence, $result->plan[5]->kind);
        // Uncovered from the 27th month (€1,700, then €2,600 a month): above €10,000 in the 31st, six months earlier.
        self::assertSame(25, $result->plan[5]->month);
    }

    public function testSharesOfPaperRealEstateAreSoldBackNotLetOut(): void
    {
        $household = self::household(properties: [new PropertyAsset('SCPI', false, 20_000_00, true), new PropertyAsset('Maison', true, 180_000_00)]);
        $result = IncomeLossSimulator::simulate($household, ScenarioPreset::NoIncome->scenario($household));

        self::assertSame(
            [LeverKind::Budget, LeverKind::Precaution, LeverKind::FondsEuros, LeverKind::Actions, LeverKind::RealEstateShares, LeverKind::MainResidence],
            array_map(static fn(Lever $lever): LeverKind => $lever->kind, $result->levers),
        );
        // €25,100 uncovered, €20,000 of shares: the house is needed, after the shares sold back three months ahead.
        self::assertSame([PlanStepKind::SellRealEstateShares, 24], [$result->plan[4]->kind, $result->plan[4]->month]);
        self::assertSame('SCPI', $result->plan[4]->name);
        self::assertSame(PlanStepKind::MainResidence, $result->plan[5]->kind);
        self::assertSame([], $household->otherProperties(), 'shares are not a property to let out');
    }

    /** Regression (3.10.0): another property came into the plan even when the shares of paper real estate sufficed. */
    public function testAPropertyComesIntoThePlanOnlyWhenTheSharesDoNotSuffice(): void
    {
        // €25,100 left uncovered: €30,000 of shares suffice, neither the studio nor the house comes into the plan.
        $household = self::household(properties: [new PropertyAsset('SCPI', false, 30_000_00, true), new PropertyAsset('Studio', false, 10_000_00), new PropertyAsset('Maison', true, 180_000_00)]);
        $result = IncomeLossSimulator::simulate($household, ScenarioPreset::NoIncome->scenario($household));
        self::assertSame([[PlanStepKind::SellRealEstateShares, 24]], array_slice(self::steps($result->plan), 4));

        // €20,000 of shares: the shortfall goes beyond them in the 35th month; the studio comes in six months before.
        $household = self::household(properties: [new PropertyAsset('SCPI', false, 20_000_00, true), new PropertyAsset('Studio', false, 10_000_00), new PropertyAsset('Maison', true, 180_000_00)]);
        $result = IncomeLossSimulator::simulate($household, ScenarioPreset::NoIncome->scenario($household));
        self::assertSame([[PlanStepKind::SellRealEstateShares, 24], [PlanStepKind::Property, 29]], array_slice(self::steps($result->plan), 4));
    }

    public function testAStepNamesAPropertyOnlyWhenItIsTheOnlyOneOfItsKind(): void
    {
        $household = self::household(properties: [new PropertyAsset('Studio', false, 10_000_00), new PropertyAsset('Garage', false, 5_000_00), new PropertyAsset('Maison', true, 180_000_00)]);
        $result = IncomeLossSimulator::simulate($household, ScenarioPreset::NoIncome->scenario($household));

        self::assertSame([PlanStepKind::Property, 21, ''], [$result->plan[4]->kind, $result->plan[4]->month, $result->plan[4]->name], 'the plan does not choose between two properties');
        self::assertSame([PlanStepKind::MainResidence, 'Maison'], [$result->plan[5]->kind, $result->plan[5]->name]);
    }

    /**
     * Regression (3.10.0): the plan dated the euro funds from the month the emergency savings reached zero, even when
     * that month's shortfall took them exactly and nothing from the euro funds. Table, summary and plan now agree.
     */
    public function testTheEuroFundsComeIntoThePlanInTheMonthOfTheirFirstWithdrawal(): void
    {
        // €100 of emergency savings, €100 of euro funds, €100 missing for two months, then incomes equal to the spending.
        $result = IncomeLossSimulator::simulate(self::smallHousehold(), new IncomeLossScenario(0, '', self::CAMILLE, [new IncomePeriod(900_00, 2)], 1_000_00, false, 0));

        self::assertSame([0, 100_00], [$result->months[0]->precaution, $result->months[0]->fondsEuros], 'month 1: the emergency savings alone');
        self::assertSame([0, 0], [$result->months[1]->precaution, $result->months[1]->fondsEuros], 'month 2: the euro funds');
        self::assertSame(1, $result->precautionEmptyMonth);
        self::assertSame(2, $result->fondsEurosEmptyMonth, 'the summary says the euro funds run out');
        self::assertSame(Outlook::Tight, $result->outlook);
        // Incomes just equal to the spending afterwards: nothing left over, so no rebuilding announced.
        self::assertSame([[PlanStepKind::DrawPrecaution, 1], [PlanStepKind::DrawFondsEuros, 2]], self::steps($result->plan));
    }

    /** Regression (3.10.0): rebuilding was announced with incomes that only equalled the spending. */
    public function testRebuildingIsAnnouncedOnlyWithASurplus(): void
    {
        $result = IncomeLossSimulator::simulate(self::smallHousehold(), new IncomeLossScenario(0, '', self::CAMILLE, [new IncomePeriod(900_00, 2)], 1_050_00, false, 0));

        self::assertSame([PlanStepKind::Rebuild, 3], [$result->plan[2]->kind, $result->plan[2]->month]);
        self::assertSame(50_00, $result->months[2]->precaution, 'the €50 left over in the third month');
    }

    /** Regression (3.10.0): the lowest incomes started from today's, an amount no month showed when a scenario raised them. */
    public function testTheLowestIncomesAreThoseOfAProjectedMonth(): void
    {
        $result = IncomeLossSimulator::simulate(self::household(), new IncomeLossScenario(0, '', self::SAM, [new IncomePeriod(2_000_00, 36)], 0, false, 0));

        self::assertSame(4_200_00 + 2_000_00, $result->lowestIncome());
        self::assertSame(0.0, $result->incomeDrop());
    }

    /** Regression (3.10.0): the ready-made amounts had cents, which the form (whole euros) could not carry back. */
    public function testTheReadyMadeScenariosAreInWholeEuros(): void
    {
        // €4,143.37 a month: 60 % rounded to the euro (€2,486), the income itself too (€4,143).
        $household = self::household(incomes: [self::CAMILLE => 4_143_37, self::SAM => 1_600_00]);
        foreach (ScenarioPreset::cases() as $preset) {
            $scenario = $preset->scenario($household);
            foreach ([$scenario->afterCents, ...array_map(static fn(IncomePeriod $period): int => $period->monthlyCents, $scenario->periods)] as $cents) {
                self::assertSame(0, $cents % 100, $preset->value);
            }
        }
        $reduced = ScenarioPreset::ReducedYear->scenario($household);
        self::assertSame([2_486_00, 4_143_00], [$reduced->incomeInMonth(1), $reduced->afterCents]);
    }

    public function testIncomesThatCoverTheWholeBudgetLeaveNothingToDecide(): void
    {
        // Sam's €1,900 cut to €1,600 for six months: €5,800 still cover the whole €5,800 budget, savings included.
        $household = self::household(incomes: [self::CAMILLE => 4_200_00, self::SAM => 1_900_00]);
        $result = IncomeLossSimulator::simulate($household, new IncomeLossScenario(0, '', self::SAM, [new IncomePeriod(1_600_00, 6)], 1_900_00, true, 0));

        self::assertSame([[PlanStepKind::NoShortfall, 1]], self::steps($result->plan), 'no need to pause the savings');
    }

    public function testWhatNoReserveNorPropertyCoversIsShown(): void
    {
        $household = self::household(precaution: 0, fondsEuros: 0, actions: 0, properties: []);
        $result = IncomeLossSimulator::simulate($household, ScenarioPreset::NoIncome->scenario($household));

        self::assertSame(Outlook::Critical, $result->outlook);
        self::assertSame(0, $result->autonomyMonths());
        self::assertSame([[PlanStepKind::Adjust, 1], [PlanStepKind::Uncovered, 1]], self::steps($result->plan));
        self::assertSame(36 * 2_600_00, $result->plan[1]->amount);
        self::assertSame([LeverKind::Budget], array_map(static fn(Lever $lever): LeverKind => $lever->kind, $result->levers));
    }

    public function testWithoutShortfallThereIsNothingToDecide(): void
    {
        // Sam earns €1,000 for six months; the savings paused, €5,200 of incomes still cover €4,200 of spending.
        $scenario = new IncomeLossScenario(0, '', self::SAM, [new IncomePeriod(1_000_00, 6)], 1_600_00, true, 0);
        $result = IncomeLossSimulator::simulate(self::household(), $scenario);

        self::assertFalse($result->hasShortfall());
        self::assertSame(Outlook::Covered, $result->outlook);
        self::assertSame([], $result->levers);
        self::assertSame([[PlanStepKind::Adjust, 1], [PlanStepKind::NoShortfall, 1]], self::steps($result->plan));
    }

    public function testTheJointAccountSplitByIncomesWouldFallOnThePartner(): void
    {
        $result = IncomeLossSimulator::simulate(self::household(), ScenarioPreset::NoIncome->scenario(self::household()));

        self::assertNotNull($result->jointAccount);
        self::assertSame(self::SAM, $result->jointAccount->partner);
        self::assertSame(275_862, $result->jointAccount->shareBefore, '€1,600 out of €5,800');
        self::assertSame(1_000_000, $result->jointAccount->shareAtWorst);
        self::assertFalse($result->jointAccount->fixed);
    }

    public function testAFixedSplitOfTheJointAccountDoesNotMove(): void
    {
        $household = self::household(fixedFirstShare: 600_000);
        $result = IncomeLossSimulator::simulate($household, ScenarioPreset::NoIncome->scenario($household));

        self::assertNotNull($result->jointAccount);
        self::assertSame([400_000, 400_000, true], [$result->jointAccount->shareBefore, $result->jointAccount->shareAtWorst, $result->jointAccount->fixed]);
    }

    public function testAnAdultAloneHasNoJointAccount(): void
    {
        $household = new HouseholdSituation(Month::fromString('2026-11'), [self::CAMILLE => 'Camille'], [self::CAMILLE => 3_000_00], 0, 2_000_00, 500_00, 500_00, 5_000_00, 0, 0, 0);
        $result = IncomeLossSimulator::simulate($household, ScenarioPreset::NoIncome->scenario($household));

        self::assertNull($result->jointAccount);
        self::assertSame(2_500_00, $result->worstGap());
        self::assertSame(2, $result->precautionEmptyMonth);
    }

    public function testTheWantsCutAndTheSavingsKeptChangeTheSpending(): void
    {
        $scenario = new IncomeLossScenario(0, '', self::CAMILLE, [new IncomePeriod(0, 36)], 0, false, 50);
        $result = IncomeLossSimulator::simulate(self::household(), $scenario);

        self::assertSame(3_100_00 + 550_00 + 1_600_00, $result->months[0]->spending);
        self::assertSame(550_00, $result->levers[0]->amount, 'the wants cut');
        self::assertSame(1_600_00, $result->levers[0]->possible, 'the savings could still be paused');
    }

    public function testTheMainEarnerIsTheFirstAdultOnATie(): void
    {
        $household = self::household(incomes: [self::CAMILLE => 2_000_00, self::SAM => 2_000_00]);
        self::assertSame(self::CAMILLE, $household->mainEarner());
        self::assertSame(self::SAM, self::household(incomes: [self::CAMILLE => 1_000_00, self::SAM => 2_000_00])->mainEarner());
    }

    public function testAScenarioStaysWithinTheHorizonAndTheHousehold(): void
    {
        self::assertSame(2_520_00, ScenarioPreset::ReducedYear->scenario(self::household())->incomeInMonth(12));
        self::assertSame(4_200_00, ScenarioPreset::ReducedYear->scenario(self::household())->incomeInMonth(13));

        $this->expectException(\InvalidArgumentException::class);
        new IncomeLossScenario(0, '', self::CAMILLE, [new IncomePeriod(0, 30), new IncomePeriod(0, 7)], 0, true, 0);
    }

    public function testAScenarioAboutAnAdultOutsideTheHouseholdIsRefused(): void
    {
        $household = new HouseholdSituation(Month::fromString('2026-11'), [self::CAMILLE => 'Camille'], [self::CAMILLE => 3_000_00], 0, 2_000_00, 500_00, 500_00, 0, 0, 0, 0);

        $this->expectException(\InvalidArgumentException::class);
        IncomeLossSimulator::simulate($household, new IncomeLossScenario(0, '', self::SAM, [new IncomePeriod(0, 12)], 0, true, 0));
    }

    /**
     * @param array<int, int>|null     $incomes
     * @param list<PropertyAsset>|null $properties
     */
    private static function household(
        ?array $incomes = null,
        int $precaution = 13_500_00,
        int $fondsEuros = 24_000_00,
        int $actions = 31_000_00,
        ?array $properties = null,
        ?int $fixedFirstShare = null,
    ): HouseholdSituation {
        return new HouseholdSituation(
            Month::fromString('2026-11'),
            [self::CAMILLE => 'Camille', self::SAM => 'Sam'],
            $incomes ?? [self::CAMILLE => 4_200_00, self::SAM => 1_600_00],
            0,
            3_100_00,
            1_100_00,
            1_600_00,
            $precaution,
            $fondsEuros,
            $actions,
            0,
            $properties ?? [new PropertyAsset('Maison', true, 180_000_00), new PropertyAsset('Appartement à Biarritz', false, 150_000_00)],
            true,
            $fixedFirstShare,
        );
    }

    /** Camille alone: €1,000 of incomes for €1,000 of needs; €100 of emergency savings and €100 of euro funds. */
    private static function smallHousehold(): HouseholdSituation
    {
        return new HouseholdSituation(Month::fromString('2026-11'), [self::CAMILLE => 'Camille'], [self::CAMILLE => 1_000_00], 0, 1_000_00, 0, 0, 100_00, 100_00, 0, 0);
    }

    /**
     * @param list<PlanStep> $plan
     *
     * @return list<array{PlanStepKind, int}>
     */
    private static function steps(array $plan): array
    {
        return array_map(static fn(PlanStep $step): array => [$step->kind, $step->month], $plan);
    }
}
