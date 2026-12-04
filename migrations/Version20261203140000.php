<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Settings of the instance changed in the administration (/admin/reglages): they override the environment
 * (.env.local, patrimeter.env). The value is encrypted by AuthSecrets, bound to the setting's name.
 */
final class Version20261203140000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Réglages de l\'instance modifiés dans l\'administration';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE instance_settings (
            name TEXT PRIMARY KEY,
            value TEXT NOT NULL,
            updated_at INTEGER NOT NULL
        )');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE instance_settings');
    }
}
