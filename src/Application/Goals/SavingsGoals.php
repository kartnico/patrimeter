<?php

declare(strict_types=1);

namespace Patrimeter\Application\Goals;

use Patrimeter\Application\Calendar;
use Patrimeter\Application\Form\GoalForm;
use Patrimeter\Domain\Account;
use Patrimeter\Domain\Goal\GoalBook;
use Patrimeter\Domain\Goal\GoalOverview;
use Patrimeter\Domain\Goal\GoalProgress;
use Patrimeter\Domain\Goal\GoalStatus;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\NetWorthCalculator;
use Patrimeter\Domain\OwnershipShares;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\OwnershipShareRepository;
use Patrimeter\Infrastructure\Persistence\SavingsGoalRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;

/**
 * Savings goals of a user: creation (starting point = value of the perimeter this month), change, deletion, and where
 * each one stands in a month (GoalBook), computed from the statements and the household budget each time: nothing else
 * is stored.
 *
 * @phpstan-type GoalFields array{name: string, target: string, target_month: string, scope: string, level: string, kind: string, spending_months: string, start_month: string, accounts: list<string>, withdrawal_rate?: string, assumed_return?: string}
 */
final class SavingsGoals
{
    public function __construct(
        private readonly SavingsGoalRepository $goals,
        private readonly AccountRepository $accounts,
        private readonly StatementRepository $statements,
        private readonly OwnershipShareRepository $shares,
        private readonly BudgetRepository $budgets,
        private readonly Calendar $calendar,
    ) {}

    /** @return list<SavingsGoal> */
    public function all(UserId $owner): array
    {
        return $this->goals->all($owner);
    }

    public function find(UserId $owner, int $id): ?SavingsGoal
    {
        return $this->goals->find($owner, $id);
    }

    public function isFull(UserId $owner): bool
    {
        return $this->goals->count($owner) >= SavingsGoalRepository::MAX_GOALS;
    }

    /** @return list<Account> accounts that a goal can measure (not archived) */
    public function accounts(UserId $owner): array
    {
        return array_values(array_filter($this->accounts->all($owner), static fn(Account $account): bool => !$account->isArchived()));
    }

    /**
     * @param GoalFields $fields
     *
     * @return GoalForm valid form if the goal was created
     */
    public function create(UserId $owner, array $fields, string $locale): GoalForm
    {
        $current = $this->calendar->currentMonth();
        $form = GoalForm::validate($fields, $this->accounts->all($owner), $current->next(), $current, $current, $locale);
        $spendingTarget = $this->spendingTarget($owner, $form, $current);
        if ($form->isValid() && $form->startMonthValue !== null) {
            $draft = $form->goal(0, 0, $spendingTarget);
            $this->goals->create($owner, $form->goal(0, $this->book($owner)->value($draft, $form->startMonthValue), $spendingTarget));
        }

        return $form;
    }

    /**
     * Changes a goal; its starting point stays, unless its start month changes (value of the perimeter that month).
     *
     * @param GoalFields $fields
     */
    public function update(UserId $owner, SavingsGoal $goal, array $fields, string $locale): GoalForm
    {
        $current = $this->calendar->currentMonth();
        $form = GoalForm::validate($fields, $this->accounts->all($owner), $goal->startMonth->next(), $goal->startMonth, $current, $locale);
        $spendingTarget = $this->spendingTarget($owner, $form, $current);
        if ($form->isValid() && $form->startMonthValue !== null) {
            $draft = $form->goal($goal->id, $goal->startCents, $spendingTarget);
            $startCents = $draft->startMonth->equals($goal->startMonth) && $draft->scope === $goal->scope && $draft->level === $goal->level && $draft->accountIds === $goal->accountIds
                ? $goal->startCents
                : $this->book($owner)->value($draft, $draft->startMonth);
            $this->goals->update($owner, $form->goal($goal->id, $startCents, $spendingTarget));
        }

        return $form;
    }

    public function delete(UserId $owner, int $id): void
    {
        $this->goals->delete($owner, $id);
    }

    /** @return list<GoalProgress> where each goal stands in $month */
    public function progress(UserId $owner, Month $month): array
    {
        $goals = $this->goals->all($owner);
        if ($goals === []) {
            return [];
        }
        $book = $this->book($owner);

        return array_map(static fn(SavingsGoal $goal): GoalProgress => $book->progress($goal, $month), $goals);
    }

    /** @return list<GoalOverview> all that the Goals page shows about each goal in $month */
    public function overviews(UserId $owner, Month $month): array
    {
        $goals = $this->goals->all($owner);
        if ($goals === []) {
            return [];
        }
        $book = $this->book($owner);

        return array_map(static fn(SavingsGoal $goal): GoalOverview => $book->overview($goal, $month), $goals);
    }

    /**
     * Goals whose status changed between two evaluations of the same goals (before and after an entry).
     *
     * @param list<GoalProgress> $before
     * @param list<GoalProgress> $after
     *
     * @return list<array{name: string, from: GoalStatus, to: GoalStatus}>
     */
    public static function changes(array $before, array $after): array
    {
        $previous = [];
        foreach ($before as $progress) {
            $previous[$progress->goal->id] = $progress->status;
        }
        $changes = [];
        foreach ($after as $progress) {
            $from = $previous[$progress->goal->id] ?? null;
            if ($from !== null && $from !== $progress->status) {
                $changes[] = ['name' => $progress->goal->name, 'from' => $from, 'to' => $progress->status];
            }
        }

        return $changes;
    }

    /**
     * Target of the form this month when it follows the budget (months of spending, financial independence); refuses
     * the form without a budget.
     */
    private function spendingTarget(UserId $owner, GoalForm $form, Month $month): ?int
    {
        if ($form->spendingMonths === null && $form->withdrawalRate === null) {
            return null;
        }
        $expenses = $this->budgets->book($owner)?->expensesAt($month);
        if ($expenses === null) {
            $form->refuseSpending();

            return null;
        }

        return SavingsGoal::targetFor($form->spendingMonths, $form->withdrawalRate, $expenses);
    }

    /**
     * Spending (needs and wants) of the budget in force this month, and the independence target at each withdrawal
     * rate: shown by the goal form; null without a budget.
     *
     * @return array{expenses: int, targets: array<int, int>}|null
     */
    public function independence(UserId $owner): ?array
    {
        $expenses = $this->budgets->book($owner)?->expensesAt($this->calendar->currentMonth());
        if ($expenses === null) {
            return null;
        }
        $targets = [];
        foreach (SavingsGoal::WITHDRAWAL_RATES as $rate) {
            $targets[$rate] = (int) SavingsGoal::targetFor(null, $rate, $expenses);
        }

        return ['expenses' => $expenses, 'targets' => $targets];
    }

    private function book(UserId $owner): GoalBook
    {
        $accounts = $this->accounts->all($owner);

        return new GoalBook(
            $accounts,
            new NetWorthCalculator($accounts, $this->statements->valuation($owner), new OwnershipShares($this->shares->all($owner))),
            $this->budgets->book($owner),
        );
    }
}
