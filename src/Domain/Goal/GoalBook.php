<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Goal;

use Patrimeter\Domain\Account;
use Patrimeter\Domain\Budget\BudgetBook;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\NetWorthCalculator;
use Patrimeter\Domain\NetWorthSnapshot;

/**
 * What the savings goals of a user are worked out from, read once for all of them (pure): their accounts, the budget of
 * their household and their net worth, computed once for each month.
 *
 * A goal in months of spending, or of financial independence, follows the spending (needs and wants) of the budget in
 * force; the savings items of the budget tied to the goal's accounts give the savings planned towards it.
 */
final class GoalBook
{
    /** Months of history drawn on the projection chart, at most. */
    public const int CHART_MONTHS = 36;

    /** @var array<string, NetWorthSnapshot> by month */
    private array $snapshots = [];

    /** @param list<Account> $accounts */
    public function __construct(
        private readonly array $accounts,
        private readonly NetWorthCalculator $calculator,
        private readonly ?BudgetBook $budget = null,
    ) {}

    /** Value of the goal's perimeter in a month. */
    public function value(SavingsGoal $goal, Month $month): int
    {
        return $goal->valueIn($this->snapshot($month));
    }

    /** Where the goal stands in a month. */
    public function progress(SavingsGoal $goal, Month $month): GoalProgress
    {
        return GoalProgress::of($goal, $month, $this->snapshot(...), $this->target($goal), $this->planned($goal, $month));
    }

    public function overview(SavingsGoal $goal, Month $month): GoalOverview
    {
        return new GoalOverview(
            $this->progress($goal, $month),
            $goal->partsIn($this->snapshot($month)),
            GoalProgress::history($goal, $month, $this->snapshot(...), target: $this->target($goal)),
            $this->series($goal, $month),
        );
    }

    /**
     * Value of the perimeter each month from the start of the goal (the last CHART_MONTHS months at most) up to $month.
     *
     * @return list<array{month: Month, value: int}>
     */
    private function series(SavingsGoal $goal, Month $month): array
    {
        $first = $month->addMonths(1 - self::CHART_MONTHS);
        if ($first->compare($goal->startMonth) < 0) {
            $first = $goal->startMonth;
        }

        return array_map(fn(Month $m): array => ['month' => $m, 'value' => $this->value($goal, $m)], $first->compare($month) > 0 ? [] : Month::range($first, $month));
    }

    /**
     * Target of a goal that follows the budget, for each month; null for a goal in amount, or a month without budget
     * (the amount saved with the goal then applies).
     *
     * @return (\Closure(Month): ?int)|null
     */
    private function target(SavingsGoal $goal): ?\Closure
    {
        if (!$goal->followsBudget()) {
            return null;
        }

        return function (Month $month) use ($goal): ?int {
            $expenses = $this->budget?->expensesAt($month);

            return $expenses === null ? null : SavingsGoal::targetFor($goal->spendingMonths, $goal->withdrawalRate, $expenses);
        };
    }

    /** Savings planned in a month by the budget's items tied to an account of the goal's perimeter; null without any. */
    private function planned(SavingsGoal $goal, Month $month): ?int
    {
        $budget = $this->budget?->budgetAt($month);
        if ($this->budget === null || $budget === null) {
            return null;
        }
        $perimeter = [];
        foreach ($this->accounts as $account) {
            $perimeter[$account->id] = $goal->measures($account);
        }
        $planned = null;
        foreach ($this->budget->lines as $line) {
            if ($line->accountId !== null && ($perimeter[$line->accountId] ?? false)) {
                $planned = ($planned ?? 0) + $budget->amount($line->id);
            }
        }

        return $planned;
    }

    private function snapshot(Month $month): NetWorthSnapshot
    {
        return $this->snapshots[$month->toString()] ??= $this->calculator->snapshot($month);
    }
}
