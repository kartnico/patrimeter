<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain\Goal;

use Patrimeter\Domain\Account;
use Patrimeter\Domain\Budget\BudgetBook;
use Patrimeter\Domain\Budget\BudgetCategory;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\BudgetLine;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Goal\GoalBook;
use Patrimeter\Domain\Goal\GoalPart;
use Patrimeter\Domain\Goal\GoalProgress;
use Patrimeter\Domain\Goal\GoalScope;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Nature;
use Patrimeter\Domain\NetWorthCalculator;
use Patrimeter\Domain\Valuation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Savings goals worked out from the statements and the budget: a Livret A of 6 000 € in January 2023 that grows by
 * 100 € a month, a PEA of 2 000 €; budget from June 2026: 1 000 € of spending, 300 € to the Livret A, 50 € to the PEA.
 */
final class GoalBookTest extends TestCase
{
    private const int LIVRET = 1;
    private const int PEA = 2;

    public function testAGoalInAmountStandsWhereTheStatementsAndTheBudgetPutIt(): void
    {
        $progress = self::book()->progress(self::goal(), Month::fromString('2026-11'));

        self::assertSame(1_060_000, $progress->value, '6 000 € and 46 months at 100 €');
        self::assertSame(10_000, $progress->pace);
        self::assertSame(30_000, $progress->planned, 'the item of the PEA counts for another goal');
        self::assertSame(1_200_000, $progress->goal->targetCents);
        self::assertSame(1_000_000, self::book()->value(self::goal(), Month::fromString('2026-05')));
    }

    public function testATargetInMonthsOfSpendingFollowsTheBudgetOfEachMonth(): void
    {
        $goal = self::goal(start: '2026-04', spendingMonths: 12);
        $overview = self::book()->overview($goal, Month::fromString('2026-07'));

        self::assertSame(1_200_000, $overview->progress->goal->targetCents, '12 months of 1 000 €');
        self::assertSame([999, 999, 1_200_000, 1_200_000], array_map(static fn(GoalProgress $past): int => $past->goal->targetCents, $overview->history), 'the amount saved with the goal before the first budget');
        self::assertSame(30_000_000, self::book()->progress(self::goal(withdrawalRate: 400), Month::fromString('2026-07'))->goal->targetCents, '12 000 € a year ÷ 4 %');
        self::assertSame(999, self::book(budget: false)->progress($goal, Month::fromString('2026-07'))->goal->targetCents, 'no household');
    }

    /** @return iterable<string, array{SavingsGoal, string, ?int}> goal, month, savings planned */
    public static function plannedSavings(): iterable
    {
        yield 'chosen accounts' => [self::goal(accounts: [self::LIVRET, self::PEA]), '2026-11', 35_000];
        yield 'a level' => [self::goal(scope: GoalScope::Level, level: Level::Actions), '2026-11', 5_000];
        yield 'the net worth' => [self::goal(scope: GoalScope::NetWorth), '2026-11', 35_000];
        yield 'a level without any item' => [self::goal(scope: GoalScope::Level, level: Level::Exotique), '2026-11', null];
        yield 'before the first budget' => [self::goal(start: '2026-01'), '2026-05', null];
    }

    #[DataProvider('plannedSavings')]
    public function testTheItemsOfTheBudgetTiedToTheAccountsOfTheGoalArePlannedSavings(SavingsGoal $goal, string $month, ?int $expected): void
    {
        self::assertSame($expected, self::book()->progress($goal, Month::fromString($month))->planned);
        self::assertNull(self::book(budget: false)->progress($goal, Month::fromString($month))->planned);
    }

    public function testTheOverviewGathersTheLastMonthsTheCurveAndTheParts(): void
    {
        $overview = self::book()->overview(self::goal(accounts: [self::LIVRET, self::PEA]), Month::fromString('2026-11'));

        self::assertSame(1_260_000, $overview->progress->value);
        self::assertSame([1_060_000, 200_000], array_map(static fn(GoalPart $part): int => $part->cents, $overview->parts));
        self::assertSame(['2026-06', '2026-11'], [$overview->history[0]->month->toString(), $overview->history[5]->month->toString()]);
        self::assertCount(GoalProgress::PACE_MONTHS, $overview->history);
        // Started 46 months ago: the curve keeps the last three years.
        self::assertCount(GoalBook::CHART_MONTHS, $overview->series);
        self::assertSame(['2023-12', 910_000], [$overview->series[0]['month']->toString(), $overview->series[0]['value']]);
        self::assertSame(['2026-11', 1_260_000], [$overview->series[35]['month']->toString(), $overview->series[35]['value']]);
    }

    public function testTheCurveOfARecentGoalStartsWithIt(): void
    {
        $series = self::book()->overview(self::goal(start: '2026-09'), Month::fromString('2026-11'))->series;

        self::assertSame(['2026-09', '2026-10', '2026-11'], array_map(static fn(array $point): string => $point['month']->toString(), $series));
        self::assertCount(1, self::book()->overview(self::goal(start: '2026-11'), Month::fromString('2026-11'))->series);
        self::assertSame([], self::book()->overview(self::goal(start: '2026-12'), Month::fromString('2026-11'))->series, 'read for a month before its start');
    }

    /** @param list<int> $accounts */
    private static function goal(GoalScope $scope = GoalScope::Accounts, ?Level $level = null, array $accounts = [self::LIVRET], string $start = '2023-01', ?int $spendingMonths = null, ?int $withdrawalRate = null): SavingsGoal
    {
        return new SavingsGoal(1, 'Objectif', $spendingMonths === null ? 1_200_000 : 999, Month::fromString('2027-11'), $scope, $level, $accounts, Month::fromString($start), 600_000, $spendingMonths, $withdrawalRate);
    }

    private static function book(bool $budget = true): GoalBook
    {
        $livret = [];
        foreach (Month::range(Month::fromString('2023-01'), Month::fromString('2026-11')) as $index => $month) {
            $livret[$month->toString()] = 600_000 + $index * 10_000;
        }
        $accounts = [
            new Account(self::LIVRET, 'Livret A', 1, 'Livret A', Level::Precaution, Nature::Asset, '2020-01-01'),
            new Account(self::PEA, 'PEA', 1, 'PEA', Level::Actions, Nature::Asset, '2020-01-01'),
        ];

        return new GoalBook($accounts, new NetWorthCalculator($accounts, new Valuation([self::LIVRET => $livret, self::PEA => ['2023-01' => 200_000]])), $budget ? new BudgetBook(
            new Household([1 => 'Alex']),
            [new BudgetCategory(1, 'Logement', BudgetGroup::Needs), new BudgetCategory(2, 'Épargne', BudgetGroup::Savings)],
            [new BudgetLine(1, 1, 'Loyer'), new BudgetLine(2, 2, 'Livret A', null, self::LIVRET), new BudgetLine(3, 2, 'PEA', null, self::PEA)],
            [new MonthlyBudget(Month::fromString('2026-06'), [1 => 200_000], [1 => 100_000, 2 => 30_000, 3 => 5_000])],
        ) : null);
    }
}
