<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sets of long-term assumptions saved by each user (Simulation › Long term): name, horizon, monthly saving, returns
 * of the levels, inflation, withdrawal rate, retirement pensions and one-off events, encrypted with the user's data
 * key (context tied to the row and to the owner). Left in clear: the number of sets. A child table of users only:
 * dropping it cascades nothing.
 */
final class Version20261202180000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Hypothèses de projection à long terme';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE projection_scenarios (
                id         INTEGER PRIMARY KEY,
                user_id    TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                ciphertext TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
                UNIQUE (id, user_id)
            )
            SQL);
        $this->addSql('CREATE INDEX projection_scenarios_user ON projection_scenarios(user_id)');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE projection_scenarios');
    }
}
