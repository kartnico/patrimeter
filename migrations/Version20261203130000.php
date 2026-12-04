<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Account suspended by the administrator (users.suspended_at, UTC timestamp): the user can no longer sign in nor use
 * an API token until reactivated; nothing else changes.
 */
final class Version20261203130000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Suspension d\'un compte par l\'administrateur';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD COLUMN suspended_at TEXT DEFAULT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP COLUMN suspended_at');
    }
}
