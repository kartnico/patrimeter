<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Support;

use Patrimeter\Domain\Account;
use Patrimeter\Domain\Goal\GoalPart;
use Patrimeter\Domain\Goal\GoalProgress;
use Patrimeter\Domain\Goal\GoalScope;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Nature;
use Patrimeter\Domain\NetWorthCalculator;
use Patrimeter\Domain\Valuation;

/**
 * Savings goals for the unit tests: by default 12 000 € by November 2027 on two accounts, started in May 2026 and read in
 * November 2026, twelve months before its date.
 */
final class GoalFixtures
{
    private const int LIVRET = 1;
    private const int LOAN = 2;

    public static function goal(int $target = 1_200_000, string $targetMonth = '2027-11', string $start = '2026-05', ?int $spendingMonths = null, ?int $withdrawalRate = null, ?int $assumedReturn = null, GoalScope $scope = GoalScope::Accounts, ?Level $level = null): SavingsGoal
    {
        return new SavingsGoal(7, 'Apport <b>', $target, Month::fromString($targetMonth), $scope, $level, [self::LIVRET, self::LOAN], Month::fromString($start), 600_000, $spendingMonths, $withdrawalRate, $assumedReturn);
    }

    /** Where the goal stands in November 2026, from its value six months earlier and now (negative: more owed than owned). */
    public static function progress(int $before, int $now, ?SavingsGoal $goal = null, ?int $planned = null): GoalProgress
    {
        $calculator = new NetWorthCalculator(
            [self::account(self::LIVRET, 'Livret A'), self::account(self::LOAN, 'Crédit', Nature::Liability)],
            new Valuation([self::LIVRET => ['2026-05' => $before, '2026-11' => max(0, $now)], self::LOAN => ['2026-11' => max(0, -$now)]]),
        );

        return GoalProgress::of($goal ?? self::goal(), Month::fromString('2026-11'), $calculator->snapshot(...), null, $planned);
    }

    /**
     * @param array<string, int> $accounts name => amount
     *
     * @return list<GoalPart>
     */
    public static function parts(array $accounts): array
    {
        $parts = [];
        foreach ($accounts as $name => $cents) {
            $parts[] = new GoalPart(self::account(count($parts) + 1, $name), $cents);
        }

        return $parts;
    }

    private static function account(int $id, string $name, Nature $nature = Nature::Asset): Account
    {
        return new Account($id, $name, 1, $name, Level::Precaution, $nature, '2020-01-01');
    }
}
