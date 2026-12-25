<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Goal;

use Patrimeter\Domain\Account;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\NetWorthSnapshot;

/**
 * Savings goal: reach a target amount by a target month, measured on the net worth (with or without the main
 * residence), one pyramid level or chosen accounts. The starting point (month and value of the perimeter when the goal
 * was created) fixes the trajectory.
 *
 * The target is an amount, a number of months of spending, or financial independence: the capital whose yearly
 * withdrawals, at the withdrawal rate, would cover a year of spending (needs and wants of the budget), that is the
 * spending of a month × 12 ÷ the rate (4 %: 25 times a year of spending). The last two follow the budget each month.
 * An assumed real return (after inflation, the user's own figure) adds a projection with growth.
 */
final class SavingsGoal
{
    public const int NAME_MAX = 60;
    /** Largest target amount: 100 million euros. */
    public const int TARGET_MAX = 10_000_000_000;
    /** Largest target in months of spending. */
    public const int SPENDING_MONTHS_MAX = 36;
    /** Withdrawal rates of financial independence, in basis points (3 % to 5 %, by half points; 4 % by default). */
    public const array WITHDRAWAL_RATES = [300, 350, 400, 450, 500];
    public const int DEFAULT_WITHDRAWAL_RATE = 400;
    /** Bounds of the assumed real return, in basis points a year. */
    public const int RETURN_MIN = -500;
    public const int RETURN_MAX = 1000;

    /** @param list<int> $accountIds accounts measured (scope Accounts only) */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $targetCents,
        public readonly Month $targetMonth,
        public readonly GoalScope $scope,
        public readonly ?Level $level,
        public readonly array $accountIds,
        public readonly Month $startMonth,
        public readonly int $startCents,
        /** Target in months of spending of the household budget (the amount then follows the budget), or null. */
        public readonly ?int $spendingMonths = null,
        /** Financial independence: withdrawal rate in basis points (the amount then follows the budget), or null. */
        public readonly ?int $withdrawalRate = null,
        /** Real return a year assumed by the user, in basis points (after inflation), or null: no growth projection. */
        public readonly ?int $assumedReturn = null,
    ) {}

    public function isIndependence(): bool
    {
        return $this->withdrawalRate !== null;
    }

    /** True if the amount of the target follows the spending of the budget: months of spending, or independence. */
    public function followsBudget(): bool
    {
        return $this->spendingMonths !== null || $this->isIndependence();
    }

    /** Target that follows the budget, for a month of spending; null without months of spending nor withdrawal rate. */
    public static function targetFor(?int $spendingMonths, ?int $withdrawalRate, int $expenses): ?int
    {
        return match (true) {
            $spendingMonths !== null => $spendingMonths * $expenses,
            $withdrawalRate !== null => intdiv($expenses * 12 * 10_000 + intdiv($withdrawalRate, 2), $withdrawalRate),
            default => null,
        };
    }

    public static function isValidName(string $name): bool
    {
        $length = mb_strlen($name);

        return $length >= 1 && $length <= self::NAME_MAX && preg_match('/[\x00-\x1F\x7F]/u', $name) !== 1;
    }

    /** Value of the goal's perimeter in a month (values retained by the net worth: shares and linked loans applied). */
    public function valueIn(NetWorthSnapshot $snapshot): int
    {
        return match ($this->scope) {
            GoalScope::NetWorth => $snapshot->net(),
            GoalScope::NetWorthWithoutResidence => $snapshot->net() - $snapshot->level(Level::Residence)->net(),
            GoalScope::Level => $this->level === null ? 0 : $snapshot->level($this->level)->net(),
            GoalScope::Accounts => $snapshot->accountsNet($this->accountIds),
        };
    }

    /** True if the account belongs to the goal's perimeter. */
    public function measures(Account $account): bool
    {
        return match ($this->scope) {
            GoalScope::NetWorth => true,
            GoalScope::NetWorthWithoutResidence => $account->level !== Level::Residence,
            GoalScope::Level => $account->level === $this->level,
            GoalScope::Accounts => in_array($account->id, $this->accountIds, true),
        };
    }

    /**
     * What makes up the value of the perimeter in a month, from the largest amount to the smallest: the levels of the
     * pyramid for a goal on the net worth, otherwise the accounts, a loan counting negatively. Empty ones left out.
     *
     * @return list<GoalPart>
     */
    public function partsIn(NetWorthSnapshot $snapshot): array
    {
        $byLevel = $this->scope === GoalScope::NetWorth || $this->scope === GoalScope::NetWorthWithoutResidence;
        $parts = [];
        foreach ($snapshot->levels as $code => $level) {
            foreach ($level->lines as ['account' => $account, 'value' => $value]) {
                if ($this->measures($account)) {
                    $key = $byLevel ? $code : $account->id;
                    $parts[$key] = new GoalPart($byLevel ? $level->level : $account, ($parts[$key]->cents ?? 0) + $account->signed($value->cents));
                }
            }
        }
        $parts = array_filter($parts, static fn(GoalPart $part): bool => $part->cents !== 0);
        usort($parts, static fn(GoalPart $a, GoalPart $b): int => $b->cents <=> $a->cents);

        return $parts;
    }

    /** Same goal under another identifier (creation: the row is reserved first). */
    public function withId(int $id): self
    {
        return new self($id, $this->name, $this->targetCents, $this->targetMonth, $this->scope, $this->level, $this->accountIds, $this->startMonth, $this->startCents, $this->spendingMonths, $this->withdrawalRate, $this->assumedReturn);
    }

    public function withName(string $name): self
    {
        return new self($this->id, $name, $this->targetCents, $this->targetMonth, $this->scope, $this->level, $this->accountIds, $this->startMonth, $this->startCents, $this->spendingMonths, $this->withdrawalRate, $this->assumedReturn);
    }

    /** Same goal with another target amount (target in months of spending, for a given month). */
    public function withTarget(int $cents): self
    {
        return new self($this->id, $this->name, $cents, $this->targetMonth, $this->scope, $this->level, $this->accountIds, $this->startMonth, $this->startCents, $this->spendingMonths, $this->withdrawalRate, $this->assumedReturn);
    }
}
