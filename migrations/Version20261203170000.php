<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Address (IP) the administrator acted from, in the administration journal, like the sign-in log of the users. */
final class Version20261203170000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Adresse IP des actions du journal d\'administration';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_journal ADD COLUMN ip TEXT DEFAULT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_journal DROP COLUMN ip');
    }
}
