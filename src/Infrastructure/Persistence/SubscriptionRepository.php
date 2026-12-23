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
            'SELECT status, customer, subscription, checkout, period_end, renews FROM subscriptions WHERE user_id = ?',
            [$user->value],
        );

        return $row === false ? null : new Subscription(
            SubscriptionStatus::from(Row::string($row, 'status')),
            Row::nullableString($row, 'customer'),
            Row::nullableString($row, 'subscription'),
            Row::nullableString($row, 'checkout'),
            Row::nullableString($row, 'period_end'),
            Row::int($row, 'renews') === 1,
        );
    }

    public function save(UserId $user, Subscription $subscription, string $now): void
    {
        $this->connection->executeStatement(
            'INSERT INTO subscriptions (user_id, status, customer, subscription, checkout, period_end, renews, checked_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(user_id) DO UPDATE SET status = excluded.status, customer = excluded.customer,
                 subscription = excluded.subscription, checkout = excluded.checkout, period_end = excluded.period_end,
                 renews = excluded.renews, checked_at = excluded.checked_at',
            [
                $user->value, $subscription->status->value, $subscription->customer, $subscription->subscription,
                $subscription->checkout, $subscription->periodEnd, (int) $subscription->renews, $now,
            ],
        );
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
     * Subscriptions to read again from Stripe: once a day, but every hour once their period is over or while a payment
     * page is open.
     *
     * @return list<UserId>
     */
    public function due(string $now, string $hourAgo, string $dayAgo, int $limit): array
    {
        $rows = $this->connection->fetchFirstColumn(
            "SELECT user_id FROM subscriptions
              WHERE (checked_at < ? AND status IN ('trialing', 'active', 'past_due'))
                 OR (checked_at < ? AND (checkout IS NOT NULL OR (period_end < ? AND status IN ('trialing', 'active', 'past_due'))))
              ORDER BY checked_at LIMIT ?",
            [$dayAgo, $hourAgo, $now, $limit],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
        );

        return array_map(UserId::fromString(...), array_values(array_filter($rows, is_string(...))));
    }
}
