<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Admin account waiting for its TOTP, bound to the setup code that allowed it (its hash): the wizard can be finished
 * only while this very code is still the one in force and has not expired.
 */
final class Version20261203160000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Compte d\'administration en attente lié à son code d\'installation';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_account ADD COLUMN setup_code_hash TEXT DEFAULT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_account DROP COLUMN setup_code_hash');
    }
}
