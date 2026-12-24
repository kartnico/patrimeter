<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain\Goal;

use Patrimeter\Domain\Account;
use Patrimeter\Domain\Goal\GoalPart;
use Patrimeter\Domain\Goal\GoalScope;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Nature;
use Patrimeter\Domain\NetWorthCalculator;
use Patrimeter\Domain\NetWorthSnapshot;
use Patrimeter\Domain\Valuation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a savings goal measures, what makes up its value, and its target when it follows the budget. */
final class SavingsGoalTest extends TestCase
{
    private const int LIVRET = 1;
    private const int LDDS = 2;
    private const int HOME = 3;
    private const int HOME_LOAN = 4;
    private const int PEA = 5;
    private const int EMPTY = 6;

    /** @return iterable<string, array{SavingsGoal, array<string, int>, list<int>}> goal, its parts, the accounts it measures */
    public static function perimeters(): iterable
    {
        yield 'net worth: the levels, from the largest to the smallest' => [
            self::goal(GoalScope::NetWorth),
            ['Résidence principale' => 15_000_000, 'Épargne de précaution' => 900_000, 'Actions' => 200_000],
            [self::LIVRET, self::LDDS, self::HOME, self::HOME_LOAN, self::PEA, self::EMPTY],
        ];
        yield 'without the main residence nor its loan' => [
            self::goal(GoalScope::NetWorthWithoutResidence),
            ['Épargne de précaution' => 900_000, 'Actions' => 200_000],
            [self::LIVRET, self::LDDS, self::PEA, self::EMPTY],
        ];
        yield 'a level: its accounts, without the empty one' => [
            self::goal(GoalScope::Level, Level::Precaution),
            ['LDDS' => 600_000, 'Livret A' => 300_000],
            [self::LIVRET, self::LDDS, self::EMPTY],
        ];
        yield 'chosen accounts: a loan counts negatively' => [
            self::goal(GoalScope::Accounts, null, [self::HOME_LOAN, self::HOME, self::PEA]),
            ['Maison' => 25_000_000, 'PEA' => 200_000, 'Crédit' => -10_000_000],
            [self::HOME, self::HOME_LOAN, self::PEA],
        ];
        yield 'a level that is missing measures nothing' => [self::goal(GoalScope::Level), [], []];
    }

    /**
     * @param array<string, int> $parts
     * @param list<int>          $measured
     */
    #[DataProvider('perimeters')]
    public function testThePartsAddUpToTheValueOfTheGoal(SavingsGoal $goal, array $parts, array $measured): void
    {
        $snapshot = self::snapshot();

        $found = [];
        foreach ($goal->partsIn($snapshot) as $part) {
            $found[self::sourceOf($part)] = $part->cents;
        }
        self::assertSame($parts, $found);
        self::assertSame($goal->valueIn($snapshot), array_sum($found));
        self::assertSame($measured, array_values(array_map(static fn(Account $account): int => $account->id, array_filter(self::accounts(), $goal->measures(...)))));
    }

    public function testTheTargetFollowsTheSpendingOfTheBudget(): void
    {
        self::assertSame(900_000, SavingsGoal::targetFor(6, null, 150_000), 'six months of spending');
        self::assertSame(45_000_000, SavingsGoal::targetFor(null, 400, 150_000), '1 500 € × 12 ÷ 4 %');
        self::assertSame(51_428_571, SavingsGoal::targetFor(null, 350, 150_000), 'rounded to the nearest cent');
        self::assertSame(34_286, SavingsGoal::targetFor(null, 350, 100), 'and up from the half');
        self::assertNull(SavingsGoal::targetFor(null, null, 150_000), 'an amount does not follow anything');

        self::assertFalse(self::goal(GoalScope::NetWorth)->followsBudget());
        self::assertTrue(self::goal(GoalScope::NetWorth, spendingMonths: 6)->followsBudget());
        self::assertTrue(self::goal(GoalScope::NetWorth, withdrawalRate: 400)->followsBudget());
    }

    private static function sourceOf(GoalPart $part): string
    {
        return $part->source instanceof Level ? $part->source->label() : $part->source->name;
    }

    /** @param list<int> $accounts */
    private static function goal(GoalScope $scope, ?Level $level = null, array $accounts = [], ?int $spendingMonths = null, ?int $withdrawalRate = null): SavingsGoal
    {
        return new SavingsGoal(1, 'Objectif', 1_000_000, Month::fromString('2027-11'), $scope, $level, $accounts, Month::fromString('2026-05'), 0, $spendingMonths, $withdrawalRate);
    }

    private static function snapshot(): NetWorthSnapshot
    {
        $values = [self::LIVRET => 300_000, self::LDDS => 600_000, self::HOME => 25_000_000, self::HOME_LOAN => 10_000_000, self::PEA => 200_000, self::EMPTY => 0];

        return (new NetWorthCalculator(self::accounts(), new Valuation(array_map(static fn(int $cents): array => ['2026-11' => $cents], $values))))->snapshot(Month::fromString('2026-11'));
    }

    /** @return list<Account> */
    private static function accounts(): array
    {
        $account = static fn(int $id, string $name, Level $level, Nature $nature = Nature::Asset): Account => new Account($id, $name, 1, $name, $level, $nature, '2020-01-01');

        return [
            $account(self::LIVRET, 'Livret A', Level::Precaution),
            $account(self::LDDS, 'LDDS', Level::Precaution),
            $account(self::HOME, 'Maison', Level::Residence),
            $account(self::HOME_LOAN, 'Crédit', Level::Residence, Nature::Liability),
            $account(self::PEA, 'PEA', Level::Actions),
            $account(self::EMPTY, 'Compte vide', Level::Precaution),
        ];
    }
}
