<?php

declare(strict_types=1);

namespace Patrimeter\Domain;

/**
 * Net worth by level, month by month (pure, no database); of one person of the household when their part of each
 * account is given (Holder::parts()).
 */
final class NetWorthCalculator
{
    /**
     * @param list<Account>   $accounts
     * @param array<int, int> $parts    account => part of the person, in millionths (missing: all of it)
     */
    public function __construct(
        private readonly array $accounts,
        private readonly Valuation $valuation,
        private readonly OwnershipShares $shares = new OwnershipShares(),
        private readonly array $parts = [],
    ) {}

    public function snapshot(Month $month): NetWorthSnapshot
    {
        $levels = [];
        $entered = 0;
        $carried = 0;
        foreach (Level::ordered() as $level) {
            $total = new LevelTotal($level);
            foreach ($this->accounts as $account) {
                if ($account->level !== $level || !$account->isActiveIn($month) || ($this->parts[$account->id] ?? OwnershipShares::FULL) === 0) {
                    continue;
                }
                $value = $this->valuation->valueAt($account->id, $month);
                if ($value === null) {
                    continue;
                }
                $value->carried ? ++$carried : ++$entered;
                $total->add($account, $this->retained($account, $value, $month));
            }
            $levels[$level->value] = $total;
        }

        return new NetWorthSnapshot($month, $levels, $entered, $carried);
    }

    /**
     * Value retained: an asset according to its share; a linked loan according to its property's share, unless it
     * is entered as one's own amount; then the person's part, if any.
     */
    private function retained(Account $account, AccountValue $value, Month $month): AccountValue
    {
        $share = $this->shares->retainedShare($account, $month);
        $part = $this->parts[$account->id] ?? OwnershipShares::FULL;
        if ($share === OwnershipShares::FULL && $part === OwnershipShares::FULL) {
            return $value;
        }

        return new AccountValue(OwnershipShares::apply(OwnershipShares::apply($value->cents, $share), $part), $value->sourceMonth, $value->carried);
    }

    /**
     * Monthly series from $from to $to inclusive.
     *
     * @return list<NetWorthSnapshot>
     */
    public function series(Month $from, Month $to): array
    {
        return array_map($this->snapshot(...), Month::range($from, $to));
    }

    /** First month with at least one statement, or null. */
    public function firstMonth(): ?Month
    {
        return $this->valuation->firstMonth();
    }
}
