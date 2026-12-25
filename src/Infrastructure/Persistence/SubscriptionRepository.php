<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Patrimeter\Domain\UserId;
use Patrimeter\Subscription\Subscription;
use Patrimeter\Subscription\SubscriptionStatus;

/** Subscriptions of the users (`subscriptions` table): state and Stripe identifiers, in clear, never an amount. */
final class SubscriptionRepository
{
    public function __construct(private readonly Connection $connection) {}

    public function find(UserId $user): ?Subscription
    {
        $row = $this->connection->fetchAssociative(
            'SELECT status, customer, subscription, checkout, period_end, renews, checked_at FROM subscriptions WHERE user_id = ?',
            [$user->value],
        );

        return $row === false ? null : new Subscription(
            SubscriptionStatus::from(Row::string($row, 'status')),
            Row::nullableString($row, 'customer'),
            Row::nullableString($row, 'subscription'),
            Row::nullableString($row, 'checkout'),
            Row::nullableString($row, 'period_end'),
            Row::int($row, 'renews') === 1,
            Row::string($row, 'checked_at'),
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
            'INSERT INTO subscriptions (user_id, status, customer, subscription, checkout, period_end, renews, checked_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(user_id) DO UPDATE SET status = excluded.status, customer = excluded.customer,
                 subscription = excluded.subscription, checkout = excluded.checkout, period_end = excluded.period_end,
                 renews = excluded.renews, checked_at = excluded.checked_at',
            [$user->value, ...self::values($subscription, $now)],
        );
    }

    /** Saves the new state in place of the one known, only if the row has not changed since it was read; false otherwise. */
    public function replace(UserId $user, Subscription $known, Subscription $new, string $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE subscriptions SET status = ?, customer = ?, subscription = ?, checkout = ?, period_end = ?, renews = ?, checked_at = ?
              WHERE user_id = ? AND checked_at = ? AND checkout IS ?',
            [...self::values($new, $now), $user->value, $known->checkedAt, $known->checkout],
        ) === 1;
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
     * have started again); every hour once their period is over or while a payment page is open.
     *
     * @return list<UserId>
     */
    public function due(string $now, string $hourAgo, string $dayAgo, int $limit): array
    {
        $rows = $this->connection->fetchFirstColumn(
            "SELECT user_id FROM subscriptions
              WHERE (checked_at < :day_ago AND (status IN ('trialing', 'active', 'past_due') OR (status = 'ended' AND subscription IS NOT NULL AND period_end > :now)))
                 OR (checked_at < :hour_ago AND (checkout IS NOT NULL OR (period_end < :now AND status IN ('trialing', 'active', 'past_due'))))
              ORDER BY checked_at LIMIT :limit",
            ['now' => $now, 'hour_ago' => $hourAgo, 'day_ago' => $dayAgo, 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return array_map(UserId::fromString(...), array_values(array_filter($rows, is_string(...))));
    }

    /** @return list<string|int|null> in the order of the columns, after user_id */
    private static function values(Subscription $subscription, string $now): array
    {
        return [
            $subscription->status->value, $subscription->customer, $subscription->subscription, $subscription->checkout,
            $subscription->periodEnd, (int) $subscription->renews, $now,
        ];
    }
}
