<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Patrimeter\Domain\UserId;
use Patrimeter\Subscription\ContractEnd;
use Patrimeter\Subscription\EndingRequest;
use Patrimeter\Subscription\Subscription;
use Patrimeter\Subscription\SubscriptionStatus;

/** Subscriptions of the users (`subscriptions` table): state and Stripe identifiers, in clear, never an amount. */
final class SubscriptionRepository
{
    public function __construct(private readonly Connection $connection) {}

    public function find(UserId $user): ?Subscription
    {
        $row = $this->connection->fetchAssociative(
            'SELECT status, customer, subscription, checkout, period_end, renews, checked_at, started_at, ending, ending_at, ending_done
               FROM subscriptions WHERE user_id = ?',
            [$user->value],
        );
        $ending = $row === false ? null : ContractEnd::tryFrom(Row::nullableString($row, 'ending') ?? '');

        return $row === false ? null : new Subscription(
            SubscriptionStatus::from(Row::string($row, 'status')),
            Row::nullableString($row, 'customer'),
            Row::nullableString($row, 'subscription'),
            Row::nullableString($row, 'checkout'),
            Row::nullableString($row, 'period_end'),
            Row::int($row, 'renews') === 1,
            Row::string($row, 'checked_at'),
            startedAt: Row::nullableString($row, 'started_at'),
            ending: $ending === null ? null : new EndingRequest($ending, Row::string($row, 'ending_at'), Row::int($row, 'ending_done') === 1),
        );
    }

