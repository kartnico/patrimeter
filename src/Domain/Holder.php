<?php

declare(strict_types=1);

namespace Patrimeter\Domain;

use Patrimeter\Domain\Budget\Household;

/**
 * Who in the household holds an account: one adult, a child, or the couple, with the first adult's part in millionths.
 * An account without a holder (saved before 4.2.0, or whose holder has left the household) belongs to the household
 * as a whole: half each in a couple, all to a single adult. People are named by a key: "adulte-1", "adulte-2",
 * "enfant-<number>"; the couple by "couple".
 */
final class Holder
{
    public const string COUPLE = 'couple';
    private const string ADULT = 'adulte-';
    private const string CHILD = 'enfant-';

    private function __construct(
        /** "adulte-1", "adulte-2", "enfant-<number>" or "couple". */
        public readonly string $key,
        /** Part of the first adult when the couple holds the account. */
        public readonly int $firstShare = OwnershipShares::FULL,
    ) {}

    /** The holder of a key of people() or COUPLE, the first adult's part for the couple; null for an unknown key. */
    public static function of(string $key, int $firstShare = OwnershipShares::HALF): ?self
    {
        if ($key === self::COUPLE) {
            return $firstShare > 0 && $firstShare <= OwnershipShares::FULL ? new self($key, $firstShare) : null;
        }

        return preg_match('/\A(?:adulte-[12]|enfant-[1-9]\d{0,3})\z/', $key) === 1 ? new self($key) : null;
    }

    /** Number of the child who holds the account; null for an adult or the couple. */
    public function child(): ?int
    {
        return str_starts_with($this->key, self::CHILD) ? (int) substr($this->key, strlen(self::CHILD)) : null;
    }

    public static function ofChild(int $child): ?self
    {
        return self::of(self::CHILD . $child);
    }

    /** @return array{key: string, first_share?: int} as kept, encrypted, with the account and in the export file */
    public function payload(): array
    {
        return $this->key === self::COUPLE ? ['key' => $this->key, 'first_share' => $this->firstShare] : ['key' => $this->key];
    }

    /** Holder read back from a payload; null when there is none or it cannot be read. */
    public static function fromPayload(mixed $payload): ?self
    {
        return is_array($payload) ? self::read($payload['key'] ?? null, $payload['first_share'] ?? OwnershipShares::HALF) : null;
    }

    /**
     * The people of the household, adults then children, by key; the first name of each.
     *
     * @return array<string, string>
     */
    public static function people(Household $household): array
    {
        $people = [];
        foreach ($household->adults as $adult => $name) {
            $people[self::ADULT . $adult] = $name;
        }
        foreach ($household->children as $child => $name) {
            $people[self::CHILD . $child] = $name;
        }

        return $people;
    }

    /**
     * Part of an account that a person of the household holds, in millionths: all of it for their own accounts, their
     * part of the couple's, none of the others'. Without a holder, or with a holder no longer in the household, the
     * account belongs to the household: half each in a couple, all to a single adult.
     */
    public static function partOf(?self $holder, Household $household, string $person): int
    {
        $people = self::people($household);
        $couple = count($household->adults) > 1;
        $holder = $holder !== null && ($holder->key === self::COUPLE ? $couple : isset($people[$holder->key])) ? $holder : self::of($couple ? self::COUPLE : self::ADULT . Household::FIRST_ADULT);

        return match (true) {
            $holder === null => 0,
            $holder->key === $person => OwnershipShares::FULL,
            $holder->key !== self::COUPLE => 0,
            $person === self::ADULT . Household::FIRST_ADULT => $holder->firstShare,
            $person === self::ADULT . Household::SECOND_ADULT => OwnershipShares::FULL - $holder->firstShare,
            default => 0,
        };
    }

    private static function read(mixed $key, mixed $firstShare): ?self
    {
        return is_string($key) && is_int($firstShare) ? self::of($key, $firstShare) : null;
    }

    /**
     * Parts of a person in each account, for the net worth calculation (NetWorthCalculator).
     *
     * @param list<Account> $accounts
     *
     * @return array<int, int> account => millionths
     */
    public static function parts(array $accounts, Household $household, string $person): array
    {
        $parts = [];
        foreach ($accounts as $account) {
            $parts[$account->id] = self::partOf($account->holder, $household, $person);
        }

        return $parts;
    }
}
