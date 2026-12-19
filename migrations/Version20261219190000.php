<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Purchases on credit kept by each user (Simulation › Crédit): name, price, down payment, duration, rate and yearly
 * change of the value, encrypted with the user's data key (context tied to the row and to the owner). Left in clear:
 * the number of scenarios. A child table of users only: dropping it cascades nothing.
 */
final class Version20261219190000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Scénarios de crédit';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE credit_scenarios (
                id         INTEGER PRIMARY KEY,
                user_id    TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                ciphertext TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
                UNIQUE (id, user_id)
            )
            SQL);
        $this->addSql('CREATE INDEX credit_scenarios_user ON credit_scenarios(user_id)');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE credit_scenarios');
    }
}