    /** Whether the user has entered anything: accounts, tax household, savings goals or members of a family account. */
    public function hasData(UserId $user): bool
    {
        return $this->connection->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM accounts WHERE user_id = :user)
                 OR EXISTS (SELECT 1 FROM budget_households WHERE user_id = :user)
                 OR EXISTS (SELECT 1 FROM savings_goals WHERE user_id = :user)
                 OR EXISTS (SELECT 1 FROM family_members WHERE user_id = :user)',
            ['user' => $user->value],
        ) === 1;
    }

    public function save(UserId $user, Subscription $subscription, string $now): void
    {
        $this->connection->executeStatement(
            'INSERT INTO subscriptions (user_id, status, customer, subscription, checkout, period_end, renews, checked_at, started_at, ending, ending_at, ending_done)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(user_id) DO UPDATE SET status = excluded.status, customer = excluded.customer,
                 subscription = excluded.subscription, checkout = excluded.checkout, period_end = excluded.period_end,
                 renews = excluded.renews, checked_at = excluded.checked_at, started_at = excluded.started_at,
                 ending = excluded.ending, ending_at = excluded.ending_at, ending_done = excluded.ending_done',
            [$user->value, ...self::values($subscription, $now)],
        );
    }

    /**
     * Saves the new state in place of the one known, only if the row has not changed since it was read; false otherwise.
     * Another contract than the one known: none of its e-mails has left yet.
     */
    public function replace(UserId $user, Subscription $known, Subscription $new, string $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE subscriptions SET status = ?, customer = ?, subscription = ?, checkout = ?, period_end = ?, renews = ?, checked_at = ?,
                    started_at = ?, ending = ?, ending_at = ?, ending_done = ?,
                    confirmed_at = CASE WHEN subscription IS ? THEN confirmed_at END, renewal_told = CASE WHEN subscription IS ? THEN renewal_told END
              WHERE user_id = ? AND checked_at = ? AND checkout IS ?',
            [...self::values($new, $now), $new->subscription, $new->subscription, $user->value, $known->checkedAt, $known->checkout],
        ) === 1;
    }

    /** Notes that the e-mail confirming this contract leaves; false if it has left already: two readings at the same time send one. */
    public function claimConfirmation(UserId $user, string $subscription, string $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE subscriptions SET confirmed_at = ? WHERE user_id = ? AND subscription = ? AND confirmed_at IS NULL',
            [$now, $user->value, $subscription],
        ) === 1;
    }

    /** It could not leave: the next reading tries again. */
    public function releaseConfirmation(UserId $user): void
    {
        $this->connection->executeStatement('UPDATE subscriptions SET confirmed_at = NULL WHERE user_id = ?', [$user->value]);
    }

    /** The same for the notice before the renewal that ends this period (UTC timestamp). */
    public function claimRenewalNotice(UserId $user, string $periodEnd): bool
    {
        return $this->connection->executeStatement(
            'UPDATE subscriptions SET renewal_told = ? WHERE user_id = ? AND renewal_told IS NOT ?',
            [$periodEnd, $user->value, $periodEnd],
        ) === 1;
    }

    public function releaseRenewalNotice(UserId $user): void
    {
        $this->connection->executeStatement('UPDATE subscriptions SET renewal_told = NULL WHERE user_id = ?', [$user->value]);
    }

    /**
     * Contracts given up since this time, the most recent first: what was paid is to be paid back.
     *
     * @return list<array{email: string, customer: ?string, at: string}>
     */
    public function withdrawnSince(string $since): array
    {
        return array_map(static fn(array $row): array => [
            'email' => Row::string($row, 'email'),
            'customer' => Row::nullableString($row, 'customer'),
            'at' => Row::string($row, 'ending_at'),
        ], $this->connection->fetchAllAssociative(
            "SELECT u.email, s.customer, s.ending_at FROM subscriptions s JOIN users u ON u.id = s.user_id
              WHERE s.ending = 'withdrawal' AND s.ending_at >= ? ORDER BY s.ending_at DESC",
            [$since],
        ));
    }

    /** Free access for every account that exists without a subscription, demonstration ones aside; how many. */
    public function offerToExisting(string $now): int
    {
        return (int) $this->connection->executeStatement(
            "INSERT INTO subscriptions (user_id, status, checked_at)
             SELECT id, 'free', ? FROM users
              WHERE NOT EXISTS (SELECT 1 FROM subscriptions s WHERE s.user_id = users.id)
                AND NOT EXISTS (SELECT 1 FROM demo_accounts d WHERE d.user_id = users.id)",
            [$now],
        );
    }

    /** @return array<string, SubscriptionStatus> by user */
    public function statuses(): array
    {
        $statuses = [];
        foreach ($this->connection->fetchAllAssociative('SELECT user_id, status FROM subscriptions') as $row) {
            $statuses[Row::string($row, 'user_id')] = SubscriptionStatus::from(Row::string($row, 'status'));
        }

        return $statuses;
    }

    /**
     * Subscriptions to read again from Stripe: once a day while they run, or if they ended before what was paid (they may
     * have started again); every hour once their period is over, while a payment page is open, or while Stripe does not know
     * what the user has asked.
     *
     * @return list<UserId>
     */
    public function due(string $now, string $hourAgo, string $dayAgo, int $limit): array
    {
        $rows = $this->connection->fetchFirstColumn(
            "SELECT user_id FROM subscriptions
              WHERE (checked_at < :day_ago AND (status IN ('trialing', 'active', 'past_due') OR (status = 'ended' AND subscription IS NOT NULL AND period_end > :now)))
                 OR (checked_at < :hour_ago AND (checkout IS NOT NULL OR ending_done = 0 OR (period_end < :now AND status IN ('trialing', 'active', 'past_due'))))
              ORDER BY checked_at LIMIT :limit",
            ['now' => $now, 'hour_ago' => $hourAgo, 'day_ago' => $dayAgo, 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return self::users($rows);
    }

    /** @return list<UserId> those whose request Stripe does not know yet, an hour after the last try */
    public function unfinished(string $hourAgo): array
    {
        return self::users($this->connection->fetchFirstColumn('SELECT user_id FROM subscriptions WHERE ending_done = 0 AND checked_at < ?', [$hourAgo]));
    }

    /**
     * @param list<mixed> $ids
     *
     * @return list<UserId>
     */
    private static function users(array $ids): array
    {
        return array_map(UserId::fromString(...), array_values(array_filter($ids, is_string(...))));
    }

    /** @return list<string|int|null> in the order of the columns, after user_id */
    private static function values(Subscription $subscription, string $now): array
    {
        return [
            $subscription->status->value, $subscription->customer, $subscription->subscription, $subscription->checkout,
            $subscription->periodEnd, (int) $subscription->renews, $now, $subscription->startedAt,
            $subscription->ending?->what->value, $subscription->ending?->at, (int) ($subscription->ending->done ?? true),
        ];
    }
}
