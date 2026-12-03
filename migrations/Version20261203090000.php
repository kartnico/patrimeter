<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Order in which the long-term scenarios were last saved (created or changed), per user: the wealth page shows the one
 * saved last. A number that each save raises, left in clear like the creation date; the sets already there keep the
 * order of their creation.
 */
final class Version20261203090000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Ordre d\'enregistrement des hypothèses à long terme';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE projection_scenarios ADD COLUMN revision INTEGER NOT NULL DEFAULT 0');
        $this->addSql('UPDATE projection_scenarios SET revision = id');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE projection_scenarios DROP COLUMN revision');
    }
}
