<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Subscription mode (4.4.0): what a user may do on an instance that charges for its access, as last read from Stripe.
 * No amount and no payment detail: they stay at Stripe, reached through the identifiers kept here.
 */
final class Version20261223080000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Abonnements des utilisateurs (mode abonnement)';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE subscriptions (
                user_id      TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
                status       TEXT NOT NULL CHECK (status IN ('none', 'free', 'trialing', 'active', 'past_due', 'ended')),
                customer     TEXT,
                subscription TEXT,
                checkout     TEXT,
                period_end   TEXT,
                renews       INTEGER NOT NULL DEFAULT 1 CHECK (renews IN (0, 1)),
                checked_at   TEXT NOT NULL
            )
            SQL);
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE subscriptions');
    }
}
