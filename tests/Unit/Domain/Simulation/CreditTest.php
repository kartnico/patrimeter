<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain\Simulation;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Simulation\Credit;
use Patrimeter\Domain\Simulation\CreditExample;
use Patrimeter\Domain\Simulation\CreditResult;
use Patrimeter\Domain\Simulation\HouseholdSituation;
use Patrimeter\Domain\Simulation\Outlook;
use Patrimeter\Domain\Simulation\Purchase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Purchase on credit of the Simulation › Crédit tab, on the household of the documentation: €5,800 of income a month,
 * needs €3,100, wants €1,100, savings €1,600, nothing left to allocate, €68,500 of savings and investments and a net
 * worth of €100,000.
 */
final class CreditTest extends TestCase
{
    public function testTheMonthlyPaymentAndTheRepaymentMonthByMonth(): void
    {
        $credit = new Credit(200_000_00, 240, 350);

        self::assertSame(1_159_92, $credit->monthlyPayment(), '€200,000 over 20 years at 3.5 %');
        $schedule = $credit->schedule();
        self::assertCount(240, $schedule);
        self::assertSame(['interest' => 583_33, 'owed' => 199_423_41], $schedule[0], 'mostly interest at first');
        self::assertSame(192_968_83, $schedule[11]['owed']);
        self::assertSame(0, $schedule[239]['owed']);
        self::assertSame(78_378_87, $credit->interest());
        self::assertLessThanOrEqual($credit->monthlyPayment(), $schedule[238]['owed'] + $schedule[239]['interest'], 'the last payment settles the rounding, never more');
    }

    public function testAFreeCreditCostsNothing(): void
    {
        $credit = new Credit(1_200_00, 24, 0);

        self::assertSame(50_00, $credit->monthlyPayment());
        self::assertSame(0, $credit->interest());
        self::assertSame([600_00, 0], [$credit->schedule()[11]['owed'], $credit->schedule()[23]['owed']]);
    }

    /**
     * A small loan at a high rate over a long time: each payment still repays some capital, no final balloon (with
     * the payment rounded up, it is even repaid a little before its end).
     */
    public function testEveryPaymentRepaysSomeCapital(): void
    {
        $credit = new Credit(100_00, 360, 2_000);

        $owed = $credit->amount;
        foreach ($credit->schedule() as $month) {
            self::assertTrue($owed === 0 || $month['owed'] < $owed);
            self::assertLessThanOrEqual($credit->monthlyPayment(), $owed - $month['owed'] + $month['interest']);
            $owed = $month['owed'];
        }
        self::assertSame(0, $owed);
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function outOfBounds(): iterable
    {
        yield 'less than €100' => [99_99, 12, 300];
        yield 'more than €5 million' => [5_000_000_01, 12, 300];
        yield 'no duration' => [10_000_00, 0, 300];
        yield 'more than 30 years' => [10_000_00, 361, 300];
        yield 'a negative rate' => [10_000_00, 12, -1];
        yield 'more than 20 %' => [10_000_00, 12, 2_001];
    }

    #[DataProvider('outOfBounds')]
    public function testACreditOutOfBoundsIsRefused(int $amount, int $months, int $rate): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Credit($amount, $months, $rate);
    }

    /** The price less the down payment is borrowed; the value of the thing changes by the same percentage every year. */
    public function testAPurchaseBorrowsThePriceLessTheDownPayment(): void
    {
        $car = new Purchase(30_000_00, 5_000_00, 60, 600, -1_500);

        self::assertSame([25_000_00, 60, 600], [$car->credit->amount, $car->credit->months, $car->credit->rate]);
        self::assertSame([30_000_00, 25_500_00, 21_675_00, 13_311_16], [$car->value(0), $car->value(12), $car->value(24), $car->value(60)]);
        self::assertNull((new Purchase(2_900_00, 0, 24, 800))->value(12), 'no change given: not counted');
    }

    /** @return iterable<string, array{int, int, ?int}> */
    public static function purchasesOutOfBounds(): iterable
    {
        yield 'less than €100 to borrow' => [1_000_00, 900_01, null];
        yield 'a negative down payment' => [1_000_00, -1, null];
        yield 'a price above €5 million' => [5_000_000_01, 1_000_00, null];
        yield 'a value losing more than half a year' => [1_000_00, 0, -5_001];
        yield 'a value growing by more than 20 % a year' => [1_000_00, 0, 2_001];
    }

