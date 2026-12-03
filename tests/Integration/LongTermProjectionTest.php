<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Integration;

use Patrimeter\Application\Budget\HouseholdBudget;
use Patrimeter\Application\Calendar;
use Patrimeter\Application\Projection\LongTermProjection;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Month;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\OwnershipShareRepository;
use Patrimeter\Infrastructure\Persistence\ProjectionScenarioRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;

/**
 * Starting point of the long-term projection read from the user's data: values of the levels without the main
 * residence, spending and saving of the budget in force, split of the saving by the items tied to accounts, years of
 * birth of the adults.
 */
final class LongTermProjectionTest extends FunctionalTestCase
{
    /** Built here: no page uses it yet, so the container leaves it out. */
    private static function projection(): LongTermProjection
    {
        return new LongTermProjection(
            self::service(HouseholdBudget::class),
            self::service(AccountRepository::class),
            self::service(StatementRepository::class),
            self::service(OwnershipShareRepository::class),
            self::service(Calendar::class),
            self::service(ProjectionScenarioRepository::class),
        );
    }

    public function testTheStartComesFromTheNetWorthAndTheBudgetOfTheMonth(): void
    {
        $owner = self::owner();
        TestUsers::unlock(static::getContainer(), $owner);
        $statements = self::service(StatementRepository::class);
        $november = Month::fromString('2026-11');
        $livret = self::createAccount('Livret A', 'livret_a', '2020-01-01');
        $pea = self::createAccount('PEA', 'pea', '2020-01-01');
        $house = self::createAccount('Maison', 'residence_principale', '2020-01-01');
        $statements->save($owner, $livret, $november, 2_000_000);
        $statements->save($owner, $pea, $november, 5_000_000);
        $statements->save($owner, $house, $november, 30_000_000);

        self::service(HouseholdBudget::class)->saveHousehold($owner, new Household([1 => 'Camille', 2 => 'Sam'], [], 3, 1, [1 => 1988, 2 => 1990]), 'fr');
        $budgets = self::service(BudgetRepository::class);
        $needs = $budgets->createCategory($owner, 'Logement', BudgetGroup::Needs, null);
        $rent = $budgets->createLine($owner, $needs, 'Loyer');
        $savings = $budgets->createCategory($owner, 'Épargne', BudgetGroup::Savings, null);
        $toPea = $budgets->createLine($owner, $savings, 'Versement PEA', null, $pea);
        $free = $budgets->createLine($owner, $savings, 'Épargne libre');
        $budgets->saveBudget($owner, new MonthlyBudget($november, [1 => 300_000, 2 => 200_000], [$rent => 150_000, $toPea => 60_000, $free => 40_000]));

        $projection = self::projection();
        $start = $projection->start($owner);

        self::assertSame(2026, $start->year);
        self::assertSame(7_000_000, $start->total(), 'the house is left out');
        self::assertSame(30_000_000, $start->residence);
        self::assertSame(150_000, $start->spending);
        self::assertSame(150_000, $start->needs);
        self::assertSame(100_000, $start->budgetSaving);
        self::assertSame([1 => 1988, 2 => 1990], $start->birthYears);
        // 600 € to the PEA (stocks), the 400 € left split as the financial levels weigh: 2/7 precaution, 5/7 stocks.
        self::assertSame(114_285, $start->split['precaution']);
        self::assertSame(885_715, $start->split['actions']);

        $result = $projection->project($start);
        self::assertTrue($result->assumptions->hasNoReturn(), 'no return suggested by default');
        self::assertSame(100_000, $result->assumptions->monthlySaving, 'the budget saving by default');
        self::assertSame(45_000_000, $result->year(0)->target, '1 500 € × 12 ÷ 4 %');
    }

    public function testWithoutBudgetTheProjectionHasNoTarget(): void
    {
        $owner = self::owner();
        TestUsers::unlock(static::getContainer(), $owner);
        $livret = self::createAccount('Livret A', 'livret_a', '2020-01-01');
        self::service(StatementRepository::class)->save($owner, $livret, Month::fromString('2026-11'), 2_000_000);

        $projection = self::projection();
        $start = $projection->start($owner);

        self::assertNull($start->spending);
        self::assertSame([], $start->birthYears);
        self::assertSame(1_000_000, $start->split['precaution'], 'no saving yet: precaution');
        self::assertNull($projection->project($start)->independenceYear);
    }

    public function testAFamilyAccountProjectsItsOwnAccountsOnly(): void
    {
        $owner = self::owner();
        self::createFamilyMember($owner, 'Léa', 'Livret de Léa', 5_000_000, 200_000);
        $livret = self::createAccount('Livret A', 'livret_a', '2020-01-01');
        self::service(StatementRepository::class)->save($owner, $livret, Month::fromString('2026-11'), 1_000_000);

        self::assertSame(1_000_000, self::projection()->start($owner)->total());
    }
}
