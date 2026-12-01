<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Income loss scenarios saved by each user (Simulation page): name, adult concerned, periods and amounts, reactions of
 * the household, encrypted with the user's data key (context tied to the row and to the owner). Left in clear: the
 * number of scenarios. A child table of users only: dropping it cascades nothing.
 */
final class Version20261201010000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Scénarios de simulation';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE simulation_scenarios (
                id         INTEGER PRIMARY KEY,
                user_id    TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                ciphertext TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
                UNIQUE (id, user_id)
            )
            SQL);
        $this->addSql('CREATE INDEX simulation_scenarios_user ON simulation_scenarios(user_id)');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE simulation_scenarios');
    }
}