    #[DataProvider('purchasesOutOfBounds')]
    public function testAPurchaseOutOfBoundsIsRefused(int $price, int $downPayment, ?int $valueChange): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Purchase($price, $downPayment, 12, 300, $valueChange);
    }

    /** The examples follow the income: a payment of 30 % for the house, six months for the car, half a month for the rest. */
    public function testTheExamplesAreSizedOnTheIncome(): void
    {
        $situation = self::household();

        $house = CreditExample::House->purchase($situation);
        self::assertSame([300_000_00, 0, 240, 350, 0], [$house->price, $house->downPayment, $house->credit->months, $house->credit->rate, $house->valueChange], 'rounded down to €5,000, keeping its price');
        $car = CreditExample::Car->purchase($situation);
        self::assertSame([34_500_00, 0, 60, 600, -1_500], [$car->price, $car->downPayment, $car->credit->months, $car->credit->rate, $car->valueChange], 'rounded down to €500, losing 15 % a year');
        $appliances = CreditExample::Appliances->purchase($situation);
        self::assertSame([2_900_00, 0, 24, 800, null], [$appliances->price, $appliances->downPayment, $appliances->credit->months, $appliances->credit->rate, $appliances->valueChange]);

        $none = self::household(0);
        self::assertSame([5_000_00, 500_00, 100_00], array_map(static fn(CreditExample $example): int => $example->purchase($none)->price, CreditExample::cases()), 'without income, the smallest round amounts');
    }

    /** The payment is taken from what is not allocated, then from the savings, then from the wants. */
    public function testThePaymentFindsItsPlaceInTheBudget(): void
    {
        $situation = self::household();

        $car = new CreditResult(CreditExample::Car->purchase($situation), $situation);
        self::assertSame([0, 666_99, 0, 0], [$car->fromFree, $car->fromSavings, $car->fromWants, $car->shortfall]);
        self::assertSame(Outlook::Covered, $car->outlook());
        self::assertSame(1_150, $car->share);

        $house = new CreditResult(CreditExample::House->purchase($situation), $situation);
        self::assertSame([0, 1_600_00, 139_88, 0], [$house->fromFree, $house->fromSavings, $house->fromWants, $house->shortfall]);
        self::assertSame(Outlook::Tight, $house->outlook());
        self::assertSame(3_000, $house->share);
        self::assertFalse($house->isAboveUsualShare());

        $tooMuch = new CreditResult(new Purchase(500_000_00, 0, 240, 350), $situation);
        self::assertSame(2_899_80 - 1_600_00 - 1_100_00, $tooMuch->shortfall);
        self::assertSame(Outlook::Critical, $tooMuch->outlook());
        self::assertTrue($tooMuch->isAboveUsualShare());

        $free = new CreditResult(new Purchase(1_200_00, 0, 24, 0), self::household(6_000_00));
        self::assertSame([1_800_00, 50_00, 0], [$free->unallocated, $free->fromFree, $free->fromSavings], 'what the budget leaves first');
        self::assertNull((new CreditResult(new Purchase(1_200_00, 0, 24, 0), self::household(0)))->share);
    }

    /**
     * The net worth while the credit runs. With the purchase: today's, less the down payment, plus the value of the
     * thing, less what is still owed. Without it: today's, plus the payments saved instead. A car of €30,000 with
     * €5,000 down loses 15 % a year; €25,000 over 5 years at 6 %.
     */
    public function testTheNetWorthWithAndWithoutThePurchase(): void
    {
        $car = new CreditResult(new Purchase(30_000_00, 5_000_00, 60, 600, -1_500), self::household());

        $timeline = $car->timeline();
        self::assertCount(61, $timeline);
        self::assertSame(['month' => 0, 'owed' => 25_000_00, 'value' => 30_000_00, 'wealth' => 100_000_00, 'without' => 100_000_00], $timeline[0], 'bought at its price: unchanged at first');
        self::assertSame(['month' => 12, 'owed' => 20_579_73, 'value' => 25_500_00, 'wealth' => 99_920_27, 'without' => 105_799_96], $timeline[12], 'twelve payments saved instead');
        self::assertSame(['month' => 60, 'owed' => 0, 'value' => 13_311_16, 'wealth' => 108_311_16, 'without' => 128_998_77], $timeline[60]);
        self::assertSame(30_000_00 + $car->credit->interest() - 13_311_16, $timeline[60]['without'] - $timeline[60]['wealth'], 'the gap: the interest and the value lost');
        self::assertSame([0, 12, 24, 36, 48, 60], array_column($car->years(), 'month'));
        self::assertSame($timeline[24], $car->years()[2], 'the end of each year');
        self::assertFalse($car->isDownPaymentAboveReserves());

        $appliances = new CreditResult(new Purchase(2_900_00, 0, 30, 800), self::household());
        self::assertSame([97_100_00, null], [$appliances->timeline()[0]['wealth'], $appliances->timeline()[0]['value']], 'not counted: the price is spent');
        self::assertSame([100_000_00, 103_209_10], [$appliances->timeline()[30]['wealth'], $appliances->timeline()[30]['without']]);
        self::assertSame([0, 12, 24, 30], array_column($appliances->years(), 'month'), 'the last point is the last payment');
        self::assertSame(0, $appliances->years()[3]['owed']);

        self::assertTrue((new CreditResult(new Purchase(100_000_00, 70_000_00, 60, 300), self::household()))->isDownPaymentAboveReserves(), 'more than €68,500');
    }

    private static function household(int $firstIncome = 4_200_00): HouseholdSituation
    {
        return new HouseholdSituation(
            Month::fromString('2026-11'),
            [Household::FIRST_ADULT => 'Camille', Household::SECOND_ADULT => 'Sam'],
            [Household::FIRST_ADULT => $firstIncome, Household::SECOND_ADULT => $firstIncome === 0 ? 0 : 1_600_00],
            0,
            3_100_00,
            1_100_00,
            1_600_00,
            13_500_00,
            24_000_00,
            31_000_00,
            0,
            netWorth: 100_000_00,
        );
    }
}
