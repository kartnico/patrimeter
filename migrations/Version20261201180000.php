<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Credentials fingerprint of the user at the time of the consent, kept with each OAuth authorization code: the exchange
 * is refused if the password or the session stamp has changed since (global revocation), and the authorization keeps
 * that fingerprint. The pending codes, issued without it, are deleted rather than completed with the current one: they
 * last 60 seconds, a new consent replaces them.
 */
final class Version20261201180000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Empreinte des identifiants au consentement OAuth';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM oauth_codes');
        $this->addSql("ALTER TABLE oauth_codes ADD COLUMN fingerprint TEXT NOT NULL DEFAULT ''");
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE oauth_codes DROP COLUMN fingerprint');
    }
}
